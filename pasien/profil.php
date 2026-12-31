<?php
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/database.php';

// Proteksi halaman profil.
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'pasien' ||
    empty($_SESSION['patient_id'])
) {
    header('Location: ../index.php');
    exit;
}

$error = '';
$success = '';

// Membuat token CSRF jika belum tersedia.
if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $patients = $db->selectCollection('patients');
    $patientId = new MongoDB\BSON\ObjectId($_SESSION['patient_id']);

    // Hanya akun pasien yang belum di-soft-delete yang boleh diakses.
    $activePatientFilter = [
        '_id' => $patientId,
        'is_deleted' => ['$ne' => true]
    ];

    $patient = $patients->findOne($activePatientFilter);

    if (!$patient) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    // Proses penyimpanan perubahan profil.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !hash_equals($_SESSION['csrf_token'], $submittedToken)
        ) {
            $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        } else {
            $nameInput = $_POST['name'] ?? '';
            $phoneInput = $_POST['phone'] ?? '';
            $emailInput = $_POST['email'] ?? '';

            if (
                !is_string($nameInput) ||
                !is_string($phoneInput) ||
                !is_string($emailInput)
            ) {
                $error = 'Format data yang dikirim tidak valid.';
            } else {
                $name = trim($nameInput);
                $phone = trim($phoneInput);
                $email = strtolower(trim($emailInput));

                if ($name === '' || $phone === '' || $email === '') {
                    $error = 'Semua kolom wajib diisi.';
                } elseif (strlen($name) > 100) {
                    $error = 'Nama maksimal 100 karakter.';
                } elseif (strlen($phone) > 20) {
                    $error = 'Nomor telepon maksimal 20 karakter.';
                } elseif (strlen($email) > 150) {
                    $error = 'Email maksimal 150 karakter.';
                } elseif (!preg_match("/^[\p{L}\s.'-]+$/u", $name)) {
                    $error = 'Nama mengandung karakter yang tidak valid.';
                } elseif (!preg_match('/^[0-9+\-\s()]+$/', $phone)) {
                    $error = 'Format nomor telepon tidak valid.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Format email tidak valid.';
                } else {
                    // Akun yang sudah dihapus tidak ikut dianggap memakai email.
                    $existingEmail = $patients->findOne([
                        'email' => $email,
                        '_id' => ['$ne' => $patientId],
                        'is_deleted' => ['$ne' => true]
                    ]);

                    if ($existingEmail) {
                        $error = 'Email sudah digunakan akun pasien lain.';
                    } else {
                        // Filter juga memastikan akun belum dihapus saat update.
                        $updateResult = $patients->updateOne(
                            $activePatientFilter,
                            ['$set' => [
                                'name' => $name,
                                'phone' => $phone,
                                'email' => $email
                            ]]
                        );

                        if ($updateResult->getMatchedCount() !== 1) {
                            $_SESSION = [];
                            session_destroy();
                            header('Location: ../index.php');
                            exit;
                        }
                       $_SESSION['patient_name'] = $name;

// Perbarui token CSRF setelah penyimpanan berhasil.
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$success = 'Profil berhasil diperbarui!';
                        // Ambil kembali data terbaru dari akun aktif.
                        $patient = $patients->findOne($activePatientFilter);

                        if (!$patient) {
                            $_SESSION = [];
                            session_destroy();
                            header('Location: ../index.php');
                            exit;
                        }
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('Profil pasien error: ' . $e->getMessage());
    http_response_code(500);
    die('Terjadi kesalahan saat memproses profil pasien. Silakan coba kembali.');
}

$pageTitle = 'Profil Pasien';
$active = 'profil';
$role = 'pasien';
$displayName = $patient->name ?? 'Pasien';

$name = htmlspecialchars($patient->name ?? '', ENT_QUOTES, 'UTF-8');
$phone = htmlspecialchars($patient->phone ?? '', ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars($patient->email ?? '', ENT_QUOTES, 'UTF-8');
$nik = htmlspecialchars($patient->nik ?? '', ENT_QUOTES, 'UTF-8');
$mrn = htmlspecialchars($patient->medical_record_number ?? '', ENT_QUOTES, 'UTF-8');

$initial = strtoupper(substr(trim($patient->name ?? 'P'), 0, 1));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Pasien | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-pasien.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
<span class="title-icon">👤</span>
                               <div>
                    <h1>Profil Pasien</h1>
                    <p class="muted">Informasi akun pasien SehatPlus.</p>
                </div>
            </div>

            <form class="panel form-panel" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="profile-avatar">
                    <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
                </div>

                <?php if ($error !== ''): ?>
                    <p class="demo-hint">
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endif; ?>

                <?php if ($success !== ''): ?>
                    <p class="demo-hint">
                        <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endif; ?>

                <div class="form-grid">

                    <div>
                        <label for="name">Nama Lengkap</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="<?= $name ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="phone">Nomor HP</label>
                        <input
                            id="phone"
                            name="phone"
                            type="text"
                            value="<?= $phone ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="email">Email</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="<?= $email ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="nik">NIK</label>
                        <input
                            id="nik"
                            type="text"
                            value="<?= $nik ?>"
                            readonly
                        >
                    </div>

                    <div>
                        <label for="mrn">Nomor Rekam Medis</label>
                        <input
                            id="mrn"
                            type="text"
                            value="<?= $mrn ?>"
                            readonly
                        >
                    </div>

                </div>

                <button class="btn btn-primary" type="submit">
                    Simpan Perubahan
                </button>

                <p class="demo-hint">
                    Data profil tersimpan secara langsung ke database MongoDB.
                </p>

            </form>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
