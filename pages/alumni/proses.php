<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(base_url('/pages/alumni/index.php'));

check_csrf();

$action = $_POST['action'] ?? '';
$siswa_id = intval($_POST['siswa_id'] ?? 0);

if (!$siswa_id) {
    set_flash('danger', 'ID siswa tidak valid!');
    redirect(base_url('/pages/alumni/index.php'));
}

if ($action === 'luluskan') {
    // Jadikan alumni (status = lulus)
    $stmt = $conn->prepare("UPDATE siswa SET status='lulus' WHERE id=? AND status='aktif'");
    $stmt->bind_param("i", $siswa_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        set_flash('success', 'Siswa berhasil dijadikan alumni!');
    } else {
        set_flash('warning', 'Siswa tidak ditemukan atau sudah alumni.');
    }
    $stmt->close();
} elseif ($action === 'aktifkan') {
    // Kembalikan ke status aktif
    $stmt = $conn->prepare("UPDATE siswa SET status='aktif' WHERE id=? AND status='lulus'");
    $stmt->bind_param("i", $siswa_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        set_flash('success', 'Siswa berhasil dikembalikan ke status aktif!');
    } else {
        set_flash('warning', 'Siswa tidak ditemukan atau sudah aktif.');
    }
    $stmt->close();
} else {
    set_flash('danger', 'Aksi tidak dikenali!');
}

// Redirect back based on referer
$referer = $_SERVER['HTTP_REFERER'] ?? '';
if (strpos($referer, 'alumni/atur') !== false) {
    redirect(base_url('/pages/alumni/atur.php'));
} elseif (strpos($referer, 'alumni/detail') !== false) {
    redirect(base_url('/pages/alumni/detail.php?id=' . $siswa_id));
} else {
    redirect(base_url('/pages/alumni/index.php'));
}
