<?php
/**
 * Aktifkan Semua Guru
 * POST only + CSRF required
 */
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Metode request tidak valid.');
    redirect(base_url('/pages/guru/index.php'));
}

check_csrf();

// Only admin can bulk activate/deactivate
if (get_user_role() !== 'admin') {
    set_flash('danger', 'Hanya admin yang dapat mengaktifkan semua guru.');
    redirect(base_url('/pages/guru/index.php'));
}

// Count nonaktif guru
$count = intval($conn->query("SELECT COUNT(*) AS c FROM guru WHERE status = 'nonaktif'")->fetch_assoc()['c']);

if ($count === 0) {
    // Check if all already aktif
    $total = intval($conn->query("SELECT COUNT(*) AS c FROM guru")->fetch_assoc()['c']);
    if ($total === 0) {
        set_flash('warning', 'Tidak ada data guru.');
    } else {
        set_flash('warning', 'Semua guru sudah dalam status aktif.');
    }
    redirect(base_url('/pages/guru/index.php'));
}

$conn->query("UPDATE guru SET status = 'aktif'");
$updated = $conn->affected_rows;
$conn->close();

set_flash('success', "Berhasil mengaktifkan $updated guru.");
redirect(base_url('/pages/guru/index.php'));
?>
