<?php
$page_title = 'Laporan Kehadiran Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$bulan = $_GET['bulan'] ?? date('m');
$tahun = $_GET['tahun'] ?? date('Y');
$filter_status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Query absensi guru
$sql = "SELECT a.*, g.nama_lengkap, g.nip, g.email, g.no_hp, g.mata_kuliah
        FROM absensi_guru a
        JOIN guru g ON a.guru_id = g.id
        WHERE MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ?";
$params = [$bulan, $tahun];
$types = 'ii';

if ($filter_status && in_array($filter_status, ['hadir','sakit','izin','alpha','alpha_ta'])) {
    $sql .= " AND a.status = ?";
    $params[] = $filter_status;
    $types .= 's';
}
if ($search) {
    $sql .= " AND (g.nama_lengkap LIKE ? OR g.nip LIKE ?)";
    $sw = "%$search%";
    $params[] = $sw; $params[] = $sw;
    $types .= 'ss';
}

$sql .= " ORDER BY a.tanggal DESC, g.nama_lengkap ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$absensi = [];
while ($row = $result->fetch_assoc()) {
    $absensi[] = $row;
}
$stmt->close();

$total = count($absensi);

// Stats per status
$stats_sql = "SELECT status, COUNT(*) as cnt FROM absensi_guru WHERE MONTH(tanggal)=? AND YEAR(tanggal)=? GROUP BY status";
$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("ii", $bulan, $tahun);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$statCounts = ['hadir'=>0, 'sakit'=>0, 'izin'=>0, 'alpha'=>0, 'alpha_ta'=>0];
while ($sr = $stats_result->fetch_assoc()) {
    $statCounts[$sr['status']] = $sr['cnt'];
}
$stats_stmt->close();

$totalAll = array_sum($statCounts);
$persenHadir = $totalAll > 0 ? round(($statCounts['hadir'] / $totalAll) * 100, 1) : 0;

$bulanNama = date('F Y', mktime(0,0,0,$bulan,1));

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
:root {
    --si-primary: #0f766e;
    --si-primary-light: #14b8a6;
    --si-primary-dark: #064e3b;
    --si-bg: #f0fdfa;
    --si-card: #ffffff;
    --si-text: #1e293b;
    --si-muted: #64748b;
    --si-border: #ccfbf1;
}
body { background: var(--si-bg) !important; min-height: 100vh; }

/* ═══════ HERO ═══════ */
.si-hero {
    position: relative;
    background: linear-gradient(135deg, #064e3b 0%, #065f46 20%, #047857 40%, #059669 65%, #10b981 85%, #34d399 100%);
    border-radius: 0 0 2rem 2rem;
    padding: 2rem 1.5rem 3.5rem;
    margin: -0.5rem -15px 0;
    overflow: hidden;
}
.si-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image:
        radial-gradient(circle at 20% 50%, rgba(255,255,255,0.08) 0%, transparent 50%),
        radial-gradient(circle at 80% 20%, rgba(255,255,255,0.06) 0%, transparent 40%),
        linear-gradient(rgba(255,255,255,0.03) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.03) 1px, transparent 1px);
    background-size: 100% 100%, 100% 100%, 50px 50px, 50px 50px;
    z-index: 1;
}
.si-hero .orb { position: absolute; border-radius: 50%; filter: blur(60px); opacity: 0.35; }
.si-hero .orb-1 { width: 220px; height: 220px; background: rgba(52,211,153,0.5); top: -70px; right: -40px; animation: siFloat 10s ease-in-out infinite; }
.si-hero .orb-2 { width: 160px; height: 160px; background: rgba(16,185,129,0.4); bottom: -50px; left: 8%; animation: siFloat 12s ease-in-out infinite reverse; }
.si-hero .orb-3 { width: 100px; height: 100px; background: rgba(209,250,229,0.4); top: 25%; left: 50%; animation: siFloat 14s ease-in-out infinite 2s; }
@keyframes siFloat { 0%,100%{transform:translate(0,0) scale(1)} 33%{transform:translate(18px,-22px) scale(1.06)} 66%{transform:translate(-12px,18px) scale(0.94)} }

.si-hero-content { position: relative; z-index: 5; max-width: 1200px; margin: 0 auto; }
.si-hero-brand { display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem; }
.si-hero-logo {
    width: 52px; height: 52px;
    background: rgba(255,255,255,0.15); backdrop-filter: blur(20px);
    border: 1.5px solid rgba(255,255,255,0.25); border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    box-shadow: 0 8px 30px rgba(0,0,0,0.15); font-size: 1.6rem;
    transition: transform 0.4s;
}
.si-hero-logo:hover { transform: scale(1.08) rotate(-3deg); }

.si-hero h1 { color: #fff; font-weight: 900; font-size: 1.5rem; margin: 0; letter-spacing: -0.5px; text-shadow: 0 2px 10px rgba(0,0,0,0.1); }
.si-hero h1 i { margin-right: 0.3rem; display: inline-block; animation: siPulse 3s ease-in-out infinite; }
@keyframes siPulse { 0%,100%{transform:scale(1)} 50%{transform:scale(1.1)} }
.si-hero-sub { color: rgba(255,255,255,0.75); font-size: 0.78rem; margin: 0.2rem 0 0; }

/* Progress bar di hero */
.si-hero-progress {
    margin-top: 1.2rem;
    background: rgba(255,255,255,0.12);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.18);
    border-radius: 12px;
    padding: 0.7rem 1rem;
}
.si-hero-progress-label {
    display: flex; justify-content: space-between; align-items: center;
    font-size: 0.65rem; color: rgba(255,255,255,0.7); font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 0.4rem;
}
.si-hero-progress-label strong { color: #fff; font-size: 1rem; }
.si-progress-track {
    height: 8px; background: rgba(255,255,255,0.15); border-radius: 4px; overflow: hidden;
}
.si-progress-fill {
    height: 100%; background: linear-gradient(90deg, #34d399, #6ee7b7, #a7f3d0);
    border-radius: 4px; transition: width 1s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 0 10px rgba(52,211,153,0.5);
}

.si-hero-actions { display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; margin-top: 1rem; }
.si-btn-print {
    background: rgba(255,255,255,0.15); backdrop-filter: blur(10px);
    color: #fff; border: 1.5px solid rgba(255,255,255,0.25);
    border-radius: 12px; padding: 0.5rem 1.2rem; font-weight: 800; font-size: 0.75rem;
    display: inline-flex; align-items: center; gap: 0.4rem; transition: all 0.3s; cursor: pointer;
}
.si-btn-print:hover { background: #fff; color: var(--si-primary-dark); transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
.si-btn-print i { font-size: 0.9rem; }

/* ═══════ STAT CARDS ═══════ */
.si-stats {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 0.6rem; max-width: 1200px; margin: -2rem auto 0.8rem; padding: 0 1.5rem;
    position: relative; z-index: 10;
}
.si-stat {
    background: var(--si-card); border-radius: 14px; padding: 0.7rem 0.8rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid rgba(0,0,0,0.04);
    display: flex; align-items: center; gap: 0.6rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1); text-decoration: none;
    position: relative; overflow: hidden; cursor: pointer;
}
.si-stat::after {
    content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 3px;
    border-radius: 0 0 14px 14px; transform: scaleX(0); transition: transform 0.3s; transform-origin: left;
}
.si-stat:hover { transform: translateY(-3px); box-shadow: 0 8px 30px rgba(0,0,0,0.1); text-decoration: none; }
.si-stat:hover::after { transform: scaleX(1); }
.si-stat.active { border-color: var(--si-primary); }
.si-stat.active::after { transform: scaleX(1); }
.si-stat-icon {
    width: 36px; height: 36px; border-radius: 10px; display: flex;
    align-items: center; justify-content: center; font-size: 0.9rem; flex-shrink: 0;
    transition: transform 0.3s;
}
.si-stat:hover .si-stat-icon { transform: scale(1.12) rotate(-5deg); }
.si-stat-num { font-size: 1.15rem; font-weight: 900; color: var(--si-text); line-height: 1; }
.si-stat-lbl { font-size: 0.55rem; color: var(--si-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }

/* ═══════ FILTER ═══════ */
.si-filter-wrap { max-width: 1200px; margin: 0 auto; padding: 0 1.5rem; }
.si-filter {
    background: var(--si-card); border-radius: 14px; padding: 0.6rem 0.8rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
    display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;
}
.si-filter-label { font-size: 0.65rem; font-weight: 800; color: var(--si-muted); text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 0.3rem; white-space: nowrap; }
.si-filter-label i { color: var(--si-primary); font-size: 0.7rem; }
.si-filter .form-select, .si-filter .form-control {
    border: 1.5px solid var(--si-border); border-radius: 10px; font-size: 0.72rem;
    padding: 0.4rem 2rem 0.4rem 0.7rem; background: #f0fdfa; color: var(--si-text);
    transition: all 0.25s; font-weight: 600; cursor: pointer;
}
.si-filter .form-select:focus, .si-filter .form-control:focus {
    border-color: var(--si-primary); box-shadow: 0 0 0 3px rgba(15,118,110,0.1); background: #fff;
}
.si-filter-reset {
    background: #f1f5f9; color: var(--si-muted); border: 1.5px solid #e2e8f0;
    border-radius: 10px; padding: 0.35rem 0.7rem; font-size: 0.65rem; font-weight: 700;
    text-decoration: none; display: inline-flex; align-items: center; gap: 0.3rem;
    transition: all 0.25s; white-space: nowrap;
}
.si-filter-reset:hover { background: var(--si-primary); color: #fff; border-color: var(--si-primary); text-decoration: none; }

/* ═══════ TABLE ═══════ */
.si-table-wrap { max-width: 1200px; margin: 0 auto; padding: 0 1.5rem; }
.si-card {
    background: var(--si-card); border-radius: 16px;
    box-shadow: 0 2px 16px rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.04);
    overflow: hidden; position: relative;
}
.si-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: linear-gradient(90deg, #064e3b, #059669, #10b981, #34d399, #6ee7b7, #064e3b);
    background-size: 200% 100%; animation: siGrad 5s linear infinite;
}
@keyframes siGrad { 0%{background-position:0% 50%} 100%{background-position:200% 50%} }

.si-card-head {
    padding: 0.8rem 1rem 0.7rem; display: flex; align-items: center;
    justify-content: space-between; border-bottom: 1px solid #f0fdfa;
}
.si-card-head h5 { font-size: 0.8rem; font-weight: 800; color: var(--si-text); margin: 0; display: flex; align-items: center; gap: 0.5rem; }
.si-card-head h5 i { color: var(--si-primary); }
.si-badge { background: linear-gradient(135deg, var(--si-primary), #10b981); color: #fff; font-size: 0.55rem; padding: 3px 8px; border-radius: 10px; font-weight: 800; }

.si-table { margin: 0; font-size: 0.73rem; }
.si-table thead th {
    background: #f0fdfa; color: var(--si-muted); font-weight: 800;
    font-size: 0.58rem; text-transform: uppercase; letter-spacing: 1px;
    padding: 0.6rem 0.8rem; border-bottom: 2px solid var(--si-border); white-space: nowrap;
}
.si-table tbody td { padding: 0.6rem 0.8rem; vertical-align: middle; border-bottom: 1px solid #f0fdfa; color: var(--si-text); }
.si-table tbody tr { transition: all 0.3s cubic-bezier(.4,0,.2,1); position: relative; }
.si-table tbody tr:hover { background: linear-gradient(90deg, rgba(15,118,110,0.03), rgba(16,185,129,0.015), transparent); }
.si-table tbody tr:hover td:first-child::before {
    content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px;
    background: linear-gradient(180deg, var(--si-primary), #34d399); border-radius: 0 3px 3px 0;
}
.si-table tbody tr:last-child td { border-bottom: none; }

.si-row-num {
    width: 26px; height: 26px; background: linear-gradient(135deg, #f0fdfa, #ccfbf1);
    border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.6rem; font-weight: 900; color: var(--si-primary);
}

/* Status pill */
.si-status-pill {
    display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.25rem 0.65rem;
    border-radius: 10px; font-size: 0.65rem; font-weight: 800; white-space: nowrap;
}
.si-status-pill.hadir { background: linear-gradient(135deg,#d1fae5,#a7f3d0); color:#065f46; border:1px solid rgba(16,185,129,0.15); }
.si-status-pill.sakit { background: linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e; border:1px solid rgba(245,158,11,0.15); }
.si-status-pill.izin { background: linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1e40af; border:1px solid rgba(59,130,246,0.15); }
.si-status-pill.alpha, .si-status-pill.alpha_ta { background: linear-gradient(135deg,#fecaca,#fca5a5); color:#991b1b; border:1px solid rgba(220,38,38,0.15); }

/* Date */
.si-date { display: inline-flex; align-items: center; gap: 0.3rem; font-size: 0.65rem; font-weight: 600; color: var(--si-muted); white-space: nowrap; }
.si-date i { font-size: 0.6rem; color: var(--si-primary-light); }

/* Guru */
.si-guru { display: flex; align-items: center; gap: 0.4rem; }
.si-guru-avatar {
    width: 28px; height: 28px; border-radius: 50%; display: flex;
    align-items: center; justify-content: center; font-size: 0.52rem;
    font-weight: 900; color: #fff; flex-shrink: 0;
}
.si-guru-name { font-size: 0.68rem; font-weight: 700; }
.si-guru-nip { font-size: 0.58rem; color: var(--si-muted); font-family: monospace; }
.si-guru-mapel { font-size: 0.55rem; color: var(--si-primary); font-weight: 600; }

/* Keterangan */
.si-ket { font-size: 0.65rem; color: var(--si-muted); max-width: 180px; }

/* Empty */
.si-empty { padding: 3rem 1.5rem; text-align: center; }
.si-empty-icon {
    width: 80px; height: 80px; background: linear-gradient(135deg, #f0fdfa, #ccfbf1);
    border-radius: 50%; display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1rem; font-size: 2rem; color: var(--si-primary);
    animation: siBounce 2s ease-in-out infinite;
}
@keyframes siBounce { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-8px)} }
.si-empty h5 { font-weight: 900; font-size: 0.95rem; color: var(--si-text); margin-bottom: 0.3rem; }
.si-empty p { color: var(--si-muted); font-size: 0.75rem; }

/* Footer */
.si-footer { max-width: 1200px; margin: 0 auto; padding: 0.5rem 1.5rem 1.5rem; text-align: center; }
.si-footer-pill {
    display: inline-flex; align-items: center; gap: 0.4rem; background: var(--si-card);
    border: 1px solid rgba(0,0,0,0.04); border-radius: 16px; padding: 0.4rem 0.9rem;
    font-size: 0.63rem; color: var(--si-muted); box-shadow: 0 2px 8px rgba(0,0,0,0.03);
}
.si-footer-pill strong { color: var(--si-primary); font-weight: 900; }

/* Print header */
.si-print-header { display: none; }
@media print {
    .si-hero, .si-stats, .si-filter-wrap, .si-footer, .si-btn-print { display: none !important; }
    .si-card { box-shadow: none !important; border: 1px solid #ddd !important; border-radius: 0 !important; margin: 0 !important; }
    .si-card::before { display: none !important; }
    .si-table tbody tr { opacity: 1 !important; animation: none !important; }
    body { background: #fff !important; }
    .si-print-header { display: block !important; text-align: center; margin-bottom: 1rem; padding-bottom: 0.8rem; border-bottom: 2px solid #1e293b; }
    .si-print-header h2 { font-size: 1rem; font-weight: 900; margin: 0; color: #1e293b; }
    .si-print-header p { font-size: 0.7rem; color: #64748b; margin: 0.2rem 0 0; }
}

/* Animations */
.si-anim { opacity: 0; transform: translateY(15px); animation: siUp 0.5s cubic-bezier(.4,0,.2,1) forwards; }
.si-anim:nth-child(1){animation-delay:.05s} .si-anim:nth-child(2){animation-delay:.1s} .si-anim:nth-child(3){animation-delay:.15s}
.si-anim:nth-child(4){animation-delay:.2s} .si-anim:nth-child(5){animation-delay:.25s} .si-anim:nth-child(6){animation-delay:.3s}
.si-table-anim { opacity: 0; transform: translateY(15px); animation: siUp 0.5s cubic-bezier(.4,0,.2,1) 0.3s forwards; }
@keyframes siUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
.si-table tbody tr { opacity: 0; animation: siRowIn 0.4s ease forwards; }
.si-table tbody tr:nth-child(1){animation-delay:.35s} .si-table tbody tr:nth-child(2){animation-delay:.4s}
.si-table tbody tr:nth-child(3){animation-delay:.45s} .si-table tbody tr:nth-child(4){animation-delay:.5s}
.si-table tbody tr:nth-child(5){animation-delay:.55s} .si-table tbody tr:nth-child(6){animation-delay:.6s}
.si-table tbody tr:nth-child(7){animation-delay:.65s} .si-table tbody tr:nth-child(8){animation-delay:.7s}
.si-table tbody tr:nth-child(n+9){animation-delay:.75s}
@keyframes siRowIn { from{opacity:0;transform:translateX(-12px)} to{opacity:1;transform:translateX(0)} }

@media (max-width:768px) {
    .si-hero { padding: 1.5rem 1rem 2.5rem; border-radius: 0 0 1.5rem 1.5rem; }
    .si-hero h1 { font-size: 1.1rem; }
    .si-stats { grid-template-columns: repeat(2, 1fr); margin-top: -1.2rem; padding: 0 1rem; }
    .si-table-wrap, .si-filter-wrap { padding: 0 1rem; }
}
</style>

<!-- HERO -->
<div class="si-hero">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="si-hero-content">
        <div class="si-hero-brand">
            <div class="si-hero-logo">📋</div>
            <div>
                <h1><i class="bi bi-clipboard2-pulse-fill"></i> Laporan Kehadiran Guru</h1>
                <p class="si-hero-sub">Rekap kehadiran guru: Hadir, Sakit, Ijin, dan Alpha</p>
            </div>
        </div>

        <!-- Progress bar kehadiran -->
        <div class="si-hero-progress">
            <div class="si-hero-progress-label">
                <span>Tingkat Kehadiran <?= $bulanNama ?></span>
                <strong><?= $persenHadir ?>%</strong>
            </div>
            <div class="si-progress-track">
                <div class="si-progress-fill" style="width:<?= $persenHadir ?>%"></div>
            </div>
        </div>

        <div class="si-hero-actions">
            <button class="si-btn-print" onclick="printLaporan()"><i class="bi bi-printer-fill"></i> Print Laporan</button>
        </div>
    </div>
</div>

<!-- STAT CARDS -->
<div class="si-stats">
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="si-stat si-anim <?= !$filter_status?'active':'' ?>">
        <div class="si-stat-icon" style="background:linear-gradient(135deg,#f0fdfa,#ccfbf1); color:#065f46;"><i class="bi bi-people-fill"></i></div>
        <div>
            <div class="si-stat-num"><?= $totalAll ?></div>
            <div class="si-stat-lbl">Total Absen</div>
        </div>
        <style>.si-stat.active .si-stat-icon{background:linear-gradient(135deg,#f0fdfa,#99f6e4);}</style>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=hadir" class="si-stat si-anim <?= $filter_status==='hadir'?'active':'' ?>">
        <div class="si-stat-icon" style="background:linear-gradient(135deg,#d1fae5,#a7f3d0); color:#065f46;"><i class="bi bi-check-circle-fill"></i></div>
        <div>
            <div class="si-stat-num"><?= $statCounts['hadir'] ?></div>
            <div class="si-stat-lbl">Hadir</div>
        </div>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=sakit" class="si-stat si-anim <?= $filter_status==='sakit'?'active':'' ?>">
        <div class="si-stat-icon" style="background:linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e;"><i class="bi bi-thermometer-half-fill"></i></div>
        <div>
            <div class="si-stat-num"><?= $statCounts['sakit'] ?></div>
            <div class="si-stat-lbl">Sakit</div>
        </div>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=izin" class="si-stat si-anim <?= $filter_status==='izin'?'active':'' ?>">
        <div class="si-stat-icon" style="background:linear-gradient(135deg,#dbeafe,#93c5fd); color:#1e40af;"><i class="bi bi-envelope-paper-fill"></i></div>
        <div>
            <div class="si-stat-num"><?= $statCounts['izin'] ?></div>
            <div class="si-stat-lbl">Ijin</div>
        </div>
    </a>
    <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&status=alpha" class="si-stat si-anim <?= $filter_status==='alpha'||$filter_status==='alpha_ta'?'active':'' ?>">
        <div class="si-stat-icon" style="background:linear-gradient(135deg,#fecaca,#fca5a5); color:#991b1b;"><i class="bi bi-person-fill-x"></i></div>
        <div>
            <div class="si-stat-num"><?= $statCounts['alpha']+$statCounts['alpha_ta'] ?></div>
            <div class="si-stat-lbl">Alpha</div>
        </div>
    </a>
</div>

<!-- FILTER -->
<div class="si-filter-wrap si-anim">
    <div class="si-filter">
        <span class="si-filter-label"><i class="bi bi-funnel-fill"></i> Filter</span>
        <form method="GET" class="d-flex gap-2 flex-wrap align-items-center flex-grow-1">
            <select name="bulan" class="form-select form-select-sm" style="min-width:130px;" onchange="this.form.submit()">
                <?php for ($m=1; $m<=12; $m++): ?>
                    <option value="<?= $m ?>" <?= $bulan==$m?'selected':'' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="min-width:90px;" onchange="this.form.submit()">
                <?php for ($y=date('Y'); $y>=date('Y')-2; $y--): ?>
                    <option value="<?= $y ?>" <?= $tahun==$y?'selected':'' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select name="status" class="form-select form-select-sm" style="min-width:130px;" onchange="this.form.submit()">
                <option value="">📋 Semua Status</option>
                <option value="hadir" <?= $filter_status==='hadir'?'selected':'' ?>>✅ Hadir</option>
                <option value="sakit" <?= $filter_status==='sakit'?'selected':'' ?>>🤒 Sakit</option>
                <option value="izin" <?= $filter_status==='izin'?'selected':'' ?>>📝 Ijin</option>
                <option value="alpha" <?= $filter_status==='alpha'?'selected':'' ?>>❌ Alpha</option>
            </select>
            <div class="position-relative" style="max-width:200px;">
                <i class="bi bi-search position-absolute" style="left:10px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:0.75rem;"></i>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nama/NIP..." value="<?= e($search) ?>" style="padding-left:30px;">
            </div>
            <button type="submit" class="btn btn-sm" style="background:var(--si-primary); color:#fff; border-radius:10px; font-weight:700; font-size:0.7rem;">
                <i class="bi bi-search me-1"></i> Cari
            </button>
            <?php if ($filter_status || $search || $bulan!=date('m') || $tahun!=date('Y')): ?>
                <a href="<?= base_url('/pages/surat_izin/index.php') ?>" class="si-filter-reset"><i class="bi bi-x-lg"></i> Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="si-print-header" id="printHeader">
    <h2>LAPORAN KEHADIRAN GURU</h2>
    <p>Periode: <?= $bulanNama ?>
        <?php if ($filter_status): ?>
            · Status: <?= ucfirst($filter_status) ?>
        <?php endif; ?>
        <?php if ($search): ?>
            · Pencarian: "<?= e($search) ?>"
        <?php endif; ?>
    </p>
</div>

<!-- TABLE -->
<div class="si-table-wrap si-table-anim">
    <div class="si-card">
        <div class="si-card-head">
            <h5><i class="bi bi-clipboard2-pulse-fill"></i> Daftar Kehadiran <span class="si-badge"><?= $total ?> Record</span></h5>
            <span style="font-size:0.65rem; color:var(--si-muted);"><?= $bulanNama ?></span>
        </div>
        <div class="table-responsive">
            <table class="table si-table">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Tanggal</th>
                        <th>Nama Guru</th>
                        <th>NIP</th>
                        <th>Mata Pelajaran</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no = 1;
                    $avatar_colors = ['#064e3b','#065f46','#047857','#059669','#10b981','#14b8a6','#0d9488','#0891b2','#0284c7','#2563eb'];
                    foreach ($absensi as $a):
                        $initials = '';
                        $parts = explode(' ', $a['nama_lengkap']);
                        foreach ($parts as $p) { $initials .= mb_strtoupper($p[0]); if (mb_strlen($initials)>=2) break; }
                        $color = $avatar_colors[crc32($a['nama_lengkap']) % count($avatar_colors)];
                    ?>
                    <tr>
                        <td><span class="si-row-num"><?= $no++ ?></span></td>
                        <td><span class="si-date"><i class="bi bi-calendar-event"></i> <?= date('d M Y', strtotime($a['tanggal'])) ?></span></td>
                        <td>
                            <div class="si-guru">
                                <div class="si-guru-avatar" style="background:<?= $color ?>;"><?= e($initials) ?></div>
                                <div>
                                    <div class="si-guru-name"><?= e($a['nama_lengkap']) ?></div>
                                    <?php if ($a['no_hp']): ?>
                                        <div class="si-guru-nip">📱 <?= e($a['no_hp']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><span class="si-guru-nip"><?= e($a['nip'] ?? '—') ?></span></td>
                        <td><span class="si-guru-mapel"><?= e($a['mata_kuliah'] ?? '—') ?></span></td>
                        <td>
                            <?php
                            $status_label = $a['status'] === 'alpha_ta' ? 'Alpha (TA)' : ucfirst($a['status']);
                            $status_icon = match($a['status']) {
                                'hadir' => 'bi-check-circle-fill',
                                'sakit' => 'bi-thermometer-half-fill',
                                'izin' => 'bi-envelope-paper-fill',
                                'alpha' => 'bi-person-fill-x',
                                'alpha_ta' => 'bi-person-fill-x',
                                default => 'bi-question-circle'
                            };
                            ?>
                            <span class="si-status-pill <?= e($a['status']) ?>"><i class="bi <?= e($status_icon) ?>"></i> <?= e($status_label) ?></span>
                        </td>
                        <td class="si-ket"><?= e($a['keterangan'] ?? '—') ?></td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if ($total === 0): ?>
                    <tr style="opacity:1 !important; animation:none !important;">
                        <td colspan="7">
                            <div class="si-empty">
                                <div class="si-empty-icon">✅</div>
                                <h5>Tidak Ada Data</h5>
                                <p>Tidak ada catatan kehadiran untuk filter yang dipilih.</p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- FOOTER -->
<div class="si-footer">
    <div class="si-footer-pill">
        <i class="bi bi-info-circle-fill" style="color:var(--si-primary);"></i>
        Total <strong><?= $total ?></strong> record kehadiran
        <?php if ($total > 0): ?>
            · <span style="color:#059669;">✅ <?= $statCounts['hadir'] ?> Hadir</span>
            · <span style="color:#f59e0b;">🤒 <?= $statCounts['sakit'] ?> Sakit</span>
            · <span style="color:#2563eb;">📝 <?= $statCounts['izin'] ?> Ijin</span>
            · <span style="color:#dc2626;">❌ <?= $statCounts['alpha']+$statCounts['alpha_ta'] ?> Alpha</span>
        <?php endif; ?>
    </div>
</div>

<script>
function printLaporan() {
    document.querySelector('.si-hero').style.display = 'none';
    document.querySelector('.si-stats').style.display = 'none';
    document.querySelector('.si-filter-wrap').style.display = 'none';
    document.getElementById('printHeader').style.display = 'block';
    window.print();
    setTimeout(() => {
        document.querySelector('.si-hero').style.display = '';
        document.querySelector('.si-stats').style.display = '';
        document.querySelector('.si-filter-wrap').style.display = '';
        document.getElementById('printHeader').style.display = '';
    }, 500);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
