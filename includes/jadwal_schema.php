<?php
/**
 * Skema jadwal_pelajaran — cek information_schema; CREATE hanya jika belum ada.
 * Kanonik: database/jadwal_pelajaran.sql
 */
function ensure_jadwal_tables($conn) {
    static $done = false;
    if ($done || !$conn) return;
    $done = true;

    $exists = function ($conn, $table) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($row['c'] ?? 0) > 0;
    };

    if (!$exists($conn, 'jadwal_pelajaran')) {
        $conn->query("CREATE TABLE IF NOT EXISTS jadwal_pelajaran (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rombel_id INT NOT NULL,
            guru_id INT NOT NULL,
            mapel_id INT NOT NULL,
            hari ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
            jam_mulai TIME NOT NULL,
            jam_selesai TIME NOT NULL,
            tahun_ajaran_id INT NOT NULL,
            ruang VARCHAR(50) DEFAULT NULL,
            keterangan TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_jadwal_rombel (rombel_id),
            INDEX idx_jadwal_guru (guru_id),
            INDEX idx_jadwal_mapel (mapel_id),
            INDEX idx_jadwal_hari (hari),
            INDEX idx_jadwal_ta (tahun_ajaran_id),
            FOREIGN KEY (rombel_id) REFERENCES rombel(id) ON DELETE CASCADE,
            FOREIGN KEY (guru_id) REFERENCES guru(id) ON DELETE CASCADE,
            FOREIGN KEY (mapel_id) REFERENCES mapel(id) ON DELETE CASCADE,
            FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/** Query aman: return array, bukan false/exception */
function jadwal_safe_query($conn, $sql) {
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

function jadwal_safe_assoc($conn, $sql) {
    $rows = jadwal_safe_query($conn, $sql);
    return $rows[0] ?? null;
}

/**
 * Aturan Pusa Summah: hari Kamis — kelas 7/8/9 tidak boleh PJOK.
 * @return bool true jika PJOK Kamis untuk tingkat 7/8/9
 */
function jd_is_pjok_kamis_forbidden($hari, $kode_mapel, $tingkat) {
    if (strtoupper(trim((string)$hari)) !== 'KAMIS') return false;
    $k = strtoupper(trim((string)$kode_mapel));
    if ($k !== 'PJOK') return false;
    $t = (int)$tingkat;
    return in_array($t, [7, 8, 9], true);
}

/** Ubah baris jadwal PJOK-Kamis (kelas 7–9) menjadi kegiatan Pusa Summah */
function jd_pusa_row($row) {
    $row = (array)$row;
    $row['kode_mapel'] = 'PUSA';
    $row['nama_mapel'] = 'Pusa Summah';
    $row['nama_guru'] = 'Pusa Summah';
    return $row;
}

/**
 * Seed mapel + guru sistem + jadwal Jumat untuk semua rombel TA aktif.
 * Slot:
 *   - JUMAT  11:35-13:00  Solat Jum'at dan Istirahat Ke-2
 *   - IMLA   14:10-15:00  IMLA
 * Hanya isi slot kosong (tidak menimpa jadwal yang sudah ada).
 */
function ensure_jumat_system($conn, $ta_id) {
    if (!$conn || (int)$ta_id <= 0) return;
    static $done = false;
    if ($done) return;
    $done = true;

    $ensure_mapel = function ($conn, $kode, $nama, $jp = 1) {
        $stmt = $conn->prepare("SELECT id FROM mapel WHERE kode=? LIMIT 1");
        if (!$stmt) return 0;
        $stmt->bind_param('s', $kode);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) return (int)$row['id'];
        $stmt = $conn->prepare("INSERT INTO mapel (kode, nama_mapel, jam_pelajaran) VALUES (?,?,?)");
        if (!$stmt) return 0;
        $stmt->bind_param('ssi', $kode, $nama, $jp);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    };

    $ensure_guru = function ($conn, $nip, $nama) {
        $stmt = $conn->prepare("SELECT id FROM guru WHERE nip=? LIMIT 1");
        if (!$stmt) return 0;
        $stmt->bind_param('s', $nip);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) return (int)$row['id'];
        $stmt = $conn->prepare("INSERT INTO guru (nip, nama_lengkap, jenis_kelamin, status, mata_kuliah) VALUES (?,?,?, 'aktif', 'Sistem')");
        if (!$stmt) return 0;
        $jk = 'L';
        $stmt->bind_param('sss', $nip, $nama, $jk);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    };

    $fill_slot = function ($conn, $ta, $mapel_id, $guru_id, $jam_mulai, $jam_selesai, $ket) use ($ensure_mapel, $ensure_guru) {
        if ($mapel_id <= 0 || $guru_id <= 0) return;
        $hari = 'Jumat';
        $sql = "SELECT r.id FROM rombel r
                WHERE r.tahun_ajaran_id = ?
                  AND NOT EXISTS (
                    SELECT 1 FROM jadwal_pelajaran j
                    WHERE j.rombel_id = r.id
                      AND j.tahun_ajaran_id = r.tahun_ajaran_id
                      AND j.hari = 'Jumat'
                      AND j.jam_mulai < ?
                      AND j.jam_selesai > ?
                  )";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return;
        $stmt->bind_param('iss', $ta, $jam_selesai, $jam_mulai);
        $stmt->execute();
        $res = $stmt->get_result();
        $rombel_ids = [];
        while ($r = $res->fetch_assoc()) {
            $rombel_ids[] = (int)$r['id'];
        }
        $stmt->close();
        if (!$rombel_ids) return;
        $ins = $conn->prepare("INSERT INTO jadwal_pelajaran (rombel_id, guru_id, mapel_id, hari, jam_mulai, jam_selesai, tahun_ajaran_id, ruang, keterangan) VALUES (?,?,?,?,?,?,?,?,?)");
        if (!$ins) return;
        $ruang = null;
        foreach ($rombel_ids as $rid) {
            $ins->bind_param('iiisssiss', $rid, $guru_id, $mapel_id, $hari, $jam_mulai, $jam_selesai, $ta, $ruang, $ket);
            $ins->execute();
        }
        $ins->close();
    };

    $ta = (int)$ta_id;

    // 1) Solat Jum'at 11:35-13:00
    $mapel_jumat = $ensure_mapel($conn, 'JUMAT', "Solat Jum'at dan Istirahat Ke-2", 2);
    $guru_jumat = $ensure_guru($conn, 'SYSTEM-JUMAT', "Solat Jum'at");
    $fill_slot($conn, $ta, $mapel_jumat, $guru_jumat, '11:35:00', '13:00:00', "Solat Jum'at dan Istirahat Ke-2");

    // 2) IMLA 14:10-15:00
    $mapel_imla = $ensure_mapel($conn, 'IMLA', 'IMLA', 1);
    $guru_imla = $ensure_guru($conn, 'SYSTEM-IMLA', 'IMLA');
    $fill_slot($conn, $ta, $mapel_imla, $guru_imla, '14:10:00', '15:00:00', 'IMLA');

    // 3) Piket / Solat Asar / Kepulangan 15:00-15:05 (Jumat — setelah IMLA)
    $mapel_piket = $ensure_mapel($conn, 'PIKET', 'Piket Kelas, Solat Asar dan Kepulangan', 1);
    $guru_piket = $ensure_guru($conn, 'SYSTEM-PIKET', 'Piket Kelas');
    $fill_slot($conn, $ta, $mapel_piket, $guru_piket, '15:00:00', '15:05:00', 'Piket Kelas, Solat Asar dan Kepulangan');
}
?>
