<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Hanya menerima POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(base_url('/pages/surat_izin/index.php'));
}

check_csrf();

$id = intval($_POST['id'] ?? 0);
$status = $_POST['status'] ?? '';

if (!$id || !in_array($status, ['diterima', 'ditolak'])) {
    redirect(base_url('/pages/surat_izin/index.php'));
}

$stmt = $conn->prepare("UPDATE surat_izin_sakit SET status=?, disetujui_oleh=? WHERE id=?");
$user_id = $_SESSION['user_id'];
$stmt->bind_param("sii", $status, $user_id, $id);
if ($stmt->execute()) {
    set_flash('success', 'Surat izin/sakit berhasil ' . ($status == 'diterima' ? 'disetujui' : 'ditolak') . '!');
} else {
    error_log("Gagal update status surat izin id=$id: " . $conn->error);
    set_flash('danger', 'Gagal memproses surat izin!');
}
$stmt->close();

redirect(base_url('/pages/surat_izin/index.php'));
