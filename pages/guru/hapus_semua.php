<?php
/**
 * Hapus Semua Guru
 * POST only + CSRF required
 */
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('danger', 'Metode request tidak valid.');
    redirect(base_url('/pages/guru/index.php'));
}

check_csrf();

// Only admin can delete all
if (get_user_role() !== 'admin') {
    set_flash('danger', 'Hanya admin yang dapat menghapus semua guru.');
    redirect(base_url('/pages/guru/index.php'));
}

// Count first
$count = intval($conn->query("SELECT COUNT(*) AS c FROM guru")->fetch_assoc()['c']);

if ($count === 0) {
    set_flash('warning', 'Tidak ada data guru untuk dihapus.');
    redirect(base_url('/pages/guru/index.php'));
}

// Delete all guru (foreign keys with CASCADE will handle related records)
$conn->query("DELETE FROM guru");
$deleted = $conn->affected_rows;

// Also delete guru user accounts
$conn->query("DELETE FROM users WHERE role = 'guru'");
$deleted_users = $conn->affected_rows;

audit_log($conn, 'HAPUS_GURU_SEMUA', "Menghapus semua guru: $deleted row, $deleted_users akun");
$conn->close();

set_flash('success', "Berhasil menghapus $deleted guru, $deleted_users akun login, beserta data terkait.");
redirect(base_url('/pages/guru/index.php'));
?>
