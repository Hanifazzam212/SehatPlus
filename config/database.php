
<?php
/**
 * Konfigurasi koneksi MongoDB SehatPlus.
 * Membaca konfigurasi dari file .env tanpa dependency tambahan.
 */

$rootPath = dirname(__DIR__);
$envPath = $rootPath . '/.env';

// Memuat variabel dari .env jika tersedia.
if (is_file($envPath) && is_readable($envPath)) {
    $envLines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($envLines as $line) {
        $line = trim($line);

        // Lewati komentar dan baris kosong.
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        // Pisahkan nama variabel dan nilainya.
        $separator = strpos($line, '=');

        if ($separator === false) {
            continue;
        }

        $name = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));

        if (!preg_match('/^[A-Z_][A-Z0-9_]*$/i', $name)) {
            continue;
        }

        // Hilangkan tanda kutip pembungkus jika ada.
        if (
            strlen($value) >= 2 &&
            (
                ($value[0] === '"' && substr($value, -1) === '"') ||
                ($value[0] === "'" && substr($value, -1) === "'")
            )
        ) {
            $value = substr($value, 1, -1);
        }

        // Jangan menimpa environment variable dari server.
        if (getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
        }
    }
}

// Memuat Composer autoload.
require_once $rootPath . '/vendor/autoload.php';

try {
    $mongoUri = getenv('MONGODB_URI') ?: 'mongodb://127.0.0.1:27017';
    $databaseName = getenv('MONGODB_DATABASE') ?: 'SehatPlus';

    $mongoClient = new MongoDB\Client($mongoUri);
    $db = $mongoClient->selectDatabase($databaseName);

    // Memastikan MongoDB dapat diakses.
    $db->command(['ping' => 1]);

} catch (Throwable $e) {
    error_log(
        'SehatPlus MongoDB connection error: ' . $e->getMessage()
    );

    die(
        'Koneksi database SehatPlus gagal. ' .
        'Periksa MongoDB Server dan konfigurasi environment.'
    );
}
