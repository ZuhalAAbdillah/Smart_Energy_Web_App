<?php
declare(strict_types=1);

/**
 * GET / POST api/settings.php
 * Mengambil dan memperbarui tarif listrik PLN (Rp/kWh).
 * Kontrak: docs/03_API_CONTRACT.md
 */

require_once __DIR__ . '/../config.php';

require_auth_api();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = get_db();

    if ($method === 'GET') {
        json_response([
            'tariff' => get_tariff($pdo),
        ], 200);
    }

    if ($method === 'POST') {
        $input = read_json_input();
        require_csrf_api($input);

        if (!isset($input['tariff']) || !is_numeric($input['tariff'])) {
            json_response([
                'status'  => 'error',
                'message' => 'Field tariff wajib berupa angka valid',
            ], 400);
        }

        $tariff = (float) $input['tariff'];
        if (!is_finite($tariff) || $tariff <= 0 || $tariff > 100000) {
            json_response([
                'status'  => 'error',
                'message' => 'Tarif listrik harus berada di antara Rp 1 s.d. Rp 100.000 / kWh',
            ], 400);
        }

        $rounded = round($tariff, 2);
        set_setting($pdo, 'tariff', number_format($rounded, 2, '.', ''));

        json_response([
            'status' => 'ok',
            'tariff' => $rounded,
        ], 200);
    }

    json_response([
        'status'  => 'error',
        'message' => 'Method tidak didukung',
    ], 405);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal memproses pengaturan tarif',
    ], 500);
}
