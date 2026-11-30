<?php
$page_title = 'Laporan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Hitung total per jenis
$stats = [];
$tc = $conn->query("SELECT
    (SELECT COUNT(*) FROM absensi_guru) as absensi_guru,
    (SELECT COUNT(*) FROM absensi_siswa) as absensi_siswa,
    (SELECT COUNT(*) FROM surat) as surat,
    (SELECT COUNT(*) FROM surat_izin_sakit) as surat_izin,
    (SELECT COUNT(*) FROM guru WHERE status='aktif') as guru,
    (SELECT COUNT(*) FROM siswa WHERE status='aktif') as siswa
");
$stats = $tc->fetch_assoc();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* === Hero === */
.page-hero {
    background: linear-gradient(135deg, #581c87 0%, #7c3aed 50%, #a78bfa 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(124,58,237,0.3);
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
    background: #fff; color: #7c3aed; border-color: #fff;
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
.stat-card:hover { transform: translateY(-4px) scale(1.02); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
.stat-card .stat-icon {
    width: 42px; height: 42px; border-radius: 12px; display: flex;
    align-items: center; justify-content: center; font-size: 1.1rem;
}
.stat-card .stat-value { font-size: 1.4rem; font-weight: 800; line-height: 1; }
.stat-card .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; margin-top: 0.2rem; }

/* === Laporan Cards === */
.laporan-card {
    border: none; border-radius: 16px; overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    text-decoration: none; display: block;
    animation: fadeInUp 0.4s ease forwards; opacity: 0;
    position: relative;
}
.laporan-card:nth-child(1) { animation-delay: 0.1s; }
.laporan-card:nth-child(2) { animation-delay: 0.15s; }
.laporan-card:nth-child(3) { animation-delay: 0.2s; }
.laporan-card:nth-child(4) { animation-delay: 0.25s; }
.laporan-card:nth-child(5) { animation-delay: 0.3s; }
.laporan-card:nth-child(6) { animation-delay: 0.35s; }
.laporan-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 16px 40px rgba(0,0,0,0.15);
    text-decoration: none;
}
.laporan-card .lap-icon {
    font-size: 2.5rem; margin-bottom: 0.8rem;
    transition: transform 0.3s ease;
}
.laporan-card:hover .lap-icon {
    transform: scale(1.15) rotate(-5deg);
}
.laporan-card h5 { font-weight: 700; margin-bottom: 0.3rem; font-size: 1rem; }
.laporan-card p { font-size: 0.75rem; opacity: 0.8; margin-bottom: 0; }
.laporan-card .lap-count {
    position: absolute; top: 12px; right: 12px;
    font-size: 0.68rem; font-weight: 700; padding: 3px 8px;
    border-radius: 20px;
}
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-bar-chart-line me-2"></i>Laporan</h4>
            <p>Lihat rekap dan laporan data sekolah</p>
        </div>
        <div class="hero-actions d-flex gap-2">
            <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f5f3ff; color:#7c3aed;">
                    <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $stats['surat'] ?></div>
                    <div class="stat-label">Total Surat</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#fef2f2; color:#dc2626;">
                    <i class="bi bi-file-earmark-medical"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $stats['surat_izin'] ?></div>
                    <div class="stat-label">Surat Izin</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f0fdf4; color:#16a34a;">
                    <i class="bi bi-people"></i>
                </div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $stats['guru'] + $stats['siswa'] ?></div>
                    <div class="stat-label">Total Warga</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Laporan Cards -->
<div class="row g-3">
    <!-- Laporan Absensi Guru -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/absensi_guru.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7);">
            <span class="lap-count" style="background:#dcfce7; color:#166534;"><?= $stats['absensi_guru'] ?> record</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#16a34a;"><i class="bi bi-person-check-fill"></i></div>
                <h5 style="color:#166534;">Absensi Guru</h5>
                <p style="color:#166534;">Rekap kehadiran guru bulanan</p>
            </div>
        </a>
    </div>

    <!-- Laporan Absensi Siswa -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/absensi_siswa.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #eff6ff, #dbeafe);">
            <span class="lap-count" style="background:#dbeafe; color:#1e40af;"><?= $stats['absensi_siswa'] ?> record</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#2563eb;"><i class="bi bi-calendar-check-fill"></i></div>
                <h5 style="color:#1e40af;">Absensi Siswa</h5>
                <p style="color:#1e40af;">Rekap kehadiran siswa per kelas</p>
            </div>
        </a>
    </div>

    <!-- Laporan Surat -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/surat.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #f0fdfa, #ccfbf1);">
            <span class="lap-count" style="background:#ccfbf1; color:#115e59;"><?= $stats['surat'] ?> surat</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#0d9488;"><i class="bi bi-envelope-paper-fill"></i></div>
                <h5 style="color:#115e59;">Surat</h5>
                <p style="color:#115e59;">Rekap surat masuk &amp; keluar</p>
            </div>
        </a>
    </div>

    <!-- Laporan Surat Izin/Sakit -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/surat_izin.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #fef2f2, #fecaca);">
            <span class="lap-count" style="background:#fecaca; color:#991b1b;"><?= $stats['surat_izin'] ?> surat</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#dc2626;"><i class="bi bi-file-earmark-medical"></i></div>
                <h5 style="color:#991b1b;">Surat Izin/Sakit</h5>
                <p style="color:#991b1b;">Rekap surat izin &amp; sakit siswa</p>
            </div>
        </a>
    </div>

    <!-- Laporan Data Guru -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/data_guru.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #f0fdf4, #bbf7d0);">
            <span class="lap-count" style="background:#bbf7d0; color:#166534;"><?= $stats['guru'] ?> guru</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#15803d;"><i class="bi bi-people-fill"></i></div>
                <h5 style="color:#166534;">Data Guru</h5>
                <p style="color:#166534;">Daftar guru aktif lengkap</p>
            </div>
        </a>
    </div>

    <!-- Laporan Data Siswa -->
    <div class="col-sm-6 col-md-4">
        <a href="<?= base_url('/pages/laporan/data_siswa.php') ?>" class="card laporan-card" style="background: linear-gradient(135deg, #eff6ff, #bfdbfe);">
            <span class="lap-count" style="background:#bfdbfe; color:#1e40af;"><?= $stats['siswa'] ?> siswa</span>
            <div class="card-body text-center py-4">
                <div class="lap-icon" style="color:#1d4ed8;"><i class="bi bi-people-fill"></i></div>
                <h5 style="color:#1e40af;">Data Siswa</h5>
                <p style="color:#1e40af;">Daftar siswa aktif per kelas</p>
            </div>
        </a>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
