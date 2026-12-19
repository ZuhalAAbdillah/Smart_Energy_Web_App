<?php
declare(strict_types=1);

/**
 * POST api/ingest.php
 * Endpoint penerima data sensor dari ESP32-S3 (dilindungi X-API-Key).
 * Kontrak: docs/03_API_CONTRACT.md
 */

require_once __DIR__ . '/../config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response([
        'status'  => 'error',
        'message' => 'Gunakan method POST',
    ], 405);
}

$input = read_json_input();

// Validasi API Key (Header X-API-Key atau field body api_key)
$providedKey = get_request_header('X-API-Key') ?? (isset($input['api_key']) ? trim((string) $input['api_key']) : '');
if ($providedKey === '' || !hash_equals(API_KEY, $providedKey)) {
    json_response([
        'status'  => 'error',
        'message' => 'API Key tidak valid',
    ], 401);
}

// Validasi field wajib: voltage dan current
if (
    !isset($input['voltage']) || !is_numeric($input['voltage']) ||
    !isset($input['current']) || !is_numeric($input['current'])
) {
    json_response([
        'status'  => 'error',
        'message' => 'Field voltage dan current wajib diisi',
    ], 400);
}

$voltage = (float) $input['voltage'];
$current = (float) $input['current'];

if (!is_finite($voltage) || !is_finite($current) || $voltage < 0 || $current < 0) {
    json_response([
        'status'  => 'error',
        'message' => 'Nilai voltage dan current harus angka valid non-negatif',
    ], 400);
}

// Field opsional dengan default sensor-agnostic
$frequency = (isset($input['frequency']) && is_numeric($input['frequency']) && (float) $input['frequency'] > 0)
    ? (float) $input['frequency']
    : 50.0;

$pf = (isset($input['pf']) && is_numeric($input['pf']))
    ? max(0.0, min(1.0, (float) $input['pf']))
    : 1.0;

$power = (isset($input['power']) && is_numeric($input['power']) && (float) $input['power'] >= 0)
    ? (float) $input['power']
    : round($voltage * $current * $pf, 2);

$rawKwh = (isset($input['kwh']) && is_numeric($input['kwh']) && (float) $input['kwh'] >= 0)
    ? (float) $input['kwh']
    : 0.0;

$now = time();

try {
    $pdo = get_db();

    // Ambil pembacaan terakhir untuk menghitung kwh_delta (anti-error saat reset sensor)
    $last = $pdo->query('SELECT id, power, kwh, created_at FROM readings ORDER BY id DESC LIMIT 1')->fetch();

    $kwhDelta = 0.0;
    if ($last) {
        $lastKwh   = (float) $last['kwh'];
        $lastPower = (float) $last['power'];
        $dt        = $now - (int) $last['created_at'];

        if ($rawKwh > 0 && $lastKwh > 0 && $rawKwh >= $lastKwh) {
            $kwhDelta = $rawKwh - $lastKwh;
        } elseif ($dt >= 1 && $dt <= 600) {
            $kwhDelta = ((($power + $lastPower) / 2.0) * $dt) / 3600000.0;
        }
    }

    $kwhDelta  = max(0.0, round($kwhDelta, 6));
    $storedKwh = ($rawKwh > 0)
        ? round($rawKwh, 6)
        : ($last ? round((float) $last['kwh'] + $kwhDelta, 6) : 0.0);

    $stmt = $pdo->prepare(
        'INSERT INTO readings (voltage, current, power, kwh, kwh_delta, frequency, pf, created_at)
         VALUES (:voltage, :current, :power, :kwh, :kwh_delta, :frequency, :pf, :created_at)'
    );
    $stmt->execute([
        ':voltage'    => round($voltage, 2),
        ':current'    => round($current, 4),
        ':power'      => round($power, 2),
        ':kwh'        => $storedKwh,
        ':kwh_delta'  => $kwhDelta,
        ':frequency'  => round($frequency, 2),
        ':pf'         => round($pf, 3),
        ':created_at' => $now,
    ]);

    $insertedId = (int) $pdo->lastInsertId();

    // Auto-cleanup data > 35 hari (peluang 1 dari 200 request)
    if (mt_rand(1, 200) === 1) {
        $cutoff = $now - (RETENTION_DAYS * 86400);
        $delStmt = $pdo->prepare('DELETE FROM readings WHERE created_at < :cutoff');
        $delStmt->execute([':cutoff' => $cutoff]);
    }

    json_response([
        'status'    => 'ok',
        'id'        => $insertedId,
        'kwh_delta' => $kwhDelta,
        'timestamp' => $now,
    ], 201);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal menyimpan data sensor',
    ], 500);
}
