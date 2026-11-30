<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Hanya menerima POST request untuk keamanan
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/surat_izin/index.php'));
}

check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) redirect(base_url('/pages/surat_izin/index.php'));

$stmt = $conn->prepare("DELETE FROM surat_izin_sakit WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    set_flash('success', 'Surat izin/sakit berhasil dihapus!');
} else {
    error_log("Gagal menghapus surat izin id=$id: " . $conn->error);
    set_flash('danger', 'Gagal menghapus surat izin!');
}
$stmt->close();

redirect(base_url('/pages/surat_izin/index.php'));
