<?php
declare(strict_types=1);

/**
 * GET / POST api/reset.php
 * - GET : Mengambil status jumlah data & ukuran database SQLite.
 * - POST: Mengosongkan total data readings & device_sessions (wajib confirm === "RESET" + CSRF + Auth).
 */

require_once __DIR__ . '/../config.php';

require_auth_api();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = get_db();

    if ($method === 'GET') {
        $readingsCount = (int) $pdo->query('SELECT COUNT(*) FROM readings')->fetchColumn();
        $sessionsCount = (int) $pdo->query('SELECT COUNT(*) FROM device_sessions')->fetchColumn();
        $activeCount   = (int) $pdo->query("SELECT COUNT(*) FROM device_sessions WHERE status = 'active'")->fetchColumn();
        $lastTs        = $pdo->query('SELECT MAX(created_at) FROM readings')->fetchColumn();

        clearstatcache(true, DB_PATH);
        $sizeBytes = is_file(DB_PATH) ? (int) filesize(DB_PATH) : 0;

        start_app_session();
        $adminUser = isset($_SESSION['username']) ? (string) $_SESSION['username'] : DEFAULT_ADMIN_USER;

        json_response([
            'status'                => 'ok',
            'readings_count'        => $readingsCount,
            'sessions_count'        => $sessionsCount,
            'active_sessions_count' => $activeCount,
            'last_update'           => $lastTs ? format_wib_indo((int) $lastTs) : '-',
            'db_size_bytes'         => $sizeBytes,
            'db_size_kb'            => round($sizeBytes / 1024, 1),
            'tariff'                => get_tariff($pdo),
            'auth_required'         => AUTH_REQUIRED,
            'admin_username'        => $adminUser,
        ], 200);
    }

    if ($method === 'POST') {
        $input = read_json_input();
        require_csrf_api($input);

        $confirm = strtoupper(trim((string) ($input['confirm'] ?? '')));
        if ($confirm !== 'RESET') {
            json_response([
                'status'  => 'error',
                'message' => 'Konfirmasi gagal. Ketik kata RESET untuk mengosongkan seluruh data.',
            ], 400);
        }

        $resetTariff = !empty($input['reset_tariff']);
        $result      = reset_energy_database($pdo, $resetTariff);

        json_response([
            'status'  => 'ok',
            'message' => 'Semua data listrik dan riwayat cek alat sudah dihapus.',
            'summary' => $result,
        ], 200);
    }

    json_response([
        'status'  => 'error',
        'message' => 'Method tidak didukung (gunakan GET atau POST)',
    ], 405);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal memproses permintaan reset database',
    ], 500);
}
