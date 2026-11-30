<?php
/**
 * Hapus Modul Ajar — POST + CSRF (konsisten dengan hapus lain)
 */
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Metode tidak valid');
    header('Location: ' . base_url('/pages/pembelajaran/index.php'));
    exit();
}
check_csrf();

$id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) {
    set_flash('danger', 'ID tidak valid');
    header('Location: ' . base_url('/pages/pembelajaran/index.php'));
    exit();
}

$stmt = $conn->prepare("DELETE FROM perangkat_pembelajaran WHERE id = ?");
$stmt->bind_param('i', $id);

if ($stmt->execute()) {
    audit_log($conn, 'HAPUS_MODUL_AJAR', "ID: $id");
    set_flash('success', 'Modul ajar berhasil dihapus');
} else {
    error_log("Hapus pembelajaran error: " . $conn->error);
    set_flash('danger', 'Gagal menghapus data. Silakan coba lagi.');
}
$stmt->close();

header('Location: ' . base_url('/pages/pembelajaran/index.php'));
exit();
?>
