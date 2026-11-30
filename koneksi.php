<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/debug.php';

// Timezone default Indonesia/Jakarta (WIB)
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi session security (sebelum koneksi DB)
ini_set('session.cookie_httponly', 1);        // Cookie tidak bisa diakses via JS (XSS protection)
ini_set('session.use_strict_mode', 1);        // Tolak session ID tidak valid dari cookie
ini_set('session.use_only_cookies', 1);       // Hanya gunakan cookie, tolak session ID dari URL
ini_set('session.cookie_samesite', 'Lax');    // CSRF protection
// Cookie Secure bila request HTTPS (termasuk via Cloudflare tunnel)
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', 1);
}
ini_set('session.use_trans_sid', 0);          // Jangan tambahkan session ID ke URL
ini_set('session.sid_length', 48);            // Session ID lebih panjang (default 32)
ini_set('session.sid_bits_per_character', 6); // 6-bit chars — lebih sulit ditebak
ini_set('session.gc_maxlifetime', 1800);      // Session expired setelah 30 menit idle
ini_set('session.cookie_lifetime', 0);        // Cookie expired saat browser ditutup

// Mulai session jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Regenerate session ID setiap 15 menit (mencegah session hijacking)
if (!isset($_SESSION['_last_regeneration'])) {
    $_SESSION['_last_regeneration'] = time();
} elseif (time() - $_SESSION['_last_regeneration'] > 900) {
    session_regenerate_id(true);
    $_SESSION['_last_regeneration'] = time();
}

// Coba koneksi dengan port
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (mysqli_sql_exception $e) {
    // Jika gagal dengan port, coba tanpa port (port default 3306)
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    } catch (mysqli_sql_exception $e2) {
        $conn = null;
    }
}

if ($conn === null || $conn->connect_error) {
    $error = ($conn !== null) ? $conn->connect_error : 'Koneksi gagal — object null';
    error_log("Database connection error: " . $error);

    // Pesan error umum untuk production (tidak bocor info teknis)
    if (strpos($error, 'refused') !== false || $conn === null) {
        die("
        <div style='font-family:Arial,sans-serif;max-width:600px;margin:50px auto;padding:20px;border:1px solid #dc3545;border-radius:10px;background:#fff5f5;'>
            <h3 style='color:#dc3545;'>🔴 MySQL Tidak Berjalan</h3>
            <p>Koneksi ke database ditolak. Kemungkinan:</p>
            <ol>
                <li><b>MySQL belum di-start</b> — Buka XAMPP Control Panel → klik <b>Start</b> pada MySQL</li>
                <li><b>Port MySQL berbeda</b> — Cek port MySQL di XAMPP (biasanya 3306 atau 3307)</li>
            </ol>
            " . (defined('APP_DEBUG') && APP_DEBUG ? "<p style='color:#666;font-size:12px;'>Kesalahan: " . htmlspecialchars($error) . "</p>" : "") . "
        </div>
        ");
    } else {
        die("
        <div style='font-family:Arial,sans-serif;max-width:600px;margin:50px auto;padding:20px;border:1px solid #dc3545;border-radius:10px;background:#fff5f5;'>
            <h3 style='color:#dc3545;'>🔴 Gagal Koneksi Database</h3>
            <p>Pastikan MySQL berjalan dan database '<b>db_erapor</b>' sudah ada.</p>
            " . (defined('APP_DEBUG') && APP_DEBUG ? "<p style='color:#666;font-size:12px;'>Detail: " . htmlspecialchars($error) . "</p>" : "") . "
        </div>
        ");
    }
}

$conn->set_charset("utf8mb4");
