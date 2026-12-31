
<?php

require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/database.php';

// Jika admin sudah login, arahkan ke dashboard.
if (
    isset($_SESSION['role']) &&
    $_SESSION['role'] === 'admin' &&
    !empty($_SESSION['admin_id'])
) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

// Pengaturan pembatasan percobaan login.
$maxAttempts = 5;
$lockDuration = 900; // 15 menit

if (!isset($_SESSION['admin_login_attempts'])) {
    $_SESSION['admin_login_attempts'] = [];
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Buat token CSRF.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Pastikan input berupa string.
    if (
        !is_string($usernameInput) ||
        !is_string($passwordInput) ||
        !is_string($csrfToken)
    ) {
        $error = 'Input tidak valid.';
    } elseif (
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {

        $username = trim($usernameInput);
        $password = $passwordInput;

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } elseif (strlen($username) > 100 || strlen($password) > 1024) {
            $error = 'Username atau password tidak valid.';
        } else {

            // Bersihkan catatan percobaan yang sudah kedaluwarsa.
            $now = time();

            $_SESSION['admin_login_attempts'] = array_values(
                array_filter(
                    $_SESSION['admin_login_attempts'],
                    function ($attempt) use ($now, $lockDuration) {
                        return is_int($attempt) &&
                            ($now - $attempt) < $lockDuration;
                    }
                )
            );

            $attemptCount = count($_SESSION['admin_login_attempts']);

            if ($attemptCount >= $maxAttempts) {
                $remaining = $lockDuration -
                    ($now - min($_SESSION['admin_login_attempts']));

                if ($remaining > 0) {
                    $minutes = (int) ceil($remaining / 60);
                    $error = "Terlalu banyak percobaan login. Coba kembali dalam {$minutes} menit.";
                } else {
                    $_SESSION['admin_login_attempts'] = [];
                }
            }

            if ($error === '') {
                try {
                    $admins = $db->selectCollection('admins');

                    $admin = $admins->findOne([
                        'username' => $username,
                        'is_deleted' => ['$ne' => true]
                    ]);

                    if (
                        $admin &&
                        isset($admin->password) &&
                        is_string($admin->password) &&
                        password_verify($password, $admin->password)
                    ) {
                        // Regenerasi ID session setelah autentikasi.
                        session_regenerate_id(true);

                        // Hapus catatan percobaan login.
                        $_SESSION['admin_login_attempts'] = [];

                        // Perbarui token CSRF.
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        // Simpan informasi admin.
                        $_SESSION['admin_id'] = (string) $admin->_id;
                        $_SESSION['admin_name'] = $admin->name ?? $username;
                        $_SESSION['role'] = 'admin';

                        header('Location: dashboard.php');
                        exit;
                    }

                    // Catat percobaan login yang gagal.
                    $_SESSION['admin_login_attempts'][] = time();

                    $attemptCount = count($_SESSION['admin_login_attempts']);

                    if ($attemptCount >= $maxAttempts) {
                        $error = 'Terlalu banyak percobaan login. Silakan coba kembali dalam 15 menit.';
                    } else {
                        $remainingAttempts = $maxAttempts - $attemptCount;
                        $error = "Username atau password salah. Sisa percobaan: {$remainingAttempts}.";
                    }

                } catch (Throwable $e) {
                    error_log('Admin login error: ' . $e->getMessage());
                    $error = 'Login gagal. Silakan coba kembali.';
                }
            }
        }
    }
}

// Pastikan nilai username aman untuk ditampilkan kembali.
$oldUsername = isset($_POST['username']) &&
    is_string($_POST['username'])
    ? $_POST['username']
    : '';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="auth-page">

<main class="auth-shell">

    <section class="auth-visual">
        <div class="brand brand-light">
            <span class="brand-icon">✚</span>
            <span>SehatPlus</span>
        </div>

        <div class="visual-copy">
            <span class="eyebrow">PANEL PENGELOLAAN KLINIK</span>
            <h1>Kelola Layanan Dengan Mudah</h1>
            <p>Pengelolaan pasien dan antrean klinik dalam satu sistem.</p>
        </div>

        <div class="visual-shape"></div>
    </section>

    <section class="auth-form-wrap">
        <form class="auth-form" method="POST" action="">

            <div class="brand brand-blue">
                <span class="brand-icon">✚</span>
                <span>SehatPlus</span>
            </div>

            <h2>Login Admin</h2>
            <p class="muted">Masuk ke panel pengelolaan klinik</p>

            <?php if ($error !== ''): ?>
                <p class="status cancelled">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label>Username</label>
            <input
                type="text"
                name="username"
                required
                maxlength="100"
                autocomplete="username"
                placeholder="Masukkan username"
                value="<?= htmlspecialchars(
                    $oldUsername,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label>Password</label>
            <input
                type="password"
                name="password"
                required
                maxlength="1024"
                autocomplete="current-password"
                placeholder="Masukkan password"
            >

            <button type="submit" class="btn btn-primary btn-full">
                Masuk
            </button>

            <p class="form-note">
                <a href="../index.php">Kembali ke halaman pasien</a>
            </p>

        </form>
    </section>

</main>

<script src="../assets/js/script.js"></script>

</body>
</html>
