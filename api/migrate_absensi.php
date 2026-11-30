<?php
/**
 * Migrasi tabel absensi
 * Admin only — defense in depth (jangan andalkan .htaccess saja)
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_migrate', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo "Method not allowed. Gunakan POST.\n";
    exit();
}
check_csrf();

// 1. Create absensi table
$sql = "CREATE TABLE IF NOT EXISTS absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    siswa_id INT NOT NULL,
    tanggal DATE NOT NULL,
    jam_masuk TIME DEFAULT NULL,
    jam_keluar TIME DEFAULT NULL,
    status ENUM('hadir', 'sakit', 'izin', 'alpha', 'terlambat') DEFAULT 'hadir',
    keterangan TEXT DEFAULT NULL,
    scan_by VARCHAR(100) DEFAULT NULL COMMENT 'Nama guru yang scan',
    scan_type ENUM('guru_piket', 'wali_kelas', 'manual') DEFAULT 'guru_piket',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_absensi (siswa_id, tanggal),
    FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($sql) === TRUE) {
    echo "Tabel absensi berhasil dibuat!\n";
} else {
    echo "Kesalahan: " . $conn->error . "\n";
}

// 2. Add index for faster queries (suppress duplicate-index errors)
@$conn->query("CREATE INDEX idx_absensi_tanggal ON absensi(tanggal)");
@$conn->query("CREATE INDEX idx_absensi_status ON absensi(status)");

audit_log($conn, 'MIGRATE_ABSENSI', 'Run absensi migration');

echo "\nDatabase migration absensi selesai!\n";
?>
