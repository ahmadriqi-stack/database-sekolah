<?php
/**
 * Schema Kesiswaan — auto-install tabel kesiswaan jika belum ada.
 * Dipanggil dari halaman kesiswaan. Aman dipanggil berkali-kali.
 */

function kesiswaan_ensure_tables($conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_prestasi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT NOT NULL,
        jenis ENUM('akademik','non-akademik','keagamaan') NOT NULL DEFAULT 'akademik',
        nama_prestasi VARCHAR(255) NOT NULL,
        tingkat ENUM('sekolah','kota','provinsi','nasional','internasional') NOT NULL DEFAULT 'sekolah',
        peringkat VARCHAR(50) DEFAULT '',
        penyelenggara VARCHAR(255) DEFAULT '',
        tanggal DATE NOT NULL,
        sertifikat_path VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_siswa (siswa_id),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_insiden (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT DEFAULT 0,
        siswa_nama VARCHAR(255) DEFAULT '',
        jenis ENUM('cedera','konflik','kerusakan','lainnya') NOT NULL DEFAULT 'lainnya',
        deskripsi TEXT,
        tindakan TEXT,
        tindak_lanjut TEXT,
        status ENUM('baru','ditangani','selesai') NOT NULL DEFAULT 'baru',
        tanggal DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_evaluasi_sop (
        id INT AUTO_INCREMENT PRIMARY KEY,
        rombel_id INT DEFAULT 0,
        kelas VARCHAR(100) DEFAULT '',
        meja_aman TINYINT DEFAULT NULL,
        laci_terkunci TINYINT DEFAULT NULL,
        jalur_evakuasi TINYINT DEFAULT NULL,
        catatan TEXT,
        evaluator VARCHAR(100) DEFAULT '',
        tanggal DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_mutasi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT DEFAULT 0,
        jenis ENUM('masuk','keluar','lulus','pindah_kelas') NOT NULL DEFAULT 'masuk',
        tanggal DATE NOT NULL,
        keterangan TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_siswa (siswa_id),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_mutabaah (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT NOT NULL,
        tanggal DATE NOT NULL,
        shalat TINYINT DEFAULT 0,
        tilawah TINYINT DEFAULT 0,
        puasa_sunnah TINYINT DEFAULT 0,
        catatan TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_siswa_tgl (siswa_id, tanggal),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_bpm (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT NOT NULL,
        pembina VARCHAR(100) DEFAULT '',
        topik VARCHAR(255) DEFAULT '',
        catatan TEXT,
        tanggal DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_siswa (siswa_id),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_sp (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT NOT NULL,
        level ENUM('SP1','SP2','SP3') NOT NULL DEFAULT 'SP1',
        alasan TEXT,
        tanggal DATE NOT NULL,
        pemanggilan_ortu TINYINT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_siswa (siswa_id),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS kesiswaan_poin (
        id INT AUTO_INCREMENT PRIMARY KEY,
        siswa_id INT NOT NULL,
        jenis ENUM('pelanggaran','penghargaan') NOT NULL DEFAULT 'pelanggaran',
        deskripsi TEXT,
        poin INT NOT NULL DEFAULT 0,
        tanggal DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_siswa (siswa_id),
        INDEX idx_jenis (jenis),
        INDEX idx_tanggal (tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/**
 * Install skema Kesiswaan via MySQL root — hanya dipanggil dari tools/install_kesiswaan_schema.php.
 * User app tetap tanpa CREATE; root membuat tabel + GRANT DML.
 * @return array{ok:bool, log:array}
 */
function kesiswaan_install_via_root($rootConn, string $dbName, string $appUser): array {
    $log = [];
    $ok = true;
    $tables = [
        'kesiswaan_prestasi' => "CREATE TABLE IF NOT EXISTS kesiswaan_prestasi (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            jenis ENUM('akademik','non-akademik','keagamaan') NOT NULL DEFAULT 'akademik',
            nama_prestasi VARCHAR(255) NOT NULL,
            tingkat ENUM('sekolah','kota','provinsi','nasional','internasional') NOT NULL DEFAULT 'sekolah',
            peringkat VARCHAR(50) DEFAULT '',
            penyelenggara VARCHAR(255) DEFAULT '',
            tanggal DATE NOT NULL,
            sertifikat_path VARCHAR(255) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_siswa (siswa_id),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_insiden' => "CREATE TABLE IF NOT EXISTS kesiswaan_insiden (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT DEFAULT 0,
            siswa_nama VARCHAR(255) DEFAULT '',
            jenis ENUM('cedera','konflik','kerusakan','lainnya') NOT NULL DEFAULT 'lainnya',
            deskripsi TEXT,
            tindakan TEXT,
            tindak_lanjut TEXT,
            status ENUM('baru','ditangani','selesai') NOT NULL DEFAULT 'baru',
            tanggal DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_evaluasi_sop' => "CREATE TABLE IF NOT EXISTS kesiswaan_evaluasi_sop (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rombel_id INT DEFAULT 0,
            kelas VARCHAR(100) DEFAULT '',
            meja_aman TINYINT DEFAULT NULL,
            laci_terkunci TINYINT DEFAULT NULL,
            jalur_evakuasi TINYINT DEFAULT NULL,
            catatan TEXT,
            evaluator VARCHAR(100) DEFAULT '',
            tanggal DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_mutasi' => "CREATE TABLE IF NOT EXISTS kesiswaan_mutasi (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT DEFAULT 0,
            jenis ENUM('masuk','keluar','lulus','pindah_kelas') NOT NULL DEFAULT 'masuk',
            tanggal DATE NOT NULL,
            keterangan TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_siswa (siswa_id),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_mutabaah' => "CREATE TABLE IF NOT EXISTS kesiswaan_mutabaah (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            tanggal DATE NOT NULL,
            shalat TINYINT DEFAULT 0,
            tilawah TINYINT DEFAULT 0,
            puasa_sunnah TINYINT DEFAULT 0,
            catatan TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_siswa_tgl (siswa_id, tanggal),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_bpm' => "CREATE TABLE IF NOT EXISTS kesiswaan_bpm (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            pembina VARCHAR(100) DEFAULT '',
            topik VARCHAR(255) DEFAULT '',
            catatan TEXT,
            tanggal DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_siswa (siswa_id),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_sp' => "CREATE TABLE IF NOT EXISTS kesiswaan_sp (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            level ENUM('SP1','SP2','SP3') NOT NULL DEFAULT 'SP1',
            alasan TEXT,
            tanggal DATE NOT NULL,
            pemanggilan_ortu TINYINT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_siswa (siswa_id),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'kesiswaan_poin' => "CREATE TABLE IF NOT EXISTS kesiswaan_poin (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            jenis ENUM('pelanggaran','penghargaan') NOT NULL DEFAULT 'pelanggaran',
            deskripsi TEXT,
            poin INT NOT NULL DEFAULT 0,
            tanggal DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_siswa (siswa_id),
            INDEX idx_jenis (jenis),
            INDEX idx_tanggal (tanggal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($tables as $t => $sql) {
        if ($rootConn->query($sql) === false) {
            $log[] = "CREATE $t gagal: " . $rootConn->error;
            $ok = false;
        } else {
            $log[] = "CREATE $t OK";
        }
    }

    $grantOk = 0;
    foreach (['localhost', '127.0.0.1', '%'] as $h) {
        foreach (array_keys($tables) as $t) {
            $g = "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.`$t` TO '{$appUser}'@'" . $h . "'";
            if ($rootConn->query($g) !== false) $grantOk++;
        }
    }
    $rootConn->query('FLUSH PRIVILEGES');
    $log[] = "GRANT DML x$grantOk";

    return ['ok' => $ok, 'log' => $log];
}
