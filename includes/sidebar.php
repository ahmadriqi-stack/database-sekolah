<?php
$current_page = basename($_SERVER['SCRIPT_NAME']);
$current_dir = basename(dirname($_SERVER['SCRIPT_NAME']));
$is_root_page = ($current_page == 'index.php' && $current_dir == 'siswa');
$userRole = $_SESSION['user_role'] ?? '';

// Helper: cek apakah group harus auto-expand
function isGroupActive($items, $current_dir, $current_page) {
    foreach ($items as $item) {
        if (isset($item['dir']) && $item['dir'] === $current_dir) return true;
        if (isset($item['page']) && $item['page'] === $current_page) return true;
        if (isset($item['page_contains']) && strpos($current_page, $item['page_contains']) !== false) return true;
        if (isset($item['dir_contains']) && strpos($current_dir, $item['dir_contains']) !== false) return true;
    }
    return false;
}

// Cek hak akses berdasarkan role
function canAccess($roles) {
    global $userRole;
    return in_array($userRole, explode(',', $roles));
}
?>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-inner">
        <!-- Logo & Brand -->
        <div class="sidebar-brand">
            <?php
            $schoolName = 'SMPIT Salsabila';
            $logoSrc = '';
            if (isset($conn)) {
                if (!isset($_SESSION['_sidebar_cache'])) {
                    $sek = $conn->query("SELECT logo, nama_sekolah FROM sekolah LIMIT 1")->fetch_assoc();
                    $_SESSION['_sidebar_cache'] = ['logo' => '', 'name' => $schoolName];
                    if ($sek) {
                        $dbLogo = $sek['logo'] ?? '';
                        if (!empty($dbLogo) && strpos($dbLogo, '..') === false && !preg_match('/[\0\r\n]/', $dbLogo) && file_exists(dirname(__DIR__) . '/' . $dbLogo)) {
                            $_SESSION['_sidebar_cache']['logo'] = base_url('/' . $dbLogo);
                        }
                        if (!empty($sek['nama_sekolah'])) {
                            $_SESSION['_sidebar_cache']['name'] = $sek['nama_sekolah'];
                        }
                    }
                }
                $logoSrc = $_SESSION['_sidebar_cache']['logo'] ?? '';
                $schoolName = $_SESSION['_sidebar_cache']['name'] ?? $schoolName;
            }
            if (empty($logoSrc)) {
                $fallbacks = [
                    'LOGO.png',
                    'uploads/logo/logo_b64d1f4d6fe455fe3bebd4137cd8513f.png',
                    'logo.png',
                    'LOGO -.png',
                ];
                foreach ($fallbacks as $fb) {
                    if (file_exists(dirname(__DIR__) . '/' . $fb)) {
                        $logoSrc = base_url('/' . $fb);
                        break;
                    }
                }
                if (empty($logoSrc)) {
                    $logoSrc = 'https://ui-avatars.com/api/?name=SMPIT&background=6366f1&color=fff&size=40&bold=true&font-size=0.35';
                }
            }
            ?>
            <div class="sidebar-logo-wrap">
                <img src="<?= e($logoSrc) ?>" alt="Logo" class="sidebar-logo">
            </div>
            <div class="sidebar-brand-text">
                <h6><?= e($schoolName) ?></h6>
                <span>SISTEM MANAGEMEN SALSABILA</span>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="sidebar-nav">
            <!-- Dashboard -->
            <a class="sidebar-link <?= $is_root_page ? 'active' : '' ?>" href="<?= base_url('/index.php') ?>">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>

            <!-- Manajemen Data -->
            <?php if (canAccess('admin,guru')): ?>
            <?php
            $itemsData = [
                ['dir' => 'siswa'], ['dir' => 'guru'], ['dir' => 'jabatan'], ['dir' => 'rombel'],
                ['page' => 'nisn.php'], ['page' => 'akun.php']
            ];
            $isOpen = isGroupActive($itemsData, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpen ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuData" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
                    <i class="bi bi-database-fill-gear"></i><span>Manajemen Data</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpen ? ' show' : '' ?>" id="menuData">
                    <a class="sidebar-link <?= ($current_dir=='siswa')?'active':'' ?>" href="<?= base_url('/pages/siswa/index.php') ?>"><i class="bi bi-people-fill"></i><span>Siswa</span></a>
                    <a class="sidebar-link <?= ($current_dir=='guru')?'active':'' ?>" href="<?= base_url('/pages/guru/index.php') ?>"><i class="bi bi-person-badge-fill"></i><span>Guru</span></a>
                    <a class="sidebar-link <?= ($current_dir=='jabatan')?'active':'' ?>" href="<?= base_url('/pages/jabatan/index.php') ?>"><i class="bi bi-book"></i><span>Mata Pelajaran</span></a>
                    <a class="sidebar-link <?= ($current_dir=='rombel')?'active':'' ?>" href="<?= base_url('/pages/rombel/index.php') ?>"><i class="bi bi-grid-3x3-gap-fill"></i><span>Rombel</span></a>
                    <a class="sidebar-link <?= ($current_page=='nisn.php')?'active':'' ?>" href="<?= base_url('/pages/siswa/nisn.php') ?>"><i class="bi bi-upc-scan"></i><span>Cari NISN</span></a>
                    <?php if (canAccess('admin')): ?>
                    <a class="sidebar-link <?= ($current_page=='akun.php')?'active':'' ?>" href="<?= base_url('/pages/guru/akun.php') ?>"><i class="bi bi-key"></i><span>Akun Login Guru</span></a>
                    <a class="sidebar-link <?= ($current_page=='pengaturan_otoritas.php')?'active':'' ?>" href="<?= base_url('/pages/guru/pengaturan_otoritas.php') ?>"><i class="bi bi-shield-check"></i><span>Pengaturan Otoritas Guru</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Tata Usaha -->
            <?php if (canAccess('admin')): ?>
            <?php
            $itemsSurat = [
                ['dir' => 'surat'], ['dir' => 'surat_izin'], ['dir' => 'kehadiran_guru'], ['page' => 'gemini.php']
            ];
            $isOpenSurat = isGroupActive($itemsSurat, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpenSurat ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuSurat" aria-expanded="<?= $isOpenSurat ? 'true' : 'false' ?>">
                    <i class="bi bi-envelope-paper-fill"></i><span>Tata Usaha</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpenSurat ? ' show' : '' ?>" id="menuSurat">
                    <a class="sidebar-link <?= ($current_dir=='surat'&&$current_page!='edaran.php')?'active':'' ?>" href="<?= base_url('/pages/surat/index.php') ?>"><i class="bi bi-envelope-paper-fill"></i><span>Surat</span></a>
                    <a class="sidebar-link <?= ($current_page=='edaran.php')?'active':'' ?>" href="<?= base_url('/pages/surat/edaran.php') ?>"><i class="bi bi-megaphone-fill"></i><span>Surat Edaran</span></a>
                    <a class="sidebar-link <?= ($current_page=='keterangan.php')?'active':'' ?>" href="<?= base_url('/pages/surat/keterangan.php') ?>"><i class="bi bi-file-earmark-text-fill"></i><span>Surat Keterangan</span></a>
                    <a class="sidebar-link <?= ($current_page=='nota_dinas.php')?'active':'' ?>" href="<?= base_url('/pages/surat/nota_dinas.php') ?>"><i class="bi bi-sticky-fill"></i><span>Nota Dinas</span></a>
                    <a class="sidebar-link <?= ($current_page=='sk_guru.php')?'active':'' ?>" href="<?= base_url('/pages/surat/sk_guru.php') ?>"><i class="bi bi-person-badge-fill"></i><span>SK Guru</span></a>
                    <a class="sidebar-link <?= ($current_page=='surat_tugas.php')?'active':'' ?>" href="<?= base_url('/pages/surat/surat_tugas.php') ?>"><i class="bi bi-clipboard-check-fill"></i><span>Surat Tugas</span></a>
                    <a class="sidebar-link <?= ($current_page=='notulen_rapat.php')?'active':'' ?>" href="<?= base_url('/pages/surat/notulen_rapat.php') ?>"><i class="bi bi-journal-text"></i><span>Notulen Rapat</span></a>
                    <a class="sidebar-link <?= ($current_page=='gemini.php')?'active':'' ?>" href="<?= base_url('/pages/settings/gemini.php') ?>"><i class="bi bi-cpu"></i><span>AI Provider</span></a>
                    <a class="sidebar-link <?= ($current_dir=='surat_izin')?'active':'' ?>" href="<?= base_url('/pages/surat_izin/index.php') ?>"><i class="bi bi-clipboard2-pulse-fill"></i><span>Laporan Kehadiran Guru</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kehadiran_guru')?'active':'' ?>" href="<?= base_url('/pages/kehadiran_guru/index.php') ?>"><i class="bi bi-person-x-fill"></i><span>Kehadiran Guru</span></a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Absensi -->
            <?php if (canAccess('admin,guru')): ?>
            <?php
            $itemsAbsensi = [
                ['dir' => 'absensi_guru'], ['dir' => 'absensi_siswa'], ['dir' => 'absensi']
            ];
            $isOpenAbsensi = isGroupActive($itemsAbsensi, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpenAbsensi ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuAbsensi" aria-expanded="<?= $isOpenAbsensi ? 'true' : 'false' ?>">
                    <i class="bi bi-person-check-fill"></i><span>Absensi</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpenAbsensi ? ' show' : '' ?>" id="menuAbsensi">
                    <a class="sidebar-link <?= ($current_dir=='absensi_guru')?'active':'' ?>" href="<?= base_url('/pages/absensi_guru/index.php') ?>"><i class="bi bi-person-check-fill"></i><span>Absensi Guru</span></a>
                    <a class="sidebar-link <?= ($current_dir=='absensi_siswa')?'active':'' ?>" href="<?= base_url('/pages/absensi_siswa/index.php') ?>"><i class="bi bi-calendar-check-fill"></i><span>Absensi Siswa</span></a>
                    <a class="sidebar-link <?= ($current_dir=='absensi'&&$current_page=='scan.php')?'active':'' ?>" href="<?= base_url('/pages/absensi/scan.php') ?>"><i class="bi bi-qr-code-scan"></i><span>Scan QR Code Siswa</span></a>
                    <a class="sidebar-link <?= ($current_dir=='absensi'&&$current_page=='scan_guru.php')?'active':'' ?>" href="<?= base_url('/pages/absensi/scan_guru.php') ?>"><i class="bi bi-person-badge-fill"></i><span>Scan Absensi Guru</span></a>
                    <a class="sidebar-link <?= ($current_dir=='absensi'&&$current_page=='index.php')?'active':'' ?>" href="<?= base_url('/pages/absensi/index.php') ?>"><i class="bi bi-clipboard-data"></i><span>Dashboard Absensi</span></a>
                    <a class="sidebar-link <?= ($current_page=='qr_siswa.php')?'active':'' ?>" href="<?= base_url('/pages/absensi/qr_siswa.php') ?>"><i class="bi bi-qr-code"></i><span>QR Code Siswa</span></a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Kurikulum -->
            <?php if (canAccess('admin,guru')): ?>
            <?php
            $itemsKurikulum = [
                ['dir' => 'jadwal'], ['dir' => 'ekskul'], ['dir' => 'pembelajaran'], ['dir' => 'nilai'], ['dir' => 'rapor'], ['dir' => 'psts'],
                ['page' => 'cetak_massal.php'], ['page' => 'cover_psts.php']
            ];
            if (canAccess('admin')) {
                $itemsKurikulum[] = ['page' => 'tahun_ajaran.php'];
            }
            $isOpenKurikulum = isGroupActive($itemsKurikulum, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpenKurikulum ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuKurikulum" aria-expanded="<?= $isOpenKurikulum ? 'true' : 'false' ?>">
                    <i class="bi bi-book-half"></i><span>Kurikulum</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpenKurikulum ? ' show' : '' ?>" id="menuKurikulum">
                    <a class="sidebar-link <?= ($current_dir=='jadwal')?'active':'' ?>" href="<?= base_url('/pages/jadwal/index.php') ?>"><i class="bi bi-calendar-week-fill"></i><span>Jadwal Pelajaran</span></a>
                    <a class="sidebar-link <?= ($current_dir=='ekskul')?'active':'' ?>" href="<?= base_url('/pages/ekskul/index.php') ?>"><i class="bi bi-trophy-fill"></i><span>Ekskul Pilihan</span></a>
                    <a class="sidebar-link <?= ($current_dir=='pembelajaran')?'active':'' ?>" href="<?= base_url('/pages/pembelajaran/index.php') ?>"><i class="bi bi-book-half"></i><span>Modul Ajar</span></a>
                    <a class="sidebar-link <?= ($current_dir=='nilai')?'active':'' ?>" href="<?= base_url('/pages/nilai/index.php') ?>"><i class="bi bi-pencil-square"></i><span>Input Nilai</span></a>
                    <a class="sidebar-link <?= ($current_dir=='rapor' && $current_page=='index.php')?'active':'' ?>" href="<?= base_url('/pages/rapor/index.php') ?>"><i class="bi bi-file-earmark-pdf-fill"></i><span>Rapor PSAS</span></a>
                    <a class="sidebar-link <?= ($current_page=='rekap.php')?'active':'' ?>" href="<?= base_url('/pages/rapor/rekap.php') ?>"><i class="bi bi-table"></i><span>Rekap Nilai PSAS</span></a>
                    <a class="sidebar-link" href="<?= base_url('/pages/rapor/download.php') ?>"><i class="bi bi-file-earmark-spreadsheet"></i><span>Rekap Nilai (Excel)</span></a>
                    <a class="sidebar-link <?= ($current_page=='cetak_massal.php')?'active':'' ?>" href="<?= base_url('/pages/rapor/cetak_massal.php') ?>"><i class="bi bi-printer-fill"></i><span>Cetak Rapor Massal</span></a>
                    <a class="sidebar-link <?= ($current_dir=='psts'&&$current_page!='cover_psts.php')?'active':'' ?>" href="<?= base_url('/pages/psts/index.php') ?>"><i class="bi bi-journal-bookmark-fill"></i><span>Rapor PSTS</span></a>
                    <a class="sidebar-link <?= ($current_page=='cover_psts.php')?'active':'' ?>" href="<?= base_url('/pages/psts/cover_psts.php') ?>"><i class="bi bi-journal-richtext"></i><span>Cover Rapor PSTS</span></a>
                    <?php if (canAccess('admin')): ?>
                    <a class="sidebar-link <?= ($current_page=='tahun_ajaran.php')?'active':'' ?>" href="<?= base_url('/pages/rapor/tahun_ajaran.php') ?>"><i class="bi bi-calendar3"></i><span>Tahun Ajaran</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Kesiswaan -->
            <?php if (canAccess('admin,guru')): ?>
            <?php
            $itemsKesiswaan = [
                ['dir' => 'kesiswaan'], ['dir' => 'siswa'], ['dir' => 'absensi_siswa'], ['dir' => 'ekskul'],
                ['dir' => 'rapor']
            ];
            $isOpenKesiswaan = isGroupActive($itemsKesiswaan, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpenKesiswaan ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuKesiswaan" aria-expanded="<?= $isOpenKesiswaan ? 'true' : 'false' ?>">
                    <i class="bi bi-people-fill"></i><span>Kesiswaan</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpenKesiswaan ? ' show' : '' ?>" id="menuKesiswaan">
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='index.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/index.php') ?>"><i class="bi bi-speedometer2"></i><span>Dashboard Kesiswaan</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='profil.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/profil.php') ?>"><i class="bi bi-person-vcard"></i><span>Data &amp; Profil Siswa</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='mutasi.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/mutasi.php') ?>"><i class="bi bi-arrow-left-right"></i><span>Mutasi &amp; Kelulusan</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='disiplin.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/disiplin.php') ?>"><i class="bi bi-shield-exclamation"></i><span>Kedisiplinan &amp; Tata Tertib</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='pengawasan.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/pengawasan.php') ?>"><i class="bi bi-cctv"></i><span>Pengawasan &amp; Keamanan Kelas</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='prestasi.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/prestasi.php') ?>"><i class="bi bi-trophy-fill"></i><span>Prestasi &amp; Ekstrakurikuler</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='karakter.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/karakter.php') ?>"><i class="bi bi-heart-fill"></i><span>Pembinaan Karakter &amp; Keagamaan</span></a>
                    <a class="sidebar-link <?= ($current_dir=='kesiswaan' && $current_page=='laporan.php')?'active':'' ?>" href="<?= base_url('/pages/kesiswaan/laporan.php') ?>"><i class="bi bi-file-earmark-bar-graph"></i><span>Laporan &amp; Evaluasi</span></a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Data Alumni -->
            <?php if (canAccess('admin')): ?>
            <a class="sidebar-link <?= ($current_dir=='alumni')?'active':'' ?>" href="<?= base_url('/pages/alumni/index.php') ?>">
                <i class="bi bi-mortarboard-fill"></i><span>Data Alumni</span>
            </a>
            <?php endif; ?>

            <!-- Sistem -->
            <?php if (canAccess('admin')): ?>
            <?php
            $itemsSistem = [
                ['dir' => 'settings'], ['page' => 'database.php'], ['page' => 'backup.php']
            ];
            $isOpenSistem = isGroupActive($itemsSistem, $current_dir, $current_page);
            ?>
            <div class="sidebar-group<?= $isOpenSistem ? ' group-open' : '' ?>">
                <button class="group-toggle" data-bs-toggle="collapse" data-bs-target="#menuSistem" aria-expanded="<?= $isOpenSistem ? 'true' : 'false' ?>">
                    <i class="bi bi-gear-fill"></i><span>Sistem</span><i class="bi bi-chevron-right group-arrow"></i>
                </button>
                <div class="collapse<?= $isOpenSistem ? ' show' : '' ?>" id="menuSistem">
                    <a class="sidebar-link <?= ($current_dir=='settings')?'active':'' ?>" href="<?= base_url('/pages/settings/sekolah.php') ?>"><i class="bi bi-gear-fill"></i><span>Pengaturan</span></a>
                    <a class="sidebar-link <?= ($current_page=='database.php')?'active':'' ?>" href="<?= base_url('/pages/settings/database.php') ?>"><i class="bi bi-database-fill-gear"></i><span>Database</span></a>
                    <a class="sidebar-link <?= ($current_page=='backup.php')?'active':'' ?>" href="<?= base_url('/pages/settings/backup.php') ?>"><i class="bi bi-cloud-arrow-up-fill"></i><span>Backup/Restore</span></a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Notifikasi -->
            <a class="sidebar-link" href="<?= base_url('/pages/notifications/index.php') ?>">
                <i class="bi bi-bell-fill"></i><span>Notifikasi</span>
            </a>

            <div class="nav-divider"></div>
            <a class="sidebar-link link-logout" href="<?= base_url('/logout.php') ?>">
                <i class="bi bi-box-arrow-left"></i><span>Logout</span>
            </a>
        </nav>

        <!-- Sidebar Footer -->
        <div class="sidebar-footer">
            <small>v2.0 &middot; e-Rapor</small>
        </div>
    </div>
</aside>

<!-- Overlay untuk mobile sidebar -->
<div class="sidebar-overlay d-lg-none" id="sidebarOverlay"></div>

<!-- Toggle Sidebar Button (Mobile) -->
<button class="sidebar-toggle d-lg-none" id="sidebarToggle" aria-label="Buka menu navigasi">
    <i class="bi bi-list"></i>
</button>
