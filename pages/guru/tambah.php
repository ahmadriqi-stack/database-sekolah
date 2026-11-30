<?php
$page_title = 'Tambah Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nip = mb_substr(trim($_POST['nip'] ?? ''), 0, 30);
    $nama = mb_substr(trim($_POST['nama_lengkap'] ?? ''), 0, 100);
    $jk = $_POST['jenis_kelamin'] ?? '';
    $tempat = mb_substr(trim($_POST['tempat_lahir'] ?? ''), 0, 50);
    $tanggal = $_POST['tanggal_lahir'] ?? '';
    $agama = $_POST['agama'] ?? 'Islam';
    $alamat = trim($_POST['alamat'] ?? '');
    $no_hp = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp'] ?? '')), 0, 20);
    $email = mb_substr(trim($_POST['email'] ?? ''), 0, 100);
    $mata_kuliah = mb_substr(trim($_POST['mata_kuliah'] ?? ''), 0, 100);
    $bidang = mb_substr(trim($_POST['bidang_studi'] ?? ''), 0, 100);
    $pendidikan = mb_substr(trim($_POST['pendidikan'] ?? ''), 0, 100);
    $status_kawin = $_POST['status_kawin'] ?? '';
    $nama_pasangan = mb_substr(trim($_POST['nama_istri_suami'] ?? ''), 0, 100);
    $jml_anak = intval($_POST['jumlah_anak'] ?? 0);
    $nama_ayah = mb_substr(trim($_POST['nama_ayah'] ?? ''), 0, 100);
    $nama_ibu = mb_substr(trim($_POST['nama_ibu'] ?? ''), 0, 100);
    $no_rek = mb_substr(trim($_POST['no_rekening'] ?? ''), 0, 50);
    $nama_bank = mb_substr(trim($_POST['nama_bank'] ?? ''), 0, 50);
    $status = $_POST['status'] ?? 'aktif';

    // Upload foto dengan validasi keamanan
    $foto_path = null;
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));

        // Reject double extensions (e.g. file.php.jpg)
        $nameParts = explode('.', $_FILES['foto']['name']);
        $hasDoubleExt = count($nameParts) > 2 && in_array(strtolower($nameParts[count($nameParts) - 2]), ['php', 'phtml', 'php5', 'pht', 'cgi', 'pl', 'py']);

        // Validasi MIME type menggunakan finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $_FILES['foto']['tmp_name']);
        finfo_close($finfo);

        // Validasi ekstensi, MIME type, ukuran, dan double extension
        if ($hasDoubleExt) {
            // Skip upload silently — file tidak disimpan
        } elseif (in_array($ext, $allowedExts) && in_array($mime, $allowedMime) && $_FILES['foto']['size'] <= 2048000) {
            $uploadDir = __DIR__ . '/../../uploads/guru';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            // Gunakan nama file acak yang sulit ditebak
            $filename = bin2hex(random_bytes(16)) . '.' . $ext;
            $targetPath = $uploadDir . '/' . $filename;

            if (move_uploaded_file($_FILES['foto']['tmp_name'], $targetPath)) {
                $foto_path = 'uploads/guru/' . $filename;
            }
        }
    }

    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid!';
    } elseif (empty($nama) || empty($jk)) {
        $error = 'Nama lengkap dan jenis kelamin harus diisi!';
    } else {
        $stmt = $conn->prepare("INSERT INTO guru (nip, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, alamat, no_hp, email, mata_kuliah, bidang_studi, pendidikan, status_kawin, nama_istri_suami, jumlah_anak, nama_ayah, nama_ibu, no_rekening, nama_bank, foto, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssssssssssssssis", $nip, $nama, $jk, $tempat, $tanggal, $agama, $alamat, $no_hp, $email, $mata_kuliah, $bidang, $pendidikan, $status_kawin, $nama_pasangan, $jml_anak, $nama_ayah, $nama_ibu, $no_rek, $nama_bank, $foto_path, $status);
        if ($stmt->execute()) {
            set_flash('success', 'Data guru berhasil ditambahkan!');
            redirect(base_url('/pages/guru/index.php'));
        } else {
            error_log("Gagal menyimpan data guru: " . $conn->error);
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
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Tambah Guru</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-person-plus me-2"></i>Tambah Guru</h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="row g-3">

                <!-- Foto -->
                <div class="col-md-2">
                    <label class="form-label fw-bold">Foto</label>
                    <div class="text-center mb-2">
                        <div class="border rounded d-flex align-items-center justify-content-center"
                             id="fotoPreview" style="width:100px; height:120px; margin:0 auto; background:#f8f9fa;">
                            <i class="bi bi-person text-muted" style="font-size:3rem;"></i>
                        </div>
                    </div>
                    <input type="file" name="foto" class="form-control form-control-sm" accept="image/*"
                           id="fotoInput">
                </div>

                <div class="col-md-10">
                    <!-- Identitas -->
                    <h6 class="fw-bold text-primary"><i class="bi bi-person-badge me-1"></i> Identitas</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">NIY <small class="text-muted">(NIP/NUPTK)</small></label>
                            <input type="text" name="nip" class="form-control" value="<?= e($_POST['nip'] ?? '') ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="nama_lengkap" class="form-control" required value="<?= e($_POST['nama_lengkap'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                            <select name="jenis_kelamin" class="form-select" required>
                                <option value="">-- Pilih --</option>
                                <option value="L" <?= ($_POST['jenis_kelamin'] ?? '') == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= ($_POST['jenis_kelamin'] ?? '') == 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tempat Lahir</label>
                            <input type="text" name="tempat_lahir" class="form-control" value="<?= e($_POST['tempat_lahir'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" class="form-control" value="<?= e($_POST['tanggal_lahir'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Agama</label>
                            <select name="agama" class="form-select">
                                <?php foreach (['Islam','Kristen','Katolik','Hindu','Buddha','Konghucu'] as $ag): ?>
                                    <option value="<?= $ag ?>"><?= $ag ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pendidikan</label>
                            <input type="text" name="pendidikan" class="form-control" placeholder="S1 PAI" value="<?= e($_POST['pendidikan'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Kontak -->
                    <h6 class="fw-bold text-primary mt-3"><i class="bi bi-telephone me-1"></i> Kontak</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Alamat</label>
                            <textarea name="alamat" class="form-control" rows="2"><?= e($_POST['alamat'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">No. HP</label>
                            <input type="text" name="no_hp" class="form-control" value="<?= e($_POST['no_hp'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Keahlian -->
                    <h6 class="fw-bold text-primary mt-3"><i class="bi bi-book me-1"></i> Keahlian</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Mata Pelajaran</label>
                            <input type="text" name="mata_kuliah" class="form-control" value="<?= e($_POST['mata_kuliah'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Bidang Studi</label>
                            <input type="text" name="bidang_studi" class="form-control" value="<?= e($_POST['bidang_studi'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Keluarga -->
                    <h6 class="fw-bold text-primary mt-3"><i class="bi bi-heart me-1"></i> Keluarga</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Status Kawin</label>
                            <select name="status_kawin" class="form-select">
                                <option value="">-- Pilih --</option>
                                <option value="Belum Kawin" <?= ($_POST['status_kawin'] ?? '') == 'Belum Kawin' ? 'selected' : '' ?>>Belum Kawin</option>
                                <option value="Kawin" <?= ($_POST['status_kawin'] ?? '') == 'Kawin' ? 'selected' : '' ?>>Kawin</option>
                                <option value="Cerai" <?= ($_POST['status_kawin'] ?? '') == 'Cerai' ? 'selected' : '' ?>>Cerai</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nama Suami/Istri</label>
                            <input type="text" name="nama_istri_suami" class="form-control" value="<?= e($_POST['nama_istri_suami'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Jml Anak</label>
                            <input type="number" name="jumlah_anak" class="form-control" min="0" value="<?= e($_POST['jumlah_anak'] ?? 0) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nama Ayah</label>
                            <input type="text" name="nama_ayah" class="form-control" value="<?= e($_POST['nama_ayah'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nama Ibu</label>
                            <input type="text" name="nama_ibu" class="form-control" value="<?= e($_POST['nama_ibu'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Rekening -->
                    <h6 class="fw-bold text-primary mt-3"><i class="bi bi-bank me-1"></i> Rekening</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Bank</label>
                            <input type="text" name="nama_bank" class="form-control" placeholder="BCA / BRI / Mandiri" value="<?= e($_POST['nama_bank'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">No. Rekening</label>
                            <input type="text" name="no_rekening" class="form-control" value="<?= e($_POST['no_rekening'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="col-12 mt-3">
                    <hr>
                    <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('fotoInput')?.addEventListener('change', function(e) {
    if (e.target.files && e.target.files[0]) {
        var url = URL.createObjectURL(e.target.files[0]);
        document.getElementById('fotoPreview').innerHTML =
            '<img src="' + url + '" class="rounded" style="max-height:120px;max-width:100px;object-fit:cover;">';
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
