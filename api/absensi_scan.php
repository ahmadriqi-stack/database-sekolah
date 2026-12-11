<?php
/**
 * API Absensi Scan QR Code
 * POST { code: "SISWA:123" or "GURU:456", nisn: "0012345001", tanggal: "2026-09-09" }
 */
header('Content-Type: application/json; charset=utf-8');

// Wrap everything in try-catch to prevent empty responses
try {
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) || $conn->connect_error) {
    throw new Exception('Database tidak terkoneksi');
}

// Autentikasi - pastikan user sudah login
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Tidak sah - Silakan login terlebih dahulu']);
    exit();
}

// Scan absensi hanya admin/guru/wali_kelas
if (!in_array(get_user_role(), ['admin', 'guru', 'wali_kelas'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Hanya admin/guru yang dapat melakukan scan absensi']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Metode tidak diizinkan']);
    exit();
}

// CSRF verification
$csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verify_csrf($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token keamanan tidak valid']);
    exit();
}

// Rate limit — 60 scan / 60 detik per user+IP
if (!check_rate_limit('absensi_qr_scan', 60, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak scan. Mohon tunggu sebentar.']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$code = trim($input['code'] ?? '');
$nisnInput = trim($input['nisn'] ?? '');
// Tanggal selalu dari server; jangan percaya input klien.
$tanggal = date('Y-m-d');

$type = '';
$id = 0;

// Parse code: SISWA:123 or GURU:456
if (preg_match('/^(SISWA|GURU):(\d+)$/', $code, $m)) {
    $type = $m[1];
    $id = intval($m[2]);
} elseif ($nisnInput) {
    // Cari siswa berdasarkan NISN
    $stmt = $conn->prepare("SELECT id FROM siswa WHERE nisn = ? AND status = 'aktif' LIMIT 1");
    $stmt->bind_param("s", $nisnInput);
    $stmt->execute();
    $result = $stmt->get_result();
    $siswaFound = $result->fetch_assoc();
    $stmt->close();

    if ($siswaFound) {
        $type = 'SISWA';
        $id = $siswaFound['id'];
    } else {
        echo json_encode(['success' => false, 'error' => 'Siswa tidak ditemukan']);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Format tidak valid. Harus SISWA:id, GURU:id, atau NISN siswa']);
    exit();
}

if ($type === 'SISWA') {
    // Cek siswa - ambil rombel_id juga untuk absensi_siswa
    $stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis, s.rombel_id, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.id=? AND s.status='aktif'");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$siswa) {
        echo json_encode(['success' => false, 'error' => 'Siswa tidak ditemukan atau tidak aktif']);
        exit();
    }

    $rombelId = $siswa['rombel_id'];

    // Scope: wali kelas hanya boleh scan siswa rombel yang diampunya
    if (get_user_role() !== 'admin' && !is_wali_kelas($conn, $rombelId)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Akses ditolak — hanya wali kelas rombel tersebut']);
        exit();
    }

    // Cek sudah scan hari ini
    $check = $conn->prepare("SELECT id FROM absensi_siswa WHERE siswa_id=? AND tanggal=?");
    $check->bind_param("is", $id, $tanggal);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing) {
        // Update status jadi hadir
        $stmt = $conn->prepare("UPDATE absensi_siswa SET status='hadir', keterangan='Scan QR' WHERE siswa_id=? AND tanggal=?");
        $stmt->bind_param("is", $id, $tanggal);
        $stmt->execute();
        $stmt->close();
        $action = 'updated';
    } else {
        // Insert baru (dengan rombel_id)
        $stmt = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status, keterangan) VALUES (?, ?, ?, 'hadir', 'Scan QR')");
        $stmt->bind_param("iis", $id, $rombelId, $tanggal);
        $stmt->execute();
        $stmt->close();
        $action = 'inserted';
    }

    echo json_encode([
        'success' => true,
        'type' => 'SISWA',
        'nama' => $siswa['nama_lengkap'],
        'identitas' => $siswa['nis'] ?? '-',
        'kelas' => $siswa['nama_kelas'] ?? '-',
        'waktu' => date('H:i:s'),
        'tanggal' => $tanggal,
        'action' => $action,
    ]);

} else {
    // GURU
    $stmt = $conn->prepare("SELECT id, nama_lengkap, nip FROM guru WHERE id=? AND status='aktif'");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $guru = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$guru) {
        echo json_encode(['success' => false, 'error' => 'Guru tidak ditemukan atau tidak aktif']);
        exit();
    }

    // Non-admin hanya boleh absensi diri sendiri: GURU:<id> harus milik user login
    if (get_user_role() !== 'admin') {
        $me = $conn->prepare("SELECT id FROM guru WHERE referensi_id=? LIMIT 1");
        $me->bind_param("i", $_SESSION['user_id'] ?? 0);
        $me->execute();
        $me_row = $me->get_result()->fetch_assoc();
        $me->close();
        if (!$me_row || $me_row['id'] !== $id) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Hanya boleh absensi diri sendiri.']);
            exit();
        }
    }

    // Cek sudah scan hari ini
    $check = $conn->prepare("SELECT id FROM absensi_guru WHERE guru_id=? AND tanggal=?");
    $check->bind_param("is", $id, $tanggal);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing) {
        $stmt = $conn->prepare("UPDATE absensi_guru SET status='hadir', keterangan='Scan QR' WHERE guru_id=? AND tanggal=?");
        $stmt->bind_param("is", $id, $tanggal);
        $stmt->execute();
        $stmt->close();
        $action = 'updated';
    } else {
        $stmt = $conn->prepare("INSERT INTO absensi_guru (guru_id, tanggal, status, keterangan) VALUES (?, ?, 'hadir', 'Scan QR')");
        $stmt->bind_param("is", $id, $tanggal);
        $stmt->execute();
        $stmt->close();
        $action = 'inserted';
    }

    echo json_encode([
        'success' => true,
        'type' => 'GURU',
        'nama' => $guru['nama_lengkap'],
        'identitas' => $guru['nip'] ?? '-',
        'kelas' => '-',
        'waktu' => date('H:i:s'),
        'tanggal' => $tanggal,
        'action' => $action,
    ]);
}

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Kesalahan server internal'
    ]);
}
