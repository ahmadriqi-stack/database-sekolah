<?php
/**
 * API Absensi Guru Scan
 * POST { code: "GURU:123", nip: "xxx", status: "hadir|sakit|izin|alpha" }
 */
header('Content-Type: application/json; charset=utf-8');

try {
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) || $conn->connect_error) {
    throw new Exception('Database tidak terkoneksi');
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Tidak sah — Silakan login']);
    exit();
}

// Absensi guru hanya untuk admin/guru — bukan user lain
if (!in_array(get_user_role(), ['admin', 'guru'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Hanya admin/guru yang dapat melakukan scan absensi guru']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Metode tidak diizinkan']);
    exit();
}

// CSRF
$csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verify_csrf($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token keamanan tidak valid']);
    exit();
}

// Rate limit — 60 scan / 60 detik per user+IP
if (!check_rate_limit('absensi_guru_qr_scan', 60, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak scan. Mohon tunggu sebentar.']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$code = trim($input['code'] ?? '');
$nipInput = trim($input['nip'] ?? '');
$status = $input['status'] ?? 'hadir';
$tanggal = date('Y-m-d');

// Validate status
$allowed_status = ['hadir', 'sakit', 'izin', 'alpha'];
if (!in_array($status, $allowed_status)) {
    $status = 'hadir';
}

$guru_id = 0;

// Parse code: GURU:123
if (preg_match('/^GURU:(\d+)$/', $code, $m)) {
    $guru_id = intval($m[1]);
} elseif ($nipInput) {
    // Cari guru berdasarkan NIP
    $stmt = $conn->prepare("SELECT id FROM guru WHERE nip = ? LIMIT 1");
    $stmt->bind_param("s", $nipInput);
    $stmt->execute();
    $result = $stmt->get_result();
    $found = $result->fetch_assoc();
    $stmt->close();

    if ($found) {
        $guru_id = $found['id'];
    } else {
        echo json_encode(['success' => false, 'error' => 'Guru dengan NIP ' . $nipInput . ' tidak ditemukan']);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Format tidak valid. Kirim code GURU:id atau NIP guru']);
    exit();
}

// Ambil data guru
$stmt = $conn->prepare("SELECT id, nama_lengkap, nip, mata_kuliah FROM guru WHERE id=? AND status='aktif'");
$stmt->bind_param("i", $guru_id);
$stmt->execute();
$guru = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$guru) {
    echo json_encode(['success' => false, 'error' => 'Guru tidak ditemukan atau tidak aktif']);
    exit();
}

// Cek sudah ada absensi hari ini
$check = $conn->prepare("SELECT id, status FROM absensi_guru WHERE guru_id=? AND tanggal=?");
$check->bind_param("is", $guru_id, $tanggal);
$check->execute();
$existing = $check->get_result()->fetch_assoc();
$check->close();

$keterangan = trim($input['keterangan'] ?? 'Scan QR');

if ($existing) {
    // Update
    $stmt = $conn->prepare("UPDATE absensi_guru SET status=?, keterangan=? WHERE guru_id=? AND tanggal=?");
    $stmt->bind_param("ssis", $status, $keterangan, $guru_id, $tanggal);
    $stmt->execute();
    $stmt->close();
    $action = 'updated';
} else {
    // Insert baru
    $stmt = $conn->prepare("INSERT INTO absensi_guru (guru_id, tanggal, status, keterangan) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $guru_id, $tanggal, $status, $keterangan);
    $stmt->execute();
    $stmt->close();
    $action = 'inserted';
}

echo json_encode([
    'success' => true,
    'type' => 'GURU',
    'nama' => $guru['nama_lengkap'],
    'nip' => $guru['nip'] ?? '-',
    'mata_kuliah' => $guru['mata_kuliah'] ?? '',
    'status' => $status,
    'waktu' => date('H:i:s'),
    'tanggal' => $tanggal,
    'action' => $action,
]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Kesalahan server internal']);
}
