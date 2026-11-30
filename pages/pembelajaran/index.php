<?php
$page_title = 'Modul Ajar';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

$filter_mapel = $_GET['mapel'] ?? '';
$filter_kelas = $_GET['kelas'] ?? '';

$sql = "SELECT * FROM perangkat_pembelajaran WHERE 1=1";
$params = [];
$types = '';

if ($filter_mapel) {
    $sql .= " AND mata_pelajaran = ?";
    $params[] = $filter_mapel;
    $types .= 's';
}
if ($filter_kelas) {
    $sql .= " AND kelas = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}

$sql .= " ORDER BY created_at DESC";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$total = $result->num_rows;

// Stats
$statsResult = $conn->query("SELECT mata_pelajaran, COUNT(*) as cnt FROM perangkat_pembelajaran GROUP BY mata_pelajaran ORDER BY cnt DESC");
$mapelStats = [];
while ($sr = $statsResult->fetch_assoc()) { $mapelStats[] = $sr; }

$kelasResult = $conn->query("SELECT kelas, COUNT(*) as cnt FROM perangkat_pembelajaran GROUP BY kelas ORDER BY kelas");
$kelasStats = [];
while ($kr = $kelasResult->fetch_assoc()) { $kelasStats[] = $kr; }

$mapelList = ['Matematika', 'IPA', 'IPS', 'Bahasa Indonesia', 'Bahasa Inggris', 'PJOK', 'Prakarya', 'Bahasa Arab', 'Akidah Akhlak', 'Fiqih', 'Al-Qur\'an Hadits'];

$mapelColors = [
    'Matematika'       => ['bg'=>'linear-gradient(135deg,#dbeafe,#bfdbfe)', 'color'=>'#1e40af', 'icon'=>'bi-calculator', 'dot'=>'#3b82f6'],
    'IPA'              => ['bg'=>'linear-gradient(135deg,#dcfce7,#bbf7d0)', 'color'=>'#166534', 'icon'=>'bi-lab', 'dot'=>'#22c55e'],
    'IPS'              => ['bg'=>'linear-gradient(135deg,#fef3c7,#fde68a)', 'color'=>'#92400e', 'icon'=>'bi-globe-americas', 'dot'=>'#f59e0b'],
    'Bahasa Indonesia' => ['bg'=>'linear-gradient(135deg,#fce7f3,#fbcfe8)', 'color'=>'#9d174d', 'icon'=>'bi-translate', 'dot'=>'#ec4899'],
    'Bahasa Inggris'   => ['bg'=>'linear-gradient(135deg,#e0e7ff,#c7d2fe)', 'color'=>'#3730a3', 'icon'=>'bi-chat-quote', 'dot'=>'#6366f1'],
    'PJOK'             => ['bg'=>'linear-gradient(135deg,#ccfbf1,#99f6e4)', 'color'=>'#0f766e', 'icon'=>'bi-heart-pulse', 'dot'=>'#14b8a6'],
    'Prakarya'         => ['bg'=>'linear-gradient(135deg,#fed7aa,#fdba74)', 'color'=>'#9a3412', 'icon'=>'bi-brush', 'dot'=>'#f97316'],
    'Bahasa Arab'      => ['bg'=>'linear-gradient(135deg,#fef9c3,#fde047)', 'color'=>'#854d0e', 'icon'=>'bi-book', 'dot'=>'#eab308'],
    'Akidah Akhlak'    => ['bg'=>'linear-gradient(135deg,#ede9fe,#c4b5fd)', 'color'=>'#5b21b6', 'icon'=>'bi-star-fill', 'dot'=>'#8b5cf6'],
    'Fiqih'            => ['bg'=>'linear-gradient(135deg,#dbeafe,#93c5fd)', 'color'=>'#1e3a8a', 'icon'=>'bi-book-half', 'dot'=>'#2563eb'],
    'Al-Qur\'an Hadits'=> ['bg'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)', 'color'=>'#065f46', 'icon'=>'bi-moon-stars-fill', 'dot'=>'#10b981'],
];

require_once __DIR__ . '/../../includes/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
/* ═══════════════════════════════════════════════
   MODUL AJAR v6 — ULTIMATE DESIGN
   ═══════════════════════════════════════════════ */

:root {
    --pp-primary: #ec4899;
    --pp-primary-light: #f472b6;
    --pp-primary-dark: #db2777;
    --pp-bg: #fdf2f8;
    --pp-card: #ffffff;
    --pp-text: #1e293b;
    --pp-muted: #64748b;
    --pp-border: #fce7f3;
    --pp-glow: rgba(236,72,153,0.15);
}

body { background: var(--pp-bg) !important; min-height: 100vh; }

/* ─── HERO ─── */
.pp-hero {
    position: relative;
    background: linear-gradient(135deg, #ec4899 0%, #f472b6 40%, #fb7185 100%);
    border-radius: 0 0 1.5rem 1.5rem;
    padding: 1.5rem 1rem 2.5rem;
    margin: -0.5rem -15px 0;
    overflow: hidden;
}
/* Decorative orbs */
.pp-hero .orb {
    position: absolute;
    border-radius: 50%;
    filter: blur(40px);
    opacity: 0.35;
}
.pp-hero .orb-1 { width: 200px; height: 200px; background: #fda4af; top: -60px; right: -40px; animation: orbFloat 8s ease-in-out infinite; }
.pp-hero .orb-2 { width: 150px; height: 150px; background: #f9a8d4; bottom: -40px; left: 10%; animation: orbFloat 10s ease-in-out infinite reverse; }
.pp-hero .orb-3 { width: 100px; height: 100px; background: #fecdd3; top: 20%; left: 50%; animation: orbFloat 12s ease-in-out infinite 2s; }
@keyframes orbFloat {
    0%, 100% { transform: translate(0, 0) scale(1); }
    33% { transform: translate(15px, -20px) scale(1.05); }
    66% { transform: translate(-10px, 15px) scale(0.95); }
}
/* Grid pattern */
.pp-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(rgba(255,255,255,0.05) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.05) 1px, transparent 1px);
    background-size: 40px 40px;
    z-index: 1;
}
.pp-hero-content {
    position: relative;
    z-index: 5;
    max-width: 900px;
    margin: 0 auto;
}
.pp-hero-icon {
    width: 42px;
    height: 42px;
    background: rgba(255,255,255,0.18);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,0.25);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    animation: iconPulse 3s ease-in-out infinite;
    box-shadow: 0 4px 20px rgba(0,0,0,0.12);
    flex-shrink: 0;
}
.pp-hero-icon img {
    width: 32px;
    height: 32px;
    object-fit: contain;
    filter: drop-shadow(0 1px 3px rgba(0,0,0,0.15));
}
@keyframes iconPulse {
    0%, 100% { transform: scale(1); box-shadow: 0 4px 20px rgba(0,0,0,0.12); }
    50% { transform: scale(1.03); box-shadow: 0 6px 24px rgba(0,0,0,0.16); }
}
.pp-hero h2 {
    color: #fff;
    font-weight: 900;
    font-size: 1.15rem;
    margin-bottom: 0.1rem;
    letter-spacing: -0.3px;
}
.pp-hero h2 i { animation: iconSpin 4s ease-in-out infinite; display: inline-block; }
@keyframes iconSpin {
    0%, 100% { transform: rotate(0deg); }
    25% { transform: rotate(-5deg); }
    75% { transform: rotate(5deg); }
}
.pp-hero p {
    color: rgba(255,255,255,0.8);
    font-size: 0.72rem;
    margin: 0;
    font-weight: 400;
}
.pp-hero-stats {
    display: flex;
    gap: 0.8rem;
    margin-top: 1rem;
}
.pp-hero-stat {
    text-align: center;
}
.pp-hero-stat-num {
    font-size: 1.1rem;
    font-weight: 900;
    color: #fff;
    line-height: 1;
}
.pp-hero-stat-label {
    font-size: 0.6rem;
    color: rgba(255,255,255,0.65);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 600;
}
.pp-hero-btn {
    background: #fff;
    color: var(--pp-primary-dark);
    border: none;
    border-radius: 10px;
    padding: 0.45rem 1rem;
    font-weight: 800;
    font-size: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 8px 25px rgba(0,0,0,0.2);
    text-decoration: none;
    position: relative;
    overflow: hidden;
}
.pp-hero-btn::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, rgba(99,102,241,0.1), rgba(168,85,247,0.1));
    opacity: 0;
    transition: opacity 0.3s;
}
.pp-hero-btn:hover {
    transform: translateY(-2px) scale(1.02);
    box-shadow: 0 8px 25px rgba(0,0,0,0.2);
    color: var(--pp-primary-dark);
}
.pp-hero-btn:hover::before { opacity: 1; }
.pp-hero-btn i { font-size: 1.1rem; transition: transform 0.3s; }
.pp-hero-btn:hover i { transform: rotate(90deg); }

/* ─── STATS CARDS ─── */
.pp-stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 0.5rem;
    margin: -1.2rem auto 0.6rem;
    padding: 0 1rem;
    position: relative;
    z-index: 10;
    max-width: 900px;
}
.pp-stat-card {
    background: var(--pp-card);
    border-radius: 12px;
    padding: 0.6rem 0.7rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.05);
    border: 1px solid rgba(0,0,0,0.04);
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    text-decoration: none;
    display: block;
    position: relative;
    overflow: hidden;
}
.pp-stat-card::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: var(--pp-primary);
    transform: scaleX(0);
    transition: transform 0.3s cubic-bezier(.4,0,.2,1);
    transform-origin: left;
    border-radius: 0 0 12px 12px;
}
.pp-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    text-decoration: none;
    border-color: var(--pp-glow);
}
.pp-stat-card:hover::after { transform: scaleX(1); }
.pp-stat-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
    margin-bottom: 0.4rem;
    transition: transform 0.3s;
}
.pp-stat-card:hover .pp-stat-icon { transform: scale(1.1) rotate(-5deg); }
.pp-stat-number {
    font-size: 1.2rem;
    font-weight: 900;
    color: var(--pp-text);
    line-height: 1;
    letter-spacing: -0.5px;
}
.pp-stat-label {
    font-size: 0.6rem;
    color: var(--pp-muted);
    margin-top: 0.15rem;
    font-weight: 500;
}

/* ─── FILTER ─── */
.pp-filter-wrap {
    max-width: 900px;
    margin: 0 auto;
    padding: 0 1rem;
}
.pp-filter {
    background: var(--pp-card);
    border-radius: 12px;
    padding: 0.5rem 0.7rem;
    box-shadow: 0 1px 6px rgba(0,0,0,0.03);
    border: 1px solid rgba(0,0,0,0.04);
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}
.pp-filter-label {
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--pp-muted);
    text-transform: uppercase;
    letter-spacing: 0.8px;
    display: flex;
    align-items: center;
    gap: 0.25rem;
    white-space: nowrap;
}
.pp-filter-label i { color: var(--pp-primary); font-size: 0.65rem; }
.pp-filter .form-select {
    border: 1.5px solid var(--pp-border);
    border-radius: 8px;
    font-size: 0.7rem;
    padding: 0.35rem 1.8rem 0.35rem 0.6rem;
    background: #f8fafc url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.5'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 0.6rem center;
    color: var(--pp-text);
    transition: all 0.25s;
    min-width: 145px;
    font-weight: 500;
    cursor: pointer;
    -webkit-appearance: none;
    appearance: none;
}
.pp-filter .form-select:focus {
    border-color: var(--pp-primary);
    box-shadow: 0 0 0 3px var(--pp-glow);
    background-color: #fff;
}
.pp-filter-tags { display: flex; gap: 0.4rem; flex-wrap: wrap; flex-grow: 1; }
.pp-filter-tag {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    background: linear-gradient(135deg, #fce7f3, #fbcfe8);
    color: var(--pp-primary-dark);
    border-radius: 16px;
    padding: 0.25rem 0.6rem;
    font-size: 0.65rem;
    font-weight: 700;
    border: 1px solid rgba(236,72,153,0.15);
    animation: tagPop 0.3s cubic-bezier(.4,0,.2,1);
}
@keyframes tagPop { from { transform: scale(0.8); opacity: 0; } to { transform: scale(1); opacity: 1; } }
.pp-filter-reset {
    background: transparent;
    color: var(--pp-muted);
    border: 1.5px solid var(--pp-border);
    border-radius: 8px;
    padding: 0.3rem 0.6rem;
    font-size: 0.65rem;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    transition: all 0.25s;
    white-space: nowrap;
}
.pp-filter-reset:hover {
    background: #fef2f2;
    color: #ef4444;
    border-color: #fecaca;
    text-decoration: none;
}

/* ─── TABLE CARD ─── */
.pp-table-wrap {
    max-width: 900px;
    margin: 0 auto;
    padding: 0 1rem;
}
.pp-table-card {
    background: var(--pp-card);
    border-radius: 14px;
    box-shadow: 0 1px 10px rgba(0,0,0,0.04);
    border: 1px solid rgba(0,0,0,0.04);
    overflow: hidden;
    position: relative;
}
/* Gradient border top */
.pp-table-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, #ec4899, #f472b6, #fb7185, #fda4af, #ec4899);
    background-size: 200% 100%;
    animation: gradientShift 4s linear infinite;
}
@keyframes gradientShift {
    0% { background-position: 0% 50%; }
    100% { background-position: 200% 50%; }
}
.pp-table-head {
    padding: 0.6rem 0.8rem 0.5rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #fce7f3;
}
.pp-table-head h5 {
    font-size: 0.75rem;
    font-weight: 800;
    color: var(--pp-text);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 0.4rem;
}
.pp-table-head h5 i { color: var(--pp-primary); }
.pp-count-badge {
    background: linear-gradient(135deg, var(--pp-primary), #f472b6);
    color: #fff;
    font-size: 0.58rem;
    padding: 2px 7px;
    border-radius: 12px;
    font-weight: 800;
    letter-spacing: 0.3px;
}
.pp-table {
    margin: 0;
    font-size: 0.72rem;
}
.pp-table thead th {
    background: #fdf2f8;
    color: var(--pp-muted);
    font-weight: 700;
    font-size: 0.6rem;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    padding: 0.5rem 0.7rem;
    border-bottom: 2px solid #fce7f3;
    white-space: nowrap;
}
.pp-table tbody td {
    padding: 0.55rem 0.7rem;
    vertical-align: middle;
    border-bottom: 1px solid #fdf2f8;
    color: var(--pp-text);
    transition: all 0.2s;
}
.pp-table tbody tr {
    transition: all 0.25s cubic-bezier(.4,0,.2,1);
    position: relative;
}
.pp-table tbody tr:hover {
    background: linear-gradient(90deg, rgba(236,72,153,0.04), rgba(244,114,182,0.02), transparent);
}
.pp-table tbody tr:hover td:first-child::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 2px;
    background: linear-gradient(180deg, var(--pp-primary), #f472b6);
    border-radius: 0 2px 2px 0;
}
.pp-table tbody tr:last-child td { border-bottom: none; }

/* ─── ROW NUM ─── */
.pp-row-num {
    width: 22px;
    height: 22px;
    background: linear-gradient(135deg, #fce7f3, #fbcfe8);
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.58rem;
    font-weight: 800;
    color: var(--pp-primary);
}

/* ─── MAPEL BADGE ─── */
.pp-mapel {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem 0.55rem;
    border-radius: 8px;
    font-size: 0.65rem;
    font-weight: 700;
    white-space: nowrap;
    border: 1px solid rgba(0,0,0,0.05);
    transition: all 0.2s;
}
.pp-mapel:hover { transform: scale(1.05); }
.pp-mapel-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    flex-shrink: 0;
}

/* ─── KELAS PILL ─── */
.pp-kelas {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    background: linear-gradient(135deg, #fdf2f8, #fce7f3);
    color: var(--pp-primary-dark);
    padding: 0.2rem 0.5rem;
    border-radius: 6px;
    font-size: 0.65rem;
    font-weight: 700;
    border: 1px solid rgba(236,72,153,0.1);
}
.pp-kelas i { font-size: 0.5rem; color: var(--pp-primary-light); }

/* ─── THEME ─── */
.pp-theme { max-width: 220px; }
.pp-theme-title {
    font-weight: 700;
    font-size: 0.72rem;
    color: var(--pp-text);
    line-height: 1.3;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.pp-theme-sub {
    font-size: 0.62rem;
    color: var(--pp-muted);
    margin-top: 0.1rem;
    line-height: 1.2;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* ─── TIME ─── */
.pp-time {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    font-size: 0.63rem;
    font-weight: 600;
    color: #059669;
    background: linear-gradient(135deg, #ecfdf5, #d1fae5);
    padding: 0.2rem 0.45rem;
    border-radius: 6px;
    white-space: nowrap;
}
.pp-time i { font-size: 0.55rem; }

/* ─── DATE ─── */
.pp-date {
    font-size: 0.63rem;
    color: var(--pp-muted);
    display: flex;
    align-items: center;
    gap: 0.2rem;
    white-space: nowrap;
}
.pp-date i { font-size: 0.55rem; color: var(--pp-primary-light); }

/* ─── ACTIONS ─── */
.pp-actions {
    display: flex;
    gap: 0.2rem;
    justify-content: center;
}
.pp-act {
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    font-size: 0.68rem;
    transition: all 0.25s cubic-bezier(.4,0,.2,1);
    border: none;
    cursor: pointer;
    text-decoration: none;
    position: relative;
}
.pp-act:hover { transform: translateY(-1px) scale(1.1); }
.pp-act.eye { background: #fdf2f8; color: #ec4899; }
.pp-act.eye:hover { background: #ec4899; color: #fff; box-shadow: 0 3px 10px rgba(236,72,153,0.35); }
.pp-act.dl { background: #ecfdf5; color: #059669; }
.pp-act.dl:hover { background: #059669; color: #fff; box-shadow: 0 3px 10px rgba(5,150,105,0.35); }
.pp-act.del { background: #fef2f2; color: #dc2626; }
.pp-act.del:hover { background: #dc2626; color: #fff; box-shadow: 0 3px 10px rgba(220,38,38,0.35); }

/* ─── EMPTY STATE ─── */
.pp-empty {
    padding: 2.5rem 1.5rem;
    text-align: center;
}
.pp-empty-visual {
    position: relative;
    width: 70px;
    height: 70px;
    margin: 0 auto 0.8rem;
}
.pp-empty-circle {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    border: 2px dashed rgba(236,72,153,0.2);
    animation: emptySpin 15s linear infinite;
}
@keyframes emptySpin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
.pp-empty-icon {
    position: absolute;
    inset: 10px;
    background: linear-gradient(135deg, #fce7f3, #fbcfe8);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    animation: emptyBounce 2.5s ease-in-out infinite;
}
.pp-empty-icon img {
    width: 36px;
    height: 36px;
    object-fit: contain;
    filter: drop-shadow(0 1px 3px rgba(236,72,153,0.2));
}
@keyframes emptyBounce {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-4px); }
}
.pp-empty h5 {
    font-weight: 800;
    font-size: 0.85rem;
    color: var(--pp-text);
    margin-bottom: 0.2rem;
}
.pp-empty p {
    color: var(--pp-muted);
    font-size: 0.72rem;
    margin-bottom: 0.8rem;
    max-width: 300px;
    margin-left: auto;
    margin-right: auto;
}
.pp-empty-btn {
    background: linear-gradient(135deg, var(--pp-primary), #f472b6);
    color: #fff;
    border: none;
    border-radius: 10px;
    padding: 0.5rem 1.2rem;
    font-weight: 800;
    font-size: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    text-decoration: none;
    box-shadow: 0 6px 20px rgba(99,102,241,0.35);
    position: relative;
    overflow: hidden;
}
.pp-empty-btn::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 60%);
    opacity: 0;
    transition: opacity 0.3s;
}
.pp-empty-btn:hover {
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 10px 30px rgba(99,102,241,0.4);
    color: #fff;
}
.pp-empty-btn:hover::before { opacity: 1; }

/* ─── FOOTER ─── */
.pp-footer {
    max-width: 900px;
    margin: 0 auto;
    padding: 0.4rem 1rem 1.2rem;
    text-align: center;
}
.pp-footer-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    background: var(--pp-card);
    border: 1px solid rgba(0,0,0,0.04);
    border-radius: 14px;
    padding: 0.3rem 0.7rem;
    font-size: 0.62rem;
    color: var(--pp-muted);
    box-shadow: 0 1px 4px rgba(0,0,0,0.03);
}
.pp-footer-pill strong { color: var(--pp-primary); font-weight: 800; }
.pp-footer-pill i { color: var(--pp-primary-light); font-size: 0.6rem; }

/* ─── ANIMATIONS ─── */
.pp-anim { opacity: 0; transform: translateY(12px); animation: ppSlideUp 0.5s cubic-bezier(.4,0,.2,1) forwards; }
.pp-anim:nth-child(1) { animation-delay: 0.05s; }
.pp-anim:nth-child(2) { animation-delay: 0.1s; }
.pp-anim:nth-child(3) { animation-delay: 0.15s; }
.pp-anim:nth-child(4) { animation-delay: 0.2s; }
.pp-anim:nth-child(5) { animation-delay: 0.25s; }
.pp-anim:nth-child(6) { animation-delay: 0.3s; }
.pp-table-anim { opacity: 0; transform: translateY(12px); animation: ppSlideUp 0.5s cubic-bezier(.4,0,.2,1) 0.3s forwards; }
.pp-empty-anim { opacity: 0; transform: translateY(12px); animation: ppSlideUp 0.5s cubic-bezier(.4,0,.2,1) 0.4s forwards; }
@keyframes ppSlideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Table row stagger */
.pp-table tbody tr {
    opacity: 0;
    animation: rowFadeIn 0.4s ease forwards;
}
.pp-table tbody tr:nth-child(1) { animation-delay: 0.35s; }
.pp-table tbody tr:nth-child(2) { animation-delay: 0.4s; }
.pp-table tbody tr:nth-child(3) { animation-delay: 0.45s; }
.pp-table tbody tr:nth-child(4) { animation-delay: 0.5s; }
.pp-table tbody tr:nth-child(5) { animation-delay: 0.55s; }
.pp-table tbody tr:nth-child(6) { animation-delay: 0.6s; }
.pp-table tbody tr:nth-child(7) { animation-delay: 0.65s; }
.pp-table tbody tr:nth-child(8) { animation-delay: 0.7s; }
.pp-table tbody tr:nth-child(9) { animation-delay: 0.75s; }
.pp-table tbody tr:nth-child(10) { animation-delay: 0.8s; }
@keyframes rowFadeIn {
    from { opacity: 0; transform: translateX(-10px); }
    to { opacity: 1; transform: translateX(0); }
}

/* ─── RESPONSIVE ─── */
@media (max-width: 768px) {
    .pp-hero { padding: 1.2rem 0.8rem 2rem; border-radius: 0 0 1.2rem 1.2rem; }
    .pp-hero h2 { font-size: 1rem; }
    .pp-hero-stats { gap: 0.6rem; }
    .pp-hero-stat-num { font-size: 0.9rem; }
    .pp-stats-row { grid-template-columns: repeat(2, 1fr); margin-top: -0.8rem; }
    .pp-filter { flex-direction: column; align-items: stretch; }
    .pp-filter .form-select { min-width: 100%; }
    .pp-theme { max-width: 130px; }
    .pp-act { width: 24px; height: 24px; font-size: 0.62rem; }
}
@media (max-width: 480px) {
    .pp-stats-row { grid-template-columns: 1fr 1fr; gap: 0.4rem; }
    .pp-stat-card { padding: 0.5rem; }
    .pp-stat-number { font-size: 1rem; }
    .pp-hero-btn { padding: 0.4rem 0.8rem; font-size: 0.7rem; }
}

/* ─── PRINT ─── */
@media print {
    .pp-hero, .pp-stats-row, .pp-filter, .pp-actions, .pp-footer { display: none !important; }
    .pp-table-card { box-shadow: none !important; border: 1px solid #ddd !important; border-radius: 0 !important; margin: 0 !important; }
    .pp-table-card::before { display: none !important; }
    .pp-table tbody tr { opacity: 1 !important; animation: none !important; }
}
</style>

<!-- ═══ HERO ═══ -->
<div class="pp-hero">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="pp-hero-content d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="pp-hero-icon">
                <img src="<?= base_url('/LOGO.png') ?>" alt="Logo">
            </div>
            <div>
                <h2><i class="bi bi-journal-richtext me-1"></i> Modul Ajar</h2>
                <p>Generator Modul Ajar Kurikulum Merdeka SMP — Otomatis dengan AI</p>
                <div class="pp-hero-stats">
                    <?php if ($ta_aktif): ?>
                    <div class="pp-hero-stat">
                        <div class="pp-hero-stat-num" style="font-size:0.8rem;"><?= e($ta_aktif['nama'] . ' · ' . $ta_aktif['semester']) ?></div>
                        <div class="pp-hero-stat-label">Tahun Ajaran</div>
                    </div>
                    <?php endif; ?>
                    <div class="pp-hero-stat">
                        <div class="pp-hero-stat-num"><?= $total ?></div>
                        <div class="pp-hero-stat-label">Total Modul</div>
                    </div>
                    <div class="pp-hero-stat">
                        <div class="pp-hero-stat-num"><?= count($mapelStats) ?></div>
                        <div class="pp-hero-stat-label">Mapel</div>
                    </div>
                    <div class="pp-hero-stat">
                        <div class="pp-hero-stat-num"><?= count($kelasStats) ?></div>
                        <div class="pp-hero-stat-label">Kelas</div>
                    </div>
                </div>
            </div>
        </div>
        <a href="<?= base_url('/pages/pembelajaran/generator.php') ?>" class="pp-hero-btn">
            <i class="bi bi-plus-lg"></i> Buat Baru
        </a>
    </div>
</div>

<!-- ═══ STATS ═══ -->
<div class="pp-stats-row">
    <a href="<?= base_url('/pages/pembelajaran/index.php') ?>" class="pp-stat-card pp-anim" style="<?= $total > 0 ? '' : 'opacity:0.5;' ?>">
        <div class="pp-stat-icon" style="background:linear-gradient(135deg,#ede9fe,#e0e7ff); color:#6366f1;">
            <i class="bi bi-collection-fill"></i>
        </div>
        <div class="pp-stat-number"><?= $total ?></div>
        <div class="pp-stat-label">Total Modul</div>
    </a>

    <?php
    $topMapel = array_slice($mapelStats, 0, 3);
    $statIcons = [
        'Matematika'       => ['icon'=>'bi-calculator-fill', 'bg'=>'linear-gradient(135deg,#dbeafe,#93c5fd)', 'color'=>'#1e40af'],
        'IPA'              => ['icon'=>'bi-lab-fill', 'bg'=>'linear-gradient(135deg,#dcfce7,#86efac)', 'color'=>'#166534'],
        'IPS'              => ['icon'=>'bi-globe-americas-fill', 'bg'=>'linear-gradient(135deg,#fef3c7,#fcd34d)', 'color'=>'#92400e'],
        'Bahasa Indonesia' => ['icon'=>'bi-translate', 'bg'=>'linear-gradient(135deg,#fce7f3,#f9a8d4)', 'color'=>'#9d174d'],
        'Bahasa Inggris'   => ['icon'=>'bi-chat-quote-fill', 'bg'=>'linear-gradient(135deg,#e0e7ff,#a5b4fc)', 'color'=>'#3730a3'],
    ];
    if (!empty($topMapel)):
        foreach ($topMapel as $tm):
            $si = $statIcons[$tm['mata_pelajaran']] ?? ['icon'=>'bi-book-fill', 'bg'=>'linear-gradient(135deg,#f1f5f9,#cbd5e1)', 'color'=>'#475569'];
    ?>
    <a href="<?= base_url('/pages/pembelajaran/index.php?mapel=' . urlencode($tm['mata_pelajaran'])) ?>" class="pp-stat-card pp-anim">
        <div class="pp-stat-icon" style="background:<?= $si['bg'] ?>; color:<?= $si['color'] ?>;">
            <i class="bi <?= $si['icon'] ?>"></i>
        </div>
        <div class="pp-stat-number"><?= $tm['cnt'] ?></div>
        <div class="pp-stat-label"><?= e($tm['mata_pelajaran']) ?></div>
    </a>
    <?php endforeach; else: ?>
    <div class="pp-stat-card pp-anim" style="opacity:0.4; cursor:default;">
        <div class="pp-stat-icon" style="background:linear-gradient(135deg,#f1f5f9,#e2e8f0); color:#94a3b8;">
            <i class="bi bi-inbox"></i>
        </div>
        <div class="pp-stat-number">—</div>
        <div class="pp-stat-label">Belum ada data</div>
    </div>
    <?php endif; ?>

    <?php
    $topKelas = array_slice($kelasStats, 0, 2);
    $kelasIcons = [
        7 => ['icon'=>'bi-geo-fill', 'bg'=>'linear-gradient(135deg,#dbeafe,#93c5fd)', 'color'=>'#1e40af'],
        8 => ['icon'=>'bi-compass-fill', 'bg'=>'linear-gradient(135deg,#e0e7ff,#a5b4fc)', 'color'=>'#3730a3'],
        9 => ['icon'=>'bi-trophy-fill', 'bg'=>'linear-gradient(135deg,#fef3c7,#fcd34d)', 'color'=>'#92400e'],
    ];
    foreach ($topKelas as $tk):
        $ki = $kelasIcons[$tk['kelas']] ?? ['icon'=>'bi-building', 'bg'=>'linear-gradient(135deg,#f1f5f9,#e2e8f0)', 'color'=>'#475569'];
    ?>
    <a href="<?= base_url('/pages/pembelajaran/index.php?kelas=' . $tk['kelas']) ?>" class="pp-stat-card pp-anim">
        <div class="pp-stat-icon" style="background:<?= $ki['bg'] ?>; color:<?= $ki['color'] ?>;">
            <i class="bi <?= $ki['icon'] ?>"></i>
        </div>
        <div class="pp-stat-number"><?= $tk['cnt'] ?></div>
        <div class="pp-stat-label">Kelas <?= $tk['kelas'] ?></div>
    </a>
    <?php endforeach; ?>
</div>

<!-- ═══ FILTER ═══ -->
<div class="pp-filter-wrap pp-anim">
    <div class="pp-filter">
        <span class="pp-filter-label"><i class="bi bi-funnel-fill"></i> Filter</span>
        <form method="GET" class="d-flex gap-2 flex-wrap align-items-center flex-grow-1">
            <div class="pp-filter-tags">
                <?php if ($filter_mapel): ?>
                    <span class="pp-filter-tag"><i class="bi bi-book"></i> <?= e($filter_mapel) ?></span>
                <?php endif; ?>
                <?php if ($filter_kelas): ?>
                    <span class="pp-filter-tag"><i class="bi bi-building"></i> Kelas <?= e($filter_kelas) ?></span>
                <?php endif; ?>
                <?php if ($filter_mapel || $filter_kelas): ?>
                    <a href="<?= base_url('/pages/pembelajaran/index.php') ?>" class="pp-filter-reset">
                        <i class="bi bi-x-lg"></i> Reset
                    </a>
                <?php endif; ?>
            </div>
            <select name="mapel" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">📋 Semua Mapel</option>
                <?php foreach ($mapelList as $m): ?>
                    <option value="<?= $m ?>" <?= $filter_mapel == $m ? 'selected' : '' ?>><?= $m ?></option>
                <?php endforeach; ?>
            </select>
            <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">🎓 Semua Kelas</option>
                <option value="7" <?= $filter_kelas == '7' ? 'selected' : '' ?>>Kelas 7</option>
                <option value="8" <?= $filter_kelas == '8' ? 'selected' : '' ?>>Kelas 8</option>
                <option value="9" <?= $filter_kelas == '9' ? 'selected' : '' ?>>Kelas 9</option>
            </select>
        </form>
    </div>
</div>

<!-- ═══ TABLE ═══ -->
<div class="pp-table-wrap pp-table-anim">
    <div class="pp-table-card">
        <div class="pp-table-head">
            <h5><i class="bi bi-list-ul"></i> Daftar Modul Ajar <span class="pp-count-badge"><?= $total ?></span></h5>
        </div>
        <div class="table-responsive">
            <table class="table pp-table">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Mata Pelajaran</th>
                        <th>Kelas</th>
                        <th>Tema / Sub Tema</th>
                        <th>Waktu</th>
                        <th>Tanggal</th>
                        <th class="text-center" style="width:105px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($row = $result->fetch_assoc()): ?>
                    <?php
                        $mc = $mapelColors[$row['mata_pelajaran']] ?? ['bg'=>'linear-gradient(135deg,#f1f5f9,#e2e8f0)', 'color'=>'#475569', 'icon'=>'bi-book', 'dot'=>'#94a3b8'];
                    ?>
                    <tr>
                        <td><span class="pp-row-num"><?= $no++ ?></span></td>
                        <td>
                            <span class="pp-mapel" style="background:<?= $mc['bg'] ?>; color:<?= $mc['color'] ?>;">
                                <span class="pp-mapel-dot" style="background:<?= $mc['dot'] ?>;"></span>
                                <?= e($row['mata_pelajaran']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="pp-kelas"><i class="bi bi-building"></i> <?= e($row['kelas']) ?> / <?= e($row['fase']) ?></span>
                        </td>
                        <td class="pp-theme">
                            <div class="pp-theme-title"><?= e($row['tema']) ?></div>
                            <?php if (!empty($row['sub_tema'])): ?>
                                <div class="pp-theme-sub"><?= e($row['sub_tema']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="pp-time"><i class="bi bi-clock-fill"></i> <?= $row['alokasi_waktu'] ?> JP × <?= $row['jumlah_pertemuan'] ?></span></td>
                        <td><span class="pp-date"><i class="bi bi-calendar-event"></i> <?= format_tanggal($row['created_at'], 'd M Y') ?></span></td>
                        <td>
                            <div class="pp-actions">
                                <a href="<?= base_url('/pages/pembelajaran/generator.php?id='.$row['id']) ?>" class="pp-act eye" title="Lihat / Edit">
                                    <i class="bi bi-eye-fill"></i>
                                </a>
                                <a href="<?= base_url('/pages/pembelajaran/download.php?id='.$row['id']) ?>" class="pp-act dl" title="Download DOC" target="_blank">
                                    <i class="bi bi-download"></i>
                                </a>
                                <form method="POST" action="<?= base_url('/pages/pembelajaran/hapus.php') ?>" style="display:inline;" onsubmit="return confirm('Yakin hapus modul ajar ini?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="pp-act del" title="Hapus" style="background:none;border:none;cursor:pointer;padding:0;">
                                        <i class="bi bi-trash-fill"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>

                    <?php if ($total === 0): ?>
                    <tr style="opacity:1 !important; animation:none !important;">
                        <td colspan="7">
                            <div class="pp-empty pp-empty-anim">
                                <div class="pp-empty-visual">
                                    <div class="pp-empty-circle"></div>
                                    <div class="pp-empty-icon">
                                        <img src="<?= base_url('/LOGO.png') ?>" alt="Logo">
                                    </div>
                                </div>
                                <h5>Belum Ada Modul Ajar</h5>
                                <p>Mulai buat Modul Ajar Kurikulum Merdeka dengan bantuan AI secara otomatis dan cepat</p>
                                <a href="<?= base_url('/pages/pembelajaran/generator.php') ?>" class="pp-empty-btn">
                                    <i class="bi bi-plus-lg"></i> Buat Sekarang
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ═══ FOOTER ═══ -->
<div class="pp-footer">
    <div class="pp-footer-pill">
        <i class="bi bi-info-circle-fill"></i>
        Total <strong><?= $total ?></strong> modul ajar tersimpan
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
