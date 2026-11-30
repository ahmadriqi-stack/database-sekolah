<?php
/**
 * CEK KONTEN — Read-only diagnostic
 * Hanya admin yang boleh mengakses.
 */
header('Content-Type: text/plain; charset=utf-8');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_diag', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    exit("Database tidak terkoneksi.\n");
}

$result = $conn->query('SELECT id, mata_pelajaran, kelas, LENGTH(konten) as len, LEFT(konten, 100) as preview FROM perangkat_pembelajaran ORDER BY id DESC LIMIT 5');
if (!$result) {
    http_response_code(500);
    exit("Query gagal: " . $conn->error . "\n");
}

echo "=== Perangkat Pembelajaran ===\n";
while ($row = $result->fetch_assoc()) {
    echo "ID: {$row['id']} | {$row['mata_pelajaran']} Kelas {$row['kelas']} | Len: {$row['len']} bytes\n";
    echo "  Preview: {$row['preview']}\n\n";
}