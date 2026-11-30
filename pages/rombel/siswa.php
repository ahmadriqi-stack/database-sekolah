<?php
$page_title = 'Data Siswa Rombel';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Ambil ID rombel dari URL
$rombel_id = intval($_GET['id'] ?? 0);

if (!$rombel_id) {
    redirect(base_url('/pages/rombel/index.php'));
}

// Ambil data rombel
$rombel = $conn->prepare("SELECT r.*, g.nama_lengkap as wali_nama, ta.nama as ta_nama FROM rombel r LEFT JOIN guru g ON r.wali_kelas_id=g.id LEFT JOIN tahun_ajaran ta ON r.tahun_ajaran_id=ta.id WHERE r.id=?");
$rombel->bind_param("i", $rombel_id);
$rombel->execute();
$rombel_data = $rombel->get_result()->fetch_assoc();
$rombel->close();

if (!$rombel_data) {
    redirect(base_url('/pages/rombel/index.php'));
}

// Cek apakah user boleh mengedit siswa di rombel ini
// Hanya admin atau wali kelas rombel tersebut yang boleh edit
$user_role = $_SESSION['user_role'] ?? '';
$is_admin = ($user_role === 'admin');
$is_wali_kelas = false;

if (!$is_admin && $user_role === 'guru') {
    // Ambil guru_id dari referensi_id
    $stmt_cek = $conn->prepare("SELECT referensi_id FROM users WHERE id=?");
    $stmt_cek->bind_param("i", $_SESSION['user_id']);
    $stmt_cek->execute();
    $guru_id = $stmt_cek->get_result()->fetch_assoc()['referensi_id'] ?? 0;
    $stmt_cek->close();
    $is_wali_kelas = ($guru_id > 0 && $guru_id == $rombel_data['wali_kelas_id']);
}

$can_edit = $is_admin || $is_wali_kelas;

// Ambil data siswa dalam rombel ini
$siswa = $conn->prepare("SELECT * FROM siswa WHERE rombel_id=? AND status='aktif' ORDER BY nama_lengkap");
$siswa->bind_param("i", $rombel_id);
$siswa->execute();
$siswa_result = $siswa->get_result();
$siswa->close();

$total_siswa = $siswa_result->num_rows;

// Hitung statistik
$laki = $conn->prepare("SELECT COUNT(*) as total FROM siswa WHERE rombel_id=? AND status='aktif' AND jenis_kelamin='L'");
$laki->bind_param("i", $rombel_id);
$laki->execute();
$jumlah_laki = $laki->get_result()->fetch_assoc()['total'];
$laki->close();

$perempuan = $total_siswa - $jumlah_laki;

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ==========================================
   RESPONSIVE SISWA ROMBEL PAGE
   ========================================== */

/* Animated Background */
.page-bg {
    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    z-index: -2; overflow: hidden;
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 50%, #e0e7ff 100%);
}
.page-bg .orb {
    position: absolute; border-radius: 50%;
    animation: orbFloat 25s ease-in-out infinite;
}
.page-bg .orb:nth-child(1) {
    width: 350px; height: 350px; top: -100px; right: -80px;
    background: radial-gradient(circle, rgba(37,99,235,0.12) 0%, transparent 70%);
}
.page-bg .orb:nth-child(2) {
    width: 280px; height: 280px; bottom: -100px; left: -60px;
    background: radial-gradient(circle, rgba(124,58,237,0.1) 0%, transparent 70%);
    animation-delay: 8s;
}
@keyframes orbFloat {
    0%, 100% { transform: translate(0, 0) scale(1); }
    50% { transform: translate(40px, -30px) scale(1.08); }
}

/* Hero Section */
.siswa-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 40%, #3b82f6 80%, #60a5fa 100%);
    border-radius: 20px; padding: 1.8rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.5rem;
    box-shadow: 0 20px 50px rgba(37,99,235,0.25);
}
.siswa-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 280px; height: 280px;
    background: radial-gradient(circle, rgba(255,255,255,0.12) 0%, transparent 60%);
    border-radius: 50%;
}
.siswa-hero::after {
    content: ''; position: absolute; bottom: -70px; left: 15%;
    width: 220px; height: 220px;
    background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 60%);
    border-radius: 50%;
}
.siswa-hero .hero-icon {
    width: 65px; height: 65px; border-radius: 16px;
    background: rgba(255,255,255,0.15); backdrop-filter: blur(10px);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem; border: 2px solid rgba(255,255,255,0.2);
    position: relative; z-index: 2;
}
.siswa-hero h4 {
    font-weight: 800; margin-bottom: 0.3rem; position: relative; z-index: 2;
    letter-spacing: -0.5px; font-size: 1.3rem;
}
.siswa-hero p {
    opacity: 0.9; margin-bottom: 0; font-size: 0.85rem;
    position: relative; z-index: 2;
}
.siswa-hero .btn { position: relative; z-index: 2; }

/* Stats Cards */
.stat-card {
    border-radius: 16px; padding: 1.1rem 1.3rem;
    background: rgba(255,255,255,0.85); backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.5);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    position: relative; overflow: hidden;
}
.stat-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: var(--stat-color);
}
.stat-card:hover {
    transform: translateY(-4px) scale(1.02);
    box-shadow: 0 12px 30px rgba(0,0,0,0.1);
}
.stat-card .stat-icon {
    width: 44px; height: 44px; border-radius: 12px;
    background: var(--stat-color); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.2rem; box-shadow: 0 4px 12px var(--stat-shadow);
}
.stat-card .stat-number {
    font-size: 1.6rem; font-weight: 800; color: #1e293b; line-height: 1;
}
.stat-card .stat-label {
    font-size: 0.68rem; color: #64748b; text-transform: uppercase;
    letter-spacing: 0.5px; font-weight: 600;
}

/* Table Container */
.table-container {
    background: rgba(255,255,255,0.9); backdrop-filter: blur(10px);
    border-radius: 20px; overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    border: 1px solid rgba(255,255,255,0.6);
}
.table-header {
    padding: 1rem 1.5rem;
    background: linear-gradient(135deg, #eff6ff, #dbeafe);
    border-bottom: 2px solid #bfdbfe;
    display: flex; justify-content: space-between; align-items: center;
}
.table-header h5 {
    font-weight: 700; color: #1e40af; margin: 0; font-size: 0.95rem;
}
.table-header .badge-count {
    background: linear-gradient(135deg, #2563eb, #3b82f6);
    color: #fff; padding: 5px 14px; border-radius: 20px;
    font-size: 0.75rem; font-weight: 700;
}

/* Table */
.data-table {
    width: 100%; border-collapse: collapse;
}
.data-table thead th {
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; padding: 0.8rem 1rem;
    background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
    color: #475569; border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
}
.data-table tbody td {
    font-size: 0.8rem; padding: 0.7rem 1rem;
    vertical-align: middle; border-bottom: 1px solid #f1f5f9;
}
.data-table tbody tr {
    transition: all 0.2s ease;
}
.data-table tbody tr:hover {
    background: #f8fafc;
}

/* Avatar */
.siswa-avatar {
    width: 38px; height: 38px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem; font-weight: 700; color: #fff;
    transition: transform 0.2s ease;
}
.siswa-avatar:hover { transform: scale(1.1); }
.siswa-avatar.laki {
    background: linear-gradient(135deg, #2563eb, #3b82f6);
    box-shadow: 0 3px 10px rgba(37,99,235,0.3);
}
.siswa-avatar.perempuan {
    background: linear-gradient(135deg, #db2777, #ec4899);
    box-shadow: 0 3px 10px rgba(219,39,119,0.3);
}

/* Badges */
.badge-jk {
    padding: 4px 10px; border-radius: 8px; font-size: 0.68rem; font-weight: 600;
    display: inline-flex; align-items: center; gap: 4px;
}
.badge-jk.laki { background: #dbeafe; color: #1e40af; }
.badge-jk.perempuan { background: #fce7f3; color: #9d174d; }

/* NISN Badge */
.nisn-badge {
    font-size: 0.72rem; font-weight: 600; padding: 3px 8px;
    background: linear-gradient(135deg, #dbeafe, #e0e7ff);
    color: #1e40af; border-radius: 6px;
    font-family: 'Courier New', monospace;
}

/* NIS Code */
.nis-code {
    font-size: 0.72rem; color: #475569;
    font-family: 'Courier New', monospace;
}

/* Action Button */
.btn-action {
    width: 32px; height: 32px; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.75rem; transition: all 0.2s ease;
    border: 1.5px solid #e2e8f0; background: #fff; color: #475569;
}
.btn-action:hover {
    background: #2563eb; color: #fff; border-color: #2563eb;
    transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,99,235,0.3);
}

/* Empty State */
.empty-state {
    padding: 4rem 2rem; text-align: center;
    background: linear-gradient(135deg, #f8fafc, #f1f5f9);
    border-radius: 16px;
}
.empty-state .empty-icon {
    width: 90px; height: 90px; border-radius: 50%;
    background: linear-gradient(135deg, #dbeafe, #e0e7ff);
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1.2rem; font-size: 2.2rem; color: #3b82f6;
}
.empty-state h5 { color: #1e293b; font-weight: 700; margin-bottom: 0.5rem; }
.empty-state p { color: #64748b; font-size: 0.88rem; }

/* Animations */
.stat-card {
    opacity: 0; transform: translateY(20px);
    animation: fadeSlideUp 0.5s ease forwards;
}
.stat-card:nth-child(1) { animation-delay: 0.05s; }
.stat-card:nth-child(2) { animation-delay: 0.1s; }
.stat-card:nth-child(3) { animation-delay: 0.15s; }
.stat-card:nth-child(4) { animation-delay: 0.2s; }

.table-container {
    opacity: 0; transform: translateY(20px);
    animation: fadeSlideUp 0.6s ease 0.25s forwards;
}

@keyframes fadeSlideUp { to { opacity: 1; transform: translateY(0); } }

/* Row Animation */
.data-table tbody tr {
    opacity: 0; animation: rowIn 0.3s ease forwards;
}
.data-table tbody tr:nth-child(1) { animation-delay: 0.3s; }
.data-table tbody tr:nth-child(2) { animation-delay: 0.35s; }
.data-table tbody tr:nth-child(3) { animation-delay: 0.4s; }
.data-table tbody tr:nth-child(4) { animation-delay: 0.45s; }
.data-table tbody tr:nth-child(5) { animation-delay: 0.5s; }
.data-table tbody tr:nth-child(6) { animation-delay: 0.55s; }
.data-table tbody tr:nth-child(7) { animation-delay: 0.6s; }
.data-table tbody tr:nth-child(8) { animation-delay: 0.65s; }
.data-table tbody tr:nth-child(9) { animation-delay: 0.7s; }
.data-table tbody tr:nth-child(10) { animation-delay: 0.75s; }
@keyframes rowIn { to { opacity: 1; } }

/* ==========================================
   RESPONSIVE BREAKPOINTS
   ========================================== */

/* Large screens (desktop) */
@media (min-width: 1200px) {
    .data-table tbody td { padding: 0.75rem 1rem; }
}

/* Medium screens (tablet) */
@media (max-width: 991.98px) {
    .siswa-hero { padding: 1.5rem; }
    .siswa-hero h4 { font-size: 1.15rem; }
    .stat-card { padding: 0.9rem 1rem; }
    .stat-card .stat-number { font-size: 1.4rem; }
    .stat-card .stat-icon { width: 40px; height: 40px; font-size: 1.1rem; }
}

/* Small screens (mobile landscape) */
@media (max-width: 767.98px) {
    .siswa-hero {
        padding: 1.2rem; border-radius: 16px;
        margin-bottom: 1rem;
    }
    .siswa-hero .hero-icon { width: 50px; height: 50px; font-size: 1.4rem; border-radius: 12px; }
    .siswa-hero h4 { font-size: 1rem; }
    .siswa-hero p { font-size: 0.78rem; }

    .stat-card { border-radius: 12px; padding: 0.8rem; }
    .stat-card .stat-number { font-size: 1.2rem; }
    .stat-card .stat-label { font-size: 0.62rem; }

    .table-container { border-radius: 14px; }
    .table-header { padding: 0.8rem 1rem; flex-wrap: wrap; gap: 0.5rem; }

    /* Hide less important columns on mobile */
    .hide-mobile { display: none !important; }

    .data-table thead th { font-size: 0.65rem; padding: 0.6rem 0.6rem; }
    .data-table tbody td { font-size: 0.75rem; padding: 0.6rem; }

    .siswa-avatar { width: 32px; height: 32px; font-size: 0.75rem; }
    .nisn-badge { font-size: 0.65rem; padding: 2px 6px; }
    .badge-jk { font-size: 0.62rem; padding: 3px 8px; }
}

/* Extra small screens (mobile portrait) */
@media (max-width: 575.98px) {
    .siswa-hero {
        padding: 1rem; border-radius: 12px;
    }
    .siswa-hero .d-flex { flex-direction: column; gap: 1rem; }
    .siswa-hero .hero-icon { width: 45px; height: 45px; font-size: 1.2rem; }
    .siswa-hero h4 { font-size: 0.92rem; }
    .siswa-hero .btn-group { width: 100%; }
    .siswa-hero .btn { flex: 1; font-size: 0.75rem; }

    .stat-card { padding: 0.7rem; }
    .stat-card .stat-icon { width: 36px; height: 36px; font-size: 1rem; border-radius: 10px; }
    .stat-card .stat-number { font-size: 1.1rem; }

    .table-header { padding: 0.7rem 0.8rem; }
    .table-header h5 { font-size: 0.85rem; }

    /* Show card view on very small screens */
    .table-responsive { border: none; }
}

/* Print Styles */
@media print {
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    body { background: #fff !important; margin: 0; padding: 15px; font-size: 11px; }
    .no-print, .sidebar, .navbar, footer, .breadcrumb, .fab-container { display: none !important; }

    .siswa-hero {
        background: #1e40af !important; border-radius: 0; padding: 12px 15px;
        margin-bottom: 10px; box-shadow: none;
    }
    .siswa-hero::before, .siswa-hero::after { display: none; }
    .siswa-hero .btn { display: none !important; }
    .siswa-hero h4, .siswa-hero p { color: #fff !important; }

    .stat-card { border: 1px solid #e2e8f0; background: #f8fafc !important; box-shadow: none; }
    .stat-card::before { background: var(--stat-color) !important; }

    .table-container { box-shadow: none !important; border: 1px solid #ccc; background: #fff !important; }
    .table-header { background: #dbeafe !important; border-bottom: 2px solid #bfdbfe; }
    .data-table thead th { background: #f1f5f9 !important; color: #000; border-bottom: 2px solid #999; }
    .data-table tbody td { border-bottom: 1px solid #ddd; padding: 5px 8px; }
    .data-table tbody tr:hover { background: transparent; }

    .siswa-avatar { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .badge-jk { border: 1px solid #ddd; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .nisn-badge { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

    .hide-mobile { display: table-cell !important; }
}
</style>

<!-- Animated Background -->
<div class="page-bg">
    <div class="orb"></div>
    <div class="orb"></div>
</div>

<!-- Hero Section -->
<div class="siswa-hero no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="hero-icon">
                <i class="bi bi-people-fill"></i>
            </div>
            <div>
                <h4><?= e($rombel_data['nama_kelas']) ?></h4>
                <p><i class="bi bi-layers me-1"></i>Tingkat <?= e($rombel_data['tingkat']) ?> &middot; <i class="bi bi-person-badge me-1"></i>Wali: <?= e($rombel_data['wali_nama'] ?? 'Belum ditentukan') ?></p>
            </div>
        </div>
        <div class="d-flex gap-2 btn-group">
            <a href="<?= base_url('/pages/rombel/index.php') ?>" class="btn btn-outline-light btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
            <?php if ($can_edit): ?>
            <a href="<?= base_url('/pages/siswa/tambah.php?rombel_id=' . $rombel_id) ?>" class="btn btn-light btn-sm fw-semibold" style="color:#1e40af;">
                <i class="bi bi-person-plus me-1"></i> Tambah Siswa
            </a>
            <?php endif; ?>
            <button onclick="window.print()" class="btn btn-light btn-sm fw-semibold" style="color:#1e40af;">
                <i class="bi bi-printer me-1"></i> Cetak
            </button>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="row g-2 g-md-3 mb-3 no-print">
    <div class="col-6 col-lg-3">
        <div class="stat-card" style="--stat-color:#2563eb; --stat-shadow:rgba(37,99,235,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="stat-number" data-count="<?= $total_siswa ?>">0</div>
                    <div class="stat-label">Total Siswa</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card" style="--stat-color:#3b82f6; --stat-shadow:rgba(59,130,246,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-gender-male"></i></div>
                <div>
                    <div class="stat-number" data-count="<?= $jumlah_laki ?>">0</div>
                    <div class="stat-label">Laki-laki</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card" style="--stat-color:#db2777; --stat-shadow:rgba(219,39,119,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-gender-female"></i></div>
                <div>
                    <div class="stat-number" data-count="<?= $perempuan ?>">0</div>
                    <div class="stat-label">Perempuan</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card" style="--stat-color:#059669; --stat-shadow:rgba(5,150,105,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-calendar-event"></i></div>
                <div>
                    <div class="stat-number" style="font-size:1rem;"><?= e($rombel_data['ta_nama'] ?? '-') ?></div>
                    <div class="stat-label">Tahun Ajaran</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="table-container">
    <div class="table-header">
        <h5><i class="bi bi-list-ul me-2"></i>Daftar Siswa</h5>
        <span class="badge-count"><?= $total_siswa ?> Siswa</span>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:40px;">No</th>
                    <th style="width:42px;">Foto</th>
                    <th>NISN</th>
                    <th>NIS</th>
                    <th>Nama Lengkap</th>
                    <th>JK</th>
                    <th class="hide-mobile">Tempat Lahir</th>
                    <th class="hide-mobile">Tanggal Lahir</th>
                    <th class="hide-mobile">Alamat</th>
                    <th class="hide-mobile">No. Telp</th>
                    <th style="width:40px;" class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; while ($s = $siswa_result->fetch_assoc()): ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td>
                        <?php if (!empty($s['foto']) && file_exists(dirname(__DIR__, 2) . '/' . $s['foto'])): ?>
                            <img src="<?= base_url('/' . $s['foto']) ?>" alt="Foto" class="rounded-circle" style="width:34px; height:34px; object-fit:cover;">
                        <?php else: ?>
                            <div class="siswa-avatar <?= $s['jenis_kelamin'] == 'L' ? 'laki' : 'perempuan' ?>">
                                <?= strtoupper(substr($s['nama_lengkap'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><span class="nisn-badge"><?= e($s['nisn'] ?? '-') ?></span></td>
                    <td><span class="nis-code"><?= e($s['nis'] ?? '-') ?></span></td>
                    <td class="fw-semibold" style="color:#1e293b;"><?= e($s['nama_lengkap']) ?></td>
                    <td>
                        <span class="badge-jk <?= $s['jenis_kelamin'] == 'L' ? 'laki' : 'perempuan' ?>">
                            <i class="bi bi-<?= $s['jenis_kelamin'] == 'L' ? 'gender-male' : 'gender-female' ?>"></i>
                            <?= $s['jenis_kelamin'] == 'L' ? 'L' : 'P' ?>
                        </span>
                    </td>
                    <td class="hide-mobile" style="color:#475569;"><?= e($s['tempat_lahir'] ?? '-') ?></td>
                    <td class="hide-mobile text-muted"><?= format_tanggal($s['tanggal_lahir'], 'd M Y') ?></td>
                    <td class="hide-mobile" style="color:#475569; max-width:180px; font-size:0.75rem;"><?= e($s['alamat'] ?? '-') ?></td>
                    <td class="hide-mobile" style="color:#475569;"><?= e($s['no_telp'] ?? '-') ?></td>
                    <td class="text-center">
                        <?php if ($can_edit): ?>
                        <a href="<?= base_url('/pages/siswa/edit.php?id='.$s['id']) ?>" class="btn-action" title="Ubah">
                            <i class="bi bi-pencil-fill"></i>
                        </a>
                        <?php else: ?>
                        <span class="text-muted" title="Hanya wali kelas yang dapat mengedit"><i class="bi bi-lock"></i></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php if ($total_siswa === 0): ?>
                <tr>
                    <td colspan="11">
                        <div class="empty-state">
                            <div class="empty-icon"><i class="bi bi-people"></i></div>
                            <h5>Belum Ada Siswa</h5>
                            <p>Belum ada siswa yang terdaftar di kelas ini</p>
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
    document.querySelectorAll('.stat-number[data-count]').forEach(el => {
        const target = parseInt(el.dataset.count) || 0;
        if (target === 0) { el.textContent = '0'; return; }
        let current = 0;
        const step = Math.max(1, Math.ceil(target / 35));
        const timer = setInterval(() => {
            current += step;
            if (current >= target) { current = target; clearInterval(timer); }
            el.textContent = current;
        }, 25);
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
