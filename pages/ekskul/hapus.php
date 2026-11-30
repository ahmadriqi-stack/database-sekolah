<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Method tidak diizinkan.');
    redirect(base_url('/pages/ekskul/index.php'));
}
check_csrf();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('danger', 'ID ekskul tidak valid.');
    redirect(base_url('/pages/ekskul/index.php'));
}

// Hapus ekskul + kalender (manual bila FK CASCADE tidak aktif)
$stmt = $conn->prepare("DELETE ej FROM ekskul_jadwal ej WHERE ej.ekskul_id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$stmt->close();
$stmt = $conn->prepare("DELETE FROM ekskul WHERE id = ?");
$stmt->bind_param('i', $id);
if ($stmt->execute()) {
    set_flash('success', 'Ekskul beserta kalendernya dihapus.');
} else {
    set_flash('danger', 'Gagal menghapus ekskul.');
}
$stmt->close();
redirect(base_url('/pages/ekskul/index.php'));
