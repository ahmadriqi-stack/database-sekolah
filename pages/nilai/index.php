<?php
$page_title = 'Data Nilai';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

$filter_kelas = $_GET['kelas'] ?? '';
$filter_jabatan = $_GET['jabatan'] ?? '';

$sql = "SELECT n.*, s.nama_lengkap, s.nis, j.nama_jabatan, r.nama_kelas FROM nilai n JOIN siswa s ON n.siswa_id=s.id JOIN jabatan j ON n.jabatan_id=j.id JOIN rombel r ON n.rombel_id=r.id WHERE 1=1";
$params = [];
$types = '';

if ($filter_kelas) {
    $sql .= " AND n.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($filter_jabatan) {
    $sql .= " AND n.jabatan_id = ?";
    $params[] = $filter_jabatan;
    $types .= 'i';
}

$sql .= " ORDER BY r.nama_kelas, s.nama_lengkap, j.nama_jabatan";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$total_nilai = $result->num_rows;
$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$jabatans = $conn->query("SELECT id, nama_jabatan FROM jabatan ORDER BY nama_jabatan");

// Hitung rata-rata & distribusi predikat
$avg_nilai = 0;
$dist = ['A'=>0,'B'=>0,'C'=>0,'D'=>0,'E'=>0];
if ($total_nilai > 0) {
    $sum = 0;
    $tmp = $result->fetch_all(MYSQLI_ASSOC);
    foreach ($tmp as $r) {
        $sum += $r['nilai_akhir'];
        $p = hitung_predikat($r['nilai_akhir']);
        $dist[$p]++;
    }
    $avg_nilai = round($sum / $total_nilai, 1);
    // Re-run query so the while loop below can iterate
    if ($types) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    } else {
        $result = $conn->query($sql);
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Data Nilai — Elegant & Premium
   ═══════════════════════════════════════ */

/* ── Subtle BG Pattern ── */
body { position: relative; }
body::before {
    content: ''; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    background:
        radial-gradient(ellipse at 20% 50%, rgba(124,58,237,0.03) 0%, transparent 50%),
        radial-gradient(ellipse at 80% 20%, rgba(99,102,241,0.03) 0%, transparent 50%),
        radial-gradient(ellipse at 50% 80%, rgba(139,92,246,0.02) 0%, transparent 50%);
    pointer-events: none; z-index: -1;
}

/* ── Hero ── */
.nilai-hero {
    background: linear-gradient(135deg, #3b0764 0%, #5b21b6 25%, #7c3aed 50%, #8b5cf6 75%, #a78bfa 100%);
    border-radius: 24px; padding: 2rem 2.5rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.5rem;
    box-shadow: 0 20px 60px rgba(91,33,182,0.3), 0 0 0 1px rgba(255,255,255,0.1) inset;
}
.nilai-hero::before {
    content: ''; position: absolute; top: -100px; right: -80px;
    width: 350px; height: 350px;
    background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 60%);
    border-radius: 50%;
}
.nilai-hero::after {
    content: ''; position: absolute; bottom: -80px; left: 10%;
    width: 250px; height: 250px;
    background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 60%);
    border-radius: 50%;
}
/* Floating orbs */
.hero-orb {
    position: absolute; border-radius: 50%; pointer-events: none;
    animation: heroFloat 8s ease-in-out infinite;
}
.hero-orb-1 { width: 120px; height: 120px; background: rgba(167,139,250,0.15); top: -30px; right: 20%; animation-delay: 0s; }
.hero-orb-2 { width: 80px; height: 80px; background: rgba(196,181,253,0.1); bottom: -20px; left: 30%; animation-delay: 2s; }
.hero-orb-3 { width: 60px; height: 60px; background: rgba(221,214,254,0.08); top: 40%; right: 10%; animation-delay: 4s; }
@keyframes heroFloat {
    0%, 100% { transform: translate(0, 0) scale(1); }
    33% { transform: translate(10px, -15px) scale(1.05); }
    66% { transform: translate(-8px, 10px) scale(0.95); }
}

.nilai-hero h4 {
    font-size: 1.5rem; font-weight: 900; margin-bottom: 0.2rem;
    position: relative; z-index: 1; letter-spacing: -0.5px;
    text-shadow: 0 2px 10px rgba(0,0,0,0.15);
}
.nilai-hero p { font-size: 0.85rem; opacity: 0.85; margin-bottom: 0; position: relative; z-index: 1; }
.nilai-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.12); padding: 0.4em 1em;
    border-radius: 12px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(12px); border: 1px solid rgba(255,255,255,0.15);
    transition: all 0.3s ease;
}
.nilai-hero .hero-badge:hover {
    background: rgba(255,255,255,0.2); transform: translateY(-1px);
}
.nilai-hero .hero-actions .btn {
    border-radius: 12px; font-size: 0.78rem; font-weight: 600;
    padding: 0.5rem 1.2rem; border: 1.5px solid rgba(255,255,255,0.3);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    backdrop-filter: blur(8px); position: relative; overflow: hidden;
}
.nilai-hero .hero-actions .btn::before {
    content: ''; position: absolute; inset: 0;
    background: linear-gradient(135deg, rgba(255,255,255,0.1), transparent);
    opacity: 0; transition: opacity 0.3s ease;
}
.nilai-hero .hero-actions .btn:hover {
    background: #fff; color: #5b21b6; border-color: #fff;
    transform: translateY(-3px) scale(1.02);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}
.nilai-hero .hero-actions .btn:hover::before { opacity: 1; }

/* ── Stat Cards (Glass) ── */
.nilai-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.9rem; margin-bottom: 1.2rem; }
.nilai-stat {
    background: rgba(255,255,255,0.7); backdrop-filter: blur(20px);
    border-radius: 16px; padding: 1.1rem 1.2rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.04), 0 0 0 1px rgba(255,255,255,0.5) inset;
    border: 1px solid rgba(255,255,255,0.6);
    display: flex; align-items: center; gap: 0.9rem;
    transition: all 0.35s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    position: relative; overflow: hidden;
}
.nilai-stat::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: var(--stat-accent); border-radius: 16px 16px 0 0;
}
.nilai-stat:hover {
    transform: translateY(-5px) scale(1.02);
    box-shadow: 0 12px 35px rgba(0,0,0,0.1), 0 0 0 1px rgba(255,255,255,0.8) inset;
}
.nilai-stat .stat-icon {
    width: 48px; height: 48px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.2rem; flex-shrink: 0;
    box-shadow: 0 4px 12px var(--stat-shadow);
    transition: transform 0.3s ease;
}
.nilai-stat:hover .stat-icon { transform: scale(1.1) rotate(-5deg); }
.nilai-stat .stat-value {
    font-size: 1.6rem; font-weight: 900; line-height: 1; color: #0f172a;
    background: linear-gradient(135deg, #0f172a, #334155);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
    background-clip: text;
}
.nilai-stat .stat-label {
    font-size: 0.68rem; color: #94a3b8; font-weight: 600;
    text-transform: uppercase; letter-spacing: 0.5px; margin-top: 2px;
}

/* ── Toolbar ── */
.nilai-toolbar {
    background: rgba(255,255,255,0.7); backdrop-filter: blur(20px);
    border-radius: 16px; padding: 1rem 1.4rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.04), 0 0 0 1px rgba(255,255,255,0.5) inset;
    border: 1px solid rgba(255,255,255,0.6);
    margin-bottom: 1.2rem; display: flex; align-items: center; gap: 0.7rem; flex-wrap: wrap;
}
.nilai-toolbar .form-select {
    border-radius: 12px; border: 1.5px solid #e2e8f0;
    font-size: 0.8rem; padding: 0.5rem 0.9rem; background: #fff;
    transition: all 0.3s ease; width: auto;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}
.nilai-toolbar .form-select:focus {
    border-color: #7c3aed; box-shadow: 0 0 0 4px rgba(124,58,237,0.1), 0 2px 8px rgba(0,0,0,0.04);
}
.nilai-toolbar .btn {
    border-radius: 12px; font-size: 0.78rem; font-weight: 600;
    padding: 0.5rem 1.1rem; transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}
.nilai-toolbar .btn:hover { transform: translateY(-2px); }
.nilai-toolbar .toolbar-count {
    font-size: 0.75rem; color: #7c3aed; margin-left: auto;
    background: linear-gradient(135deg, #ede9fe, #f5f3ff); padding: 0.35em 0.8em;
    border-radius: 10px; font-weight: 700; border: 1px solid #ddd6fe;
}

/* ── Table Card ── */
.nilai-table-wrap {
    background: rgba(255,255,255,0.8); backdrop-filter: blur(20px);
    border-radius: 18px; overflow: hidden;
    box-shadow: 0 4px 24px rgba(0,0,0,0.06), 0 0 0 1px rgba(255,255,255,0.5) inset;
    border: 1px solid rgba(255,255,255,0.6);
}
.nilai-table-wrap .card-header-custom {
    padding: 1rem 1.4rem; font-size: 0.85rem; font-weight: 700;
    color: #1e293b; border-bottom: 1px solid rgba(0,0,0,0.06);
    display: flex; align-items: center; gap: 10px;
    background: linear-gradient(135deg, rgba(245,243,255,0.5), rgba(255,255,255,0.5));
}
.nilai-table-wrap .card-header-custom i {
    width: 32px; height: 32px; border-radius: 10px;
    background: linear-gradient(135deg, #7c3aed, #8b5cf6);
    color: #fff; display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem; box-shadow: 0 4px 12px rgba(124,58,237,0.3);
}

.nilai-table { width: 100%; font-size: 0.78rem; margin-bottom: 0; border-collapse: separate; border-spacing: 0; }
.nilai-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.6px; color: #64748b;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.75rem 0.8rem; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap; text-align: center;
    position: sticky; top: 0; z-index: 2;
}
.nilai-table thead th:nth-child(2),
.nilai-table thead th:nth-child(3),
.nilai-table thead th:nth-child(4),
.nilai-table thead th:nth-child(5) { text-align: left; }
.nilai-table tbody td {
    padding: 0.6rem 0.8rem; border-bottom: 1px solid rgba(0,0,0,0.04);
    vertical-align: middle; transition: all 0.2s ease;
    text-align: center;
}
.nilai-table tbody td:nth-child(2),
.nilai-table tbody td:nth-child(3),
.nilai-table tbody td:nth-child(4),
.nilai-table tbody td:nth-child(5) { text-align: left; }
.nilai-table tbody tr {
    transition: all 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}
.nilai-table tbody tr:hover td {
    background: linear-gradient(90deg, rgba(245,243,255,0.6), rgba(237,233,254,0.3));
}
.nilai-table tbody tr:last-child td { border-bottom: none; }

/* ── Score Cells ── */
.nilai-score {
    font-size: 0.82rem; font-weight: 600; color: #475569;
    font-variant-numeric: tabular-nums;
}
.nilai-akhir {
    font-size: 0.95rem; font-weight: 900; color: #0f172a;
    font-variant-numeric: tabular-nums;
}

/* ── Predikat Pills ── */
.nilai-predikat {
    font-size: 0.72rem; font-weight: 800; padding: 0.35em 0.7em;
    border-radius: 8px; display: inline-flex; align-items: center;
    justify-content: center; min-width: 32px;
    letter-spacing: 0.3px; box-shadow: 0 2px 8px var(--pred-shadow);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}
.nilai-predikat:hover { transform: scale(1.15) rotate(-3deg); }
.nilai-predikat-A { background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46; --pred-shadow: rgba(16,185,129,0.3); }
.nilai-predikat-B { background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #1e40af; --pred-shadow: rgba(59,130,246,0.3); }
.nilai-predikat-C { background: linear-gradient(135deg, #fef3c7, #fde68a); color: #92400e; --pred-shadow: rgba(245,158,11,0.3); }
.nilai-predikat-D { background: linear-gradient(135deg, #ffedd5, #fed7aa); color: #9a3412; --pred-shadow: rgba(249,115,22,0.3); }
.nilai-predikat-E { background: linear-gradient(135deg, #fee2e2, #fecaca); color: #991b1b; --pred-shadow: rgba(239,68,68,0.3); }

/* ── Badge Kelas & Mapel ── */
.nilai-badge-kelas {
    background: linear-gradient(135deg, #ede9fe, #ddd6fe); color: #6d28d9;
    font-size: 0.7rem; font-weight: 700; padding: 0.3em 0.65em;
    border-radius: 8px; border: 1px solid rgba(139,92,246,0.2);
}
.nilai-badge-mapel {
    background: linear-gradient(135deg, #ecfdf5, #d1fae5); color: #065f46;
    font-size: 0.7rem; font-weight: 700; padding: 0.3em 0.65em;
    border-radius: 8px; border: 1px solid rgba(16,185,129,0.2);
}

/* ── NIS Code ── */
.nilai-nis {
    font-size: 0.72rem; font-weight: 600; color: #64748b;
    background: #f1f5f9; padding: 0.2em 0.5em; border-radius: 6px;
    font-family: 'SF Mono', 'Cascadia Code', 'Consolas', monospace;
}

/* ── Row stagger ── */
.nilai-table tbody tr {
    opacity: 0; animation: nilaiRowIn 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
}
.nilai-table tbody tr:nth-child(1) { animation-delay: 0.03s; }
.nilai-table tbody tr:nth-child(2) { animation-delay: 0.06s; }
.nilai-table tbody tr:nth-child(3) { animation-delay: 0.09s; }
.nilai-table tbody tr:nth-child(4) { animation-delay: 0.12s; }
.nilai-table tbody tr:nth-child(5) { animation-delay: 0.15s; }
.nilai-table tbody tr:nth-child(6) { animation-delay: 0.18s; }
.nilai-table tbody tr:nth-child(7) { animation-delay: 0.21s; }
.nilai-table tbody tr:nth-child(8) { animation-delay: 0.24s; }
.nilai-table tbody tr:nth-child(9) { animation-delay: 0.27s; }
.nilai-table tbody tr:nth-child(10) { animation-delay: 0.30s; }
.nilai-table tbody tr:nth-child(n+11) { animation-delay: 0.33s; }
@keyframes nilaiRowIn {
    from { opacity: 0; transform: translateY(12px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

/* ── Empty State ── */
.nilai-empty {
    padding: 4rem 1rem; text-align: center;
}
.nilai-empty .empty-icon {
    width: 90px; height: 90px; border-radius: 50%;
    background: linear-gradient(135deg, #ede9fe, #f5f3ff);
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1.2rem; font-size: 2.2rem; color: #8b5cf6;
    box-shadow: 0 8px 30px rgba(139,92,246,0.15);
    animation: emptyPulse 3s ease-in-out infinite;
}
@keyframes emptyPulse {
    0%, 100% { transform: scale(1); box-shadow: 0 8px 30px rgba(139,92,246,0.15); }
    50% { transform: scale(1.05); box-shadow: 0 12px 40px rgba(139,92,246,0.2); }
}
.nilai-empty h5 { color: #1e293b; font-weight: 700; margin-bottom: 0.4rem; }
.nilai-empty p { color: #94a3b8; font-size: 0.88rem; margin-bottom: 1rem; }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .nilai-stats { grid-template-columns: repeat(2, 1fr); gap: 0.6rem; }
    .nilai-hero .d-flex { flex-direction: column; gap: 1rem; }
    .nilai-hero .hero-actions { width: 100%; display: flex; flex-wrap: wrap; }
    .nilai-hero .hero-actions .btn { flex: 1; min-width: 120px; }
}
@media (max-width: 767.98px) {
    .nilai-stats { grid-template-columns: 1fr 1fr; }
    .nilai-hero { padding: 1.5rem; border-radius: 18px; }
    .nilai-hero h4 { font-size: 1.2rem; }
    .nilai-table { font-size: 0.72rem; }
    .nilai-table thead th, .nilai-table tbody td { padding: 0.5rem 0.55rem; }
    .nilai-toolbar { padding: 0.8rem 1rem; }
}
@media (max-width: 480px) {
    .nilai-stats { grid-template-columns: 1fr; }
    .nilai-hero h4 { font-size: 1.1rem; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="nilai-hero">
    <div class="hero-orb hero-orb-1"></div>
    <div class="hero-orb hero-orb-2"></div>
    <div class="hero-orb hero-orb-3"></div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h4><i class="bi bi-pencil-square me-2"></i>Data Nilai</h4>
            <p>Kelola data nilai siswa per mata pelajaran</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-journal-text me-1"></i><?= $total_nilai ?> Nilai</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/nilai/import.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-upload me-1"></i> Import
                </a>
                <a href="<?= base_url('/pages/nilai/input.php') ?>" class="btn btn-warning">
                    <i class="bi bi-plus-circle me-1"></i> Input Nilai
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Stat Cards ═══ -->
<div class="nilai-stats">
    <div class="nilai-stat" style="--stat-accent: linear-gradient(90deg, #7c3aed, #a78bfa);">
        <div class="stat-icon" style="background: linear-gradient(135deg, #7c3aed, #a78bfa); color: #fff; --stat-shadow: rgba(124,58,237,0.3);">
            <i class="bi bi-journal-text"></i>
        </div>
        <div>
            <div class="stat-value" id="statTotal">0</div>
            <div class="stat-label">Total Nilai</div>
        </div>
    </div>
    <div class="nilai-stat" style="--stat-accent: linear-gradient(90deg, #059669, #34d399);">
        <div class="stat-icon" style="background: linear-gradient(135deg, #059669, #34d399); color: #fff; --stat-shadow: rgba(5,150,105,0.3);">
            <i class="bi bi-graph-up-arrow"></i>
        </div>
        <div>
            <div class="stat-value"><?= $avg_nilai ?></div>
            <div class="stat-label">Rata-rata</div>
        </div>
    </div>
    <div class="nilai-stat" style="--stat-accent: linear-gradient(90deg, #2563eb, #60a5fa);">
        <div class="stat-icon" style="background: linear-gradient(135deg, #2563eb, #60a5fa); color: #fff; --stat-shadow: rgba(37,99,235,0.3);">
            <i class="bi bi-building"></i>
        </div>
        <div>
            <div class="stat-value"><?= $rombels->num_rows ?></div>
            <div class="stat-label">Kelas</div>
        </div>
    </div>
    <div class="nilai-stat" style="--stat-accent: linear-gradient(90deg, #f59e0b, #fbbf24);">
        <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #fbbf24); color: #fff; --stat-shadow: rgba(245,158,11,0.3);">
            <i class="bi bi-trophy-fill"></i>
        </div>
        <div>
            <div class="stat-value"><?= $dist['A'] ?></div>
            <div class="stat-label">Predikat A</div>
        </div>
    </div>
</div>

<!-- ═══ Toolbar: Filter ═══ -->
<div class="nilai-toolbar">
    <form method="GET" class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
        <label class="form-label mb-0 fw-semibold" style="font-size:0.78rem; color:#64748b;">
            <i class="bi bi-funnel me-1"></i>Filter:
        </label>
        <select name="kelas" class="form-select" style="width:auto;">
            <option value="">Semua Kelas</option>
            <?php $rombels ? $rombels->data_seek(0) : null; while ($r = $rombels->fetch_assoc()): ?>
                <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
            <?php endwhile; ?>
        </select>
        <select name="jabatan" class="form-select" style="width:auto;">
            <option value="">Semua Mapel</option>
            <?php $jabatans ? $jabatans->data_seek(0) : null; while ($j = $jabatans->fetch_assoc()): ?>
                <option value="<?= $j['id'] ?>" <?= $filter_jabatan == $j['id'] ? 'selected' : '' ?>><?= e($j['nama_jabatan']) ?></option>
            <?php endwhile; ?>
        </select>
        <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i> Filter</button>
        <?php if ($filter_kelas || $filter_jabatan): ?>
            <a href="<?= base_url('/pages/nilai/index.php') ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-x-lg"></i>
            </a>
        <?php endif; ?>
        <span class="toolbar-count"><?= $total_nilai ?> data</span>
    </form>
</div>

<!-- ═══ Table ═══ -->
<div class="nilai-table-wrap">
    <div class="card-header-custom">
        <i class="bi bi-table"></i> Daftar Nilai
    </div>
    <div class="table-responsive">
        <table class="nilai-table">
            <thead>
                <tr>
                    <th width="35">#</th>
                    <th>NIS</th>
                    <th>Nama Siswa</th>
                    <th>Kelas</th>
                    <th>Mapel</th>
                    <th>Tugas</th>
                    <th>UTS</th>
                    <th>UAS</th>
                    <th>Akhir</th>
                    <th>Predikat</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $no = 1;
                while ($row = $result->fetch_assoc()):
                    $predikat = hitung_predikat($row['nilai_akhir']);
                ?>
                <tr>
                    <td style="color:#94a3b8; font-weight:600;"><?= $no++ ?></td>
                    <td><span class="nilai-nis"><?= e($row['nis'] ?? '-') ?></span></td>
                    <td><strong style="color:#0f172a;"><?= e($row['nama_lengkap']) ?></strong></td>
                    <td><span class="nilai-badge-kelas"><?= e($row['nama_kelas']) ?></span></td>
                    <td><span class="nilai-badge-mapel"><?= e($row['nama_jabatan']) ?></span></td>
                    <td class="nilai-score"><?= $row['tugas'] ?></td>
                    <td class="nilai-score"><?= $row['uts'] ?></td>
                    <td class="nilai-score"><?= $row['uas'] ?></td>
                    <td class="nilai-akhir"><?= $row['nilai_akhir'] ?></td>
                    <td><span class="nilai-predikat nilai-predikat-<?= $predikat ?>"><?= $predikat ?></span></td>
                </tr>
                <?php endwhile; ?>
                <?php if ($total_nilai === 0): ?>
                <tr>
                    <td colspan="10">
                        <div class="nilai-empty">
                            <div class="empty-icon"><i class="bi bi-inbox"></i></div>
                            <h5>Belum Ada Data Nilai</h5>
                            <p>Mulai input nilai siswa untuk melihat data di sini</p>
                            <a href="<?= base_url('/pages/nilai/input.php') ?>" class="btn btn-primary" style="background: linear-gradient(135deg, #7c3aed, #8b5cf6); border:none; padding: 10px 24px; border-radius: 12px; font-weight: 600; box-shadow: 0 6px 20px rgba(124,58,237,0.3);">
                                <i class="bi bi-plus-circle me-1"></i> Input Nilai Sekarang
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Count-up animation
document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('statTotal');
    if (!el) return;
    const target = <?= $total_nilai ?>;
    let cur = 0;
    const step = Math.max(1, Math.ceil(target / 30));
    const timer = setInterval(() => {
        cur += step;
        if (cur >= target) { cur = target; clearInterval(timer); }
        el.textContent = cur.toLocaleString('id-ID');
    }, 20);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
