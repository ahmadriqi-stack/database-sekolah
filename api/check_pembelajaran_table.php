<?php
/**
 * Cek/buat tabel perangkat_pembelajaran — ADMIN ONLY
 * Defense-in-depth: jangan andalkan .htaccess saja
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_table_check', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Gunakan POST.']);
    exit();
}
check_csrf();

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $check = $conn->query("SHOW TABLES LIKE 'perangkat_pembelajaran'");
    $tableExists = ($check && $check->num_rows > 0);

    $result = ['table_exists' => $tableExists];

    if (!$tableExists) {
        $sql = "CREATE TABLE IF NOT EXISTS perangkat_pembelajaran (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mata_pelajaran VARCHAR(100) NOT NULL,
            kelas INT NOT NULL,
            fase VARCHAR(5) DEFAULT 'F',
            tema VARCHAR(255) NOT NULL,
            sub_tema VARCHAR(255) DEFAULT '',
            alokasi_waktu INT DEFAULT 2,
            jumlah_pertemuan INT DEFAULT 1,
            konten LONGTEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        if ($conn->query($sql)) {
            $result['created'] = true;
            $result['message'] = 'Tabel berhasil dibuat';
        } else {
            $result['created'] = false;
            $result['error'] = $conn->error;
        }
    } else {
        $result['created'] = false;
        $result['message'] = 'Tabel sudah ada';
    }

    audit_log($conn, 'CHECK_PEMBELAJARAN_TABLE', $tableExists ? 'exists' : 'created');
    echo json_encode($result, JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Terjadi kesalahan. Silakan coba lagi.']);
}
?>
