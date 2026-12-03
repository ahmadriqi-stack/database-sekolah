<?php

// Audit log logout sebelum session dihancurkan
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/includes/helpers.php';
session_start();
if (isset($_SESSION['user_id'])) {
    audit_log($conn, 'LOGOUT', 'User: ' . ($_SESSION['user_username'] ?? ''));
wa_notify('LOGOUT', 'User: ' . ($_SESSION['user_username'] ?? ''));
}

// Simpan session ID lama untuk dihapus cookienya
$oldSessionId = session_id();

// Hapus semua data session
$_SESSION = array();

// Hapus session cookie — gunakan parameter yang sama dengan yang di-set saat session dibuat
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params["path"] ?: '/',
        'domain'   => $params["domain"] ?: '',
        'secure'   => $params["secure"] ?? isset($_SERVER['HTTPS']),
        'httponly'  => true,
        'samesite' => 'Lax',
    ]);
}

// Hapus session dari server
session_destroy();

// Mulai session baru bersih (mencegah session fixation via cookie lama)
session_start();
session_regenerate_id(true);

// Redirect ke halaman login (path absolut dari base aplikasi)
header("Location: " . base_url('/login.php'));
exit;
