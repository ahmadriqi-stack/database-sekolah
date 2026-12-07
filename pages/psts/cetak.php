<?php
$page_title = 'Cetak Rapor PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';

$siswa_id = intval($_GET['siswa_id'] ?? 0);
if (!$siswa_id) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

ensure_psts_tables($conn);

// Data siswa
$siswa = fetch_one($conn, "SELECT s.*, r.id AS rombel_id, r.nama_kelas, r.tingkat, r.wali_kelas_id FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id = ?", [$siswa_id], "i");
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}
$rb_id = $siswa['rombel_id'] ?? 0;

// Data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? 0;

// Wali kelas (FROM rombel LEFT JOIN guru agar tetap muncul walau wali dihapus)
$stmt_wk = $conn->prepare("SELECT g.nama_lengkap, g.nip FROM rombel r LEFT JOIN guru g ON r.wali_kelas_id=g.id WHERE r.id = ?");
$stmt_wk->bind_param("i", $rb_id);
$stmt_wk->execute();
$wali = $stmt_wk->get_result()->fetch_assoc();
$stmt_wk->close();
$wali = $wali ?: ['nama_lengkap' => '-', 'nip' => '-'];

// Fase & Semester
$fase = match(intval($siswa['tingkat'])) { 7=>'D', 8=>'E', 9=>'F', default=>'D' };
$semester_text = '-';
if ($ta_aktif) { $semester_text = $ta_aktif['semester'] === 'Ganjil' ? 'I (Satu)/ Ganjil' : 'II (Dua)/ Genap'; }

// Data PSTS - pisahkan muatan nasional & lokal, urutkan by urutan
$nasional = [];
$lokal = [];
$totals = ['sh1'=>0,'sh2'=>0,'psts'=>0,'rata'=>0,'kktp'=>0];
$cnt = 0;

// Ambil semua jabatan urut urutan
$all_jabatan = $conn->query("SELECT id, nama_jabatan, kode, jenis, tingkat FROM jabatan ORDER BY urutan ASC, kode ASC")->fetch_all(MYSQLI_ASSOC);

// Filter by siswa's rombel tingkat
$siswa_tingkat = intval($siswa['tingkat']);

// Ambil data psts yang sudah ada untuk siswa ini (scope: tahun ajaran aktif)
$existing = [];
$pq = fetch_all($conn, "SELECT p.*, j.nama_jabatan, j.kode, j.jenis FROM psts p JOIN jabatan j ON p.jabatan_id=j.id WHERE p.siswa_id=? AND p.tahun_ajaran_id=?", [$siswa_id, $ta_id], "ii");
foreach ($pq as $row) { $existing[$row['jabatan_id']] = $row; }

foreach ($all_jabatan as $j) {
    // Skip mata pelajaran yang tidak sesuai tingkat
    $j_tingkat = $j['tingkat'] ?? 0;
    if ($j_tingkat > 0) {
        if ($j_tingkat == 89 && ($siswa_tingkat == 8 || $siswa_tingkat == 9)) {
            // Kelas 8 & 9 — cocok untuk kelas 8 dan 9
        } elseif ($j_tingkat != $siswa_tingkat) {
            continue;
        }
    }

    $row = $existing[$j['id']] ?? null;
    if (!$row) {
        $row = [
            'jabatan_id' => $j['id'],
            'nama_jabatan' => $j['nama_jabatan'],
            'kode' => $j['kode'],
            'jenis' => $j['jenis'],
            'sumatif_harian_1' => 0,
            'sumatif_harian_2' => 0,
            'psts' => 0,
            'rata_rata_kelas' => 0,
            'kktp' => 0,
        ];
    }

    if (($row['jenis'] ?? $j['jenis']) === 'mulok') {
        $lokal[] = $row;
    } else {
        $nasional[] = $row;
    }
    $totals['sh1'] += $row['sumatif_harian_1'];
    $totals['sh2'] += $row['sumatif_harian_2'];
    $totals['psts'] += $row['psts'];
    $totals['rata'] += $row['rata_rata_kelas'];
    $totals['kktp'] += $row['kktp'];
    $cnt++;
}

$avgs = [];
foreach ($totals as $k=>$v) { $avgs[$k] = $cnt > 0 ? $v/$cnt : 0; }

// Gabungkan: nasional dulu, lalu lokal (sudah urut by urutan)
$display_rows = array_merge($nasional, $lokal);

// Detail PSTS
$detail = fetch_one($conn, "SELECT * FROM psts_detail WHERE siswa_id=? AND tahun_ajaran_id=? LIMIT 1", [$siswa_id, $ta_id], "ii");

// Tanggal
$bulan = ['January'=>'Januari','February'=>'Februari','March'=>'Maret','April'=>'April','May'=>'Mei','June'=>'Juni','July'=>'Juli','August'=>'Agustus','September'=>'September','October'=>'Oktober','November'=>'November','December'=>'Desember'];
$tgl = str_replace(array_keys($bulan), array_values($bulan), date('d F Y'));
$kota = $sekolah['kota'] ?? 'Bekasi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Rapor PSTS - <?= e($siswa['nama_lengkap']) ?></title>
<style>
@page { size: 21.59cm 33.02cm; margin: 1cm 1.5cm; }
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; color:#000; background:#e5e5e5; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.page { width:21.59cm; min-height:33.02cm; margin:0; padding:1cm 1.4cm 0.3cm 1.4cm; background:#fff; box-shadow:none; position:relative; }

/* ── Header (kop surat) ── */
.hdr { text-align:center; margin-top:0; padding-top:0; margin-bottom:0.25cm; padding-bottom:0.2cm; border-bottom:2px solid #000; }
.hdr h1 { font-size:16pt; letter-spacing:3px; margin-bottom:0.1cm; }
.hdr h2 { font-size:16pt; font-weight:bold; margin-bottom:0.1cm; }
.hdr h3 { font-size:16pt; font-weight:bold; margin-bottom:0.15cm; }

/* ── Info Siswa ── */
.info { margin:0.2cm 0; font-size:11pt; }

/* ── Tabel Nilai ── */
.tbl { width:100%; border-collapse:collapse; margin:0.2cm 0 0.15cm; font-size:11pt; }
.tbl th, .tbl td { border:1px solid #000; padding:2px 3px; text-align:center; vertical-align:middle; height:25px; }
.tbl thead th { font-size:11pt; font-weight:bold; background:#f2f2f2; }
.tbl td.nl { text-align:left; padding-left:3px; white-space:nowrap; }
.tbl tr.sep td { font-weight:bold; text-align:left; padding-left:4px; font-size:11pt; }
.tbl tr.total td { font-weight:bold; background:#f5f5f5; }

/* ── Bottom 2-kolom ── */
.btm { display:grid; grid-template-columns:1.4fr 1fr; gap:0.8cm; margin:0.25cm 0; font-size:11pt; }
.btm-box { border:1px solid #000; padding:2px 4px; }
.btm-box .ttl { font-weight:bold; text-decoration:underline; margin-bottom:0.1cm; font-size:11pt; }
.btm-box table td { border:none; padding:0.5px 2px 0.5px 0; font-size:11pt; }

/* ── Catatan ── */
.cat { border:1px solid #000; padding:2px 4px; margin:0.25cm 0; font-size:11pt; }
.cat .ttl { font-weight:bold; text-decoration:underline; margin-bottom:0.1cm; }
.cat-body { min-height:0.5cm; }

/* ── Tanda Tangan ── */
.sig { margin-top:0.25cm; }
.sig-cols { display:grid; grid-template-columns:1fr 1fr; margin-left:-1.6cm; }
.sig-col { text-align:center; padding:0 5px; font-size:11pt; }
.sig-col .label { font-weight:bold; }
.sig-col .space { height:22px; }
.sig-col .name { font-weight:bold; text-decoration:underline; }
.sig-col .nik { font-size:11pt; }
.sig-ketua { text-align:center; margin-top:auto; margin-bottom:0; font-size:11pt; page-break-inside:avoid; }
.sig-ketua .space { height:22px; }
.sig-ketua .name { font-weight:bold; text-decoration:underline; }
.sig-ketua .nik { font-size:11pt; }

/* ── Watermark ── */
.watermark {
    position: absolute; top: 42%; left: 50%; transform: translate(-50%, -50%);
    width: 350px; height: 350px;
    background-image: url('../../LOGO -.png');
    background-repeat: no-repeat; background-position: center; background-size: contain;
    opacity: 0.18; pointer-events: none; z-index: 0;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
}
.watermark-text {
    position: absolute; top: 75%; left: 50%; transform: translate(-50%, -50%);
    width: 700px; height: 200px;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    pointer-events: none; z-index: 0; opacity: 0.25;
}
.watermark-text .salsabila {
    font-family: 'Arial', Helvetica, sans-serif;
    font-size: 48pt; font-weight: bold;
    color: #228B22; letter-spacing: 3px; margin-bottom: 30px;
    text-shadow: none;
}
.watermark-text .amanah {
    font-family: 'Arial', Helvetica, sans-serif;
    font-size: 22pt; font-weight: bold;
    color: #228B22; letter-spacing: 2px; white-space: nowrap;
    text-shadow: none;
}

/* Print */
@media print {
    body { background:#fff; margin:0; padding:0; }
    .page { box-shadow:none; margin:0; padding:1cm 1.4cm 0.3cm 1.4cm; width:100%; min-height:33.02cm; }
    .no-print { display:none !important; }
    .watermark { display:block !important; opacity:0.15 !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    .watermark-text { display:flex !important; opacity:0.2 !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
}
.btn-float { position:fixed; top:12px; right:12px; z-index:9999; display:flex; gap:6px; }
.btn-print { background:#7c3aed; color:#fff; border:none; padding:8px 16px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:12px; }
.btn-download { background:#059669; color:#fff; border:none; padding:8px 16px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:12px; }
.btn-back { background:#64748b; color:#fff; border:none; padding:8px 16px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:12px; text-decoration:none; }
</style>
</head>
<body>

<div class="btn-float no-print">
    <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn-back">&laquo; Kembali</a>
    <button onclick="downloadPDF()" class="btn-download">Unduh</button>
    <button onclick="window.print()" class="btn-print">Cetak</button>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function downloadPDF() {
    var element = document.querySelector('.page');
    var filename = 'Rapor_PSTS_<?= e($siswa['nama_lengkap']) ?>.pdf';
    var opt = {
        margin: [1, 1.5, 1, 1.5],
        filename: filename,
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true },
        jsPDF: { unit: 'cm', format: [21.59, 33.02], orientation: 'portrait' }
    };
    html2pdf().set(opt).from(element).save();
}
</script>

<div class="page">
    <div class="watermark"></div>
    <div class="watermark-text">
        <div class="salsabila">SALSABILA</div>
        <div class="amanah">AMANAH CERDAS MANDIRI</div>
    </div>

    <!-- HEADER -->
    <div class="hdr">
        <h1>RAPOR</h1>
        <h2>PENILAIAN SUMATIF TENGAH SEMESTER (PSTS)</h2>
        <h3><?= strtoupper(e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA')) ?></h3>
    </div>

    <!-- INFO SISWA -->
    <table class="info" style="width:100%; border-collapse:collapse; font-size:11pt;">
        <tr>
            <td style="width:150px; padding:4px 0; white-space:nowrap;">Nama Peserta Didik</td>
            <td style="width:14px; padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= e($siswa['nama_lengkap']) ?></td>
            <td style="width:30px;"></td>
            <td style="width:120px; padding:4px 0; white-space:nowrap;">Kelas / Fase</td>
            <td style="width:14px; padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= e($siswa['nama_kelas']) ?>/Fase <?= $fase ?></td>
        </tr>
        <tr>
            <td style="padding:4px 0; white-space:nowrap;">Nomor Induk</td>
            <td style="padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= e($siswa['nis'] ?? '-') ?></td>
            <td></td>
            <td style="padding:4px 0; white-space:nowrap;">Semester</td>
            <td style="padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= e($semester_text) ?></td>
        </tr>
        <tr>
            <td style="padding:4px 0; white-space:nowrap;">NIPDN</td>
            <td style="padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= e($siswa['nisn'] ?? '-') ?></td>
            <td></td>
            <td style="padding:4px 0; white-space:nowrap;">Tahun Ajaran</td>
            <td style="padding:4px 0; text-align:center;">:</td>
            <td style="padding:4px 0; font-weight:bold;"><?= $ta_aktif ? e($ta_aktif['nama']) : '-' ?></td>
        </tr>
    </table>

    <!-- TABEL NILAI -->
    <table class="tbl">
        <thead>
            <!-- Baris 1: Header induk -->
            <tr>
                <th rowspan="2" width="22">No</th>
                <th rowspan="2" width="170" style="text-align:center;">Bidang Studi</th>
                <th colspan="4">Hasil Belajar</th>
                <th rowspan="2" width="65">Kriteria Ketercapaian<br>Tujuan Pembelajaran</th>
            </tr>
            <!-- Baris 2: Sub-header -->
            <tr>
                <th width="60">Sumatif<br>Harian 1</th>
                <th width="60">Sumatif<br>Harian 2</th>
                <th width="50">PSTS</th>
                <th width="65">Rata - rata<br>Kelas</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $no = 1;
        $has_lokal = !empty($lokal);
        $lokal_started = false;
        foreach ($display_rows as $row):
            $is_lokal_row = in_array($row, $lokal);
            if ($is_lokal_row && $has_lokal && !$lokal_started):
                $lokal_started = true;
        ?>
            <tr class="sep">
                <td colspan="7">Muatan Lokal</td>
            </tr>
        <?php endif; ?>
            <tr>
                <td><?= $no++ ?></td>
                <td class="nl"><?= e($row['nama_jabatan']) ?></td>
                <td><?= number_format($row['sumatif_harian_1'], 0) ?></td>
                <td><?= number_format($row['sumatif_harian_2'], 0) ?></td>
                <td><?= number_format($row['psts'], 0) ?></td>
                <td><?= number_format($row['rata_rata_kelas'], 0) ?></td>
                <td><?= number_format($row['kktp'], 0) ?></td>
            </tr>
        <?php endforeach; ?>

            <!-- Jumlah Nilai -->
            <tr class="total">
                <td colspan="2" style="text-align:left; padding-left:6px;">Jumlah Nilai</td>
                <td><?= number_format($totals['sh1'], 0, ',', '.') ?></td>
                <td><?= number_format($totals['sh2'], 0, ',', '.') ?></td>
                <td><?= number_format($totals['psts'], 0, ',', '.') ?></td>
                <td><?= number_format($totals['rata'], 0, ',', '.') ?></td>
                <td><?= number_format($totals['kktp'], 0, ',', '.') ?></td>
            </tr>
            <!-- Nilai Rata-rata -->
            <tr class="total">
                <td colspan="2" style="text-align:left; padding-left:6px;">Nilai Rata - rata</td>
                <td><?= number_format($avgs['sh1'], 2, ',', '.') ?></td>
                <td><?= number_format($avgs['sh2'], 2, ',', '.') ?></td>
                <td><?= number_format($avgs['psts'], 2, ',', '.') ?></td>
                <td><?= number_format($avgs['rata'], 2, ',', '.') ?></td>
                <td><?= number_format($avgs['kktp'], 2, ',', '.') ?></td>
            </tr>
        </tbody>
    </table>

    <!-- CAPAIAN AL-QURAN & KETIDAKHADIRAN -->
    <div class="btm">
        <div>
            <div class="ttl" style="text-align:left; margin-bottom:3px; font-weight:bold; text-decoration:underline;">Capaian Pembelajaran Al-Quran</div>
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="font-weight:bold; white-space:nowrap; width:120px; padding:12px 6px; border:1px solid #000;">Capaian Materi</td>
                    <td style="padding:12px 6px; border:1px solid #000;"><?= e($detail['capaian_materi'] ?? '') ?></td>
                </tr>
                <tr>
                    <td style="font-weight:bold; white-space:nowrap; padding:12px 6px; border:1px solid #000;">Hafalan Terakhir</td>
                    <td style="padding:12px 6px; border:1px solid #000;"><?= e($detail['hafalan_terakhir'] ?? '') ?></td>
                </tr>
            </table>
        </div>
        <div>
            <div class="ttl" style="text-align:left; margin-bottom:3px; font-weight:bold; text-decoration:underline;">Ketidakhadiran</div>
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="width:130px; padding:5px 6px; border:1px solid #000;">Sakit</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['sakit'] ?? 0) > 0 ? ($detail['sakit']) : '-' ?> Hari</td>
                </tr>
                <tr>
                    <td style="padding:5px 6px; border:1px solid #000;">Izin</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['izin'] ?? 0) > 0 ? ($detail['izin']) : '-' ?> Hari</td>
                </tr>
                <tr>
                    <td style="padding:5px 6px; border:1px solid #000; white-space:nowrap;">Tanpa Keterangan</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['tanpa_keterangan'] ?? 0) > 0 ? ($detail['tanpa_keterangan']) : '-' ?> Hari</td>
                </tr>
            </table>
        </div>
    </div>

    <!-- CATATAN WALI KELAS -->
    <div style="margin:6px 0;">
        <div style="font-weight:bold; margin-bottom:3px; text-decoration:underline;">Catatan Wali Kelas</div>
        <div style="border:1px solid #000; padding:6px; min-height:80px; font-size:11pt;"><?= nl2br(e($detail['catatan_walas'] ?? '')) ?></div>
    </div>

    <!-- TANDA TANGAN -->
    <div style="margin-top:0.3cm;"></div>
    <div class="sig">
        <div class="sig-cols">
            <div></div>
            <div class="sig-col" style="text-align:center; margin-left:3cm;"><?= e($kota) ?>, <?= $tgl ?></div>
        </div>
        <div class="sig-cols" style="margin-top:4px;">
            <div class="sig-col">
                <div class="label">Orang Tua / Wali Murid</div>
                <div style="height:50px;"></div>
                <div class="name">( . . . . . . . . . . . . . . . . . . . . . )</div>
            </div>
            <div class="sig-col" style="margin-left:3cm;">
                <div class="label">Wali Kelas</div>
                <div style="height:50px;"></div>
                <div class="name"><?= e($wali['nama_lengkap'] ?? '-') ?></div>
                <div class="nik">NIK : <?= e($wali['nip'] ?? '-') ?></div>
            </div>
        </div>
    </div>

    <!-- KEPALA SEKOLAH -->
    <div class="sig-ketua">
        <div style="margin-bottom:15px;">
            <div style="font-weight:bold;">Mengetahui,</div>
            <div style="font-weight:bold;">Kepala <?= e($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?></div>
        </div>
        <div class="name" style="margin-top:1.2cm;"><?= e($sekolah['kepala_sekolah'] ?? '-') ?></div>
        <div class="nik">NIK : <?= e($sekolah['nip_kepsek'] ?? '-') ?></div>
    </div>

</div><!-- /page -->
</body>
</html>
