<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$kelas = intval($_POST['kelas'] ?? 0);
if (!in_array($kelas, [0, 7, 8, 9, 89])) $kelas = 0;
$tab = $_POST['tab'] ?? '';
if (!in_array($tab, ['semua', 'bidang_studi', 'mulok'])) $tab = '';

$params = [];
if ($kelas > 0) $params['kelas'] = $kelas;
if (!empty($tab)) $params['tab'] = $tab;
$redir_url = '/pages/jabatan/index.php' . (!empty($params) ? '?' . http_build_query($params) : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Method tidak diizinkan!');
    redirect(base_url($redir_url));
}

check_csrf();

$id = intval($_POST['id'] ?? 0);
if (!$id) {
    set_flash('danger', 'ID mata pelajaran tidak valid!');
    redirect(base_url($redir_url));
}

// Cek apakah jabatan masih digunakan (via guru_jabatan)
$cek = $conn->prepare("SELECT COUNT(*) as total FROM guru_jabatan WHERE jabatan_id=?");
$cek->bind_param("i", $id);
$cek->execute();
$guna = $cek->get_result()->fetch_assoc()['total'];
$cek->close();

if ($guna > 0) {
    set_flash('danger', 'Mata pelajaran masih digunakan oleh ' . $guna . ' guru! Tidak dapat dihapus.');
    redirect(base_url($redir_url));
}

$stmt = $conn->prepare("DELETE FROM jabatan WHERE id=?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    set_flash('success', 'Data mata pelajaran berhasil dihapus!');
} else {
    error_log("DB Error: " . ($conn->error ?? $stmt->error ?? 'unknown'));
    set_flash('danger', 'Terjadi kesalahan database. Silakan coba lagi.');
}
$stmt->close();

redirect(base_url($redir_url));
