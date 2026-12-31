
<?php
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/database.php';

// Jika pasien sudah login dengan session yang valid.
if (
    isset($_SESSION['role']) &&
    $_SESSION['role'] === 'pasien' &&
    !empty($_SESSION['patient_id']) &&
    preg_match('/^[a-f0-9]{24}$/i', (string) $_SESSION['patient_id'])
) {
    header('Location: pasien/dashboard.php');
    exit;
}

$error = '';

// Pengaturan pembatasan percobaan login.
$maxAttempts = 5;
$lockDuration = 900; // 15 menit

if (!isset($_SESSION['patient_login_attempts'])) {
    $_SESSION['patient_login_attempts'] = [];
}

// Membuat CSRF token.
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    // Validasi CSRF.
    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $identityInput = $_POST['identity'] ?? '';
        $passwordInput = $_POST['password'] ?? '';

        // Validasi tipe input.
        if (
            !is_string($identityInput) ||
            !is_string($passwordInput)
        ) {
            $error = 'Format data yang dikirim tidak valid.';

        } else {

            $identity = trim($identityInput);
            $password = $passwordInput;

            if ($identity === '' || $password === '') {
                $error = 'Nomor rekam medis/NIK dan password wajib diisi.';

            } elseif (
                strlen($identity) > 100 ||
                strlen($password) > 72
            ) {
                $error = 'Format data login tidak valid.';

            } else {

                // Bersihkan catatan percobaan yang sudah kedaluwarsa.
                $now = time();

                $_SESSION['patient_login_attempts'] = array_values(
                    array_filter(
                        $_SESSION['patient_login_attempts'],
                        function ($attempt) use ($now, $lockDuration) {
                            return is_int($attempt) &&
                                ($now - $attempt) < $lockDuration;
                        }
                    )
                );

                $attemptCount = count(
                    $_SESSION['patient_login_attempts']
                );

                if ($attemptCount >= $maxAttempts) {

                    $remaining = $lockDuration -
                        ($now - min($_SESSION['patient_login_attempts']));

                    if ($remaining > 0) {
                        $minutes = (int) ceil($remaining / 60);

                        $error = "Terlalu banyak percobaan login. Coba kembali dalam {$minutes} menit.";
                    } else {
                        $_SESSION['patient_login_attempts'] = [];
                    }
                }

                if ($error === '') {

                    try {
                        $patients = $db->selectCollection('patients');

                        // Cari pasien berdasarkan NIK atau nomor rekam medis.
                        // Akun yang sudah di-soft-delete tidak dapat login.
                        $patient = $patients->findOne([
                            '$and' => [
                                [
                                    '$or' => [
                                        ['nik' => $identity],
                                        [
                                            'medical_record_number' =>
                                                strtoupper($identity)
                                        ]
                                    ]
                                ],
                                [
                                    'is_deleted' => ['$ne' => true]
                                ]
                            ]
                        ]);

                        if (
                            $patient &&
                            isset($patient->password) &&
                            is_string($patient->password) &&
                            password_verify(
                                $password,
                                $patient->password
                            )
                        ) {

                            // Regenerasi ID session setelah login.
                            session_regenerate_id(true);

                            // Hapus catatan percobaan login.
                            $_SESSION['patient_login_attempts'] = [];

                            // Perbarui token CSRF.
                            $_SESSION['csrf_token'] =
                                bin2hex(random_bytes(32));

                            // Simpan informasi pasien.
                            $_SESSION['patient_id'] = (string) $patient->_id;
                            $_SESSION['patient_name'] = $patient->name ?? 'Pasien';
                            $_SESSION['medical_record_number'] =
                                $patient->medical_record_number ?? '';
                            $_SESSION['role'] = 'pasien';

                            header('Location: pasien/dashboard.php');
                            exit;

                        } else {

                            // Catat percobaan login yang gagal.
                            $_SESSION['patient_login_attempts'][] = time();

                            $attemptCount = count(
                                $_SESSION['patient_login_attempts']
                            );

                            if ($attemptCount >= $maxAttempts) {
                                $error = 'Terlalu banyak percobaan login. Silakan coba kembali dalam 15 menit.';
                            } else {
                                $remainingAttempts =
                                    $maxAttempts - $attemptCount;

                                $error = "Nomor rekam medis/NIK atau password salah. Sisa percobaan: {$remainingAttempts}.";
                            }
                        }

                    } catch (Throwable $e) {
                        error_log(
                            'Patient login error: ' . $e->getMessage()
                        );

                        $error = 'Login gagal. Silakan coba kembali.';
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Pasien | SehatPlus</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="auth-page">

<main class="auth-shell">

    <section class="auth-visual">
        <div class="brand brand-light">
            <span class="brand-icon">✚</span>
            <span>SehatPlus</span>
        </div>

        <div class="visual-copy">
            <span class="eyebrow">LAYANAN KESEHATAN DIGITAL</span>
            <h1>Melayani Dengan Sepenuh Hati</h1>
            <p>
                Akses layanan kesehatan lebih mudah melalui sistem
                pendaftaran dan antrean online.
            </p>
        </div>

        <div class="visual-shape"></div>
    </section>

    <section class="auth-form-wrap">

        <form class="auth-form" action="" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <div class="brand brand-blue">
                <span class="brand-icon">✚</span>
                <span>SehatPlus</span>
            </div>

            <h2>Login Pasien</h2>
            <p class="muted">Masuk untuk melanjutkan layanan</p>

            <?php if ($error !== ''): ?>
                <p class="demo-hint">
                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>
            <?php endif; ?>

            <label for="identity">Nomor rekam medis / NIK</label>

            <input
                id="identity"
                name="identity"
                type="text"
                maxlength="100"
                placeholder="Masukkan nomor rekam medis atau NIK"
                autocomplete="username"
                required
            >

            <label for="password">Password</label>

            <input
                id="password"
                name="password"
                type="password"
                maxlength="72"
                placeholder="Masukkan password"
                autocomplete="current-password"
                required
            >

            <button class="btn btn-primary btn-full" type="submit">
                Masuk
            </button>

            <p class="form-note">
                Belum punya akun? <a href="register.php">Daftar di sini</a>
            </p>

        </form>

    </section>

</main>

<script src="assets/js/script.js"></script>

</body>
</html>
