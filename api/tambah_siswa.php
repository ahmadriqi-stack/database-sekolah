<?php
/**
 * API: Tambah Siswa (AJAX)
 * Menerima JSON dan menyimpan data siswa baru.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
// Admin atau wali kelas rombel yang bersangkutan
require_guru_or_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_tambah_siswa', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

// Verify CSRF
$csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
if (!verify_csrf($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
    exit;
}

$is_admin = (get_user_role() === 'admin');

// Ambil & validasi input
$nis = trim($input['nis'] ?? '');
$nisn = trim($input['nisn'] ?? '');
$nama = trim($input['nama_lengkap'] ?? '');
$jk = $input['jenis_kelamin'] ?? '';
$tempat_lahir = trim($input['tempat_lahir'] ?? '');
 $tanggal_lahir = $input['tanggal_lahir'] ?? '';
$agama = $input['agama'] ?? 'Islam';
$alamat = trim($input['alamat'] ?? '');
$no_hp = trim($input['no_hp'] ?? '');
$nama_ortu = trim($input['nama_ortu'] ?? '');
$no_hp_ortu = trim($input['no_hp_ortu'] ?? '');
$rombel_id = intval($input['rombel_id'] ?? 0) ?: null;
$status = $input['status'] ?? 'aktif';

// Sanitize
$nis = preg_replace('/[^0-9a-zA-Z]/', '', $nis);
$nisn = preg_replace('/[^0-9]/', '', $nisn);

// Validasi
if (empty($nama) || empty($jk)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Nama lengkap dan jenis kelamin harus diisi!']);
    exit;
}

if (!$is_admin && !$rombel_id) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Rombel/kelas wajib dipilih.']);
    exit;
}

if (!$is_admin && !is_wali_kelas($conn, $rombel_id)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akses ditolak — Anda bukan wali kelas rombel ini.']);
    exit;
}

// Simpan
$stmt = $conn->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, alamat, no_hp, nama_ortu, no_hp_ortu, rombel_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("sssssssssssis", $nis, $nisn, $nama, $jk, $tempat_lahir, $tanggal_lahir, $agama, $alamat, $no_hp, $nama_ortu, $no_hp_ortu, $rombel_id, $status);

if ($stmt->execute()) {
    $new_id = $stmt->insert_id;
    $stmt->close();
    wa_notify('TAMBAH_SISWA', "Siswa '$nama' (ID: $new_id) ditambahkan via API");

    echo json_encode([
        'success' => true,
        'message' => "Data siswa '$nama' berhasil ditambahkan!",
        'siswa_id' => $new_id
    ]);
} else {
    error_log("tambah_siswa gagal: " . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gagal menyimpan data siswa.']);
}
