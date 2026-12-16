<?php
// Expects $siswa (array) and $conn available. Sets all rapor variables.
$rombel_id = $siswa['rombel_id'];
$tingkat_siswa = intval($siswa['tingkat'] ?? 0);
$siswa_id = $siswa['id'];
$semua_nilai = [];

if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match(int $jab_tingkat, int $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($kt <= 0) return true;
        if ($jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

$all_mapel = [];
$rs_mapel = $conn->query("SELECT id, kode, nama_jabatan, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");
if ($rs_mapel) {
    while ($m = $rs_mapel->fetch_assoc()) {
        if (jabatan_tingkat_match($m['tingkat'] ?? 0, $tingkat_siswa)) $all_mapel[] = $m;
    }
}

$nilai_by_jab = [];
$stmt_n = $conn->prepare(
    "SELECT n.jabatan_id, n.nilai_akhir, j.nama_jabatan, j.kode
     FROM nilai n
     LEFT JOIN jabatan j ON n.jabatan_id=j.id
     WHERE n.siswa_id=? AND n.rombel_id=?
     ORDER BY j.urutan ASC, j.id ASC"
);
if (!$stmt_n) {
    $stmt_n = $conn->prepare(
        "SELECT n.*, NULL AS nama_jabatan, NULL AS kode
         FROM nilai n
         WHERE n.siswa_id=? AND n.rombel_id=?"
    );
}
if ($stmt_n) {
    $stmt_n->bind_param("ii", $siswa_id, $rombel_id);
    if ($stmt_n->execute()) {
        $nilai_result = $stmt_n->get_result();
        while ($n = $nilai_result->fetch_assoc()) {
            $nilai_by_jab[intval($n['jabatan_id'] ?? 0)] = $n;
        }
    }
    $stmt_n->close();
}

foreach ($all_mapel as $m) {
    $jid = intval($m['id']);
    $n = $nilai_by_jab[$jid] ?? null;
    $na = $n ? floatval($n['nilai_akhir'] ?? 0) : null;
    $semua_nilai[] = [
        'jabatan_id' => $jid,
        'mapel' => ($m['nama_jabatan'] ?? '') !== '' ? $m['nama_jabatan'] : ('Mapel #' . $jid),
        'kode' => $m['kode'] ?? '',
        'nilai' => $na,
    ];
}

// ─── Capaian Pembelajaran ───
$capaian_map = [];
$ta_id_capaian = $ta_aktif['id'] ?? 0;
if ($rombel_id && $ta_id_capaian) {
    $cp_per_siswa = function_exists('capaian_has_siswa_id') ? capaian_has_siswa_id($conn) : false;
    $cp_cols_ok = function_exists('capaian_per_siswa_ready') ? capaian_per_siswa_ready($conn) : $cp_per_siswa;
    $stmt_cp = false;
    if ($cp_per_siswa && $cp_cols_ok) {
        $extra = '';
        if (function_exists('capaian_existing_columns')) {
            $have = capaian_existing_columns($conn);
            if (in_array('status_cp', $have, true)) $extra .= ", status_cp";
            if (in_array('keterangan_belum', $have, true)) $extra .= ", keterangan_belum";
        } else {
            $extra = ', status_cp, keterangan_belum';
        }
        $stmt_cp = $conn->prepare(
            "SELECT siswa_id, jabatan_id, capaian_text{$extra}
             FROM capaian_pembelajaran
             WHERE rombel_id=? AND tahun_ajaran_id=?
               AND (siswa_id=? OR siswa_id IS NULL)
             ORDER BY jabatan_id ASC, siswa_id DESC"
        );
        if ($stmt_cp) $stmt_cp->bind_param("iii", $rombel_id, $ta_id_capaian, $siswa_id);
    }
    if (!$stmt_cp) {
        $extra2 = '';
        if (function_exists('capaian_existing_columns')) {
            $have2 = capaian_existing_columns($conn);
            if (in_array('status_cp', $have2, true)) $extra2 .= ", status_cp";
            if (in_array('keterangan_belum', $have2, true)) $extra2 .= ", keterangan_belum";
        } else {
            $extra2 = ', status_cp, keterangan_belum';
        }
        $stmt_cp = $conn->prepare(
            "SELECT NULL AS siswa_id, jabatan_id, capaian_text{$extra2}
             FROM capaian_pembelajaran
             WHERE rombel_id=? AND tahun_ajaran_id=?
             ORDER BY jabatan_id ASC, siswa_id DESC"
        );
        if ($stmt_cp) $stmt_cp->bind_param("ii", $rombel_id, $ta_id_capaian);
    }
    if ($stmt_cp && $stmt_cp->execute()) {
        $cp_r = $stmt_cp->get_result();
        while ($cp = $cp_r->fetch_assoc()) {
            $entry = [
                'text' => $cp['capaian_text'] ?? '',
                'status' => $cp['status_cp'] ?? 'belum_tercapai',
                'keterangan_belum' => $cp['keterangan_belum'] ?? '',
            ];
            if (!empty($cp['siswa_id'])) {
                $capaian_map[$cp['jabatan_id']] = $entry;
            } elseif (!isset($capaian_map[$cp['jabatan_id']])) {
                $capaian_map[$cp['jabatan_id']] = $entry;
            }
        }
    }
    if ($stmt_cp) $stmt_cp->close();
}

// ─── Data Rapor ───
$rapor = null;
$ta_id_rapor = $ta_aktif['id'] ?? 0;
$stmt_r = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=? AND tahun_ajaran_id=?");
if ($stmt_r) {
    $stmt_r->bind_param("iii", $siswa_id, $rombel_id, $ta_id_rapor);
    $stmt_r->execute();
    $rapor = $stmt_r->get_result()->fetch_assoc();
    $stmt_r->close();
}
if (!$rapor) {
    $stmt_r2 = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=? ORDER BY id DESC LIMIT 1");
    if ($stmt_r2) {
        $stmt_r2->bind_param("ii", $siswa_id, $rombel_id);
        $stmt_r2->execute();
        $rapor = $stmt_r2->get_result()->fetch_assoc();
        $stmt_r2->close();
    }
}
if (!is_array($rapor)) $rapor = [];

$catatan_walas = $rapor['catatan_walas'] ?? '-';
$kokurikuler = $rapor['kokurikuler'] ?? '';
$sikap_spiritual = $rapor['sikap_spiritual'] ?? '';
$sikap_sosial = $rapor['sikap_sosial'] ?? '';
if (empty($kokurikuler) || $kokurikuler === '-') {
    $parts = [];
    if (!empty($sikap_spiritual) && $sikap_spiritual !== '-') $parts[] = $sikap_spiritual;
    if (!empty($sikap_sosial) && $sikap_sosial !== '-') $parts[] = $sikap_sosial;
    $kokurikuler = !empty($parts) ? implode(' ', $parts) : '-';
}

$ekskul_raw = $rapor['ekskul'] ?? '';
$ekskul_data = ['wajib' => [], 'pilihan' => []];
if (!empty($ekskul_raw)) {
    $decoded = json_decode($ekskul_raw, true);
    if (is_array($decoded) && (isset($decoded['wajib']) || isset($decoded['pilihan']))) {
        foreach (['wajib', 'pilihan'] as $tipe) {
            if (empty($decoded[$tipe]) || !is_array($decoded[$tipe])) continue;
            foreach ($decoded[$tipe] as $ek) {
                $nama = trim($ek['nama'] ?? '');
                if ($nama === '' || $nama === '-' || strcasecmp($nama, '#N/A') === 0) continue;
                if (preg_match('/^(.+?)\s+-\s+([^\-]+)$/', $nama, $parts)) {
                    $nama = trim($parts[1]);
                    if (empty($ek['keterangan']) || $ek['keterangan'] === '-') {
                        $ek['keterangan'] = trim($parts[2]);
                    }
                    $ek['nama'] = $nama;
                }
                $ekskul_data[$tipe][] = $ek;
            }
        }
    } else {
        $ekskul_data['wajib'][] = ['nama' => '-', 'predikat' => '-', 'keterangan' => $ekskul_raw];
    }
}

// ─── Absensi ───
$faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
$fase = $faseMap[$siswa['tingkat']] ?? 'E';
$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$semester_romawi = ($semester === 'Ganjil') ? 'I ( Satu )' : 'II ( Dua )';
$tahun_awal = intval(substr($tahun_nama, 0, 4));
if ($semester === 'Ganjil') { $b_awal = "$tahun_awal-07-01"; $b_akhir = "$tahun_awal-12-31"; }
else { $b_awal = ($tahun_awal + 1) . "-01-01"; $b_akhir = ($tahun_awal + 1) . "-06-30"; }
$absensi = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
$stmt_abs = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ? GROUP BY status");
if ($stmt_abs) {
    $stmt_abs->bind_param("iss", $siswa_id, $b_awal, $b_akhir);
    if ($stmt_abs->execute()) {
        $abs_r = $stmt_abs->get_result();
        while ($a = $abs_r->fetch_assoc()) {
            $st = $a['status'] ?? '';
            if (isset($absensi[$st])) $absensi[$st] = intval($a['jumlah']);
        }
    }
    $stmt_abs->close();
}

// ─── Wali Kelas ───
$wali_nama = '-'; $wali_nip = '-';
$stmt_wk = $conn->prepare("SELECT g.nama_lengkap, g.nip FROM guru g JOIN rombel r ON r.wali_kelas_id=g.id WHERE r.id=?");
if ($stmt_wk) {
    $stmt_wk->bind_param("i", $rombel_id);
    if ($stmt_wk->execute()) {
        $wk = $stmt_wk->get_result()->fetch_assoc();
        if ($wk) { $wali_nama = $wk['nama_lengkap'] ?? '-'; $wali_nip = $wk['nip'] ?? '-'; }
    }
    $stmt_wk->close();
}

$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tanggal_rapor = '23 Desember 2026';
$kota = $sekolah['kota'] ?? 'Bekasi';
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
?>