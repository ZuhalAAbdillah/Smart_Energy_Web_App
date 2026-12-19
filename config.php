<?php
declare(strict_types=1);

/**
 * Smart Energy Monitor — Konfigurasi Utama, Koneksi SQLite PDO & Helper
 * Kompatibel PHP 8.0+ | Zero-Build | Native PHP + SQLite3 (WAL Mode)
 */

date_default_timezone_set('Asia/Jakarta');

// =========================================================================
// 1. KONFIGURASI APLIKASI (Ubah saat deploy ke Cloud Hosting)
// =========================================================================

// API Key untuk autentikasi POST dari ESP32-S3 (wajib diganti di production)
define('API_KEY', 'ESP32S3_RAHASIA_2026');

// Sakelar Autentikasi Dashboard:
// false = Mode Lokal / Pameran Kampus (langsung buka tanpa login)
// true  = Mode Siap Deploy / Cloud (wajib login admin)
define('AUTH_REQUIRED', true);

// Default akun admin saat pertama kali database dibuat
define('DEFAULT_ADMIN_USER', 'admin');
define('DEFAULT_ADMIN_PASS', 'admin123');

// Parameter operasional & deteksi
define('DEFAULT_TARIFF', 1444.70);   // Tarif PLN default (Rp/kWh)
define('ONLINE_TIMEOUT_SEC', 15);    // Status Online jika data terakhir <= 15 detik (mode realtime)
define('RETENTION_DAYS', 35);        // Auto-cleanup data lebih tua dari 35 hari
define('DB_PATH', __DIR__ . '/data/energy.sqlite');

// Ambang batas anomali kelistrikan (sesuai docs/02_PRD.md)
define('THRESHOLD_VOLTAGE_MIN', 200.0);
define('THRESHOLD_VOLTAGE_MAX', 240.0);
define('THRESHOLD_PF_MIN', 0.80);
define('THRESHOLD_PF_MIN_CURRENT', 0.05);
define('THRESHOLD_FREQ_MIN', 49.0);
define('THRESHOLD_FREQ_MAX', 51.0);

// =========================================================================
// 2. KONEKSI DATABASE SQLITE (PDO + WAL MODE + AUTO-CREATE TABEL)
// =========================================================================

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dataDir = dirname(DB_PATH);
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0755, true);
    }

    // Proteksi otomatis folder data/ bila belum ada .htaccess
    $htaccessPath = $dataDir . '/.htaccess';
    if (!is_file($htaccessPath)) {
        @file_put_contents(
            $htaccessPath,
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );
    }

    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    init_db($pdo);
    return $pdo;
}

function init_db(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS readings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            voltage REAL NOT NULL,
            current REAL NOT NULL,
            power REAL NOT NULL,
            kwh REAL NOT NULL,
            kwh_delta REAL NOT NULL DEFAULT 0,
            frequency REAL NOT NULL,
            pf REAL NOT NULL,
            created_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_readings_created_at ON readings(created_at);

        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS device_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            device_name TEXT NOT NULL,
            notes TEXT DEFAULT '',
            started_at INTEGER NOT NULL,
            ended_at INTEGER DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'active',
            avg_power REAL DEFAULT 0,
            peak_power REAL DEFAULT 0,
            avg_pf REAL DEFAULT 0,
            total_kwh REAL DEFAULT 0
        );
        CREATE INDEX IF NOT EXISTS idx_sessions_status ON device_sessions(status);

        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL
        );
    ");

    // Seed tarif default jika belum ada
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:key, :val)');
    $stmt->execute([
        ':key' => 'tariff',
        ':val' => number_format(DEFAULT_TARIFF, 2, '.', ''),
    ]);

    // Seed akun admin default jika tabel users masih kosong
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $insertUser = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (:u, :p)');
        $insertUser->execute([
            ':u' => DEFAULT_ADMIN_USER,
            ':p' => password_hash(DEFAULT_ADMIN_PASS, PASSWORD_DEFAULT),
        ]);
    }
}

// =========================================================================
// 3. HELPER PENGATURAN, FORMATTER & DETEKSI ANOMALI
// =========================================================================

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE key = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $val = $stmt->fetchColumn();
    return $val !== false ? (string) $val : $default;
}

function set_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (key, value) VALUES (:key, :val)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value'
    );
    $stmt->execute([':key' => $key, ':val' => $value]);
}

function get_tariff(PDO $pdo): float
{
    $raw = get_setting($pdo, 'tariff', (string) DEFAULT_TARIFF);
    $val = (float) $raw;
    return $val > 0 ? round($val, 2) : DEFAULT_TARIFF;
}

function format_wib_indo(int $timestamp): string
{
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $d = (int) date('j', $timestamp);
    $m = $months[(int) date('n', $timestamp)] ?? date('M', $timestamp);
    $y = date('Y', $timestamp);
    $t = date('H:i:s', $timestamp);
    return sprintf('%02d %s %s %s', $d, $m, $y, $t);
}

function format_short_date_indo(int $timestamp): string
{
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $d = (int) date('j', $timestamp);
    $m = $months[(int) date('n', $timestamp)] ?? date('M', $timestamp);
    return sprintf('%02d %s', $d, $m);
}

/**
 * Evaluasi anomali kelistrikan berdasarkan pembacaan terakhir.
 * Mengembalikan array daftar anomali (kosong jika semua normal).
 */
function evaluate_anomalies(?array $reading): array
{
    if (!$reading) {
        return [];
    }

    $anomalies = [];
    $voltage   = (float) ($reading['voltage'] ?? 0);
    $current   = (float) ($reading['current'] ?? 0);
    $frequency = (float) ($reading['frequency'] ?? 50.0);
    $pf        = (float) ($reading['pf'] ?? 1.0);

    if ($voltage > 0 && $voltage < THRESHOLD_VOLTAGE_MIN) {
        $anomalies[] = [
            'code'    => 'UNDERVOLTAGE',
            'level'   => $voltage < 185.0 ? 'danger' : 'warning',
            'message' => sprintf('Listrik sedang drop (%.1f V, normalnya di atas %.0f V).', $voltage, THRESHOLD_VOLTAGE_MIN),
        ];
    } elseif ($voltage > THRESHOLD_VOLTAGE_MAX) {
        $anomalies[] = [
            'code'    => 'OVERVOLTAGE',
            'level'   => 'danger',
            'message' => sprintf('Tegangan terlalu tinggi (%.1f V, batas aman %.0f V). Hati-hati alat bisa rusak.', $voltage, THRESHOLD_VOLTAGE_MAX),
        ];
    }

    if ($current > THRESHOLD_PF_MIN_CURRENT && $pf < THRESHOLD_PF_MIN) {
        $anomalies[] = [
            'code'    => 'LOW_PF',
            'level'   => 'warning',
            'message' => sprintf('Aliran listrik kurang hemat (efisiensi %d%%, bagusnya 80%% ke atas).', (int) round($pf * 100)),
        ];
    }

    if ($frequency > 0 && ($frequency < THRESHOLD_FREQ_MIN || $frequency > THRESHOLD_FREQ_MAX)) {
        $anomalies[] = [
            'code'    => 'UNSTABLE_FREQ',
            'level'   => 'warning',
            'message' => sprintf('Aliran listrik kurang stabil (%.1f Hz, normalnya %.0f-%.0f Hz).', $frequency, THRESHOLD_FREQ_MIN, THRESHOLD_FREQ_MAX),
        ];
    }

    return $anomalies;
}

// =========================================================================
// 4. HELPER HTTP, JSON, SESSION & KEAMANAN
// =========================================================================

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function json_response(array $payload, int $statusCode = 200): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function get_request_header(string $name): ?string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$serverKey]) && $_SERVER[$serverKey] !== '') {
        return trim((string) $_SERVER[$serverKey]);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string) $k, $name) === 0) {
                return trim((string) $v);
            }
        }
    }
    return null;
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function is_authenticated(): bool
{
    if (!AUTH_REQUIRED) {
        return true;
    }
    start_app_session();
    return !empty($_SESSION['user_id']);
}

function require_auth_page(): void
{
    if (!is_authenticated()) {
        header('Location: login.php');
        exit;
    }
}

function require_auth_api(): void
{
    if (!is_authenticated()) {
        json_response([
            'status'  => 'error',
            'message' => 'Silakan login terlebih dahulu',
        ], 401);
    }
}

function get_csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf_api(?array $input = null): void
{
    start_app_session();
    $expected = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])
        ? $_SESSION['csrf_token']
        : '';

    $provided = get_request_header('X-CSRF-Token')
        ?? (is_array($input) && isset($input['csrf_token']) ? trim((string) $input['csrf_token']) : '');

    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        json_response([
            'status'  => 'error',
            'message' => 'Sesi halaman sudah habis. Silakan muat ulang halaman lalu coba lagi.',
        ], 403);
    }
}

/**
 * Mengosongkan seluruh data pembacaan sensor dan sesi perangkat hingga benar-benar bersih (0 baris).
 * Akun admin (users) tetap dipertahankan agar tidak terkunci; tarif PLN opsional ikut direset.
 */
function reset_energy_database(PDO $pdo, bool $resetTariff = false): array
{
    $readingsCount = (int) $pdo->query('SELECT COUNT(*) FROM readings')->fetchColumn();
    $sessionsCount = (int) $pdo->query('SELECT COUNT(*) FROM device_sessions')->fetchColumn();

    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM readings');
        $pdo->exec('DELETE FROM device_sessions');

        // Reset auto-increment ID agar mulai dari 1 lagi
        $hasSeq = (int) $pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
        )->fetchColumn();
        if ($hasSeq > 0) {
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('readings', 'device_sessions')");
        }

        if ($resetTariff) {
            set_setting($pdo, 'tariff', number_format(DEFAULT_TARIFF, 2, '.', ''));
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Rapikan ukuran fisik file SQLite (harus dijalankan di luar transaksi)
    try {
        $pdo->exec('VACUUM');
        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    } catch (Throwable $e) {
        // Abaikan jika sedang sibuk; data tetap sudah bersih
    }

    clearstatcache(true, DB_PATH);
    $sizeBytes = is_file(DB_PATH) ? (int) filesize(DB_PATH) : 0;

    return [
        'deleted_readings' => $readingsCount,
        'deleted_sessions' => $sessionsCount,
        'tariff_reset'     => $resetTariff,
        'tariff'           => get_tariff($pdo),
        'db_size_bytes'    => $sizeBytes,
        'db_size_kb'       => round($sizeBytes / 1024, 1),
        'reset_at'         => format_wib_indo(time()),
    ];
}
