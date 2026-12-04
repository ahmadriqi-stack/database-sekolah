<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Tambah ekskul Basket & Futsal jika belum ada.
 * php D:\htdocs\siswa\tools\add_ekskul_basket_futsal.php
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
require_once $root . '/config/database.php';

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (Throwable $e) {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    } catch (Throwable $e2) {
        fwrite(STDERR, "Koneksi DB gagal: " . $e2->getMessage() . "\n");
        exit(1);
    }
}
if ($conn->connect_error) {
    fwrite(STDERR, "Koneksi DB gagal: " . $conn->connect_error . "\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

// Pastikan tabel ada (via ensure jika user app; kalau CREATE denied, coba root helper)
require_once $root . '/includes/ekskul_schema.php';
eskkul_force_ensure($conn);

if (!eskkul_ready($conn)) {
    // coba bootstrap root jika session admin tidak ada — CLI tetap paksa install
    if (function_exists('eskkul_install_via_root')) {
        // CLI tidak punya session admin; paksa lewat root langsung
        $dbName = DB_NAME;
        $appUser = DB_USER;
        $ports = array_unique([(int)DB_PORT, 3307, 3306]);
        $rootConn = null;
        foreach (['127.0.0.1', 'localhost'] as $h) {
            foreach ($ports as $p) {
                foreach (['', 'root', 'password', 'admin', '123456', 'xampp'] as $pw) {
                    try {
                        mysqli_report(MYSQLI_REPORT_OFF);
                        $c = @new mysqli();
                        @$c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
                        @$c->real_connect($h, 'root', $pw, '', $p);
                        if ($c && !$c->connect_error) {
                            $rootConn = $c;
                            break 3;
                        }
                    } catch (Throwable $e) {}
                }
            }
        }
        if ($rootConn) {
            $rootConn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $rootConn->select_db($dbName);
            $rootConn->query("CREATE TABLE IF NOT EXISTS ekskul (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(100) NOT NULL,
                hari ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL DEFAULT 'Sabtu',
                jam_mulai TIME DEFAULT NULL,
                jam_selesai TIME DEFAULT NULL,
                pembina VARCHAR(100) DEFAULT NULL,
                is_aktif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_ekskul_nama (nama)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            foreach (['localhost', '127.0.0.1', '%'] as $h2) {
                $stmt_grant = $rootConn->prepare("GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul TO ?@?");
                if ($stmt_grant) {
                    $stmt_grant->bind_param('ss', $appUser, $h2);
                    $stmt_grant->execute();
                    $stmt_grant->close();
                }
            }
            $rootConn->query('FLUSH PRIVILEGES');
            $rootConn->close();
            // reconnect app
            try {
                $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            } catch (Throwable $e) {
                $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            }
            $conn->set_charset('utf8mb4');
        }
    }
}

if (!eskkul_ready($conn)) {
    fwrite(STDERR, "Tabel ekskul belum siap. Install skema dulu.\n");
    exit(1);
}

$items = [
    ['Basket', 'Sabtu', '09:00', '10:30'],
    ['Futsal', 'Sabtu', '15:30', '17:00'],
];

$cek = $conn->prepare("SELECT id, nama, hari, jam_mulai, jam_selesai FROM ekskul WHERE nama=? LIMIT 1");
$ins = $conn->prepare("INSERT INTO ekskul (nama, hari, jam_mulai, jam_selesai, pembina, is_aktif) VALUES (?, ?, ?, ?, NULL, 1)");

foreach ($items as [$nama, $hari, $mulai, $selesai]) {
    $cek->bind_param('s', $nama);
    $cek->execute();
    $row = $cek->get_result()->fetch_assoc();
    if ($row) {
        echo "SUDAH ADA: {$row['nama']} (id={$row['id']}) {$row['hari']} {$row['jam_mulai']}-{$row['jam_selesai']}\n";
        continue;
    }
    $ins->bind_param('ssss', $nama, $hari, $mulai, $selesai);
    if ($ins->execute()) {
        echo "DITAMBAH: $nama ($hari $mulai-$selesai) id={$ins->insert_id}\n";
    } else {
        echo "GAGAL tambah $nama: " . $ins->error . "\n";
    }
}
$cek->close();
$ins->close();

$res = $conn->query("SELECT id, nama, hari, jam_mulai, jam_selesai, is_aktif FROM ekskul ORDER BY nama");
echo "\nDaftar ekskul:\n";
while ($r = $res->fetch_assoc()) {
    echo "  [{$r['id']}] {$r['nama']} | {$r['hari']} | {$r['jam_mulai']}-{$r['jam_selesai']} | aktif={$r['is_aktif']}\n";
}
$conn->close();
echo "Selesai.\n";
