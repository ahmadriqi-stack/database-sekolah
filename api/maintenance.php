<?php
/**
 * Consolidated Maintenance & Setup Utilities
 * Combines functionality from: test_gemini.php, test_groq.php, test_generate.php,
 * check_*.php, cleanup*.php, fix_*.php, debug_*.php, setup_*.php
 */

header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Method Not Allowed';
    exit;
}

check_csrf();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_maintenance', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

echo "=== e-Rapor Maintenance Tools ===\n\n";
echo "Use this file for debugging, setup, and maintenance tasks.\n\n";

// Check database connection
echo "Database: " . DB_NAME . "\n";
echo "Connection: " . ($conn->connect_error ? "FAILED" : "OK") . "\n\n";

// List all tables (capped to limit diagnostic output)
$tables = $conn->query("SHOW TABLES");
echo "Tables:\n";
$n = 0;
while ($t = $tables->fetch_row()) {
    if ($n++ >= 100) {
        echo "  ... (more tables truncated)\n";
        break;
    }
    echo "  - {$t[0]}\n";
}
?>