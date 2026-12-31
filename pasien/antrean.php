
<?php
require_once dirname(__DIR__) . '/config/session.php';

require_once dirname(__DIR__) . '/config/database.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'pasien' ||
    empty($_SESSION['patient_id'])
) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Nomor Antrean';
$active = 'antrean';
$role = 'pasien';

$today = date('Y-m-d');

try {
    $patientId = new MongoDB\BSON\ObjectId($_SESSION['patient_id']);

    $patients = $db->selectCollection('patients');
    $appointments = $db->selectCollection('appointments');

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

    // Ambil pendaftaran pasien yang belum lewat dan belum dibatalkan
    $myAppointment = $appointments->findOne(
        [
            'patient_id' => $patientId,
            'visit_date' => ['$gte' => $today],
            'status' => ['$ne' => 'dibatalkan']
        ],
        [
            'sort' => [
                'visit_date' => 1,
                'created_at' => -1
            ]
        ]
    );

    $queueRows = [];
    $servingNumber = '-';
    $queuePosition = 0;
    $totalWaiting = 0;

    if ($myAppointment) {

        $clinic = $myAppointment->clinic;
        $visitDate = $myAppointment->visit_date;
        $myQueueNumber = $myAppointment->queue_number;

        // Ambil antrean pada poliklinik dan tanggal yang sama
        $queueFilter = [
            'clinic' => $clinic,
            'visit_date' => $visitDate,
            'status' => ['$ne' => 'dibatalkan']
        ];

        $queueRows = $appointments->find(
            $queueFilter,
            [
                'sort' => [
                    'queue_number' => 1
                ]
            ]
        );

        // Cari nomor antrean yang sedang dilayani
        $serving = $appointments->findOne([
            'clinic' => $clinic,
            'visit_date' => $visitDate,
            'status' => 'diproses'
        ]);

        if ($serving) {
            $servingNumber = $serving->queue_number;
        }

        // Hitung jumlah antrean di depan pasien
        $queuePosition = $appointments->countDocuments([
            'clinic' => $clinic,
            'visit_date' => $visitDate,
            'queue_number' => ['$lt' => $myQueueNumber],
            'status' => [
                '$nin' => ['selesai', 'dibatalkan']
            ]
        ]) + 1;

        $totalWaiting = $appointments->countDocuments([
            'clinic' => $clinic,
            'visit_date' => $visitDate,
            'status' => 'menunggu'
        ]);
    }

} catch (Throwable $e) {
    error_log('Antrean pasien error: ' . $e->getMessage());
    die('Data antrean gagal dimuat. Silakan coba kembali.');
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function queueStatus($status) {
    $labels = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Sedang dilayani',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst((string)$status);
}

function queueStatusClass($status) {
    $classes = [
        'menunggu' => 'waiting',
        'diproses' => 'serving',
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
    <title>Nomor Antrean | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-pasien.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">☷</span>
                <div>
                    <h1>Nomor Antrean</h1>
                    <p class="muted">
                        Pantau status antrean pemeriksaan Anda.
                    </p>
                </div>
            </div>

            <?php if ($myAppointment): ?>

                <div class="stats-grid">

                    <div class="stat-card">
                        <span>Sedang dilayani</span>
                        <strong><?= h($servingNumber) ?></strong>
                    </div>

                    <div class="stat-card">
                        <span>Posisi antrean Anda</span>
                        <strong><?= h($queuePosition) ?></strong>
                    </div>

                    <div class="stat-card">
                        <span>Total antrean menunggu</span>
                        <strong><?= h($totalWaiting) ?> orang</strong>
                    </div>

                </div>

                <div class="queue-layout">

                    <div class="queue-number">

                        <span>Nomor antrean Anda</span>

                        <strong>
                            <?= h($myAppointment->queue_number) ?>
                        </strong>

                        <small>
                            <?= h($myAppointment->clinic) ?>
                        </small>

                        <p>
                            Dokter: <?= h($myAppointment->doctor) ?>
                        </p>

                        <p>
                            Tanggal:
                            <?= h(date('d-m-Y', strtotime($myAppointment->visit_date))) ?>
                        </p>

                        <p>
                            Status:
                            <span class="status <?= h(queueStatusClass($myAppointment->status)) ?>">
                                <?= h(queueStatus($myAppointment->status)) ?>
                            </span>
                        </p>

                    </div>

                    <div class="panel">

                        <h2>Daftar Antrean</h2>

                        <?php foreach ($queueRows as $item): ?>

                            <div class="queue-row <?= (string)$item->_id === (string)$myAppointment->_id ? 'current' : '' ?>">

                                <b><?= h($item->queue_number) ?></b>

                                <span><?= h($item->clinic) ?></span>

                                <em class="status <?= h(queueStatusClass($item->status)) ?>">
                                    <?php if ((string)$item->_id === (string)$myAppointment->_id): ?>
                                        Antrean Anda
                                    <?php else: ?>
                                        <?= h(queueStatus($item->status)) ?>
                                    <?php endif; ?>
                                </em>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php else: ?>

                <div class="panel">
                    <h2>Belum Ada Antrean</h2>

                    <p class="muted">
                        Kamu belum memiliki pendaftaran pemeriksaan yang akan datang.
                        Silakan lakukan pendaftaran terlebih dahulu.
                    </p>

                    <a href="pendaftaran.php" class="btn btn-primary">
                        Daftar Pemeriksaan
                    </a>
                </div>

            <?php endif; ?>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
