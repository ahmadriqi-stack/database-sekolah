<?php
$page_title = 'Kesiswaan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

$stats = [];
$wali_id = get_user_role() === 'admin' ? 0 : intval(get_current_guru_id());
$wali_siswa = $wali_id ? " AND rombel_id IN (SELECT id FROM rombel WHERE wali_kelas_id=$wali_id)" : '';
$tc = $conn->query("SELECT
    (SELECT COUNT(*) FROM siswa WHERE status='aktif'" . $wali_siswa . ") as siswa_aktif,
    (SELECT COUNT(*) FROM siswa WHERE status='lulus'" . $wali_siswa . ") as alumni,
    (SELECT COUNT(*) FROM ekskul WHERE is_aktif=1) as ekskul_aktif,
    (SELECT COUNT(*) FROM absensi_siswa WHERE tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')" . ($wali_id ? " AND siswa_id IN (SELECT id FROM siswa WHERE rombel_id IN (SELECT id FROM rombel WHERE wali_kelas_id=$wali_id))" : '') . ") as absen_bulan_ini,
    (SELECT COUNT(*) FROM kesiswaan_insiden i JOIN siswa s ON i.siswa_id=s.id WHERE i.status != 'selesai'" . ($wali_id ? " AND s.rombel_id IN (SELECT id FROM rombel WHERE wali_kelas_id=$wali_id)" : '') . ") as insiden_aktif,
    (SELECT COUNT(*) FROM kesiswaan_prestasi p JOIN siswa s ON p.siswa_id=s.id WHERE MONTH(p.tanggal) = MONTH(CURDATE()) AND YEAR(p.tanggal) = YEAR(CURDATE())" . ($wali_id ? " AND s.rombel_id IN (SELECT id FROM rombel WHERE wali_kelas_id=$wali_id)" : '') . ") as prestasi_bulan_ini
");
if ($tc) $stats = $tc->fetch_assoc();

$ta_absen = $conn->query("SELECT COUNT(*) c FROM absensi_siswa WHERE tanggal = CURDATE()")->fetch_assoc();
$hadir_hari_ini = intval($ta_absen['c']);
$total_siswa = intval($stats['siswa_aktif'] ?? 0);
$pct_hadir = $total_siswa > 0 ? round($hadir_hari_ini / $total_siswa * 100) : 0;

$jadwal_mendatang = [];
$jd = $conn->query("SELECT e.id, e.nama, e.pembina, j.tanggal, j.status FROM ekskul_jadwal j JOIN ekskul e ON j.ekskul_id = e.id WHERE j.tanggal >= CURDATE() ORDER BY j.tanggal ASC LIMIT 6");
if ($jd) while ($r = $jd->fetch_assoc()) $jadwal_mendatang[] = $r;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-people-fill me-2"></i>Kesiswaan</h4>
        <p>Pusat pembinaan &amp; pembimbingan siswa — data profil, kedisiplinan, prestasi, dan laporan</p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="ks-stat-glass">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon" style="color:#2dd4bf;"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="stat-value"><?= intval($stats['siswa_aktif'] ?? 0) ?></div>
                        <div class="stat-label">Siswa Aktif</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ks-stat-glass">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon" style="color:#a5b4fc;"><i class="bi bi-mortarboard"></i></div>
                    <div>
                        <div class="stat-value"><?= intval($stats['alumni'] ?? 0) ?></div>
                        <div class="stat-label">Alumni</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ks-stat-glass">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon" style="color:#fbbf24;"><i class="bi bi-trophy"></i></div>
                    <div>
                        <div class="stat-value"><?= intval($stats['prestasi_bulan_ini'] ?? 0) ?></div>
                        <div class="stat-label">Prestasi Bulan Ini</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ks-stat-glass">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon" style="color:#f87171;"><i class="bi bi-exclamation-triangle"></i></div>
                    <div>
                        <div class="stat-value"><?= intval($stats['insiden_aktif'] ?? 0) ?></div>
                        <div class="stat-label">Insiden Aktif</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="ks-info-glass">
                <div class="info-title"><i class="bi bi-calendar-check me-1"></i>Kehadiran Hari Ini</div>
                <div class="d-flex align-items-end justify-content-between">
                    <div>
                        <div class="info-value"><?= $hadir_hari_ini ?></div>
                        <div class="info-sub">siswa hadir dari <?= $total_siswa ?> total</div>
                    </div>
                    <div class="text-end">
                        <div style="font-size:1.6rem;font-weight:800;color:#2dd4bf;"><?= $pct_hadir ?>%</div>
                        <div class="info-sub">tingkat kehadiran</div>
                    </div>
                </div>
                <div class="progress mt-3" style="height:8px;">
                    <div class="progress-bar" style="width:<?= $pct_hadir ?>%"></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="ks-glass" style="height:100%;">
                <div class="card-header"><i class="bi bi-calendar-event me-2"></i>Kegiatan Mendatang</div>
                <div class="card-body" style="padding:.8rem 1.2rem;">
                    <?php if (empty($jadwal_mendatang)): ?>
                        <p style="color:#475569;margin-bottom:0;">Tidak ada kegiatan mendatang</p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php foreach ($jadwal_mendatang as $j): ?>
                                <li class="d-flex justify-content-between align-items-center py-1" style="border-bottom:1px solid rgba(15,23,42,.1);">
                                    <div>
                                        <span style="font-size:.82rem;font-weight:500;"><?= e($j['nama']) ?></span>
                                        <?php if ($j['pembina']): ?><br><small style="color:#475569;font-size:.68rem;"><?= e($j['pembina']) ?></small><?php endif; ?>
                                    </div>
                                    <small style="color:#334155;"><?= date('d M', strtotime($j['tanggal'])) ?></small>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="ks-section-label"><i class="bi bi-grid-3x3-gap me-1"></i>Sub-Menu Kesiswaan</div>
    <div class="row g-3">
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/index.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#2dd4bf;"><i class="bi bi-speedometer2"></i></div>
                    <h6>Dashboard Kesiswaan</h6>
                    <p>Ringkasan &amp; overview</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/profil.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#60a5fa;"><i class="bi bi-person-vcard"></i></div>
                    <h6>Data &amp; Profil Siswa</h6>
                    <p>Master siswa, mutasi, OSIS</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/disiplin.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#f87171;"><i class="bi bi-shield-exclamation"></i></div>
                    <h6>Kedisiplinan &amp; Tata Tertib</h6>
                    <p>Poin pelanggaran, SP</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/pengawasan.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#4ade80;"><i class="bi bi-cctv"></i></div>
                    <h6>Pengawasan &amp; Keamanan</h6>
                    <p>Monitoring, insiden, SOP</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/prestasi.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#fb923c;"><i class="bi bi-trophy-fill"></i></div>
                    <h6>Prestasi &amp; Ekstrakurikuler</h6>
                    <p>Lomba, sertifikat, ekskul</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/karakter.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#facc15;"><i class="bi bi-heart-fill"></i></div>
                    <h6>Karakter &amp; Keagamaan</h6>
                    <p>Mutaba'ah, BPM, keasramaan</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/laporan.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#f472b6;"><i class="bi bi-file-earmark-bar-graph"></i></div>
                    <h6>Laporan &amp; Evaluasi</h6>
                    <p>Laporan bulanan, cetak</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-md-4">
            <a href="<?= base_url('/pages/kesiswaan/mutasi.php') ?>" class="ks-nav-glass">
                <div class="card-body text-center py-4">
                    <div class="ks-nav-icon" style="color:#c084fc;"><i class="bi bi-arrow-left-right"></i></div>
                    <h6>Mutasi &amp; Kelulusan</h6>
                    <p>Siswa masuk, keluar, lulus</p>
                </div>
            </a>
        </div>
    </div>
</div>
