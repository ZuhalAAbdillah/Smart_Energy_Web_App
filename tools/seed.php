<?php
declare(strict_types=1);

/**
 * tools/seed.php
 * Generator data dummy 30 hari + 4 contoh Sesi Perangkat untuk testing mandiri & demo pameran.
 *
 * Cara pakai:
 * - Terminal: php tools/seed.php
 * - Browser : tools/seed.php
 */

require_once __DIR__ . '/../config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    require_auth_page();
    header('Content-Type: text/plain; charset=utf-8');
}

try {
    $pdo = get_db();
    $now = time();

    $pdo->beginTransaction();

    // Bersihkan data lama agar hasil seed konsisten dan bersih
    $pdo->exec('DELETE FROM readings');
    $pdo->exec('DELETE FROM device_sessions');

    $insertReading = $pdo->prepare(
        'INSERT INTO readings (voltage, current, power, kwh, kwh_delta, frequency, pf, created_at)
         VALUES (:voltage, :current, :power, :kwh, :kwh_delta, :frequency, :pf, :created_at)'
    );

    // Susun deret waktu multi-resolusi (30 hari -> 24 jam -> 1 jam terakhir)
    $timestamps = [];
    $start30d = $now - (30 * 86400);
    $start24h = $now - 86400;
    $start1h  = $now - 3600;

    for ($t = $start30d; $t < $start24h; $t += 1800) {
        $timestamps[] = $t;
    }
    for ($t = $start24h; $t < $start1h; $t += 300) {
        $timestamps[] = $t;
    }
    for ($t = $start1h; $t <= $now; $t += 15) {
        $timestamps[] = $t;
    }
    if (end($timestamps) !== $now) {
        $timestamps[] = $now;
    }

    mt_srand(20261218);

    $cumulativeKwh = 10.0;
    $prevTs        = null;
    $prevPower     = null;
    $totalRows     = count($timestamps);

    foreach ($timestamps as $idx => $ts) {
        $hour = (int) date('G', $ts);
        $isLast = ($idx === $totalRows - 1);

        // Profil beban harian realistis (Watt)
        if ($hour >= 0 && $hour <= 5) {
            $basePower = 125.0 + mt_rand(-20, 35);
        } elseif ($hour >= 6 && $hour <= 9) {
            $basePower = 410.0 + mt_rand(-70, 140);
        } elseif ($hour >= 10 && $hour <= 16) {
            $basePower = 285.0 + mt_rand(-50, 95);
        } elseif ($hour >= 17 && $hour <= 22) {
            $basePower = 560.0 + mt_rand(-90, 260);
        } else {
            $basePower = 210.0 + mt_rand(-30, 50);
        }

        // Gelombang halus tambahan agar grafik terlihat alami
        $wave  = sin($idx / 9.0) * 32.0;
        $power = max(45.0, round($basePower + $wave, 1));

        $voltage   = round(220.5 + (mt_rand(-30, 30) / 10.0), 1);
        $frequency = round(50.0 + (mt_rand(-1, 1) / 10.0), 1);
        $pf        = round(0.88 + (mt_rand(0, 10) / 100.0), 2);

        // Sisipkan sedikit anomali historis (bukan di pembacaan terakhir) agar laporan PDF informatif
        if (!$isLast && $idx > 20 && ($idx % 137 === 0)) {
            $pf = round(0.71 + (mt_rand(0, 6) / 100.0), 2);
        } elseif (!$isLast && $idx > 40 && ($idx % 293 === 0)) {
            $voltage = round(195.5 + (mt_rand(0, 30) / 10.0), 1);
        }

        // Pembacaan terbaru dibuat rapi & normal untuk tampilan awal dashboard
        if ($isLast) {
            $voltage   = 221.4;
            $power     = 389.2;
            $pf        = 0.95;
            $frequency = 50.0;
        }

        $current = round($power / max(1.0, $voltage * $pf), 3);

        $kwhDelta = 0.0;
        if ($prevTs !== null && $prevPower !== null) {
            $dt = max(1, $ts - $prevTs);
            $kwhDelta = round(((($power + $prevPower) / 2.0) * $dt) / 3600000.0, 6);
            $cumulativeKwh = round($cumulativeKwh + $kwhDelta, 6);
        }

        $insertReading->execute([
            ':voltage'    => $voltage,
            ':current'    => $current,
            ':power'      => $power,
            ':kwh'        => $cumulativeKwh,
            ':kwh_delta'  => $kwhDelta,
            ':frequency'  => $frequency,
            ':pf'         => $pf,
            ':created_at' => $ts,
        ]);

        $prevTs    = $ts;
        $prevPower = $power;
    }

    // Seed 4 contoh Sesi / Tag Perangkat (peringkat paling boros untuk pameran)
    $sampleSessions = [
        [
            'device_name' => 'Teko Listrik',
            'notes'       => 'Rebus air 1 liter (mode penuh)',
            'started_at'  => $now - 7200,
            'ended_at'    => $now - 7020,
            'avg_power'   => 1150.2,
            'peak_power'  => 1210.0,
            'avg_pf'      => 0.99,
            'total_kwh'   => 0.0575,
        ],
        [
            'device_name' => 'Hair Dryer',
            'notes'       => 'Mode panas maksimal',
            'started_at'  => $now - 5400,
            'ended_at'    => $now - 5100,
            'avg_power'   => 825.4,
            'peak_power'  => 890.0,
            'avg_pf'      => 0.96,
            'total_kwh'   => 0.0688,
        ],
        [
            'device_name' => 'Charger Laptop',
            'notes'       => 'Fast charging adaptor 65W',
            'started_at'  => $now - 3600,
            'ended_at'    => $now - 2700,
            'avg_power'   => 64.8,
            'peak_power'  => 78.2,
            'avg_pf'      => 0.78,
            'total_kwh'   => 0.0162,
        ],
        [
            'device_name' => 'Kipas Angin',
            'notes'       => 'Kecepatan level 2',
            'started_at'  => $now - 2400,
            'ended_at'    => $now - 1200,
            'avg_power'   => 48.5,
            'peak_power'  => 52.0,
            'avg_pf'      => 0.84,
            'total_kwh'   => 0.0162,
        ],
    ];

    $insertSession = $pdo->prepare(
        "INSERT INTO device_sessions
            (device_name, notes, started_at, ended_at, status, avg_power, peak_power, avg_pf, total_kwh)
         VALUES
            (:device_name, :notes, :started_at, :ended_at, 'completed', :avg_power, :peak_power, :avg_pf, :total_kwh)"
    );

    foreach ($sampleSessions as $s) {
        $insertSession->execute([
            ':device_name' => $s['device_name'],
            ':notes'       => $s['notes'],
            ':started_at'  => $s['started_at'],
            ':ended_at'    => $s['ended_at'],
            ':avg_power'   => $s['avg_power'],
            ':peak_power'  => $s['peak_power'],
            ':avg_pf'      => $s['avg_pf'],
            ':total_kwh'   => $s['total_kwh'],
        ]);
    }

    $pdo->commit();

    echo "=== SEED BERHASIL ===\n";
    echo "Database        : " . DB_PATH . "\n";
    echo "Total readings  : {$totalRows} baris (30 hari terakhir)\n";
    echo "Total kWh akhir : " . number_format($cumulativeKwh, 3) . " kWh\n";
    echo "Contoh sesi     : " . count($sampleSessions) . " perangkat selesai\n";
    echo "Waktu terbaru   : " . format_wib_indo($now) . " WIB\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo "GAGAL SEED: " . $e->getMessage() . "\n";
    exit(1);
}
