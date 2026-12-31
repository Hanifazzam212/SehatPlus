
<?php
require_once dirname(__DIR__) . '/config/session.php';

require_once dirname(__DIR__) . '/config/database.php';

// Pastikan pasien sudah login
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'pasien' ||
    empty($_SESSION['patient_id'])
) {
    header('Location: ../index.php');
    exit;
}

// Ambil data pasien dari MongoDB
try {
    $patients = $db->selectCollection('patients');

   $patient = $patients->findOne([
    '_id' => new MongoDB\BSON\ObjectId($_SESSION['patient_id']),
    'is_deleted' => ['$ne' => true]
]);
    if (!$patient) {
        session_unset();
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    $displayName = $patient->name;
    $medicalRecordNumber = $patient->medical_record_number;

} catch (Throwable $e) {
    error_log('Dashboard pasien error: ' . $e->getMessage());
    die('Data pasien gagal dimuat. Silakan coba kembali.');
}

// Ambil dokter aktif yang belum dihapus
$doctorList = [];

try {
    $doctorList = $db->selectCollection('doctors')->find(
        ['status' => 'aktif', 'is_deleted' => ['$ne' => true]],
        ['sort' => ['name' => 1]]
    )->toArray();
} catch (Throwable $e) {
    error_log('Jadwal dokter error: ' . $e->getMessage());
}

$pageTitle = 'Dashboard Pasien';
$active = 'dashboard';
$role = 'pasien';

$safeName = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
$safeMRN = htmlspecialchars($medicalRecordNumber, ENT_QUOTES, 'UTF-8');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pasien | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-pasien.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <section class="welcome-banner">
                <div>
                    <span class="eyebrow">SEHATPLUS • LAYANAN KLINIK</span>

                    <h1>
                        Halo, <?= $safeName ?>!<br>
                        Sehat lebih mudah,
                        antrean lebih tertib!
                    </h1>

                    <p>
                        Selamat datang kembali di layanan kesehatan digital SehatPlus.
                    </p>
                </div>

                <div class="doctor-illustration">🩺</div>
            </section>

            <div class="section-heading">
                <div>
                    <h2>Menu Utama</h2>
                    <p class="muted">
                        Pilih layanan yang ingin Anda gunakan.
                    </p>
                </div>
            </div>

            <div class="feature-grid">

                <a class="feature-card" href="pendaftaran.php">
                    <span class="feature-icon blue">✚</span>
                    <div>
                        <h3>Pendaftaran Online</h3>
                        <p>Daftar pemeriksaan sekarang</p>
                    </div>
                    <span class="card-arrow">→</span>
                </a>

                <a class="feature-card" href="riwayat.php">
                    <span class="feature-icon purple">◷</span>
                    <div>
                        <h3>Riwayat Antrean</h3>
                        <p>Lihat riwayat pendaftaran</p>
                    </div>
                    <span class="card-arrow">→</span>
                </a>

                <a class="feature-card" href="antrean.php">
                    <span class="feature-icon green">☷</span>
                    <div>
                        <h3>Nomor Antrean</h3>
                        <p>Pantau antrean Anda</p>
                    </div>
                    <span class="card-arrow">→</span>
                </a>

                <a class="feature-card" href="profil.php">
                    <span class="feature-icon orange">◎</span>
                    <div>
                        <h3>Profil</h3>
                        <p>Kelola informasi akun</p>
                    </div>
                    <span class="card-arrow">→</span>
                </a>

            </div>

            <div class="section-heading">
                <div>
                    <h2>Jadwal Dokter</h2>
                    <p class="muted">Dokter yang sedang aktif.</p>
                </div>
            </div>

            <div class="feature-grid">
                <?php if (empty($doctorList)): ?>
                    <p class="muted">Belum ada dokter yang tersedia.</p>
                <?php endif; ?>

                <?php foreach ($doctorList as $doctor): ?>
                    <div class="feature-card">
                        <span class="feature-icon blue">✚</span>
                        <div>
                            <h3><?= htmlspecialchars($doctor->name ?? '-', ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($doctor->specialization ?? '-', ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($doctor->clinic ?? '-', ENT_QUOTES, 'UTF-8') ?></p>
                            <p><?= htmlspecialchars(($doctor->schedule ?? '') ?: 'Jadwal belum diisi', ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="info-panel">
                <div>
                    <span class="small-muted">NOMOR REKAM MEDIS ANDA</span>
                    <h2><?= $safeMRN ?></h2>
                    <p class="muted">
                        Nomor identitas pasien SehatPlus
                    </p>
                </div>

                <a class="btn btn-outline" href="profil.php">
                    Lihat profil
                </a>
            </div>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
