<?php
/**
 * Tambah menu Perangkat Pembelajaran ke tabel menus
 * Admin only — defense in depth (jangan andalkan .htaccess saja)
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_menu', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}
check_csrf();

// Cek apakah menu sudah ada
$check = $conn->query("SELECT id FROM menus WHERE nama_menu = 'Perangkat Pembelajaran' LIMIT 1");
if ($check && $check->num_rows > 0) {
    echo json_encode(['success' => true, 'message' => 'Menu sudah ada', 'id' => $check->fetch_assoc()['id']]);
    exit();
}

// Cek parent_id untuk header "Akademik"
$akademik = $conn->query("SELECT id FROM menus WHERE nama_menu = 'Akademik' AND is_header = 1 LIMIT 1");
$parentId = null;
if ($akademik && $akademik->num_rows > 0) {
    $parentId = $akademik->fetch_assoc()['id'];
}

// Insert menu
$stmt = $conn->prepare("INSERT INTO menus (nama_menu, icon, link, parent_id, is_active, urutan, is_header) VALUES (?, ?, ?, ?, 1, ?, 0)");
$nama = 'Perangkat Pembelajaran';
$icon = 'bi bi-book-half';
$link = '/pages/pembelajaran/index.php';
$urutan = 10;

$stmt->bind_param('sssii', $nama, $icon, $link, $parentId, $urutan);

if ($stmt->execute()) {
    audit_log($conn, 'ADD_MENU', 'Perangkat Pembelajaran');
    echo json_encode(['success' => true, 'message' => 'Menu berhasil ditambahkan', 'id' => $stmt->insert_id]);
} else {
    error_log("Add menu error: " . $conn->error);
    echo json_encode(['success' => false, 'error' => 'Gagal menyimpan data.']);
}
$stmt->close();
?>
