<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/mapel/index.php'));
}
check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) redirect(base_url('/pages/mapel/index.php'));

$stmt = $conn->prepare("DELETE FROM mapel WHERE id = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    set_flash('success', 'Mata pelajaran berhasil dihapus!');
} else {
    set_flash('danger', 'Gagal menghapus!');
}
$stmt->close();
redirect(base_url('/pages/mapel/index.php'));
