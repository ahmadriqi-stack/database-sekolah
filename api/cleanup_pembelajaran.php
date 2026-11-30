<?php
/**
 * Cleanup pembelajaran script - requires admin authentication
 */
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_cleanup', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

// Delete broken entries (konten = "0" or empty)
$result = $conn->query("DELETE FROM perangkat_pembelajaran WHERE konten = '0' OR konten IS NULL OR konten = '' OR LENGTH(konten) < 10");

echo "Deleted {$result->affected_rows} broken entries\n";

// Show remaining
$remaining = $conn->query("SELECT COUNT(*) as jml FROM perangkat_pembelajaran");
$row = $remaining->fetch_assoc();
echo "Remaining entries: {$row['jml']}\n";
?>
