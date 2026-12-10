<?php
$page_title = 'Hapus Semua Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Guard method terlebih dahulu sebelum CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Metode tidak diizinkan.');
    redirect(base_url('/pages/siswa/index.php'));
    exit;
}

// CSRF check
check_csrf();

// Get total count before deletion for flash message
$total_before = $conn->query("SELECT COUNT(*) as cnt FROM siswa")->fetch_assoc()['cnt'];

// Delete all siswa (FK cascade will handle related records in nilai, rapor, absensi_siswa, surat_izin_sakit)
$stmt = $conn->prepare("DELETE FROM siswa");
if ($stmt) {
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    $stmt->close();

    audit_log($conn, 'HAPUS_SEMUA_SISWA', "Menghapus $deleted siswa (sebelumnya ada $total_before)");
    wa_notify('HAPUS_SISWA_SEMUA', "Menghapus $deleted siswa (sebelumnya ada $total_before)");

    set_flash('success', "Berhasil menghapus <strong>$deleted siswa</strong>. Semua data terkait (nilai, rapor, absensi, dll.) juga telah dihapus.");
} else {
    error_log("Hapus semua siswa error: " . $conn->error);
    set_flash('danger', 'Gagal menghapus data siswa. Silakan coba lagi.');
    audit_log($conn, 'HAPUS_SEMUA_SISWA_GAGAL', $conn->error);
}

redirect(base_url('/pages/siswa/index.php'));
