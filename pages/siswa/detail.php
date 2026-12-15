<?php
$page_title = 'Detail Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/siswa/index.php'));

$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
$stmt_s->bind_param("i", $id);
$stmt_s->execute();
$siswa = $stmt_s->get_result()->fetch_assoc();
$stmt_s->close();
if (!$siswa) {
    set_flash('danger', 'Data siswa tidak ditemukan!');
    redirect(base_url('/pages/siswa/index.php'));
}

// Akses siswa: admin/wali kelas rombel ini; guru mapel hanya jika ditugaskan di rombel siswa.
$role = get_user_role();
if ($role !== 'admin') {
    $rombel_id = intval($siswa['rombel_id'] ?? 0);
    $allowed = false;
    if ($rombel_id > 0 && is_wali_kelas($conn, $rombel_id)) {
        $allowed = true;
    } elseif ($rombel_id > 0) {
        $guru_id = get_current_guru_id();
        if ($guru_id > 0) {
            $st = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND rombel_id=? LIMIT 1");
            if ($st) { $st->bind_param('ii', $guru_id, $rombel_id); $st->execute(); $allowed = (bool)$st->get_result()->fetch_row(); $st->close(); }
            if (!$allowed) {
                $st = $conn->prepare("SELECT 1 FROM guru_mapel WHERE guru_id=? AND rombel_id=? LIMIT 1");
                if ($st) { $st->bind_param('ii', $guru_id, $rombel_id); $st->execute(); $allowed = (bool)$st->get_result()->fetch_row(); $st->close(); }
            }
        }
    }
    if (!$allowed) {
        set_flash('danger', 'Anda tidak memiliki akses ke data siswa ini.');
        redirect(base_url('/pages/siswa/index.php'));
    }
}

// Ambil nilai siswa
$stmt_n = $conn->prepare("SELECT n.*, j.nama_jabatan FROM nilai n JOIN jabatan j ON n.jabatan_id=j.id WHERE n.siswa_id=? ORDER BY j.nama_jabatan");
$stmt_n->bind_param("i", $id);
$stmt_n->execute();
$nilai = $stmt_n->get_result();

// ── Data Kesiswaan siswa ini ──
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

$ks_summary = ['pel' => 0, 'pnh' => 0, 'sp' => 0, 'insiden' => 0, 'prestasi' => 0, 'mutabaah' => 0, 'bpm' => 0];
if ($st = $conn->prepare("SELECT COALESCE(SUM(CASE WHEN jenis='pelanggaran' THEN poin ELSE 0 END),0) pel, COALESCE(SUM(CASE WHEN jenis='penghargaan' THEN poin ELSE 0 END),0) pnh FROM kesiswaan_poin WHERE siswa_id=?")) {
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if ($row) { $ks_summary['pel'] = intval($row['pel']); $ks_summary['pnh'] = intval($row['pnh']); }
    $st->close();
}
foreach ([['sp', 'kesiswaan_sp'], ['insiden', 'kesiswaan_insiden'], ['prestasi', 'kesiswaan_prestasi'], ['mutabaah', 'kesiswaan_mutabaah'], ['bpm', 'kesiswaan_bpm']] as $cnt) {
    if ($st = $conn->prepare("SELECT COUNT(*) c FROM {$cnt[1]} WHERE siswa_id=?")) {
        $st->bind_param("i", $id);
        $st->execute();
        $ks_summary[$cnt[0]] = intval($st->get_result()->fetch_assoc()['c'] ?? 0);
        $st->close();
    }
}
$ks_skor = $ks_summary['pnh'] - $ks_summary['pel'];

$ks_poin = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_poin WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 50")) {
    $st->bind_param("i", $id); $st->execute(); $ks_poin = $st->get_result();
}
$ks_sp = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_sp WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 50")) {
    $st->bind_param("i", $id); $st->execute(); $ks_sp = $st->get_result();
}
$ks_insiden = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_insiden WHERE siswa_id=? OR siswa_nama=? ORDER BY tanggal DESC LIMIT 50")) {
    $nama = $siswa['nama_lengkap'];
    $st->bind_param("is", $id, $nama); $st->execute(); $ks_insiden = $st->get_result();
}
$ks_prestasi = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_prestasi WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 50")) {
    $st->bind_param("i", $id); $st->execute(); $ks_prestasi = $st->get_result();
}
$ks_mutabaah = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_mutabaah WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 30")) {
    $st->bind_param("i", $id); $st->execute(); $ks_mutabaah = $st->get_result();
}
$ks_bpm = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_bpm WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 50")) {
    $st->bind_param("i", $id); $st->execute(); $ks_bpm = $st->get_result();
}
$ks_mutasi = null;
if ($st = $conn->prepare("SELECT * FROM kesiswaan_mutasi WHERE siswa_id=? ORDER BY tanggal DESC LIMIT 20")) {
    $st->bind_param("i", $id); $st->execute(); $ks_mutasi = $st->get_result();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Detail</li>
    </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center">
    <h4><i class="bi bi-person me-2"></i>Detail Siswa</h4>
    <div class="d-flex gap-2">
        <a href="edit.php?id=<?= $siswa['id'] ?>" class="btn btn-warning btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit
        </a>
        <a href="cetak.php?id=<?= $siswa['id'] ?>" class="btn btn-info btn-sm text-white">
            <i class="bi bi-printer me-1"></i> Cetak Kartu
        </a>
        <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Info Siswa -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-person-badge me-2"></i>Data Pribadi
            </div>
            <div class="card-body">
                <table class="table table-borderless mb-0">
                    <tr>
                        <th width="140" class="text-muted">NIS</th>
                        <td>: <?= e($siswa['nis'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">NISN</th>
                        <td>: <?= e($siswa['nisn'] ?? '-') ?></td>
                    </tr>
                    <tr><th class="text-muted">NIPD</th><td>: <?= e($siswa['nipd'] ?? '-') ?></td></tr>
                    <tr><th class="text-muted">NIK</th><td>: <?= e($siswa['nik'] ?? '-') ?></td></tr>
                    <tr><th class="text-muted">Nomor KK</th><td>: <?= e($siswa['nomor_kk'] ?? '-') ?></td></tr>
                    <tr>
                        <th class="text-muted">Nama Lengkap</th>
                        <td>: <strong><?= e($siswa['nama_lengkap']) ?></strong><?php if (!empty($siswa['nama_panggilan'])): ?> (<?= e($siswa['nama_panggilan']) ?>)<?php endif; ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Jenis Kelamin</th>
                        <td>: <?= $siswa['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Tempat, Tgl Lahir</th>
                        <td>: <?= e($siswa['tempat_lahir'] ?? '-') ?>, <?= format_tanggal($siswa['tanggal_lahir']) ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Agama</th>
                        <td>: <?= e($siswa['agama']) ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Kelas</th>
                        <td>: <span class="badge bg-primary"><?= e($siswa['nama_kelas'] ?? '-') ?></span></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Status</th>
                        <td>: <span class="badge bg-<?= $siswa['status'] == 'aktif' ? 'success' : 'secondary' ?>"><?= e(ucfirst($siswa['status'])) ?></span></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Alamat & Kontak -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-geo-alt me-2"></i>Alamat & Kontak
            </div>
            <div class="card-body">
                <table class="table table-borderless mb-0">
                    <tr>
                        <th width="140" class="text-muted">Alamat</th>
                        <td>: <?= e($siswa['alamat'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">No. HP</th>
                        <td>: <?= e($siswa['no_hp'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">Nama Orang Tua</th>
                        <td>: <?= e($siswa['nama_ortu'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th class="text-muted">No. HP Orang Tua</th>
                        <td>: <?= e($siswa['no_hp_ortu'] ?? '-') ?></td>
                    </tr>
                    <tr><th class="text-muted">Ayah</th><td>: <?= e($siswa['nama_ayah'] ?? '-') ?><?= !empty($siswa['pekerjaan_ayah']) ? ' — ' . e($siswa['pekerjaan_ayah']) : '' ?></td></tr>
                    <tr><th class="text-muted">Ibu</th><td>: <?= e($siswa['nama_ibu'] ?? '-') ?><?= !empty($siswa['pekerjaan_ibu']) ? ' — ' . e($siswa['pekerjaan_ibu']) : '' ?></td></tr>
                    <tr><th class="text-muted">Wali</th><td>: <?= e($siswa['nama_wali'] ?? '-') ?><?= !empty($siswa['pekerjaan_wali']) ? ' — ' . e($siswa['pekerjaan_wali']) : '' ?></td></tr>
                    <tr><th class="text-muted">Alamat Lengkap</th><td>: <?= e(implode(', ', array_filter([$siswa['alamat'] ?? '', !empty($siswa['rt']) ? 'RT '.$siswa['rt'] : '', !empty($siswa['rw']) ? 'RW '.$siswa['rw'] : '', $siswa['desa_kelurahan'] ?? '', $siswa['kecamatan'] ?? '', $siswa['kabupaten_kota'] ?? '', $siswa['provinsi'] ?? '', $siswa['kode_pos'] ?? '']))) ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Daftar Nilai -->
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-pencil-square me-2"></i>Daftar Nilai
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Jabatan</th>
                                <th class="text-center">Tugas</th>
                                <th class="text-center">UTS</th>
                                <th class="text-center">UAS</th>
                                <th class="text-center">Akhir</th>
                                <th class="text-center">Predikat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; while ($n = $nilai->fetch_assoc()): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= e($n['nama_jabatan']) ?></td>
                                <td class="text-center"><?= $n['tugas'] ?></td>
                                <td class="text-center"><?= $n['uts'] ?></td>
                                <td class="text-center"><?= $n['uas'] ?></td>
                                <td class="text-center fw-bold"><?= $n['nilai_akhir'] ?></td>
                                <td class="text-center">
                                    <?php
                                    $predikat = hitung_predikat($n['nilai_akhir']);
                                    ?>
                                    <span class="badge bg-<?= warna_predikat($predikat) ?>">
                                        <?= $predikat ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if ($nilai->num_rows === 0): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">Belum ada data nilai</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Ringkasan Kesiswaan -->
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-shield-check me-2"></i>Ringkasan Kesiswaan
            </div>
            <div class="card-body">
                <div class="row g-3 text-center">
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#fef2f2;">
                            <div class="fs-4 fw-bold" style="color:#dc2626;"><?= $ks_summary['pel'] ?></div>
                            <small class="text-muted">Poin Pelanggaran</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#f0fdf4;">
                            <div class="fs-4 fw-bold" style="color:#16a34a;"><?= $ks_summary['pnh'] ?></div>
                            <small class="text-muted">Poin Penghargaan</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#eff6ff;">
                            <div class="fs-4 fw-bold" style="color:#2563eb;"><?= $ks_skor ?></div>
                            <small class="text-muted">Skor Kedisiplinan</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#fff7ed;">
                            <div class="fs-4 fw-bold" style="color:#ea580c;"><?= $ks_summary['sp'] ?></div>
                            <small class="text-muted">Surat Peringatan</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#fdf2f8;">
                            <div class="fs-4 fw-bold" style="color:#db2777;"><?= $ks_summary['prestasi'] ?></div>
                            <small class="text-muted">Prestasi</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="p-2 rounded" style="background:#f5f3ff;">
                            <div class="fs-4 fw-bold" style="color:#7c3aed;"><?= $ks_summary['insiden'] ?></div>
                            <small class="text-muted">Insiden</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Poin Kedisiplinan -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-list-check me-2"></i>Riwayat Poin</span>
                <span class="badge bg-secondary"><?= $ks_poin ? $ks_poin->num_rows : 0 ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Deskripsi</th><th class="text-center">Poin</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_poin || $ks_poin->num_rows === 0): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada data poin</td></tr>
                            <?php else: while ($r = $ks_poin->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><span class="badge bg-<?= $r['jenis'] == 'penghargaan' ? 'success' : 'danger' ?>"><?= e($r['jenis']) ?></span></td>
                                    <td><?= e($r['deskripsi']) ?></td>
                                    <td class="text-center fw-bold"><?= intval($r['poin']) ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Surat Peringatan -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-envelope-exclamation me-2"></i>Riwayat Surat Peringatan</span>
                <span class="badge bg-secondary"><?= $ks_sp ? $ks_sp->num_rows : 0 ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Level</th><th>Alasan</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_sp || $ks_sp->num_rows === 0): ?>
                                <tr><td colspan="3" class="text-center text-muted py-3">Belum ada surat peringatan</td></tr>
                            <?php else: while ($r = $ks_sp->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><span class="badge bg-danger"><?= e($r['level']) ?></span></td>
                                    <td><?= e($r['alasan']) ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Insiden -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-exclamation-triangle me-2"></i>Insiden</span>
                <span class="badge bg-secondary"><?= $ks_insiden ? $ks_insiden->num_rows : 0 ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Deskripsi</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_insiden || $ks_insiden->num_rows === 0): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada insiden</td></tr>
                            <?php else: while ($r = $ks_insiden->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><span class="badge bg-<?= $r['jenis'] == 'cedera' ? 'danger' : ($r['jenis'] == 'konflik' ? 'warning' : 'secondary') ?>"><?= e($r['jenis']) ?></span></td>
                                    <td><?= e($r['deskripsi']) ?></td>
                                    <td><span class="badge bg-<?= $r['status'] == 'selesai' ? 'success' : ($r['status'] == 'ditangani' ? 'info' : 'danger') ?>"><?= e($r['status']) ?></span></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Prestasi -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-trophy me-2"></i>Prestasi</span>
                <span class="badge bg-secondary"><?= $ks_prestasi ? $ks_prestasi->num_rows : 0 ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Prestasi</th><th>Tingkat</th><th>Peringkat</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_prestasi || $ks_prestasi->num_rows === 0): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada prestasi</td></tr>
                            <?php else: while ($r = $ks_prestasi->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><?= e($r['nama_prestasi']) ?></td>
                                    <td><span class="badge bg-<?= $r['tingkat'] == 'nasional' ? 'danger' : ($r['tingkat'] == 'provinsi' ? 'warning' : 'info') ?>"><?= e($r['tingkat']) ?></span></td>
                                    <td><?= e($r['peringkat'] ?: '-') ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Mutaba'ah -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-book-half me-2"></i>Mutaba'ah Yaumiyah</span>
                <span class="badge bg-secondary"><?= $ks_summary['mutabaah'] ?> hari</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th class="text-center">Shalat</th><th class="text-center">Tilawah</th><th class="text-center">Puasa</th><th>Catatan</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_mutabaah || $ks_mutabaah->num_rows === 0): ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada data mutaba'ah</td></tr>
                            <?php else: while ($r = $ks_mutabaah->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td class="text-center"><span class="badge bg-<?= $r['shalat'] ? 'success' : 'secondary' ?>"><?= $r['shalat'] ? 'Ya' : 'Tidak' ?></span></td>
                                    <td class="text-center"><span class="badge bg-<?= $r['tilawah'] ? 'success' : 'secondary' ?>"><?= $r['tilawah'] ? 'Ya' : 'Tidak' ?></span></td>
                                    <td class="text-center"><span class="badge bg-<?= $r['puasa_sunnah'] ? 'success' : 'secondary' ?>"><?= $r['puasa_sunnah'] ? 'Ya' : 'Tidak' ?></span></td>
                                    <td><?= e($r['catatan'] ?? '-') ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- BPM / Mentoring -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-people me-2"></i>BPM / Mentoring</span>
                <span class="badge bg-secondary"><?= $ks_summary['bpm'] ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Pembina</th><th>Topik</th><th>Catatan</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_bpm || $ks_bpm->num_rows === 0): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada data BPM</td></tr>
                            <?php else: while ($r = $ks_bpm->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><?= e($r['pembina'] ?: '-') ?></td>
                                    <td><?= e($r['topik']) ?></td>
                                    <td><?= e($r['catatan'] ?? '-') ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Mutasi / Kelulusan -->
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-arrow-left-right me-2"></i>Riwayat Mutasi / Kelulusan</span>
                <span class="badge bg-secondary"><?= $ks_mutasi ? $ks_mutasi->num_rows : 0 ?> data</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Keterangan</th></tr></thead>
                        <tbody>
                            <?php if (!$ks_mutasi || $ks_mutasi->num_rows === 0): ?>
                                <tr><td colspan="3" class="text-center text-muted py-3">Tidak ada riwayat mutasi</td></tr>
                            <?php else: while ($r = $ks_mutasi->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['tanggal'])) ?></td>
                                    <td><span class="badge bg-<?= $r['jenis'] == 'lulus' ? 'success' : ($r['jenis'] == 'masuk' ? 'primary' : 'warning') ?>"><?= e($r['jenis']) ?></span></td>
                                    <td><?= e($r['keterangan'] ?? '-') ?></td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
