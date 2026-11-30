<?php
/**
 * Hapus menu Cetak Rapor dan Nilai Rapor dari sidebar
 * Admin only — defense in depth (jangan andalkan .htaccess saja)
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_hapus_menu', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}
check_csrf();

// Hapus menu yang mengandung "Rapor" atau "rapor" di nama_menu atau link
$menuNames = ['Cetak Rapor', 'Nilai Rapor', 'Rapor', 'Cetak Nilai Rapor'];

$deleted = [];
foreach ($menuNames as $nama) {
    $stmt = $conn->prepare("DELETE FROM menus WHERE nama_menu = ?");
    $stmt->bind_param('s', $nama);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $deleted[] = $nama;
    }
    $stmt->close();
}

// Juga hapus yang link-nya mengandung rapor
$stmt = $conn->prepare("DELETE FROM menus WHERE link LIKE '%rapor%'");
$stmt->execute();
$raporLinkDeleted = $stmt->affected_rows;
$stmt->close();

audit_log($conn, 'HAPUS_MENU_RAPOR', 'Deleted: ' . implode(', ', $deleted) . ' + link match: ' . $raporLinkDeleted);

echo json_encode([
    'success' => true,
    'deleted_menus' => $deleted,
    'deleted_by_link' => $raporLinkDeleted,
    'message' => 'Menu Rapor berhasil dihapus'
]);
?>
