<?php
$page_title = 'Detail Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$is_admin = (get_user_role() === 'admin');
$my_guru_id = 0;
if (!$is_admin) {
    $stmt_u = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
    $stmt_u->bind_param("i", $_SESSION['user_id']);
    $stmt_u->execute();
    $urow = $stmt_u->get_result()->fetch_assoc();
    $stmt_u->close();
    $my_guru_id = intval($urow['referensi_id'] ?? 0);
}
$can_edit = $is_admin || (intval($_GET['id'] ?? 0) === $my_guru_id && $my_guru_id > 0);

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/guru/index.php'));

$stmt_g = $conn->prepare("SELECT * FROM guru WHERE id=?");
$stmt_g->bind_param("i", $id);
$stmt_g->execute();
$guru = $stmt_g->get_result()->fetch_assoc();
$stmt_g->close();
if (!$guru) { set_flash('danger', 'Data guru tidak ditemukan!'); redirect(base_url('/pages/guru/index.php')); }

// Mapping guru-jabatan
$stmt_m = $conn->prepare("SELECT gj.*, j.nama_jabatan, r.nama_kelas FROM guru_jabatan gj JOIN jabatan j ON gj.jabatan_id=j.id JOIN rombel r ON gj.rombel_id=r.id WHERE gj.guru_id=?");
$stmt_m->bind_param("i", $id);
$stmt_m->execute();
$mapping = $stmt_m->get_result();

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Detail</li>
    </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center">
    <h4><i class="bi bi-person-badge me-2"></i>Detail Guru</h4>
    <div class="d-flex gap-2">
        <?php if ($can_edit): ?>
        <a href="edit.php?id=<?= $guru['id'] ?>" class="btn btn-warning btn-sm"><i class="bi bi-pencil me-1"></i> Ubah</a>
        <?php endif; ?>
        <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
    </div>
</div>

<div class="row g-4">
    <!-- Foto & Identitas -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-center">
                <?php if (!empty($guru['foto']) && file_exists(__DIR__ . '/../../' . $guru['foto'])): ?>
                    <img src="<?= base_url('/' . $guru['foto']) ?>" alt="Foto"
                         class="rounded-circle mb-3" width="120" height="120" style="object-fit:cover;">
                <?php else: ?>
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                         style="width:120px; height:120px; background:linear-gradient(135deg,#16a34a,#15803d);">
                        <i class="bi bi-person-fill text-white" style="font-size:3rem;"></i>
                    </div>
                <?php endif; ?>
                <h5 class="fw-bold mb-0"><?= e($guru['nama_lengkap']) ?></h5>
                <span class="badge bg-<?= $guru['status'] == 'aktif' ? 'success' : 'secondary' ?> mt-1"><?= e(ucfirst($guru['status'])) ?></span>
                <p class="text-muted small mt-2 mb-0"><?= e($guru['mata_kuliah'] ?? '-') ?></p>
            </div>
        </div>
    </div>

    <!-- Data Diri -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header fw-bold"><i class="bi bi-person-badge me-2"></i>Data Diri</div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr><th width="140" class="text-muted">NIY</th><td>: <?= e($guru['nip'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Nama Lengkap</th><td>: <?= e($guru['nama_lengkap']) ?></td></tr>
                            <tr><th class="text-muted">Tempat, Tanggal Lahir</th><td>: <?= e($guru['tempat_lahir'] ?? '-') ?>, <?= format_tanggal($guru['tanggal_lahir'] ?? '') ?></td></tr>
                            <tr><th class="text-muted">Jenis Kelamin</th><td>: <?= $guru['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
                            <tr><th class="text-muted">Agama</th><td>: <?= e($guru['agama'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Pendidikan</th><td>: <?= e($guru['pendidikan'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless table-sm mb-0">
                            <tr><th width="140" class="text-muted">Jabatan</th><td>: <span class="badge bg-primary"><?= e($guru['mata_kuliah'] ?? '-') ?></span></td></tr>
                            <tr><th class="text-muted">Bidang Studi</th><td>: <?= e($guru['bidang_studi'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Status Kawin</th><td>: <?= e($guru['status_kawin'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Nama Pasangan</th><td>: <?= e($guru['nama_istri_suami'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Jml Anak</th><td>: <?= e($guru['jumlah_anak'] ?? 0) ?></td></tr>
                            <tr><th class="text-muted">Nama Ayah</th><td>: <?= e($guru['nama_ayah'] ?? '-') ?></td></tr>
                            <tr><th class="text-muted">Nama Ibu</th><td>: <?= e($guru['nama_ibu'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Kontak & Rekening -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header fw-bold"><i class="bi bi-geo-alt me-2"></i>Kontak</div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><th width="120" class="text-muted">Alamat</th><td>: <?= e($guru['alamat'] ?? '-') ?></td></tr>
                    <tr><th class="text-muted">No. HP</th><td>: <?= e($guru['no_hp'] ?? '-') ?></td></tr>
                    <tr><th class="text-muted">Email</th><td>: <?= e($guru['email'] ?? '-') ?></td></tr>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header fw-bold"><i class="bi bi-bank me-2"></i>Rekening</div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><th width="120" class="text-muted">Nama Bank</th><td>: <?= e($guru['nama_bank'] ?? '-') ?></td></tr>
                    <tr><th class="text-muted">No. Rekening</th><td>: <?= e($guru['no_rekening'] ?? '-') ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Mapping Jabatan -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-bold"><i class="bi bi-briefcase me-2"></i>Mapping Jabatan</div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>#</th><th>Jabatan</th><th>Kelas</th></tr></thead>
                    <tbody>
                        <?php $no = 1; while ($m = $mapping->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= e($m['nama_jabatan']) ?></td>
                            <td><span class="badge bg-light text-dark"><?= e($m['nama_kelas']) ?></span></td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if ($mapping->num_rows === 0): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">Belum ada mapping jabatan</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
