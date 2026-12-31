
<?php
require_once dirname(__DIR__) . '/includes/admin-auth.php';
require_once dirname(__DIR__) . '/config/database.php';

$pageTitle = 'Dashboard Admin';
$active = 'dashboard';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$patients = $db->selectCollection('patients');
$appointments = $db->selectCollection('appointments');

$today = date('Y-m-d');

// Menghitung total pasien.
$totalPatients = $patients->countDocuments();

// Menghitung statistik antrean hari ini.
$activeQueues = $appointments->countDocuments([
    'visit_date' => $today,
    'status' => ['$in' => ['menunggu', 'diproses']]
]);

$completedQueues = $appointments->countDocuments([
    'visit_date' => $today,
    'status' => 'selesai'
]);

$waitingQueues = $appointments->countDocuments([
    'visit_date' => $today,
    'status' => 'menunggu'
]);

// Mengambil antrean terbaru hari ini.
$latestQueues = $appointments->find(
    ['visit_date' => $today],
    [
        'sort' => ['created_at' => -1],
        'limit' => 5
    ]
)->toArray();

// Menyiapkan grafik pendaftaran per jam.
$hourlyData = array_fill_keys(range(8, 15), 0);

$todayAppointments = $appointments->find([
    'visit_date' => $today
]);

foreach ($todayAppointments as $appointment) {
    if (isset($appointment->created_at)) {
        $dateTime = $appointment->created_at->toDateTime();
        $dateTime->setTimezone(new DateTimeZone('Asia/Jakarta'));

        $hour = (int) $dateTime->format('G');

        if (isset($hourlyData[$hour])) {
            $hourlyData[$hour]++;
        }
    }
}

$maxHourly = max(1, max($hourlyData));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-admin.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="section-heading">
                <div>
                    <h1>Dashboard Admin</h1>
                    <p class="muted">
                        Ringkasan aktivitas layanan klinik hari ini.
                    </p>
                </div>

                <span class="date-chip">
                    Ringkasan - <?= date('d-m-Y') ?>
                </span>
            </div>

            <div class="stats-grid four">

                <div class="stat-card">
                    <span>Total Pasien</span>
                    <strong><?= number_format($totalPatients) ?></strong>
                    <small>Seluruh pasien terdaftar</small>
                </div>

                <div class="stat-card">
                    <span>Antrean Aktif</span>
                    <strong><?= number_format($activeQueues) ?></strong>
                    <small>Antrean hari ini</small>
                </div>

                <div class="stat-card">
                    <span>Selesai</span>
                    <strong><?= number_format($completedQueues) ?></strong>
                    <small>Pemeriksaan hari ini</small>
                </div>

                <div class="stat-card">
                    <span>Menunggu</span>
                    <strong><?= number_format($waitingQueues) ?></strong>
                    <small>Menunggu pemeriksaan</small>
                </div>

            </div>

            <div class="admin-grid">

                <section class="panel">

                    <h2>Pendaftaran per Jam</h2>

                    <div class="chart-bars">

                        <?php foreach ($hourlyData as $hour => $total): ?>

                            <?php
                            $height = $total > 0
                                ? max(8, round(($total / $maxHourly) * 96))
                                : 0;
                            ?>

                            <div
                                class="<?= $total === $maxHourly ? 'bar-highlight' : '' ?>"
                                style="height: <?= $height ?>%"
                            >
                                <span><?= $total ?></span>
                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="chart-labels">

                        <?php foreach ($hourlyData as $hour => $total): ?>
                            <span><?= sprintf('%02d', $hour) ?></span>
                        <?php endforeach; ?>

                    </div>

                </section>

                <section class="panel">

                    <h2>Antrean Terbaru</h2>

                    <?php if (empty($latestQueues)): ?>

                        <p class="muted">
                            Belum ada pendaftaran hari ini.
                        </p>

                    <?php else: ?>

                        <?php foreach ($latestQueues as $queue): ?>

                            <?php
                            $status = $queue->status ?? 'menunggu';

                            $statusText = [
                                'menunggu' => 'Menunggu',
                                'diproses' => 'Diproses',
                                'selesai' => 'Selesai',
                                'dibatalkan' => 'Dibatalkan'
                            ][$status] ?? 'Tidak diketahui';

                            $statusClass = [
                                'menunggu' => 'waiting',
                                'diproses' => 'serving',
                                'selesai' => 'done',
                                'dibatalkan' => 'cancelled'
                            ][$status] ?? 'waiting';
                            ?>

                            <div class="queue-row">

                                <b>
                                    <?= htmlspecialchars(
                                        $queue->queue_number ?? '-',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </b>

                                <span>
                                    <?= htmlspecialchars(
                                        $queue->clinic ?? '-',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </span>

                                <em class="status <?= $statusClass ?>">
                                    <?= $statusText ?>
                                </em>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    <a href="antrean.php" class="text-link">
                        Kelola antrean →
                    </a>

                </section>

            </div>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
