<?php
$page_title = 'Ubah Siswa';
require_once __DIR__ . '/../../includes/auth.php';
// Tambah/ubah data siswa: admin saja (guru hanya baca/cetak)
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/siswa/index.php'));

// Ambil data siswa
$stmt_s = $conn->prepare("SELECT * FROM siswa WHERE id=?");
$stmt_s->bind_param("i", $id);
$stmt_s->execute();
$siswa = $stmt_s->get_result()->fetch_assoc();
$stmt_s->close();
if (!$siswa) {
    set_flash('danger', 'Data siswa tidak ditemukan!');
    redirect(base_url('/pages/siswa/index.php'));
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$error = '';

// Proses form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nis = mb_substr(preg_replace('/[^0-9a-zA-Z]/', '', trim($_POST['nis'] ?? '')), 0, 30);
    $nisn = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nisn'] ?? '')), 0, 30);
    $nama = mb_substr(trim($_POST['nama_lengkap'] ?? ''), 0, 100);
    $jk = $_POST['jenis_kelamin'] ?? '';
    $tempat_lahir = mb_substr(trim($_POST['tempat_lahir'] ?? ''), 0, 50);
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $agama = $_POST['agama'] ?? 'Islam';
    $alamat = mb_substr(trim($_POST['alamat'] ?? ''), 0, 255);
    $no_hp = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp'] ?? '')), 0, 20);
    $nama_ortu = mb_substr(trim($_POST['nama_ortu'] ?? ''), 0, 100);
    $no_hp_ortu = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp_ortu'] ?? '')), 0, 20);
    $rombel_id = $_POST['rombel_id'] ?: null;
    $status = $_POST['status'] ?? 'aktif';

    if (empty($nama) || empty($jk)) {
        $error = 'Nama lengkap dan jenis kelamin harus diisi!';
    } else {
        $stmt = $conn->prepare("UPDATE siswa SET nis=?, nisn=?, nama_lengkap=?, jenis_kelamin=?, tempat_lahir=?, tanggal_lahir=?, agama=?, alamat=?, no_hp=?, nama_ortu=?, no_hp_ortu=?, rombel_id=?, status=? WHERE id=?");
        $stmt->bind_param("sssssssssssisi", $nis, $nisn, $nama, $jk, $tempat_lahir, $tanggal_lahir, $agama, $alamat, $no_hp, $nama_ortu, $no_hp_ortu, $rombel_id, $status, $id);

        if ($stmt->execute()) {
            wa_notify('EDIT_SISWA', "Siswa ID $id ('$nama') diupdate");
            set_flash('success', 'Data siswa berhasil diupdate!');
            redirect(base_url('/pages/siswa/index.php'));
        } else {
            error_log("Gagal mengupdate data siswa: " . $conn->error);
            $error = 'Gagal mengupdate data. Silakan coba lagi.';
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Ubah Siswa</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-pencil me-2"></i>Ubah Siswa: <?= e($siswa['nama_lengkap']) ?></h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <h6 class="fw-bold text-primary"><i class="bi bi-person me-1"></i> Data Diri</h6>
                    <hr>
                </div>

                <div class="col-md-3">
                    <label class="form-label">NIS</label>
                    <input type="text" name="nis" class="form-control" value="<?= e($siswa['nis']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">NISN</label>
                    <input type="text" name="nisn" class="form-control" value="<?= e($siswa['nisn']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="nama_lengkap" class="form-control" required value="<?= e($siswa['nama_lengkap']) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                    <select name="jenis_kelamin" class="form-select" required>
                        <option value="L" <?= $siswa['jenis_kelamin'] == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                        <option value="P" <?= $siswa['jenis_kelamin'] == 'P' ? 'selected' : '' ?>>Perempuan</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tempat Lahir</label>
                    <input type="text" name="tempat_lahir" class="form-control" value="<?= e($siswa['tempat_lahir']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Lahir</label>
                    <input type="date" name="tanggal_lahir" class="form-control" value="<?= e($siswa['tanggal_lahir']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Agama</label>
                    <select name="agama" class="form-select">
                        <?php foreach (['Islam','Kristen','Katolik','Hindu','Buddha','Konghucu'] as $ag): ?>
                            <option value="<?= $ag ?>" <?= $siswa['agama'] == $ag ? 'selected' : '' ?>><?= $ag ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-geo-alt me-1"></i> Alamat & Kontak</h6>
                    <hr>
                </div>

                <div class="col-12">
                    <label class="form-label">Alamat</label>
                    <textarea name="alamat" class="form-control" rows="2"><?= e($siswa['alamat']) ?></textarea>
                </div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Siswa</label>
                    <input type="text" name="no_hp" class="form-control" value="<?= e($siswa['no_hp']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Nama Orang Tua</label>
                    <input type="text" name="nama_ortu" class="form-control" value="<?= e($siswa['nama_ortu']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Orang Tua</label>
                    <input type="text" name="no_hp_ortu" class="form-control" value="<?= e($siswa['no_hp_ortu']) ?>">
                </div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-grid me-1"></i> Kelas & Status</h6>
                    <hr>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Rombel / Kelas</label>
                    <select name="rombel_id" class="form-select">
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>" <?= $siswa['rombel_id'] == $r['id'] ? 'selected' : '' ?>>
                                <?= e($r['nama_kelas']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="aktif" <?= $siswa['status'] == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="lulus" <?= $siswa['status'] == 'lulus' ? 'selected' : '' ?>>Lulus</option>
                        <option value="keluar" <?= $siswa['status'] == 'keluar' ? 'selected' : '' ?>>Keluar</option>
                    </select>
                </div>

                <div class="col-12 mt-4">
                    <hr>
                    <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i> Perbarui
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
