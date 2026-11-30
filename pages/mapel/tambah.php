<?php
$page_title = 'Tambah Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $kode = mb_substr(trim($_POST['kode'] ?? ''), 0, 20);
    $nama = mb_substr(trim($_POST['nama_mapel'] ?? ''), 0, 100);
    $jam = intval($_POST['jam_pelajaran'] ?? 0);

    if (empty($kode) || empty($nama)) {
        $error = 'Kode dan nama mata pelajaran harus diisi!';
    } else {
        $check = $conn->prepare("SELECT id FROM mapel WHERE kode = ?");
        $check->bind_param("s", $kode);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            set_flash('danger', 'Kode mata pelajaran sudah ada!');
            redirect(base_url('/pages/mapel/tambah.php'));
        }
        $check->close();

        $stmt = $conn->prepare("INSERT INTO mapel (kode, nama_mapel, jam_pelajaran) VALUES (?, ?, ?)");
        $stmt->bind_param("ssi", $kode, $nama, $jam);
        if ($stmt->execute()) {
            set_flash('success', 'Mata pelajaran berhasil ditambahkan!');
            redirect(base_url('/pages/mapel/index.php'));
        } else {
            error_log("DB Error: " . ($conn->error ?? $stmt->error ?? 'unknown'));
            set_flash('danger', 'Terjadi kesalahan database. Silakan coba lagi.');
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/mapel/index.php') ?>">Mata Pelajaran</a></li>
        <li class="breadcrumb-item active">Tambah</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-plus-circle me-2"></i>Tambah Mata Pelajaran</h4></div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 500px;">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Kode Mapel <span class="text-danger">*</span></label>
                <input type="text" name="kode" class="form-control" required placeholder="Contoh: MTK" value="<?= e($_POST['kode'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                <input type="text" name="nama_mapel" class="form-control" required placeholder="Contoh: Matematika" value="<?= e($_POST['nama_mapel'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Jam Pelajaran</label>
                <input type="number" name="jam_pelajaran" class="form-control" min="0" value="<?= e($_POST['jam_pelajaran'] ?? '0') ?>">
            </div>
            <hr>
            <a href="<?= base_url('/pages/mapel/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
