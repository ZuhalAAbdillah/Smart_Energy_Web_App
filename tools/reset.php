<?php
declare(strict_types=1);

/**
 * tools/reset.php
 * Mengosongkan total database (readings & device_sessions) agar benar-benar bersih (0 data)
 * sebelum dihubungkan ke perangkat ESP32-S3 asli atau sebelum deploy production.
 *
 * Akun login admin (users) dan pengaturan tarif PLN (settings) TETAP AMAN.
 *
 * Cara pakai:
 * - Terminal: php tools/reset.php
 * - Terminal (+ reset tarif ke default): php tools/reset.php --reset-tariff
 * - Browser : tools/reset.php?confirm=RESET  (wajib login jika AUTH_REQUIRED = true)
 */

require_once __DIR__ . '/../config.php';

$isCli = (PHP_SAPI === 'cli');
$resetTariff = false;

if ($isCli) {
    $args = $_SERVER['argv'] ?? [];
    $resetTariff = in_array('--reset-tariff', $args, true);
} else {
    require_auth_page();
    header('Content-Type: text/plain; charset=utf-8');

    $confirm = strtoupper(trim((string) ($_GET['confirm'] ?? '')));
    if ($confirm !== 'RESET') {
        http_response_code(400);
        echo "=== KONFIRMASI RESET DATABASE ===\n";
        echo "Demi keamanan, buka URL berikut untuk mengosongkan seluruh data:\n";
        echo "  tools/reset.php?confirm=RESET\n\n";
        echo "Atau tambahkan &reset_tariff=1 jika ingin ikut mengembalikan tarif PLN ke default.\n";
        exit;
    }
    $resetTariff = !empty($_GET['reset_tariff']);
}

try {
    $pdo    = get_db();
    $result = reset_energy_database($pdo, $resetTariff);

    echo "=== RESET DATABASE BERHASIL ===\n";
    echo "Database           : " . DB_PATH . "\n";
    echo "Readings dihapus   : {$result['deleted_readings']} baris (sekarang: 0)\n";
    echo "Sesi alat dihapus  : {$result['deleted_sessions']} sesi (sekarang: 0)\n";
    echo "Tarif PLN aktif    : Rp " . number_format((float) $result['tariff'], 2, ',', '.') . " / kWh"
        . ($result['tariff_reset'] ? " (direset ke default)" : " (dipertahankan)") . "\n";
    echo "Akun admin (users) : Dipertahankan (aman)\n";
    echo "Ukuran DB sekarang : {$result['db_size_kb']} KB\n";
    echo "Waktu reset        : {$result['reset_at']} WIB\n";
} catch (Throwable $e) {
    if (!$isCli) {
        http_response_code(500);
    }
    echo "GAGAL RESET DATABASE: " . $e->getMessage() . "\n";
    exit(1);
}
