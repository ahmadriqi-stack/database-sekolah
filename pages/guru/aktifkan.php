<?php
require_once __DIR__ . '/../../includes/auth.php';
// Nonaktifkan/aktifkan guru = mutasi sensitif → admin only
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/guru/index.php'));
}
check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) redirect(base_url('/pages/guru/index.php'));

// Ambil status saat ini
$stmt = $conn->prepare("SELECT status FROM guru WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$r = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($r) {
    $new_status = ($r['status'] === 'aktif') ? 'nonaktif' : 'aktif';
    $stmt2 = $conn->prepare("UPDATE guru SET status = ? WHERE id = ?");
    $stmt2->bind_param("si", $new_status, $id);
    if ($stmt2->execute()) {
        $label = ($new_status === 'aktif') ? 'diaktifkan' : 'dinonaktifkan';
        set_flash('success', "Guru berhasil $label!");
    } else {
        set_flash('danger', 'Gagal mengubah status guru!');
    }
    $stmt2->close();
} else {
    set_flash('danger', 'Data guru tidak ditemukan!');
}

redirect(base_url('/pages/guru/index.php'));
