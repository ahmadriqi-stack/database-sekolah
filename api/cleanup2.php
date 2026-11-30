<?php
/**
 * Cleanup script — hapus perangkat pembelajaran dengan konten kosong (< 10 bytes)
 * Admin only, rate-limited.
 */
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';
require_admin();

if (!check_rate_limit('api_cleanup', 3, 60)) {
    http_response_code(429);
    echo "Terlalu banyak request. Coba lagi nanti.\n";
    exit;
}

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    echo "Database tidak terkoneksi.\n";
    exit;
}

$stmt = $conn->prepare("DELETE FROM perangkat_pembelajaran WHERE LENGTH(konten) < 10");
if (!$stmt) {
    http_response_code(500);
    echo "Prepare gagal: " . $conn->error . "\n";
    exit;
}
$stmt->execute();
$deleted = $stmt->affected_rows;
$stmt->close();

$cnt = $conn->query("SELECT COUNT(*) as jml FROM perangkat_pembelajaran")->fetch_assoc()['jml'];
echo "Cleanup done. Deleted: $deleted. Remaining: $cnt entries\n";