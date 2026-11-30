<?php
/**
 * Migration: Setup menus table with roles
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php database/run_migration.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';

echo "<h2>Migration: Menu System</h2>";

// 1. Buat tabel menus_v2
try {
    $conn->query("DROP TABLE IF EXISTS menus_v2");
    $conn->query("
        CREATE TABLE menus_v2 (
            id INT AUTO_INCREMENT PRIMARY KEY,
            parent_id INT DEFAULT NULL,
            nama_menu VARCHAR(100) NOT NULL,
            icon VARCHAR(50) DEFAULT 'bi-circle',
            link VARCHAR(255) DEFAULT '#',
            urutan INT DEFAULT 0,
            is_header TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            roles VARCHAR(100) DEFAULT 'admin,guru,siswa',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "<p style='color:green;'>✓ Tabel 'menus_v2' berhasil dibuat</p>";
} catch (mysqli_sql_exception $e) {
    echo "<p style='color:red;'>✗ Error: " . $e->getMessage() . "</p>";
    die();
}

// 2. Insert menu
try {
    $conn->query("INSERT INTO menus_v2 (id, parent_id, nama_menu, icon, link, urutan, is_header, is_active, roles) VALUES
    (1, NULL, 'Dashboard', 'bi-grid-1x2-fill', '/index.php', 1, 0, 1, 'admin,guru,siswa'),
    (2, NULL, 'Manajemen Data', 'bi-database-fill-gear', '', 2, 1, 1, 'admin,guru'),
    (3, 2, 'Siswa', 'bi-people-fill', '/pages/siswa/index.php', 3, 0, 1, 'admin,guru'),
    (4, 2, 'Guru', 'bi-person-badge-fill', '/pages/guru/index.php', 4, 0, 1, 'admin,guru'),
    (5, 2, 'Mata Pelajaran', 'bi-book', '/pages/jabatan/index.php', 5, 0, 1, 'admin,guru'),
    (6, 2, 'Rombel', 'bi-grid-3x3-gap-fill', '/pages/rombel/index.php', 6, 0, 1, 'admin,guru'),
    (7, 2, 'Cari NISN', 'bi-upc-scan', '/pages/siswa/nisn.php', 7, 0, 1, 'admin,guru'),
    (20, 2, 'Akun Login Guru', 'bi-key', '/pages/guru/akun.php', 8, 0, 1, 'admin'),
    (8, NULL, 'Absensi', 'bi-person-check-fill', '', 10, 1, 1, 'admin,guru'),
    (9, 8, 'Absensi Guru', 'bi-person-check-fill', '/pages/absensi_guru/index.php', 11, 0, 1, 'admin,guru'),
    (10, 8, 'Absensi Siswa', 'bi-calendar-check-fill', '/pages/absensi_siswa/index.php', 12, 0, 1, 'admin,guru'),
    (30, NULL, 'Kurikulum', 'bi-book-half', '', 20, 1, 1, 'admin,guru'),
    (31, 30, 'Modul Ajar', 'bi-book-half', '/pages/pembelajaran/index.php', 21, 0, 1, 'admin,guru'),
    (32, 30, 'Input Nilai', 'bi-pencil-square', '/pages/nilai/index.php', 22, 0, 1, 'admin,guru'),
    (33, 30, 'Rapor', 'bi-file-earmark-pdf-fill', '/pages/rapor/index.php', 23, 0, 1, 'admin,guru'),
    (34, 30, 'Rapor PSTS', 'bi-journal-bookmark-fill', '/pages/psts/index.php', 24, 0, 1, 'admin,guru'),
    (35, 30, 'Tahun Ajaran', 'bi-calendar3', '/pages/rapor/tahun_ajaran.php', 25, 0, 1, 'admin,guru'),
    (40, NULL, 'Tata Usaha', 'bi-envelope-paper-fill', '', 30, 1, 1, 'admin'),
    (41, 40, 'Surat', 'bi-envelope-paper-fill', '/pages/surat/index.php', 31, 0, 1, 'admin'),
    (42, 40, 'Surat Edaran', 'bi-megaphone-fill', '/pages/surat/edaran.php', 32, 0, 1, 'admin'),
    (43, 40, 'Surat Izin/Sakit', 'bi-file-earmark-medical', '/pages/surat_izin/index.php', 33, 0, 1, 'admin'),
    (50, NULL, 'Data Alumni', 'bi-mortarboard-fill', '/pages/alumni/index.php', 40, 0, 1, 'admin'),
    (60, NULL, 'Sistem', 'bi-gear-fill', '', 50, 1, 1, 'admin'),
    (61, 60, 'Pengaturan', 'bi-gear-fill', '/pages/settings/sekolah.php', 51, 0, 1, 'admin'),
    (62, 60, 'Database', 'bi-database-fill-gear', '/pages/settings/database.php', 52, 0, 1, 'admin'),
    (99, NULL, 'Logout', 'bi-box-arrow-left', '/logout.php', 99, 0, 1, 'admin,guru,siswa')
    ");
    echo "<p style='color:green;'>✓ 26 menu berhasil ditambahkan</p>";
} catch (mysqli_sql_exception $e) {
    echo "<p style='color:red;'>✗ Error insert: " . $e->getMessage() . "</p>";
}

// 3. Rename tables (backup menus lama, rename menus_v2 ke menus)
try {
    // Cek apakah tabel menus lama ada
    $cek = $conn->query("SHOW TABLES LIKE 'menus'");
    if ($cek->num_rows > 0) {
        $conn->query("RENAME TABLE menus TO menus_backup, menus_v2 TO menus");
        echo "<p style='color:green;'>✓ Tabel lama di-rename ke 'menus_backup'</p>";
    } else {
        $conn->query("RENAME TABLE menus_v2 TO menus");
    }
    echo "<p style='color:green;'>✓ Tabel 'menus' siap digunakan</p>";
} catch (mysqli_sql_exception $e) {
    echo "<p style='color:orange;'>⚠ Rename gagal, gunakan 'menus_v2' sebagai nama tabel</p>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
}

// 4. Tampilkan hasil
echo "<hr><h3>Daftar Menu:</h3>";
echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse:collapse;'>";
echo "<tr style='background:#f0f0f0;'><th>ID</th><th>Nama Menu</th><th>Link</th><th>Roles</th></tr>";

$tableName = 'menus';
try {
    $allMenus = $conn->query("SELECT id, nama_menu, link, roles, parent_id FROM $tableName ORDER BY urutan ASC");
} catch (Exception $e) {
    $tableName = 'menus_v2';
    $allMenus = $conn->query("SELECT id, nama_menu, link, roles, parent_id FROM $tableName ORDER BY urutan ASC");
}

while ($m = $allMenus->fetch_assoc()) {
    $indent = $m['parent_id'] ? '&nbsp;&nbsp;&nbsp;&nbsp;' : '';
    $link = $m['link'] ?: '-';
    $bg = $m['parent_id'] ? '' : 'style="background:#f9f9f9; font-weight:bold;"';
    echo "<tr $bg>";
    echo "<td>{$m['id']}</td>";
    echo "<td>{$indent}" . htmlspecialchars($m['nama_menu']) . "</td>";
    echo "<td><code>{$link}</code></td>";
    echo "<td>{$m['roles']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<hr>";
echo "<p style='color:green; font-weight:bold;'>✓ Migration selesai!</p>";
echo "<p><a href='" . base_url('/index.php') . "'>← Kembali ke Dashboard</a></p>";
