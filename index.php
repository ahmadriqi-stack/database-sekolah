<?php
$page_title = 'Dashboard';
require_once __DIR__ . '/includes/auth.php';

// Ambil statistik (dikombinasikan untuk mengurangi round-trip DB: 6 query jadi 2)
$rs = $conn->query("SELECT
    SUM(CASE WHEN status='aktif' THEN 1 ELSE 0 END) AS total,
    SUM(CASE WHEN status='aktif' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS baru
FROM siswa");
$stat_siswa_row = $rs->fetch_assoc();
$stat_siswa = $stat_siswa_row['total'] ?? 0;
$stat_siswa_baru = $stat_siswa_row['baru'] ?? 0;

$rs = $conn->query("SELECT
    SUM(CASE WHEN status='aktif' AND nip NOT LIKE 'SYSTEM-%' THEN 1 ELSE 0 END) AS total,
    SUM(CASE WHEN status='aktif' AND nip NOT LIKE 'SYSTEM-%' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS baru
FROM guru");
$stat_guru_row = $rs->fetch_assoc();
$stat_guru = $stat_guru_row['total'] ?? 0;
$stat_guru_baru = $stat_guru_row['baru'] ?? 0;

$stat_jabatan = $conn->query("SELECT COUNT(*) as total FROM jabatan")->fetch_assoc()['total'];
$stat_rombel = $conn->query("SELECT COUNT(*) as total FROM rombel")->fetch_assoc()['total'];

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Logo sekolah
$sekolah_logo = '';
$ns = $conn->query("SELECT logo FROM sekolah LIMIT 1")->fetch_assoc();
if ($ns && !empty($ns['logo']) && strpos($ns['logo'], '..') === false && !preg_match('/[\0\r\n"]/', $ns['logo']) && file_exists(__DIR__ . '/' . $ns['logo'])) {
    $sekolah_logo = base_url('/' . $ns['logo']);
}

// 5 siswa terbaru
$siswa_terbaru = $conn->query("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id ORDER BY s.created_at DESC LIMIT 5");

// 5 guru terbaru
$guru_terbaru = $conn->query("SELECT * FROM guru WHERE nip NOT LIKE 'SYSTEM-%' ORDER BY created_at DESC LIMIT 5");

// Statistik tambahan
$stat_siswa_baru = $conn->query("SELECT COUNT(*) as total FROM siswa WHERE status='aktif' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch_assoc()['total'];
$stat_guru_baru = $conn->query("SELECT COUNT(*) as total FROM guru WHERE status='aktif' AND nip NOT LIKE 'SYSTEM-%' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch_assoc()['total'];

require_once __DIR__ . '/includes/header.php';
?>
<link href="<?= base_url('/assets/css/dashboard.css') ?>" rel="stylesheet">

<!-- Animated Bubble Background -->
<div class="animated-bg">
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div>
</div>

<!-- Marquee Ticker -->
<div class="ticker-bar">
    <div class="ticker-content">
        <span class="ticker-item"><i class="bi bi-people-fill" style="color:#60a5fa"></i> Siswa Aktif: <?= $stat_siswa ?> orang</span>
        <span class="ticker-item"><i class="bi bi-person-badge" style="color:#4ade80"></i> Guru Aktif: <?= $stat_guru ?> orang</span>
        <span class="ticker-item"><i class="bi bi-briefcase" style="color:#22d3ee"></i> Mata Pelajaran: <?= $stat_jabatan ?></span>
        <span class="ticker-item"><i class="bi bi-grid-3x3-gap" style="color:#fbbf24"></i> Rombel: <?= $stat_rombel ?></span>
        <span class="ticker-item"><i class="bi bi-calendar-event" style="color:#f87171"></i> TA: <?= $ta_aktif ? e($ta_aktif['nama'].' '.$ta_aktif['semester']) : '-' ?></span>
        <span class="ticker-item"><i class="bi bi-shield-check" style="color:#a78bfa"></i> SISTEM MANAGEMEN SALSABILA</span>
        <span class="ticker-item"><i class="bi bi-clock" style="color:#94a3b8"></i> <?= date('d M Y') ?></span>
    </div>
</div>

<!-- Welcome Hero -->
<div class="welcome-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="d-flex align-items-center gap-3">
            <?php if ($sekolah_logo): ?>
                <img src="<?= e($sekolah_logo) ?>" alt="Logo" style="width:62px; height:62px; object-fit:contain; border-radius:14px; background:rgba(255,255,255,0.15); padding:6px; border:2px solid rgba(255,255,255,0.25); box-shadow: 0 4px 16px rgba(0,0,0,0.15);">
            <?php else: ?>
                <div style="width:62px; height:62px; border-radius:14px; background:rgba(255,255,255,0.12); display:flex; align-items:center; justify-content:center; border:2px solid rgba(255,255,255,0.2); backdrop-filter:blur(6px);">
                    <i class="bi bi-mortarboard-fill" style="font-size:1.8rem; color:#fff;"></i>
                </div>
            <?php endif; ?>
            <div>
                <h3 style="display:flex; align-items:center; gap:8px;">
                    <i class="bi bi-speedometer2"></i>
                    Selamat Datang, <?= e($_SESSION['user_nama'] ?? 'Admin') ?>! <span style="animation: wave 2s ease-in-out infinite;">👋</span>
                </h3>
                <p>SISTEM MANAGEMEN SALSABILA &mdash; Kelola data siswa, guru, dan rapor dalam satu tempat.</p>
            </div>
        </div>
        <?php if ($ta_aktif): ?>
            <div class="text-end">
                <span class="badge bg-light text-dark" style="font-size:0.72rem; padding: 0.5em 0.8em; border-radius:8px;">
                    <i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> &middot; <?= e($ta_aktif['semester']) ?>
                </span>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6 dash-stat">
        <a href="<?= base_url('/pages/siswa/index.php') ?>" class="stat-card" style="background: linear-gradient(135deg, #2563eb, #3b82f6, #60a5fa); color: #fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-number" data-count="<?= $stat_siswa ?>">0</div>
                    <div class="stat-label">Total Siswa</div>
                    <?php if ($stat_siswa_baru > 0): ?>
                        <div style="font-size:0.65rem; color:rgba(255,255,255,0.7); margin-top:4px;"><i class="bi bi-arrow-up-short"></i>+<?= $stat_siswa_baru ?> bulan ini</div>
                    <?php endif; ?>
                </div>
                <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-sm-6 dash-stat">
        <a href="<?= base_url('/pages/guru/index.php') ?>" class="stat-card" style="background: linear-gradient(135deg, #16a34a, #22c55e, #4ade80); color: #fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-number" data-count="<?= $stat_guru ?>">0</div>
                    <div class="stat-label">Total Guru</div>
                    <?php if ($stat_guru_baru > 0): ?>
                        <div style="font-size:0.65rem; color:rgba(255,255,255,0.7); margin-top:4px;"><i class="bi bi-arrow-up-short"></i>+<?= $stat_guru_baru ?> bulan ini</div>
                    <?php endif; ?>
                </div>
                <div class="stat-icon"><i class="bi bi-person-badge-fill"></i></div>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-sm-6 dash-stat">
        <a href="<?= base_url('/pages/jabatan/index.php') ?>" class="stat-card" style="background: linear-gradient(135deg, #0891b2, #06b6d4, #22d3ee); color: #fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-number" data-count="<?= $stat_jabatan ?>">0</div>
                    <div class="stat-label">Mata Pelajaran</div>
                </div>
                <div class="stat-icon"><i class="bi bi-briefcase-fill"></i></div>
            </div>
        </a>
    </div>
    <div class="col-xl-3 col-sm-6 dash-stat">
        <a href="<?= base_url('/pages/rombel/index.php') ?>" class="stat-card" style="background: linear-gradient(135deg, #7c3aed, #a855f7, #c084fc); color: #fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-number" data-count="<?= $stat_rombel ?>">0</div>
                    <div class="stat-label">Rombel / Kelas</div>
                </div>
                <div class="stat-icon"><i class="bi bi-grid-3x3-gap-fill"></i></div>
            </div>
        </a>
    </div>
</div>

<!-- Tables Row -->
<div class="row g-3 mb-3">
    <!-- Siswa Terbaru -->
    <div class="col-lg-7 dash-reveal">
        <div class="card dash-card">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #eff6ff, #dbeafe); color: #1e40af; border-top: 3px solid #2563eb;">
                <span><i class="bi bi-people-fill"></i>Siswa Terbaru</span>
                <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-sm btn-primary btn-view-all">
                    Lihat Semua <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>NIS</th>
                                <th>Nama</th>
                                <th>Kelas</th>
                                <th class="text-center">JK</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($s = $siswa_terbaru->fetch_assoc()): ?>
                            <tr>
                                <td><code style="font-size:0.72rem; background:#f1f5f9; padding:2px 6px; border-radius:4px;"><?= e($s['nis'] ?? '-') ?></code></td>
                                <td class="fw-semibold"><?= e($s['nama_lengkap']) ?></td>
                                <td><span class="badge" style="background:#dbeafe; color:#1e40af; font-weight:500;"><?= e($s['nama_kelas'] ?? '-') ?></span></td>
                                <td class="text-center">
                                    <?php if ($s['jenis_kelamin'] == 'L'): ?>
                                        <span class="badge" style="background:#dbeafe; color:#2563eb;"><i class="bi bi-gender-male"></i> L</span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#fce7f3; color:#db2777;"><i class="bi bi-gender-female"></i> P</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><span class="badge" style="background:#dcfce7; color:#166534; font-weight:500;"><i class="bi bi-check-circle-fill me-1"></i>Aktif</span></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if ($siswa_terbaru->num_rows === 0): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    <i class="bi bi-inbox d-block mb-1" style="font-size:1.8rem; opacity:0.2;"></i>
                                    <span style="font-size:0.8rem;">Belum ada data siswa</span>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Guru Terbaru -->
    <div class="col-lg-5 dash-reveal">
        <div class="card dash-card">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); color: #166534; border-top: 3px solid #16a34a;">
                <span><i class="bi bi-person-badge-fill"></i>Guru Terbaru</span>
                <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-sm btn-success btn-view-all">
                    Lihat Semua <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>NIP</th>
                                <th>Nama</th>
                                <th>Mata Pelajaran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($g = $guru_terbaru->fetch_assoc()): ?>
                            <tr>
                                <td><code style="font-size:0.72rem; background:#f1f5f9; padding:2px 6px; border-radius:4px;"><?= e($g['nip'] ?? '-') ?></code></td>
                                <td class="fw-semibold"><?= e($g['nama_lengkap']) ?></td>
                                <td><span class="badge" style="background:#dcfce7; color:#166534; font-weight:500;"><?= e($g['mata_kuliah'] ?? '-') ?></span></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if ($guru_terbaru->num_rows === 0): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted py-4">
                                    <i class="bi bi-inbox d-block mb-1" style="font-size:1.8rem; opacity:0.2;"></i>
                                    <span style="font-size:0.8rem;">Belum ada data guru</span>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Data Statistik -->
<?php
// Ambil data statistik untuk chart
// 1. Siswa per kelas
$chart_kelas = $conn->query("SELECT r.nama_kelas, COUNT(s.id) as total FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' GROUP BY r.nama_kelas ORDER BY r.nama_kelas");
$kelas_labels = [];
$kelas_data = [];
while ($row = $chart_kelas->fetch_assoc()) {
    $kelas_labels[] = $row['nama_kelas'] ?? 'Tidak Ada';
    $kelas_data[] = intval($row['total']);
}

// 2. Siswa per jenis kelamin
$chart_jk = $conn->query("SELECT jenis_kelamin, COUNT(*) as total FROM siswa WHERE status='aktif' GROUP BY jenis_kelamin");
$jk_labels = [];
$jk_data = [];
while ($row = $chart_jk->fetch_assoc()) {
    $jk_labels[] = $row['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan';
    $jk_data[] = intval($row['total']);
}

// 3. Guru per mata pelajaran (top 10)
$chart_guru = $conn->query("SELECT mata_kuliah, COUNT(*) as total FROM guru WHERE status='aktif' AND nip NOT LIKE 'SYSTEM-%' GROUP BY mata_kuliah ORDER BY total DESC LIMIT 10");
$guru_labels = [];
$guru_data = [];
while ($row = $chart_guru->fetch_assoc()) {
    $guru_labels[] = $row['mata_kuliah'] ?? '-';
    $guru_data[] = intval($row['total']);
}

// 4. Trend siswa baru per bulan (6 bulan terakhir)
$chart_trend = $conn->query("SELECT DATE_FORMAT(created_at, '%b %Y') as bulan, COUNT(*) as total FROM siswa WHERE status='aktif' AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY DATE_FORMAT(created_at, '%Y-%m') ASC");
$trend_labels = [];
$trend_data = [];
while ($row = $chart_trend->fetch_assoc()) {
    $trend_labels[] = $row['bulan'];
    $trend_data[] = intval($row['total']);
}
?>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<!-- Charts Row 1 -->
<div class="row g-3 mb-3">
    <!-- Chart Siswa per Kelas -->
    <div class="col-lg-7 dash-reveal">
        <div class="card dash-card" style="border-top: 3px solid #2563eb;">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #eff6ff, #dbeafe); color: #1e40af;">
                <span><i class="bi bi-bar-chart-fill me-1"></i>Jumlah Siswa per Kelas</span>
                <span class="badge" style="background:#2563eb; color:#fff; font-size:0.65rem;"><?= count($kelas_labels) ?> kelas</span>
            </div>
            <div class="card-body" style="height: 300px; padding: 1rem 1.2rem;">
                <canvas id="chartKelas"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart Jenis Kelamin -->
    <div class="col-lg-5 dash-reveal">
        <div class="card dash-card" style="border-top: 3px solid #16a34a;">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); color: #166534;">
                <span><i class="bi bi-pie-chart-fill me-1"></i>Distribusi Jenis Kelamin</span>
            </div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 300px; padding: 1rem;">
                <canvas id="chartJK"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 2 -->
<div class="row g-3 mb-3">
    <!-- Chart Guru per Mapel -->
    <div class="col-lg-6 dash-reveal">
        <div class="card dash-card" style="border-top: 3px solid #7c3aed;">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #f5f3ff, #ede9fe); color: #5b21b6;">
                <span><i class="bi bi-graph-up me-1"></i>Guru per Mata Pelajaran</span>
                <span class="badge" style="background:#7c3aed; color:#fff; font-size:0.65rem;">Top 10</span>
            </div>
            <div class="card-body" style="height: 300px; padding: 1rem 1.2rem;">
                <canvas id="chartGuru"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart Trend Siswa Baru -->
    <div class="col-lg-6 dash-reveal">
        <div class="card dash-card" style="border-top: 3px solid #f59e0b;">
            <div class="card-header-custom" style="background: linear-gradient(135deg, #fffbeb, #fef3c7); color: #92400e;">
                <span><i class="bi bi-activity me-1"></i>Trend Siswa Baru (6 Bulan)</span>
            </div>
            <div class="card-body" style="height: 300px; padding: 1rem 1.2rem;">
                <canvas id="chartTrend"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Summary Footer -->
<div class="card dash-card mb-3 dash-reveal" style="border-top: 3px solid #0ea5e9;">
    <div class="card-body" style="padding: 1.2rem 1.5rem;">
        <div class="row text-center">
            <div class="col-md-3 col-6 mb-2">
                <div style="font-size:0.7rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600;">Total Siswa</div>
                <div style="font-size:1.3rem; font-weight:800; color:#2563eb;"><?= number_format($stat_siswa) ?></div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div style="font-size:0.7rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600;">Total Guru</div>
                <div style="font-size:1.3rem; font-weight:800; color:#16a34a;"><?= number_format($stat_guru) ?></div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div style="font-size:0.7rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600;">Mata Pelajaran</div>
                <div style="font-size:1.3rem; font-weight:800; color:#0891b2;"><?= number_format($stat_jabatan) ?></div>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <div style="font-size:0.7rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600;">Rombel</div>
                <div style="font-size:1.3rem; font-weight:800; color:#7c3aed;"><?= number_format($stat_rombel) ?></div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // === Wave animation for emoji ===
    const style = document.createElement('style');
    style.textContent = '@keyframes wave{0%,100%{transform:rotate(0deg)}10%{transform:rotate(14deg)}20%{transform:rotate(-8deg)}30%{transform:rotate(14deg)}40%{transform:rotate(-4deg)}50%,100%{transform:rotate(0deg)}}';
    document.head.appendChild(style);

    // === Color palette ===
    const palette = {
        blue:   ['#2563eb','#3b82f6','#60a5fa','#93c5fd','#bfdbfe'],
        green:  ['#16a34a','#22c55e','#4ade80','#86efac'],
        purple: ['#7c3aed','#a855f7','#c084fc','#d8b4fe'],
        warm:   ['#f59e0b','#f97316','#ef4444','#ec4899'],
        mix:    ['#2563eb','#16a34a','#f59e0b','#dc2626','#7c3aed','#0891b2','#e11d48','#65a30d','#ea580c','#4f46e5']
    };

    // === Global chart defaults ===
    Chart.defaults.font.family = "'Inter', 'Segoe UI', system-ui, sans-serif";
    Chart.defaults.font.size = 12;

    // 1. Siswa per Kelas — Gradient Bar
    const kelasCtx = document.getElementById('chartKelas');
    const kelasGradient = kelasCtx.getContext('2d').createLinearGradient(0, 0, 0, 300);
    kelasGradient.addColorStop(0, 'rgba(37,99,235,0.9)');
    kelasGradient.addColorStop(1, 'rgba(96,165,250,0.6)');

    new Chart(kelasCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($kelas_labels) ?>,
            datasets: [{
                label: 'Jumlah Siswa',
                data: <?= json_encode($kelas_data) ?>,
                backgroundColor: <?= json_encode($kelas_labels) ?>.map((_, i) => {
                    const colors = ['#2563eb','#3b82f6','#60a5fa','#0891b2','#06b6d4','#7c3aed','#a855f7','#16a34a','#22c55e','#f59e0b','#e11d48','#ec4899'];
                    return colors[i % colors.length];
                }),
                borderRadius: 8,
                borderSkipped: false,
                barThickness: null,
                maxBarThickness: 40
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(15,23,42,0.92)',
                    titleFont: { weight: 'bold', size: 13 },
                    bodyFont: { size: 12 },
                    padding: 12,
                    cornerRadius: 10,
                    displayColors: false,
                    callbacks: {
                        title: ctx => 'Kelas ' + ctx[0].label,
                        label: ctx => ctx.parsed.y + ' siswa aktif'
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1, font: { size: 11 }, color: '#94a3b8' },
                    grid: { color: 'rgba(226,232,240,0.6)', drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 10, weight: '500' }, color: '#475569' },
                    grid: { display: false }
                }
            },
            animation: { duration: 1200, easing: 'easeOutQuart' }
        }
    });

    // 2. Jenis Kelamin — Doughnut with center text
    const jkCtx = document.getElementById('chartJK');
    const totalJK = <?= json_encode($jk_data) ?>.reduce((a, b) => a + b, 0);

    new Chart(jkCtx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($jk_labels) ?>,
            datasets: [{
                data: <?= json_encode($jk_data) ?>,
                backgroundColor: ['#3b82f6', '#f472b6'],
                borderWidth: 0,
                hoverOffset: 10,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 18,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        font: { size: 12, weight: '500' }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(15,23,42,0.92)',
                    padding: 12,
                    cornerRadius: 10,
                    callbacks: {
                        label: ctx => {
                            const pct = ((ctx.parsed / totalJK) * 100).toFixed(1);
                            return ctx.label + ': ' + ctx.parsed + ' siswa (' + pct + '%)';
                        }
                    }
                }
            },
            animation: { animateRotate: true, duration: 1400 }
        },
        plugins: [{
            id: 'centerText',
            afterDraw(chart) {
                const { ctx, width, height } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.font = "800 1.6rem 'Segoe UI', system-ui, sans-serif";
                ctx.fillStyle = '#1e293b';
                ctx.fillText(totalJK, width / 2, height / 2 - 8);
                ctx.font = "500 0.65rem 'Segoe UI', system-ui, sans-serif";
                ctx.fillStyle = '#94a3b8';
                ctx.fillText('Total Siswa', width / 2, height / 2 + 14);
                ctx.restore();
            }
        }]
    });

    // 3. Guru per Mapel — Horizontal Bar
    new Chart(document.getElementById('chartGuru'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($guru_labels) ?>,
            datasets: [{
                label: 'Jumlah Guru',
                data: <?= json_encode($guru_data) ?>,
                backgroundColor: <?= json_encode($guru_labels) ?>.map((_, i) => {
                    const colors = ['#7c3aed','#a855f7','#c084fc','#d8b4fe','#0891b2','#06b6d4','#22d3ee','#16a34a','#22c55e','#f59e0b'];
                    return colors[i % colors.length];
                }),
                borderRadius: 6,
                borderSkipped: false,
                barThickness: 20
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(15,23,42,0.92)',
                    padding: 12,
                    cornerRadius: 10,
                    displayColors: false,
                    callbacks: {
                        title: ctx => ctx[0].label,
                        label: ctx => ctx.parsed.x + ' guru mengajar'
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { stepSize: 1, font: { size: 11 }, color: '#94a3b8' },
                    grid: { color: 'rgba(226,232,240,0.6)', drawBorder: false }
                },
                y: {
                    ticks: { font: { size: 11, weight: '500' }, color: '#475569' },
                    grid: { display: false }
                }
            },
            animation: { duration: 1200, easing: 'easeOutQuart' }
        }
    });

    // 4. Trend Siswa Baru — Line Chart
    const trendCtx = document.getElementById('chartTrend');
    const trendGradient = trendCtx.getContext('2d').createLinearGradient(0, 0, 0, 300);
    trendGradient.addColorStop(0, 'rgba(245,158,11,0.3)');
    trendGradient.addColorStop(1, 'rgba(245,158,11,0.01)');

    new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: <?= json_encode($trend_labels) ?>,
            datasets: [{
                label: 'Siswa Baru',
                data: <?= json_encode($trend_data) ?>,
                borderColor: '#f59e0b',
                backgroundColor: trendGradient,
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#f59e0b',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(15,23,42,0.92)',
                    padding: 12,
                    cornerRadius: 10,
                    displayColors: false,
                    callbacks: {
                        title: ctx => ctx[0].label,
                        label: ctx => ctx.parsed.y + ' siswa baru'
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1, font: { size: 11 }, color: '#94a3b8' },
                    grid: { color: 'rgba(226,232,240,0.6)', drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 11, weight: '500' }, color: '#475569' },
                    grid: { display: false }
                }
            },
            animation: { duration: 1500, easing: 'easeOutQuart' }
        }
    });
});
</script>

<!-- FAB -->
<div class="fab-container">
    <button class="fab-btn" onclick="window.scrollTo({top:0,behavior:'smooth'})" title="Kembali ke atas">
        <i class="bi bi-arrow-up"></i>
    </button>
</div>

<script>
// Count-up animation with easing
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.stat-number[data-count]').forEach(el => {
        const target = parseInt(el.dataset.count) || 0;
        if (target === 0) { el.textContent = '0'; return; }
        let current = 0;
        const duration = 1200;
        const startTime = performance.now();

        function easeOutQuart(t) { return 1 - Math.pow(1 - t, 4); }

        function animate(now) {
            const elapsed = now - startTime;
            const progress = Math.min(elapsed / duration, 1);
            current = Math.round(easeOutQuart(progress) * target);
            el.textContent = current.toLocaleString('id-ID');
            if (progress < 1) requestAnimationFrame(animate);
        }
        requestAnimationFrame(animate);
    });
});
</script>

<!-- Snow/Flower Overlay -->
<canvas id="snow-canvas" style="position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999;"></canvas>
<script>
(function(){
  const c = document.getElementById('snow-canvas');
  const ctx = c.getContext('2d');
  let W, H, flakes = [];
  function resize(){ W = c.width = window.innerWidth; H = c.height = window.innerHeight; }
  window.addEventListener('resize', resize); resize();
  const N = 60;
  for (let i=0;i<N;i++){
    flakes.push({
      x: Math.random()*W, y: Math.random()*H,
      r: Math.random()*3+1,
      vy: Math.random()*0.8+0.3,
      vx: Math.random()*0.6-0.3,
      a: Math.random()*Math.PI*2
    });
  }
  function draw(){
    ctx.clearRect(0,0,W,H);
    ctx.fillStyle = 'rgba(255,255,255,0.85)';
    flakes.forEach(f=>{
      f.y += f.vy; f.x += f.vx + Math.sin(f.a)*0.3; f.a += 0.01;
      if (f.y > H) { f.y = -5; f.x = Math.random()*W; }
      if (f.x > W) f.x = 0; if (f.x < 0) f.x = W;
      ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, Math.PI*2); ctx.fill();
    });
    requestAnimationFrame(draw);
  }
  draw();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
