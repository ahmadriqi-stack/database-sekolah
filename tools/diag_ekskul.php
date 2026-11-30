<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Diagnosa modul ekskul — CLI saja (tools/.htaccess deny web).
 * Jalankan: php tools/diag_ekskul.php
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
echo "PHP " . PHP_VERSION . " | " . $root . "\n\n";

require_once $root . '/config/database.php';
require_once $root . '/includes/ekskul_schema.php';

echo "DB: " . DB_NAME . "@" . DB_HOST . ":" . DB_PORT . " user=" . DB_USER . "\n";
echo "DB_PASS set: " . (DB_PASS !== '' && DB_PASS !== false ? 'yes (len=' . strlen((string)DB_PASS) . ')' : 'NO') . "\n";

$conn = null;
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n";
}
if (!$conn || $conn->connect_error) {
    echo "CONNECT FAIL: " . ($conn ? $conn->connect_error : 'null') . "\n";
    exit(1);
}
echo "CONNECT OK\n";
$conn->set_charset('utf8mb4');

$res = $conn->query("SELECT DATABASE() AS db, VERSION() AS v");
$row = $res ? $res->fetch_assoc() : null;
echo "Active DB: " . ($row['db'] ?? '?') . " | MySQL " . ($row['v'] ?? '?') . "\n";

$grants = $conn->query("SHOW GRANTS FOR CURRENT_USER()");
if ($grants) {
    echo "Grants:\n";
    while ($g = $grants->fetch_row()) echo "  - " . $g[0] . "\n";
} else {
    echo "Grants: (gagal) " . $conn->error . "\n";
}

echo "\n--- force ensure ---\n";
$err = eskkul_force_ensure($conn);
echo $err === '' ? "ensure OK\n" : "ensure ERR: $err\n";
echo "eskkul_ready: " . (eskkul_ready($conn) ? 'YES' : 'NO') . "\n";

foreach (['ekskul', 'ekskul_jadwal', 'tahun_ajaran'] as $t) {
    $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
    echo "table $t: " . ($r && $r->num_rows ? 'ADA' : 'TIDAK ADA') . "\n";
}

echo "\n--- prepare INSERT test ---\n";
$st = $conn->prepare("INSERT INTO ekskul (nama, hari, jam_mulai, jam_selesai, pembina, is_aktif) VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?)");
if (!$st) {
    echo "PREPARE FAIL: " . $conn->error . "\n";
} else {
    echo "PREPARE OK\n";
    $st->close();
}

$st2 = $conn->prepare("SELECT id FROM ekskul WHERE nama = ? LIMIT 1");
echo $st2 ? "SELECT prepare OK\n" : "SELECT prepare FAIL: " . $conn->error . "\n";
if ($st2) $st2->close();

echo "\nSelesai.\n";
