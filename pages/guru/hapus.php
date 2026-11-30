<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/guru/index.php'));
}
check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) {
    set_flash('danger', 'ID guru tidak valid.');
    redirect(base_url('/pages/guru/index.php'));
}

// Get guru name before deletion for audit log
$name = '';
$chk = $conn->prepare("SELECT nama_lengkap FROM guru WHERE id = ?");
$chk->bind_param("i", $id);
$chk->execute();
$name = $chk->get_result()->fetch_assoc()['nama_lengkap'] ?? 'Unknown';
$chk->close();

$stmt = $conn->prepare("DELETE FROM guru WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    set_flash('success', "Data guru <strong>" . e($name) . "</strong> berhasil dihapus!");
    audit_log($conn, 'HAPUS_GURU', "Menghapus guru: $name (ID: $id)");
} else {
    set_flash('danger', 'Gagal menghapus data guru!');
    audit_log($conn, 'HAPUS_GURU_GAGAL', $conn->error);
}
$stmt->close();
redirect(base_url('/pages/guru/index.php'));
