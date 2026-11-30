<?php
/**
 * Fix menu: set is_header = 0 untuk parent yang punya children
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php database/fix_menu.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';

echo "<h2>Fix Menu Headers</h2>";

// Cari tabel yang ada
$tableName = '';
foreach (['menus', 'menus_v2'] as $t) {
    try {
        $cek = $conn->query("SELECT COUNT(*) as jml FROM $t");
        if ($cek) {
            $tableName = $t;
            break;
        }
    } catch (Exception $e) {
        continue;
    }
}

if (empty($tableName)) {
    echo "<p style='color:red;'>Tabel menus tidak ditemukan!</p>";
    die();
}

echo "<p>Using table: <strong>$tableName</strong></p>";

// Set is_header = 0 untuk semua parent yang punya children
$conn->query("UPDATE $tableName SET is_header = 0 WHERE id IN (SELECT parent_id FROM $tableName WHERE parent_id IS NOT NULL GROUP BY parent_id)");
$affected = $conn->affected_rows;

echo "<p style='color:green;'>✓ $affected menu header diperbaiki</p>";

// Tampilkan hasil
echo "<h3>Daftar Menu:</h3>";
echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse:collapse;'>";
echo "<tr style='background:#f0f0f0;'><th>ID</th><th>Parent</th><th>Nama Menu</th><th>Link</th><th>is_header</th><th>Roles</th></tr>";

$allMenus = $conn->query("SELECT * FROM $tableName ORDER BY urutan ASC, id ASC");
while ($m = $allMenus->fetch_assoc()) {
    $indent = $m['parent_id'] ? '&nbsp;&nbsp;&nbsp;&nbsp;' : '';
    $bg = $m['is_header'] ? '#dbeafe' : ($m['parent_id'] ? '#fff' : '#f9f9f9');
    echo "<tr style='background:$bg;'>";
    echo "<td>{$m['id']}</td>";
    echo "<td>" . ($m['parent_id'] ?: '-') . "</td>";
    echo "<td>{$indent}" . htmlspecialchars($m['nama_menu']) . "</td>";
    echo "<td><code>" . ($m['link'] ?: '-') . "</code></td>";
    echo "<td>{$m['is_header']}</td>";
    echo "<td>{$m['roles']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<hr><p><a href='" . base_url('/index.php') . "'>← Kembali ke Dashboard</a></p>";
