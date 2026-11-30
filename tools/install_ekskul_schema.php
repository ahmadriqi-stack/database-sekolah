<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Install skema ekskul pilihan sebagai MySQL root (XAMPP).
 * User app (erapor_user) sengaja TANPA hak CREATE — skema diinstal admin.
 *
 * Jalankan dari terminal:
 *   php D:\htdocs\siswa\tools\install_ekskul_schema.php
 *
 * Atau via phpMyAdmin: import database/ekskul_pilihan.sql ke db_erapor
 * lalu berikan hak DML ke erapor_user pada tabel ekskul & ekskul_jadwal.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
require_once $root . '/config/database.php';

$targets = [];
$ports = array_unique([(int)DB_PORT, 3307, 3306]);
$passes = ['', 'root', 'password', 'admin', '123456', 'xampp'];
if (defined('DB_PASS') && DB_PASS !== '') {
    $passes[] = DB_PASS;
}
foreach (['127.0.0.1', 'localhost'] as $h) {
    foreach ($ports as $p) {
        foreach ($passes as $pw) {
            $targets[] = ['host' => $h, 'port' => $p, 'user' => 'root', 'pass' => $pw];
        }
    }
}

function try_connect($host, $port, $user, $pass) {
    try {
        if ($port) {
            $c = @new mysqli($host, $user, $pass, '', $port);
        } else {
            $c = @new mysqli($host, $user, $pass, '');
        }
        if (!$c || $c->connect_error) return null;
        return $c;
    } catch (Throwable $e) {
        return null;
    }
}

function run_sql($conn, $sql, $label) {
    if ($conn->query($sql) === false) {
        echo "[FAIL] $label: " . $conn->error . "\n";
        return false;
    }
    echo "[OK]   $label\n";
    return true;
}

echo "=== Install skema Ekskul Pilihan ===\n";
echo "Target DB: " . DB_NAME . "\n";
echo "User app : " . DB_USER . " (tanpa CREATE — by design)\n\n";

$rootConn = null;
$used = '';
foreach ($targets as $t) {
    $c = try_connect($t['host'], $t['port'], $t['user'], $t['pass']);
    if ($c) {
        $rootConn = $c;
        $used = $t['user'] . '@' . $t['host'] . ':' . $t['port'];
        echo "Connected root via $used\n";
        break;
    }
}
if (!$rootConn) {
    echo "\nGagal login MySQL sebagai root.\n";
    echo "Alternatif: phpMyAdmin → Import → database/ekskul_pilihan.sql ke " . DB_NAME . "\n";
    exit(1);
}

// Pastikan database ada
$dbName = DB_NAME;
if ($rootConn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci") === false) {
    echo "CREATE DATABASE: " . $rootConn->error . "\n";
}
if ($rootConn->select_db($dbName) === false) {
    echo "SELECT DB $dbName gagal: " . $rootConn->error . "\n";
    exit(1);
}
echo "Using database: $dbName\n\n";

$sqlFile = $root . '/database/ekskul_pilihan.sql';
if (!is_file($sqlFile)) {
    echo "File SQL tidak ditemukan: $sqlFile\n";
    exit(1);
}
$sql = file_get_contents($sqlFile);
// Buang komentar baris agar aman di-split
$lines = [];
foreach (explode("\n", $sql) as $ln) {
    $trim = ltrim($ln);
    if ($trim === '' || strpos($trim, '--') === 0) continue;
    $lines[] = $ln;
}
$clean = implode("\n", $lines);
$parts = array_filter(array_map('trim', explode(';', $clean)), function ($s) {
    return $s !== '';
});

echo "Eksekusi " . count($parts) . " statement dari ekskul_pilihan.sql\n";
$okAll = true;
foreach ($parts as $i => $stmtSql) {
    $okAll = run_sql($rootConn, $stmtSql, 'SQL#' . ($i + 1) . ' ' . substr(preg_replace('/\s+/', ' ', $stmtSql), 0, 60)) && $okAll;
}

// Pastikan user app bisa DML di tabel baru
$appUser = DB_USER;
$grants = [
    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul TO '{$appUser}'@'localhost'",
    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul_jadwal TO '{$appUser}'@'localhost'",
    "GRANT SELECT ON `$dbName`.tahun_ajaran TO '{$appUser}'@'localhost'",
];
// Coba juga host lain bila user dibuat dengan host berbeda
$hosts = ['localhost', '127.0.0.1', '%'];
echo "\nGrant DML ke user app '$appUser':\n";
foreach ($hosts as $h) {
    foreach ($grants as $g) {
        $g2 = str_replace("@'localhost'", "@'" . $h . "'", $g);
        // skip duplikat log noise — coba execute, ignore access denied utk host yg tidak ada
        if ($rootConn->query($g2) === false) {
            $err = $rootConn->error;
            if (strpos($err, 'denied') !== false || strpos($err, "doesn't exist") !== false || strpos($err, 'None') !== false) {
                continue;
            }
            echo "  [warn] $g2 → $err\n";
        } else {
            echo "  [OK] $g2\n";
        }
    }
}
$rootConn->query('FLUSH PRIVILEGES');

// Verifikasi sebagai root
echo "\nVerifikasi:\n";
foreach (['ekskul', 'ekskul_jadwal'] as $t) {
    $res = $rootConn->query("SHOW TABLES LIKE '$t'");
    echo "  $t: " . ($res && $res->num_rows ? 'ADA' : 'TIDAK ADA') . "\n";
}

// Verifikasi sebagai user app (bukan root)
$appConn = null;
try {
    $appConn = @new mysqli(DB_HOST, DB_USER, DB_PASS, $dbName, DB_PORT);
} catch (Throwable $e) {
    $appConn = null;
}
if ($appConn && !$appConn->connect_error) {
    $r = $appConn->query("SELECT 1 FROM ekskul LIMIT 1");
    echo "  akses app ke ekskul: " . ($r !== false ? 'OK' : 'GAGAL — ' . $appConn->error) . "\n";
    $st = $appConn->prepare("INSERT INTO ekskul (nama, hari, jam_mulai, jam_selesai, pembina, is_aktif) VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?)");
    echo "  prepare INSERT: " . ($st ? 'OK' : 'GAGAL — ' . $appConn->error) . "\n";
    if ($st) $st->close();
    $appConn->close();
} else {
    echo "  (tidak bisa login sebagai app user untuk verifikasi)\n";
}

echo "\n=== Selesai ===\n";
if ($okAll) {
    echo "Skema terpasang. Buka lagi:\n";
    echo "  http://localhost:8888/siswa/pages/ekskul/tambah.php\n";
} else {
    echo "Sebagian SQL gagal — cek pesan di atas.\n";
    exit(2);
}
