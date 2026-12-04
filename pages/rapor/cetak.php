<?php
$page_title = 'Cetak Rapor';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$siswa_id = intval($_GET['id'] ?? 0);
if (!$siswa_id) redirect(base_url('/pages/rapor/index.php'));

// ─── Data Siswa ───
$siswa = null;
$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
if ($stmt_s) {
    $stmt_s->bind_param("i", $siswa_id);
    $stmt_s->execute();
    $siswa = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();
}
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan!'); redirect(base_url('/pages/rapor/index.php')); }

// ─── Data Sekolah ───
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];

// ─── Tahun Ajaran Aktif ───
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
if (!is_array($ta_aktif)) $ta_aktif = [];

// ─── Fase dari tingkat (Kurikulum Merdeka) ───
$faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
$fase = $faseMap[$siswa['tingkat']] ?? 'E';

// ─── Semester & Tahun ───
$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$semester_romawi = ($semester === 'Ganjil') ? 'I ( Satu )' : 'II ( Dua )';

// ─── Nilai — semua mapel yang berlaku untuk tingkat kelas ───
$rombel_id = $siswa['rombel_id'];
$tingkat_siswa = intval($siswa['tingkat'] ?? 0);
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

// ─── Capaian Pembelajaran (prioritas per siswa; fallback data kelas) ───
$capaian_map = [];
$ta_id_capaian = $ta_aktif['id'] ?? 0;
if ($rombel_id && $ta_id_capaian) {
    $cp_per_siswa = function_exists('capaian_has_siswa_id') ? capaian_has_siswa_id($conn) : false;
    $cp_cols_ok = function_exists('capaian_per_siswa_ready') ? capaian_per_siswa_ready($conn) : $cp_per_siswa;
    $stmt_cp = false;

    if ($cp_per_siswa && $cp_cols_ok) {
        // SELECT fleksibel: status_cp / keterangan_belum boleh tidak ada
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
               AND (siswa_id=? OR siswa_id IS NULL)"
        );
        if ($stmt_cp) {
            $stmt_cp->bind_param("iii", $rombel_id, $ta_id_capaian, $siswa_id);
        }
    }

    if (!$stmt_cp) {
        // Fallback: data kelas saja (tanpa kolom per-siswa)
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
             WHERE rombel_id=? AND tahun_ajaran_id=?"
        );
        if ($stmt_cp) {
            $stmt_cp->bind_param("ii", $rombel_id, $ta_id_capaian);
        }
    }

    if ($stmt_cp && $stmt_cp->execute()) {
        $cp_r = $stmt_cp->get_result();
        while ($cp = $cp_r->fetch_assoc()) {
            $entry = [
                'text' => $cp['capaian_text'] ?? '',
                'status' => $cp['status_cp'] ?? 'belum_tercapai',
                'keterangan_belum' => $cp['keterangan_belum'] ?? '',
            ];
            // Per-siswa menang; kelas hanya jika belum ada per-siswa
            if (!empty($cp['siswa_id'])) {
                $capaian_map[$cp['jabatan_id']] = $entry;
            } elseif (!isset($capaian_map[$cp['jabatan_id']])) {
                $capaian_map[$cp['jabatan_id']] = $entry;
            }
        }
    } elseif ($stmt_cp === false) {
        error_log("cetak.php: prepare capaian_pembelajaran gagal (siswa_id=$siswa_id rombel=$rombel_id ta=$ta_id_capaian)");
    }
    if ($stmt_cp) {
        $stmt_cp->close();
    }
}

// ─── Data Rapor (prioritas tahun ajaran aktif) ───
$rapor = null;
$ta_id_rapor = $ta_aktif['id'] ?? 0;
$stmt_r = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=? AND tahun_ajaran_id=?");
if ($stmt_r) {
    $stmt_r->bind_param("iii", $siswa_id, $rombel_id, $ta_id_rapor);
    $stmt_r->execute();
    $rapor = $stmt_r->get_result()->fetch_assoc();
    $stmt_r->close();
}
// Fallback: jika tidak ada data rapor tahun ini, ambil yang terbaru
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
// Kokurikuler = gabungan deskripsi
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
ob_start();
?>
<!DOCTYPE html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAPOR PSAT KURMER 7B — <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></title>
    <style>
        @page { size: 210mm 330mm; margin: 4mm 15mm 18mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body {
            font-family: Arial, sans-serif;
            font-size: 10pt; line-height: 1.25; color: #111;
            background: #fff; margin: 0; padding: 0;
        }
        .container { width: 100%; max-width: 216mm; margin: 0 auto; }

        .no-print { margin-bottom: 10px; text-align: right; }
        .btn-print {
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            color: #fff; border: none; padding: 8px 18px; font-size: 12px;
            border-radius: 8px; cursor: pointer; font-weight: 600;
            box-shadow: 0 2px 8px rgba(37,99,235,0.3);
        }
        .btn-back {
            background: #6b7280; color: #fff; border: none; padding: 8px 18px;
            font-size: 12px; border-radius: 8px; cursor: pointer; font-weight: 600;
            text-decoration: none; display: inline-block;
        }

        .header { text-align: center; margin-top: -2mm; margin-bottom: 12px; padding-bottom: 0; }
        .header-title, .header-school { font-family: "Arial Narrow", Arial, sans-serif; font-size: 16pt; font-weight: 800; text-transform: uppercase; letter-spacing: .2px; margin: 0; line-height: 1.25; }

        .id-table { width: 100%; margin-bottom: 8px; border-collapse: collapse; table-layout: fixed; font-size: 10pt; font-weight: 700; }
        .id-table td { padding: 2px 3px; vertical-align: top; font-size: 10pt; text-align: justify; }
        .id-table .lbl { white-space: nowrap; width: 1%; color: #111; text-align: left; }
        .id-table td:nth-child(1) { width: 22%; }
        .id-table td:nth-child(2) { width: 2%; padding-left: 0; padding-right: 1px; }
        .id-table td:nth-child(3) { width: 34%; }
        .id-table td:nth-child(4) { width: 17%; padding-left: 18px; }
        .id-table td:nth-child(5) { width: 2%; padding-left: 0; padding-right: 1px; }
        .id-table td:nth-child(6) { width: 23%; }
        .id-table .address-value { white-space: nowrap; text-align: left; }

        .sec { background: #d9e5bd; font-weight: 700; text-transform: uppercase; font-size: 10pt; padding: 3px 4px; border: 1px solid #111; margin-top: 7px; letter-spacing: 0; }

        table.dt { width: 100%; border-collapse: collapse; font-size: 9pt; }
        table.dt th, table.dt td { border: 1px solid #111; padding: 3px 3px; vertical-align: middle; }
        table.dt th { background: #d9e5bd; text-align: center; font-weight: 700; font-size: 9pt; }
        table.dt .subject-name { white-space: nowrap; }

        .box { border: 1px solid #111; padding: 7px 4px; min-height: 40px; font-size: 10pt; margin-bottom: 8px; line-height: 1.35; }
        .decision { width: 62%; border: 1px solid #111; padding: 5px 4px; margin-top: 8px; font-size: 10pt; line-height: 1.3; }
        .decision-title { font-weight: 700; margin-bottom: 3px; }

        .sig { width: 100%; margin-top: 13px; border-collapse: collapse; font-size: 10pt; }
        .sig td { text-align: center; vertical-align: top; padding: 2px; }
        .sig-space td { height: 80px; padding: 0; line-height: 80px; }

        .page-footer { position: fixed; bottom: 0; left: 0; right: 0; text-align: left; font-size: 9pt; color: #111; border-top: 1px solid #111; padding-top: 3px; font-style: normal; z-index: 999; width: 100%; }
        .page-break { display: block; height: 0; min-height: 0; clear: both; page-break-before: always; break-before: page; }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: 700; }

        @media print {
            .no-print { display: none !important; }
            body { background: none; }
            .container { width: 100%; max-width: none; margin: 0; }
            .page-two { page-break-before: always; break-before: page; }
            tr, .box, .sec { page-break-inside: avoid; break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
    </div>

    <!-- ═══ HEADER ═══ -->
    <div class="header">
        <div class="header-title">LAPORAN HASIL BELAJAR (RAPOR)</div>
        <div class="header-school"><?= htmlspecialchars($nama_sekolah) ?></div>
    </div>

    <!-- ═══ IDENTITAS ═══ -->
    <table class="id-table">
        <tr>
            <td class="lbl">Nama Peserta Didik</td><td>:</td>
            <td style="width:44%; font-weight:700;"><?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></td>
            <td class="lbl">Kelas</td><td>:</td>
            <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
        </tr>
        <tr>
            <td class="lbl">NIS/NISN</td><td>:</td>
            <td><?= htmlspecialchars($siswa['nis'] ?? '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?? '-') ?></td>
            <td class="lbl">Fase</td><td>:</td>
            <td><strong><?= htmlspecialchars($fase) ?></strong></td>
        </tr>
        <tr>
            <td class="lbl">Sekolah</td><td>:</td>
            <td><?= htmlspecialchars($nama_sekolah) ?></td>
            <td class="lbl">Semester</td><td>:</td>
            <td><?= htmlspecialchars($semester_romawi) ?></td>
        </tr>
        <tr>
            <td class="lbl">Alamat</td><td>:</td>
            <td class="address-value"><?= htmlspecialchars(preg_replace('/\bKi\s+Mangunsarkoro\b/i', 'Kimangunsarkoro', preg_replace('/^Jln\.?\s*/i', 'Jl. ', (string)($sekolah['alamat'] ?? '')))) ?><?= !empty($kota) ? ' - ' . htmlspecialchars($kota) : '' ?></td>
            <td class="lbl">Tahun Ajaran</td><td>:</td>
            <td><strong><?= htmlspecialchars($tahun_nama) ?></strong></td>
        </tr>
    </table>

    <!-- ═══ INTRAKURIKULER — tanpa kolom Predikat ═══ -->
    <div class="sec">INTRAKURIKULER</div>
    <table class="dt">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:30%;">Mata Pelajaran</th>
                <th style="width:10%;">Nilai Akhir</th>
                <th style="width:56%;">Capaian Pembelajaran</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($semua_nilai)): ?>
            <?php $no = 1; foreach ($semua_nilai as $item):
                $cp_entry = $capaian_map[$item['jabatan_id']] ?? null;
                $cp_text = $cp_entry['text'] ?? '';
                $cp_ket_belum = $cp_entry['keterangan_belum'] ?? '';
                $has_nilai = $item['nilai'] !== null && $item['nilai'] > 0;

                // Gabungkan capaian_text + keterangan_belum (tanpa label status di cetak)
                $capaian_display = '';
                if (!empty($cp_text)) {
                    $capaian_display .= $cp_text;
                }
                if (!empty($cp_ket_belum)) {
                    if (!empty($capaian_display)) $capaian_display .= ' ';
                    $capaian_display .= $cp_ket_belum;
                }

                // Fallback hanya bila ada nilai tapi capaian kosong
                if (empty($capaian_display) && $has_nilai) {
                    $capaian_display = 'Peserta didik menunjukkan kemampuan yang ' . ($item['nilai'] >= 80 ? 'baik' : 'cukup') . ' dalam mata pelajaran ' . $item['mapel'] . '.';
                }
            ?>
            <tr>
                <td class="text-center" style="vertical-align: middle;"><?= $no++ ?></td>
                <td class="subject-name" style="vertical-align: middle;"><?= htmlspecialchars($item['mapel']) ?></td>
                <td class="text-center fw-bold" style="vertical-align: middle;"><?= $has_nilai ? number_format($item['nilai'], 0, ',', '.') : '–' ?></td>
                <td style="text-align: justify; text-align-last: left;">
                    <?= $capaian_display !== '' ? nl2br(htmlspecialchars($capaian_display)) : '' ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php else: ?>
            <tr><td colspan="4" class="text-center" style="padding:12px; color:#9ca3af;">Belum ada daftar mata pelajaran</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- ═══ KOKURIKULER — deskripsi gabungan (pindah halaman) ═══ -->
    <div class="page-break"></div>
    <div class="sec">KOKURIKULER</div>
    <div class="box" style="min-height:50px;"><?= nl2br(htmlspecialchars($kokurikuler)) ?></div>

    <!-- ═══ EKSTRAKURIKULER ═══ -->
    <div class="sec">EKSTRAKURIKULER</div>
    <?php
    $is_ekskul_json = !empty($ekskul_raw) && is_array(json_decode($ekskul_raw, true)) && (json_last_error() === JSON_ERROR_NONE);
    if ($is_ekskul_json && (!empty($ekskul_data['wajib']) || !empty($ekskul_data['pilihan']))):
    ?>
    <table class="dt" style="margin-bottom:8px;">
        <thead>
            <tr><th style="width:5%;">No</th><th style="width:30%;">Jenis Kegiatan</th><th style="width:10%;">Predikat</th><th style="width:55%;">Keterangan</th></tr>
        </thead>
        <tbody>
            <?php $no_ek = 1; foreach (['wajib','pilihan'] as $tipe):
                if (!empty($ekskul_data[$tipe])):
            ?>
            <tr style="background:#f3f4f6;"><td colspan="4" class="fw-bold" style="font-size:10pt;">EKSKUL <?= strtoupper($tipe) ?></td></tr>
            <?php foreach ($ekskul_data[$tipe] as $ek): ?>
            <tr>
                <td class="text-center"><?= $no_ek++ ?></td>
                <td><?= htmlspecialchars($ek['nama'] ?? '-') ?></td>
                <td class="text-center fw-bold"><?= htmlspecialchars($ek['predikat'] ?? '-') ?></td>
                <td><?= htmlspecialchars($ek['keterangan'] ?? '-') ?></td>
            </tr>
            <?php endforeach; endif; endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="box" style="min-height:50px; margin-bottom:8px;"><?= nl2br(htmlspecialchars($ekskul_raw ?: '-')) ?></div>
    <?php endif; ?>

    <!-- ═══ CATATAN & KETIDAKHADIRAN ═══ -->
    <table style="width:100%; border-collapse:collapse; margin-bottom:8px;">
        <tr>
            <td style="width:55%; vertical-align:top; padding-right:8px;">
                <div class="sec">CATATAN WALI KELAS</div>
                <div class="box" style="min-height:60px; margin-bottom:0;"><?= nl2br(htmlspecialchars($catatan_walas)) ?></div>
            </td>
            <td style="width:45%; vertical-align:top;">
                <div class="sec">KETIDAKHADIRAN</div>
                <table class="dt" style="margin-bottom:0;">
                    <tr><td style="width:60%;">Sakit</td><td class="text-center fw-bold"><?= $absensi['sakit'] ?> Hari</td></tr>
                    <tr><td>Izin</td><td class="text-center fw-bold"><?= $absensi['izin'] ?> Hari</td></tr>
                    <tr><td>Tanpa Keterangan</td><td class="text-center fw-bold"><?= $absensi['alpha'] ?> Hari</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- ═══ TANGGAPAN ORANG TUA ═══ -->
    <div class="sec">TANGGAPAN ORANG TUA/ WALI MURID</div>
    <div class="box" style="min-height:40px; margin-bottom:8px;">&nbsp;</div>

    <!-- ═══ KEPUTUSAN ═══ -->
    <div class="decision">
        <div class="decision-title">Keputusan :</div>
        Berdasarkan pencapaian seluruh kompetensi, peserta didik dinyatakan :<br>
        Naik ke- /Tinggal di*) kelas : <?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?><br>
        <em>*)Coret yang tidak perlu</em>
    </div>

    <!-- ═══ TANDA TANGAN ═══ -->
    <table class="sig">
        <tr>
            <td style="width:33%;"></td>
            <td style="width:34%;"></td>
            <td style="width:33%; text-align:left; padding-left:15px;"><?= htmlspecialchars($kota) ?>, <?= htmlspecialchars($tanggal_rapor) ?></td>
        </tr>
        <tr>
            <td>Orang Tua / Wali Murid</td>
            <td>Kepala <?= htmlspecialchars($nama_sekolah) ?></td>
            <td style="padding-left:15px;">Wali Kelas</td>
        </tr>
        <tr class="sig-space"><td></td><td></td><td></td></tr>
        <tr>
            <td class="fw-bold">(...........................................)</td>
            <td class="fw-bold"><u><?= htmlspecialchars($sekolah['kepala_sekolah'] ?? '-') ?></u></td>
            <td class="fw-bold" style="padding-left:15px;"><u><?= htmlspecialchars($wali_nama) ?></u></td>
        </tr>
        <tr>
            <td></td>
            <td style="font-size:11pt;">NIK.<?= htmlspecialchars($sekolah['nip_kepsek'] ?? '-') ?></td>
            <td style="font-size:11pt; padding-left:15px;">NIK. <?= htmlspecialchars($wali_nip) ?></td>
        </tr>
    </table>
</div>
</body>
</html>
<?php
$html = ob_get_clean();
require_once __DIR__ . '/../../vendor/autoload.php';
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper([0, 0, 595.28, 935.43], 'portrait');
$dompdf->render();
$canvas = $dompdf->getCanvas();
$canvas->page_script(function ($pageNumber, ...$args) use ($siswa, $nama_sekolah) {
    $canvas = $args[1];
    $fontMetrics = $args[2];
    $font = $fontMetrics->getFont('Arial', 'normal');
    $label = str_pad((string)$pageNumber, 2, '0', STR_PAD_LEFT) . '|' . strtoupper($siswa['nama_lengkap']) . ' | ' . $siswa['nama_kelas'] . ' | ' . $nama_sekolah;
    $canvas->line(42.52, 914.17, 552.76, 914.17, [0, 0, 0], 0.5);
    $canvas->text(42.52, 918.5, $label, $font, 8);
});
$filename = 'Rapor_' . preg_replace('/[^A-Za-z0-9_-]/', '_', strtoupper($siswa['nama_lengkap'])) . '_' . $siswa['nama_kelas'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $dompdf->output();
