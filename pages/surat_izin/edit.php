<?php
$page_title = 'Ubah Surat Izin/Sakit';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/surat_izin/index.php'));

$stmt = $conn->prepare("SELECT * FROM surat_izin_sakit WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$data) { set_flash('danger', 'Data tidak ditemukan!'); redirect(base_url('/pages/surat_izin/index.php')); }

$siswa_list = $conn->query("SELECT s.id, s.nama_lengkap, s.nis, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' ORDER BY s.nama_lengkap");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $siswa_id = intval($_POST['siswa_id'] ?? 0);
    $jenis = $_POST['jenis'] ?? 'izin';
    $tgl_mulai = $_POST['tanggal_mulai'] ?? '';
    $tgl_selesai = $_POST['tanggal_selesai'] ?? null;
    $keterangan = mb_substr(trim($_POST['keterangan'] ?? ''), 0, 500);
    $disetujui = mb_substr(trim($_POST['disetujui_oleh'] ?? ''), 0, 100);
    $status = $_POST['status'] ?? 'pending';

    if (!$siswa_id || empty($tgl_mulai)) {
        $error = 'Siswa dan tanggal mulai harus diisi!';
    } else {
        $stmt = $conn->prepare("UPDATE surat_izin_sakit SET siswa_id=?, jenis=?, tanggal_mulai=?, tanggal_selesai=?, keterangan=?, disetujui_oleh=?, status=? WHERE id=?");
        $stmt->bind_param("issssssi", $siswa_id, $jenis, $tgl_mulai, $tgl_selesai, $keterangan, $disetujui, $status, $id);
        if ($stmt->execute()) {
            set_flash('success', 'Data berhasil diupdate!');
            redirect(base_url('/pages/surat_izin/index.php'));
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
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/surat_izin/index.php') ?>">Surat Izin/Sakit</a></li>
        <li class="breadcrumb-item active">Ubah</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-pencil me-2"></i>Ubah Surat Izin/Sakit</h4>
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
                    <label class="form-label">Siswa</label>
                    <select name="siswa_id" class="form-select" required>
                        <?php while ($sw = $siswa_list->fetch_assoc()): ?>
                            <option value="<?= $sw['id'] ?>" <?= $data['siswa_id'] == $sw['id'] ? 'selected' : '' ?>>
                                <?= e($sw['nama_lengkap']) ?> (<?= e($sw['nis']) ?>) - <?= e($sw['nama_kelas'] ?? '-') ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jenis</label>
                    <select name="jenis" class="form-select">
                        <option value="izin" <?= $data['jenis'] == 'izin' ? 'selected' : '' ?>>Izin</option>
                        <option value="sakit" <?= $data['jenis'] == 'sakit' ? 'selected' : '' ?>>Sakit</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="pending" <?= $data['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="diterima" <?= $data['status'] == 'diterima' ? 'selected' : '' ?>>Diterima</option>
                        <option value="ditolak" <?= $data['status'] == 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Mulai</label>
                    <input type="date" name="tanggal_mulai" class="form-control" required value="<?= e($data['tanggal_mulai']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Selesai</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= e($data['tanggal_selesai']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Disetujui Oleh</label>
                    <input type="text" name="disetujui_oleh" class="form-control" value="<?= e($data['disetujui_oleh']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="3"><?= e($data['keterangan']) ?></textarea>
                </div>
                <div class="col-12 mt-3">
                    <hr>
                    <a href="<?= base_url('/pages/surat_izin/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Perbarui</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
