<?php
declare(strict_types=1);

/**
 * GET / POST / DELETE api/sessions.php
 * Mengelola fitur Sesi / Tag Perangkat dan Peringkat Perangkat Paling Boros.
 * Kontrak: docs/03_API_CONTRACT.md
 */

require_once __DIR__ . '/../config.php';

require_auth_api();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo    = get_db();
    $tariff = get_tariff($pdo);

    if ($method === 'GET') {
        $now = time();

        // 1. Cek sesi aktif
        $activeRow = $pdo->query(
            "SELECT id, device_name, notes, started_at
             FROM device_sessions
             WHERE status = 'active'
             ORDER BY id DESC
             LIMIT 1"
        )->fetch();

        $activeSession = null;
        if ($activeRow) {
            $startedAt = (int) $activeRow['started_at'];
            $liveStmt  = $pdo->prepare(
                'SELECT
                    COALESCE(AVG(power), 0) AS avg_power,
                    COALESCE(MAX(power), 0) AS peak_power,
                    COALESCE(SUM(kwh_delta), 0) AS total_kwh,
                    COUNT(*) AS sample_count
                 FROM readings
                 WHERE created_at >= :started_at'
            );
            $liveStmt->execute([':started_at' => $startedAt]);
            $live = $liveStmt->fetch();

            $avgPower  = (float) ($live['avg_power'] ?? 0);
            $peakPower = (float) ($live['peak_power'] ?? 0);

            // Jika baru saja dimulai dan belum ada sampel baru, gunakan pembacaan terakhir (<= 30 detik)
            if ((int) ($live['sample_count'] ?? 0) === 0) {
                $latest = $pdo->query('SELECT power, created_at FROM readings ORDER BY created_at DESC, id DESC LIMIT 1')->fetch();
                if ($latest && ($now - (int) $latest['created_at']) <= ONLINE_TIMEOUT_SEC) {
                    $avgPower  = (float) $latest['power'];
                    $peakPower = (float) $latest['power'];
                }
            }

            $activeSession = [
                'id'                  => (int) $activeRow['id'],
                'device_name'         => (string) $activeRow['device_name'],
                'notes'               => (string) ($activeRow['notes'] ?? ''),
                'started_at'          => $startedAt,
                'elapsed_seconds'     => max(0, $now - $startedAt),
                'current_avg_power'   => round($avgPower, 1),
                'current_peak_power'  => round($peakPower, 1),
                'current_est_cost_1h' => (int) round(($avgPower / 1000.0) * 1.0 * $tariff),
            ];
        }

        // 2. Daftar sesi selesai, diurutkan dari estimasi biaya terbesar (paling boros)
        $rows = $pdo->query(
            "SELECT id, device_name, notes, started_at, ended_at, avg_power, peak_power, avg_pf, total_kwh
             FROM device_sessions
             WHERE status = 'completed'
             ORDER BY avg_power DESC, id DESC"
        )->fetchAll();

        $ranking = [];
        foreach ($rows as $row) {
            $avgPower = (float) $row['avg_power'];
            $duration = max(0, (int) $row['ended_at'] - (int) $row['started_at']);

            $ranking[] = [
                'id'               => (int) $row['id'],
                'device_name'      => (string) $row['device_name'],
                'notes'            => (string) ($row['notes'] ?? ''),
                'started_at'       => (int) $row['started_at'],
                'ended_at'         => (int) $row['ended_at'],
                'duration_seconds' => $duration,
                'avg_power'        => round($avgPower, 1),
                'peak_power'       => round((float) $row['peak_power'], 1),
                'avg_pf'           => round((float) $row['avg_pf'], 2),
                'total_kwh'        => round((float) $row['total_kwh'], 4),
                'est_cost_1h'      => (int) round(($avgPower / 1000.0) * 1.0 * $tariff),
                'est_cost_1d'      => (int) round(($avgPower / 1000.0) * 24.0 * $tariff),
                'est_cost_1m'      => (int) round(($avgPower / 1000.0) * 720.0 * $tariff),
            ];
        }

        json_response([
            'active_session' => $activeSession,
            'ranking'        => $ranking,
        ], 200);
    }

    if ($method === 'DELETE') {
        $input = read_json_input();
        require_csrf_api($input);

        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id <= 0) {
            $id = isset($input['id']) ? (int) $input['id'] : 0;
        }
        if ($id <= 0) {
            json_response([
                'status'  => 'error',
                'message' => 'Parameter id sesi wajib diisi',
            ], 400);
        }

        $del = $pdo->prepare('DELETE FROM device_sessions WHERE id = :id');
        $del->execute([':id' => $id]);
        if ($del->rowCount() === 0) {
            json_response([
                'status'  => 'error',
                'message' => 'Sesi tidak ditemukan',
            ], 404);
        }

        json_response([
            'status'  => 'ok',
            'deleted' => $id,
        ], 200);
    }

    if ($method === 'POST') {
        $input  = read_json_input();
        require_csrf_api($input);
        $action = trim((string) ($input['action'] ?? ''));

        if ($action === 'start') {
            $deviceName = trim((string) ($input['device_name'] ?? ''));
            $notes      = trim((string) ($input['notes'] ?? ''));

            if ($deviceName === '') {
                json_response([
                    'status'  => 'error',
                    'message' => 'Nama perangkat wajib diisi',
                ], 400);
            }
            if (mb_strlen($deviceName) > 100) {
                $deviceName = mb_substr($deviceName, 0, 100);
            }
            if (mb_strlen($notes) > 255) {
                $notes = mb_substr($notes, 0, 255);
            }

            // Pastikan hanya ada 1 sesi aktif
            $existingActive = $pdo->query("SELECT id, device_name FROM device_sessions WHERE status = 'active' LIMIT 1")->fetch();
            if ($existingActive) {
                json_response([
                    'status'  => 'error',
                    'message' => 'Masih ada sesi aktif (' . $existingActive['device_name'] . '). Hentikan dulu sebelum memulai sesi baru.',
                ], 409);
            }

            $now  = time();
            $stmt = $pdo->prepare(
                "INSERT INTO device_sessions (device_name, notes, started_at, status)
                 VALUES (:name, :notes, :started_at, 'active')"
            );
            $stmt->execute([
                ':name'       => $deviceName,
                ':notes'      => $notes,
                ':started_at' => $now,
            ]);

            $newId = (int) $pdo->lastInsertId();
            json_response([
                'status'  => 'ok',
                'session' => [
                    'id'          => $newId,
                    'device_name' => $deviceName,
                    'notes'       => $notes,
                    'started_at'  => $now,
                    'status'      => 'active',
                ],
            ], 201);
        }

        if ($action === 'stop') {
            $sessionId = isset($input['id']) ? (int) $input['id'] : 0;

            if ($sessionId > 0) {
                $stmt = $pdo->prepare("SELECT * FROM device_sessions WHERE id = :id AND status = 'active' LIMIT 1");
                $stmt->execute([':id' => $sessionId]);
                $session = $stmt->fetch();
            } else {
                $session = $pdo->query("SELECT * FROM device_sessions WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetch();
            }

            if (!$session) {
                json_response([
                    'status'  => 'error',
                    'message' => 'Tidak ada sesi aktif yang ditemukan',
                ], 404);
            }

            $now       = time();
            $startedAt = (int) $session['started_at'];
            $endedAt   = max($now, $startedAt + 1);

            $aggStmt = $pdo->prepare(
                'SELECT
                    COALESCE(AVG(power), 0) AS avg_power,
                    COALESCE(MAX(power), 0) AS peak_power,
                    COALESCE(AVG(pf), 0) AS avg_pf,
                    COALESCE(SUM(kwh_delta), 0) AS total_kwh,
                    COUNT(*) AS sample_count
                 FROM readings
                 WHERE created_at BETWEEN :start AND :end'
            );
            $aggStmt->execute([
                ':start' => $startedAt,
                ':end'   => $endedAt,
            ]);
            $agg = $aggStmt->fetch();

            $avgPower  = (float) ($agg['avg_power'] ?? 0);
            $peakPower = (float) ($agg['peak_power'] ?? 0);
            $avgPf     = (float) ($agg['avg_pf'] ?? 0);
            $totalKwh  = (float) ($agg['total_kwh'] ?? 0);

            // Fallback untuk sesi demo yang sangat singkat (< interval kirim ESP32)
            if ((int) ($agg['sample_count'] ?? 0) === 0) {
                $latest = $pdo->query('SELECT power, pf, created_at FROM readings ORDER BY created_at DESC, id DESC LIMIT 1')->fetch();
                if ($latest && ($now - (int) $latest['created_at']) <= ONLINE_TIMEOUT_SEC) {
                    $avgPower  = (float) $latest['power'];
                    $peakPower = (float) $latest['power'];
                    $avgPf     = (float) $latest['pf'];
                    $totalKwh  = ($avgPower * ($endedAt - $startedAt)) / 3600000.0;
                }
            }

            $upd = $pdo->prepare(
                "UPDATE device_sessions
                 SET ended_at = :ended_at,
                     status = 'completed',
                     avg_power = :avg_power,
                     peak_power = :peak_power,
                     avg_pf = :avg_pf,
                     total_kwh = :total_kwh
                 WHERE id = :id"
            );
            $upd->execute([
                ':ended_at'   => $endedAt,
                ':avg_power'  => round($avgPower, 2),
                ':peak_power' => round($peakPower, 2),
                ':avg_pf'     => round($avgPf, 3),
                ':total_kwh'  => round($totalKwh, 6),
                ':id'         => (int) $session['id'],
            ]);

            json_response([
                'status'  => 'ok',
                'session' => [
                    'id'               => (int) $session['id'],
                    'device_name'      => (string) $session['device_name'],
                    'notes'            => (string) ($session['notes'] ?? ''),
                    'duration_seconds' => $endedAt - $startedAt,
                    'avg_power'        => round($avgPower, 1),
                    'peak_power'       => round($peakPower, 1),
                    'avg_pf'           => round($avgPf, 2),
                    'total_kwh'        => round($totalKwh, 4),
                    'est_cost_1h'      => (int) round(($avgPower / 1000.0) * 1.0 * $tariff),
                    'est_cost_1d'      => (int) round(($avgPower / 1000.0) * 24.0 * $tariff),
                    'est_cost_1m'      => (int) round(($avgPower / 1000.0) * 720.0 * $tariff),
                ],
            ], 200);
        }

        if ($action === 'delete') {
            $id = isset($input['id']) ? (int) $input['id'] : 0;
            if ($id <= 0) {
                json_response([
                    'status'  => 'error',
                    'message' => 'Field id sesi wajib diisi',
                ], 400);
            }

            $del = $pdo->prepare('DELETE FROM device_sessions WHERE id = :id');
            $del->execute([':id' => $id]);
            if ($del->rowCount() === 0) {
                json_response([
                    'status'  => 'error',
                    'message' => 'Sesi tidak ditemukan',
                ], 404);
            }

            json_response([
                'status'  => 'ok',
                'deleted' => $id,
            ], 200);
        }

        json_response([
            'status'  => 'error',
            'message' => 'Action tidak valid (gunakan: start, stop, atau delete)',
        ], 400);
    }

    json_response([
        'status'  => 'error',
        'message' => 'Method tidak didukung',
    ], 405);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal memproses sesi perangkat',
    ], 500);
}
