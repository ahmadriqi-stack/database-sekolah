<?php
$page_title = 'Set Wali Kelas';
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
    $wali_id = $_POST['wali_kelas_id'] ?: null;
    $stmt = $conn->prepare("UPDATE rombel SET wali_kelas_id=? WHERE id=?");
    $stmt->bind_param("ii", $wali_id, $id);
    if ($stmt->execute()) {
        set_flash('success', 'Wali kelas berhasil diupdate!');
    } else {
        set_flash('danger', 'Gagal update!');
    }
    $stmt->close();
    redirect(base_url('/pages/rombel/index.php'));
}

$gurus = $conn->query("SELECT id, nama_lengkap FROM guru WHERE status='aktif' ORDER BY nama_lengkap");
require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/rombel/index.php') ?>">Rombel</a></li>
        <li class="breadcrumb-item active">Set Wali Kelas</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-person-badge me-2"></i>Set Wali Kelas: <?= e($rombel['nama_kelas']) ?></h4></div>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 500px;">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Pilih Wali Kelas</label>
                <select name="wali_kelas_id" class="form-select">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php while ($g = $gurus->fetch_assoc()): ?>
                        <option value="<?= $g['id'] ?>" <?= $rombel['wali_kelas_id'] == $g['id'] ? 'selected' : '' ?>>
                            <?= e($g['nama_lengkap']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <hr>
            <a href="<?= base_url('/pages/rombel/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
