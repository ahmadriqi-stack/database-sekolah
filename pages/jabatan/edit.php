<?php
$page_title = 'Ubah Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/jabatan/index.php'));

$kelas_param = intval($_GET['kelas'] ?? 0);
if (!in_array($kelas_param, [0, 7, 8, 9, 89])) $kelas_param = 0;
$tab_param = $_GET['tab'] ?? '';
if (!in_array($tab_param, ['semua', 'bidang_studi', 'mulok'])) $tab_param = '';

$stmt = $conn->prepare("SELECT * FROM jabatan WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    set_flash('danger', 'Data mata pelajaran tidak ditemukan!');
    redirect(base_url('/pages/jabatan/index.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $kode = mb_substr(trim($_POST['kode'] ?? ''), 0, 20);
    $nama = mb_substr(trim($_POST['nama_jabatan'] ?? ''), 0, 100);
    $keterangan = mb_substr(trim($_POST['keterangan'] ?? ''), 0, 255);
    $jenis = in_array($_POST['jenis'] ?? '', ['bidang_studi', 'mulok']) ? $_POST['jenis'] : 'bidang_studi';
    $tingkat = intval($_POST['tingkat'] ?? 0);
    if (!in_array($tingkat, [0, 7, 8, 9, 89])) $tingkat = 0;

    if (empty($kode) || empty($nama)) {
        $error = 'Kode dan Nama Mata Pelajaran harus diisi!';
    } else {
        // Cek duplikat kode (kecuali dirinya sendiri)
        $chk = $conn->prepare("SELECT id FROM jabatan WHERE kode=? AND id!=?");
        $chk->bind_param("si", $kode, $id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = 'Kode "' . $kode . '" sudah digunakan oleh mata pelajaran lain!';
            $chk->close();
        } else {
            $chk->close();
            $stmt = $conn->prepare("UPDATE jabatan SET kode=?, nama_jabatan=?, keterangan=?, jenis=?, tingkat=? WHERE id=?");
            $stmt->bind_param("ssssii", $kode, $nama, $keterangan, $jenis, $tingkat, $id);

            if ($stmt->execute()) {
                set_flash('success', 'Data mata pelajaran berhasil diperbarui!');
                $redir = '/pages/jabatan/index.php';
                $params = [];
                if ($tingkat > 0) {
                    $params['kelas'] = $tingkat;
                } elseif ($kelas_param > 0) {
                    $params['kelas'] = $kelas_param;
                }
                if ($jenis) $params['tab'] = $jenis;
                if (!empty($params)) $redir .= '?' . http_build_query($params);
                redirect(base_url($redir));
            } else {
                error_log("Jabatan edit error: " . $conn->error);
                $error = 'Gagal menyimpan data. Silakan coba lagi.';
            }
            $stmt->close();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/jabatan/index.php') ?>">Mata Pelajaran</a></li>
        <li class="breadcrumb-item active">Ubah Mata Pelajaran</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-book me-2"></i>Ubah Mata Pelajaran</h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Kode <span class="text-danger">*</span></label>
                    <input type="text" name="kode" class="form-control" required value="<?= e($row['kode']) ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                    <input type="text" name="nama_jabatan" class="form-control" required value="<?= e($row['nama_jabatan']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jenis <span class="text-danger">*</span></label>
                    <select name="jenis" class="form-select" required id="jenisSelect">
                        <option value="bidang_studi" <?= ($row['jenis'] ?? 'bidang_studi') === 'bidang_studi' ? 'selected' : '' ?>>📖 Bidang Studi</option>
                        <option value="mulok" <?= ($row['jenis'] ?? '') === 'mulok' ? 'selected' : '' ?>>⭐ Muatan Lokal</option>
                    </select>
                </div>
                <div class="col-md-4" id="tingkatGroup">
                    <label class="form-label">Kelas</label>
                    <select name="tingkat" class="form-select" id="tingkatSelect">
                        <option value="0" <?= ($row['tingkat'] ?? 0) == 0 ? 'selected' : '' ?>>Semua Kelas (7, 8, 9)</option>
                        <option value="7" <?= ($row['tingkat'] ?? 0) == 7 ? 'selected' : '' ?>>Khusus Kelas 7</option>
                        <option value="8" <?= ($row['tingkat'] ?? 0) == 8 ? 'selected' : '' ?>>Khusus Kelas 8</option>
                        <option value="9" <?= ($row['tingkat'] ?? 0) == 9 ? 'selected' : '' ?>>Khusus Kelas 9</option>
                        <option value="89" <?= ($row['tingkat'] ?? 0) == 89 ? 'selected' : '' ?>>Kelas 8 & 9</option>
                    </select>
                    <small class="text-muted">Pilih kelas khusus atau semua kelas</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="2"><?= e($row['keterangan'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <hr>
                    <?php
                    $back_params = [];
                    if ($kelas_param > 0) $back_params['kelas'] = $kelas_param;
                    if ($tab_param) $back_params['tab'] = $tab_param;
                    $back_url = base_url('/pages/jabatan/index.php' . (!empty($back_params) ? '?' . http_build_query($back_params) : ''));
                    ?>
                    <a href="<?= $back_url ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
