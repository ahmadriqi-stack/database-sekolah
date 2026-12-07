<?php
$page_title = 'Cover Rapor PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';
ensure_psts_tables($conn);

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Filter kelas
$kelas_id = intval($_GET['kelas'] ?? 0);
if (get_user_role() !== 'admin' && $kelas_id && !is_wali_kelas($conn, $kelas_id)) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}

// Rombel list
$rombels = get_user_role() === 'admin'
    ? $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas")
    : $conn->query("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=" . intval(get_current_guru_id()) . " ORDER BY tingkat, nama_kelas");

// Data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$kota = $sekolah['kota'] ?? 'Bekasi';
$alamat = $sekolah['alamat'] ?? '';
$kepala_sekolah = $sekolah['kepala_sekolah'] ?? '-';
$nip_kepsek = $sekolah['nip_kepsek'] ?? '-';

// Logo
$logoPath = __DIR__ . '/../../' . ($sekolah['logo'] ?? 'LOGO.png');
if (!file_exists($logoPath)) $logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));

// Semester & tahun
$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$semester_romawi = ($semester === 'Ganjil') ? 'I (Ganjil)' : 'II (Genap)';
$faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];

// Siswa list
$siswa_list = [];
if ($kelas_id) {
    $stmt = $conn->prepare("SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.rombel_id=? AND s.status='aktif' ORDER BY s.nama_lengkap");
    $stmt->bind_param("i", $kelas_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $siswa_list[] = $row;
    $stmt->close();
}

// Ambil data PSTS per siswa
$siswa_psts = [];
$all_jabatan = $conn->query("SELECT id, nama_jabatan, kode, jenis, tingkat FROM jabatan ORDER BY urutan ASC, kode ASC")->fetch_all(MYSQLI_ASSOC);
$ta_id = $ta_aktif['id'] ?? 0;

foreach ($siswa_list as $s) {
    $sid = $s['id'];
    $siswa_tingkat = intval($s['tingkat']);

    // Ambil data psts yang sudah ada
    $existing = [];
    $pq = fetch_all($conn, "SELECT p.*, j.nama_jabatan, j.kode, j.jenis FROM psts p JOIN jabatan j ON p.jabatan_id=j.id WHERE p.siswa_id=? AND p.tahun_ajaran_id=?", [$sid, $ta_id], "ii");
    foreach ($pq as $row) { $existing[$row['jabatan_id']] = $row; }

    $nasional = [];
    $lokal = [];
    $totals = ['sh1'=>0,'sh2'=>0,'psts'=>0,'rata'=>0,'kktp'=>0];
    $cnt = 0;

    foreach ($all_jabatan as $j) {
        $j_tingkat = $j['tingkat'] ?? 0;
        if ($j_tingkat > 0) {
            if ($j_tingkat == 89 && ($siswa_tingkat == 8 || $siswa_tingkat == 9)) {
                // ok
            } elseif ($j_tingkat != $siswa_tingkat) {
                continue;
            }
        }

        $row = $existing[$j['id']] ?? null;
        if (!$row) {
            $row = [
                'jabatan_id' => $j['id'], 'nama_jabatan' => $j['nama_jabatan'], 'kode' => $j['kode'], 'jenis' => $j['jenis'],
                'sumatif_harian_1' => 0, 'sumatif_harian_2' => 0, 'psts' => 0, 'rata_rata_kelas' => 0, 'kktp' => 0,
            ];
        }

        if (($row['jenis'] ?? $j['jenis']) === 'mulok') { $lokal[] = $row; } else { $nasional[] = $row; }
        $totals['sh1'] += $row['sumatif_harian_1'];
        $totals['sh2'] += $row['sumatif_harian_2'];
        $totals['psts'] += $row['psts'];
        $totals['rata'] += $row['rata_rata_kelas'];
        $totals['kktp'] += $row['kktp'];
        $cnt++;
    }

    $avgs = [];
    foreach ($totals as $k=>$v) { $avgs[$k] = $cnt > 0 ? $v/$cnt : 0; }

    $display_rows = array_merge($nasional, $lokal);

    // Detail PSTS (Quran, attendance)
    $detail = fetch_one($conn, "SELECT * FROM psts_detail WHERE siswa_id=? AND tahun_ajaran_id=? LIMIT 1", [$sid, $ta_id], "ii");

    // Wali kelas
    $rb_id = $s['rombel_id'];
    $wk_stmt = $conn->prepare("SELECT g.nama_lengkap, g.nip FROM guru g JOIN rombel r ON r.wali_kelas_id=g.id WHERE r.id=?");
    $wk_stmt->bind_param("i", $rb_id);
    $wk_stmt->execute();
    $wk = $wk_stmt->get_result()->fetch_assoc();
    $wk_stmt->close();
    $wali_nama = $wk['nama_lengkap'] ?? '-';
    $wali_nip = $wk['nip'] ?? '-';

    $siswa_psts[$sid] = [
        'siswa' => $s,
        'nasional' => $nasional,
        'lokal' => $lokal,
        'display_rows' => $display_rows,
        'totals' => $totals,
        'avgs' => $avgs,
        'cnt' => $cnt,
        'detail' => $detail,
        'wali_nama' => $wali_nama,
        'wali_nip' => $wali_nip,
        'fase' => $faseMap[$siswa_tingkat] ?? 'D',
    ];
}

$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tanggal_rapor = date('d ') . $bulanIndo[(int)date('m')] . ' ' . date('Y');
$has_lokal = !empty($lokal);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cover Rapor PSTS — <?= e($nama_sekolah) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= base_url('/assets/css/app.css') ?>" rel="stylesheet">
<style>
/* ── Screen UI ── */
.psts-cover-hero {
    background:linear-gradient(135deg,#7c3aed 0%,#a855f7 40%,#c084fc 100%);
    border-radius:20px; padding:1.5rem 2rem; color:#fff; position:relative; overflow:hidden;
    margin-bottom:1.2rem; box-shadow:0 8px 32px rgba(124,58,237,0.35);
}
.psts-cover-hero::before { content:''; position:absolute; top:-80px; right:-60px; width:260px; height:260px; background:radial-gradient(circle,rgba(255,255,255,0.1) 0%,transparent 70%); border-radius:50%; }
.psts-cover-hero h4 { font-size:1.25rem; font-weight:800; margin-bottom:0.15rem; position:relative; z-index:1; }
.psts-cover-hero p { font-size:0.8rem; opacity:0.85; margin-bottom:0; position:relative; z-index:1; }
.hero-badge { background:rgba(255,255,255,0.15); padding:0.35em 0.9em; border-radius:10px; font-size:0.75rem; font-weight:600; backdrop-filter:blur(8px); border:1px solid rgba(255,255,255,0.18); }

/* ── Print Styles ── */
@page { size: A4; margin: 12mm 15mm; }
@media print {
    .no-print { display:none !important; }
    body { background:none; margin:0; padding:0; }
    .rapor-page { page-break-after:always; border:none; box-shadow:none; margin:0; padding:0; max-width:100%; border-radius:0; }
    .rapor-page:last-child { page-break-after:avoid; }
    .cover-page { page-break-after:always; }
}

/* ── Cover Page ── */
.cover-page {
    max-width:800px; margin:0 auto 30px; background:#fff;
    padding:40px; border:1px solid #e5e7eb;
    border-radius:8px; box-shadow:0 2px 12px rgba(0,0,0,0.08);
    font-family:'Times New Roman',Times,serif;
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    min-height:900px; text-align:center; position:relative;
}
.cover-border {
    position:absolute; top:12px; left:12px; right:12px; bottom:12px;
    border:3px double #7c3aed; border-radius:4px; pointer-events:none;
}
.cover-logo { width:100px; height:100px; object-fit:contain; margin-bottom:15px; }
.cover-school-name {
    font-size:18pt; font-weight:800; text-transform:uppercase; letter-spacing:2px;
    color:#7c3aed; margin-bottom:5px;
}
.cover-school-sub {
    font-size:11pt; color:#555; margin-bottom:30px; font-style:italic;
}
.cover-title {
    font-size:22pt; font-weight:900; text-transform:uppercase; letter-spacing:3px;
    color:#1a1a1a; margin-bottom:8px; line-height:1.3;
}
.cover-subtitle {
    font-size:14pt; font-weight:700; color:#7c3aed; text-transform:uppercase;
    letter-spacing:1px; margin-bottom:30px;
}
.cover-divider {
    width:200px; height:3px; background:linear-gradient(90deg,transparent,#7c3aed,transparent);
    margin:20px auto;
}
.cover-info-table {
    width:70%; margin:0 auto 30px; font-size:12pt;
}
.cover-info-table td { padding:6px 8px; border:none; }
.cover-info-table td:first-child { text-align:right; width:40%; color:#555; font-weight:600; }
.cover-info-table td:nth-child(2) { text-align:center; width:5%; }
.cover-info-table td:last-child { text-align:left; font-weight:700; }
.cover-decorative {
    position:absolute; bottom:40px; left:50%; transform:translateX(-50%);
    font-size:9pt; color:#9ca3af; font-style:italic; text-align:center; width:80%;
}

/* ── Rapor Page (per siswa) ── */
.rapor-page {
    max-width:800px; margin:0 auto 30px; background:#fff;
    padding:30px; border:1px solid #e5e7eb;
    border-radius:8px; box-shadow:0 2px 12px rgba(0,0,0,0.08);
    font-family:'Times New Roman',Times,serif;
}
.rapor-header { text-align:center; border-bottom:3px double #000; padding-bottom:10px; margin-bottom:12px; }
.rapor-header img { width:60px; height:60px; object-fit:contain; margin-bottom:5px; }
.rapor-header h3 { margin:0; font-size:13pt; font-weight:800; text-transform:uppercase; }
.rapor-header h4 { margin:2px 0 0; font-size:11pt; font-weight:700; text-transform:uppercase; }
.identity-table { width:100%; margin-bottom:10px; font-size:10pt; border-collapse:collapse; }
.identity-table td { padding:1.5px 4px; vertical-align:top; }
.section-header {
    background:linear-gradient(180deg,#e5e7eb,#d1d5db);
    font-weight:700; text-transform:uppercase; font-size:9.5pt;
    padding:4px 8px; border:1px solid #9ca3af; border-bottom:none;
    margin-top:10px; letter-spacing:0.5px;
}
table.data-table { width:100%; border-collapse:collapse; font-size:9.5pt; margin-bottom:8px; }
table.data-table th, table.data-table td { border:1px solid #9ca3af; padding:4px 6px; vertical-align:top; }
table.data-table th { background:linear-gradient(180deg,#f3f4f6,#e5e7eb); text-align:center; font-weight:700; font-size:9pt; }
.box-container { border:1px solid #9ca3af; padding:8px; min-height:40px; font-size:9.5pt; margin-bottom:8px; }
.signature-table { width:100%; margin-top:12px; font-size:10pt; border-collapse:collapse; }
.signature-table td { text-align:center; vertical-align:top; padding:2px; }
.space-signature { height:45px; }
.text-center { text-align:center; }
.font-bold { font-weight:700; }
.rapor-footer { text-align:center; font-size:8.5pt; color:#555; border-top:1px solid #ccc; padding-top:4px; margin-top:8px; font-style:italic; }
</style>
</head>
<body>

<!-- ═══ NO-PRINT UI ═══ -->
<div class="no-print" style="max-width:900px; margin:0 auto; padding:15px;">
    <div class="psts-cover-hero">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4><i class="bi bi-journal-richtext me-2"></i>Cover Rapor PSTS</h4>
                <p>Sampul & Cetak Massal Penilaian Sumatif Tengah Semester</p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($ta_aktif): ?>
                    <span class="hero-badge"><i class="bi bi-calendar3 me-1"></i><?= e($ta_aktif['nama']) ?> — <?= e($ta_aktif['semester']) ?></span>
                <?php endif; ?>
                <a href="<?= base_url('/pages/psts/index.php') ?>" class="hero-badge" style="text-decoration:none; color:#fff;">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
            </div>
        </div>
    </div>

    <!-- Filter -->
    <div class="card mb-3" style="border-radius:14px; box-shadow:0 1px 8px rgba(0,0,0,0.04); border:1px solid #f1f5f9;">
        <div class="card-body py-2">
            <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
                <div style="flex:1; min-width:200px;">
                    <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Pilih Kelas</label>
                    <select name="kelas" class="form-select form-select-sm">
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>" <?= $kelas_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Tampilkan</button>
                <?php if ($kelas_id && !empty($siswa_list)): ?>
                    <button type="button" onclick="window.print()" class="btn btn-success btn-sm"><i class="bi bi-printer me-1"></i> Cetak Semua</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($kelas_id && empty($siswa_list)): ?>
        <div class="text-center text-muted py-5">
            <i class="bi bi-people" style="font-size:2.5rem; display:block; margin-bottom:0.5rem; opacity:0.3;"></i>
            Tidak ada siswa aktif di kelas ini
        </div>
    <?php elseif (!$kelas_id): ?>
        <div class="text-center text-muted py-5">
            <i class="bi bi-arrow-up-circle" style="font-size:2.5rem; display:block; margin-bottom:0.5rem; opacity:0.3;"></i>
            Pilih <strong>Kelas</strong> terlebih dahulu untuk mencetak cover & rapor PSTS
        </div>
    <?php endif; ?>
</div>

<?php if ($kelas_id && !empty($siswa_list)): ?>
<!-- ═══ COVER PAGE ═══ -->
<div class="cover-page">
    <div class="cover-border"></div>
    <?php if ($logoBase64): ?>
        <img src="<?= $logoBase64 ?>" alt="Logo" class="cover-logo">
    <?php endif; ?>
    <div class="cover-school-name"><?= e($nama_sekolah) ?></div>
    <div class="cover-school-sub"><?= e($alamat) ?><?= !empty($kota) ? ' — ' . e($kota) : '' ?></div>

    <div class="cover-divider"></div>

    <div class="cover-title">LAPORAN HASIL BELAJAR</div>
    <div class="cover-subtitle">Penilaian Sumatif Tengah Semester (PSTS)</div>

    <div class="cover-divider"></div>

    <table class="cover-info-table">
        <tr>
            <td>Kelas</td><td>:</td>
            <td><?= e($siswa_list[0]['nama_kelas'] ?? '-') ?></td>
        </tr>
        <tr>
            <td>Fase</td><td>:</td>
            <td><?= e($faseMap[$siswa_list[0]['tingkat']] ?? 'D') ?></td>
        </tr>
        <tr>
            <td>Semester</td><td>:</td>
            <td><?= e($semester_romawi) ?></td>
        </tr>
        <tr>
            <td>Tahun Ajaran</td><td>:</td>
            <td><?= e($tahun_nama) ?></td>
        </tr>
        <tr>
            <td>Jumlah Siswa</td><td>:</td>
            <td><?= count($siswa_list) ?> Orang</td>
        </tr>
    </table>

    <div class="cover-decorative">
        <?= e($kota) ?>, <?= e($tanggal_rapor) ?><br>
        Kepala <?= e($nama_sekolah) ?>
        <br><br><br>
        <strong><u><?= e($kepala_sekolah) ?></u></strong><br>
        NIP. <?= e($nip_kepsek) ?>
    </div>
</div>

<!-- ═══ RAPOR PAGES (per siswa) ═══ -->
<?php foreach ($siswa_psts as $sid => $data):
    $s = $data['siswa'];
    $fase = $data['fase'];
    $display_rows = $data['display_rows'];
    $totals = $data['totals'];
    $avgs = $data['avgs'];
    $cnt = $data['cnt'];
    $detail = $data['detail'];
    $wali_nama = $data['wali_nama'];
    $wali_nip = $data['wali_nip'];
    $nasional = $data['nasional'];
    $lokal = $data['lokal'];
    $has_lokal_siswa = !empty($lokal);
?>
<div class="rapor-page">
    <!-- Header -->
    <div class="rapor-header">
        <?php if ($logoBase64): ?>
            <img src="<?= $logoBase64 ?>" alt="Logo">
        <?php endif; ?>
        <h3>RAPOR</h3>
        <h4>PENILAIAN SUMATIF TENGAH SEMESTER (PSTS)</h4>
        <h4><?= strtoupper(e($nama_sekolah)) ?></h4>
    </div>

    <!-- Info Siswa -->
    <table class="identity-table">
        <tr>
            <td style="width:140px; color:#555;">Nama Peserta Didik</td>
            <td style="width:2%;">:</td>
            <td style="width:42%; font-weight:700;"><?= e($s['nama_lengkap']) ?></td>
            <td style="width:14%; color:#555;">Kelas / Fase</td>
            <td style="width:2%;">:</td>
            <td style="width:23%;"><strong><?= e($s['nama_kelas']) ?> / Fase <?= $fase ?></strong></td>
        </tr>
        <tr>
            <td style="color:#555;">Nomor Induk</td>
            <td>:</td>
            <td><?= e($s['nis'] ?? '-') ?></td>
            <td style="color:#555;">Semester</td>
            <td>:</td>
            <td><strong><?= e($semester_romawi) ?></strong></td>
        </tr>
        <tr>
            <td style="color:#555;">NIPDN</td>
            <td>:</td>
            <td><?= e($s['nisn'] ?? '-') ?></td>
            <td style="color:#555;">Tahun Ajaran</td>
            <td>:</td>
            <td><strong><?= e($tahun_nama) ?></strong></td>
        </tr>
    </table>

    <!-- Tabel Nilai -->
    <table class="data-table">
        <thead>
            <tr>
                <th rowspan="2" width="22">No</th>
                <th rowspan="2" width="170" style="text-align:center;">Bidang Studi</th>
                <th colspan="4">Hasil Belajar</th>
                <th rowspan="2" width="65">KKTP</th>
            </tr>
            <tr>
                <th width="60">SH 1</th>
                <th width="60">SH 2</th>
                <th width="50">PSTS</th>
                <th width="65">Rata-rata<br>Kelas</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $no = 1;
        $lokal_started = false;
        foreach ($display_rows as $row):
            $is_lokal_row = in_array($row, $lokal);
            if ($is_lokal_row && $has_lokal_siswa && !$lokal_started):
                $lokal_started = true;
        ?>
            <tr style="background:#f3f4f6;"><td colspan="7" class="font-bold" style="text-align:left; padding-left:6px;">Muatan Lokal</td></tr>
        <?php endif; ?>
            <tr>
                <td class="text-center"><?= $no++ ?></td>
                <td style="text-align:left; padding-left:6px; white-space:nowrap;"><?= e($row['nama_jabatan']) ?></td>
                <td class="text-center"><?= number_format($row['sumatif_harian_1'], 0) ?></td>
                <td class="text-center"><?= number_format($row['sumatif_harian_2'], 0) ?></td>
                <td class="text-center"><?= number_format($row['psts'], 0) ?></td>
                <td class="text-center"><?= number_format($row['rata_rata_kelas'], 0) ?></td>
                <td class="text-center"><?= number_format($row['kktp'], 0) ?></td>
            </tr>
        <?php endforeach; ?>
            <tr style="background:#f5f5f5; font-weight:700;">
                <td colspan="2" style="text-align:left; padding-left:6px;">Jumlah Nilai</td>
                <td class="text-center"><?= number_format($totals['sh1'], 0, ',', '.') ?></td>
                <td class="text-center"><?= number_format($totals['sh2'], 0, ',', '.') ?></td>
                <td class="text-center"><?= number_format($totals['psts'], 0, ',', '.') ?></td>
                <td class="text-center"><?= number_format($totals['rata'], 0, ',', '.') ?></td>
                <td class="text-center"><?= number_format($totals['kktp'], 0, ',', '.') ?></td>
            </tr>
            <tr style="background:#f5f5f5; font-weight:700;">
                <td colspan="2" style="text-align:left; padding-left:6px;">Nilai Rata-rata</td>
                <td class="text-center"><?= number_format($avgs['sh1'], 2, ',', '.') ?></td>
                <td class="text-center"><?= number_format($avgs['sh2'], 2, ',', '.') ?></td>
                <td class="text-center"><?= number_format($avgs['psts'], 2, ',', '.') ?></td>
                <td class="text-center"><?= number_format($avgs['rata'], 2, ',', '.') ?></td>
                <td class="text-center"><?= number_format($avgs['kktp'], 2, ',', '.') ?></td>
            </tr>
        </tbody>
    </table>

    <!-- Capaian Al-Quran & Ketidakhadiran -->
    <div style="display:grid; grid-template-columns:1.4fr 1fr; gap:12px; margin:10px 0; font-size:10pt;">
        <div>
            <div style="font-weight:bold; text-decoration:underline; margin-bottom:3px;">Capaian Pembelajaran Al-Quran</div>
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="font-weight:bold; white-space:nowrap; width:120px; padding:10px 6px; border:1px solid #000;">Capaian Materi</td>
                    <td style="padding:10px 6px; border:1px solid #000;"><?= e($detail['capaian_materi'] ?? '') ?></td>
                </tr>
                <tr>
                    <td style="font-weight:bold; white-space:nowrap; padding:10px 6px; border:1px solid #000;">Hafalan Terakhir</td>
                    <td style="padding:10px 6px; border:1px solid #000;"><?= e($detail['hafalan_terakhir'] ?? '') ?></td>
                </tr>
            </table>
        </div>
        <div>
            <div style="font-weight:bold; text-decoration:underline; margin-bottom:3px;">Ketidakhadiran</div>
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="width:130px; padding:5px 6px; border:1px solid #000;">Sakit</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['sakit'] ?? 0) > 0 ? $detail['sakit'] : '-' ?> Hari</td>
                </tr>
                <tr>
                    <td style="padding:5px 6px; border:1px solid #000;">Izin</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['izin'] ?? 0) > 0 ? $detail['izin'] : '-' ?> Hari</td>
                </tr>
                <tr>
                    <td style="padding:5px 6px; border:1px solid #000; white-space:nowrap;">Tanpa Keterangan</td>
                    <td style="padding:5px 6px; border:1px solid #000; text-align:center;"><?= ($detail['tanpa_keterangan'] ?? 0) > 0 ? $detail['tanpa_keterangan'] : '-' ?> Hari</td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Catatan Wali Kelas -->
    <div style="margin:8px 0;">
        <div style="font-weight:bold; margin-bottom:3px; text-decoration:underline;">Catatan Wali Kelas</div>
        <div style="border:1px solid #000; padding:6px; min-height:60px; font-size:10pt;"><?= nl2br(e($detail['catatan_walas'] ?? '')) ?></div>
    </div>

    <!-- Tanda Tangan -->
    <div style="margin-top:10px;"></div>
    <table class="signature-table">
        <tr>
            <td style="width:33%;"></td>
            <td style="width:34%;"></td>
            <td style="width:33%; text-align:left; padding-left:20px;"><?= e($kota) ?>, <?= e($tanggal_rapor) ?></td>
        </tr>
        <tr>
            <td>Orang Tua / Wali Murid</td>
            <td></td>
            <td style="padding-left:20px;">Wali Kelas</td>
        </tr>
        <tr class="space-signature"><td></td><td></td><td></td></tr>
        <tr>
            <td class="font-bold">(...........................................)</td>
            <td></td>
            <td class="font-bold" style="padding-left:20px;"><u><?= e($wali_nama) ?></u></td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td style="font-size:9pt; padding-left:20px;">NIK. <?= e($wali_nip) ?></td>
        </tr>
    </table>

    <!-- Kepala Sekolah -->
    <div style="margin-top:15px; text-align:center;">
        <div style="font-weight:bold;">Mengetahui,</div>
        <div style="font-weight:bold;">Kepala <?= e($nama_sekolah) ?></div>
        <div style="height:50px;"></div>
        <div class="font-bold" style="text-decoration:underline;"><?= e($kepala_sekolah) ?></div>
        <div style="font-size:9pt;">NIP. <?= e($nip_kepsek) ?></div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
