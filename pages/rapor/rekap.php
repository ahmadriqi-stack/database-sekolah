<?php
/**
 * Rekap Nilai Rapor PSAS (Penilaian Sumatif Akhir Semester / Akhir Tahun)
 * Sesuai format resmi SMPIT Salsabila
 */
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// ─── Tahun Ajaran Aktif ───
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
if (!$ta_aktif) {
    $ta_aktif = $conn->query("SELECT * FROM tahun_ajaran ORDER BY id DESC LIMIT 1")->fetch_assoc();
}
$ta_id = intval($ta_aktif['id'] ?? 0);
$semester = $ta_aktif['semester'] ?? 'Genap';
$tahun_nama = $ta_aktif['nama'] ?? (date('Y') . '/' . (date('Y') + 1));
$tipe_sumatif = ($semester === 'Ganjil') ? 'PENILAIAN SUMATIF AKHIR SEMESTER' : 'PENILAIAN SUMATIF AKHIR TAHUN';

// ─── Data Sekolah ───
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$kota = !empty($sekolah['kota']) ? str_ireplace('Kota ', '', $sekolah['kota']) : 'Bekasi';
$kepala_sekolah = !empty($sekolah['kepala_sekolah']) ? $sekolah['kepala_sekolah'] : 'Budi Santoso, S.Pd., Gr';
$nip_kepsek = !empty($sekolah['nip_kepsek']) ? $sekolah['nip_kepsek'] : '911111-0624-0082';

// ─── Tanggal Rapor ───
$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tanggal_param = trim($_GET['tanggal'] ?? $_GET['tanggal_edit'] ?? '');
if (!empty($tanggal_param) && strtotime($tanggal_param)) {
    $ts = strtotime($tanggal_param);
    $tanggal_display = date('j', $ts) . ' ' . $bulanIndo[(int)date('n', $ts)] . ' ' . date('Y', $ts);
} else {
    // Default: 23 Desember 2026 untuk semester ganjil, 24 Juni 2026 untuk semester genap
    $tanggal_display = ($semester === 'Ganjil') ? '23 Desember 2026' : '24 Juni 2026';
}

// ─── Daftar Rombel ───
$rombels_res = $conn->query("SELECT r.*, g.nama_lengkap AS wali_nama, g.nip AS wali_nip FROM rombel r LEFT JOIN guru g ON r.wali_kelas_id=g.id ORDER BY r.tingkat ASC, r.nama_kelas ASC");
$all_rombels = [];
$first_rombel_id = 0;
while ($r = $rombels_res->fetch_assoc()) {
    $all_rombels[] = $r;
    if (!$first_rombel_id) $first_rombel_id = intval($r['id']);
}

// Filter kelas
$filter_kelas = intval($_GET['kelas'] ?? 0);
if ($filter_kelas <= 0) {
    // Utamakan kelas VIII-B jika ada (rombel id 4), atau kelas pertama
    foreach ($all_rombels as $r) {
        if ($r['nama_kelas'] === 'VIII-B') {
            $filter_kelas = intval($r['id']);
            break;
        }
    }
    if ($filter_kelas <= 0) $filter_kelas = $first_rombel_id;
}

// Guru non-admin hanya boleh rekap rombel yang diampu
if (get_user_role() !== 'admin') {
    $guru_id = get_current_guru_id();
    $allowed_rombels = [];
    if ($guru_id > 0) {
        $st = $conn->prepare("SELECT DISTINCT rombel_id FROM guru_jabatan WHERE guru_id=? UNION SELECT DISTINCT rombel_id FROM guru_mapel WHERE guru_id=?");
        $st->bind_param('ii', $guru_id, $guru_id);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_row()) { $allowed_rombels[] = intval($r[0]); }
        $st->close();
    }
    if ($filter_kelas > 0 && !in_array($filter_kelas, $allowed_rombels, true)) {
        http_response_code(403);
        echo 'Akses ditolak — hanya wali kelas rombel tersebut';
        exit;
    }
    if ($filter_kelas <= 0) {
        if (!empty($allowed_rombels)) {
            $filter_kelas = $allowed_rombels[0];
        } else {
            http_response_code(403);
            echo 'Akses ditolak — Anda tidak diampu rombel manapun';
            exit;
        }
    }
}

// Ambil info rombel terpilih
$current_rombel = null;
foreach ($all_rombels as $r) {
    if (intval($r['id']) === $filter_kelas) {
        $current_rombel = $r;
        break;
    }
}
$tingkat_kelas = intval($current_rombel['tingkat'] ?? 8);
$wali_nama = $current_rombel['wali_nama'] ?? '-';
$wali_nip = $current_rombel['wali_nip'] ?? '-';

// ─── Match Tingkat Mapel ───
if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match($jab_tingkat, $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($kt <= 0 || $jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

// ─── Helper Nama Singkat Mapel (sesuai format e-Rapor Salsabila) ───
function get_mapel_short_name($kode, $nama_lengkap) {
    $map = [
        'PAI' => 'PAIBP',
        'PKn' => 'Pendidikan Pancasila',
        'BIN' => 'B. Indo',
        'MTK' => 'MTK',
        'IPA' => 'IPA',
        'IPS' => 'IPS',
        'BIG' => 'B. Inggris',
        'SBK' => 'Seni Rupa',
        'PRA' => 'Prakarya',
        'PJOK'=> 'PJOK',
        'TIK' => 'Informatika',
        'BS'  => 'B. Sunda',
        'BRA' => 'B. Arab',
        'SN'  => 'Hijrah',
    ];
    if (isset($map[$kode])) return $map[$kode];
    if (stripos($nama_lengkap, 'Agama') !== false) return 'PAIBP';
    if (stripos($nama_lengkap, 'Pancasila') !== false) return 'Pendidikan Pancasila';
    if (stripos($nama_lengkap, 'Indonesia') !== false) return 'B. Indo';
    if (stripos($nama_lengkap, 'Matematika') !== false) return 'MTK';
    if (stripos($nama_lengkap, 'Inggris') !== false) return 'B. Inggris';
    if (stripos($nama_lengkap, 'Jasmani') !== false || stripos($nama_lengkap, 'PJOK') !== false) return 'PJOK';
    if (stripos($nama_lengkap, 'Informatika') !== false) return 'Informatika';
    if (stripos($nama_lengkap, 'Sunda') !== false) return 'B. Sunda';
    if (stripos($nama_lengkap, 'Arab') !== false) return 'B. Arab';
    if (stripos($nama_lengkap, 'Sirah') !== false || stripos($nama_lengkap, 'Hijrah') !== false) return 'Hijrah';
    if (stripos($nama_lengkap, 'Seni') !== false) return 'Seni Rupa';
    if (stripos($nama_lengkap, 'Prakarya') !== false) return 'Prakarya';
    return $nama_lengkap;
}

// ─── Daftar Mapel untuk Tingkat Ini ───
$mapel_list = [];
$rs_mapel = $conn->query("SELECT id, kode, nama_jabatan, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");
if ($rs_mapel) {
    while ($m = $rs_mapel->fetch_assoc()) {
        if (jabatan_tingkat_match($m['tingkat'] ?? 0, $tingkat_kelas)) {
            $m['short_name'] = get_mapel_short_name($m['kode'] ?? '', $m['nama_jabatan'] ?? '');
            $mapel_list[] = $m;
        }
    }
}

// ─── Daftar Siswa Aktif ───
$stmt_s = $conn->prepare("SELECT id, nis, nisn, nama_lengkap, jenis_kelamin FROM siswa WHERE rombel_id=? AND status='aktif' ORDER BY nama_lengkap ASC");
$stmt_s->bind_param("i", $filter_kelas);
$stmt_s->execute();
$siswa_list = $stmt_s->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_s->close();

// ─── Nilai Per Siswa (Filter Tahun Ajaran Aktif & Rombel Terpilih) ───
$nilai_map = []; // [siswa_id][jabatan_id] = float
$stmt_n = $conn->prepare("SELECT siswa_id, jabatan_id, nilai_akhir FROM nilai WHERE rombel_id=? AND tahun_ajaran_id=?");
$stmt_n->bind_param("ii", $filter_kelas, $ta_id);
$stmt_n->execute();
$res_n = $stmt_n->get_result();
while ($nr = $res_n->fetch_assoc()) {
    $sid = intval($nr['siswa_id']);
    $jid = intval($nr['jabatan_id']);
    $nilai_map[$sid][$jid] = floatval($nr['nilai_akhir']);
}
$stmt_n->close();

// ─── Ekskul Per Siswa (dari tabel rapor, filter tahun ajaran aktif & rombel) ───
$ekskul_map = []; // [siswa_id] = decoded JSON
$stmt_ek = $conn->prepare("SELECT siswa_id, ekskul FROM rapor WHERE rombel_id=? AND tahun_ajaran_id=?");
$stmt_ek->bind_param("ii", $filter_kelas, $ta_id);
$stmt_ek->execute();
$res_ek = $stmt_ek->get_result();
while ($er = $res_ek->fetch_assoc()) {
    $sid = intval($er['siswa_id']);
    $decoded = json_decode($er['ekskul'] ?? '', true);
    if (is_array($decoded)) {
        $ekskul_map[$sid] = $decoded;
    }
}
$stmt_ek->close();

// ─── Absensi Per Siswa ───
$tahun_awal = intval(substr($tahun_nama, 0, 4));
if ($semester === 'Ganjil') {
    $b_awal = "$tahun_awal-07-01";
    $b_akhir = "$tahun_awal-12-31";
} else {
    $b_awal = ($tahun_awal + 1) . "-01-01";
    $b_akhir = ($tahun_awal + 1) . "-06-30";
}
$absensi_map = []; // [siswa_id] = ['sakit'=>x, 'izin'=>y, 'alpha'=>z]
$stmt_ab = $conn->prepare("SELECT siswa_id, status, COUNT(*) as jumlah FROM absensi_siswa WHERE rombel_id=? AND tanggal BETWEEN ? AND ? GROUP BY siswa_id, status");
if ($stmt_ab) {
    $stmt_ab->bind_param("iss", $filter_kelas, $b_awal, $b_akhir);
    $stmt_ab->execute();
    $res_ab = $stmt_ab->get_result();
    while ($ar = $res_ab->fetch_assoc()) {
        $sid = intval($ar['siswa_id']);
        $st = $ar['status'];
        if (!isset($absensi_map[$sid])) {
            $absensi_map[$sid] = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
        }
        if (isset($absensi_map[$sid][$st])) {
            $absensi_map[$sid][$st] = intval($ar['jumlah']);
        }
    }
    $stmt_ab->close();
}

// ─── Hitung Total, Rata-rata, dan Ranking Siswa ───
$student_totals = [];
$student_data = [];
$total_per_mapel = [];
$count_per_mapel = [];
foreach ($mapel_list as $m) {
    $jid = intval($m['id']);
    $total_per_mapel[$jid] = 0;
    $count_per_mapel[$jid] = 0;
}

foreach ($siswa_list as $s) {
    $sid = intval($s['id']);
    $grades = [];
    $sum = 0;
    $cnt = 0;

    foreach ($mapel_list as $m) {
        $jid = intval($m['id']);
        if (isset($nilai_map[$sid][$jid]) && $nilai_map[$sid][$jid] > 0) {
            $val = $nilai_map[$sid][$jid];
            $grades[$jid] = $val;
            $sum += $val;
            $cnt++;
            $total_per_mapel[$jid] += $val;
            $count_per_mapel[$jid]++;
        } else {
            $grades[$jid] = null;
        }
    }

    $avg = ($cnt > 0) ? ($sum / $cnt) : 0;
    $student_totals[$sid] = $sum;

    // Parse ekskul
    $wajib_vals = ['pramuka' => '', 'silat' => '', 'bppi' => '', 'tahfidz' => ''];
    $pilihan_nama = '';
    $pilihan_nilai = '';

    if (isset($ekskul_map[$sid])) {
        $ek = $ekskul_map[$sid];
        if (!empty($ek['wajib']) && is_array($ek['wajib'])) {
            foreach ($ek['wajib'] as $item) {
                $nm = strtolower(trim($item['nama'] ?? ''));
                $p = trim($item['predikat'] ?? '');
                if (strpos($nm, 'pramuka') !== false) {
                    $wajib_vals['pramuka'] = $p;
                } elseif (strpos($nm, 'silat') !== false || strpos($nm, 'pencak') !== false) {
                    $wajib_vals['silat'] = $p;
                } elseif (strpos($nm, 'bp') !== false) {
                    $wajib_vals['bppi'] = $p;
                } elseif (strpos($nm, 'tahfidz') !== false || strpos($nm, 'tahsin') !== false || strpos($nm, 'imla') !== false || strpos($nm, 'bthq') !== false) {
                    $wajib_vals['tahfidz'] = $p;
                }
            }
        }
        if (!empty($ek['pilihan']) && is_array($ek['pilihan'])) {
            foreach ($ek['pilihan'] as $item) {
                $nm = trim($item['nama'] ?? '');
                $p = trim($item['predikat'] ?? '');
                if ($nm !== '' && $nm !== '-' && strcasecmp($nm, '#N/A') !== 0) {
                    $pilihan_nama = $nm;
                    $pilihan_nilai = $p;
                    break;
                }
            }
        }
    }

    $abs = $absensi_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0];

    $student_data[$sid] = [
        'info' => $s,
        'grades' => $grades,
        'sum' => $sum,
        'avg' => $avg,
        'wajib' => $wajib_vals,
        'pilihan_nama' => $pilihan_nama,
        'pilihan_nilai' => $pilihan_nilai,
        'abs' => $abs,
    ];
}

// Ranking perhitungan standar (Dense/Competition)
$ranks = [];
$sorted_totals = $student_totals;
arsort($sorted_totals);
$curr_rank = 1;
$prev_val = null;
$item_idx = 0;
foreach ($sorted_totals as $sid => $total_score) {
    $item_idx++;
    if ($total_score > 0) {
        if ($prev_val !== null && $total_score === $prev_val) {
            $ranks[$sid] = $curr_rank;
        } else {
            $curr_rank = $item_idx;
            $ranks[$sid] = $curr_rank;
            $prev_val = $total_score;
        }
    } else {
        $ranks[$sid] = '-';
    }
}

// Grand totals untuk summary bawah tabel
$grand_total_nilai = 0;
$grand_total_avg = 0;
$student_count = count($student_data);
foreach ($student_data as $sd) {
    $grand_total_nilai += $sd['sum'];
    $grand_total_avg += $sd['avg'];
}
$class_avg_total = ($student_count > 0 && $grand_total_nilai > 0) ? round($grand_total_nilai / $student_count) : 0;
$class_avg_avg = ($student_count > 0 && $grand_total_avg > 0) ? round($grand_total_avg / $student_count) : 0;

// ─── Export ke Excel jika diminta ───
$is_excel = (isset($_GET['export']) && $_GET['export'] === 'excel');
if ($is_excel) {
    $safe_kelas = preg_replace('/[^A-Za-z0-9_-]/', '_', $current_rombel['nama_kelas'] ?? 'Kelas');
    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"Rekap_Nilai_PSAS_{$safe_kelas}.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");
    echo "\xEF\xBB\xBF"; // UTF-8 BOM
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Nilai PSAS — <?= e($current_rombel['nama_kelas'] ?? 'Kelas') ?> (<?= e($nama_sekolah) ?>)</title>
    <?php if (!$is_excel): ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <?php endif; ?>
    <style>
        @page {
            size: landscape;
            margin: 6mm 8mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8pt;
            color: #000;
            background: <?= $is_excel ? '#fff' : '#f8fafc' ?>;
            margin: 0;
            padding: <?= $is_excel ? '0' : '15px 0' ?>;
        }
        .rekap-sheet {
            width: 100%;
            max-width: 1350px;
            margin: 0 auto;
            background: #fff;
            padding: <?= $is_excel ? '0' : '20px 25px' ?>;
            box-shadow: <?= $is_excel ? 'none' : '0 4px 20px rgba(0,0,0,0.08)' ?>;
            border-radius: <?= $is_excel ? '0' : '8px' ?>;
        }
        .rekap-title {
            text-align: center;
            font-size: 11pt;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin: 0 0 12px 0;
            text-transform: uppercase;
        }
        table.table-rekap {
            width: 100%;
            max-width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: 7.5pt;
            border: 1.5px solid #000;
        }
        table.table-rekap th, table.table-rekap td {
            border: 1px solid #000;
            padding: 2.5px 2px;
            text-align: center;
            vertical-align: middle;
            overflow: hidden;
            word-wrap: break-word;
            overflow-wrap: anywhere;
        }
        table.table-rekap th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        table.table-rekap td.nama {
            text-align: left;
            padding-left: 5px;
            font-weight: 600;
            text-transform: uppercase;
            white-space: normal;
            word-break: break-word;
            overflow-wrap: anywhere;
            font-size: 6.5pt;
        }
        .v-text {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            white-space: normal;
            text-align: left;
            vertical-align: middle;
            margin: 0 auto;
            padding: 5px 1px;
            height: auto;
            max-height: 105px;
            font-size: 6pt;
            font-weight: bold;
            line-height: 1.1;
            overflow: hidden;
            word-break: break-word;
        }
        .th-rank {
            background-color: #b45f06 !important;
            color: #ffffff !important;
        }
        .td-rank {
            background-color: #d27d2d !important;
            color: #ffffff !important;
            font-weight: bold;
            font-size: 8.5pt;
        }
        .td-empty-dash {
            color: #555;
            background-color: #fafafa;
        }
        .sig-block {
            width: 100%;
            margin-top: 18px;
            border-collapse: collapse;
            font-size: 8.5pt;
        }
        .sig-block td {
            border: none !important;
            vertical-align: top;
            padding: 0 5px;
        }
        .action-bar {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-bottom: 1px solid #e2e8f0;
            padding: 14px 28px;
            margin-bottom: 18px;
            position: sticky;
            top: 0;
            z-index: 999;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .toolbar-card {
            max-width: 1350px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 6px 10px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.02);
        }
        .filter-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .filter-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
            white-space: nowrap;
            margin-bottom: 0;
        }
        .filter-label i {
            color: #0f172a;
        }
        .action-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .toolbar-btn {
            font-size: 0.82rem;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 7px;
            display: inline-flex;
            align-items-center;
            gap: 6px;
            transition: all 0.15s ease;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
        }
        .btn-filter {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #fff;
            border: none;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
        }
        .btn-filter:hover {
            background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%);
            transform: translateY(-1px);
        }
        .btn-pdf {
            background: #ffffff;
            color: #1e293b;
            border: 1px solid #94a3b8;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .btn-pdf:hover {
            background: #f1f5f9;
            border-color: #475569;
        }
        .btn-excel {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #ffffff;
            border: none;
            box-shadow: 0 2px 6px rgba(22, 163, 74, 0.2);
        }
        .btn-excel:hover {
            background: linear-gradient(135deg, #14532d 0%, #166534 100%);
            transform: translateY(-1px);
        }
        .btn-back-nav {
            background: #f8fafc;
            color: #334155;
            border: 1px solid #cbd5e1;
        }
        .btn-back-nav:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        @media print {
            body {
                background: #fff !important;
                padding: 0 !important;
            }
            .action-bar {
                display: none !important;
            }
            .back-nav-bottom {
                display: none !important;
            }
            .rekap-sheet {
                box-shadow: none !important;
                padding: 0 !important;
                max-width: none !important;
                width: 100% !important;
            }
            table.table-rekap {
                page-break-inside: auto;
            }
            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
            thead {
                display: table-header-group;
            }
        }
    </style>
</head>
<body>

<?php if (!$is_excel): ?>
<!-- Action & Filter Bar (Disembunyikan saat print) -->
<div class="action-bar">
    <div class="toolbar-card">
        <form method="GET" class="filter-group">
            <input type="hidden" name="tanggal" value="<?= e($tanggal_display) ?>">
            <div class="filter-item">
                <label for="pilihKelas" class="filter-label"><i class="bi bi-building"></i> Kelas:</label>
                <select id="pilihKelas" name="kelas" class="form-select form-select-sm" style="width: 160px; border-color: #cbd5e1; font-weight: 600; cursor: pointer;" onchange="window.location.href='?kelas='+this.value">
                    <?php foreach ($all_rombels as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>>
                            <?= e($r['nama_kelas']) ?> (Tk <?= $r['tingkat'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <span style="height: 22px; width: 1px; background: #e2e8f0; display: inline-block; margin: 0 2px;"></span>

            <div class="filter-item">
                <label for="tglRapor" class="filter-label"><i class="bi bi-calendar-event"></i> Tgl Rapor:</label>
                <input type="text" id="tglRapor" name="tanggal_edit" class="form-control form-control-sm" style="width: 140px; border-color: #cbd5e1; font-weight: 500;" value="<?= e($tanggal_display) ?>" placeholder="24 Juni 2026">
            </div>

            <button type="submit" class="btn toolbar-btn btn-filter">
                <i class="bi bi-arrow-repeat"></i> Terapkan
            </button>
        </form>

        <div class="action-group">
            <button type="button" onclick="window.print()" class="btn toolbar-btn btn-pdf" title="Cetak dokumen atau simpan sebagai PDF">
                <i class="bi bi-printer"></i> Cetak / Print PDF
            </button>
            <a href="?kelas=<?= $filter_kelas ?>&tanggal=<?= urlencode($tanggal_display) ?>&export=excel" class="btn toolbar-btn btn-excel" title="Unduh file Excel (.xls)">
                <i class="bi bi-file-earmark-excel"></i> Download Excel
            </a>
            <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn toolbar-btn btn-back-nav">
                <i class="bi bi-arrow-left"></i> Rapor PSAS
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="rekap-sheet">
    <!-- Judul Header Dokumen -->
    <div class="rekap-title">
        REKAP NILAI RAPOR <?= $tipe_sumatif ?> TAHUN AJARAN <?= e($tahun_nama) ?>
    </div>

    <!-- Tabel Rekap Utama -->
    <table class="table-rekap">
        <thead>
            <!-- Baris 1: Grup Header Besar -->
            <tr>
                <th rowspan="3" style="width: 25px;">No</th>
                <th rowspan="3" style="width: 190px;">Nama</th>
                <th colspan="<?= count($mapel_list) ?>" style="padding: 4px;">NILAI RAPOR INTRAKURIKULER</th>
                <th rowspan="2" style="width: 38px;"><div class="v-text">Jumlah Nilai</div></th>
                <th rowspan="2" style="width: 38px;"><div class="v-text">Rata-Rata Nilai Intrakurikuler</div></th>
                <th rowspan="2" class="th-rank" style="width: 38px;"><div class="v-text">Acuan Rangking Rapor Intrakurikuler</div></th>
                <th colspan="6" style="padding: 4px;">EKSTRAKURIKULER</th>
                <th colspan="3" style="padding: 4px;">KETIDAKHADIRAN</th>
            </tr>
            <!-- Baris 2: Sub-Grup Header (Nama Mapel Vertikal & Kategori Ekskul) -->
            <tr>
                <?php foreach ($mapel_list as $m): ?>
                    <th style="width: 30px;"><div class="v-text"><?= e($m['short_name']) ?></div></th>
                <?php endforeach; ?>
                <th colspan="4" style="font-size: 7.5pt; padding: 2px;">WAJIB</th>
                <th colspan="2" style="font-size: 7.5pt; padding: 2px;">PILIHAN</th>
                <th rowspan="2" style="width: 28px;"><div class="v-text">Sakit</div></th>
                <th rowspan="2" style="width: 28px;"><div class="v-text">Izin</div></th>
                <th rowspan="2" style="width: 28px;"><div class="v-text">Tanpa Keterangan</div></th>
            </tr>
            <!-- Baris 3: Label Nilai per Mapel & Nama Ekskul -->
            <tr>
                <?php foreach ($mapel_list as $m): ?>
                    <th style="font-size: 6.5pt; font-weight: normal; padding: 1.5px;">Nilai</th>
                <?php endforeach; ?>
                <th style="font-size: 6.5pt; font-weight: normal; padding: 1.5px;">Nilai</th>
                <th style="font-size: 6.5pt; font-weight: normal; padding: 1.5px;">Nilai</th>
                <th class="th-rank" style="font-size: 6.5pt; font-weight: normal; padding: 1.5px;">Nilai</th>
                <!-- Ekskul Wajib -->
                <th style="width: 26px;"><div class="v-text" style="height: 65px;">Pramuka</div></th>
                <th style="width: 26px;"><div class="v-text" style="height: 65px;">Pencak Silat</div></th>
                <th style="width: 26px;"><div class="v-text" style="height: 65px;">BPPI</div></th>
                <th style="width: 26px;"><div class="v-text" style="height: 65px;">Imla / Tahfidz</div></th>
                <!-- Ekskul Pilihan -->
                <th style="width: 85px; font-size: 7pt;">Kegiatan</th>
                <th style="width: 26px; font-size: 7pt;">Nilai</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $no = 1;
            foreach ($student_data as $sid => $sd):
                $s_info = $sd['info'];
                $s_grades = $sd['grades'];
                $wajib = $sd['wajib'];
                $abs = $sd['abs'];
            ?>
            <tr>
                <td><?= $no++ ?></td>
                <td class="nama"><?= e($s_info['nama_lengkap']) ?></td>
                <?php foreach ($mapel_list as $m):
                    $jid = intval($m['id']);
                    $val = $s_grades[$jid] ?? null;
                ?>
                    <td><?= ($val !== null && $val > 0) ? round($val) : '' ?></td>
                <?php endforeach; ?>
                <td style="font-weight: 600;"><?= ($sd['sum'] > 0) ? round($sd['sum']) : '' ?></td>
                <td><?= ($sd['avg'] > 0) ? round($sd['avg']) : '' ?></td>
                <td class="td-rank"><?= $ranks[$sid] ?? '-' ?></td>
                <td><?= e($wajib['pramuka']) ?></td>
                <td><?= e($wajib['silat']) ?></td>
                <td><?= e($wajib['bppi']) ?></td>
                <td><?= e($wajib['tahfidz']) ?></td>
                <td style="text-align: left; padding-left: 4px; font-size: 7pt;"><?= e($sd['pilihan_nama']) ?></td>
                <td><?= e($sd['pilihan_nilai']) ?></td>
                <td><?= $abs['sakit'] > 0 ? $abs['sakit'] : '' ?></td>
                <td><?= $abs['izin'] > 0 ? $abs['izin'] : '' ?></td>
                <td><?= $abs['alpha'] > 0 ? $abs['alpha'] : '' ?></td>
            </tr>
            <?php endforeach; ?>

            <?php
            // Baris kosong pelengkap hingga 25 baris jika siswa kurang dari 25 (menyerupai format fisik cetak)
            $total_rows = count($student_data);
            if ($total_rows < 25):
                for ($k = $total_rows + 1; $k <= 25; $k++):
            ?>
            <tr class="td-empty-dash">
                <td><?= $k ?></td>
                <td class="nama">&nbsp;</td>
                <?php for ($c = 0; $c < count($mapel_list); $c++): ?><td>&nbsp;</td><?php endfor; ?>
                <td>&nbsp;</td>
                <td>&nbsp;</td>
                <td class="td-rank">&nbsp;</td>
                <td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td>
                <td>&nbsp;</td><td>&nbsp;</td>
                <td>-</td><td>-</td><td>-</td>
            </tr>
            <?php endfor; endif; ?>

            <!-- Baris Jumlah -->
            <tr style="font-weight: bold; background-color: #f7f7f7;">
                <td colspan="2" style="text-align: center; font-weight: bold;">Jumlah</td>
                <?php foreach ($mapel_list as $m):
                    $jid = intval($m['id']);
                    $sum_col = $total_per_mapel[$jid] ?? 0;
                ?>
                    <td><?= $sum_col > 0 ? round($sum_col) : '' ?></td>
                <?php endforeach; ?>
                <td><?= $grand_total_nilai > 0 ? round($grand_total_nilai) : '' ?></td>
                <td><?= $grand_total_avg > 0 ? round($grand_total_avg) : '' ?></td>
                <td class="td-rank">&nbsp;</td>
                <td colspan="4">&nbsp;</td>
                <td colspan="2">&nbsp;</td>
                <td colspan="3">&nbsp;</td>
            </tr>

            <!-- Baris Rata-Rata -->
            <tr style="font-weight: bold; background-color: #f7f7f7;">
                <td colspan="2" style="text-align: center; font-weight: bold;">Rata-Rata</td>
                <?php foreach ($mapel_list as $m):
                    $jid = intval($m['id']);
                    $sum_col = $total_per_mapel[$jid] ?? 0;
                    $cnt_col = $count_per_mapel[$jid] ?? 0;
                    $avg_col = ($cnt_col > 0) ? round($sum_col / $cnt_col) : 0;
                ?>
                    <td><?= $avg_col > 0 ? $avg_col : '' ?></td>
                <?php endforeach; ?>
                <td><?= $class_avg_total > 0 ? $class_avg_total : '' ?></td>
                <td><?= $class_avg_avg > 0 ? $class_avg_avg : '' ?></td>
                <td class="td-rank">&nbsp;</td>
                <td colspan="4">&nbsp;</td>
                <td colspan="2">&nbsp;</td>
                <td colspan="3">&nbsp;</td>
            </tr>
        </tbody>
    </table>

    <!-- Tanda Tangan Dokumen -->
    <table class="sig-block">
        <tr>
            <td style="width: 50%; padding-top: 15px;">
                Mengetahui,<br>
                Kepala <?= e($nama_sekolah) ?>
                <br><br><br><br><br>
                <b><u><?= e($kepala_sekolah) ?></u></b><br>
                NIP: <?= e($nip_kepsek) ?>
            </td>
            <td style="width: 50%; text-align: right; padding-top: 15px;">
                <div style="display: inline-block; text-align: left;">
                    <?= e($kota) ?>, <?= e($tanggal_display) ?><br>
                    Wali Kelas
                    <br><br><br><br><br>
                    <b><u><?= e($wali_nama) ?></u></b><br>
                    NIP: <?= e($wali_nip) ?>
                </div>
            </td>
        </tr>
    </table>

    <?php if (!$is_excel): ?>
    <div class="back-nav-bottom" style="margin-top: 18px; text-align: center;">
        <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn toolbar-btn btn-back-nav">
            <i class="bi bi-arrow-left"></i> Kembali ke Rapor PSAS
        </a>
    </div>
    <?php endif; ?>
</div>

</body>
</html>
