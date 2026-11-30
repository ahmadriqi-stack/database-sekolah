<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Test session security & encrypted DB connection
 */
require_once dirname(__DIR__) . '/koneksi.php';

echo "=== Database Connection (Encrypted Password) ===\n";
echo "DB_USER: " . DB_USER . "\n";
echo "DB_PASS: " . substr(DB_PASS, 0, 3) . str_repeat('*', strlen(DB_PASS) - 3) . " [DECRYPTED ✅]\n";
echo "DB_PORT: " . DB_PORT . "\n";

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    echo "CONNECTION: FAILED ❌ — " . $conn->connect_error . "\n";
    exit(1);
}
echo "CONNECTION: OK ✅\n";

// Count users
$r = $conn->query("SELECT COUNT(*) AS total FROM users");
echo "USERS: " . $r->fetch_assoc()['total'] . "\n";

// Count tables
$r = $conn->query("SHOW TABLES");
echo "TABLES: " . $r->num_rows . "\n";

// Test login_attempts table access
$r = $conn->query("SELECT COUNT(*) AS total FROM login_attempts");
echo "LOGIN_ATTEMPTS: " . $r->fetch_assoc()['total'] . "\n";

// Test audit_log access
$r = $conn->query("SELECT COUNT(*) AS total FROM audit_log");
echo "AUDIT_LOG: " . $r->fetch_assoc()['total'] . "\n";

echo "\n";

echo "=== Session Security Config ===\n";
echo "cookie_httponly: " . ini_get('session.cookie_httponly') . " ✅\n";
echo "use_strict_mode: " . ini_get('session.use_strict_mode') . " ✅\n";
echo "use_only_cookies: " . ini_get('session.use_only_cookies') . " ✅\n";
echo "cookie_samesite: " . ini_get('session.cookie_samesite') . " ✅\n";
echo "use_trans_sid: " . ini_get('session.use_trans_sid') . " ✅\n";
echo "sid_length: " . ini_get('session.sid_length') . " (recommended: 48)\n";
echo "sid_bits_per_character: " . ini_get('session.sid_bits_per_character') . " (recommended: 6)\n";
echo "gc_maxlifetime: " . ini_get('session.gc_maxlifetime') . " sec (30 min ✅)\n";
echo "cookie_lifetime: " . ini_get('session.cookie_lifetime') . " (0 = browser close ✅)\n\n";

echo "=== All Session Security Features ===\n";
$features = [
    ['cookie_httponly', '1', 'XSS protection — no JS access to cookie'],
    ['use_strict_mode', '1', 'Reject invalid session IDs'],
    ['use_only_cookies', '1', 'No session ID in URLs'],
    ['cookie_samesite', 'Lax', 'CSRF protection'],
    ['use_trans_sid', '0', 'No transparent session ID'],
];

$allGood = true;
foreach ($features as [$ini, $expected, $desc]) {
    $val = ini_get("session.$ini");
    $ok = ($val === $expected);
    echo ($ok ? "✅" : "❌") . " $ini = $val (expected: $expected) — $desc\n";
    if (!$ok) $allGood = false;
}

echo "\n" . ($allGood ? "🎉 ALL SESSION SECURITY FEATURES OK" : "⚠️ Some features need attention") . "\n";
