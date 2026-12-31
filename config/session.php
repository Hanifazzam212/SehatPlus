
<?php
/**
 * Konfigurasi keamanan session SehatPlus.
 * Pengaturan harus dijalankan sebelum session_start().
 */

if (session_status() === PHP_SESSION_NONE) {

    // Deteksi HTTPS secara otomatis.
    $isHttps = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== '' &&
        strtolower($_SERVER['HTTPS']) !== 'off'
    ) || (
        isset($_SERVER['SERVER_PORT']) &&
        (int) $_SERVER['SERVER_PORT'] === 443
    );

    // Pengaturan keamanan session.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    ini_set('session.cookie_samesite', 'Lax');

    // Parameter cookie session.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // Mulai session.
    session_start();
}
