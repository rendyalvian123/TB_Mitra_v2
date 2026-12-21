<?php
require_once __DIR__ . '/config/auth.php';

// Hapus seluruh variabel session
$_SESSION = [];

// Hapus cookie session dari browser jika aktif
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

// Mulai session baru sebentar untuk menampilkan notifikasi logout
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
set_flash('info', 'Anda telah keluar dari akun. Anda tetap dapat menjelajahi katalog sebagai Pengunjung.');

header('Location: index.php');
exit;