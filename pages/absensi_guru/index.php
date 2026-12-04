<?php
$page_title = 'Absensi Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Filter
$bulan = intval($_GET['bulan'] ?? date('m'));
$tahun = intval($_GET['tahun'] ?? date('Y'));
$tgl_input = $_GET['tanggal'] ?? date('Y-m-d');
$guru_filter = intval($_GET['guru_id'] ?? 0); // 0 = semua guru

// ═══════════════════════════════════════════════════════
// 1. REKAP PER BULAN (12 bulan di tahun ini)
// ═══════════════════════════════════════════════════════
$rekap_bulan_sql = "SELECT MONTH(a.tanggal) as bln,
        COUNT(a.id) as total,
        SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir,
        SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit,
        SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin,
        SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha,
        SUM(CASE WHEN a.status='alpha_ta' THEN 1 ELSE 0 END) as alpha_ta
        FROM absensi_guru a
        WHERE YEAR(a.tanggal) = ?
        GROUP BY MONTH(a.tanggal)
        ORDER BY bln ASC";
$stmt_bulan = $conn->prepare($rekap_bulan_sql);
$stmt_bulan->bind_param("i", $tahun);
$stmt_bulan->execute();
$rekap_bulan_result = $stmt_bulan->get_result();
$rekap_bulan_data = [];
while ($rb = $rekap_bulan_result->fetch_assoc()) {
    $rekap_bulan_data[intval($rb['bln'])] = $rb;
}
$stmt_bulan->close();

// Hitung total tahun
$grand_total = 0;
$grand_hadir = 0;
$grand_sakit = 0;
$grand_izin = 0;
$grand_alpha = 0;
$grand_alpha_ta = 0;
for ($m = 1; $m <= 12; $m++) {
    if (isset($rekap_bulan_data[$m])) {
        $grand_total += $rekap_bulan_data[$m]['total'];
        $grand_hadir += $rekap_bulan_data[$m]['hadir'];
        $grand_sakit += $rekap_bulan_data[$m]['sakit'];
        $grand_izin += $rekap_bulan_data[$m]['izin'];
        $grand_alpha += $rekap_bulan_data[$m]['alpha'];
        $grand_alpha_ta += $rekap_bulan_data[$m]['alpha_ta'];
    }
}

// ═══════════════════════════════════════════════════════
// 2. REKAP PER GURU (bulan yang dipilih)
// ═══════════════════════════════════════════════════════
$sql = "SELECT g.id as guru_id, g.nama_lengkap, g.nip,
        SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir,
        SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit,
        SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin,
        SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha,
        SUM(CASE WHEN a.status='alpha_ta' THEN 1 ELSE 0 END) as alpha_ta,
        COUNT(a.id) as total_hari
        FROM guru g
        LEFT JOIN absensi_guru a ON g.id=a.guru_id AND MONTH(a.tanggal)=? AND YEAR(a.tanggal)=?
        WHERE g.status='aktif'
        GROUP BY g.id, g.nama_lengkap, g.nip
        ORDER BY g.nama_lengkap";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $bulan, $tahun);
$stmt->execute();
$rekap = $stmt->get_result();

// Hitung total per guru
$totalGuru = $hadirAll = $sakitAll = $izinAll = $alphaAll = $alphaTaAll = 0;
$rekapArr = [];
while ($row = $rekap->fetch_assoc()) {
    $rekapArr[] = $row;
    $totalGuru++;
    $hadirAll += $row['hadir'];
    $sakitAll += $row['sakit'];
    $izinAll += $row['izin'];
    $alphaAll += $row['alpha'];
    $alphaTaAll += $row['alpha_ta'];
}
$totalAbsensi = $hadirAll + $sakitAll + $izinAll + $alphaAll + $alphaTaAll;
$persenHadir = $totalAbsensi > 0 ? round(($hadirAll / $totalAbsensi) * 100, 1) : 0;
$persenAlpha = $totalAbsensi > 0 ? round((($alphaAll + $alphaTaAll) / $totalAbsensi) * 100, 1) : 0;

$bulanNama = date('F Y', mktime(0,0,0,$bulan,1));
$bulanNamaShort = date('M', mktime(0,0,0,$bulan,1));

// Daftar nama bulan Indonesia
$bulanIndo = ['', 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

// ═══════════════════════════════════════════════════════
// 3. DAFTAR GURU (untuk dropdown filter)
// ═══════════════════════════════════════════════════════
$guru_list = $conn->query("SELECT id, nama_lengkap, nip FROM guru WHERE status='aktif' ORDER BY nama_lengkap");

// ═══════════════════════════════════════════════════════
// 4. DETAIL HARIAN SATU GURU (jika guru dipilih)
// ═══════════════════════════════════════════════════════
$guru_detail = null;
$guru_detail_data = [];
$guru_detail_stats = ['hadir'=>0, 'sakit'=>0, 'izin'=>0, 'alpha'=>0, 'alpha_ta'=>0, 'total'=>0];

if ($guru_filter > 0) {
    // Ambil info guru
    $stmt_g = $conn->prepare("SELECT id, nama_lengkap, nip, mata_kuliah FROM guru WHERE id=?");
    $stmt_g->bind_param("i", $guru_filter);
    $stmt_g->execute();
    $guru_detail = $stmt_g->get_result()->fetch_assoc();
    $stmt_g->close();

    if ($guru_detail) {
        // Hitung jumlah hari kerja dalam bulan (Senin-Jumat)
        $hari_kerja = 0;
        $days_in_month = cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun);
        for ($d = 1; $d <= $days_in_month; $d++) {
            $day_of_week = date('w', mktime(0,0,0,$bulan,$d,$tahun));
            if ($day_of_week >= 1 && $day_of_week <= 5) $hari_kerja++;
        }

        // Ambil detail absensi harian
        $stmt_d = $conn->prepare("SELECT tanggal, status, keterangan FROM absensi_guru WHERE guru_id=? AND MONTH(tanggal)=? AND YEAR(tanggal)=? ORDER BY tanggal ASC");
        $stmt_d->bind_param("iii", $guru_filter, $bulan, $tahun);
        $stmt_d->execute();
        $detail_result = $stmt_d->get_result();

        // Buat array absensi per tanggal
        $absensi_per_hari = [];
        while ($dr = $detail_result->fetch_assoc()) {
            $tgl = date('Y-m-d', strtotime($dr['tanggal']));
            $absensi_per_hari[$tgl] = $dr;
        }
        $stmt_d->close();

        // Generate seluruh hari kerja dalam bulan
        $hari_missing = 0; // jumlah hari yang belum diisi
        $hari_listed = 0;
        for ($d = 1; $d <= $days_in_month; $d++) {
            $dt = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);
            $day_of_week = date('w', mktime(0,0,0,$bulan,$d,$tahun));
            if ($day_of_week < 1 || $day_of_week > 5) continue; // skip weekend

            $is_filled = isset($absensi_per_hari[$dt]);
            $status = $is_filled ? $absensi_per_hari[$dt]['status'] : 'belum_diisi';
            $keterangan = $is_filled ? ($absensi_per_hari[$dt]['keterangan'] ?? '') : '';

            // Cek apakah tanggal ini sudah lewat (tidak perlu diisi untuk masa depan)
            $is_past = strtotime($dt) <= strtotime(date('Y-m-d'));
            // Cek apakah hari libur nasional (placeholder — bisa ditambah nanti)
            $is_holiday = false;

            // Status final: belum diisi + sudah lewat = missing
            $is_missing = (!$is_filled && $is_past && !$is_holiday);

            $guru_detail_data[] = [
                'tanggal' => $dt,
                'nama_hari' => date('D', strtotime($dt)),
                'status' => $status,
                'keterangan' => $keterangan,
                'is_filled' => $is_filled,
                'is_past' => $is_past,
                'is_missing' => $is_missing,
                'is_today' => (date('Y-m-d', strtotime($dt)) === date('Y-m-d')),
            ];

            if ($is_filled) {
                $guru_detail_stats[$status] = ($guru_detail_stats[$status] ?? 0) + 1;
                $guru_detail_stats['total']++;
            }

            if ($is_missing) {
                $hari_missing++;
            }
            $hari_listed++;
        }

        // Hitung persentase kehadiran (berdasarkan hari yang sudah terisi, bukan hari kerja total)
        $guru_detail_stats['hari_kerja'] = $hari_kerja;
        $guru_detail_stats['hari_listed'] = $hari_listed;
        $guru_detail_stats['hari_missing'] = $hari_missing;
        $guru_detail_stats['hari_terisi'] = $hari_listed - $hari_missing;
        $guru_detail_stats['persen'] = $hari_kerja > 0
            ? round(($guru_detail_stats['hadir'] / $hari_kerja) * 100, 1)
            : 0;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* === Hero === */
.page-hero {
    background: linear-gradient(135deg, #064e3b 0%, #059669 50%, #34d399 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(5,150,105,0.3);
    animation: fadeInUp 0.6s ease forwards;
}
.page-hero::before {
    content: ''; position: absolute; top: -60px; right: -40px;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    border-radius: 50%; animation: pulse 4s ease-in-out infinite;
}
.page-hero h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.2rem; position: relative; z-index: 1; }
.page-hero p { font-size: 0.8rem; opacity: 0.85; margin-bottom: 0; position: relative; z-index: 1; }
.page-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.2);
    padding: 0.35em 0.8em; border-radius: 10px;
    font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(4px);
    border: 1px solid rgba(255,255,255,0.2);
}
.page-hero .hero-actions { position: relative; z-index: 1; }
.page-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 500;
    padding: 0.45rem 1rem;
    border: 1.5px solid rgba(255,255,255,0.4);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}
.page-hero .hero-actions .btn:hover {
    background: #fff; color: #059669; border-color: #fff;
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 8px 25px rgba(0,0,0,0.2);
}

/* === Stat Cards === */
.stat-card {
    background: #fff; border-radius: 14px; padding: 1rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    position: relative; overflow: hidden;
    animation: fadeInUp 0.4s ease forwards; opacity: 0;
}
.stat-card:nth-child(1) { animation-delay: 0.1s; }
.stat-card:nth-child(2) { animation-delay: 0.2s; }
.stat-card:nth-child(3) { animation-delay: 0.3s; }
.stat-card:nth-child(4) { animation-delay: 0.4s; }
.stat-card:hover { transform: translateY(-4px) scale(1.02); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
.stat-card .stat-icon {
    width: 42px; height: 42px; border-radius: 12px; display: flex;
    align-items: center; justify-content: center; font-size: 1.1rem;
}
.stat-card .stat-value { font-size: 1.4rem; font-weight: 800; line-height: 1; }
.stat-card .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; margin-top: 0.2rem; }
.stat-card .stat-pct { font-size: 0.68rem; font-weight: 600; margin-top: 0.2rem; }

/* === Filter === */
.page-search {
    border: none; border-radius: 14px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    margin-bottom: 1rem;
    animation: fadeInUp 0.5s ease 0.4s forwards; opacity: 0;
}
.page-search .form-select {
    border-radius: 8px; border: 1.5px solid #e2e8f0;
    font-size: 0.78rem; padding: 0.4rem 0.6rem;
    transition: all 0.3s ease;
}
.page-search .form-select:focus {
    border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,0.1);
}
.page-search .btn {
    border-radius: 8px; font-size: 0.75rem; font-weight: 600;
}

/* === Table Card === */
.page-table-card {
    border: none; border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 2px 16px rgba(0,0,0,0.06);
    animation: fadeInUp 0.5s ease 0.5s forwards; opacity: 0;
}
.page-table-card .table { font-size: 0.78rem; margin-bottom: 0; }
.page-table-card .table thead th {
    font-size: 0.7rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.5px;
    color: #64748b; background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.7rem 0.8rem; border-bottom: 2px solid #e2e8f0;
}
.page-table-card .table tbody td { padding: 0.6rem 0.8rem; vertical-align: middle; }
.page-table-card .table tbody tr {
    transition: all 0.3s ease; border-bottom: 1px solid #f1f5f9;
}
.page-table-card .table tbody tr:hover {
    background: linear-gradient(90deg, #f0fdf4, #f0fdfa);
    transform: scale(1.005);
}
.page-table-card tbody tr {
    opacity: 0; animation: fadeInLeft 0.4s ease forwards;
}
.page-table-card tbody tr:nth-child(1) { animation-delay: 0.05s; }
.page-table-card tbody tr:nth-child(2) { animation-delay: 0.1s; }
.page-table-card tbody tr:nth-child(3) { animation-delay: 0.15s; }
.page-table-card tbody tr:nth-child(4) { animation-delay: 0.2s; }
.page-table-card tbody tr:nth-child(5) { animation-delay: 0.25s; }
.page-table-card tbody tr:nth-child(n+6) { animation-delay: 0.3s; }
@keyframes fadeInLeft {
    from { opacity: 0; transform: translateX(-12px); }
    to { opacity: 1; transform: translateX(0); }
}

/* === Guru Avatar === */
.guru-avatar {
    width: 32px; height: 32px; border-radius: 8px; display: inline-flex;
    align-items: center; justify-content: center; font-size: 0.7rem;
    font-weight: 700; color: #fff; flex-shrink: 0;
}

/* === Progress Bar === */
.pct-bar {
    height: 6px; border-radius: 3px; background: #f1f5f9; overflow: hidden;
    min-width: 50px; display: inline-block; vertical-align: middle; margin-left: 4px;
}
.pct-bar-fill { height: 100%; border-radius: 3px; transition: width 0.5s; }

/* === Rekap Bulanan Grid === */
.rekap-bulan-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0.6rem;
}
.bulan-card {
    background: #fff; border-radius: 12px; padding: 0.7rem 0.8rem;
    border: 1px solid #f1f5f9; position: relative; overflow: hidden;
    transition: all 0.3s ease; cursor: pointer; text-decoration: none; color: inherit;
    display: block;
}
.bulan-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: var(--accent, #e2e8f0);
}
.bulan-card:hover {
    transform: translateY(-2px); box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    border-color: var(--accent, #e2e8f0);
}
.bulan-card.active {
    border-color: #059669; background: #f0fdf4;
    box-shadow: 0 0 0 2px rgba(5,150,105,0.15);
}
.bulan-card .bulan-name {
    font-size: 0.7rem; font-weight: 700; color: #475569;
    text-transform: uppercase; letter-spacing: 0.3px;
}
.bulan-card .bulan-stats {
    display: flex; gap: 0.5rem; margin-top: 0.4rem; flex-wrap: wrap;
}
.bulan-card .bs {
    font-size: 0.65rem; font-weight: 600; display: flex; align-items: center; gap: 2px;
}
.bulan-card .bs.total { color: #64748b; }
.bulan-card .bs.hadir { color: #16a34a; }
.bulan-card .bs.sakit { color: #eab308; }
.bulan-card .bs.izin { color: #f97316; }
.bulan-card .bs.alpha { color: #ef4444; }
.bulan-card .bs-keterangan {
    font-size: 0.6rem; color: #94a3b8; margin-top: 0.2rem;
}
.bulan-card .bs-bar {
    height: 4px; border-radius: 2px; background: #f1f5f9;
    margin-top: 0.4rem; overflow: hidden;
}
.bulan-card .bs-bar-fill { height: 100%; border-radius: 2px; background: #16a34a; }

/* === Grand Total Footer === */
.grand-total {
    background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
    border-radius: 12px; padding: 0.8rem 1rem; margin-top: 0.8rem;
    border: 1px solid #bbf7d0;
}
.grand-total .gt-label {
    font-size: 0.7rem; font-weight: 600; color: #475569;
    text-transform: uppercase; letter-spacing: 0.3px;
}
.grand-total .gt-value {
    font-size: 1.1rem; font-weight: 800; line-height: 1;
}

/* === Section Header === */
.section-header {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 0.8rem;
}
.section-header h5 {
    font-size: 0.9rem; font-weight: 700; color: #1e293b; margin: 0;
}

/* === Print Header (hidden on screen) === */
.print-header { display: none; }
.print-footer { display: none; }

/* === Responsive === */
@media (max-width: 991px) {
    .rekap-bulan-grid { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 767px) {
    .rekap-bulan-grid { grid-template-columns: repeat(2, 1fr); }
    .page-hero { padding: 1rem 1.2rem; }
    .page-hero h4 { font-size: 1rem; }
}
@media (max-width: 575px) {
    .rekap-bulan-grid { grid-template-columns: 1fr 1fr; }
    .bulan-card .bulan-stats { gap: 0.3rem; }
}

/* ═══════════════════════════════════════════════
   PRINT STYLES
   ═══════════════════════════════════════════════ */

/* Hide everything by default in print */
@media print {
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    body { background: #fff !important; margin: 0; padding: 0; font-size: 11px; }

    /* Hide screen-only elements */
    .no-print, .sidebar, .sidebar-overlay, .sidebar-toggle,
    .navbar, footer, .fab-container, .page-search,
    .page-hero, .section-header,
    .stat-card, .rekap-bulan-grid, .grand-total,
    .bg-overlay, .animated-bg, .ticker-bar { display: none !important; }

    /* Show print-only elements */
    .print-header { display: block !important; }
    .print-detail-title { display: block !important; }

    /* Page margins */
    @page {
        size: A4 landscape;
        margin: 15mm 12mm 15mm 12mm;
    }

    /* Print Header / Kop Surat */
    .print-header {
        margin-bottom: 12px;
    }
    .print-kop {
        display: flex !important;
        align-items: center;
        gap: 15px;
        margin-bottom: 4px;
    }
    .print-kop-left { flex-shrink: 0; }
    .print-logo {
        width: 60px; height: 60px;
        object-fit: contain;
    }
    .print-logo-placeholder {
        width: 60px; height: 60px;
        border: 2px solid #333; display: flex;
        align-items: center; justify-content: center;
        font-size: 10px; font-weight: bold; color: #333;
    }
    .print-kop-center { text-align: center; flex: 1; }
    .print-school-name {
        font-size: 16px; font-weight: 900;
        letter-spacing: 1px; color: #000;
        margin-bottom: 2px;
    }
    .print-school-info {
        font-size: 9px; color: #333; line-height: 1.3;
    }
    .print-divider {
        border: none; border-top: 3px double #000;
        margin: 8px 0;
    }
    .print-title {
        font-size: 14px; font-weight: 800;
        text-align: center; color: #000;
        text-transform: uppercase; letter-spacing: 1px;
        margin-top: 8px;
    }
    .print-subtitle {
        font-size: 10px; text-align: center;
        color: #444; margin-top: 2px;
    }

    /* Table styling for print */
    .page-table-card {
        box-shadow: none !important;
        border: none !important;
        border-radius: 0 !important;
        animation: none !important;
        opacity: 1 !important;
    }
    .page-table-card .card-header {
        background: #f0f0f0 !important;
        border-bottom: 2px solid #000 !important;
        padding: 6px 8px !important;
        -webkit-print-color-adjust: exact;
    }
    .page-table-card .table {
        font-size: 10px !important;
    }
    .page-table-card .table thead th {
        background: #e8e8e8 !important;
        color: #000 !important;
        font-size: 9px !important;
        padding: 5px 6px !important;
        border-bottom: 2px solid #000 !important;
        border-top: 1px solid #000 !important;
        letter-spacing: 0 !important;
        text-transform: uppercase;
    }
    .page-table-card .table tbody td {
        padding: 4px 6px !important;
        border-bottom: 1px solid #ddd !important;
        font-size: 10px !important;
        color: #000 !important;
    }
    .page-table-card .table tbody tr {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
        background: transparent !important;
    }
    .page-table-card .table tbody tr:hover {
        background: transparent !important;
        transform: none !important;
    }
    .page-table-card tfoot tr {
        border-top: 2px solid #000 !important;
        background: #f0f0f0 !important;
    }
    .page-table-card tfoot td {
        font-weight: 800 !important;
        font-size: 10px !important;
    }

    /* Remove progress bars in print */
    .pct-bar { display: none !important; }

    /* Detail guru section for print */
    .detail-guru-card {
        box-shadow: none !important;
        border: 1px solid #ccc !important;
        border-radius: 0 !important;
        animation: none !important;
        opacity: 1 !important;
    }
    .detail-guru-card .card-header {
        background: #f0f0f0 !important;
        color: #000 !important;
        border-bottom: 2px solid #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .detail-guru-card .card-header .btn { display: none !important; }
    .detail-guru-card .card-body { padding: 8px !important; }
    .detail-guru-card .alert {
        border-radius: 0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .detail-guru-card .table {
        font-size: 10px !important;
    }
    .detail-guru-card .table thead th {
        background: #e8e8e8 !important;
        color: #000 !important;
        font-size: 9px !important;
        padding: 5px 6px !important;
        border-bottom: 2px solid #000 !important;
    }
    .detail-guru-card .table tbody td {
        padding: 4px 6px !important;
        border-bottom: 1px solid #ddd !important;
        font-size: 10px !important;
        color: #000 !important;
    }
    .detail-guru-card .table tbody tr {
        animation: none !important;
        opacity: 1 !important;
        background: transparent !important;
    }
    .detail-guru-card .text-center span {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    /* Print detail title */
    .print-detail-title { display: none; }

    /* Guru avatar for print */
    .guru-avatar {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
        width: 22px; height: 22px;
        font-size: 8px; border-radius: 4px;
    }

    /* Footer area for print */
    .print-footer {
        display: block !important;
        margin-top: 20px;
        page-break-inside: avoid;
    }
    .print-footer-grid {
        display: flex !important;
        justify-content: space-between;
        gap: 40px;
        margin-top: 40px;
        font-size: 11px;
    }
    .print-footer-col {
        flex: 1;
        text-align: center;
    }
    .print-footer-label {
        font-size: 10px;
        color: #333;
        margin-bottom: 40px;
    }
    .print-footer-line {
        border-top: 1px solid #000;
        width: 150px;
        margin: 0 auto;
        padding-top: 4px;
        font-size: 9px;
        color: #333;
    }

    /* Force page break before detail table if needed */
    .page-table-card { page-break-before: auto; }

    /* Detail single guru section */
    .mt-4.mb-3 { page-break-before: auto; }
    .guru-profile-card {
        box-shadow: none !important;
        border: 1px solid #000 !important;
        border-radius: 0 !important;
    }
    .guru-profile-card .card-header {
        background: #333 !important;
        color: #fff !important;
        padding: 5px 8px !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .guru-profile-card .card-body {
        padding: 8px !important;
    }
    .detail-stats .text-center {
        border: 1px solid #ddd !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .detail-table .table { font-size: 9px !important; }
    .detail-table .table thead th {
        background: #e8e8e8 !important;
        font-size: 8px !important;
        padding: 4px 5px !important;
    }
    .detail-table .table tbody td {
        padding: 3px 5px !important;
        font-size: 9px !important;
    }
    .detail-table .table tbody tr {
        background: transparent !important;
    }
    /* Status badges for print */
    .status-badge-print {
        border: 1px solid currentColor !important;
        background: transparent !important;
        padding: 1px 6px !important;
        border-radius: 3px !important;
        font-size: 8px !important;
    }
}

@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(16px); }
    to { opacity: 1; transform: translateY(0); }
}
</style>

<!-- ═══════════════════════════════════════════════ -->
<!-- PRINT HEADER (kop surat — hanya muncul saat cetak) -->
<!-- ═══════════════════════════════════════════════ -->
<div class="print-header">
    <?php
    // Ambil data sekolah untuk kop surat
    $sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
    $sekolah_nama = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
    $sekolah_alamat = $sekolah['alamat'] ?? '';
    $sekolah_kota = $sekolah['kota'] ?? '';
    $sekolah_provinsi = $sekolah['provinsi'] ?? '';
    $sekolah_telepon = $sekolah['telepon'] ?? '';
    $sekolah_website = $sekolah['website'] ?? '';
    $sekolah_kepsek = $sekolah['kepala_sekolah'] ?? '';
    $sekolah_nip = $sekolah['nip_kepsek'] ?? '';
    $sekolah_logo = '';
    if (!empty($sekolah['logo']) && file_exists(dirname(__DIR__, 2) . '/' . $sekolah['logo'])) {
        $sekolah_logo = base_url('/' . $sekolah['logo']);
    } else {
        foreach (['LOGO.png', 'logo.png', 'LOGO -.png'] as $lf) {
            if (file_exists(dirname(__DIR__, 2) . '/' . $lf)) {
                $sekolah_logo = base_url('/' . $lf);
                break;
            }
        }
    }
    ?>
    <div class="print-kop">
        <div class="print-kop-left">
            <?php if ($sekolah_logo): ?>
                <img src="<?= $sekolah_logo ?>" alt="Logo" class="print-logo">
            <?php else: ?>
                <div class="print-logo print-logo-placeholder">LOGO</div>
            <?php endif; ?>
        </div>
        <div class="print-kop-center">
            <div class="print-school-name"><?= e(strtoupper($sekolah_nama)) ?></div>
            <?php if ($sekolah_alamat): ?>
                <div class="print-school-info">
                    <?= e($sekolah_alamat) ?>
                    <?php if ($sekolah_kota): ?>, <?= e($sekolah_kota) ?><?php endif; ?>
                    <?php if ($sekolah_provinsi): ?> <?= e($sekolah_provinsi) ?><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($sekolah_telepon): ?>
                <div class="print-school-info">Telp. <?= e($sekolah_telepon) ?><?php if ($sekolah_website): ?> | <?= e($sekolah_website) ?><?php endif; ?></div>
            <?php endif; ?>
        </div>
    </div>
    <hr class="print-divider">
    <div class="print-title">REKAP ABSENSI GURU</div>
    <div class="print-subtitle">
        Bulan <?= $bulanIndo[$bulan] ?> Tahun <?= $tahun ?>
        <?php if ($ta_aktif): ?>
            &mdash; <?= e($ta_aktif['nama']) ?> Semester <?= e($ta_aktif['semester']) ?>
        <?php endif; ?>
        <?php if ($guru_filter > 0 && $guru_detail): ?>
            <br>Guru: <strong><?= e($guru_detail['nama_lengkap']) ?></strong> — NIP: <?= e($guru_detail['nip'] ?? '-') ?>
        <?php endif; ?>
    </div>
</div>

<!-- Hero -->
<div class="page-hero no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-person-check me-2"></i>Absensi Guru</h4>
            <p>
                Rekap kehadiran guru — Tahun <?= $tahun ?> · Bulan <?= $bulanIndo[$bulan] ?>
                <?php if ($guru_filter > 0 && $guru_detail): ?>
                    &middot; <strong style="color:#fff;"><?= e($guru_detail['nama_lengkap']) ?></strong>
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-person-badge-fill me-1"></i><?= $totalGuru ?> Guru</span>
            <div class="hero-actions d-flex gap-2">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/absensi/scan_guru.php') ?>" class="btn btn-light">
                    <i class="bi bi-qr-code-scan me-1"></i> Scan Guru
                </a>
                <a href="<?= base_url('/pages/absensi_guru/input.php?tanggal='.$tgl_input) ?>" class="btn btn-light">
                    <i class="bi bi-pencil-square me-1"></i> Input Absensi
                </a>
                <button onclick="window.print()" class="btn btn-warning">
                    <i class="bi bi-printer-fill me-1"></i> Print Out
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════ -->
<!-- STAT CARDS (Bulan yang dipilih) -->
<!-- ═══════════════════════════════════════════════ -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#ecfdf5; color:#059669;">
                    <i class="bi bi-person-badge-fill"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $totalGuru ?></div>
                    <div class="stat-label">Total Guru</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f0fdf4; color:#16a34a;">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#16a34a;"><?= $hadirAll ?></div>
                    <div class="stat-label">Total Hadir</div>
                    <div class="stat-pct" style="color:#16a34a;"><?= $persenHadir ?>%</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#fefce8; color:#eab308;">
                    <i class="bi bi-thermometer-half"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#eab308;"><?= $sakitAll + $izinAll ?></div>
                    <div class="stat-label">Sakit / Izin</div>
                    <div class="stat-pct" style="color:#eab308;"><?= $totalAbsensi > 0 ? round((($sakitAll + $izinAll) / $totalAbsensi) * 100, 1) : 0 ?>%</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#fef2f2; color:#ef4444;">
                    <i class="bi bi-x-circle-fill"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#ef4444;"><?= $alphaAll + $alphaTaAll ?></div>
                    <div class="stat-label">Alpha</div>
                    <div class="stat-pct" style="color:#ef4444;"><?= $persenAlpha ?>%</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════ -->
<!-- REKAP PER BULAN (12 Bulan) -->
<!-- ═══════════════════════════════════════════════ -->
<div class="section-header no-print">
    <h5><i class="bi bi-calendar3 me-2" style="color:#059669;"></i>Rekap Per Bulan — <?= $tahun ?></h5>
</div>

<div class="rekap-bulan-grid mb-3">
    <?php for ($m = 1; $m <= 12; $m++):
        $data = $rekap_bulan_data[$m] ?? null;
        $is_active = ($m == $bulan);
        $m_total = $data ? ($data['hadir'] + $data['sakit'] + $data['izin'] + $data['alpha'] + $data['alpha_ta']) : 0;
        $m_hadir = $data ? intval($data['hadir']) : 0;
        $m_sakit = $data ? intval($data['sakit']) : 0;
        $m_izin = $data ? intval($data['izin']) : 0;
        $m_alpha = $data ? (intval($data['alpha']) + intval($data['alpha_ta'])) : 0;
        $m_persen = $m_total > 0 ? round(($m_hadir / $m_total) * 100) : 0;
        // Warna aksen berdasarkan performa
        $accent = $m_total == 0 ? '#e2e8f0' : ($m_persen >= 90 ? '#16a34a' : ($m_persen >= 75 ? '#eab308' : '#ef4444'));
    ?>
    <a href="<?= base_url('/pages/absensi_guru/index.php?bulan='.$m.'&tahun='.$tahun) ?>"
       class="bulan-card <?= $is_active ? 'active' : '' ?>" style="--accent:<?= $accent ?>;">
        <div class="d-flex justify-content-between align-items-center">
            <span class="bulan-name"><?= $bulanIndo[$m] ?></span>
            <?php if ($m_total > 0): ?>
                <span class="bs total"><?= $m_persen ?>%</span>
            <?php endif; ?>
        </div>
        <?php if ($m_total > 0): ?>
        <div class="bulan-stats">
            <span class="bs hadir"><i class="bi bi-check-circle-fill"></i> <?= $m_hadir ?></span>
            <span class="bs sakit"><i class="bi bi-thermometer-half"></i> <?= $m_sakit ?></span>
            <span class="bs izin"><i class="bi bi-clock-fill"></i> <?= $m_izin ?></span>
            <span class="bs alpha"><i class="bi bi-x-circle-fill"></i> <?= $m_alpha ?></span>
        </div>
        <div class="bs-bar"><div class="bs-bar-fill" style="width:<?= $m_persen ?>%; background:<?= $accent ?>;"></div></div>
        <div class="bs-keterangan"><?= $m_total ?> catatan absensi</div>
        <?php else: ?>
        <div class="bs-keterangan" style="margin-top:0.3rem; font-style:italic;">Belum ada data</div>
        <?php endif; ?>
    </a>
    <?php endfor; ?>
</div>

<!-- Grand Total Tahunan -->
<div class="grand-total mb-3 no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <div class="gt-label">Grand Total <?= $tahun ?></div>
            <div style="font-size:0.75rem; color:#64748b;"><?= $grand_total ?> catatan absensi dari 12 bulan</div>
        </div>
        <div class="d-flex gap-3">
            <div class="text-center">
                <div class="gt-value" style="color:#16a34a;"><?= $grand_hadir ?></div>
                <div style="font-size:0.6rem; color:#94a3b8; text-transform:uppercase;">Hadir</div>
            </div>
            <div class="text-center">
                <div class="gt-value" style="color:#eab308;"><?= $grand_sakit + $grand_izin ?></div>
                <div style="font-size:0.6rem; color:#94a3b8; text-transform:uppercase;">Sakit/Izin</div>
            </div>
            <div class="text-center">
                <div class="gt-value" style="color:#ef4444;"><?= $grand_alpha + $grand_alpha_ta ?></div>
                <div style="font-size:0.6rem; color:#94a3b8; text-transform:uppercase;">Alpha</div>
            </div>
            <div class="text-center">
                <div class="gt-value" style="color:#059669;"><?= $grand_total > 0 ? round(($grand_hadir / $grand_total) * 100, 1) : 0 ?>%</div>
                <div style="font-size:0.6rem; color:#94a3b8; text-transform:uppercase;">Rata-rata Hadir</div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════ -->
<!-- FILTER + DETAIL PER GURU -->
<!-- ═══════════════════════════════════════════════ -->
<div class="card page-search">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 align-items-center flex-wrap">
            <label class="form-label mb-0 fw-semibold" style="font-size:0.78rem; color:#475569;">
                <i class="bi bi-funnel me-1"></i>Filter:
            </label>
            <select name="bulan" class="form-select form-select-sm" style="width:auto;">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $bulan == $m ? 'selected' : '' ?>>
                        <?= $bulanIndo[$m] ?>
                    </option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto;">
                <?php for ($y = date('Y')-2; $y <= date('Y')+1; $y++): ?>
                    <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select name="guru_id" class="form-select form-select-sm" style="width:auto; max-width:200px;">
                <option value="0">— Semua Guru —</option>
                <?php
                $guru_list ? $guru_list->data_seek(0) : null;
                while ($gl = $guru_list->fetch_assoc()):
                ?>
                    <option value="<?= $gl['id'] ?>" <?= $guru_filter == $gl['id'] ? 'selected' : '' ?>>
                        <?= e($gl['nama_lengkap']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Terapkan
            </button>
        </form>
    </div>
</div>

<!-- Table Detail Per Guru -->
<div class="card page-table-card">
    <div class="card-header d-flex justify-content-between align-items-center" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:0.7rem 1rem;">
        <span style="font-size:0.85rem; font-weight:700; color:#1e293b;">
            <i class="bi bi-table me-1" style="color:#059669;"></i> Detail Per Guru — <?= $bulanIndo[$bulan] ?> <?= $tahun ?>
        </span>
        <span style="font-size:0.72rem; color:#94a3b8;"><?= $totalGuru ?> guru aktif · <?= $totalAbsensi ?> catatan</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Nama Guru</th>
                        <th>NIK</th>
                        <th class="text-center">Total</th>
                        <th class="text-center" style="color:#16a34a;">Hadir</th>
                        <th class="text-center" style="color:#eab308;">Sakit</th>
                        <th class="text-center" style="color:#f97316;">Izin</th>
                        <th class="text-center" style="color:#ef4444;">Alpha</th>
                        <th class="text-center" style="color:#6b7280;">Alpha TA</th>
                        <th class="text-center">Kehadiran</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no = 1;
                    $colors = ['#059669','#0891b2','#2563eb','#7c3aed','#d946ef','#ea580c','#0d9488','#4f46e5'];
                    foreach ($rekapArr as $i => $row):
                        $color = $colors[$i % count($colors)];
                        $totalG = $row['hadir'] + $row['sakit'] + $row['izin'] + $row['alpha'] + $row['alpha_ta'];
                        $pct = $totalG > 0 ? round(($row['hadir'] / $totalG) * 100) : 0;
                        $barColor = $pct >= 90 ? '#16a34a' : ($pct >= 75 ? '#eab308' : '#ef4444');
                    ?>
                    <tr>
                        <td data-label="No" style="color:#94a3b8; font-weight:600;"><?= $no++ ?></td>
                        <td data-label="Nama Guru">
                            <div class="d-flex align-items-center gap-2">
                                <span class="guru-avatar" style="background:<?= $color ?>;">
                                    <?= strtoupper(substr($row['nama_lengkap'], 0, 2)) ?>
                                </span>
                                <a href="<?= base_url('/pages/absensi_guru/index.php?bulan='.$bulan.'&tahun='.$tahun.'&guru_id='.$row['guru_id']) ?>"
                                   style="text-decoration:none; color:#1e293b; font-weight:700;"
                                   data-hover-color="#059669" data-out-color="#1e293b"
                                   title="Lihat detail absensi">
                                    <?= e($row['nama_lengkap']) ?>
                                </a>
                            </div>
                        </td>
                        <td data-label="NIK"><code style="font-size:0.72rem; color:#64748b;"><?= e($row['nip'] ?? '-') ?></code></td>
                        <td data-label="Total" class="text-center fw-bold" style="font-size:0.95rem; color:#1e293b;"><?= $totalG ?></td>
                        <td data-label="Hadir" class="text-center">
                            <span style="font-weight:700; color:#16a34a;"><?= $row['hadir'] ?></span>
                        </td>
                        <td data-label="Sakit" class="text-center"><span style="font-weight:700; color:#eab308;"><?= $row['sakit'] ?></span></td>
                        <td data-label="Izin" class="text-center"><span style="font-weight:700; color:#f97316;"><?= $row['izin'] ?></span></td>
                        <td data-label="Alpha" class="text-center"><span style="font-weight:700; color:#ef4444;"><?= $row['alpha'] ?></span></td>
                        <td data-label="Alpha TA" class="text-center"><span style="font-weight:700; color:#6b7280;"><?= $row['alpha_ta'] ?></span></td>
                        <td data-label="Kehadiran" class="text-center">
                            <div class="d-flex align-items-center justify-content-center gap-1">
                                <div class="pct-bar" style="width:60px;">
                                    <div class="pct-bar-fill" style="width:<?= $pct ?>%; background:<?= $barColor ?>;"></div>
                                </div>
                                <span style="font-size:0.7rem; font-weight:700; color:<?= $barColor ?>;"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rekapArr)): ?>
                    <tr>
                        <td colspan="10" class="text-center py-4" style="color:#94a3b8;">
                            <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:0.5rem;"></i>
                            Belum ada data guru aktif
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rekapArr)): ?>
                <tfoot>
                    <tr style="background:linear-gradient(180deg, #f8fafc, #f1f5f9); font-weight:700;">
                        <td colspan="3" class="text-end" style="color:#1e293b; font-size:0.78rem;">
                            <i class="bi bi-calculator me-1"></i> TOTAL
                        </td>
                        <td class="text-center" style="color:#1e293b; font-size:0.95rem;"><?= $totalAbsensi ?></td>
                        <td class="text-center" style="color:#16a34a;"><?= $hadirAll ?></td>
                        <td class="text-center" style="color:#eab308;"><?= $sakitAll ?></td>
                        <td class="text-center" style="color:#f97316;"><?= $izinAll ?></td>
                        <td class="text-center" style="color:#ef4444;"><?= $alphaAll ?></td>
                        <td class="text-center" style="color:#6b7280;"><?= $alphaTaAll ?></td>
                        <td class="text-center" style="color:#059669;"><?= $persenHadir ?>%</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════ -->
<!-- DETAIL HARIAN SATU GURU (jika guru dipilih) -->
<!-- ═══════════════════════════════════════════════ -->
<?php if ($guru_filter > 0 && $guru_detail): ?>
<!-- Print-only title for detail section -->
<div class="print-detail-title" style="text-align:center; margin-bottom:8px;">
    <div style="font-size:14px; font-weight:900; text-transform:uppercase; letter-spacing:1px;">
        LAPORAN ABSENSI GURU — <?= $bulanIndo[$bulan] ?> <?= $tahun ?>
    </div>
    <div style="font-size:10px; color:#444; margin-top:2px;">
        Guru: <?= e($guru_detail['nama_lengkap']) ?>
        <?php if (!empty($guru_detail['nip'])): ?>
            · NIP: <?= e($guru_detail['nip']) ?>
        <?php endif; ?>
        · Dicetak: <?= date('d M Y') ?>
    </div>
    <hr style="border:none; border-top:2px solid #000; margin:6px 0;">
</div>

<div class="mt-4 mb-3">
    <!-- Guru Profile Card -->
    <div class="card mb-3 detail-guru-card" style="border:none; border-radius:14px; overflow:hidden; box-shadow:0 2px 16px rgba(0,0,0,0.06);">
        <div class="card-header d-flex justify-content-between align-items-center" style="background:linear-gradient(135deg, #059669, #10b981); color:#fff; padding:0.8rem 1rem;">
            <span style="font-size:0.85rem; font-weight:700;">
                <i class="bi bi-person-badge me-1"></i> Detail Absensi — <?= e($guru_detail['nama_lengkap']) ?>
            </span>
            <div class="d-flex align-items-center gap-2">
                <span style="font-size:0.72rem; opacity:0.85;">
                    NIP: <?= e($guru_detail['nip'] ?? '-') ?>
                    <?php if (!empty($guru_detail['mata_kuliah'])): ?>
                        &middot; <?= e($guru_detail['mata_kuliah']) ?>
                    <?php endif; ?>
                </span>
                <button data-fn="printDetailGuru" data-hover-bg="#fff" data-hover-color="#059669" data-out-bg="rgba(255,255,255,0.2)" data-out-color="#fff" class="btn btn-sm no-print" style="background:rgba(255,255,255,0.2); color:#fff; border:1.5px solid rgba(255,255,255,0.35); border-radius:8px; font-size:0.7rem; font-weight:700; padding:0.3rem 0.7rem; cursor:pointer; transition:all 0.2s;">
                    <i class="bi bi-printer-fill me-1"></i> Print
                </button>
            </div>
        </div>
        <div class="card-body p-3">
            <!-- Peringatan Hari Kosong -->
            <?php if ($guru_detail_stats['hari_missing'] > 0): ?>
            <div class="alert d-flex align-items-center gap-2 mb-3" style="background:#fef2f2; border:1.5px solid #fca5a5; border-radius:10px; padding:0.7rem 1rem; margin-bottom:1rem;">
                <div style="width:36px; height:36px; border-radius:8px; background:#fee2e2; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <i class="bi bi-exclamation-triangle-fill" style="color:#ef4444; font-size:1rem;"></i>
                </div>
                <div>
                    <div style="font-size:0.8rem; font-weight:700; color:#991b1b;">
                        <?= $guru_detail_stats['hari_missing'] ?> hari belum diisi absensi!
                    </div>
                    <div style="font-size:0.68rem; color:#b91c1c;">
                        Hari kerja: <?= $guru_detail_stats['hari_kerja'] ?> hari &middot;
                        Sudah terisi: <?= $guru_detail_stats['hari_terisi'] ?> hari &middot;
                        <strong>Belum diisi: <?= $guru_detail_stats['hari_missing'] ?> hari</strong>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="alert d-flex align-items-center gap-2 mb-3" style="background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:0.7rem 1rem; margin-bottom:1rem;">
                <div style="width:36px; height:36px; border-radius:8px; background:#dcfce7; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <i class="bi bi-check-circle-fill" style="color:#16a34a; font-size:1rem;"></i>
                </div>
                <div>
                    <div style="font-size:0.8rem; font-weight:700; color:#166534;">
                        Lengkap! Semua hari kerja sudah terisi.
                    </div>
                    <div style="font-size:0.68rem; color:#15803d;">
                        Total <?= $guru_detail_stats['hari_kerja'] ?> hari kerja sudah terisi semua.
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Stats Ringkas -->
            <div class="row g-2 mb-3">
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:#f0fdf4;">
                        <div style="font-size:1.2rem; font-weight:800; color:#16a34a;"><?= $guru_detail_stats['hadir'] ?></div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Hadir</div>
                    </div>
                </div>
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:#fefce8;">
                        <div style="font-size:1.2rem; font-weight:800; color:#eab308;"><?= $guru_detail_stats['sakit'] ?></div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Sakit</div>
                    </div>
                </div>
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:#fff7ed;">
                        <div style="font-size:1.2rem; font-weight:800; color:#f97316;"><?= $guru_detail_stats['izin'] ?></div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Izin</div>
                    </div>
                </div>
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:#fef2f2;">
                        <div style="font-size:1.2rem; font-weight:800; color:#ef4444;"><?= $guru_detail_stats['alpha'] ?></div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Alpha</div>
                    </div>
                </div>
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:<?= $guru_detail_stats['hari_missing'] > 0 ? '#fef2f2' : '#f8fafc' ?>;">
                        <div style="font-size:1.2rem; font-weight:800; color:<?= $guru_detail_stats['hari_missing'] > 0 ? '#ef4444' : '#6b7280' ?>;"><?= $guru_detail_stats['hari_missing'] ?></div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Belum Diisi</div>
                    </div>
                </div>
                <div class="col-4 col-md-2">
                    <div class="text-center p-2 rounded" style="background:<?= $guru_detail_stats['persen'] >= 90 ? '#f0fdf4' : ($guru_detail_stats['persen'] >= 75 ? '#fefce8' : '#fef2f2') ?>;">
                        <div style="font-size:1.2rem; font-weight:800; color:<?= $guru_detail_stats['persen'] >= 90 ? '#16a34a' : ($guru_detail_stats['persen'] >= 75 ? '#eab308' : '#ef4444') ?>;"><?= $guru_detail_stats['persen'] ?>%</div>
                        <div style="font-size:0.65rem; color:#64748b; text-transform:uppercase;">Kehadiran</div>
                    </div>
                </div>
            </div>

            <!-- Tabel Harian -->
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:0.78rem;">
                    <thead>
                        <tr style="background:#f8fafc;">
                            <th style="width:35px; font-size:0.68rem;">No</th>
                            <th style="font-size:0.68rem;">Tanggal</th>
                            <th style="font-size:0.68rem;">Hari</th>
                            <th class="text-center" style="font-size:0.68rem;">Status</th>
                            <th style="font-size:0.68rem;">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no_h = 1;
                        $hari_indo = ['Sun'=>'Minggu','Mon'=>'Senin','Tue'=>'Selasa','Wed'=>'Rabu','Thu'=>'Kamis','Fri'=>'Jumat','Sat'=>'Sabtu'];
                        foreach ($guru_detail_data as $hd):
                            $status_colors = [
                                'hadir' => ['bg' => '#f0fdf4', 'text' => '#16a34a', 'label' => 'Hadir', 'icon' => 'check-circle-fill'],
                                'sakit' => ['bg' => '#fefce8', 'text' => '#eab308', 'label' => 'Sakit', 'icon' => 'thermometer-half'],
                                'izin'  => ['bg' => '#fff7ed', 'text' => '#f97316', 'label' => 'Izin',  'icon' => 'clock-fill'],
                                'alpha' => ['bg' => '#fef2f2', 'text' => '#ef4444', 'label' => 'Alpha', 'icon' => 'x-circle-fill'],
                                'alpha_ta' => ['bg' => '#f8fafc', 'text' => '#6b7280', 'label' => 'Alpha TA', 'icon' => 'dash-circle-fill'],
                                'belum_diisi' => ['bg' => '#fef2f2', 'text' => '#dc2626', 'label' => 'Belum Diisi', 'icon' => 'exclamation-triangle-fill'],
                                'tidak_ada' => ['bg' => '#fafafa', 'text' => '#cbd5e1', 'label' => '-', 'icon' => 'dash'],
                            ];
                            $sc = $status_colors[$hd['status']] ?? $status_colors['tidak_ada'];
                        ?>
                        <tr style="background:<?= $sc['bg'] ?>;">
                            <td style="color:#94a3b8; font-weight:600;"><?= $no_h++ ?></td>
                            <td style="font-weight:600;"><?= date('d M Y', strtotime($hd['tanggal'])) ?></td>
                            <td style="color:#64748b;"><?= $hari_indo[$hd['nama_hari']] ?? $hd['nama_hari'] ?></td>
                            <td class="text-center">
                                <span style="background:<?= $sc['bg'] ?>; color:<?= $sc['text'] ?>; font-weight:700; font-size:0.72rem; padding:3px 10px; border-radius:6px; display:inline-flex; align-items:center; gap:3px;">
                                    <i class="bi bi-<?= $sc['icon'] ?>" style="font-size:0.7rem;"></i>
                                    <?= $sc['label'] ?>
                                </span>
                            </td>
                            <td style="color:#64748b; font-size:0.72rem;"><?= e($hd['keterangan'] ?: '-') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($guru_detail_data)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-3" style="color:#94a3b8;">
                                <i class="bi bi-calendar-x" style="font-size:1.5rem; display:block; margin-bottom:0.3rem;"></i>
                                Tidak ada hari kerja di bulan ini
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════ -->
<!-- PRINT FOOTER (tanda tangan — hanya muncul saat cetak) -->
<!-- ═══════════════════════════════════════════════ -->
<div class="print-footer">
    <div class="print-footer-grid">
        <div class="print-footer-col">
            <div class="print-footer-label">Mengetahui,<br>Kepala <?= e($sekolah_nama) ?></div>
            <div class="print-footer-line">
                <?= e($sekolah_kepsek) ?>
                <?php if ($sekolah_nip): ?>
                    <br>NIP. <?= e($sekolah_nip) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="print-footer-col">
            <div class="print-footer-label">Tata Usaha</div>
            <div class="print-footer-line">&nbsp;</div>
        </div>
        <div class="print-footer-col">
            <div class="print-footer-label">
                <?= $bulanIndo[$bulan] ?> <?= $tahun ?><br>
                Dicetak pada tanggal <?= date('d M Y') ?>
                <?php if ($guru_filter > 0 && $guru_detail): ?>
                    <br>Guru: <?= e($guru_detail['nama_lengkap']) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function printDetailGuru() {
    // Hide screen-only elements temporarily
    const hideEls = document.querySelectorAll('.page-hero, .stat-card, .rekap-bulan-grid, .grand-total, .page-search, .section-header, .ticker-bar');
    hideEls.forEach(el => el.style.display = 'none');
    // Show print detail title
    const printTitle = document.querySelector('.print-detail-title');
    if (printTitle) printTitle.style.display = 'block';
    window.print();
    setTimeout(() => {
        hideEls.forEach(el => el.style.display = '');
        if (printTitle) printTitle.style.display = '';
    }, 500);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
