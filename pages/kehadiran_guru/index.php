<?php
$page_title = 'Daftar Kehadiran Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Filter
$bulan = (int)($_GET['bulan'] ?? date('m'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
$filter_status = $_GET['status'] ?? '';

// Rentang tanggal (opsional, prioritas jika diisi)
$dari = $_GET['dari'] ?? '';
$sampai = $_GET['sampai'] ?? '';

// Validasi input
if ($bulan < 1 || $bulan > 12) $bulan = (int)date('m');
if ($tahun < 2020 || $tahun > (int)date('Y')+1) $tahun = (int)date('Y');
if (!in_array($filter_status, ['', 'sakit', 'izin', 'alpha', 'alpha_ta'])) $filter_status = '';

// Validasi tanggal
if ($dari && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) $dari = '';
if ($sampai && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) $sampai = '';
$gunakan_rentang = ($dari !== '' && $sampai !== '');

// Query rekap kehadiran guru (sakit, izin, alpha)
$sql = "SELECT a.*, g.nama_lengkap AS nama_guru, g.nip, g.email, g.no_hp
        FROM absensi_guru a
        JOIN guru g ON a.guru_id = g.id
        WHERE a.status IN ('sakit','izin','alpha','alpha_ta')";
$params = [];
$types = '';

if ($gunakan_rentang) {
    $sql .= " AND a.tanggal BETWEEN ? AND ?";
    $params[] = $dari;
    $params[] = $sampai;
    $types .= 'ss';
} else {
    $sql .= " AND MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ?";
    $params[] = $bulan;
    $params[] = $tahun;
    $types .= 'ii';
}

if ($filter_status && in_array($filter_status, ['sakit','izin','alpha','alpha_ta'])) {
    $sql .= " AND a.status = ?";
    $params[] = $filter_status;
    $types .= 's';
}

$sql .= " ORDER BY a.tanggal DESC, g.nama_lengkap ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$kehadiran = [];
while ($row = $result->fetch_assoc()) {
    $kehadiran[] = $row;
}
$stmt->close();

$total = count($kehadiran);

// Stats (ikut filter jika ada)
$statSql = "SELECT status, COUNT(*) as cnt FROM absensi_guru WHERE status IN ('sakit','izin','alpha','alpha_ta')";
$statParams = [];
$statTypes = '';
if ($gunakan_rentang) {
    $statSql .= " AND tanggal BETWEEN ? AND ?";
    $statParams[] = $dari;
    $statParams[] = $sampai;
    $statTypes .= 'ss';
} else {
    $statSql .= " AND MONTH(tanggal)=? AND YEAR(tanggal)=?";
    $statParams[] = $bulan;
    $statParams[] = $tahun;
    $statTypes .= 'ii';
}
if ($filter_status && in_array($filter_status, ['sakit','izin','alpha','alpha_ta'])) {
    $statSql .= " AND status = ?";
    $statParams[] = $filter_status;
    $statTypes .= 's';
}
$statSql .= " GROUP BY status";
$stats = $conn->prepare($statSql);
$stats->bind_param($statTypes, ...$statParams);
$stats->execute();
$statResult = $stats->get_result();
$statCounts = ['sakit'=>0, 'izin'=>0, 'alpha'=>0, 'alpha_ta'=>0];
while ($sr = $statResult->fetch_assoc()) {
    $statCounts[$sr['status']] = $sr['cnt'];
}
$stats->close();

$totalAll = array_sum($statCounts);

if ($gunakan_rentang) {
    $periodeLabel = date('d M Y', strtotime($dari)) . ' – ' . date('d M Y', strtotime($sampai));
} else {
    $periodeLabel = date('F Y', mktime(0,0,0,$bulan,1));
}
$bulanNama = $periodeLabel;

// Data sekolah untuk TTD
$sekolah = $conn->query("SELECT nama_sekolah, kota, kepala_sekolah, nip_kepsek FROM sekolah LIMIT 1")->fetch_assoc();
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT Salsabila';
$kota_sekolah = $sekolah['kota'] ?? '';
$kepsek_nama = $sekolah['kepala_sekolah'] ?? '-';
$kepsek_nip = $sekolah['nip_kepsek'] ?? '-';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
:root {
    --kg-primary: #dc2626;
    --kg-primary-light: #fca5a5;
    --kg-bg: #fef2f2;
    --kg-card: #ffffff;
    --kg-text: #1e293b;
    --kg-muted: #64748b;
    --kg-border: #fecaca;
}
body { background: var(--kg-bg) !important; min-height: 100vh; }

/* ═══════ HERO ═══════ */
.kg-hero {
    position: relative;
    background: linear-gradient(135deg, #991b1b 0%, #dc2626 35%, #ef4444 65%, #f87171 100%);
    border-radius: 0 0 2rem 2rem;
    padding: 2rem 1.5rem 3rem;
    margin: -0.5rem -15px 0;
    overflow: hidden;
}
.kg-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image:
        radial-gradient(circle at 25% 50%, rgba(255,255,255,0.08) 0%, transparent 50%),
        radial-gradient(circle at 75% 20%, rgba(255,255,255,0.06) 0%, transparent 40%);
    z-index: 1;
}
.kg-hero .orb { position: absolute; border-radius: 50%; filter: blur(60px); opacity: 0.35; }
.kg-hero .orb-1 { width: 220px; height: 220px; background: rgba(252,165,165,0.5); top: -70px; right: -40px; animation: kgFloat 10s ease-in-out infinite; }
.kg-hero .orb-2 { width: 160px; height: 160px; background: rgba(254,202,202,0.4); bottom: -50px; left: 8%; animation: kgFloat 12s ease-in-out infinite reverse; }
.kg-hero .orb-3 { width: 100px; height: 100px; background: rgba(248,113,113,0.3); top: 25%; left: 50%; animation: kgFloat 14s ease-in-out infinite 2s; }
@keyframes kgFloat { 0%,100%{transform:translate(0,0) scale(1)} 33%{transform:translate(18px,-22px) scale(1.06)} 66%{transform:translate(-12px,18px) scale(0.94)} }

.kg-hero-content { position: relative; z-index: 5; max-width: 1200px; margin: 0 auto; }
.kg-hero-brand { display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem; }
.kg-hero-logo {
    width: 50px; height: 50px;
    background: rgba(255,255,255,0.15); backdrop-filter: blur(20px);
    border: 1.5px solid rgba(255,255,255,0.25); border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    box-shadow: 0 8px 30px rgba(0,0,0,0.15); font-size: 1.5rem;
    transition: transform 0.4s;
}
.kg-hero-logo:hover { transform: scale(1.08) rotate(-3deg); }

.kg-hero h1 { color: #fff; font-weight: 900; font-size: 1.4rem; margin: 0; letter-spacing: -0.5px; text-shadow: 0 2px 10px rgba(0,0,0,0.1); }
.kg-hero h1 i { margin-right: 0.3rem; animation: kgPulse 3s ease-in-out infinite; display: inline-block; }
@keyframes kgPulse { 0%,100%{transform:scale(1)} 50%{transform:scale(1.1)} }
.kg-hero-sub { color: rgba(255,255,255,0.75); font-size: 0.75rem; margin: 0.2rem 0 0; }

/* Stats */
.kg-hero-stats { display: flex; gap: 0.5rem; margin-top: 1rem; flex-wrap: wrap; }
.kg-hero-stat {
    background: rgba(255,255,255,0.12); backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.18); border-radius: 12px;
    padding: 0.6rem 1rem; min-width: 90px; transition: all 0.3s;
}
.kg-hero-stat:hover { background: rgba(255,255,255,0.2); transform: translateY(-2px); }
.kg-hero-stat-num { font-size: 1.2rem; font-weight: 900; color: #fff; line-height: 1; }
.kg-hero-stat-label { font-size: 0.55rem; color: rgba(255,255,255,0.6); text-transform: uppercase; letter-spacing: 0.8px; font-weight: 700; margin-top: 0.15rem; }

/* Filter */
.kg-filter-wrap { max-width: 1200px; margin: 0 auto; padding: 0 1.5rem; }
.kg-filter {
    background: var(--kg-card); border-radius: 14px; padding: 0.6rem 0.8rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
    display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;
}
.kg-filter-label { font-size: 0.65rem; font-weight: 800; color: var(--kg-muted); text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 0.3rem; white-space: nowrap; }
.kg-filter-label i { color: var(--kg-primary); font-size: 0.7rem; }
.kg-filter .form-select {
    border: 1.5px solid var(--kg-border); border-radius: 10px; font-size: 0.72rem;
    padding: 0.4rem 2rem 0.4rem 0.7rem; background: #fef2f2; color: var(--kg-text);
    transition: all 0.25s; min-width: 140px; font-weight: 600; cursor: pointer;
}
.kg-filter .form-select:focus { border-color: var(--kg-primary); box-shadow: 0 0 0 3px rgba(220,38,38,0.1); background: #fff; }
.kg-filter-reset {
    background: #f1f5f9; color: var(--kg-muted); border: 1.5px solid #e2e8f0;
    border-radius: 10px; padding: 0.35rem 0.7rem; font-size: 0.65rem; font-weight: 700;
    text-decoration: none; display: inline-flex; align-items: center; gap: 0.3rem;
    transition: all 0.25s; white-space: nowrap;
}
.kg-filter-reset:hover { background: var(--kg-primary); color: #fff; border-color: var(--kg-primary); text-decoration: none; }

/* Status cards */
.kg-status-row {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 0.6rem; max-width: 1200px; margin: -1.5rem auto 0.8rem; padding: 0 1.5rem;
    position: relative; z-index: 10;
}
.kg-status-card {
    background: var(--kg-card); border-radius: 14px; padding: 0.7rem 0.8rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid rgba(0,0,0,0.04);
    display: flex; align-items: center; gap: 0.6rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1); text-decoration: none;
    position: relative; overflow: hidden; cursor: pointer;
}
.kg-status-card::after {
    content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 3px;
    border-radius: 0 0 14px 14px; transform: scaleX(0); transition: transform 0.3s; transform-origin: left;
}
.kg-status-card:hover { transform: translateY(-3px); box-shadow: 0 8px 30px rgba(0,0,0,0.1); text-decoration: none; }
.kg-status-card:hover::after { transform: scaleX(1); }
.kg-status-card.active { border-color: var(--kg-primary); box-shadow: 0 4px 20px rgba(220,38,38,0.15); }
.kg-status-card.active::after { transform: scaleX(1); }

.kg-status-icon {
    width: 36px; height: 36px; border-radius: 10px; display: flex;
    align-items: center; justify-content: center; font-size: 0.9rem; flex-shrink: 0;
    transition: transform 0.3s;
}
.kg-status-card:hover .kg-status-icon { transform: scale(1.12) rotate(-5deg); }
.kg-status-num { font-size: 1.15rem; font-weight: 900; color: var(--kg-text); line-height: 1; }
.kg-status-lbl { font-size: 0.55rem; color: var(--kg-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }

/* Table */
.kg-table-wrap { max-width: 1200px; margin: 0 auto; padding: 0 1.5rem; }
.kg-card {
    background: var(--kg-card); border-radius: 16px;
    box-shadow: 0 2px 16px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
    overflow: hidden; position: relative;
}
.kg-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: linear-gradient(90deg, #dc2626, #ef4444, #f87171, #fca5a5, #dc2626);
    background-size: 200% 100%; animation: kgGrad 5s linear infinite;
}
@keyframes kgGrad { 0%{background-position:0% 50%} 100%{background-position:200% 50%} }

.kg-card-head {
    padding: 0.8rem 1rem 0.7rem; display: flex; align-items: center;
    justify-content: space-between; border-bottom: 1px solid #f1f5f9;
}
.kg-card-head h5 { font-size: 0.8rem; font-weight: 800; color: var(--kg-text); margin: 0; display: flex; align-items: center; gap: 0.5rem; }
.kg-card-head h5 i { color: var(--kg-primary); }
.kg-badge { background: linear-gradient(135deg, var(--kg-primary), #ef4444); color: #fff; font-size: 0.55rem; padding: 3px 8px; border-radius: 10px; font-weight: 800; }

.kg-table { margin: 0; font-size: 0.73rem; }
.kg-table thead th {
    background: #fef2f2; color: var(--kg-muted); font-weight: 800;
    font-size: 0.58rem; text-transform: uppercase; letter-spacing: 1px;
    padding: 0.6rem 0.8rem; border-bottom: 2px solid var(--kg-border); white-space: nowrap;
}
.kg-table tbody td { padding: 0.6rem 0.8rem; vertical-align: middle; border-bottom: 1px solid #fef2f2; color: var(--kg-text); }
.kg-table tbody tr { transition: all 0.3s cubic-bezier(.4,0,.2,1); position: relative; }
.kg-table tbody tr:hover { background: linear-gradient(90deg, rgba(220,38,38,0.03), rgba(239,68,68,0.015), transparent); }
.kg-table tbody tr:hover td:first-child::before {
    content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px;
    background: linear-gradient(180deg, var(--kg-primary), #f87171); border-radius: 0 3px 3px 0;
}
.kg-table tbody tr:last-child td { border-bottom: none; }

.kg-row-num {
    width: 26px; height: 26px; background: linear-gradient(135deg, #fef2f2, #fecaca);
    border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.6rem; font-weight: 900; color: var(--kg-primary);
}

/* Status pill */
.kg-status-pill {
    display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.25rem 0.65rem;
    border-radius: 10px; font-size: 0.65rem; font-weight: 800; white-space: nowrap;
}
.kg-status-pill.sakit { background: linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e; border:1px solid rgba(245,158,11,0.15); }
.kg-status-pill.izin { background: linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1e40af; border:1px solid rgba(59,130,246,0.15); }
.kg-status-pill.alpha, .kg-status-pill.alpha_ta { background: linear-gradient(135deg,#fecaca,#fca5a5); color:#991b1b; border:1px solid rgba(220,38,38,0.15); }

/* Date */
.kg-date { display: inline-flex; align-items: center; gap: 0.3rem; font-size: 0.65rem; font-weight: 600; color: var(--kg-muted); white-space: nowrap; }
.kg-date i { font-size: 0.6rem; color: var(--kg-primary-light); }

/* Guru */
.kg-guru { display: flex; align-items: center; gap: 0.4rem; }
.kg-guru-avatar {
    width: 26px; height: 26px; border-radius: 50%; display: flex;
    align-items: center; justify-content: center; font-size: 0.5rem;
    font-weight: 900; color: #fff; flex-shrink: 0;
}
.kg-guru-name { font-size: 0.68rem; font-weight: 600; }
.kg-guru-nip { font-size: 0.58rem; color: var(--kg-muted); }

/* Keterangan */
.kg-ket { font-size: 0.65rem; color: var(--kg-muted); max-width: 200px; }

/* Aksi */
.kg-aksi { display: flex; gap: 0.3rem; align-items: center; }
.kg-btn-del {
    width: 28px; height: 28px; border: none; border-radius: 8px; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; font-size: 0.7rem;
    background: linear-gradient(135deg, #fef2f2, #fee2e2); color: #dc2626;
    border: 1.5px solid #fecaca; transition: all 0.3s cubic-bezier(.4,0,.2,1);
    position: relative; overflow: hidden;
}
.kg-btn-del::before {
    content: ''; position: absolute; inset: 0;
    background: linear-gradient(135deg, #dc2626, #ef4444);
    opacity: 0; transition: opacity 0.3s; border-radius: 7px;
}
.kg-btn-del:hover { transform: translateY(-2px) scale(1.08); box-shadow: 0 4px 15px rgba(220,38,38,0.3); border-color: #f87171; }
.kg-btn-del:hover::before { opacity: 1; }
.kg-btn-del:hover i { color: #fff; position: relative; z-index: 1; }
.kg-btn-del i { position: relative; z-index: 1; transition: color 0.3s; }

/* Confirm modal */
.kg-confirm-overlay {
    position: fixed; inset: 0; background: rgba(0,0,0,0.5); backdrop-filter: blur(4px);
    z-index: 9999; display: flex; align-items: center; justify-content: center;
    opacity: 0; visibility: hidden; transition: all 0.3s;
}
.kg-confirm-overlay.show { opacity: 1; visibility: visible; }
.kg-confirm-box {
    background: #fff; border-radius: 16px; padding: 1.5rem; width: 340px; max-width: 90vw;
    box-shadow: 0 20px 60px rgba(0,0,0,0.2); transform: scale(0.9) translateY(20px);
    transition: transform 0.3s cubic-bezier(.4,0,.2,1); text-align: center;
}
.kg-confirm-overlay.show .kg-confirm-box { transform: scale(1) translateY(0); }
.kg-confirm-icon {
    width: 56px; height: 56px; border-radius: 50%; margin: 0 auto 0.8rem;
    display: flex; align-items: center; justify-content: center; font-size: 1.5rem;
    background: linear-gradient(135deg, #fef2f2, #fee2e2); color: #dc2626;
}
.kg-confirm-title { font-size: 0.9rem; font-weight: 900; color: #1e293b; margin-bottom: 0.3rem; }
.kg-confirm-desc { font-size: 0.72rem; color: #64748b; margin-bottom: 1rem; line-height: 1.5; }
.kg-confirm-name { font-weight: 800; color: #dc2626; }
.kg-confirm-actions { display: flex; gap: 0.5rem; justify-content: center; }
.kg-confirm-cancel {
    background: #f1f5f9; color: #64748b; border: 1.5px solid #e2e8f0; border-radius: 10px;
    padding: 0.45rem 1rem; font-size: 0.7rem; font-weight: 700; cursor: pointer; transition: all 0.2s;
}
.kg-confirm-cancel:hover { background: #e2e8f0; color: #1e293b; }
.kg-confirm-ok {
    background: linear-gradient(135deg, #dc2626, #ef4444); color: #fff; border: none;
    border-radius: 10px; padding: 0.45rem 1rem; font-size: 0.7rem; font-weight: 700;
    cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 0.3rem;
}
.kg-confirm-ok:hover { transform: translateY(-1px); box-shadow: 0 4px 15px rgba(220,38,38,0.3); }

/* Toast */
.kg-toast {
    position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 99999;
    background: #fff; border-radius: 12px; padding: 0.7rem 1rem;
    box-shadow: 0 8px 30px rgba(0,0,0,0.12); border-left: 4px solid #22c55e;
    display: flex; align-items: center; gap: 0.5rem;
    transform: translateX(120%); transition: transform 0.4s cubic-bezier(.4,0,.2,1);
    font-size: 0.72rem; font-weight: 700; color: #1e293b;
}
.kg-toast.show { transform: translateX(0); }
.kg-toast.error { border-left-color: #dc2626; }
.kg-toast-icon { font-size: 1rem; }

/* Empty */
.kg-empty { padding: 3rem 1.5rem; text-align: center; }
.kg-empty-icon {
    width: 80px; height: 80px; background: linear-gradient(135deg, #fef2f2, #fecaca);
    border-radius: 50%; display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1rem; font-size: 2rem; color: var(--kg-primary);
    animation: kgBounce 2s ease-in-out infinite;
}
@keyframes kgBounce { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-8px)} }
.kg-empty h5 { font-weight: 900; font-size: 0.95rem; color: var(--kg-text); margin-bottom: 0.3rem; }
.kg-empty p { color: var(--kg-muted); font-size: 0.75rem; }

/* Print button */
.kg-btn-print {
    background: rgba(255,255,255,0.15); backdrop-filter: blur(10px);
    color: #fff; border: 1.5px solid rgba(255,255,255,0.25);
    border-radius: 12px; padding: 0.5rem 1.2rem; font-weight: 800; font-size: 0.75rem;
    display: inline-flex; align-items: center; gap: 0.4rem; transition: all 0.3s; cursor: pointer;
}
.kg-btn-print:hover { background: #fff; color: var(--kg-primary); transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
.kg-btn-print i { font-size: 0.9rem; }

/* Print header */
.kg-print-header { display: none; }

/* TTD Section */
.kg-ttd { display: none; }
.kg-ttd-container {
    max-width: 1200px; margin: 0 auto; padding: 0 2rem;
    font-size: 0.75rem; color: #1e293b;
    display: flex; justify-content: flex-end;
}
.kg-ttd-box {
    width: 280px; text-align: center;
}
.kg-ttd-label { font-weight: 800; font-size: 0.8rem; margin-bottom: 0.2rem; }
.kg-ttd-sublabel { font-weight: 700; font-size: 0.72rem; color: #475569; }
.kg-ttd-space { height: 60px; }
.kg-ttd-name { font-weight: 700; font-size: 0.75rem; margin-top: 0.2rem; }
.kg-ttd-nip { font-size: 0.68rem; color: #64748b; margin-top: 0.15rem; }
.kg-ttd-date { font-size: 0.72rem; color: #475569; margin-bottom: 0.5rem; }

@media print {
    .kg-hero, .kg-status-row, .kg-filter-wrap, .kg-footer, .kg-btn-print { display: none !important; }
    .kg-card { box-shadow: none !important; border: 1px solid #ddd !important; border-radius: 0 !important; margin: 0 !important; }
    .kg-card::before { display: none !important; }
    .kg-table tbody tr { opacity: 1 !important; animation: none !important; }
    .kg-aksi { display: none !important; }
    th:last-child { display: none !important; }
    td:last-child { display: none !important; }
    body { background: #fff !important; }
    .kg-print-header { display: block !important; text-align: center; margin-bottom: 1rem; padding-bottom: 0.8rem; border-bottom: 2px solid #1e293b; }
    .kg-print-header h2 { font-size: 1rem; font-weight: 900; margin: 0; color: #1e293b; }
    .kg-print-header p { font-size: 0.7rem; color: #64748b; margin: 0.2rem 0 0; }
    .kg-ttd { display: block !important; margin-top: 2rem; page-break-inside: avoid; }
    .kg-ttd-container { padding: 0 1rem; justify-content: flex-end; }
    .kg-ttd-box { width: 280px; text-align: center; }
}

/* Footer */
.kg-footer { max-width: 1200px; margin: 0 auto; padding: 0.5rem 1.5rem 1.5rem; text-align: center; }
.kg-footer-pill {
    display: inline-flex; align-items: center; gap: 0.4rem; background: var(--kg-card);
    border: 1px solid rgba(0,0,0,0.04); border-radius: 16px; padding: 0.4rem 0.9rem;
    font-size: 0.63rem; color: var(--kg-muted); box-shadow: 0 2px 8px rgba(0,0,0,0.03);
}
.kg-footer-pill strong { color: var(--kg-primary); font-weight: 900; }

/* Animations */
.kg-anim { opacity: 0; transform: translateY(15px); animation: kgUp 0.5s cubic-bezier(.4,0,.2,1) forwards; }
.kg-anim:nth-child(1){animation-delay:.05s} .kg-anim:nth-child(2){animation-delay:.1s} .kg-anim:nth-child(3){animation-delay:.15s}
.kg-anim:nth-child(4){animation-delay:.2s} .kg-anim:nth-child(5){animation-delay:.25s}
.kg-table-anim { opacity: 0; transform: translateY(15px); animation: kgUp 0.5s cubic-bezier(.4,0,.2,1) 0.3s forwards; }
@keyframes kgUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
.kg-table tbody tr { opacity: 0; animation: kgRowIn 0.4s ease forwards; }
.kg-table tbody tr:nth-child(1){animation-delay:.35s} .kg-table tbody tr:nth-child(2){animation-delay:.4s}
.kg-table tbody tr:nth-child(3){animation-delay:.45s} .kg-table tbody tr:nth-child(4){animation-delay:.5s}
.kg-table tbody tr:nth-child(5){animation-delay:.55s} .kg-table tbody tr:nth-child(6){animation-delay:.6s}
.kg-table tbody tr:nth-child(7){animation-delay:.65s} .kg-table tbody tr:nth-child(8){animation-delay:.7s}
.kg-table tbody tr:nth-child(n+9){animation-delay:.75s}
@keyframes kgRowIn { from{opacity:0;transform:translateX(-12px)} to{opacity:1;transform:translateX(0)} }

@media (max-width:768px) {
    .kg-hero { padding: 1.5rem 1rem 2.5rem; border-radius: 0 0 1.5rem 1.5rem; }
    .kg-hero h1 { font-size: 1.1rem; }
    .kg-status-row { grid-template-columns: repeat(2, 1fr); margin-top: -1rem; padding: 0 1rem; }
    .kg-table-wrap, .kg-filter-wrap { padding: 0 1rem; }
}
</style>

<!-- HERO -->
<div class="kg-hero">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="kg-hero-content">
        <div class="kg-hero-brand">
            <div class="kg-hero-logo">📋</div>
            <div>
                <h1><i class="bi bi-person-x-fill"></i> Daftar Kehadiran Guru</h1>
                <p class="kg-hero-sub">Rekap guru yang tidak hadir: Sakit, Ijin, dan Alpha</p>
            </div>
        </div>
        <div class="kg-hero-stats">
            <div class="kg-hero-stat">
                <div class="kg-hero-stat-num"><?= $bulanNama ?></div>
                <div class="kg-hero-stat-label">Periode</div>
            </div>
            <div class="kg-hero-stat">
                <div class="kg-hero-stat-num"><?= $totalAll ?></div>
                <div class="kg-hero-stat-label">Total Tidak Hadir</div>
            </div>
        </div>
        <div style="margin-top:1rem;">
            <button class="kg-btn-print" onclick="printKehadiran()"><i class="bi bi-printer-fill"></i> Print Laporan</button>
        </div>
    </div>
</div>

<!-- STATUS CARDS -->
<div class="kg-status-row">
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=sakit" class="kg-status-card kg-anim <?= $filter_status==='sakit'?'active':'' ?>" style="--sc:#f59e0b;">
        <div class="kg-status-icon" style="background:linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e;"><i class="bi bi-thermometer-half-fill"></i></div>
        <div>
            <div class="kg-status-num"><?= $statCounts['sakit'] ?></div>
            <div class="kg-status-lbl">Sakit</div>
        </div>
        <style>.kg-status-card[style*="#f59e0b"]::after{background:#f59e0b;}</style>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=izin" class="kg-status-card kg-anim <?= $filter_status==='izin'?'active':'' ?>" style="--sc:#3b82f6;">
        <div class="kg-status-icon" style="background:linear-gradient(135deg,#dbeafe,#93c5fd); color:#1e40af;"><i class="bi bi-envelope-paper-fill"></i></div>
        <div>
            <div class="kg-status-num"><?= $statCounts['izin'] ?></div>
            <div class="kg-status-lbl">Ijin</div>
        </div>
        <style>.kg-status-card[style*="#3b82f6"]::after{background:#3b82f6;}</style>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=alpha" class="kg-status-card kg-anim <?= $filter_status==='alpha'||$filter_status==='alpha_ta'?'active':'' ?>" style="--sc:#dc2626;">
        <div class="kg-status-icon" style="background:linear-gradient(135deg,#fecaca,#fca5a5); color:#991b1b;"><i class="bi bi-person-fill-x"></i></div>
        <div>
            <div class="kg-status-num"><?= $statCounts['alpha'] + $statCounts['alpha_ta'] ?></div>
            <div class="kg-status-lbl">Alpha</div>
        </div>
        <style>.kg-status-card[style*="#dc2626"]::after{background:#dc2626;}</style>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="kg-status-card kg-anim <?= !$filter_status?'active':'' ?>" style="--sc:#6366f1;">
        <div class="kg-status-icon" style="background:linear-gradient(135deg,#eef2ff,#c7d2fe); color:#4f46e5;"><i class="bi bi-list-ul"></i></div>
        <div>
            <div class="kg-status-num"><?= $total ?></div>
            <div class="kg-status-lbl">Semua</div>
        </div>
        <style>.kg-status-card[style*="#6366f1"]::after{background:#6366f1;}</style>
    </a>
</div>

<!-- FILTER -->
<div class="kg-filter-wrap kg-anim">
    <div class="kg-filter">
        <span class="kg-filter-label"><i class="bi bi-funnel-fill"></i> Filter</span>
        <form method="GET" class="d-flex gap-2 flex-wrap align-items-center flex-grow-1">
            <input type="date" name="dari" class="form-select form-select-sm" value="<?= e($dari) ?>" style="min-width:130px;" title="Dari tanggal">
            <span style="font-size:0.7rem;color:var(--kg-muted);font-weight:700;">s/d</span>
            <input type="date" name="sampai" class="form-select form-select-sm" value="<?= e($sampai) ?>" style="min-width:130px;" title="Sampai tanggal">
            <button type="submit" class="kg-filter-reset" style="background:var(--kg-primary);color:#fff;border-color:var(--kg-primary);cursor:pointer;"><i class="bi bi-search"></i> Terapkan</button>
            <select name="bulan" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php for ($m=1; $m<=12; $m++): ?>
                    <option value="<?= $m ?>" <?= $bulan==$m?'selected':'' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php for ($y=date('Y'); $y>=date('Y')-2; $y--): ?>
                    <option value="<?= $y ?>" <?= $tahun==$y?'selected':'' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">📋 Semua Status</option>
                <option value="sakit" <?= $filter_status==='sakit'?'selected':'' ?>>🤒 Sakit</option>
                <option value="izin" <?= $filter_status==='izin'?'selected':'' ?>>📝 Ijin</option>
                <option value="alpha" <?= $filter_status==='alpha'?'selected':'' ?>>❌ Alpha</option>
            </select>
            <?php if ($filter_status || $dari || $sampai || $bulan!=(int)date('m') || $tahun!=(int)date('Y')): ?>
                <a href="<?= base_url('/pages/kehadiran_guru/index.php') ?>" class="kg-filter-reset"><i class="bi bi-x-lg"></i> Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="kg-print-header" id="printHeader">
    <h2>DAFTAR KEHADIRAN GURU</h2>
    <p>Periode: <?= $bulanNama ?>
        <?php if ($filter_status): ?>
            · Status: <?= ucfirst($filter_status === 'alpha_ta' ? 'Alpha TA' : $filter_status) ?>
        <?php endif; ?>
    </p>
</div>

<!-- TABLE -->
<div class="kg-table-wrap kg-table-anim">
    <div class="kg-card">
        <div class="kg-card-head">
            <h5><i class="bi bi-person-x-fill"></i> Daftar Presensi Guru <span class="kg-badge"><?= $total ?></span></h5>
        </div>
        <div class="table-responsive">
            <table class="table kg-table">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Tanggal</th>
                        <th>Nama Guru</th>
                        <th>NIY</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                        <th style="width:60px; text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no = 1;
                    $avatar_colors = ['#dc2626','#ea580c','#d97706','#65a30d','#059669','#0891b2','#2563eb','#7c3aed','#c026d3','#e11d48'];
                    foreach ($kehadiran as $k):
                        $initials = '';
                        $parts = explode(' ', $k['nama_guru']);
                        foreach ($parts as $p) { $initials .= $p[0]; if (strlen($initials)>=2) break; }
                        $color = $avatar_colors[crc32($k['nama_guru']) % count($avatar_colors)];
                        $status_label = $k['status'] === 'alpha_ta' ? 'Alpha (TA)' : ucfirst($k['status']);
                        $status_icon = match($k['status']) {
                            'sakit' => 'bi-thermometer-half-fill',
                            'izin' => 'bi-envelope-paper-fill',
                            'alpha' => 'bi-person-fill-x',
                            'alpha_ta' => 'bi-person-fill-x',
                            default => 'bi-question-circle'
                        };
                    ?>
                    <tr>
                        <td><span class="kg-row-num"><?= $no++ ?></span></td>
                        <td><span class="kg-date"><i class="bi bi-calendar-event"></i> <?= date('d M Y', strtotime($k['tanggal'])) ?></span></td>
                        <td>
                            <div class="kg-guru">
                                <div class="kg-guru-avatar" style="background:<?= $color ?>;"><?= e($initials) ?></div>
                                <div>
                                    <div class="kg-guru-name"><?= e($k['nama_guru']) ?></div>
                                    <?php if ($k['no_hp']): ?>
                                        <div class="kg-guru-nip">📱 <?= e($k['no_hp']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td style="font-size:0.65rem; color:var(--kg-muted); font-family:monospace;"><?= e($k['nip'] ?? '—') ?></td>
                        <td><span class="kg-status-pill <?= e($k['status']) ?>"><i class="bi <?= e($status_icon) ?>"></i> <?= e($status_label) ?></span></td>
                        <td class="kg-ket"><?= e($k['keterangan'] ?? '—') ?></td>
                        <td>
                            <div class="kg-aksi" style="justify-content:center;">
                                <button class="kg-btn-del kg-hapus-btn" title="Hapus" data-id="<?= $k['id'] ?>" data-nama="<?= e($k['nama_guru']) ?>" data-tanggal="<?= date('d M Y', strtotime($k['tanggal'])) ?>">
                                    <i class="bi bi-trash3-fill"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if ($total === 0): ?>
                    <tr style="opacity:1 !important; animation:none !important;">
                        <td colspan="7">
                            <div class="kg-empty">
                                <div class="kg-empty-icon">✅</div>
                                <h5>Semua Guru Hadir</h5>
                                <p>Tidak ada catatan kehadiran yang kosong untuk periode ini.</p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TTD - Print Only -->
<div class="kg-ttd" id="ttdSection">
    <div class="kg-ttd-container">
        <div class="kg-ttd-box">
            <div class="kg-ttd-date"><?= $kota_sekolah ? e($kota_sekolah) . ', ' : '' ?><?= date('d F Y') ?></div>
            <div class="kg-ttd-label">Mengetahui,</div>
            <div class="kg-ttd-sublabel">Kepala <?= e($nama_sekolah) ?></div>
            <div class="kg-ttd-space"></div>
            <div class="kg-ttd-name">(<?= e($kepsek_nama) ?>)</div>
            <div class="kg-ttd-nip">NIY. <?= e($kepsek_nip) ?></div>
        </div>
    </div>
</div>

<!-- FOOTER -->
<div class="kg-footer">
    <div class="kg-footer-pill">
        <i class="bi bi-info-circle-fill" style="color:var(--kg-primary);"></i>
        Total <strong><?= $total ?></strong> catatan kehadiran tidak hadir
        <?php if ($total > 0): ?>
            · <span style="color:#f59669;"><i class="bi bi-exclamation-circle-fill"></i> <?= $statCounts['sakit'] ?> Sakit</span>
            · <span style="color:#2563eb;"><i class="bi bi-envelope-fill"></i> <?= $statCounts['izin'] ?> Ijin</span>
            · <span style="color:#dc2626;"><i class="bi bi-person-x-fill"></i> <?= $statCounts['alpha']+$statCounts['alpha_ta'] ?> Alpha</span>
        <?php endif; ?>
    </div>
</div>

<script>
function printKehadiran() {
    document.querySelector('.kg-hero').style.display = 'none';
    document.querySelector('.kg-status-row').style.display = 'none';
    document.querySelector('.kg-filter-wrap').style.display = 'none';
    document.getElementById('printHeader').style.display = 'block';
    document.getElementById('ttdSection').style.display = 'block';
    window.print();
    setTimeout(() => {
        document.querySelector('.kg-hero').style.display = '';
        document.querySelector('.kg-status-row').style.display = '';
        document.querySelector('.kg-filter-wrap').style.display = '';
        document.getElementById('printHeader').style.display = '';
        document.getElementById('ttdSection').style.display = '';
    }, 500);
}
</script>

<!-- Confirm Modal -->
<div class="kg-confirm-overlay" id="confirmModal">
    <div class="kg-confirm-box">
        <div class="kg-confirm-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
        <div class="kg-confirm-title">Hapus Data Kehadiran?</div>
        <div class="kg-confirm-desc">
            Data <span class="kg-confirm-name" id="confirmName"></span> pada <span class="kg-confirm-name" id="confirmDate"></span> akan dihapus permanen.
        </div>
        <div class="kg-confirm-actions">
            <button class="kg-confirm-cancel" onclick="closeConfirm()">Batal</button>
            <button class="kg-confirm-ok" id="confirmOk"><i class="bi bi-trash3-fill"></i> Hapus</button>
        </div>
    </div>
</div>

<!-- Toast -->
<div class="kg-toast" id="toast"><span class="kg-toast-icon">✅</span> <span id="toastMsg"></span></div>

<script>
let deleteId = null;

function hapusAbsensi(id, nama, tanggal) {
    deleteId = id;
    document.getElementById('confirmName').textContent = nama;
    document.getElementById('confirmDate').textContent = tanggal;
    document.getElementById('confirmModal').classList.add('show');
}

document.querySelectorAll('.kg-hapus-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        hapusAbsensi(this.dataset.id, this.dataset.nama, this.dataset.tanggal);
    });
});

function closeConfirm() {
    document.getElementById('confirmModal').classList.remove('show');
    deleteId = null;
}

document.getElementById('confirmOk').addEventListener('click', function() {
    if (!deleteId) return;
    this.disabled = true;
    this.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Menghapus...';

    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', deleteId);
    fd.append('csrf_token', window.CSRF_TOKEN || '');

    fetch('<?= base_url("/api/kehadiran_guru.php") ?>', {
        method: 'POST',
        body: fd,
        headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
    })
        .then(r => r.json())
        .then(res => {
            closeConfirm();
            if (res.success) {
                showToast('Data berhasil dihapus', false);
                setTimeout(() => location.reload(), 600);
            } else {
                showToast(res.error || 'Gagal menghapus', true);
            }
        })
        .catch(() => {
            closeConfirm();
            showToast('Terjadi kesalahan jaringan', true);
        })
        .finally(() => {
            document.getElementById('confirmOk').disabled = false;
            document.getElementById('confirmOk').innerHTML = '<i class="bi bi-trash3-fill"></i> Hapus';
        });
});

function showToast(msg, isError) {
    const t = document.getElementById('toast');
    document.getElementById('toastMsg').textContent = msg;
    t.querySelector('.kg-toast-icon').textContent = isError ? '❌' : '✅';
    t.className = 'kg-toast show' + (isError ? ' error' : '');
    setTimeout(() => t.classList.remove('show'), 3000);
}

// ESC to close
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeConfirm(); });
</script>

<style>.spin{animation:spin 1s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
