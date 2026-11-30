<?php
/**
 * API Kehadiran Guru — Hapus record absensi
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_kehadiran', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// CSRF wajib untuk aksi tulis
if ($action !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (empty($csrf) || !verify_csrf($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
        exit();
    }
}

switch ($action) {

    case 'delete':
        $id = intval($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'ID tidak valid']);
            exit();
        }

        // Ambil data dulu untuk audit log
        $stmt = $conn->prepare("SELECT a.*, g.nama_lengkap FROM absensi_guru a JOIN guru g ON a.guru_id=g.id WHERE a.id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['success' => false, 'error' => 'Data tidak ditemukan']);
            exit();
        }

        $stmt = $conn->prepare("DELETE FROM absensi_guru WHERE id=?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            audit_log($conn, 'KEHADIRAN_GURU_DELETE', "Hapus absensi guru: {$row['nama_lengkap']} ({$row['tanggal']}) - {$row['status']}");
            echo json_encode(['success' => true, 'message' => 'Data berhasil dihapus']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Gagal menghapus data']);
        }
        $stmt->close();
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Action tidak valid']);
        break;
}
?>
