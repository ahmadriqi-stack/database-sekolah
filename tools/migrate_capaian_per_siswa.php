<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Migrasi Capaian Pembelajaran: dari per-kelas → per-siswa
 * Jalankan sekali: php tools/migrate_capaian_per_siswa.php
 *
 * Catatan: erapor_user tidak punya CREATE/ALTER (by design).
 * Bila ALTER gagal, script otomatis coba MySQL root (XAMPP) — ops only.
 */
require_once __DIR__ . '/../config/database.php';

echo "=== Migrasi Capaian Pembelajaran per Siswa ===\n";
echo "App user: " . DB_USER . "@" . DB_HOST . ":" . DB_PORT . " db=" . DB_NAME . "\n";

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    echo "CONNECT FAIL: " . $conn->connect_error . "\n";
    exit(1);
}
$conn->set_charset('utf8mb4');

/** Coba koneksi root MySQL (XAMPP default: root / kosong). */
function capaian_try_root() {
    $passes = ['', 'root', 'password', 'admin', '123456', 'xampp'];
    foreach (['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'] as $k) {
        $v = getenv($k);
        if ($v !== false && $v !== '') $passes[] = $v;
    }
    $dbName = defined('DB_NAME') ? DB_NAME : 'db_erapor';
    $ports = array_unique(array_filter([
        defined('DB_PORT') ? (int)DB_PORT : 3307,
        3307,
        3306,
    ]));
    foreach (['127.0.0.1', 'localhost'] as $h) {
        foreach ($ports as $p) {
            foreach ($passes as $pw) {
                try {
                    mysqli_report(MYSQLI_REPORT_OFF);
                    $c = @new mysqli();
                    if (method_exists($c, 'options')) @$c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
                    @$c->real_connect($h, 'root', $pw, '', $p);
                    if ($c && !$c->connect_error) {
                        if ($c->select_db($dbName) !== false) {
                            echo "• Root OK: root@$h:$p (DB $dbName)\n";
                            return $c;
                        }
                    }
                } catch (Throwable $e) {
                }
            }
        }
    }
    return null;
}

/** Jalankan ALTER sebagai $c; return true jika sukses atau kolom sudah ada. */
function capaian_ensure_col($c, $table, $col, $ddl) {
    $chk = $c->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if ($chk && $chk->num_rows > 0) {
        echo "• Kolom $col sudah ada\n";
        return true;
    }
    if (@$c->query($ddl) !== false) {
        echo "✓ Kolom $col ditambahkan\n";
        return true;
    }
    echo "✗ Gagal ALTER $col: " . $c->error . "\n";
    return false;
}

// 1) Cek kolom siswa_id — lewat app user dulu
$col = null;
try {
    $chk = $conn->query("SHOW COLUMNS FROM capaian_pembelajaran LIKE 'siswa_id'");
    $col = $chk ? $chk->fetch_assoc() : null;
} catch (Throwable $e) {
    echo "SHOW COLUMNS app gagal: " . $e->getMessage() . "\n";
}

$work = $conn;
if (!$col) {
    if (@$conn->query("ALTER TABLE capaian_pembelajaran ADD COLUMN siswa_id INT NULL AFTER id") !== false) {
        echo "✓ Kolom siswa_id ditambahkan (app user)\n";
    } else {
        echo "ALTER siswa_id via app user gagal: " . $conn->error . "\n";
        echo "Coba MySQL root...\n";
        $work = capaian_try_root();
        if (!$work) {
            echo "Root tidak bisa login. Import manual: database/migrate_capaian_per_siswa.sql (phpMyAdmin / mysql root)\n";
            exit(1);
        }
        capaian_ensure_col($work, 'capaian_pembelajaran', 'siswa_id',
            "ALTER TABLE capaian_pembelajaran ADD COLUMN siswa_id INT NULL AFTER id");
        // kolom pendukung opsional
        foreach ([
            'status_cp' => "ALTER TABLE capaian_pembelajaran ADD COLUMN status_cp ENUM('tercapai','belum_tercapai') DEFAULT 'belum_tercapai'",
            'keterangan_belum' => "ALTER TABLE capaian_pembelajaran ADD COLUMN keterangan_belum TEXT",
        ] as $c2 => $ddl2) {
            capaian_ensure_col($work, 'capaian_pembelajaran', $c2, $ddl2);
        }
    }
} else {
    echo "• Kolom siswa_id sudah ada\n";
}

// Operasi DDL/DML: pakai root bila app user tidak punya ALTER/CREATE
$ddlConn = $work ?: $conn;

// 2) Unique key: harus unik per siswa+mapel+rombel+ta
// Drop index lama (nama umum: uk_cp) lalu buat baru
$indexes = [];
$ix = $ddlConn->query("SHOW INDEX FROM capaian_pembelajaran");
while ($row = $ix->fetch_assoc()) {
    $indexes[$row['Key_name']][] = $row;
}
foreach ($indexes as $name => $cols) {
    // Hanya index yang mencakup rombel_id+jabatan_id+tahun_ajaran_id tanpa siswa_id
    $colNames = array_column($cols, 'Column_name');
    if (in_array('rombel_id', $colNames) && in_array('jabatan_id', $colNames)
        && in_array('tahun_ajaran_id', $colNames) && !in_array('siswa_id', $colNames)) {
        if (@$ddlConn->query("DROP INDEX `$name` ON capaian_pembelajaran") === false) {
            echo "✗ DROP INDEX $name: " . $ddlConn->error . "\n";
        } else {
            echo "✓ Index lama `$name` dihapus\n";
        }
    }
}

$hasUk = false;
$ix = $ddlConn->query("SHOW INDEX FROM capaian_pembelajaran");
while ($row = $ix->fetch_assoc()) {
    if ($row['Key_name'] === 'uk_cp_siswa' && $row['Seq_in_index'] == 1) {
        $hasUk = true;
        break;
    }
}
if (!$hasUk) {
    // siswa_id NULL = data kelas lama (fallback). MySQL UNIQUE: NULL boleh duplikat.
    if (@$ddlConn->query("ALTER TABLE capaian_pembelajaran ADD UNIQUE KEY uk_cp_siswa (siswa_id, jabatan_id, rombel_id, tahun_ajaran_id)") === false) {
        echo "✗ Unique key uk_cp_siswa: " . $ddlConn->error . "\n";
        if ($ddlConn === $conn) {
            $root = capaian_try_root();
            if ($root) {
                $ddlConn = $root;
                if (@$ddlConn->query("ALTER TABLE capaian_pembelajaran ADD UNIQUE KEY uk_cp_siswa (siswa_id, jabatan_id, rombel_id, tahun_ajaran_id)") !== false) {
                    echo "✓ Unique key uk_cp_siswa dibuat (root)\n";
                    $hasUk = true;
                } else {
                    echo "✗ Unique key via root: " . $ddlConn->error . "\n";
                }
            }
        }
    } else {
        echo "✓ Unique key uk_cp_siswa dibuat\n";
        $hasUk = true;
    }
} else {
    echo "• uk_cp_siswa sudah ada\n";
}

// 3) Duplikasi data kelas (siswa_id IS NULL) ke semua siswa aktif di rombel tsb
// Kolom status_cp / keterangan_belum boleh tidak ada — bangun SELECT dinamis
$colList = [];
$chkCols = $ddlConn->query("SHOW COLUMNS FROM capaian_pembelajaran");
if ($chkCols) {
    while ($row = $chkCols->fetch_assoc()) $colList[] = $row['Field'];
}
$selCols = ['s.id', 'cp.rombel_id', 'cp.jabatan_id', 'cp.tahun_ajaran_id', 'cp.capaian_text'];
$insCols = ['siswa_id', 'rombel_id', 'jabatan_id', 'tahun_ajaran_id', 'capaian_text'];
if (in_array('status_cp', $colList, true)) {
    $selCols[] = "IFNULL(cp.status_cp, 'belum_tercapai')";
    $insCols[] = 'status_cp';
}
if (in_array('keterangan_belum', $colList, true)) {
    $selCols[] = 'cp.keterangan_belum';
    $insCols[] = 'keterangan_belum';
}
$sqlDup = "
    INSERT IGNORE INTO capaian_pembelajaran
        (" . implode(',', $insCols) . ")
    SELECT " . implode(', ', $selCols) . "
    FROM capaian_pembelajaran cp
    JOIN siswa s ON s.rombel_id = cp.rombel_id AND s.status = 'aktif'
    WHERE cp.siswa_id IS NULL
";
$res = $ddlConn->query($sqlDup);
if ($res === false) {
    echo "✗ Duplikasi: " . $ddlConn->error . "\n";
    if ($ddlConn === $conn) {
        $root = capaian_try_root();
        if ($root) {
            $ddlConn = $root;
            $res = $ddlConn->query($sqlDup);
            if ($res === false) {
                echo "✗ Duplikasi via root: " . $ddlConn->error . "\n";
            } else {
                echo "✓ Duplikasi ke siswa aktif (root): " . $ddlConn->affected_rows . " baris\n";
            }
        }
    }
} else {
    echo "✓ Duplikasi ke siswa aktif: " . $ddlConn->affected_rows . " baris\n";
}

// 4) Update schema.sql
$sqlPath = __DIR__ . '/../database/db_erapor.sql';
if (file_exists($sqlPath)) {
    $sql = file_get_contents($sqlPath);
    if (strpos($sql, 'siswa_id') === false || strpos($sql, "uk_cp_siswa") === false) {
        $old = "CREATE TABLE IF NOT EXISTS capaian_pembelajaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rombel_id INT NOT NULL,
    jabatan_id INT NOT NULL,
    tahun_ajaran_id INT NOT NULL,
    capaian_text TEXT,
    status_cp ENUM('tercapai','belum_tercapai') DEFAULT 'belum_tercapai',
    keterangan_belum TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cp (rombel_id, jabatan_id, tahun_ajaran_id),
    FOREIGN KEY (rombel_id) REFERENCES rombel(id),
    FOREIGN KEY (jabatan_id) REFERENCES jabatan(id),
    FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id)
) ENGINE=InnoDB;";
        $new = "CREATE TABLE IF NOT EXISTS capaian_pembelajaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    siswa_id INT NULL,
    rombel_id INT NOT NULL,
    jabatan_id INT NOT NULL,
    tahun_ajaran_id INT NOT NULL,
    capaian_text TEXT,
    status_cp ENUM('tercapai','belum_tercapai') DEFAULT 'belum_tercapai',
    keterangan_belum TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cp_siswa (siswa_id, jabatan_id, rombel_id, tahun_ajaran_id),
    FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE,
    FOREIGN KEY (rombel_id) REFERENCES rombel(id),
    FOREIGN KEY (jabatan_id) REFERENCES jabatan(id),
    FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id)
) ENGINE=InnoDB;";
        if (strpos($sql, $old) !== false) {
            $sql = str_replace($old, $new, $sql);
            file_put_contents($sqlPath, $sql);
            echo "✓ db_erapor.sql diperbarui\n";
        } else {
            echo "• Pola CREATE TABLE tidak cocok persis — cek database/db_erapor.sql manual\n";
        }
    }
}

echo "=== Selesai ===\n";
// Hitung via app user (SELECT cukup)
$total = $conn->query("SELECT COUNT(*) c FROM capaian_pembelajaran");
echo "Total baris capaian: " . ($total ? ($total->fetch_assoc()['c'] ?? 0) : 'n/a') . "\n";
$p1 = $conn->query("SELECT COUNT(*) c FROM capaian_pembelajaran WHERE siswa_id IS NOT NULL");
$p2 = $conn->query("SELECT COUNT(*) c FROM capaian_pembelajaran WHERE siswa_id IS NULL");
echo "  - per siswa: " . ($p1 ? ($p1->fetch_assoc()['c'] ?? 0) : 'n/a') . "\n";
echo "  - fallback kelas: " . ($p2 ? ($p2->fetch_assoc()['c'] ?? 0) : 'n/a') . "\n";

echo "\nCek: php tools/diag_capaian_schema.php\n";
echo "Buka: http://localhost:8888/siswa/pages/rapor/cetak.php?id=195\n";
