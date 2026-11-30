<?php
$page_title = 'Cari Data NISN';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$nisn = $_GET['nisn'] ?? '';
$result = null;

if ($nisn) {
    $stmt = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.nisn=? LIMIT 1");
    $stmt->bind_param("s", $nisn);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Cari NISN</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-search me-2"></i>Cari Data by NISN</h4>
</div>

<!-- Form Search -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-8">
                <label class="form-label fw-semibold">Masukkan NISN Siswa</label>
                <input type="text" name="nisn" class="form-control form-control-lg"
                       placeholder="Contoh: 0081234001" value="<?= e($nisn) ?>" autofocus>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary btn-lg w-100">
                    <i class="bi bi-search me-1"></i> Cari
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($nisn && $result): ?>
<!-- Hasil Ditemukan -->
<div class="card" style="border-top: 4px solid #16a34a;">
    <div class="card-header" style="background: linear-gradient(135deg, #f0fdf4, #fff);">
        <span class="fw-bold" style="color: #166534;">
            <i class="bi bi-check-circle-fill me-2"></i>Data Ditemukan
        </span>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="text-muted" style="width:160px;">NIS</td>
                        <td><strong><?= e($result['nis'] ?? '-') ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">NISN</td>
                        <td><strong class="text-primary" style="font-size:1.1rem;"><?= e($result['nisn']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Nama Lengkap</td>
                        <td><strong><?= e($result['nama_lengkap']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Jenis Kelamin</td>
                        <td><?= $result['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Kelas</td>
                        <td><span class="badge bg-primary"><?= e($result['nama_kelas'] ?? '-') ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status</td>
                        <td>
                            <?php if ($result['status'] == 'aktif'): ?>
                                <span class="badge bg-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= e(ucfirst($result['status'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="text-muted" style="width:160px;">Tempat Lahir</td>
                        <td><?= e($result['tempat_lahir'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Tanggal Lahir</td>
                        <td><?= format_tanggal($result['tanggal_lahir']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Agama</td>
                        <td><?= e($result['agama'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Alamat</td>
                        <td><?= e($result['alamat'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">No. HP</td>
                        <td><?= e($result['no_hp'] ?? '-') ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Orang Tua</td>
                        <td><?= e($result['nama_ortu'] ?? '-') ?></td>
                    </tr>
                </table>
            </div>
        </div>
        <div class="mt-3">
            <a href="<?= base_url('/pages/siswa/kartu_nisn.php?nisn=' . $result['nisn']) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-credit-card me-1"></i> 🪪 Cetak Kartu NISN
            </a>
            <a href="<?= base_url('/pages/siswa/detail.php?id=' . $result['id']) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-eye me-1"></i> Lihat Detail
            </a>
            <a href="<?= base_url('/pages/siswa/edit.php?id=' . $result['id']) ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-pencil me-1"></i> Edit Data
            </a>
        </div>
    </div>
</div>

<?php elseif ($nisn): ?>
<!-- Tidak Ditemukan -->
<div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle me-1"></i>
    Data dengan NISN <strong><?= e($nisn) ?></strong> tidak ditemukan.
    <a href="<?= base_url('/pages/siswa/index.php?search=' . urlencode($nisn)) ?>" class="alert-link">
        Cari di data siswa →
    </a>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
