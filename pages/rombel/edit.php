<?php
$page_title = 'Edit Rombel';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/rombel/index.php'));

$stmt_r = $conn->prepare("SELECT * FROM rombel WHERE id=?");
$stmt_r->bind_param("i", $id);
$stmt_r->execute();
$rombel = $stmt_r->get_result()->fetch_assoc();
$stmt_r->close();
if (!$rombel) { set_flash('danger', 'Data tidak ditemukan!'); redirect(base_url('/pages/rombel/index.php')); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama_kelas'] ?? ''), 0, 50);
    $tingkat = intval($_POST['tingkat'] ?? 0);
    $ta_id = $_POST['tahun_ajaran_id'] ?: null;

    if (empty($nama) || $tingkat < 1) {
        $error = 'Nama kelas dan tingkat harus diisi!';
    } else {
        $stmt = $conn->prepare("UPDATE rombel SET nama_kelas=?, tingkat=?, tahun_ajaran_id=? WHERE id=?");
        $stmt->bind_param("siii", $nama, $tingkat, $ta_id, $id);
        if ($stmt->execute()) {
            set_flash('success', 'Rombel berhasil diupdate!');
            redirect(base_url('/pages/rombel/index.php'));
        } else {
            error_log("DB Error: " . ($conn->error ?? $stmt->error ?? 'unknown'));
            set_flash('danger', 'Terjadi kesalahan database. Silakan coba lagi.');
        }
        $stmt->close();
    }
}

$tas = $conn->query("SELECT id, nama, semester FROM tahun_ajaran ORDER BY is_aktif DESC, nama DESC");
require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/rombel/index.php') ?>">Rombel</a></li>
        <li class="breadcrumb-item active">Ubah</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-pencil me-2"></i>Edit Rombel: <?= e($rombel['nama_kelas']) ?></h4></div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 500px;">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Nama Kelas <span class="text-danger">*</span></label>
                <input type="text" name="nama_kelas" class="form-control" required value="<?= e($rombel['nama_kelas']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Tingkat <span class="text-danger">*</span></label>
                <select name="tingkat" class="form-select" required>
                    <option value="7" <?= $rombel['tingkat']==7 ? 'selected' : '' ?>>VII (7)</option>
                    <option value="8" <?= $rombel['tingkat']==8 ? 'selected' : '' ?>>VIII (8)</option>
                    <option value="9" <?= $rombel['tingkat']==9 ? 'selected' : '' ?>>IX (9)</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Tahun Ajaran</label>
                <select name="tahun_ajaran_id" class="form-select">
                    <option value="">-- Pilih --</option>
                    <?php while ($ta = $tas->fetch_assoc()): ?>
                        <option value="<?= $ta['id'] ?>" <?= $rombel['tahun_ajaran_id']==$ta['id'] ? 'selected' : '' ?>><?= e($ta['nama']) ?> - <?= e($ta['semester']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <hr>
            <a href="<?= base_url('/pages/rombel/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Update</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
