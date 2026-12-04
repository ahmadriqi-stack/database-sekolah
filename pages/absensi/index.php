<?php
$page_title = 'Absensi Siswa';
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

$bulan = $_GET['bulan'] ?? date('m');
$tahun = $_GET['tahun'] ?? date('Y');
$kelas_filter = $_GET['kelas'] ?? '';
$tgl_input = $_GET['tanggal'] ?? date('Y-m-d');

// Rekap per kelas (scoped: admin semua; guru = wali kelas)
$sql = "SELECT r.id as rombel_id, r.nama_kelas,
        COUNT(DISTINCT s.id) as total_siswa,
        SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir,
        SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit,
        SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin,
        SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha
        FROM rombel r
        LEFT JOIN siswa s ON s.rombel_id=r.id AND s.status='aktif'
        LEFT JOIN absensi_siswa a ON a.siswa_id=s.id AND MONTH(a.tanggal)=? AND YEAR(a.tanggal)=?
        WHERE 1=1";
$params = [$bulan, $tahun];
$types = 'ii';
if (!$isAbsAdmin) {
    $sql .= " AND r.wali_kelas_id=?";
    $params[] = $absGuruId;
    $types .= 'i';
}
if ($kelas_filter !== '') {
    $sql .= " AND r.id=?";
    $params[] = (int)$kelas_filter;
    $types .= 'i';
}
$sql .= " GROUP BY r.id, r.nama_kelas
        ORDER BY r.tingkat, r.nama_kelas";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rekap = $stmt->get_result();

// Hitung total keseluruhan
$totalAll = $hadirAll = $sakitAll = $izinAll = $alphaAll = 0;
$rekapArr = [];
while ($row = $rekap->fetch_assoc()) {
    $rekapArr[] = $row;
    $totalAll += $row['total_siswa'];
    $hadirAll += $row['hadir'];
    $sakitAll += $row['sakit'];
    $izinAll += $row['izin'];
    $alphaAll += $row['alpha'];
}
$persenHadir = $totalAll > 0 ? round(($hadirAll / $totalAll) * 100, 1) : 0;

if ($isAbsAdmin) {
    $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $stmtR = $conn->prepare("SELECT id, nama_kelas FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $stmtR->bind_param("i", $absGuruId);
    $stmtR->execute();
    $rombels = $stmtR->get_result();
}

$bulanNama = date('F Y', mktime(0,0,0,$bulan,1));
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* === Hero === */
.page-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e40af 40%, #3b82f6 70%, #60a5fa 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(30,64,175,0.3);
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
.page-hero .hero-actions { position: relative; z-index: 1; }
.page-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 500;
    padding: 0.45rem 1rem;
    border: 1.5px solid rgba(255,255,255,0.4);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}
.page-hero .hero-actions .btn:hover {
    background: #fff; color: #1e40af; border-color: #fff;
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
    border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.1);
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
    background: linear-gradient(90deg, #eff6ff, #f0f9ff);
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

/* === Kelas Icon === */
.kelas-icon {
    width: 32px; height: 32px; border-radius: 8px; display: inline-flex;
    align-items: center; justify-content: center; font-size: 0.75rem;
    font-weight: 700; color: #fff;
}

/* === Progress Bar === */
.pct-bar {
    height: 6px; border-radius: 3px; background: #f1f5f9; overflow: hidden;
    min-width: 50px; display: inline-block; vertical-align: middle; margin-left: 4px;
}
.pct-bar-fill { height: 100%; border-radius: 3px; transition: width 0.5s; }

/* === Action Button === */
.btn-input {
    background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff;
    border: none; border-radius: 8px; padding: 0.35rem 0.8rem;
    font-size: 0.7rem; font-weight: 600; transition: all 0.3s ease;
    display: inline-flex; align-items: center; gap: 4px;
}
.btn-input:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,99,235,0.3); color: #fff; }
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-calendar-check me-2"></i>Absensi Siswa</h4>
            <p>Rekap kehadiran siswa per kelas — <?= $bulanNama ?><?= $isAbsAdmin ? '' : ' (kelas yang Andaampu)' ?></p>
        </div>
        <div class="hero-actions d-flex gap-2">
            <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
            <a href="<?= base_url('/pages/absensi_siswa/input.php?tanggal='.$tgl_input.'&kelas='.$kelas_filter) ?>" class="btn btn-light">
                <i class="bi bi-pencil-square me-1"></i> Input Absensi
            </a>
        </div>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#eff6ff; color:#2563eb;">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= (int)$totalAll ?></div>
                    <div class="stat-label">Total Siswa</div>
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
                    <div class="stat-value" style="color:#16a34a;"><?= (int)$hadirAll ?></div>
                    <div class="stat-label">Hadir</div>
                    <div class="stat-pct" style="color:#16a34a;"><?= (int)$persenHadir ?>%</div>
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
                    <div class="stat-value" style="color:#eab308;"><?= (int)$sakitAll + (int)$izinAll ?></div>
                    <div class="stat-label">Sakit / Izin</div>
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
                    <div class="stat-value" style="color:#ef4444;"><?= (int)$alphaAll ?></div>
                    <div class="stat-label">Alpha</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filter -->
<div class="card page-search">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 align-items-center flex-wrap">
            <label class="form-label mb-0 fw-semibold" style="font-size:0.78rem; color:#475569;">
                <i class="bi bi-funnel me-1"></i>Filter:
            </label>
            <select name="kelas" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Kelas</option>
                <?php if ($rombels) $rombels->data_seek(0); while ($r = $rombels ? $rombels->fetch_assoc() : null): ?>
                    <option value="<?= $r['id'] ?>" <?= $kelas_filter == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
            <select name="bulan" class="form-select form-select-sm" style="width:auto;">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= str_pad($m, 2, '0', STR_PAD_LEFT) ?>" <?= $bulan == str_pad($m, 2, '0', STR_PAD_LEFT) ? 'selected' : '' ?>>
                        <?= date('F', mktime(0,0,0,$m,1)) ?>
                    </option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto;">
                <?php for ($y = date('Y')-2; $y <= date('Y')+1; $y++): ?>
                    <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Terapkan
            </button>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card page-table-card">
    <div class="card-header d-flex justify-content-between align-items-center" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:0.7rem 1rem;">
        <span style="font-size:0.85rem; font-weight:700; color:#1e293b;">
            <i class="bi bi-table me-1" style="color:#2563eb;"></i> Rekap Per Kelas
        </span>
        <span style="font-size:0.72rem; color:#94a3b8;"><?= count($rekapArr) ?> kelas</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Kelas</th>
                        <th class="text-center">Total</th>
                        <th class="text-center" style="color:#16a34a;">Hadir</th>
                        <th class="text-center" style="color:#eab308;">Sakit</th>
                        <th class="text-center" style="color:#f97316;">Izin</th>
                        <th class="text-center" style="color:#ef4444;">Alpha</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no = 1;
                    $colors = ['#3b82f6','#8b5cf6','#06b6d4','#10b981','#f59e0b','#ef4444','#ec4899','#6366f1'];
                    foreach ($rekapArr as $i => $row):
                        $color = $colors[$i % count($colors)];
                        $pct = $row['total_siswa'] > 0 ? round(($row['hadir'] / $row['total_siswa']) * 100) : 0;
                        $barColor = $pct >= 80 ? '#16a34a' : ($pct >= 60 ? '#eab308' : '#ef4444');
                    ?>
                    <tr>
                        <td data-label="No" style="color:#94a3b8; font-weight:600;"><?= (int)$no++ ?></td>
                        <td data-label="Kelas">
                            <div class="d-flex align-items-center gap-2">
                                <span class="kelas-icon" style="background:<?= $color ?>;"><i class="bi bi-building"></i></span>
                                <strong><?= e($row['nama_kelas']) ?></strong>
                            </div>
                        </td>
                        <td data-label="Total" class="text-center fw-bold"><?= $row['total_siswa'] ?></td>
                        <td data-label="Hadir" class="text-center">
                            <span style="font-weight:700; color:#16a34a;"><?= $row['hadir'] ?></span>
                            <div class="pct-bar"><div class="pct-bar-fill" style="width:<?= $pct ?>%; background:#16a34a;"></div></div>
                            <div style="font-size:0.65rem; color:#94a3b8;"><?= $pct ?>%</div>
                        </td>
                        <td data-label="Sakit" class="text-center"><span style="font-weight:700; color:#eab308;"><?= $row['sakit'] ?></span></td>
                        <td data-label="Izin" class="text-center"><span style="font-weight:700; color:#f97316;"><?= $row['izin'] ?></span></td>
                        <td data-label="Alpha" class="text-center"><span style="font-weight:700; color:#ef4444;"><?= $row['alpha'] ?></span></td>
                        <td data-label="Aksi" class="text-center">
                            <a href="<?= base_url('/pages/absensi_siswa/input.php?tanggal='.$tgl_input.'&kelas='.($row['rombel_id'] ?? '')) ?>" class="btn-input">
                                <i class="bi bi-pencil-square"></i> Input
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rekapArr)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4" style="color:#94a3b8;">
                            <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:0.5rem;"></i>
                            Belum ada data kelas<?= $isAbsAdmin ? '' : ' yang Andaampu' ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
