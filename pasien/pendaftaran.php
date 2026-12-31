<?php
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/database.php';

date_default_timezone_set('Asia/Jakarta');

// Proteksi halaman pasien.
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'pasien' ||
    empty($_SESSION['patient_id'])
) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Pendaftaran Online';
$active = 'pendaftaran';
$role = 'pasien';

$error = '';
$success = $_SESSION['registration_success'] ?? '';
$queueNumber = $_SESSION['registration_queue'] ?? '';

// Hapus pesan setelah diambil.
unset(
    $_SESSION['registration_success'],
    $_SESSION['registration_queue']
);
$clinics = [
    'Poliklinik Umum' => ['code' => 'A'],
    'Poliklinik Gigi' => ['code' => 'G']
];

$clinic = '';
$doctorId = '';
$visitDate = '';
$complaint = '';
$availableDoctors = [];
$patient = null;

// Token CSRF untuk melindungi pengiriman formulir.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

try {
    $patients = $db->selectCollection('patients');
    $appointments = $db->selectCollection('appointments');
    $doctors = $db->selectCollection('doctors');

    try {
        $patientId = new MongoDB\BSON\ObjectId($_SESSION['patient_id']);
    } catch (Throwable $e) {
        session_unset();
        session_destroy();
        header('Location: ../index.php');
        exit;
    }

    // Hanya akun pasien yang belum di-soft-delete yang boleh mengakses halaman.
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

    $displayName = $patient->name ?? 'Pasien';

    // Ambil hanya dokter aktif yang belum di-soft-delete.
    $availableDoctors = $doctors->find(
        [
            'status' => 'aktif',
            'is_deleted' => ['$ne' => true]
        ],
        ['sort' => ['name' => 1]]
    )->toArray();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedToken = $_POST['csrf_token'] ?? '';

        if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
            $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba kembali.';
        } else {
            // Tolak input selain string agar trim() dan validasi tidak menerima array.
            $clinicInput = $_POST['clinic'] ?? '';
            $doctorInput = $_POST['doctor_id'] ?? '';
            $dateInput = $_POST['visit_date'] ?? '';
            $complaintInput = $_POST['complaint'] ?? '';

            if (
                !is_string($clinicInput) ||
                !is_string($doctorInput) ||
                !is_string($dateInput) ||
                !is_string($complaintInput)
            ) {
                $error = 'Format data pendaftaran tidak valid.';
            } else {
                $clinic = trim($clinicInput);
                $doctorId = trim($doctorInput);
                $visitDate = trim($dateInput);
                $complaint = trim($complaintInput);

                if (!isset($clinics[$clinic])) {
                    $error = 'Silakan pilih poliklinik yang tersedia.';
                } elseif (!preg_match('/^[a-f0-9]{24}$/i', $doctorId)) {
                    $error = 'Silakan pilih dokter yang tersedia.';
                } elseif ($visitDate === '' || $complaint === '') {
                    $error = 'Semua kolom pendaftaran wajib diisi.';
                } elseif (mb_strlen($complaint) > 2000) {
                    $error = 'Keluhan maksimal 2000 karakter.';
                } else {
                    $selectedDoctor = $doctors->findOne([
                        '_id' => new MongoDB\BSON\ObjectId($doctorId),
                        'status' => 'aktif',
                        'is_deleted' => ['$ne' => true],
                        'clinic' => $clinic
                    ]);

                    if (!$selectedDoctor) {
                        $error = 'Dokter tidak tersedia atau tidak sesuai dengan poliklinik.';
                    } else {
                        $dateObject = DateTime::createFromFormat('!Y-m-d', $visitDate);
                        $today = new DateTime('today');

                        if (
                            !$dateObject ||
                            $dateObject->format('Y-m-d') !== $visitDate ||
                            $dateObject < $today
                        ) {
                            $error = 'Tanggal kunjungan tidak valid atau sudah lewat.';
                        } else {
                            // Hitung pendaftaran pada tanggal dan poliklinik yang sama.
                            $total = $appointments->countDocuments([
                                'clinic' => $clinic,
                                'visit_date' => $visitDate
                            ]);

                            $number = $total + 1;
                            $queueNumber = $clinics[$clinic]['code']
                                . '-' . str_pad((string) $number, 3, '0', STR_PAD_LEFT);

                            // Simpan pendaftaran ke MongoDB.
                            $appointments->insertOne([
                                'patient_id' => $patientId,
                                'patient_name' => $patient->name ?? '',
                                'medical_record_number' => $patient->medical_record_number ?? '',
                                'clinic' => $clinic,
                                'doctor' => $selectedDoctor->name ?? '',
                                'doctor_id' => $selectedDoctor->_id,
                                'visit_date' => $visitDate,
                                'complaint' => $complaint,
                                'queue_number' => $queueNumber,
                                'status' => 'menunggu',
                                'created_at' => new MongoDB\BSON\UTCDateTime()
                            ]);

                            $success = 'Pendaftaran berhasil disimpan!';
// Simpan informasi keberhasilan ke session untuk pola PRG.
$_SESSION['registration_success'] = 'Pendaftaran berhasil disimpan!';
$_SESSION['registration_queue'] = $queueNumber;

// Rotasi token CSRF setelah pendaftaran berhasil.
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

// Redirect agar refresh tidak mengirim ulang formulir POST.
header('Location: pendaftaran.php');
exit;

                                                  }
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('Pendaftaran pasien error: ' . $e->getMessage());
    $error = 'Terjadi kesalahan saat memproses pendaftaran. Silakan coba kembali.';
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Online | SehatPlus</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-pasien.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">✚</span>
                <div>
                    <h1>Pendaftaran Online</h1>
                    <p class="muted">
                        Isi data pemeriksaan untuk mendapatkan nomor antrean.
                    </p>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="demo-hint">
                    <?= h($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="info-panel">
                    <div>
                        <span class="small-muted">PENDAFTARAN BERHASIL</span>
                        <h2><?= h($queueNumber) ?></h2>
                        <p class="muted">
                            <?= h($success) ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <form class="panel form-panel" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

                <h2>Data Pasien</h2>

                <div class="form-grid">

                    <div>
                        <label>Nama Lengkap</label>
                        <input
                            type="text"
                            value="<?= h($patient->name ?? '') ?>"
                            readonly
                        >
                    </div>

                    <div>
                        <label>Nomor Rekam Medis</label>
                        <input
                            type="text"
                            value="<?= h($patient->medical_record_number ?? '') ?>"
                            readonly
                        >
                    </div>

                    <div>
                        <label for="clinic">Jenis Layanan</label>
                        <select id="clinic" name="clinic" required>
                            <option value="">Pilih Poliklinik</option>

                            <?php foreach ($clinics as $clinicName => $data): ?>
                                <option
                                    value="<?= h($clinicName) ?>"
                                    <?= $clinic === $clinicName ? 'selected' : '' ?>
                                >
                                    <?= h($clinicName) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label for="doctor_id">Dokter</label>

                        <select id="doctor_id" name="doctor_id" required>
                            <option value="">Pilih poliklinik terlebih dahulu</option>

                            <?php foreach ($availableDoctors as $doc): ?>
                                <option
                                    value="<?= h((string) $doc->_id) ?>"
                                    data-clinic="<?= h($doc->clinic ?? '') ?>"
                                    <?= $doctorId === (string) $doc->_id ? 'selected' : '' ?>
                                >
                                    <?= h($doc->name ?? '') ?>
                                    — <?= h($doc->specialization ?? '') ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <?php if (count($availableDoctors) === 0): ?>
                            <small class="muted">
                                Belum ada dokter aktif yang tersedia.
                            </small>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="visit_date">Tanggal Kunjungan</label>
                        <input
                            id="visit_date"
                            name="visit_date"
                            type="date"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= h($visitDate) ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="complaint">Keluhan Pasien</label>
                        <textarea
                            id="complaint"
                            name="complaint"
                            rows="3"
                            maxlength="2000"
                            required
                            placeholder="Ceritakan keluhan yang dirasakan..."
                        ><?= h($complaint) ?></textarea>
                    </div>

                </div>

                <button class="btn btn-primary" type="submit">
                    Daftar Sekarang
                </button>

                <p class="demo-hint">
                    Data pendaftaran akan disimpan ke database MongoDB SehatPlus.
                </p>

            </form>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const clinicSelect = document.getElementById('clinic');
    const doctorSelect = document.getElementById('doctor_id');

    const doctorOptions = Array.from(doctorSelect.options)
        .filter(option => option.value !== '');

    function updateDoctors() {
        const selectedClinic = clinicSelect.value;
        let availableCount = 0;

        doctorOptions.forEach(option => {
            const matches = option.dataset.clinic === selectedClinic;

            option.hidden = !matches;
            option.disabled = !matches;

            if (matches) {
                availableCount++;
            }
        });

        const selectedOption = doctorSelect.selectedOptions[0];

        if (
            !selectedOption ||
            selectedOption.value === '' ||
            selectedOption.disabled
        ) {
            doctorSelect.value = '';
        }

        const placeholder = doctorSelect.options[0];

        if (selectedClinic === '') {
            placeholder.textContent = 'Pilih poliklinik terlebih dahulu';
        } else if (availableCount === 0) {
            placeholder.textContent = 'Belum ada dokter aktif di poliklinik ini';
        } else {
            placeholder.textContent = 'Pilih dokter';
        }
    }

    clinicSelect.addEventListener('change', updateDoctors);
    updateDoctors();
});
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>
