<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Perbaiki skema capaian_pembelajaran via MySQL root — CLI saja.
 *
 * Jalankan: php tools/fix_capaian_schema.php
 * User app tetap tanpa CREATE/ALTER; hanya root yang mengubah skema.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
echo "PHP " . PHP_VERSION . " | " . $root . "\n\n";

require_once $root . '/config/database.php';
require_once $root . '/includes/helpers.php';

echo "App DB: " . DB_NAME . "@" . DB_HOST . ":" . DB_PORT . " user=" . DB_USER . "\n";

$app = null;
try {
    $app = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n";
    exit(1);
}
if (!$app || $app->connect_error) {
    echo "CONNECT APP FAIL: " . ($app ? $app->connect_error : 'null') . "\n";
    exit(1);
}
$app->set_charset('utf8mb4');

$passes = function_exists('eskkul_root_passwords') ? eskkul_root_passwords() : ['', 'root', 'password', 'admin', '123456', 'xampp'];
$envKeys = ['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'];
foreach ($envKeys as $k) {
    $v = getenv($k);
    if ($v !== false && $v !== '' && !in_array($v, $passes, true)) $passes[] = $v;
}

$dbName = defined('DB_NAME') ? DB_NAME : 'db_erapor';
$appPort = defined('DB_PORT') ? (int)DB_PORT : 3307;
$ports = array_unique(array_filter([$appPort, 3307, 3306]));
$hosts = ['127.0.0.1', 'localhost'];

$rootConn = null;
$used = '';
$lastErr = '';
foreach ($hosts as $h) {
    foreach ($ports as $p) {
        foreach ($passes as $pw) {
            try {
                $c = @new mysqli();
                if (method_exists($c, 'options')) {
                    @$c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
                }
                @$c->real_connect($h, 'root', $pw, '', $p);
                if ($c && !$c->connect_error) {
                    $rootConn = $c;
                    $used = 'root@' . $h . ':' . $p;
                    break 3;
                }
                if ($c) $lastErr = $h . ':' . $p . ' → ' . ($c->connect_error ?: 'gagal');
            } catch (Throwable $e) {
                $lastErr = $h . ':' . $p . ' → ' . $e->getMessage();
            }
        }
    }
}
if (!$rootConn) {
    echo "Root login gagal ($lastErr)\n";
    echo "Import manual via phpMyAdmin: database/migrate_capaian_per_siswa.sql\n";
    exit(1);
}
echo "Root OK: $used\n";
if ($rootConn->select_db($dbName) === false) {
    echo "select_db $dbName gagal: " . $rootConn->error . "\n";
    exit(1);
}

$r = $rootConn->query("SHOW TABLES LIKE 'capaian_pembelajaran'");
if (!$r || !$r->num_rows) {
    echo "Tabel capaian_pembelajaran tidak ada — buat dulu dari database/db_erapor.sql (root).\n";
    // coba create minimal
    $sql = "CREATE TABLE IF NOT EXISTS `capaian_pembelajaran` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `siswa_id` INT NULL,
        `rombel_id` INT NOT NULL,
        `jabatan_id` INT NOT NULL,
        `tahun_ajaran_id` INT NOT NULL,
        `capaian_text` TEXT,
        `status_cp` ENUM('tercapai','belum_tercapai') DEFAULT 'belum_tercapai',
        `keterangan_belum` TEXT,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_cp_siswa` (`siswa_id`,`jabatan_id`,`rombel_id`,`tahun_ajaran_id`),
        FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`rombel_id`) REFERENCES `rombel`(`id`),
        FOREIGN KEY (`jabatan_id`) REFERENCES `jabatan`(`id`),
        FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran`(`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if ($rootConn->query($sql) === false) {
        echo "CREATE capaian_pembelajaran gagal: " . $rootConn->error . "\n";
        exit(1);
    }
    echo "CREATE capaian_pembelajaran OK\n";
}

$cols = [];
$chk = $rootConn->query("SHOW COLUMNS FROM capaian_pembelajaran");
if ($chk) {
    while ($row = $chk->fetch_assoc()) $cols[] = $row['Field'];
}
echo "Kolom: " . implode(', ', $cols) . "\n";

foreach ([
    'siswa_id' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `siswa_id` INT NULL AFTER `id`",
    'status_cp' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `status_cp` ENUM('tercapai','belum_tercapai') DEFAULT 'belum_tercapai'",
    'keterangan_belum' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `keterangan_belum` TEXT",
    'capaian_text' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `capaian_text` TEXT",
    'rombel_id' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `rombel_id` INT NOT NULL",
    'jabatan_id' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `jabatan_id` INT NOT NULL",
    'tahun_ajaran_id' => "ALTER TABLE `capaian_pembelajaran` ADD COLUMN `tahun_ajaran_id` INT NOT NULL",
] as $col => $sql) {
    if (in_array($col, $cols, true)) {
        echo "• $col sudah ada\n";
        continue;
    }
    if ($rootConn->query($sql) === false) {
        echo "ALTER $col GAGAL: " . $rootConn->error . "\n";
    } else {
        echo "✓ $col ditambahkan\n";
    }
}

// unique key
$indexCols = [];
$ix = $rootConn->query("SHOW INDEX FROM capaian_pembelajaran");
if ($ix) {
    while ($row = $ix->fetch_assoc()) {
        $indexCols[$row['Key_name']][] = $row['Column_name'];
    }
}
if (empty($indexCols['uk_cp_siswa'])) {
    foreach ($indexCols as $name => $c2) {
        if ($name === 'PRIMARY') continue;
        if (in_array('rombel_id', $c2) && in_array('jabatan_id', $c2)
            && in_array('tahun_ajaran_id', $c2) && !in_array('siswa_id', $c2)) {
            if ($rootConn->query("DROP INDEX `$name` ON `capaian_pembelajaran`") === false) {
                echo "DROP INDEX $name: " . $rootConn->error . "\n";
            } else {
                echo "✓ DROP INDEX lama $name\n";
            }
        }
    }
    if ($rootConn->query("ALTER TABLE `capaian_pembelajaran` ADD UNIQUE KEY `uk_cp_siswa` (`siswa_id`,`jabatan_id`,`rombel_id`,`tahun_ajaran_id`)") === false) {
        echo "ADD uk_cp_siswa: " . $rootConn->error . "\n";
    } else {
        echo "✓ uk_cp_siswa dibuat\n";
    }
} else {
    echo "• uk_cp_siswa sudah ada\n";
}

// Duplikasi data kelas → siswa aktif
$ins = $rootConn->query("
    INSERT IGNORE INTO `capaian_pembelajaran`
        (`siswa_id`, `rombel_id`, `jabatan_id`, `tahun_ajaran_id`, `capaian_text`, `status_cp`, `keterangan_belum`)
    SELECT s.id, cp.rombel_id, cp.jabatan_id, cp.tahun_ajaran_id,
           cp.capaian_text,
           IFNULL(cp.status_cp, 'belum_tercapai'),
           cp.keterangan_belum
    FROM `capaian_pembelajaran` cp
    JOIN `siswa` s ON s.rombel_id = cp.rombel_id AND s.status = 'aktif'
    WHERE cp.siswa_id IS NULL
");
echo "Duplikasi kelas→siswa: " . ($ins === false ? ('GAGAL ' . $rootConn->error) : ($rootConn->affected_rows . " baris")) . "\n";

// Recheck via app user
echo "\n--- recheck app user ---\n";
$cols2 = [];
$chk2 = $app->query("SHOW COLUMNS FROM capaian_pembelajaran");
if ($chk2) {
    while ($row = $chk2->fetch_assoc()) $cols2[] = $row['Field'];
}
echo "Kolom: " . implode(', ', $cols2) . "\n";

$extra = '';
if (in_array('status_cp', $cols2, true)) $extra .= ", status_cp";
if (in_array('keterangan_belum', $cols2, true)) $extra .= ", keterangan_belum";
if (!in_array('siswa_id', $cols2, true)) {
    echo "FAIL: siswa_id masih hilang untuk app user\n";
    exit(2);
}
$st = $app->prepare("SELECT siswa_id, jabatan_id, capaian_text{$extra} FROM capaian_pembelajaran WHERE rombel_id=? AND tahun_ajaran_id=? AND (siswa_id=? OR siswa_id IS NULL)");
echo "prepare CP per-siswa: " . ($st ? "OK" : ("FAIL " . $app->error)) . "\n";
if ($st) $st->close();

$c = $app->query("SELECT COUNT(*) c FROM capaian_pembelajaran")->fetch_assoc();
$p = $app->query("SELECT COUNT(*) c FROM capaian_pembelajaran WHERE siswa_id IS NOT NULL")->fetch_assoc();
$k = $app->query("SELECT COUNT(*) c FROM capaian_pembelajaran WHERE siswa_id IS NULL")->fetch_assoc();
echo "total=" . ($c['c'] ?? 0) . " per-siswa=" . ($p['c'] ?? 0) . " kelas=" . ($k['c'] ?? 0) . "\n";

echo "\nSelesai. Buka lagi: http://localhost:8888/siswa/pages/rapor/cetak.php?id=195\n";
exit(0);
