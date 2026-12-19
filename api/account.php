<?php
declare(strict_types=1);

/**
 * POST api/account.php
 * Mengubah password (dan opsional username) akun admin dengan verifikasi password lama + CSRF + Auth.
 */

require_once __DIR__ . '/../config.php';

require_auth_api();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response([
        'status'  => 'error',
        'message' => 'Gunakan method POST',
    ], 405);
}

try {
    $input = read_json_input();
    require_csrf_api($input);

    $currentPassword = (string) ($input['current_password'] ?? '');
    $newPassword     = (string) ($input['new_password'] ?? '');
    $confirmPassword = (string) ($input['confirm_password'] ?? '');
    $newUsername     = trim((string) ($input['new_username'] ?? ''));

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        json_response([
            'status'  => 'error',
            'message' => 'Password lama, password baru, dan konfirmasi wajib diisi.',
        ], 400);
    }

    if (strlen($newPassword) < 6) {
        json_response([
            'status'  => 'error',
            'message' => 'Password baru minimal terdiri dari 6 karakter.',
        ], 400);
    }

    if ($newPassword !== $confirmPassword) {
        json_response([
            'status'  => 'error',
            'message' => 'Konfirmasi password baru tidak cocok.',
        ], 400);
    }

    if ($newUsername !== '' && !preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $newUsername)) {
        json_response([
            'status'  => 'error',
            'message' => 'Username harus 3–32 karakter (hanya huruf, angka, titik, strip, atau underscore).',
        ], 400);
    }

    $pdo = get_db();
    start_app_session();

    // Ambil akun admin aktif dari session, atau akun pertama jika mode lokal
    $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    if ($userId > 0) {
        $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
    } else {
        $user = $pdo->query('SELECT id, username, password_hash FROM users ORDER BY id ASC LIMIT 1')->fetch();
    }

    if ($user === false) {
        json_response([
            'status'  => 'error',
            'message' => 'Akun admin tidak ditemukan di database.',
        ], 404);
    }

    if (!password_verify($currentPassword, (string) $user['password_hash'])) {
        json_response([
            'status'  => 'error',
            'message' => 'Password lama salah.',
        ], 400);
    }

    $targetUsername = $newUsername !== '' ? $newUsername : (string) $user['username'];

    // Cek bentrok jika username diganti
    if ($targetUsername !== (string) $user['username']) {
        $dupStmt = $pdo->prepare('SELECT id FROM users WHERE username = :u AND id != :id LIMIT 1');
        $dupStmt->execute([
            ':u'  => $targetUsername,
            ':id' => (int) $user['id'],
        ]);
        if ($dupStmt->fetch() !== false) {
            json_response([
                'status'  => 'error',
                'message' => 'Username tersebut sudah digunakan.',
            ], 409);
        }
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $upd     = $pdo->prepare('UPDATE users SET username = :u, password_hash = :p WHERE id = :id');
    $upd->execute([
        ':u'  => $targetUsername,
        ':p'  => $newHash,
        ':id' => (int) $user['id'],
    ]);

    if (!empty($_SESSION['user_id'])) {
        session_regenerate_id(true);
        $_SESSION['username'] = $targetUsername;
    }

    json_response([
        'status'   => 'ok',
        'message'  => 'Username dan password berhasil diganti.',
        'username' => $targetUsername,
    ], 200);
} catch (Throwable $e) {
    json_response([
        'status'  => 'error',
        'message' => 'Gagal memperbarui akun admin',
    ], 500);
}
