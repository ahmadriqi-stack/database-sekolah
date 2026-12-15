<?php
$page_title = 'Data Surat';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

$filter_jenis = $_GET['jenis'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_bulan = $_GET['bulan'] ?? '';
$filter_tahun = $_GET['tahun'] ?? '';
$search = $_GET['search'] ?? '';

$sql = "SELECT * FROM surat WHERE 1=1";
$params = [];
$types = '';

if ($filter_jenis) {
    $sql .= " AND jenis = ?";
    $params[] = $filter_jenis;
    $types .= 's';
}
if ($filter_status) {
    $sql .= " AND status = ?";
    $params[] = $filter_status;
    $types .= 's';
}
if ($filter_bulan && $filter_tahun) {
    $sql .= " AND MONTH(tanggal_surat) = ? AND YEAR(tanggal_surat) = ?";
    $params[] = $filter_bulan;
    $params[] = $filter_tahun;
    $types .= 'ii';
} elseif ($filter_bulan) {
    $sql .= " AND MONTH(tanggal_surat) = ?";
    $params[] = $filter_bulan;
    $types .= 'i';
} elseif ($filter_tahun) {
    $sql .= " AND YEAR(tanggal_surat) = ?";
    $params[] = $filter_tahun;
    $types .= 'i';
}
if ($search) {
    $sql .= " AND (nomor_surat LIKE ? OR perihal LIKE ? OR pengirim LIKE ? OR penerima LIKE ?)";
    $sw = "%$search%";
    $params[] = $sw; $params[] = $sw; $params[] = $sw; $params[] = $sw;
    $types .= 'ssss';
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

// Hitung per jenis
$jenis_counts = [];
$jc = $conn->query("SELECT jenis, COUNT(*) as jml FROM surat GROUP BY jenis");
while ($r = $jc->fetch_assoc()) {
    $jenis_counts[$r['jenis']] = $r['jml'];
}

// Hitung per status
$status_counts = [];
$sc = $conn->query("SELECT status, COUNT(*) as jml FROM surat GROUP BY status");
while ($r = $sc->fetch_assoc()) {
    $status_counts[$r['status']] = $r['jml'];
}

// Rekap per bulan (12 bulan terakhir)
$bulan_rekap = [];
$tahun_ref = $filter_tahun ? (int)$filter_tahun : (int)date('Y');
$br = $conn->query("SELECT MONTH(tanggal_surat) as bln, COUNT(*) as jml,
    SUM(CASE WHEN jenis='masuk' THEN 1 ELSE 0 END) as jml_masuk,
    SUM(CASE WHEN jenis='keluar' THEN 1 ELSE 0 END) as jml_keluar,
    SUM(CASE WHEN status='selesai' THEN 1 ELSE 0 END) as jml_selesai
    FROM surat WHERE YEAR(tanggal_surat)=" . (int)$tahun_ref . " GROUP BY MONTH(tanggal_surat) ORDER BY bln");
while ($r = $br->fetch_assoc()) {
    $bulan_rekap[$r['bln']] = $r;
}
$grand_total_tahun = array_sum(array_column($bulan_rekap, 'jml'));

require_once __DIR__ . '/../../includes/header.php';

$jenis_list = [
    'masuk' => ['label' => 'Surat Masuk', 'icon' => 'bi-envelope-arrow-down-fill', 'color' => '#0891b2', 'bg' => '#ecfeff', 'page' => 'index.php?jenis=masuk'],
    'keluar' => ['label' => 'Surat Keluar', 'icon' => 'bi-envelope-arrow-up-fill', 'color' => '#64748b', 'bg' => '#f1f5f9', 'page' => 'index.php?jenis=keluar'],
    'edaran' => ['label' => 'Surat Edaran', 'icon' => 'bi-megaphone-fill', 'color' => '#d97706', 'bg' => '#fffbeb', 'page' => 'edaran.php'],
    'keterangan' => ['label' => 'Surat Keterangan', 'icon' => 'bi-file-earmark-text-fill', 'color' => '#2563eb', 'bg' => '#eff6ff', 'page' => 'keterangan.php'],
    'nota_dinas' => ['label' => 'Nota Dinas', 'icon' => 'bi-sticky-fill', 'color' => '#dc2626', 'bg' => '#fef2f2', 'page' => 'nota_dinas.php'],
    'sk_guru' => ['label' => 'SK Guru', 'icon' => 'bi-person-badge-fill', 'color' => '#9333ea', 'bg' => '#faf5ff', 'page' => 'sk_guru.php'],
    'surat_tugas' => ['label' => 'Surat Tugas', 'icon' => 'bi-clipboard-check-fill', 'color' => '#059669', 'bg' => '#ecfdf5', 'page' => 'surat_tugas.php'],
    'notulen_rapat' => ['label' => 'Notulen Rapat', 'icon' => 'bi-journal-text', 'color' => '#2563eb', 'bg' => '#eff6ff', 'page' => 'notulen_rapat.php'],
];
?>

<style>
/* === Hero === */
.page-hero {
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 40%, #14b8a6 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(13,148,136,0.3);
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
    background: #fff; color: #0d9488; border-color: #fff;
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

/* === Quick Access Cards === */
.jenis-card {
    border: 2px solid transparent; border-radius: 14px; padding: 0.9rem 0.7rem;
    text-decoration: none; transition: all 0.25s ease;
    position: relative; overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04); cursor: pointer;
    animation: fadeInUp 0.4s ease forwards; opacity: 0;
}
.jenis-card:nth-child(1) { animation-delay: 0.1s; }
.jenis-card:nth-child(2) { animation-delay: 0.15s; }
.jenis-card:nth-child(3) { animation-delay: 0.2s; }
.jenis-card:nth-child(4) { animation-delay: 0.25s; }
.jenis-card:nth-child(5) { animation-delay: 0.3s; }
.jenis-card:nth-child(6) { animation-delay: 0.35s; }
.jenis-card:nth-child(7) { animation-delay: 0.4s; }
.jenis-card:nth-child(8) { animation-delay: 0.45s; }
.jenis-card:hover {
    transform: translateY(-4px); box-shadow: 0 8px 25px rgba(0,0,0,0.12);
    border-color: rgba(0,0,0,0.1); text-decoration: none;
}
.jenis-card .jenis-icon { font-size: 1.6rem; margin-bottom: 0.4rem; }
.jenis-card .jenis-label { font-size: 0.72rem; font-weight: 600; }
.jenis-card .jenis-count {
    position: absolute; top: 8px; right: 10px;
    font-size: 0.65rem; font-weight: 700; padding: 2px 7px;
    border-radius: 20px; background: rgba(0,0,0,0.08);
}

/* === Filter === */
.page-search {
    border: none; border-radius: 14px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    margin-bottom: 1rem;
    animation: fadeInUp 0.5s ease 0.5s forwards; opacity: 0;
}
.page-search .form-select {
    border-radius: 8px; border: 1.5px solid #e2e8f0;
    font-size: 0.78rem; padding: 0.4rem 0.6rem;
    transition: all 0.3s ease;
}
.page-search .form-select:focus {
    border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,0.1);
}
.page-search .form-control {
    border-radius: 8px; border: 1.5px solid #e2e8f0;
    font-size: 0.78rem; padding: 0.4rem 0.6rem;
    transition: all 0.3s ease;
}
.page-search .form-control:focus {
    border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,0.1);
}
.page-search .btn {
    border-radius: 8px; font-size: 0.75rem; font-weight: 600;
}

/* === Table Card === */
.page-table-card {
    border: none; border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 2px 16px rgba(0,0,0,0.06);
    animation: fadeInUp 0.5s ease 0.6s forwards; opacity: 0;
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
    background: linear-gradient(90deg, #f0fdfa, #ccfbf1);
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

/* === Badge === */
.badge-jenis {
    font-size: 0.68rem; font-weight: 600; padding: 3px 8px; border-radius: 6px;
}
.badge-status {
    font-size: 0.68rem; font-weight: 600; padding: 3px 8px; border-radius: 6px;
}

/* === Action Buttons === */
.surat-actions .btn {
    width: 30px; height: 30px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 8px; font-size: 0.75rem;
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    border: 1.5px solid;
}
.surat-actions .btn:hover { transform: translateY(-3px) scale(1.1); }
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-envelope-paper me-2"></i>Kelola Surat</h4>
            <p>Semua jenis surat sekolah dalam satu tempat</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-envelope me-1"></i><?= $total ?> Surat</span>
            <div class="hero-actions d-flex gap-2">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/surat/tambah.php') ?>" class="btn btn-light">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Surat
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f0fdfa; color:#0d9488;">
                    <i class="bi bi-envelope"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $total ?></div>
                    <div class="stat-label">Total Surat</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#ecfeff; color:#0891b2;">
                    <i class="bi bi-envelope-arrow-down"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#0891b2;"><?= $jenis_counts['masuk'] ?? 0 ?></div>
                    <div class="stat-label">Surat Masuk</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f1f5f9; color:#64748b;">
                    <i class="bi bi-envelope-arrow-up"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#64748b;"><?= $jenis_counts['keluar'] ?? 0 ?></div>
                    <div class="stat-label">Surat Keluar</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f0fdf4; color:#16a34a;">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#16a34a;"><?= $status_counts['selesai'] ?? 0 ?></div>
                    <div class="stat-label">Selesai</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Access Cards -->
<div class="mb-3">
    <h6 class="fw-bold mb-2" style="color:#334155; font-size:0.8rem; text-transform:uppercase; letter-spacing:0.5px;">
        <i class="bi bi-grid-3x3-gap me-1"></i> Jenis Surat
    </h6>
    <div class="row g-2">
        <?php foreach ($jenis_list as $key => $j): ?>
        <div class="col-6 col-md-3 col-lg">
            <a href="<?= base_url('/pages/surat/'.$j['page']) ?>" class="jenis-card d-block text-center" style="background:<?= $j['bg']; ?>;">
                <span class="jenis-count" style="color:<?= $j['color']; ?>;"><?= $jenis_counts[$key] ?? 0 ?></span>
                <div class="jenis-icon" style="color:<?= $j['color']; ?>;"><i class="bi <?= $j['icon'] ?>"></i></div>
                <div class="jenis-label" style="color:<?= $j['color']; ?>;"><?= $j['label'] ?></div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Filter -->
<div class="card page-search">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 flex-wrap align-items-center">
            <?php if ($filter_jenis || $filter_status || $filter_bulan || $filter_tahun || $search): ?>
                <a href="<?= base_url('/pages/surat/index.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-circle me-1"></i> Reset
                </a>
            <?php endif; ?>
            <select name="bulan" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Bulan</option>
                <?php for ($m=1; $m<=12; $m++): ?>
                    <option value="<?= $m ?>" <?= $filter_bulan==$m?'selected':'' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Tahun</option>
                <?php for ($y=date('Y'); $y>=date('Y')-2; $y--): ?>
                    <option value="<?= $y ?>" <?= $filter_tahun==$y?'selected':'' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select name="jenis" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Jenis</option>
                <?php foreach ($jenis_list as $key => $j): ?>
                    <option value="<?= $key ?>" <?= $filter_jenis == $key ? 'selected' : '' ?>><?= $j['label'] ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Status</option>
                <option value="diterima" <?= $filter_status == 'diterima' ? 'selected' : '' ?>>Diterima</option>
                <option value="diproses" <?= $filter_status == 'diproses' ? 'selected' : '' ?>>Diproses</option>
                <option value="selesai" <?= $filter_status == 'selesai' ? 'selected' : '' ?>>Selesai</option>
            </select>
            <div class="position-relative" style="max-width:250px;">
                <i class="bi bi-search position-absolute" style="left:10px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:0.8rem;"></i>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nomor, perihal..." value="<?= e($search) ?>" style="padding-left:30px;">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-funnel me-1"></i> Filter
            </button>
        </form>
    </div>
</div>

<!-- Active Filters -->
<?php if ($filter_jenis || $filter_status || $filter_bulan || $filter_tahun || $search): ?>
<div class="d-flex gap-2 flex-wrap mb-3">
    <?php if ($filter_bulan || $filter_tahun): ?>
        <span class="badge" style="background:#f0fdfa; color:#0d9488; font-size:0.72rem; padding:4px 10px;">
            <i class="bi bi-calendar-event me-1"></i>
            <?= $filter_bulan ? date('F', mktime(0,0,0,$filter_bulan,1)) : 'Semua Bulan' ?>
            <?= e($filter_tahun ?: date('Y')) ?>
        </span>
    <?php endif; ?>
    <?php if ($filter_jenis): ?>
        <span class="badge" style="background:<?= $jenis_list[$filter_jenis]['bg'] ?? '#f1f5f9' ?>; color:<?= $jenis_list[$filter_jenis]['color'] ?? '#334155' ?>; font-size:0.72rem; padding:4px 10px;">
            <i class="bi <?= $jenis_list[$filter_jenis]['icon'] ?? 'bi-tag' ?> me-1"></i><?= e($jenis_list[$filter_jenis]['label'] ?? $filter_jenis) ?>
        </span>
    <?php endif; ?>
    <?php if ($filter_status): ?>
        <span class="badge" style="background:#f1f5f9; color:#334155; font-size:0.72rem; padding:4px 10px;">
            <i class="bi bi-flag me-1"></i><?= e(ucfirst($filter_status)) ?>
        </span>
    <?php endif; ?>
    <?php if ($search): ?>
        <span class="badge" style="background:#f1f5f9; color:#334155; font-size:0.72rem; padding:4px 10px;">
            <i class="bi bi-search me-1"></i>"<?= e($search) ?>"
        </span>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ═══ REKAP PER BULAN ═══ -->
<div class="card mb-3" style="border:none; border-radius:14px; overflow:hidden; box-shadow:0 2px 16px rgba(0,0,0,0.06); animation: fadeInUp 0.5s ease 0.55s forwards; opacity:0;">
    <div class="card-header d-flex justify-content-between align-items-center" style="background:linear-gradient(135deg, #0f766e, #14b8a6); color:#fff; padding:0.7rem 1rem;">
        <span style="font-size:0.82rem; font-weight:700;">
            <i class="bi bi-calendar3 me-1"></i> Rekap Surat Tahun <?= e($tahun_ref) ?>
        </span>
        <span style="font-size:0.7rem; opacity:0.85;"><?= $grand_total_tahun ?> surat total</span>
    </div>
    <div class="card-body p-2">
        <div class="row g-1">
            <?php for ($m=1; $m<=12; $m++):
                $data = $bulan_rekap[$m] ?? null;
                $jml = $data ? $data['jml'] : 0;
                $jml_masuk = $data ? $data['jml_masuk'] : 0;
                $jml_keluar = $data ? $data['jml_keluar'] : 0;
                $jml_selesai = $data ? $data['jml_selesai'] : 0;
                $is_active = ($filter_bulan == $m && $filter_tahun == $tahun_ref);
                $is_current = ($m == date('n') && $tahun_ref == date('Y'));
                $month_names = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
            ?>
            <div class="col-6 col-md-3 col-lg">
                <a href="?bulan=<?= $m ?>&tahun=<?= $tahun_ref ?>" class="d-block text-decoration-none p-2 rounded text-center" style="border:1.5px solid <?= $is_active ? '#0d9488' : ($is_current ? '#ccfbf1' : 'transparent') ?>; background:<?= $is_active ? '#f0fdfa' : ($jml > 0 ? '#fafafa' : '#f8fafc') ?>; transition:all 0.2s;">
                    <div style="font-size:0.7rem; font-weight:700; color:<?= $is_active ? '#0d9488' : '#64748b' ?>; margin-bottom:0.3rem;"><?= $month_names[$m-1] ?></div>
                    <div style="font-size:1.1rem; font-weight:800; color:<?= $jml > 0 ? '#1e293b' : '#cbd5e1' ?>;"><?= $jml ?></div>
                    <?php if ($jml > 0): ?>
                    <div style="font-size:0.55rem; color:#94a3b8; margin-top:0.2rem;">
                        <span style="color:#0891b2;">↓<?= $jml_masuk ?></span> ·
                        <span style="color:#64748b;">↑<?= $jml_keluar ?></span> ·
                        <span style="color:#16a34a;">✓<?= $jml_selesai ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($is_current): ?>
                    <div style="font-size:0.5rem; color:#0d9488; font-weight:700; margin-top:0.15rem;">▸ BULAN INI</div>
                    <?php endif; ?>
                </a>
            </div>
            <?php endfor; ?>
        </div>
    </div>
</div>

<!-- Table -->
<div class="card page-table-card">
    <div class="card-header d-flex justify-content-between align-items-center" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:0.7rem 1rem;">
        <span style="font-size:0.85rem; font-weight:700; color:#1e293b;">
            <i class="bi bi-table me-1" style="color:#0d9488;"></i> Daftar Surat
        </span>
        <span style="font-size:0.72rem; color:#94a3b8;"><?= $total ?> surat</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Nomor</th>
                        <th>Jenis</th>
                        <th>Perihal</th>
                        <th>Pengirim</th>
                        <th>Penerima</th>
                        <th>Tanggal</th>
                        <th>Status</th>
                        <th class="text-center" style="width:80px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($row = $result->fetch_assoc()):
                        $jInfo = $jenis_list[$row['jenis']] ?? ['label'=>ucfirst($row['jenis']), 'color'=>'#64748b', 'bg'=>'#f1f5f9'];
                    ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= $no++ ?></td>
                        <td data-label="Nomor"><code style="font-size:0.73rem; color:#475569;"><?= e($row['nomor_surat'] ?? '-') ?></code></td>
                        <td data-label="Jenis">
                            <span class="badge-jenis" style="background:<?= $jInfo['bg'] ?>; color:<?= $jInfo['color'] ?>;">
                                <i class="bi <?= $jInfo['icon'] ?? 'bi-tag' ?> me-1"></i><?= e($jInfo['label']) ?>
                            </span>
                        </td>
                        <td data-label="Perihal" class="fw-semibold" style="color:#1e293b;"><?= e($row['perihal'] ?? '-') ?></td>
                        <td data-label="Pengirim" style="color:#475569;"><?= e($row['pengirim'] ?? '-') ?></td>
                        <td data-label="Penerima" style="color:#475569;"><?= e($row['penerima'] ?? '-') ?></td>
                        <td data-label="Tanggal" class="text-muted"><?= format_tanggal($row['tanggal_surat'], 'd M Y') ?></td>
                        <td data-label="Status">
                            <?php
                            $statusCfg = match($row['status']) {
                                'diterima' => ['bg'=>'#dbeafe', 'color'=>'#1d4ed8', 'icon'=>'bi-check-circle', 'label'=>'Diterima'],
                                'diproses' => ['bg'=>'#fef3c7', 'color'=>'#b45309', 'icon'=>'bi-clock-history', 'label'=>'Diproses'],
                                'selesai' => ['bg'=>'#dcfce7', 'color'=>'#166534', 'icon'=>'bi-check-circle-fill', 'label'=>'Selesai'],
                                default => ['bg'=>'#f1f5f9', 'color'=>'#64748b', 'icon'=>'bi-dash-circle', 'label'=>ucfirst($row['status'])]
                            };
                            ?>
                            <span class="badge-status" style="background:<?= $statusCfg['bg'] ?>; color:<?= $statusCfg['color'] ?>;">
                                <i class="bi <?= $statusCfg['icon'] ?> me-1"></i><?= e($statusCfg['label']) ?>
                            </span>
                        </td>
                        <td data-label="Aksi" class="text-center">
                            <div class="d-flex gap-1 justify-content-center surat-actions">
                                <a href="<?= base_url('/pages/surat/edit.php?id='.$row['id']) ?>" class="btn btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                                <form method="POST" action="<?= base_url('/pages/surat/hapus.php') ?>" style="display:inline;" onsubmit="return confirm('Yakin hapus surat ini?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($total === 0): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4" style="color:#94a3b8;">
                            <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:0.5rem;"></i>
                            Tidak ada data surat
                            <div style="font-size:0.72rem; margin-top:0.3rem;">Coba ubah filter atau tambah surat baru</div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
