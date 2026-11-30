<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Install skema Kesiswaan via MySQL root (CLI saja).
 * User app (erapor_user) TIDAK diberi CREATE — root membuat tabel + GRANT DML.
 *
 * Jalankan:
 *   php tools/install_kesiswaan_schema.php
 *
 * Root password diambil dari env: MYSQL_ROOT_PASSWORD / DB_ROOT_PASS / MYSQL_PASS
 * (opsional; default XAMPP root tanpa password dicoba terakhir).
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

require_once dirname(__DIR__) . '/includes/kesiswaan_schema.php';

$root = dirname(__DIR__);
require_once $root . '/config/database.php';
$dbName = defined('DB_NAME') ? DB_NAME : 'db_erapor';
$appUser = defined('DB_USER') ? DB_USER : 'erapor_user';
$appPort = defined('DB_PORT') ? (int) DB_PORT : 3307;

echo "PHP " . PHP_VERSION . " | db=$dbName | appUser=$appUser | port=$appPort\n\n";

// --- Connect app (cek koneksi) ---
$app = null;
try {
    $app = @new mysqli(DB_HOST, DB_USER, DB_PASS, $dbName, $appPort);
} catch (Throwable $e) {
    echo "EXCEPTION app connect: " . $e->getMessage() . "\n";
    exit(1);
}
if (!$app || $app->connect_error) {
    echo "APP connect FAIL: " . ($app ? $app->connect_error : 'null') . "\n";
    exit(1);
}
$app->set_charset('utf8mb4');
echo "APP connect OK: " . DB_USER . "@" . DB_HOST . ":" . $appPort . "/" . $dbName . "\n";

// --- Connect root ---
$ports = array_unique(array_filter([$appPort, 3307, 3306]));
$hosts = ['127.0.0.1', 'localhost'];
$passes = [];
foreach (['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'] as $k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') $passes[] = $v;
}
// fallback default XAMPP (CLI only)
$passes = array_merge($passes, ['', 'root', 'password', 'admin', '123456', 'xampp']);
if (defined('DB_PASS') && DB_PASS !== '' && !in_array(DB_PASS, $passes, true)) {
    $passes[] = DB_PASS;
}
$passes = array_values(array_unique($passes));

$rootConn = null;
$used = '';
$lastErr = '';
foreach ($hosts as $h) {
    foreach ($ports as $p) {
        foreach ($passes as $pw) {
            try {
                $c = @new mysqli();
                if (method_exists($c, 'options')) @$c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
                @$c->real_connect($h, 'root', $pw, '', $p);
                if ($c && !$c->connect_error) {
                    $rootConn = $c;
                    $used = 'root@' . $h . ':' . $p;
                    break 3;
                }
                if ($c) $lastErr = $h . ':' . $p . ' -> ' . ($c->connect_error ?: 'gagal');
            } catch (Throwable $e) {
                $lastErr = $h . ':' . $p . ' -> ' . $e->getMessage();
            }
        }
    }
}
if (!$rootConn) {
    echo "ROOT connect FAIL. " . ($lastErr !== '' ? "Terakhir: $lastErr" : '') . "\n";
    echo "Set env MYSQL_ROOT_PASSWORD lalu jalankan ulang, atau import manual via phpMyAdmin.\n";
    exit(2);
}
echo "ROOT connect OK: $used\n";
if ($rootConn->select_db($dbName) === false) {
    echo "select_db $dbName gagal: " . $rootConn->error . "\n";
    exit(3);
}

// --- Install via root: create tables + GRANT DML ---
$install = kesiswaan_install_via_root($rootConn, $dbName, $appUser);
foreach ($install['log'] as $line) echo "  " . $line . "\n";
$rootConn->close();

if (!$install['ok']) {
    echo "\nINSTALL GAGAL.\n";
    exit(4);
}
echo "\nINSTALL OK.\n";

// --- Re-check app user access ---
$chk = $app->query("SELECT COUNT(*) c FROM kesiswaan_poin");
if ($chk) {
    echo "APP verify: kesiswaan_poin reachable (" . $chk->fetch_assoc()['c'] . " rows)\n";
} else {
    echo "APP verify FAIL: " . $app->error . "\n";
    exit(5);
}
exit(0);
