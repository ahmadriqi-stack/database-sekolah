<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/rombel/index.php'));
}
check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) redirect(base_url('/pages/rombel/index.php'));

// Cek apakah masih ada siswa di rombel ini
$cek = $conn->prepare("SELECT COUNT(*) as total FROM siswa WHERE rombel_id=? AND status='aktif'");
$cek->bind_param("i", $id);
$cek->execute();
$jumlah = $cek->get_result()->fetch_assoc()['total'];
$cek->close();

if ($jumlah > 0) {
    set_flash('danger', 'Rombel masih memiliki ' . $jumlah . ' siswa aktif! Pindahkan siswa terlebih dahulu.');
    redirect(base_url('/pages/rombel/index.php'));
}

$stmt = $conn->prepare("DELETE FROM rombel WHERE id = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    set_flash('success', 'Rombel berhasil dihapus!');
} else {
    set_flash('danger', 'Gagal menghapus rombel!');
}
$stmt->close();
redirect(base_url('/pages/rombel/index.php'));
