
<?php
require_once dirname(__DIR__) . '/config/session.php';

require_once dirname(__DIR__) . '/config/database.php';

// Proteksi halaman pasien
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'pasien' ||
    empty($_SESSION['patient_id'])
) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Riwayat Pendaftaran';
$active = 'riwayat';
$role = 'pasien';

try {
   $patients = $db->selectCollection('patients');
$appointments = $db->selectCollection('appointments');

try {
    $patientId = new MongoDB\BSON\ObjectId($_SESSION['patient_id']);
} catch (Throwable $e) {
    session_unset();
    session_destroy();
    header('Location: ../index.php');
    exit;
}

$patient = $patients->findOne([
    '_id' => $patientId,
    'is_deleted' => ['$ne' => true]
]);
    if (!$patient) {
        session_unset();
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    $displayName = $patient->name;

    // Ambil hanya riwayat milik pasien yang sedang login
    $history = $appointments->find(
        ['patient_id' => $patientId],
        [
            'sort' => [
                'created_at' => -1
            ]
        ]
    );

} catch (Throwable $e) {
    error_log('Riwayat pendaftaran error: ' . $e->getMessage());
    die('Riwayat pendaftaran gagal dimuat. Silakan coba kembali.');
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatStatus($status) {
    $statuses = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Diproses',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $statuses[$status] ?? ucfirst((string)$status);
}

function statusClass($status) {
    $classes = [
        'menunggu' => 'waiting',
        'diproses' => 'waiting',
        'selesai' => 'done',
        'dibatalkan' => 'cancelled'
    ];

    return $classes[$status] ?? 'waiting';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pendaftaran | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-pasien.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">◷</span>
                <div>
                    <h1>Riwayat Pendaftaran</h1>
                    <p class="muted">
                        Daftar pemeriksaan yang pernah Anda daftarkan.
                    </p>
                </div>
            </div>

            <div class="panel">

                <div class="table-wrap">

                    <table>

                        <thead>
                            <tr>
                                <th>Nomor Antrean</th>
                                <th>Tanggal</th>
                                <th>Layanan</th>
                                <th>Dokter</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php
                        $hasHistory = false;

                        foreach ($history as $item):
                            $hasHistory = true;

                            $date = $item->visit_date ?? '-';
                            $dateFormatted = '-';

                            if ($date !== '-') {
                                $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

                                if ($dateObject) {
                                    $dateFormatted = $dateObject->format('d F Y');
                                }
                            }

                            $status = $item->status ?? 'menunggu';
                        ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?= h($item->queue_number ?? '-') ?>
                                    </strong>
                                </td>

                                <td><?= h($dateFormatted) ?></td>

                                <td><?= h($item->clinic ?? '-') ?></td>

                                <td><?= h($item->doctor ?? '-') ?></td>

                                <td>
                                    <span class="status <?= h(statusClass($status)) ?>">
                                        <?= h(formatStatus($status)) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$hasHistory): ?>

                            <tr>
                                <td colspan="5" style="text-align:center; padding:30px;">
                                    Belum ada riwayat pendaftaran.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <p class="demo-hint">
                    Riwayat pendaftaran ditampilkan berdasarkan akun pasien yang sedang login.
                </p>

            </div>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
