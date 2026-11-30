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

$result = $conn->query("SELECT id, mata_pelajaran, kelas, LENGTH(konten) as konten_len, SUBSTRING(konten, 1, 200) as konten_preview FROM perangkat_pembelajaran ORDER BY id DESC LIMIT 3");

echo "=== Perangkat Pembelajaran ===\n\n";
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "ID: {$row['id']} | {$row['mata_pelajaran']} Kelas {$row['kelas']}\n";
        echo "Konten length: {$row['konten_len']} bytes\n";
        echo "Preview: {$row['konten_preview']}\n\n";
    }
} else {
    echo "Tidak ada data\n";
}