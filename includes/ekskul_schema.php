<?php
/**
 * Skema ekskul pilihan — CREATE hanya jika belum ada.
 * Kanonik: database/ekskul_pilihan.sql
 */

function ensure_ekskul_tables($conn) {
    static $done = false;
    static $last_error = '';
    if (!$conn) return;
    if ($done) return;
    $done = true;
    $last_error = eskkul_force_ensure($conn);
}

/** Return error string ('' = OK). Bisa dipanggil ulang. */
function eskkul_force_ensure($conn) {
    if (!$conn) return 'Koneksi database kosong.';
    $errs = [];

    // Jika tabel sudah ada (diimpor admin), jangan paksa CREATE
    // (user app sering tanpa hak CREATE — itu by design).
    $exists = function ($conn, $table) {
        try {
            $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
            return $res && $res->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    };

    $needEkskul = !$exists($conn, 'ekskul');
    $needJadwal = !$exists($conn, 'ekskul_jadwal');

    if ($needEkskul) {
        $sqlEkskul = "CREATE TABLE IF NOT EXISTS ekskul (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        try {
            if ($conn->query($sqlEkskul) === false) {
                $errs[] = 'CREATE ekskul: ' . ($conn->error ?: 'gagal');
            }
        } catch (Throwable $e) {
            $errs[] = 'CREATE ekskul: ' . $e->getMessage();
        }
    }

    if ($needJadwal) {
        $sqlJadwalFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ekskul_id INT NOT NULL,
            tanggal DATE NOT NULL,
            status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
            keterangan VARCHAR(255) DEFAULT NULL,
            pertemuan INT NOT NULL DEFAULT 0,
            tahun_ajaran_id INT NOT NULL,
            semester VARCHAR(30) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
            INDEX idx_ej_ta (tahun_ajaran_id),
            INDEX idx_ej_status (status),
            FOREIGN KEY (ekskul_id) REFERENCES ekskul(id) ON DELETE CASCADE,
            FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $sqlJadwalNoFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ekskul_id INT NOT NULL,
            tanggal DATE NOT NULL,
            status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
            keterangan VARCHAR(255) DEFAULT NULL,
            pertemuan INT NOT NULL DEFAULT 0,
            tahun_ajaran_id INT NOT NULL,
            semester VARCHAR(30) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
            INDEX idx_ej_ta (tahun_ajaran_id),
            INDEX idx_ej_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        try {
            $ok = $conn->query($sqlJadwalFk);
            if ($ok === false) {
                $ok2 = $conn->query($sqlJadwalNoFk);
                if ($ok2 === false) {
                    $errs[] = 'CREATE ekskul_jadwal: ' . ($conn->error ?: 'gagal');
                }
            }
        } catch (Throwable $e) {
            try {
                if ($conn->query($sqlJadwalNoFk) === false) {
                    $errs[] = 'CREATE ekskul_jadwal: ' . ($conn->error ?: $e->getMessage());
                }
            } catch (Throwable $e2) {
                $errs[] = 'CREATE ekskul_jadwal: ' . $e2->getMessage();
            }
        }
    }

    // Verifikasi tabel siap dipakai prepare
    foreach (['ekskul', 'ekskul_jadwal'] as $t) {
        try {
            $res = $conn->query("SELECT 1 FROM `$t` LIMIT 1");
            if ($res === false) {
                $errs[] = "Tabel `$t` tidak dapat diakses: " . ($conn->error ?: 'gagal');
            } elseif ($res instanceof mysqli_result) {
                $res->free();
            }
        } catch (Throwable $e) {
            $errs[] = "Tabel `$t`: " . $e->getMessage();
        }
    }

    $msg = implode(' | ', $errs);
    if ($msg !== '') {
        error_log('eskkul_force_ensure: ' . $msg);
    }
    return $msg;
}

/** True jika tabel ekskul siap di-INSERT. */
function eskkul_ready($conn) {
    if (!$conn) return false;
    try {
        $res = $conn->query("SELECT 1 FROM ekskul LIMIT 1");
        return $res !== false;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Kredensial root MySQL yang dicoba.
 * @param bool $allowDefaults true (CLI): sertakan default XAMPP; false (web): hanya env
 * @return array daftar password yang layak dicoba
 */
function eskkul_root_passwords($allowDefaults = true) {
    $passes = [];
    $envKeys = ['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'];
    foreach ($envKeys as $k) {
        $v = getenv($k);
        if ($v !== false && $v !== '') {
            $passes[] = $v;
        }
    }
    if ($allowDefaults) {
        // CLI-only: daftar default XAMPP — jangan dipakai dari web
        $passes = array_merge($passes, ['', 'root', 'password', 'admin', '123456', 'xampp']);
        // Kadang root memakai password yang sama dengan user app
        if (defined('DB_PASS') && DB_PASS !== '' && !in_array(DB_PASS, $passes, true)) {
            $passes[] = DB_PASS;
        }
    } else if (empty($passes)) {
        // Web: fallback minimal password kosong saja
        $passes = [''];
    }
    return array_values(array_unique($passes));
}

/**
 * Instal skema via MySQL root (XAMPP) — hanya dipanggil saat admin.
 * User app tetap tanpa CREATE; di sini root membuat tabel + GRANT DML.
 * @return string pesan hasil ('' = tidak ada aksi / sudah siap)
 */
function eskkul_install_via_root($appConn) {
    if (eskkul_ready($appConn)) return '';
    if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        return 'Butuh login admin untuk instalasi skema. Login sebagai admin lalu buka halaman ini lagi.';
    }

    $dbName = defined('DB_NAME') ? DB_NAME : 'db_erapor';
    $appUser = defined('DB_USER') ? DB_USER : 'erapor_user';
    $appPort = defined('DB_PORT') ? (int)DB_PORT : 3307;
    $ports = array_unique(array_filter([
        $appPort,
        3307,
        3306,
    ]));
    $hosts = ['127.0.0.1', 'localhost'];
    // Web: HANYA env / password kosong — jangan brute-force default XAMPP
    $passes = eskkul_root_passwords(false);

    $rootConn = null;
    $used = '';
    $lastErr = '';
    $tried = 0;
    foreach ($hosts as $h) {
        foreach ($ports as $p) {
            foreach ($passes as $pw) {
                $tried++;
                try {
                    mysqli_report(MYSQLI_REPORT_OFF);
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
                    if ($c) {
                        $lastErr = $h . ':' . $p . ' → ' . ($c->connect_error ?: 'gagal');
                    }
                } catch (Throwable $e) {
                    $lastErr = $h . ':' . $p . ' → ' . $e->getMessage();
                }
            }
        }
    }
    if (!$rootConn) {
        $msg = 'Tidak bisa login MySQL root (port ' . implode(',', $ports)
            . ', dicoba ' . $tried . ' kombinasi).';
        if ($lastErr !== '') {
            $msg .= ' Terakhir: ' . $lastErr;
        }
        $msg .= ' Buka phpMyAdmin → Import database/ekskul_pilihan.sql ke ' . $dbName
            . ', atau jalankan CLI: php D:\\htdocs\\siswa\\tools\\install_ekskul_schema.php';
        return $msg;
    }

    $log = ['Terhubung ' . $used];
    $rootConn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    if ($rootConn->select_db($dbName) === false) {
        $log[] = 'Select DB ' . $dbName . ' gagal: ' . $rootConn->error;
        $rootConn->close();
        return implode(' · ', $log);
    }

    $sqlEkskul = "CREATE TABLE IF NOT EXISTS ekskul (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if ($rootConn->query($sqlEkskul) === false) {
        $log[] = 'CREATE ekskul gagal: ' . $rootConn->error;
    } else {
        $log[] = 'CREATE ekskul OK';
    }

    $sqlJadwalFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ekskul_id INT NOT NULL,
        tanggal DATE NOT NULL,
        status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
        keterangan VARCHAR(255) DEFAULT NULL,
        pertemuan INT NOT NULL DEFAULT 0,
        tahun_ajaran_id INT NOT NULL,
        semester VARCHAR(30) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
        INDEX idx_ej_ta (tahun_ajaran_id),
        INDEX idx_ej_status (status),
        FOREIGN KEY (ekskul_id) REFERENCES ekskul(id) ON DELETE CASCADE,
        FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $sqlJadwalNoFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ekskul_id INT NOT NULL,
        tanggal DATE NOT NULL,
        status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
        keterangan VARCHAR(255) DEFAULT NULL,
        pertemuan INT NOT NULL DEFAULT 0,
        tahun_ajaran_id INT NOT NULL,
        semester VARCHAR(30) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
        INDEX idx_ej_ta (tahun_ajaran_id),
        INDEX idx_ej_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if ($rootConn->query($sqlJadwalFk) === false) {
        if ($rootConn->query($sqlJadwalNoFk) === false) {
            $log[] = 'CREATE ekskul_jadwal gagal: ' . $rootConn->error;
        } else {
            $log[] = 'CREATE ekskul_jadwal OK (tanpa FK)';
        }
    } else {
        $log[] = 'CREATE ekskul_jadwal OK';
    }

    $grantOk = 0;
    foreach (['localhost', '127.0.0.1', '%'] as $h) {
        foreach (['ekskul', 'ekskul_jadwal'] as $t) {
            $g = "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.$t TO '{$appUser}'@'" . $h . "'";
            if ($rootConn->query($g) !== false) {
                $grantOk++;
            }
        }
    }
    $rootConn->query('FLUSH PRIVILEGES');
    $rootConn->close();
    $log[] = 'GRANT DML x' . $grantOk;

    if (eskkul_ready($appConn)) {
        return 'Skema ekskul terinstal via ' . $used . '. ' . implode(' · ', $log);
    }
    return 'Instal selesai tapi app belum bisa akses tabel. ' . implode(' · ', $log);
}

/**
 * Pastikan tabel ekskul ada (CREATE bila user app punya hak, else gagal diam-diam).
 * TIDAK login root dari sini — instalasi root hanya via POST eksplisit admin
 * (install.php / tambah.php action=install_schema) dengan password dari env.
 * @return string pesan tambahan untuk ditampilkan (opsional)
 */
function eskkul_bootstrap_schema($conn) {
    if (eskkul_ready($conn)) {
        return '';
    }

    ensure_ekskul_tables($conn);
    if (eskkul_ready($conn)) {
        return '';
    }

    // Throttle: jangan spam flash tiap request
    $lastTry = (int)($_SESSION['eks_install_last_try'] ?? 0);
    $lastOk = !empty($_SESSION['eks_install_last_ok']);
    if ($lastTry > 0 && (time() - $lastTry) < 45 && !$lastOk) {
        return (string)($_SESSION['eks_install_last_msg'] ?? 'Tabel ekskul belum terinstal.');
    }

    $msg = 'Tabel ekskul belum terinstal. Login admin lalu buka Install Skema (POST eksplisit), atau CLI php tools/install_ekskul_schema.php.';
    $_SESSION['eks_install_last_try'] = time();
    $_SESSION['eks_install_last_ok'] = false;
    $_SESSION['eks_install_last_msg'] = $msg;
    if (function_exists('set_flash')) {
        set_flash('danger', $msg);
    }
    return $msg;
}

/** Safe row fetch — tidak fatal jika query/result gagal. */
function eskkul_row($conn, $sql) {
    if (!$conn) return null;
    try {
        $res = $conn->query($sql);
        if (!$res) return null;
        $row = $res->fetch_assoc();
        return $row ?: null;
    } catch (Throwable $e) {
        error_log('eskkul_row: ' . $e->getMessage());
        return null;
    }
}

function eskkul_hari_list() {
    return ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
}

function eskkul_normalize_hari($hari) {
    $map = [
        'senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu',
        'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu',
    ];
    $k = mb_strtolower(trim((string)$hari));
    return $map[$k] ?? 'Sabtu';
}

function eskkul_hari_en_to_id($en) {
    $map = [
        'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        'Sunday' => 'Minggu',
    ];
    return $map[$en] ?? '';
}

function eskkul_bulan_nama($bulan) {
    static $bulan_id = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $bulan_id[(int)$bulan] ?? '';
}

/** "2024/2025" → [2024, 2025] */
function eskkul_parse_ta_years($ta_nama) {
    $ta_nama = trim((string)$ta_nama);
    if (preg_match('/(\d{4})\s*\/\s*(\d{4})/', $ta_nama, $m)) {
        return [(int)$m[1], (int)$m[2]];
    }
    if (preg_match('/(\d{4})/', $ta_nama, $m)) {
        $y = (int)$m[1];
        return [$y, $y + 1];
    }
    $y = (int)date('Y');
    return [$y, $y + 1];
}

/**
 * Rentang tanggal semester untuk generate kalender.
 * Ganjil: Agustus–Desember (tahun awal TA)
 * Genap: Januari–Juni (tahun akhir TA)
 */
function eskkul_semester_range($ta_nama, $semester) {
    [$y1, $y2] = eskkul_parse_ta_years($ta_nama);
    $sem = mb_strtolower(trim((string)$semester));
    $is_ganjil = (strpos($sem, 'ganjil') !== false)
        || $sem === '1'
        || $sem === 'ganjil';
    if ($is_ganjil) {
        return [sprintf('%04d-08-01', $y1), sprintf('%04d-12-31', $y1)];
    }
    return [sprintf('%04d-01-01', $y2), sprintf('%04d-06-30', $y2)];
}

function eskkul_format_tanggal($dateStr) {
    $ts = strtotime($dateStr);
    if ($ts === false) return (string)$dateStr;
    $hari = eskkul_hari_en_to_id(date('l', $ts));
    return $hari . ', ' . (int)date('j', $ts) . ' '
        . eskkul_bulan_nama((int)date('n', $ts)) . ' ' . date('Y', $ts);
}

function eskkul_display_keterangan($row) {
    $status = $row['status'] ?? '';
    $ket = trim((string)($row['keterangan'] ?? ''));
    if ($status === 'belum_mulai') return 'belum mulai';
    if ($status === 'latihan') {
        return ($ket !== '' && mb_strtolower($ket) !== 'latihan') ? $ket : 'Latihan';
    }
    if ($status === 'libur') {
        return ($ket !== '' && mb_strtolower($ket) !== 'libur') ? $ket : 'Libur';
    }
    if ($status === 'cadangan') {
        return ($ket !== '' && mb_strtolower($ket) !== 'cadangan') ? $ket : 'Cadangan';
    }
    return $ket !== '' ? $ket : (string)$status;
}

/**
 * Generate tanggal pada hari X dalam rentang semester.
 * Tidak menimpa baris yang sudah ada.
 * @return int jumlah baris baru
 */
function eskkul_generate_dates($conn, $ekskul_id, $ta_id, $ta_nama, $semester, $hari) {
    if (!$conn || (int)$ekskul_id <= 0 || (int)$ta_id <= 0) return 0;
    $hari = eskkul_normalize_hari($hari);
    [$start, $end] = eskkul_semester_range($ta_nama, $semester);

    $sel = $conn->prepare(
        "SELECT id FROM ekskul_jadwal WHERE ekskul_id=? AND tanggal=? AND tahun_ajaran_id=? LIMIT 1"
    );
    $ins = $conn->prepare(
        "INSERT INTO ekskul_jadwal
            (ekskul_id, tanggal, status, keterangan, pertemuan, tahun_ajaran_id, semester)
         VALUES (?, ?, 'belum_mulai', 'belum mulai', 0, ?, ?)"
    );
    if (!$sel || !$ins) return 0;

    $inserted = 0;
    $d = new DateTime($start);
    $endDt = new DateTime($end);
    $guard = 0;
    while ($d <= $endDt && $guard < 400) {
        $guard++;
        if (eskkul_hari_en_to_id($d->format('l')) === $hari) {
            $tgl = $d->format('Y-m-d');
            $sel->bind_param('isi', $ekskul_id, $tgl, $ta_id);
            $sel->execute();
            $already = $sel->get_result()->num_rows > 0;
            if (!$already) {
                $ins->bind_param('isis', $ekskul_id, $tgl, $ta_id, $semester);
                if ($ins->execute()) $inserted++;
            }
        }
        $d->modify('+1 day');
    }
    $sel->close();
    $ins->close();
    return $inserted;
}

/** Renumber pertemuan 1..n untuk semua status=latihan (urut tanggal). */
function eskkul_renumber_pertemuan($conn, $ekskul_id, $ta_id) {
    if (!$conn || (int)$ekskul_id <= 0 || (int)$ta_id <= 0) return;

    $stmt = $conn->prepare(
        "SELECT id FROM ekskul_jadwal
         WHERE ekskul_id=? AND tahun_ajaran_id=? AND status='latihan'
         ORDER BY tanggal ASC, id ASC"
    );
    if (!$stmt) return;
    $stmt->bind_param('ii', $ekskul_id, $ta_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $ids = [];
    while ($r = $res->fetch_assoc()) $ids[] = (int)$r['id'];
    $stmt->close();

    $upd = $conn->prepare("UPDATE ekskul_jadwal SET pertemuan=? WHERE id=?");
    $n = 1;
    if ($upd) {
        foreach ($ids as $id) {
            $upd->bind_param('ii', $n, $id);
            $upd->execute();
            $n++;
        }
        $upd->close();
    }

    $zero = $conn->prepare(
        "UPDATE ekskul_jadwal SET pertemuan=0
         WHERE ekskul_id=? AND tahun_ajaran_id=? AND status<>'latihan'"
    );
    if ($zero) {
        $zero->bind_param('ii', $ekskul_id, $ta_id);
        $zero->execute();
        $zero->close();
    }
}

function eskkul_safe_query($conn, $sql) {
    if (!$conn) return [];
    try {
        $res = $conn->query($sql);
        if (!$res) return [];
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function eskkul_safe_assoc($conn, $sql) {
    $rows = eskkul_safe_query($conn, $sql);
    return $rows[0] ?? null;
}
