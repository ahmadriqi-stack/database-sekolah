<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Ambil ID surat dari URL
$id = intval($_GET['id'] ?? 0);

if (!$id) {
    redirect(base_url('/pages/surat/surat_tugas.php'));
}

// Ambil data surat tugas
$stmt = $conn->prepare("SELECT * FROM surat WHERE id=? AND jenis='surat_tugas'");
$stmt->bind_param("i", $id);
$stmt->execute();
$surat = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$surat) {
    redirect(base_url('/pages/surat/surat_tugas.php'));
}

// Ambil data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

// Format tanggal surat
$tgl_surat = date('d', strtotime($surat['tanggal_surat']));
$bln_surat = date('F', strtotime($surat['tanggal_surat']));
$thn_surat = date('Y', strtotime($surat['tanggal_surat']));

// Konversi bulan ke Indonesia
$bulan_indo = [
    'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret',
    'April' => 'April', 'May' => 'Mei', 'June' => 'Juni',
    'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September',
    'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'
];
$bulan_tgl = $bulan_indo[$bln_surat] ?? $bln_surat;

// Ambil data penerima (guru)
$penerima_data = null;
if (!empty($surat['penerima'])) {
    $stmt_p = $conn->prepare("SELECT * FROM guru WHERE nama_lengkap=? LIMIT 1");
    $stmt_p->bind_param("s", $surat['penerima']);
    $stmt_p->execute();
    $penerima_data = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();
}

// Parse penerima_data (JSON untuk multiple guru)
$daftar_guru = [];
if (!empty($surat['penerima_data'])) {
    $decoded = json_decode($surat['penerima_data'], true);
    if (is_array($decoded)) {
        $daftar_guru = $decoded;
    }
}

// Jika tidak ada penerima_data JSON, buat dari penerima tunggal
if (empty($daftar_guru) && !empty($surat['penerima'])) {
    $jabatan = '';
    if (!empty($penerima_data['mata_kuliah'])) {
        $jabatan = $penerima_data['mata_kuliah'];
    } elseif (!empty($penerima_data['nama_lengkap'])) {
        $jabatan = 'Guru';
    }
    $daftar_guru = [
        ['nama' => $surat['penerima'], 'jabatan' => $jabatan ?: 'Guru']
    ];
}

// Fallback: jika masih kosong, ambil semua guru aktif
if (empty($daftar_guru)) {
    $all_guru = $conn->query("SELECT nama_lengkap, mata_kuliah FROM guru WHERE status='aktif' ORDER BY nama_lengkap")->fetch_all(MYSQLI_ASSOC);
    foreach ($all_guru as $g) {
        $daftar_guru[] = [
            'nama' => $g['nama_lengkap'],
            'jabatan' => $g['mata_kuliah'] ?: 'Guru'
        ];
    }
}

// Format nomor surat
$nomor_surat = $surat['nomor_surat'] ?? '...';

// Keterangan / deskripsi tugas
$keterangan = $surat['keterangan'] ?? '';
if (empty($keterangan) && !empty($surat['perihal'])) {
    $keterangan = $surat['perihal'];
}

// Format tanggal Hijriah via API Aladhan (dengan fallback ke cache lokal)
function get_hijri_date($date) {
    $nama_bulan = [
        1 => 'Muharram', 2 => 'Shafar', 3 => 'Rabiul Awal', 4 => 'Rabiul Akhir',
        5 => 'Jumadil Awal', 6 => 'Jumadil Akhir', 7 => 'Rajab', 8 => 'Sya\'ban',
        9 => 'Ramadhan', 10 => 'Syawal', 11 => 'Zulqo\'dah', 12 => 'Zulhijjah'
    ];

    $dt = new DateTime($date, new DateTimeZone('Asia/Jakarta'));
    $day = $dt->format('d');
    $month = $dt->format('m');
    $year = $dt->format('Y');

    // Coba via API Aladhan
    $cache_key = "hijri_" . $date;
    $cached = null;

    // Cek session cache dulu
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($_SESSION[$cache_key])) {
        $cached = $_SESSION[$cache_key];
    } else {
        // Coba API (timeout 3 detik)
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
                $cached = "$hari $bulan_nama $tahun H";
                $_SESSION[$cache_key] = $cached;
            }
        }
    }

    if ($cached) return $cached;

    // Fallback: Algoritma statistik (akurat untuk rentang 2000-2030)
    $jdn = $day + floor((153 * ($month > 2 ? $month - 3 : $month + 9) + 2) / 5)
         + 365 * ($year + ($month > 2 ? 4800 : 4799))
         + floor($year / 4) - floor($year / 100) + floor($year / 400) - 32045;

    $l = $jdn - 1948440 + 10632;
    $n = floor(($l - 1) / 10631);
    $l = $l - 10631 * $n + 354;
    $j = floor((10985 - $l) / 5316) * floor((50 * $l) / 17719)
       + floor($l / 5670) * floor((43 * $l) / 15238);
    $l = $l - floor((30 - $j) / 15) * floor((17719 * $j) / 50)
       - floor($j / 16) * floor((15238 * $j) / 43) + 29;
    $m = floor(($l * 12 + 10) / 303);
    $d = $l - floor(303 * $m / 10) + 1;
    $y = $n * 30 + $j - 30;

    $bulan_nama = $nama_bulan[$m] ?? 'Muharram';
    return "$d $bulan_nama $y H";
}

// Prioritas: manual dari form > API Aladhan > fallback algoritma
$hijri_date = !empty($surat['tanggal_hijriah']) ? $surat['tanggal_hijriah'] : get_hijri_date($surat['tanggal_surat']);

// Logo path
$logo_path = '';
if (!empty($sekolah['logo']) && file_exists(dirname(__DIR__, 2) . '/' . $sekolah['logo'])) {
    $logo_path = base_url('/' . $sekolah['logo']);
}

// Nama kota
$kota = $sekolah['kota'] ?? 'Bekasi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Tugas - <?= e($nomor_surat) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 12pt;
            line-height: 1.6;
            color: #000;
            background: #e5e7eb;
        }

        /* ==================== TOOLBAR ==================== */
        .toolbar {
            position: fixed; top: 0; left: 0; right: 0;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff; padding: 12px 24px;
            display: flex; justify-content: space-between; align-items: center;
            z-index: 1000; box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }
        .toolbar-left { display: flex; align-items: center; gap: 12px; }
        .toolbar-icon {
            width: 36px; height: 36px; border-radius: 8px;
            background: linear-gradient(135deg, #059669, #10b981);
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }
        .toolbar-title { font-weight: 700; font-size: 0.9rem; }
        .toolbar-subtitle { font-size: 0.72rem; color: #94a3b8; }
        .toolbar-right { display: flex; gap: 8px; }
        .btn-toolbar {
            padding: 8px 16px; border-radius: 6px; font-size: 0.8rem;
            font-weight: 600; border: none; cursor: pointer;
            transition: all 0.2s ease; display: flex; align-items: center; gap: 6px;
            text-decoration: none;
        }
        .btn-back { background: rgba(255,255,255,0.1); color: #fff; }
        .btn-back:hover { background: rgba(255,255,255,0.2); }
        .btn-print { background: #fff; color: #0f172a; }
        .btn-print:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(255,255,255,0.3); }

        /* ==================== PAPER ==================== */
        .paper-wrapper {
            max-width: 210mm; margin: 70px auto 40px;
            background: #fff;
            box-shadow: 0 8px 40px rgba(0,0,0,0.2);
        }
        .paper {
            padding: 40mm 15mm 10mm 15mm;
            min-height: 297mm;
            width: 210mm;
            position: relative;
        }


        /* ==================== JUDUL SURAT ==================== */
        .judul-surat {
            text-align: center; margin: 10px 0 3px;
        }
        .judul-surat h2 {
            font-size: 16pt; font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 2px;
            text-decoration: underline;
        }

        /* ==================== NOMOR SURAT ==================== */
        .nomor-surat {
            text-align: center; margin-bottom: 10px;
            font-size: 12pt;
        }

        /* ==================== ISI SURAT ==================== */
        .isi-surat { margin-bottom: 8px; text-align: justify; }
        .isi-surat p {
            margin-bottom: 6px;
            text-indent: 0;
            line-height: 1.5;
        }

        /* ==================== TABEL GURU ==================== */
        .tabel-guru {
            width: 100%; border-collapse: collapse;
            margin: 8px 0; font-size: 11pt;
        }
        .tabel-guru th, .tabel-guru td {
            border: 1px solid #000; padding: 6px 10px;
        }
        .tabel-guru th {
            background: #f0f0f0;
            font-weight: bold; text-align: center;
            font-size: 11pt;
        }
        .tabel-guru td {
            vertical-align: middle;
        }
        .tabel-guru td.no {
            text-align: center; width: 40px;
        }
        .tabel-guru td.nama {
            text-align: left;
        }
        .tabel-guru td.jabatan {
            text-align: left; width: 180px;
        }

        /* ==================== PENUTUP ==================== */
        .penutup {
            margin-top: 5px; text-align: justify;
        }
        .penutup p { margin-bottom: 4px; line-height: 1.5; }

        /* ==================== TANDA TANGAN ==================== */
        .ttd-area {
            display: flex; justify-content: flex-end;
            margin-top: 10px;
        }
        .ttd-block {
            width: 220px; text-align: left;
        }
        .ttd-kota-tgl {
            font-size: 12pt; margin-bottom: 3px; text-align: left;
        }
        .ttd-kota-tgl .underline {
            text-decoration: underline;
        }
        .ttd-jabatan {
            font-weight: bold; font-size: 12pt;
            margin-bottom: 5px; text-align: left;
        }
        .ttd-space { height: 60px; }
        .ttd-nama {
            font-weight: bold; font-size: 12pt;
            text-transform: uppercase; text-align: left;
        }
        .ttd-nip {
            font-size: 12pt; color: #333; margin-top: 2px; text-align: left;
        }

        /* ==================== TEMBUSAN ==================== */
        .tembusan {
            margin-top: 10px; font-size: 11pt;
        }
        .tembusan-label {
            font-weight: bold; margin-bottom: 5px;
        }
        .tembusan-list {
            margin-left: 20px;
        }
        .tembusan-list p {
            margin-bottom: 3px;
        }


        /* ==================== PRINT ==================== */
        @media print {
            body { background: #fff; margin: 0; padding: 0; }
            .toolbar { display: none !important; }
            .paper-wrapper {
                margin: 0; box-shadow: none;
                max-width: 100%; width: 100%;
            }
            .paper {
                padding: 40mm 15mm 10mm 15mm;
                min-height: 297mm;
                max-height: 297mm;
                width: 100%;
                overflow: hidden;
            }
            .judul-surat { margin: 10px 0 3px; }
            .nomor-surat { margin-bottom: 10px; }
            .isi-surat p { margin-bottom: 6px; }
            .tabel-guru { margin: 8px 0; }
            .penutup { margin-top: 5px; }
            .ttd-area { margin-top: 10px; }
            .tembusan { margin-top: 10px; }
            .ttd-space { height: 40px; }
        }

        /* ==================== RESPONSIVE ==================== */
        @media (max-width: 768px) {
            .toolbar { padding: 10px 15px; flex-wrap: wrap; gap: 8px; }
            .toolbar-right { width: 100%; justify-content: flex-end; }
            .paper-wrapper { margin: 65px 10px 30px; }
            .paper { padding: 15mm 10mm 20mm; }
            .tabel-guru { font-size: 10pt; }
            .tabel-guru th, .tabel-guru td { padding: 4px 6px; }
        }
    </style>
</head>
<body>
    <!-- Toolbar -->
    <div class="toolbar no-print">
        <div class="toolbar-left">
            <div class="toolbar-icon">
                <i class="bi bi-file-earmark-text"></i>
            </div>
            <div>
                <div class="toolbar-title">Surat Tugas</div>
                <div class="toolbar-subtitle"><?= e($nomor_surat) ?></div>
            </div>
        </div>
        <div class="toolbar-right">
            <a href="<?= base_url('/pages/surat/surat_tugas.php') ?>" class="btn btn-back">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
            <button onclick="doPrint()" class="btn btn-print">
                <i class="bi bi-printer"></i> Cetak / PDF
            </button>
        </div>
    </div>

    <!-- Kertas Surat -->
    <div class="paper-wrapper">
        <div class="paper">


            <!-- Judul Surat -->
            <div class="judul-surat">
                <h2>SURAT TUGAS</h2>
            </div>

            <!-- Nomor Surat -->
            <div class="nomor-surat">
                No. <?= e($nomor_surat) ?>
            </div>

            <!-- Isi Surat -->
            <div class="isi-surat">
                <p>
                    Yang bertanda tangan di bawah ini Kepala <?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?>,
                    <?= e($kota) ?>, memberikan tugas kepada guru yang tercantum berikut ini :
                </p>
            </div>

            <!-- Tabel Guru -->
            <?php if (!empty($daftar_guru)): ?>
            <table class="tabel-guru">
                <thead>
                    <tr>
                        <th style="width:40px;">NO</th>
                        <th>NAMA GURU</th>
                        <th style="width:180px;">JABATAN</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar_guru as $i => $guru): ?>
                    <tr>
                        <td class="no"><?= $i + 1 ?></td>
                        <td class="nama"><?= e($guru['nama'] ?? $guru['nama_lengkap'] ?? '-') ?></td>
                        <td class="jabatan"><?= e($guru['jabatan'] ?? $guru['mata_kuliah'] ?? 'Guru') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <!-- Deskripsi Tugas -->
            <div class="isi-surat" style="margin-top: 5px;">
                <?php
                // Ambil data tugas
                $perihal = $surat['perihal'] ?? '';
                $waktu = $surat['waktu'] ?? '';
                $lokasi = $surat['lokasi'] ?? '';
                $keterangan_tugas = $surat['keterangan_tugas'] ?? '';
                ?>
                <?php if (!empty($keterangan_tugas)): ?>
                    <p><?= nl2br(e($keterangan_tugas)) ?></p>
                <?php else: ?>
                    <p>
                        Untuk menjalankan tugas
                        <?php if (!empty($waktu)): ?>
                            di hari <?= e($waktu) ?>
                        <?php endif; ?>
                        <?php if (!empty($perihal)): ?>
                            pada Kegiatan <?= e($perihal) ?>
                        <?php endif; ?>.
                    </p>
                <?php endif; ?>
            </div>

            <!-- Penutup -->
            <div class="penutup">
                <p>
                    Demikianlah Surat Tugas ini kami buat untuk ditindaklanjuti sesuai kebutuhan.
                </p>
            </div>

            <!-- Tanda Tangan -->
            <div class="ttd-area">
                <div class="ttd-block">
                    <p class="ttd-kota-tgl" style="text-align:left; padding-right:0; margin-left:-80px;"><?= e($kota) ?>, <span class="underline"><?= $tgl_surat ?> <?= $bulan_tgl ?> <?= $thn_surat ?> M</span></p>
                    <p class="ttd-kota-tgl" style="text-align:left; padding-right:0; margin-top:-2px; margin-left:5px;"><?= $hijri_date ?></p>
                    <p class="ttd-jabatan">Kepala Sekolah,</p>
                    <div class="ttd-space"></div>
                    <p class="ttd-nama"><span style="text-decoration:underline;"><?= e(strtoupper($sekolah['kepala_sekolah'] ?? '...................')) ?></span></p>
                    <?php if (!empty($sekolah['nip_kepsek'])): ?>
                        <p class="ttd-nip">NIK.: <?= e($sekolah['nip_kepsek']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tembusan -->
            <div class="tembusan">
                <p class="tembusan-label">Tembusan :</p>
                <div class="tembusan-list">
                    <p>1. Direktorat Pendidikan <?= e($sekolah['nama_sekolah'] ?? 'Salsabila Islamic School') ?></p>
                    <p>2. Arsip</p>
                </div>
            </div>


        </div>
    </div>

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <script>
        // Auto-print jika ?print=1
        function doPrint() {
            window.print();
        }

        document.addEventListener('DOMContentLoaded', function() {
            var params = new URLSearchParams(window.location.search);
            if (params.get('print') === '1') {
                // Coba beberapa kali karena Cloudflare tunnel kadang delay
                var attempts = 0;
                var tryPrint = function() {
                    attempts++;
                    try {
                        window.print();
                    } catch(e) {
                        if (attempts < 5) setTimeout(tryPrint, 500 * attempts);
                    }
                };
                setTimeout(tryPrint, 1000);
            }
        });
    </script>
</body>
</html>
