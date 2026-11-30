<?php
$page_title = 'Edit Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/mapel/index.php'));

$stmt_m = $conn->prepare("SELECT * FROM mapel WHERE id=?");
$stmt_m->bind_param("i", $id);
$stmt_m->execute();
$mapel = $stmt_m->get_result()->fetch_assoc();
$stmt_m->close();
if (!$mapel) { set_flash('danger', 'Data tidak ditemukan!'); redirect(base_url('/pages/mapel/index.php')); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $kode = mb_substr(trim($_POST['kode'] ?? ''), 0, 20);
    $nama = mb_substr(trim($_POST['nama_mapel'] ?? ''), 0, 100);
    $jam = intval($_POST['jam_pelajaran'] ?? 0);

    if (empty($kode) || empty($nama)) {
        $error = 'Kode dan nama harus diisi!';
    } else {
        $stmt = $conn->prepare("UPDATE mapel SET kode=?, nama_mapel=?, jam_pelajaran=? WHERE id=?");
        $stmt->bind_param("ssii", $kode, $nama, $jam, $id);
        if ($stmt->execute()) {
            set_flash('success', 'Mata pelajaran berhasil diupdate!');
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
        <li class="breadcrumb-item active">Ubah</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-pencil me-2"></i>Edit Mata Pelajaran</h4></div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 500px;">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Kode Mapel <span class="text-danger">*</span></label>
                <input type="text" name="kode" class="form-control" required value="<?= e($mapel['kode']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                <input type="text" name="nama_mapel" class="form-control" required value="<?= e($mapel['nama_mapel']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Jam Pelajaran</label>
                <input type="number" name="jam_pelajaran" class="form-control" min="0" value="<?= e($mapel['jam_pelajaran']) ?>">
            </div>
            <hr>
            <a href="<?= base_url('/pages/mapel/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Update</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
