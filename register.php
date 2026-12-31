
<?php
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/database.php';

$patients = $db->selectCollection('patients');

$error = '';
$success = false;
$medicalRecordNumber = '';

if (isset($_SESSION['registration_success'])) {
    $registrationSuccess = $_SESSION['registration_success'];

    if (is_array($registrationSuccess)) {
        $success = true;
        $medicalRecordNumber =
            $registrationSuccess['medical_record_number'] ?? '';
    }

    unset($_SESSION['registration_success']);
}

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function getWilayahData(string $endpoint): array
{
    $allowed = [
        'provinces' => true
    ];

    if (
        !isset($allowed[$endpoint]) &&
        !preg_match(
            '/^(regencies|districts|villages)\/[0-9.]+$/',
            $endpoint
        )
    ) {
        throw new RuntimeException('Kode wilayah tidak valid.');
    }

    $url = 'http://' . $_SERVER['HTTP_HOST'] .
        '/sehatplus/api/wilayah.php?path=' .
        rawurlencode($endpoint);

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if ($response === false) {
        throw new RuntimeException('Gagal mengambil data wilayah.');
    }

    $result = json_decode($response, true);

    if (
        !is_array($result) ||
        !isset($result['data']) ||
        !is_array($result['data'])
    ) {
        throw new RuntimeException('Data wilayah tidak valid.');
    }

    return $result['data'];
}

function findWilayahName(array $data, string $code): ?string
{
    foreach ($data as $item) {
        if (
            isset($item['code'], $item['name']) &&
            $item['code'] === $code
        ) {
            return $item['name'];
        }
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } else {

        $nameInput = $_POST['name'] ?? '';
        $nikInput = $_POST['nik'] ?? '';
        $phoneInput = $_POST['phone'] ?? '';
        $emailInput = $_POST['email'] ?? '';
        $passwordInput = $_POST['password'] ?? '';
        $addressInput = $_POST['address'] ?? '';

        $provinceCode = $_POST['province_code'] ?? '';
        $regencyCode = $_POST['regency_code'] ?? '';
        $districtCode = $_POST['district_code'] ?? '';
        $villageCode = $_POST['village_code'] ?? '';

        $inputs = [
            $nameInput,
            $nikInput,
            $phoneInput,
            $emailInput,
            $passwordInput,
            $addressInput,
            $provinceCode,
            $regencyCode,
            $districtCode,
            $villageCode
        ];

        foreach ($inputs as $input) {
            if (!is_string($input)) {
                $error = 'Format data yang dikirim tidak valid.';
                break;
            }
        }

        if ($error === '') {

            $name = trim($nameInput);
            $nik = trim($nikInput);
            $phone = trim($phoneInput);
            $email = strtolower(trim($emailInput));
            $password = $passwordInput;
            $address = trim($addressInput);

            if (
                $name === '' ||
                $nik === '' ||
                $phone === '' ||
                $email === '' ||
                $password === '' ||
                $address === '' ||
                $provinceCode === '' ||
                $regencyCode === '' ||
                $districtCode === '' ||
                $villageCode === ''
            ) {
                $error = 'Semua kolom wajib diisi.';

            } elseif (strlen($name) > 100) {
                $error = 'Nama maksimal 100 karakter.';

            } elseif (!preg_match("/^[\p{L}\s.'-]+$/u", $name)) {
                $error = 'Nama mengandung karakter tidak valid.';

            } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {
                $error = 'NIK harus terdiri dari 16 digit angka.';

            } elseif (
                strlen($phone) > 20 ||
                !preg_match('/^[0-9+\-\s()]+$/', $phone)
            ) {
                $error = 'Nomor telepon tidak valid.';

            } elseif (
                strlen($email) > 150 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {
                $error = 'Email tidak valid.';

            } elseif (strlen($password) < 8) {
                $error = 'Password minimal harus 8 karakter.';

            } elseif (strlen($password) > 72) {
                $error = 'Password maksimal 72 karakter.';

            } elseif (strlen($address) > 255) {
                $error = 'Alamat maksimal 255 karakter.';

            } else {

                try {
                    $provinceName = findWilayahName(
                        getWilayahData('provinces'),
                        $provinceCode
                    );

                    if ($provinceName === null) {
                        throw new RuntimeException('Provinsi tidak valid.');
                    }

                    $regencyName = findWilayahName(
                        getWilayahData('regencies/' . $provinceCode),
                        $regencyCode
                    );

                    if ($regencyName === null) {
                        throw new RuntimeException('Kabupaten/kota tidak valid.');
                    }

                    $districtName = findWilayahName(
                        getWilayahData('districts/' . $regencyCode),
                        $districtCode
                    );

                    if ($districtName === null) {
                        throw new RuntimeException('Kecamatan tidak valid.');
                    }

                    $villageName = findWilayahName(
                        getWilayahData('villages/' . $districtCode),
                        $villageCode
                    );

                    if ($villageName === null) {
                        throw new RuntimeException('Desa/kelurahan tidak valid.');
                    }

                    $existingPatient = $patients->findOne([
                        '$or' => [
                            ['nik' => $nik],
                            ['email' => $email]
                        ]
                    ]);

                    if ($existingPatient) {
                        $error = 'NIK atau email sudah terdaftar.';

                    } else {

                        do {
                            $medicalRecordNumber = 'SP-' . date('Ymd') .
                                '-' . strtoupper(bin2hex(random_bytes(3)));

                            $existingNumber = $patients->findOne([
                                'medical_record_number' => $medicalRecordNumber
                            ]);

                        } while ($existingNumber);

                        $patientData = [
                            'name' => $name,
                            'nik' => $nik,
                            'phone' => $phone,
                            'email' => $email,
                            'password' => password_hash(
                                $password,
                                PASSWORD_DEFAULT
                            ),
                            'medical_record_number' => $medicalRecordNumber,

                            'address' => $address,

                            'province' => [
                                'code' => $provinceCode,
                                'name' => $provinceName
                            ],

                            'regency' => [
                                'code' => $regencyCode,
                                'name' => $regencyName
                            ],

                            'district' => [
                                'code' => $districtCode,
                                'name' => $districtName
                            ],

                            'village' => [
                                'code' => $villageCode,
                                'name' => $villageName
                            ],

                            'role' => 'pasien',
                            'is_deleted' => false,
                            'deleted_at' => null,
                            'created_at' => new MongoDB\BSON\UTCDateTime()
                        ];

                        $patients->insertOne($patientData);

                        $_SESSION['registration_success'] = [
                            'medical_record_number' => $medicalRecordNumber
                        ];

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        header('Location: register.php');
                        exit;
                    }

                } catch (Throwable $e) {
                    error_log(
                        'SehatPlus registration error: ' . $e->getMessage()
                    );

                    $error = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Registrasi gagal. Silakan coba kembali.';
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
    <title>Registrasi | SehatPlus</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .auth-form select {
            width: 100%;
            padding: 12px;
            margin-bottom: 12px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            background: #fff;
            font: inherit;
            box-sizing: border-box;
        }

        .auth-form select:disabled {
            background: #f1f3f5;
            cursor: not-allowed;
        }

        .wilayah-status {
            font-size: 13px;
            color: #64748b;
            margin: 4px 0 12px;
        }
    </style>
</head>

<body class="auth-page">

<main class="auth-shell">

    <section class="auth-visual">
        <div class="brand brand-light">
            <span class="brand-icon">✚</span>
            <span>SehatPlus</span>
        </div>

        <div class="visual-copy">
            <span class="eyebrow">MULAI DARI SINI</span>
            <h1>Kesehatan Lebih Mudah</h1>
            <p>
                Buat akun untuk melakukan pendaftaran pemeriksaan
                dan memantau antrean secara online.
            </p>
        </div>

        <div class="visual-shape"></div>
    </section>

    <section class="auth-form-wrap">

        <form class="auth-form" method="POST" action="">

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

            <h2>Buat Akun Pasien</h2>
            <p class="muted">Lengkapi data diri untuk mendaftar</p>

            <?php if ($error !== ''): ?>
                <p class="demo-hint">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <?php if ($success): ?>

                <p class="demo-hint">
                    Registrasi berhasil! Simpan nomor rekam medis kamu.
                    <br><br>
                    Nomor Rekam Medis:<br>
                    <strong>
                        <?= htmlspecialchars(
                            $medicalRecordNumber,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </strong>
                    <br><br>
                    <a href="index.php">Lanjut ke halaman login</a>
                </p>

            <?php else: ?>

                <label for="name">Nama lengkap</label>
                <input
                    id="name"
                    name="name"
                    type="text"
                    maxlength="100"
                    placeholder="Nama sesuai identitas"
                    required
                >

                <label for="nik">Nomor Induk Kependudukan (NIK)</label>
                <input
                    id="nik"
                    name="nik"
                    type="text"
                    inputmode="numeric"
                    maxlength="16"
                    placeholder="Masukkan 16 digit NIK"
                    required
                >

                <label for="phone">Nomor HP</label>
                <input
                    id="phone"
                    name="phone"
                    type="tel"
                    maxlength="20"
                    placeholder="08xxxxxxxxxx"
                    required
                >

                <label for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    maxlength="150"
                    placeholder="nama@email.com"
                    required
                >

                <label for="address">Alamat lengkap</label>
                <input
                    id="address"
                    name="address"
                    type="text"
                    maxlength="255"
                    placeholder="Nama jalan, nomor rumah, RT/RW"
                    required
                >

                <label for="province">Provinsi</label>
                <select id="province" name="province_code" required>
                    <option value="">Memuat provinsi...</option>
                </select>

                <label for="regency">Kabupaten/Kota</label>
                <select id="regency" name="regency_code" required disabled>
                    <option value="">Pilih provinsi terlebih dahulu</option>
                </select>

                <label for="district">Kecamatan</label>
                <select id="district" name="district_code" required disabled>
                    <option value="">Pilih kabupaten/kota terlebih dahulu</option>
                </select>

                <label for="village">Desa/Kelurahan</label>
                <select id="village" name="village_code" required disabled>
                    <option value="">Pilih kecamatan terlebih dahulu</option>
                </select>

                <p id="wilayahStatus" class="wilayah-status">
                    Menghubungkan ke API Wilayah Indonesia...
                </p>

                <label for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    minlength="8"
                    maxlength="72"
                    placeholder="Minimal 8 karakter"
                    required
                >

                <button class="btn btn-primary btn-full" type="submit">
                    Daftar
                </button>

                <p class="form-note">
                    Sudah punya akun? <a href="index.php">Masuk</a>
                </p>

            <?php endif; ?>

        </form>

    </section>

</main>

<script>
const API_WILAYAH = 'api/wilayah.php?path=';

const provinceSelect = document.getElementById('province');
const regencySelect = document.getElementById('regency');
const districtSelect = document.getElementById('district');
const villageSelect = document.getElementById('village');
const wilayahStatus = document.getElementById('wilayahStatus');

async function loadWilayah(endpoint, select, placeholder) {
    select.disabled = true;
    select.innerHTML = '<option value="">Memuat data...</option>';

    try {
        const response = await fetch(
            `${API_WILAYAH}${encodeURIComponent(endpoint)}`
        );

        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }

        const result = await response.json();

        if (!Array.isArray(result.data)) {
            throw new Error('Format data tidak valid.');
        }

        select.innerHTML = '';

        const firstOption = document.createElement('option');
        firstOption.value = '';
        firstOption.textContent = placeholder;
        select.appendChild(firstOption);

        result.data.forEach(item => {
            const option = document.createElement('option');
            option.value = item.code;
            option.textContent = item.name;
            select.appendChild(option);
        });

        select.disabled = false;
        return true;

    } catch (error) {
        select.innerHTML =
            '<option value="">Data gagal dimuat</option>';

        select.disabled = true;

        wilayahStatus.textContent =
            'Gagal memuat data wilayah. Periksa koneksi server.';

        console.error('Wilayah API:', error);
        return false;
    }
}

function resetSelect(select, message) {
    select.innerHTML = `<option value="">${message}</option>`;
    select.disabled = true;
}

async function initializeWilayah() {
    const loaded = await loadWilayah(
        'provinces',
        provinceSelect,
        'Pilih provinsi'
    );

    if (loaded) {
        wilayahStatus.textContent =
            'Data provinsi berhasil dimuat.';
    }
}

provinceSelect.addEventListener('change', async function () {
    resetSelect(regencySelect, 'Pilih kabupaten/kota');
    resetSelect(districtSelect, 'Pilih kecamatan');
    resetSelect(villageSelect, 'Pilih desa/kelurahan');

    if (!this.value) return;

    const loaded = await loadWilayah(
        `regencies/${this.value}`,
        regencySelect,
        'Pilih kabupaten/kota'
    );

    if (loaded) {
        wilayahStatus.textContent = 'Pilih kabupaten/kota.';
    }
});

regencySelect.addEventListener('change', async function () {
    resetSelect(districtSelect, 'Pilih kecamatan');
    resetSelect(villageSelect, 'Pilih desa/kelurahan');

    if (!this.value) return;

    const loaded = await loadWilayah(
        `districts/${this.value}`,
        districtSelect,
        'Pilih kecamatan'
    );

    if (loaded) {
        wilayahStatus.textContent = 'Pilih kecamatan.';
    }
});

districtSelect.addEventListener('change', async function () {
    resetSelect(villageSelect, 'Pilih desa/kelurahan');

    if (!this.value) return;

    const loaded = await loadWilayah(
        `villages/${this.value}`,
        villageSelect,
        'Pilih desa/kelurahan'
    );

    if (loaded) {
        wilayahStatus.textContent = 'Pilih desa/kelurahan.';
    }
});

initializeWilayah();
</script>

<script src="assets/js/script.js"></script>

</body>
</html>
