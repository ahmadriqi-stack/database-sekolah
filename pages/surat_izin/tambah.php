<?php
$page_title = 'Tambah Surat Izin/Sakit';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$siswa_list = $conn->query("SELECT s.id, s.nama_lengkap, s.nis, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' ORDER BY s.nama_lengkap");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $siswa_id = intval($_POST['siswa_id'] ?? 0);
    $jenis = $_POST['jenis'] ?? 'izin';
    $tgl_mulai = $_POST['tanggal_mulai'] ?? '';
    $tgl_selesai = $_POST['tanggal_selesai'] ?? null;
    $keterangan = mb_substr(trim($_POST['keterangan'] ?? ''), 0, 500);

    if (!$siswa_id || empty($tgl_mulai)) {
        $error = 'Siswa dan tanggal mulai harus diisi!';
    } else {
        $stmt = $conn->prepare("INSERT INTO surat_izin_sakit (siswa_id, jenis, tanggal_mulai, tanggal_selesai, keterangan) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $siswa_id, $jenis, $tgl_mulai, $tgl_selesai, $keterangan);
        if ($stmt->execute()) {
            set_flash('success', 'Surat izin/sakit berhasil ditambahkan!');
            redirect(base_url('/pages/surat_izin/index.php'));
        } else {
            error_log("Surat izin tambah error: " . $conn->error);
            $error = 'Gagal menyimpan data. Silakan coba lagi.';
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/surat_izin/index.php') ?>">Surat Izin/Sakit</a></li>
        <li class="breadcrumb-item active">Tambah</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-file-earmark-plus me-2"></i>Tambah Surat Izin/Sakit</h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Siswa <span class="text-danger">*</span></label>
                    <select name="siswa_id" class="form-select" required>
                        <option value="">-- Pilih Siswa --</option>
                        <?php while ($sw = $siswa_list->fetch_assoc()): ?>
                            <option value="<?= $sw['id'] ?>" <?= (($_POST['siswa_id'] ?? '') == $sw['id']) ? 'selected' : '' ?>>
                                <?= e($sw['nama_lengkap']) ?> (<?= e($sw['nis']) ?>) - <?= e($sw['nama_kelas'] ?? '-') ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jenis <span class="text-danger">*</span></label>
                    <select name="jenis" class="form-select" required>
                        <option value="izin">Izin</option>
                        <option value="sakit">Sakit</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="pending">Pending</option>
                        <option value="diterima">Diterima</option>
                        <option value="ditolak">Ditolak</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_mulai" class="form-control" required value="<?= e($_POST['tanggal_mulai'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Selesai</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= e($_POST['tanggal_selesai'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Disetujui Oleh</label>
                    <input type="text" name="disetujui_oleh" class="form-control" placeholder="Nama kepala sekolah/wali kelas" value="<?= e($_POST['disetujui_oleh'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="3" placeholder="Alasan izin/sakit..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
                </div>
                <div class="col-12 mt-3">
                    <hr>
                    <a href="<?= base_url('/pages/surat_izin/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                    <button type="submit" class="btn btn-danger"><i class="bi bi-check-circle me-1"></i> Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
