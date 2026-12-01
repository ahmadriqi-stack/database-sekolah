<?php
/**
 * Fix menu Perangkat Pembelajaran - set parent_id = NULL agar tampil sebagai link standalone
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'Metode tidak diizinkan. Gunakan POST.']);
    exit();
}
check_csrf();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_menu_fix', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}
require_once __DIR__ . '/../config/database.php';
// $conn dari auth.php → koneksi.php

// Update parent_id ke NULL
$stmt = $conn->prepare("UPDATE menus SET parent_id = NULL, urutan = 15 WHERE nama_menu = 'Perangkat Pembelajaran'");
$stmt->execute();

echo json_encode([
    'success' => true,
    'message' => 'Menu berhasil diupdate - parent_id diatur ke NULL',
    'affected_rows' => $stmt->affected_rows
]);

$conn->close();
?>
