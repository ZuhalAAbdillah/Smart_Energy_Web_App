<?php
declare(strict_types=1);

/**
 * GET api/stats.php?range=live|1h|1d|1w|1m
 * Menyediakan data realtime, status online/offline, anomali, biaya (Rp), dan agregasi grafik WIB.
 * Kontrak: docs/03_API_CONTRACT.md
 */

require_once __DIR__ . '/../config.php';

require_auth_api();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response([
        'status'  => 'error',
        'message' => 'Gunakan method GET',
    ], 405);
}

$range = (string) ($_GET['range'] ?? '1h');
$allowedRanges = ['live', '1h', '1d', '1w', '1m'];
if (!in_array($range, $allowedRanges, true)) {
    $range = '1h';
}

try {
    $pdo    = get_db();
    $now    = time();
    $tariff = get_tariff($pdo);

    // 1. Pembacaan terakhir (realtime)
    $latestRow = $pdo->query(
        'SELECT voltage, current, power, kwh, frequency, pf, created_at
         FROM readings
         ORDER BY created_at DESC, id DESC
         LIMIT 1'
    )->fetch();

    $online     = $latestRow !== false && (($now - (int) $latestRow['created_at']) <= ONLINE_TIMEOUT_SEC);
    $lastUpdate = $latestRow !== false ? format_wib_indo((int) $latestRow['created_at']) : '-';

    $latest = [
        'voltage'   => $latestRow !== false ? round((float) $latestRow['voltage'], 1) : 0.0,
        'current'   => $latestRow !== false ? round((float) $latestRow['current'], 3) : 0.0,
        'power'     => $latestRow !== false ? round((float) $latestRow['power'], 1) : 0.0,
        'kwh'       => $latestRow !== false ? round((float) $latestRow['kwh'], 3) : 0.0,
        'frequency' => $latestRow !== false ? round((float) $latestRow['frequency'], 1) : 0.0,
        'pf'        => $latestRow !== false ? round((float) $latestRow['pf'], 2) : 0.0,
    ];

    $anomalies    = $latestRow !== false ? evaluate_anomalies($latestRow) : [];
    $currentPower = $latest['power'];

    // 2. Ringkasan kWh & estimasi biaya Rupiah (Aktual + Proyeksi Beban Saat Ini)
    $t1h = $now - 3600;
    $t1d = $now - 86400;
    $t1w = $now - 604800;
    $t1m = $now - 2592000;

    $costStmt = $pdo->prepare(
        'SELECT
            COALESCE(SUM(CASE WHEN created_at >= :t1h THEN kwh_delta ELSE 0 END), 0) AS kwh_1h,
            COALESCE(SUM(CASE WHEN created_at >= :t1d THEN kwh_delta ELSE 0 END), 0) AS kwh_1d,
            COALESCE(SUM(CASE WHEN created_at >= :t1w THEN kwh_delta ELSE 0 END), 0) AS kwh_1w,
            COALESCE(SUM(kwh_delta), 0) AS kwh_1m
         FROM readings
         WHERE created_at >= :t1m'
    );
    $costStmt->execute([
        ':t1h' => $t1h,
        ':t1d' => $t1d,
        ':t1w' => $t1w,
        ':t1m' => $t1m,
    ]);
    $kwhSums = $costStmt->fetch() ?: ['kwh_1h' => 0, 'kwh_1d' => 0, 'kwh_1w' => 0, 'kwh_1m' => 0];

    $periodConfig = [
        '1h' => ['col' => 'kwh_1h', 'hours' => 1],
        '1d' => ['col' => 'kwh_1d', 'hours' => 24],
        '1w' => ['col' => 'kwh_1w', 'hours' => 168],
        '1m' => ['col' => 'kwh_1m', 'hours' => 720],
    ];

    $costs = [];
    foreach ($periodConfig as $key => $cfg) {
        $kwhVal = (float) $kwhSums[$cfg['col']];
        $costs[$key] = [
            'kwh'            => round($kwhVal, 4),
            'actual_cost'    => (int) round($kwhVal * $tariff),
            'projected_cost' => (int) round(($currentPower / 1000.0) * $cfg['hours'] * $tariff),
        ];
    }

    // 3. Agregasi grafik sesuai rentang waktu (WIB = UTC+7 = +25200 detik)
    $wibOffset = 25200;
    switch ($range) {
        case 'live':
            $since      = $now - 300; // 5 menit terakhir
            $bucketSize = 5;          // per 5 detik untuk pantauan langsung
            $labelMode  = 'second';
            break;
        case '1d':
            $since      = $t1d;
            $bucketSize = 3600;   // 1 jam
            $labelMode  = 'hour';
            break;
        case '1w':
            $since      = $t1w;
            $bucketSize = 86400;  // 1 hari
            $labelMode  = 'day';
            break;
        case '1m':
            $since      = $t1m;
            $bucketSize = 86400;  // 1 hari
            $labelMode  = 'day';
            break;
        case '1h':
        default:
            $since      = $t1h;
            $bucketSize = 120;    // 2 menit
            $labelMode  = 'minute';
            break;
    }

    $chartSql = "
        SELECT
            (((created_at + {$wibOffset}) / {$bucketSize}) * {$bucketSize}) - {$wibOffset} AS bucket_ts,
            COALESCE(SUM(kwh_delta), 0) AS total_kwh,
            COALESCE(AVG(power), 0) AS avg_power
        FROM readings
        WHERE created_at >= :since
        GROUP BY bucket_ts
        ORDER BY bucket_ts ASC
    ";
    $chartStmt = $pdo->prepare($chartSql);
    $chartStmt->execute([':since' => $since]);
    $rows = $chartStmt->fetchAll();

    $labels = [];
    $chartKwh = [];
    $chartPower = [];

    foreach ($rows as $row) {
        $ts = (int) $row['bucket_ts'];
        if ($labelMode === 'second') {
            $labels[] = date('H:i:s', $ts);
        } elseif ($labelMode === 'minute') {
            $labels[] = date('H:i', $ts);
        } elseif ($labelMode === 'hour') {
            $labels[] = date('H:00', $ts);
        } else {
            $labels[] = format_short_date_indo($ts);
        }
        $chartKwh[]   = round((float) $row['total_kwh'], 4);
        $chartPower[] = round((float) $row['avg_power'], 1);
    }

    json_response([
        'online'             => $online,
        'online_timeout_sec' => ONLINE_TIMEOUT_SEC,
        'last_update'        => $lastUpdate,
        'tariff'             => $tariff,
        'latest'             => $latest,
        'anomalies'          => $anomalies,
        'costs'              => $costs,
        'chart'              => [
            'labels' => $labels,
            'kwh'    => $chartKwh,
            'power'  => $chartPower,
        ],
    ], 200);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal mengambil statistik energi',
    ], 500);
}
