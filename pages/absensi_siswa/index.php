<?php
$page_title = 'Dashboard Absensi';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$isAbsAdmin = (get_user_role() === 'admin');
$absGuruId = 0;
if (!$isAbsAdmin) {
    $stmtG = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
    $uid = $_SESSION['user_id'] ?? 0;
    $stmtG->bind_param("i", $uid);
    $stmtG->execute();
    $rowG = $stmtG->get_result()->fetch_assoc();
    $stmtG->close();
    $absGuruId = intval($rowG['referensi_id'] ?? 0);
    if ($absGuruId <= 0) {
        set_flash('danger', 'Akses absensi hanya untuk admin atau wali kelas.');
        redirect(base_url('/index.php'));
    }
}

$today = date('Y-m-d');
$bulan = date('Y-m');

// Scope: admin = semua; guru = kelas yang diampu (wali)
$scopeWhere = $isAbsAdmin ? '' : " AND s.rombel_id IN (SELECT id FROM rombel WHERE wali_kelas_id=" . (int)$absGuruId . ")";

// Get today's stats (scoped)
$stmt = $conn->prepare("SELECT
    COUNT(*) as total,
    SUM(a.status='hadir') as hadir,
    SUM(a.status='terlambat') as terlambat,
    SUM(a.status='sakit') as sakit,
    SUM(a.status='izin') as izin,
    SUM(a.status='alpha') as alpha
    FROM absensi_siswa a
    JOIN siswa s ON a.siswa_id = s.id
    WHERE a.tanggal = ?" . $scopeWhere);
$stmt->bind_param('s', $today);
$statsToday = $stmt->execute() ? $stmt->get_result()->fetch_assoc() : [];
$stmt->close();

// Get total active students (scoped)
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM siswa WHERE status='aktif'" . $scopeWhere);
$stmt->execute();
$totalSiswa = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// Get recent attendance (scoped)
$stmt = $conn->prepare("SELECT a.*, s.nama_lengkap, s.nisn, r.nama_kelas
    FROM absensi_siswa a
    JOIN siswa s ON a.siswa_id = s.id
    LEFT JOIN rombel r ON s.rombel_id = r.id
    WHERE a.tanggal = ?" . $scopeWhere . "
    ORDER BY a.created_at DESC
    LIMIT 20");
$stmt->bind_param('s', $today);
$stmt->execute();
$recentAbsensi = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get class breakdown (scoped)
$kelasAbsensi = $conn->query("SELECT
    r.id as rombel_id,
    r.nama_kelas,
    COUNT(*) as total_scan,
    SUM(a.status='hadir') as hadir,
    SUM(a.status='sakit') as sakit,
    SUM(a.status='izin') as izin,
    SUM(a.status='alpha') as alpha
    FROM absensi_siswa a
    JOIN siswa s ON a.siswa_id = s.id
    JOIN rombel r ON s.rombel_id = r.id
    WHERE a.tanggal = '$today'" . $scopeWhere . "
    GROUP BY r.id, r.nama_kelas
    ORDER BY r.nama_kelas")->fetch_all(MYSQLI_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══ ABSENSI DASHBOARD - Purple Theme ═══ */
.absensi-page {
    min-height:100vh;
    background:linear-gradient(135deg, #faf5ff 0%, #f3e8ff 50%, #ede9fe 100%);
    padding:1.5rem;
    position:relative;
    overflow:hidden;
}

/* Animated background orbs */
.absensi-page::before,
.absensi-page::after {
    content:'';
    position:fixed;
    border-radius:50%;
    pointer-events:none;
    opacity:0.4;
}
.absensi-page::before {
    width:400px; height:400px;
    background:radial-gradient(circle, rgba(168,85,247,0.2) 0%, transparent 70%);
    top:-100px; right:-100px;
    animation:floatOrb 15s ease-in-out infinite;
}
.absensi-page::after {
    width:300px; height:300px;
    background:radial-gradient(circle, rgba(139,92,246,0.15) 0%, transparent 70%);
    bottom:-50px; left:-50px;
    animation:floatOrb 12s ease-in-out infinite reverse;
}
@keyframes floatOrb {
    0%,100%{transform:translate(0,0) scale(1);}
    50%{transform:translate(30px,-30px) scale(1.1);}
}

/* Header */
.absensi-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:1.5rem;
    flex-wrap:wrap;
    gap:0.8rem;
    position:relative;
    z-index:1;
}
.abs-header-left {
    display:flex;
    align-items:center;
    gap:1rem;
}
.abs-header-icon {
    width:56px; height:56px;
    border-radius:16px;
    background:linear-gradient(135deg, #8b5cf6, #a78bfa, #c4b5fd);
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:1.5rem;
    color:#fff;
    box-shadow:0 8px 25px rgba(139,92,246,0.35);
    animation:pulseIcon 3s ease-in-out infinite;
}
@keyframes pulseIcon {
    0%,100%{transform:scale(1); box-shadow:0 8px 25px rgba(139,92,246,0.35);}
    50%{transform:scale(1.05); box-shadow:0 12px 35px rgba(139,92,246,0.45);}
}
.abs-header-text h4 {
    font-weight:800;
    color:#1e1b4b;
    margin:0;
    font-size:1.4rem;
    letter-spacing:-0.5px;
}
.abs-header-text p {
    font-size:0.8rem;
    color:#7c3aed;
    margin:0;
    font-weight:500;
}
.absensi-header-actions {
    display:flex;
    gap:0.5rem;
}
.abs-btn {
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:0.6rem 1.2rem;
    border-radius:12px;
    font-size:0.82rem;
    font-weight:700;
    border:none;
    cursor:pointer;
    transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
    text-decoration:none;
}
.abs-btn-scan {
    background:linear-gradient(135deg, #8b5cf6, #a78bfa);
    color:#fff;
    box-shadow:0 4px 15px rgba(139,92,246,0.35);
}
.abs-btn-scan:hover {
    transform:translateY(-2px) scale(1.02);
    box-shadow:0 8px 25px rgba(139,92,246,0.45);
    color:#fff;
}
.abs-btn-outline {
    background:rgba(255,255,255,0.9);
    color:#6b21a8;
    border:2px solid #e9d5ff;
}
.abs-btn-outline:hover {
    background:#f5f3ff;
    border-color:#c4b5fd;
    transform:translateY(-2px);
    color:#6b21a8;
}

/* Stats Grid */
.abs-stats-grid {
    display:grid;
    grid-template-columns:repeat(4, 1fr);
    gap:1rem;
    margin-bottom:1.5rem;
    position:relative;
    z-index:1;
}
@media (max-width:900px) {
    .abs-stats-grid { grid-template-columns:repeat(2, 1fr); }
}
@media (max-width:500px) {
    .abs-stats-grid { grid-template-columns:1fr; }
}
.abs-stat-card {
    background:rgba(255,255,255,0.92);
    backdrop-filter:blur(20px);
    border-radius:18px;
    padding:1.2rem;
    text-align:center;
    box-shadow:0 4px 20px rgba(139,92,246,0.08);
    border:1px solid rgba(139,92,246,0.12);
    position:relative;
    overflow:hidden;
    transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
}
.abs-stat-card:hover {
    transform:translateY(-4px) scale(1.02);
    box-shadow:0 12px 35px rgba(139,92,246,0.18);
}
.abs-stat-card::before {
    content:'';
    position:absolute;
    top:0; left:0; right:0;
    height:4px;
}
.abs-stat-card.hadir::before { background:linear-gradient(90deg, #8b5cf6, #a78bfa); }
.abs-stat-card.terlambat::before { background:linear-gradient(90deg, #f59e0b, #fbbf24); }
.abs-stat-card.sakit::before { background:linear-gradient(90deg, #6366f1, #818cf8); }
.abs-stat-card.alpha::before { background:linear-gradient(90deg, #ec4899, #f472b6); }

.abs-stat-icon {
    width:48px;
    height:48px;
    border-radius:14px;
    display:flex;
    align-items:center;
    justify-content:center;
    margin:0 auto 0.6rem;
    font-size:1.3rem;
}
.abs-stat-card.hadir .abs-stat-icon { background:linear-gradient(135deg, #8b5cf6, #a78bfa); color:#fff; box-shadow:0 4px 15px rgba(139,92,246,0.3); }
.abs-stat-card.terlambat .abs-stat-icon { background:linear-gradient(135deg, #f59e0b, #fbbf24); color:#fff; box-shadow:0 4px 15px rgba(245,158,11,0.3); }
.abs-stat-card.sakit .abs-stat-icon { background:linear-gradient(135deg, #6366f1, #818cf8); color:#fff; box-shadow:0 4px 15px rgba(99,102,241,0.3); }
.abs-stat-card.alpha .abs-stat-icon { background:linear-gradient(135deg, #ec4899, #f472b6); color:#fff; box-shadow:0 4px 15px rgba(236,72,153,0.3); }

.abs-stat-number {
    font-size:2rem;
    font-weight:900;
    line-height:1;
    margin-bottom:0.2rem;
}
.abs-stat-card.hadir .abs-stat-number { color:#7c3aed; }
.abs-stat-card.terlambat .abs-stat-number { color:#d97706; }
.abs-stat-card.sakit .abs-stat-number { color:#4f46e5; }
.abs-stat-card.alpha .abs-stat-number { color:#db2777; }

.abs-stat-label {
    font-size:0.72rem;
    color:#6b7280;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:0.5px;
}

/* Progress Card */
.abs-progress-card {
    background:rgba(255,255,255,0.92);
    backdrop-filter:blur(20px);
    border-radius:18px;
    padding:1.2rem 1.5rem;
    margin-bottom:1.5rem;
    box-shadow:0 4px 20px rgba(139,92,246,0.08);
    border:1px solid rgba(139,92,246,0.12);
    position:relative;
    z-index:1;
}
.abs-progress-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:0.8rem;
}
.abs-progress-title {
    font-weight:700;
    font-size:0.85rem;
    color:#1e1b4b;
}
.abs-progress-title i { color:#8b5cf6; margin-right:6px; }
.abs-progress-percent {
    font-weight:800;
    font-size:1.1rem;
    color:#7c3aed;
}
.abs-progress {
    background:linear-gradient(90deg, #f3e8ff, #ede9fe);
    border-radius:10px;
    height:12px;
    overflow:hidden;
    position:relative;
}
.abs-progress-bar {
    height:100%;
    border-radius:10px;
    background:linear-gradient(90deg, #8b5cf6, #a78bfa, #c4b5fd);
    transition:width 0.8s cubic-bezier(0.4,0,0.2,1);
    position:relative;
    overflow:hidden;
}
.abs-progress-bar::after {
    content:'';
    position:absolute;
    top:0; left:0; right:0; bottom:0;
    background:linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
    animation:shimmerProgress 2s infinite;
}
@keyframes shimmerProgress {
    0%{transform:translateX(-100%);}
    100%{transform:translateX(100%);}
}
.abs-progress-info {
    display:flex;
    justify-content:space-between;
    margin-top:0.6rem;
    font-size:0.75rem;
    color:#6b7280;
    font-weight:600;
}
.abs-progress-info span:first-child { color:#7c3aed; }

/* Two columns */
.abs-two-col {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:1rem;
    position:relative;
    z-index:1;
}
@media (max-width:768px) {
    .abs-two-col { grid-template-columns:1fr; }
}

/* Card */
.abs-card {
    background:rgba(255,255,255,0.92);
    backdrop-filter:blur(20px);
    border-radius:18px;
    box-shadow:0 4px 20px rgba(139,92,246,0.08);
    border:1px solid rgba(139,92,246,0.12);
    overflow:hidden;
}
.abs-card-header {
    padding:1rem 1.2rem;
    border-bottom:1px solid rgba(139,92,246,0.1);
    display:flex;
    align-items:center;
    justify-content:space-between;
    background:linear-gradient(135deg, rgba(139,92,246,0.05), rgba(167,139,250,0.05));
}
.abs-card-header h6 {
    margin:0;
    font-weight:800;
    font-size:0.9rem;
    color:#1e1b4b;
    display:flex;
    align-items:center;
    gap:8px;
}
.abs-card-header h6 i { color:#8b5cf6; }
.abs-card-header .badge-date {
    font-size:0.72rem;
    color:#7c3aed;
    font-weight:600;
    background:rgba(139,92,246,0.1);
    padding:0.3em 0.8em;
    border-radius:8px;
}
.abs-card-body {
    padding:1rem 1.2rem;
    max-height:350px;
    overflow-y:auto;
}

/* Custom scrollbar */
.abs-card-body::-webkit-scrollbar { width:6px; }
.abs-card-body::-webkit-scrollbar-track { background:#f3e8ff; border-radius:10px; }
.abs-card-body::-webkit-scrollbar-thumb { background:linear-gradient(180deg, #c4b5fd, #a78bfa); border-radius:10px; }

/* Attendance List */
.abs-list-item {
    display:flex;
    align-items:center;
    gap:0.7rem;
    padding:0.6rem 0;
    border-bottom:1px solid rgba(139,92,246,0.06);
    transition:background 0.2s;
}
.abs-list-item:hover { background:rgba(139,92,246,0.03); border-radius:10px; }
.abs-list-item:last-child { border-bottom:none; }
.abs-list-avatar {
    width:36px;
    height:36px;
    border-radius:10px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:800;
    font-size:0.8rem;
    color:#fff;
    flex-shrink:0;
}
.abs-list-avatar.hadir { background:linear-gradient(135deg, #8b5cf6, #a78bfa); box-shadow:0 3px 10px rgba(139,92,246,0.25); }
.abs-list-avatar.terlambat { background:linear-gradient(135deg, #f59e0b, #fbbf24); box-shadow:0 3px 10px rgba(245,158,11,0.25); }
.abs-list-avatar.sakit { background:linear-gradient(135deg, #6366f1, #818cf8); box-shadow:0 3px 10px rgba(99,102,241,0.25); }
.abs-list-avatar.alpha { background:linear-gradient(135deg, #ec4899, #f472b6); box-shadow:0 3px 10px rgba(236,72,153,0.25); }
.abs-list-info { flex:1; min-width:0; }
.abs-list-name {
    font-weight:700;
    font-size:0.82rem;
    color:#1e1b4b;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}
.abs-list-class {
    font-size:0.7rem;
    color:#7c3aed;
    display:flex;
    align-items:center;
    gap:4px;
}
.abs-list-class .status-badge {
    font-size:0.65rem;
    padding:0.15em 0.5em;
    border-radius:5px;
    font-weight:600;
}
.abs-list-class .status-badge.hadir { background:rgba(139,92,246,0.1); color:#7c3aed; }
.abs-list-class .status-badge.terlambat { background:rgba(245,158,11,0.1); color:#d97706; }
.abs-list-time {
    font-size:0.78rem;
    font-weight:700;
    color:#7c3aed;
    background:rgba(139,92,246,0.08);
    padding:0.3em 0.6em;
    border-radius:8px;
}

/* Class stats */
.abs-class-item {
    display:flex;
    align-items:center;
    gap:0.7rem;
    padding:0.6rem 0;
    border-bottom:1px solid rgba(139,92,246,0.06);
    transition:background 0.2s;
}
.abs-class-item:hover { background:rgba(139,92,246,0.03); border-radius:10px; }
.abs-class-item:last-child { border-bottom:none; }
.abs-class-badge {
    width:40px;
    height:40px;
    border-radius:12px;
    background:linear-gradient(135deg, #8b5cf6, #a78bfa);
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-weight:800;
    font-size:0.7rem;
    flex-shrink:0;
    box-shadow:0 4px 12px rgba(139,92,246,0.25);
}
.abs-class-info { flex:1; }
.abs-class-name {
    font-weight:700;
    font-size:0.82rem;
    color:#1e1b4b;
    margin-bottom:0.2rem;
}
.abs-class-bar {
    display:flex;
    gap:0.8rem;
    font-size:0.7rem;
}
.abs-class-hadir { color:#7c3aed; font-weight:700; }
.abs-class-terlambat { color:#d97706; font-weight:700; }
.abs-class-progress {
    width:100%;
    height:6px;
    background:#f3e8ff;
    border-radius:10px;
    margin-top:0.4rem;
    overflow:hidden;
}
.abs-class-progress-bar {
    height:100%;
    background:linear-gradient(90deg, #8b5cf6, #a78bfa);
    border-radius:10px;
}

/* Empty state */
.abs-empty {
    text-align:center;
    padding:2.5rem 1rem;
}
.abs-empty-icon {
    width:80px; height:80px;
    border-radius:50%;
    background:linear-gradient(135deg, #f3e8ff, #e9d5ff);
    display:flex;
    align-items:center;
    justify-content:center;
    margin:0 auto 1rem;
    font-size:2rem;
    color:#8b5cf6;
    animation:bounce 2s ease-in-out infinite;
}
@keyframes bounce {
    0%,100%{transform:translateY(0);}
    50%{transform:translateY(-8px);}
}
.abs-empty h6 {
    font-weight:700;
    color:#1e1b4b;
    margin-bottom:0.3rem;
}
.abs-empty p {
    color:#7c3aed;
    font-size:0.85rem;
    margin:0;
}
</style>

<div class="absensi-page">
    <!-- Header -->
    <div class="absensi-header">
        <div class="abs-header-left">
            <div class="abs-header-icon">
                <i class="bi bi-calendar-check"></i>
            </div>
            <div class="abs-header-text">
                <h4>Dashboard Absensi</h4>
                <p>Monitor kehadiran siswa hari ini<?= $isAbsAdmin ? '' : ' (kelas yang Anda ampu)' ?></p>
            </div>
        </div>
        <div class="absensi-header-actions">
            <a href="<?= base_url('/pages/absensi_siswa/input.php?tanggal=' . $today) ?>" class="abs-btn abs-btn-scan">
                <i class="bi bi-pencil-square"></i> Input Absensi
            </a>
            <?php if ($isAbsAdmin): ?>
            <button class="abs-btn abs-btn-outline" onclick="exportCSV()">
                <i class="bi bi-download"></i> Export
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats Grid -->
    <div class="abs-stats-grid">
        <div class="abs-stat-card hadir">
            <div class="abs-stat-icon">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            <div class="abs-stat-number"><?= intval($statsToday['hadir'] ?? 0) ?></div>
            <div class="abs-stat-label">Hadir</div>
        </div>
        <div class="abs-stat-card terlambat">
            <div class="abs-stat-icon">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>
            <div class="abs-stat-number"><?= intval($statsToday['sakit'] ?? 0) ?></div>
            <div class="abs-stat-label">Sakit</div>
        </div>
        <div class="abs-stat-card sakit">
            <div class="abs-stat-icon">
                <i class="bi bi-envelope-paper-fill"></i>
            </div>
            <div class="abs-stat-number"><?= intval($statsToday['izin'] ?? 0) ?></div>
            <div class="abs-stat-label">Izin</div>
        </div>
        <div class="abs-stat-card alpha">
            <div class="abs-stat-icon">
                <i class="bi bi-x-circle-fill"></i>
            </div>
            <div class="abs-stat-number"><?= intval($statsToday['alpha'] ?? 0) ?></div>
            <div class="abs-stat-label">Tanpa Keterangan</div>
        </div>
    </div>

    <!-- Progress -->
    <?php
    $totalScan = $statsToday['total'] ?? 0;
    $persenHadir = $totalSiswa > 0 ? round(($totalScan / $totalSiswa) * 100) : 0;
    ?>
    <div class="abs-progress-card">
        <div class="abs-progress-header">
            <div class="abs-progress-title">
                <i class="bi bi-graph-up"></i> Tingkat Kehadiran Hari Ini
            </div>
            <div class="abs-progress-percent"><?= $persenHadir ?>%</div>
        </div>
        <div class="abs-progress">
            <div class="abs-progress-bar" style="width:<?= $persenHadir ?>%"></div>
        </div>
        <div class="abs-progress-info">
            <span><i class="bi bi-people-fill me-1"></i> <?= $totalScan ?> dari <?= $totalSiswa ?> siswa sudah diinput</span>
            <span><?= max(0, $totalSiswa - $totalScan) ?> siswa belum diinput</span>
        </div>
    </div>

    <!-- Two Column Layout -->
    <div class="abs-two-col">
        <!-- Recent Attendance -->
        <div class="abs-card">
            <div class="abs-card-header">
                <h6><i class="bi bi-clock-history"></i> Absensi Terakhir</h6>
                <span class="badge-date"><?= date('d M Y') ?></span>
            </div>
            <div class="abs-card-body">
                <?php if (empty($recentAbsensi)): ?>
                    <div class="abs-empty">
                        <div class="abs-empty-icon">
                            <i class="bi bi-inbox"></i>
                        </div>
                        <h6>Belum Ada Absensi</h6>
                        <p>Klik tombol <b>Input Absensi</b> untuk mengisi kehadiran manual</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recentAbsensi as $a): ?>
                        <div class="abs-list-item">
                            <div class="abs-list-avatar <?= e($a['status']) ?>">
                                <?= strtoupper(mb_substr($a['nama_lengkap'], 0, 1)) ?>
                            </div>
                            <div class="abs-list-info">
                                <div class="abs-list-name"><?= e($a['nama_lengkap']) ?></div>
                                <div class="abs-list-class">
                                    <?= e($a['nama_kelas'] ?? '-') ?>
                                    <span class="status-badge <?= e($a['status']) ?>">
                                        <?= $a['status'] === 'alpha' ? 'Tanpa Keterangan' : e(ucfirst($a['status'])) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="abs-list-time"><?= date('H:i', strtotime($a['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Class Breakdown -->
        <div class="abs-card">
            <div class="abs-card-header">
                <h6><i class="bi bi-building"></i> Per Kelas</h6>
            </div>
            <div class="abs-card-body">
                <?php if (empty($kelasAbsensi)): ?>
                    <div class="abs-empty">
                        <div class="abs-empty-icon">
                            <i class="bi bi-building"></i>
                        </div>
                        <h6>Belum Ada Data</h6>
                        <p>Rekap per kelas muncul setelah absensi diinput</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($kelasAbsensi as $k):
                        $tidakHadir = intval($k['total_scan']) - intval($k['hadir']);
                        $persenKelas = intval($k['total_scan']) > 0 ? round((intval($k['hadir']) / intval($k['total_scan'])) * 100) : 0;
                    ?>
                        <div class="abs-class-item">
                            <div class="abs-class-badge"><?= e($k['nama_kelas']) ?></div>
                            <div class="abs-class-info">
                                <div class="abs-class-name"><?= e($k['nama_kelas']) ?></div>
                                <div class="abs-class-bar">
                                    <span class="abs-class-hadir"><i class="bi bi-check-circle-fill me-1"></i><?= intval($k['hadir']) ?> hadir</span>
                                    <span class="abs-class-terlambat"><i class="bi bi-x-circle me-1"></i><?= $tidakHadir ?> tidak hadir</span>
                                </div>
                                <div class="abs-class-progress">
                                    <div class="abs-class-progress-bar" style="width:<?= $persenKelas ?>%"></div>
                                </div>
                            </div>
                            <a href="<?= base_url('/pages/absensi_siswa/input.php?tanggal=' . $today . '&kelas=' . intval($k['rombel_id'])) ?>"
                               class="abs-btn abs-btn-outline" style="padding:0.4rem 0.8rem; font-size:0.72rem; flex-shrink:0;">
                                <i class="bi bi-pencil-square"></i> Input
                            </a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($isAbsAdmin): ?>
<script>
function exportCSV() {
    window.location.href = '<?= base_url('/api/absensi.php') ?>?action=export&tanggal=<?= $today ?>';
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
