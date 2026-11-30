<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Ambil semua surat tugas
$all_surat = $conn->query("SELECT * FROM surat WHERE jenis='surat_tugas' ORDER BY tanggal_surat DESC, id DESC")->fetch_all(MYSQLI_ASSOC);

// Ambil data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$kota = $sekolah['kota'] ?? 'Bekasi';

// Konversi bulan ke Indonesia
$bulan_indo = [
    'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret',
    'April' => 'April', 'May' => 'Mei', 'June' => 'Juni',
    'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September',
    'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'
];

// Fungsi tanggal Hijriah via API
function get_hijri_date_all($date, &$session_cache) {
    $nama_bulan = [
        1 => 'Muharram', 2 => 'Shafar', 3 => 'Rabiul Awal', 4 => 'Rabiul Akhir',
        5 => 'Jumadil Awal', 6 => 'Jumadil Akhir', 7 => 'Rajab', 8 => 'Sya\'ban',
        9 => 'Ramadhan', 10 => 'Syawal', 11 => 'Zulqo\'dah', 12 => 'Zulhijjah'
    ];
    $dt = new DateTime($date, new DateTimeZone('Asia/Jakarta'));
    $day = $dt->format('d');
    $month = $dt->format('m');
    $year = $dt->format('Y');
    $cache_key = "hijri_" . $date;
    if (isset($session_cache[$cache_key])) return $session_cache[$cache_key];
    $api_url = "https://api.aladhan.com/v1/gToH/$day-$month-$year";
    $ctx = stream_context_create(['http' => ['timeout' => 3]]);
    $response = @file_get_contents($api_url, false, $ctx);
    if ($response !== false) {
        $data = json_decode($response, true);
        if ($data['code'] == 200 && isset($data['data']['hijri'])) {
            $h = $data['data']['hijri'];
            $bulan_num = intval($h['month']['number']);
            $hari = intval($h['day']);
            $tahun = intval($h['year']);
            $bulan_nama = $nama_bulan[$bulan_num] ?? 'Muharram';
            $result = "$hari $bulan_nama $tahun H";
            $session_cache[$cache_key] = $result;
            return $result;
        }
    }
    return '';
}

if (session_status() === PHP_SESSION_NONE) session_start();
$hijri_cache = $_SESSION['hijri_cache'] ?? [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Semua Surat Tugas</title>
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 12pt; line-height: 1.6; color: #000;
            background: #e5e7eb;
        }

        /* Toolbar */
        .toolbar {
            position: fixed; top: 0; left: 0; right: 0;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff; padding: 12px 24px;
            display: flex; justify-content: space-between; align-items: center;
            z-index: 1000; box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }
        .toolbar-title { font-weight: 700; font-size: 0.9rem; }
        .toolbar-subtitle { font-size: 0.72rem; color: #94a3b8; }
        .toolbar-right { display: flex; gap: 8px; }
        .btn { padding: 8px 16px; border-radius: 6px; font-size: 0.8rem; font-weight: 600; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s; }
        .btn-back { background: rgba(255,255,255,0.1); color: #fff; }
        .btn-back:hover { background: rgba(255,255,255,0.2); }
        .btn-print { background: #fff; color: #0f172a; }
        .btn-print:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(255,255,255,0.3); }

        /* Paper */
        .paper-wrapper { max-width: 210mm; margin: 70px auto 40px; background: #fff; box-shadow: 0 8px 40px rgba(0,0,0,0.2); }
        .paper {
            padding: 40mm 15mm 10mm 15mm;
            min-height: 297mm; width: 210mm;
            position: relative; page-break-after: always;
        }
        .paper:last-child { page-break-after: auto; }

        .judul-surat { text-align: center; margin: 10px 0 3px; }
        .judul-surat h2 { font-size: 16pt; font-weight: bold; text-transform: uppercase; letter-spacing: 2px; text-decoration: underline; }
        .nomor-surat { text-align: center; margin-bottom: 10px; font-size: 12pt; }
        .isi-surat { margin-bottom: 8px; text-align: justify; }
        .isi-surat p { margin-bottom: 6px; line-height: 1.5; }
        .tabel-guru { width: 100%; border-collapse: collapse; margin: 8px 0; font-size: 11pt; }
        .tabel-guru th, .tabel-guru td { border: 1px solid #000; padding: 6px 10px; }
        .tabel-guru th { background: #f0f0f0; font-weight: bold; text-align: center; }
        .tabel-guru td { vertical-align: middle; }
        .tabel-guru td.no { text-align: center; width: 40px; }
        .tabel-guru td.nama { text-align: left; }
        .tabel-guru td.jabatan { text-align: left; width: 180px; }
        .penutup { margin-top: 5px; text-align: justify; }
        .penutup p { margin-bottom: 4px; line-height: 1.5; }
        .ttd-area { display: flex; justify-content: flex-end; margin-top: 10px; }
        .ttd-block { width: 220px; text-align: left; }
        .ttd-kota-tgl { font-size: 12pt; margin-bottom: 3px; text-align: left; }
        .ttd-kota-tgl .underline { text-decoration: underline; }
        .ttd-jabatan { font-weight: bold; font-size: 12pt; margin-bottom: 5px; text-align: left; }
        .ttd-space { height: 40px; }
        .ttd-nama { font-weight: bold; font-size: 12pt; text-transform: uppercase; text-align: left; }
        .ttd-nip { font-size: 12pt; color: #333; margin-top: 2px; text-align: left; }
        .tembusan { margin-top: 10px; font-size: 11pt; }
        .tembusan-label { font-weight: bold; margin-bottom: 5px; }
        .tembusan-list { margin-left: 20px; }
        .tembusan-list p { margin-bottom: 3px; }

        @media print {
            body { background: #fff; margin: 0; padding: 0; }
            .toolbar { display: none !important; }
            .paper-wrapper { margin: 0; box-shadow: none; max-width: 100%; width: 100%; }
            .paper { padding: 40mm 15mm 10mm 15mm; min-height: 297mm; max-height: 297mm; width: 100%; overflow: hidden; page-break-after: always; page-break-inside: avoid; }
            .paper:last-child { page-break-after: auto; }
            div[style*="page-break-after"] {
                page-break-after: always !important;
                page-break-inside: avoid !important;
                margin: 0 !important;
                box-shadow: none !important;
                max-height: 297mm !important;
                overflow: hidden !important;
            }
            div[style*="page-break-after"]:last-of-type {
                page-break-after: auto !important;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <div class="toolbar-title">Cetak Semua Surat Tugas</div>
            <div class="toolbar-subtitle"><?= count($all_surat) ?> surat tugas</div>
        </div>
        <div class="toolbar-right">
            <a href="<?= base_url('/pages/surat/surat_tugas.php') ?>" class="btn btn-back"><i class="bi bi-arrow-left"></i> Kembali</a>
            <button onclick="window.print()" class="btn btn-print"><i class="bi bi-printer"></i> Cetak Semua</button>
        </div>
    </div>

    <?php foreach ($all_surat as $idx => $surat): ?>
    <?php
        $nomor_surat = $surat['nomor_surat'] ?? '...';
        $tgl = $surat['tanggal_surat'];
        $tgl_surat = date('d', strtotime($tgl));
        $bulan_tgl = $bulan_indo[date('F', strtotime($tgl))] ?? date('F', strtotime($tgl));
        $thn_surat = date('Y', strtotime($tgl));

        // Hijri date
        if (!empty($surat['tanggal_hijriah'])) {
            $hijri_date = $surat['tanggal_hijriah'];
        } else {
            $hijri_date = get_hijri_date_all($tgl, $hijri_cache);
        }

        // Parse penerima
        $daftar_guru = [];
        if (!empty($surat['penerima_data'])) {
            $decoded = json_decode($surat['penerima_data'], true);
            if (is_array($decoded)) $daftar_guru = $decoded;
        }
        if (empty($daftar_guru) && !empty($surat['penerima'])) {
            $daftar_guru = [['nama' => $surat['penerima'], 'jabatan' => 'Guru']];
        }

        $perihal = $surat['perihal'] ?? '';
        $waktu = $surat['waktu'] ?? '';
        $keterangan_tugas = $surat['keterangan_tugas'] ?? '';
    ?>

    <!-- Halaman Surat <?= $idx + 1 ?> -->
    <div style="page-break-after: always; width: 210mm; min-height: 297mm; padding: 40mm 15mm 10mm 15mm; position: relative; background: #fff; margin: 0 auto; box-sizing: border-box;">

            <div class="judul-surat"><h2>SURAT TUGAS</h2></div>
            <div class="nomor-surat">No. <?= e($nomor_surat) ?></div>
            <div class="isi-surat">
                <p>Yang bertanda tangan di bawah ini Kepala <?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?>, <?= e($kota) ?>, memberikan tugas kepada guru yang tercantum berikut ini :</p>
            </div>
            <?php if (!empty($daftar_guru)): ?>
            <table class="tabel-guru">
                <thead><tr><th style="width:40px;">NO</th><th>NAMA GURU</th><th style="width:180px;">JABATAN</th></tr></thead>
                <tbody>
                    <?php foreach ($daftar_guru as $i => $g): ?>
                    <tr>
                        <td class="no"><?= $i + 1 ?></td>
                        <td class="nama"><?= e($g['nama'] ?? $g['nama_lengkap'] ?? '-') ?></td>
                        <td class="jabatan"><?= e($g['jabatan'] ?? $g['mata_kuliah'] ?? 'Guru') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            <div class="isi-surat" style="margin-top: 5px;">
                <?php if (!empty($keterangan_tugas)): ?>
                    <p><?= nl2br(e($keterangan_tugas)) ?></p>
                <?php else: ?>
                    <p>Untuk menjalankan tugas<?php if (!empty($waktu)): ?> di hari <?= e($waktu) ?><?php endif; ?><?php if (!empty($perihal)): ?> pada Kegiatan <?= e($perihal) ?><?php endif; ?>.</p>
                <?php endif; ?>
            </div>
            <div class="penutup"><p>Demikianlah Surat Tugas ini kami buat untuk ditindaklanjuti sesuai kebutuhan.</p></div>
            <div class="ttd-area">
                <div class="ttd-block">
                    <p class="ttd-kota-tgl" style="margin-left:-80px;"><?= e($kota) ?>, <span class="underline"><?= $tgl_surat ?> <?= $bulan_tgl ?> <?= $thn_surat ?> M</span></p>
                    <p class="ttd-kota-tgl" style="margin-top:-2px; margin-left:5px;"><?= $hijri_date ?></p>
                    <p class="ttd-jabatan">Kepala Sekolah,</p>
                    <div class="ttd-space"></div>
                    <p class="ttd-nama"><span style="text-decoration:underline;"><?= e(strtoupper($sekolah['kepala_sekolah'] ?? '...................')) ?></span></p>
                    <?php if (!empty($sekolah['nip_kepsek'])): ?>
                        <p class="ttd-nip">NIK.: <?= e($sekolah['nip_kepsek']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="tembusan">
                <p class="tembusan-label">Tembusan :</p>
                <div class="tembusan-list">
                    <p>1. Direktorat Pendidikan <?= e($sekolah['nama_sekolah'] ?? 'Salsabila Islamic School') ?></p>
                    <p>2. Arsip</p>
                </div>
            </div>

    </div>
    <?php endforeach; ?>

    <?php $_SESSION['hijri_cache'] = $hijri_cache; ?>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <?php if (isset($_GET['print']) && $_GET['print'] == '1'): ?>
    <script>window.onload = function() { setTimeout(function() { window.print(); }, 500); };</script>
    <?php endif; ?>
</body>
</html>
