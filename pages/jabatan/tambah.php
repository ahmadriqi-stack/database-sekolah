<?php
$page_title = 'Tambah Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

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
        // Cek duplikat kode
        $chk = $conn->prepare("SELECT id FROM jabatan WHERE kode=?");
        $chk->bind_param("s", $kode);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = 'Kode "' . $kode . '" sudah digunakan! Silakan kode lain.';
            $chk->close();
        } else {
            $chk->close();
            $stmt = $conn->prepare("INSERT INTO jabatan (kode, nama_jabatan, keterangan, jenis, tingkat) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssi", $kode, $nama, $keterangan, $jenis, $tingkat);

            if ($stmt->execute()) {
                set_flash('success', 'Data mata pelajaran berhasil ditambahkan!');
                $redir = '/pages/jabatan/index.php';
                $params = [];
                if ($tingkat > 0) $params['kelas'] = $tingkat;
                if ($jenis) $params['tab'] = $jenis;
                if (!empty($params)) $redir .= '?' . http_build_query($params);
                redirect(base_url($redir));
            } else {
                error_log("DB Error: " . ($conn->error ?? $stmt->error ?? 'unknown'));
                set_flash('danger', 'Terjadi kesalahan database. Silakan coba lagi.');
            }
            $stmt->close();
        }
    }
}

// Get defaults from URL
$default_jenis = $_GET['jenis'] ?? 'bidang_studi';
if (!in_array($default_jenis, ['bidang_studi', 'mulok'])) $default_jenis = 'bidang_studi';
$default_tingkat = intval($_GET['tingkat'] ?? 0);
if (!in_array($default_tingkat, [0, 7, 8, 9, 89])) $default_tingkat = 0;

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/jabatan/index.php') ?>">Mata Pelajaran</a></li>
        <li class="breadcrumb-item active">Tambah Mata Pelajaran</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-book me-2"></i>Tambah Mata Pelajaran</h4>
</div>

<?php
$max_kode = $conn->query("SELECT MAX(CAST(kode AS UNSIGNED)) AS mx FROM jabatan")->fetch_assoc()['mx'] ?? 0;
$next_kode = str_pad($max_kode + 1, 3, '0', STR_PAD_LEFT);
?>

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
                    <input type="text" name="kode" class="form-control" required placeholder="Kode mata pelajaran" value="<?= e($_POST['kode'] ?? $next_kode) ?>">
                    <small class="text-muted">Kode berikutnya: <strong><?= e($next_kode) ?></strong></small>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                    <input type="text" name="nama_jabatan" class="form-control" required placeholder="Contoh: Matematika" value="<?= e($_POST['nama_jabatan'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jenis <span class="text-danger">*</span></label>
                    <select name="jenis" class="form-select" required id="jenisSelect">
                        <option value="bidang_studi" <?= $default_jenis === 'bidang_studi' ? 'selected' : '' ?>>📖 Bidang Studi</option>
                        <option value="mulok" <?= $default_jenis === 'mulok' ? 'selected' : '' ?>>⭐ Muatan Lokal</option>
                    </select>
                </div>
                <div class="col-md-4" id="tingkatGroup">
                    <label class="form-label">Kelas</label>
                    <select name="tingkat" class="form-select" id="tingkatSelect">
                        <option value="0" <?= $default_tingkat === 0 ? 'selected' : '' ?>>Semua Kelas (7, 8, 9)</option>
                        <option value="7" <?= $default_tingkat === 7 ? 'selected' : '' ?>>Khusus Kelas 7</option>
                        <option value="8" <?= $default_tingkat === 8 ? 'selected' : '' ?>>Khusus Kelas 8</option>
                        <option value="9" <?= $default_tingkat === 9 ? 'selected' : '' ?>>Khusus Kelas 9</option>
                        <option value="89" <?= $default_tingkat === 89 ? 'selected' : '' ?>>Kelas 8 & 9</option>
                    </select>
                    <small class="text-muted">Pilih kelas khusus atau semua kelas</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="2" placeholder="Deskripsi..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <hr>
                    <?php
                    $back_params = [];
                    if ($default_tingkat > 0) $back_params['kelas'] = $default_tingkat;
                    if ($default_jenis) $back_params['tab'] = $default_jenis;
                    $back_url = base_url('/pages/jabatan/index.php' . (!empty($back_params) ? '?' . http_build_query($back_params) : ''));
                    ?>
                    <a href="<?= $back_url ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i> Simpan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
