<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

start_app_session();

// Jika mode Cloud aktif dan admin sudah login, langsung masuk ke dashboard
if (AUTH_REQUIRED && !empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// Pastikan CSRF token tersedia di session
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errorMessage = '';
$usernameVal  = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrfToken   = (string) ($_POST['csrf_token'] ?? '');
    $usernameVal = trim((string) ($_POST['username'] ?? ''));
    $passwordVal = (string) ($_POST['password'] ?? '');

    if (!hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
        $errorMessage = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($usernameVal === '' || $passwordVal === '') {
        $errorMessage = 'Username dan password wajib diisi.';
    } else {
        try {
            $pdo  = get_db();
            $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :u LIMIT 1');
            $stmt->execute([':u' => $usernameVal]);
            $user = $stmt->fetch();

            if ($user !== false && password_verify($passwordVal, (string) $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']    = (int) $user['id'];
                $_SESSION['username']   = (string) $user['username'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: index.php');
                exit;
            }

            $errorMessage = 'Username atau password salah.';
        } catch (Throwable $e) {
            $errorMessage = 'Terjadi gangguan pada server. Silakan coba beberapa saat lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk - Smart Energy</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/style.css') ?>">
  <script>
    window.__HERO_MASCOT_SVG =
      '<svg viewBox="0 0 180 135" fill="none" xmlns="http://www.w3.org/2000/svg">' +
        '<path d="M56 54 C36 32, 74 12, 90 40 C106 12, 144 32, 124 54 C112 66, 98 56, 90 48 C82 56, 68 66, 56 54 Z" fill="#E5F1FA" stroke="#3F5B72" stroke-width="5.5" stroke-linejoin="round"/>' +
        '<path d="M24 135 C24 80, 48 52, 90 52 C132 52, 156 80, 156 135 Z" fill="#FAF7EB" stroke="#3F5B72" stroke-width="5.5"/>' +
        '<rect x="64" y="84" width="11" height="20" rx="5.5" fill="#1A1D21"/>' +
        '<rect x="105" y="84" width="11" height="20" rx="5.5" fill="#1A1D21"/>' +
        '<path d="M77 109 Q90 122 103 109" stroke="#1A1D21" stroke-width="5.5" stroke-linecap="round" fill="none"/>' +
        '<circle cx="52" cy="104" r="6" fill="#A7CBE8" opacity="0.75"/>' +
        '<circle cx="128" cy="104" r="6" fill="#A7CBE8" opacity="0.75"/>' +
      '</svg>';
  </script>
</head>
<body class="login-body">

  <main class="login-shell">
    <header class="login-hero">
      <div class="login-brand">Smart Energy</div>
      <p class="login-tagline">Pantau Pemakaian &amp; Biaya Listrik</p>

      <!-- Maskot mengintip (PNG jika tersedia di assets/img/mascot-hero.png, fallback SVG) -->
      <div id="login-mascot" class="login-mascot-wrap" aria-hidden="true">
        <img
          src="assets/img/mascot-hero.png"
          alt="Maskot Smart Energy"
          onerror="this.parentNode.innerHTML = window.__HERO_MASCOT_SVG"
        >
      </div>
    </header>

    <section class="login-form-area">
      <h1 class="login-heading">Masuk Akun</h1>
      <p class="login-sub">Masukkan username dan password untuk membuka aplikasi</p>

      <?php if (!AUTH_REQUIRED): ?>
        <div class="alert-box is-info">
          Login sedang tidak diwajibkan. Anda bisa langsung buka
          <a href="index.php" style="text-decoration: underline; font-weight: 700;">Halaman Utama</a>.
        </div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert-box is-error" role="alert">
          <?= e($errorMessage) ?>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e((string) $_SESSION['csrf_token']) ?>">

        <div class="form-group">
          <label for="username" class="form-label">Username</label>
          <input
            id="username"
            name="username"
            type="text"
            class="form-input"
            value="<?= e($usernameVal) ?>"
            placeholder="Ketik username"
            autocomplete="username"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <input
            id="password"
            name="password"
            type="password"
            class="form-input"
            placeholder="Ketik password"
            autocomplete="current-password"
            required
          >
        </div>

        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
      </form>

      <p class="login-footer-note">
        Smart Energy &bull; Pemantau Listrik Harian
      </p>
    </section>
  </main>
</body>
</html>
