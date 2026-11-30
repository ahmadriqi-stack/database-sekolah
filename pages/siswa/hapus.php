<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/siswa/index.php'));
}
check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) redirect(base_url('/pages/siswa/index.php'));

$stmt = $conn->prepare("DELETE FROM siswa WHERE id = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    wa_notify('HAPUS_SISWA', "Siswa ID $id dihapus");
    set_flash('success', 'Data siswa berhasil dihapus!');
} else {
    set_flash('danger', 'Gagal menghapus data siswa!');
}
$stmt->close();

redirect(base_url('/pages/siswa/index.php'));
