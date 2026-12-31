
<?php
require_once '../includes/admin-auth.php';
require_once '../config/database.php';

$pageTitle = 'Pengaturan Klinik';
$active = 'pengaturan';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$settingsCollection = $db->selectCollection('clinic_settings');

$defaultSettings = [
    'clinic_name' => 'SehatPlus',
    'address' => '',
    'phone' => '',
    'email' => '',
    'opening_time' => '08:00',
    'closing_time' => '16:00',
    'operating_days' => ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']
];

$settings = $settingsCollection->findOne(['_id' => 'main']);


if ($settings !== null) {
    $settings = array_merge(
        $defaultSettings,
        $settings->getArrayCopy()
    );

    // Ubah BSONArray dari MongoDB menjadi array PHP biasa.
    if ($settings['operating_days'] instanceof Traversable) {
        $settings['operating_days'] = iterator_to_array(
            $settings['operating_days'],
            false
        );
    }

    // Pengaman jika format data tidak sesuai.
    if (!is_array($settings['operating_days'])) {
        $settings['operating_days'] = $defaultSettings['operating_days'];
    }
} else {
    $settings = $defaultSettings;
}


$allowedDays = [
    'Senin', 'Selasa', 'Rabu', 'Kamis',
    'Jumat', 'Sabtu', 'Minggu'
];

$message = '';
$messageType = '';

if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['settings_csrf'], $token)) {
        $message = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $messageType = 'error';
    } else {
        $clinicName = trim($_POST['clinic_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $openingTime = $_POST['opening_time'] ?? '';
        $closingTime = $_POST['closing_time'] ?? '';
        $operatingDays = $_POST['operating_days'] ?? [];

        if (!is_array($operatingDays)) {
            $operatingDays = [];
        }

        $operatingDays = array_values(
            array_intersect($allowedDays, $operatingDays)
        );

        if ($clinicName === '') {
            $message = 'Nama klinik wajib diisi.';
            $messageType = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Format email tidak valid.';
            $messageType = 'error';
        } elseif (
            !preg_match('/^\d{2}:\d{2}$/', $openingTime) ||
            !preg_match('/^\d{2}:\d{2}$/', $closingTime)
        ) {
            $message = 'Format jam operasional tidak valid.';
            $messageType = 'error';
        } elseif ($openingTime >= $closingTime) {
            $message = 'Jam tutup harus lebih besar dari jam buka.';
            $messageType = 'error';
        } elseif (empty($operatingDays)) {
            $message = 'Pilih minimal satu hari operasional.';
            $messageType = 'error';
        } else {
            try {
                $newSettings = [
                    'clinic_name' => $clinicName,
                    'address' => $address,
                    'phone' => $phone,
                    'email' => $email,
                    'opening_time' => $openingTime,
                    'closing_time' => $closingTime,
                    'operating_days' => $operatingDays,
                    'updated_at' => new MongoDB\BSON\UTCDateTime()
                ];

                $settingsCollection->updateOne(
                    ['_id' => 'main'],
                    ['$set' => $newSettings],
                    ['upsert' => true]
                );

                $settings = array_merge($defaultSettings, $newSettings);

                $message = 'Pengaturan klinik berhasil disimpan!';
                $messageType = 'success';
            } catch (Throwable $e) {
                error_log('SehatPlus settings error: ' . $e->getMessage());
                $message = 'Pengaturan gagal disimpan. Periksa koneksi database.';
                $messageType = 'error';
            }
        }
    }
}

function settingE($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Klinik | SehatPlus Admin</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .settings-panel {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 22px;
        }

        .settings-panel h2 {
            font-size: 18px;
            margin: 0 0 6px;
        }

        .settings-description {
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 22px;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .settings-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .settings-field.full {
            grid-column: 1 / -1;
        }

        .settings-field label {
            font-size: 13px;
            font-weight: 600;
        }

        .settings-field input,
        .settings-field textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid var(--line);
            border-radius: 8px;
            font: inherit;
            font-size: 14px;
            box-sizing: border-box;
        }

        .settings-field textarea {
            min-height: 90px;
            resize: vertical;
        }

        .days-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .day-option {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            padding: 9px 12px;
            border: 1px solid var(--line);
            border-radius: 8px;
        }

        .settings-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 22px;
        }

        .settings-save {
            background: var(--blue);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 22px;
            font-weight: 600;
            cursor: pointer;
        }

        .settings-alert {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .settings-alert.success {
            background: #e8f7ed;
            color: #176b36;
        }

        .settings-alert.error {
            background: #fdecec;
            color: #a52828;
        }

        @media (max-width: 650px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }

            .settings-field.full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body class="app-page">
<div class="app-layout">

    <?php include '../includes/sidebar-admin.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">⚙</span>
                <div>
                    <h1>Pengaturan Klinik</h1>
                    <p class="muted">Kelola informasi dan jam operasional klinik.</p>
                </div>
            </div>

            <?php if ($message !== ''): ?>
                <div class="settings-alert <?= settingE($messageType) ?>">
                    <?= settingE($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= settingE($_SESSION['settings_csrf']) ?>">

                <div class="settings-panel">
                    <h2>Informasi Klinik</h2>
                    <p class="settings-description">
                        Atur identitas dan informasi kontak klinik.
                    </p>

                    <div class="settings-grid">

                        <div class="settings-field full">
                            <label for="clinic_name">Nama Klinik</label>
                            <input type="text" id="clinic_name"
                                   name="clinic_name"
                                   value="<?= settingE($settings['clinic_name']) ?>"
                                   required>
                        </div>

                        <div class="settings-field full">
                            <label for="address">Alamat Klinik</label>
                            <textarea id="address" name="address"><?= settingE($settings['address']) ?></textarea>
                        </div>

                        <div class="settings-field">
                            <label for="phone">Nomor Telepon</label>
                            <input type="text" id="phone" name="phone"
                                   value="<?= settingE($settings['phone']) ?>">
                        </div>

                        <div class="settings-field">
                            <label for="email">Email Klinik</label>
                            <input type="email" id="email" name="email"
                                   value="<?= settingE($settings['email']) ?>">
                        </div>

                    </div>
                </div>

                <div class="settings-panel">
                    <h2>Jam Operasional</h2>
                    <p class="settings-description">
                        Tentukan waktu pelayanan klinik.
                    </p>

                    <div class="settings-grid">

                        <div class="settings-field">
                            <label for="opening_time">Jam Buka</label>
                            <input type="time" id="opening_time"
                                   name="opening_time"
                                   value="<?= settingE($settings['opening_time']) ?>"
                                   required>
                        </div>

                        <div class="settings-field">
                            <label for="closing_time">Jam Tutup</label>
                            <input type="time" id="closing_time"
                                   name="closing_time"
                                   value="<?= settingE($settings['closing_time']) ?>"
                                   required>
                        </div>

                        <div class="settings-field full">
                            <label>Hari Operasional</label>

                            <div class="days-grid">
                                <?php foreach ($allowedDays as $day): ?>
                                    <label class="day-option">
                                        <input type="checkbox"
                                               name="operating_days[]"
                                               value="<?= settingE($day) ?>"
                                            <?= in_array($day, $settings['operating_days'], true) ? 'checked' : '' ?>>
                                        <?= settingE($day) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="settings-panel">
                    <h2>Informasi Poliklinik</h2>
                    <p class="settings-description">
                        Poliklinik yang saat ini digunakan dalam sistem pendaftaran.
                    </p>

                    <div class="settings-grid">
                        <div class="settings-field">
                            <label>Poliklinik Umum</label>
                            <input type="text" value="Poliklinik Umum" disabled>
                        </div>

                        <div class="settings-field">
                            <label>Poliklinik Gigi</label>
                            <input type="text" value="Poliklinik Gigi" disabled>
                        </div>
                    </div>
                </div>

                <div class="settings-actions">
                    <button type="submit" class="settings-save">
                        Simpan Pengaturan
                    </button>
                </div>

            </form>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>
</div>

<script src="../assets/js/script.js"></script>
</body>
</html>
