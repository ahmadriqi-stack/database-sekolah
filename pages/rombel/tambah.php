<?php
$page_title = 'Tambah Rombel';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama_kelas'] ?? ''), 0, 50);
    $tingkat = intval($_POST['tingkat'] ?? 0);
    $ta_id = $_POST['tahun_ajaran_id'] ?: null;

    if (empty($nama) || $tingkat < 1) {
        $error = 'Nama kelas dan tingkat harus diisi!';
    } else {
        $check = $conn->prepare("SELECT id FROM rombel WHERE nama_kelas = ?");
        $check->bind_param("s", $nama);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            set_flash('danger', 'Nama kelas sudah ada!');
            redirect(base_url('/pages/rombel/tambah.php'));
        }
        $check->close();

        $stmt = $conn->prepare("INSERT INTO rombel (nama_kelas, tingkat, tahun_ajaran_id) VALUES (?, ?, ?)");
        $stmt->bind_param("sii", $nama, $tingkat, $ta_id);
        if ($stmt->execute()) {
            set_flash('success', 'Rombel berhasil ditambahkan!');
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
        <li class="breadcrumb-item active">Tambah</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-plus-circle me-2"></i>Tambah Rombel</h4></div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 500px;">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Nama Kelas <span class="text-danger">*</span></label>
                <input type="text" name="nama_kelas" class="form-control" required placeholder="Contoh: VII-A" value="<?= e($_POST['nama_kelas'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Tingkat <span class="text-danger">*</span></label>
                <select name="tingkat" class="form-select" required>
                    <option value="">-- Pilih --</option>
                    <option value="7">VII (7)</option>
                    <option value="8">VIII (8)</option>
                    <option value="9">IX (9)</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Tahun Ajaran</label>
                <select name="tahun_ajaran_id" class="form-select">
                    <option value="">-- Pilih --</option>
                    <?php while ($ta = $tas->fetch_assoc()): ?>
                        <option value="<?= $ta['id'] ?>"><?= e($ta['nama']) ?> - <?= e($ta['semester']) ?></option>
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
