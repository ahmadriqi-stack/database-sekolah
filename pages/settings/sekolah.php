<?php
$page_title = 'Pengaturan Data Sekolah';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama_sekolah'] ?? ''), 0, 100);
    $npsn = mb_substr(trim($_POST['npsn'] ?? ''), 0, 20);
    $alamat = mb_substr(trim($_POST['alamat'] ?? ''), 0, 255);
    $kota = mb_substr(trim($_POST['kota'] ?? ''), 0, 50);
    $provinsi = mb_substr(trim($_POST['provinsi'] ?? ''), 0, 50);
    $kode_pos = mb_substr(trim($_POST['kode_pos'] ?? ''), 0, 10);
    $telepon = mb_substr(trim($_POST['telepon'] ?? ''), 0, 20);
    $email = mb_substr(trim($_POST['email'] ?? ''), 0, 100);
    $website = mb_substr(trim($_POST['website'] ?? ''), 0, 100);
    $kepsek = mb_substr(trim($_POST['kepala_sekolah'] ?? ''), 0, 100);
    $nip_kepsek = mb_substr(trim($_POST['nip_kepsek'] ?? ''), 0, 30);

    // Handle upload logo
    $logo_path = $sekolah['logo'] ?? null;
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['logo']['tmp_name']);

        if (in_array($ext, $allowed) && in_array($mimeType, $allowedMime) && $_FILES['logo']['size'] <= 2048000) {
            $baseName = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_FILENAME));
            if (substr_count($baseName, '.') > 0) {
                set_flash('danger', 'Nama file tidak valid (double extension).');
                redirect(base_url('/pages/settings/sekolah.php'));
            }
            $uploadDir = __DIR__ . '/../../uploads/logo';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $filename = 'logo_' . bin2hex(random_bytes(16)) . '.' . $ext;
            $target = $uploadDir . '/' . $filename;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $target)) {
                // Hapus logo lama (path containment)
                if ($logo_path) {
                    $base = realpath(__DIR__ . '/../../uploads/logo');
                    $old = realpath(__DIR__ . '/../../' . $logo_path);
                    if ($base && $old && strpos($old, $base) === 0 && is_file($old)) {
                        unlink($old);
                    }
                }
                $logo_path = 'uploads/logo/' . $filename;
            }
        }
    }

    // Hapus logo
    if (isset($_POST['hapus_logo']) && $logo_path) {
        $base = realpath(__DIR__ . '/../../uploads/logo');
        $old = realpath(__DIR__ . '/../../' . $logo_path);
        if ($base && $old && strpos($old, $base) === 0 && is_file($old)) {
            unlink($old);
        }
        $logo_path = null;
    }

    // Validasi input
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Format email tidak valid!');
        redirect(base_url('/pages/settings/sekolah.php'));
    }

    if ($sekolah) {
        $stmt = $conn->prepare("UPDATE sekolah SET logo=?, nama_sekolah=?, npsn=?, alamat=?, kota=?, provinsi=?, kode_pos=?, telepon=?, email=?, website=?, kepala_sekolah=?, nip_kepsek=? WHERE id=?");
        $stmt->bind_param("ssssssssssssi", $logo_path, $nama, $npsn, $alamat, $kota, $provinsi, $kode_pos, $telepon, $email, $website, $kepsek, $nip_kepsek, $sekolah['id']);
    } else {
        $stmt = $conn->prepare("INSERT INTO sekolah (logo, nama_sekolah, npsn, alamat, kota, provinsi, kode_pos, telepon, email, website, kepala_sekolah, nip_kepsek) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssssssss", $logo_path, $nama, $npsn, $alamat, $kota, $provinsi, $kode_pos, $telepon, $email, $website, $kepsek, $nip_kepsek);
    }

    if ($stmt->execute()) {
        // Invalidate session cache untuk logo & nama sekolah
        unset($_SESSION['_nav_logo_cache'], $_SESSION['_sidebar_cache']);
        set_flash('success', 'Data sekolah berhasil disimpan!');
    } else {
        error_log("Sekolah save error: " . $conn->error);
        set_flash('danger', 'Gagal menyimpan data. Silakan coba lagi.');
    }
    $stmt->close();
    // Refresh data
    $sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Pengaturan Sekolah</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-building me-2"></i>Pengaturan Data Sekolah</h4></div>

<div class="card">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <h6 class="fw-bold text-primary"><i class="bi bi-info-circle me-1"></i> Identitas Sekolah</h6>
                    <hr>
                </div>

                <!-- Logo Sekolah -->
                <div class="col-md-3">
                    <label class="form-label fw-bold">Logo Sekolah</label>
                    <div class="text-center mb-2">
                        <?php if (!empty($sekolah['logo']) && file_exists(__DIR__ . '/../../' . $sekolah['logo'])): ?>
                            <img src="<?= base_url('/' . $sekolah['logo']) ?>?t=<?= time() ?>"
                                 alt="Logo Sekolah" class="img-fluid rounded border"
                                 style="max-height:120px; max-width:120px; object-fit:contain;">
                            <div class="mt-1">
                                <label class="form-check-label small text-danger">
                                    <input type="checkbox" name="hapus_logo" value="1" class="form-check-input">
                                    Hapus logo
                                </label>
                            </div>
                        <?php else: ?>
                            <div class="border rounded d-flex align-items-center justify-content-center"
                                 style="width:120px; height:120px; margin:0 auto; background:#f8f9fa;">
                                <i class="bi bi-building text-muted" style="font-size:3rem;"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <input type="file" name="logo" class="form-control form-control-sm"
                           accept="image/*">
                    <small class="text-muted">JPG, PNG, GIF, WebP (maks 2MB)</small>
                </div>

                <div class="col-md-9">
                    <label class="form-label">Nama Sekolah</label>
                    <input type="text" name="nama_sekolah" class="form-control" value="<?= e($sekolah['nama_sekolah'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">NPSN</label>
                    <input type="text" name="npsn" class="form-control" value="<?= e($sekolah['npsn'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Alamat</label>
                    <textarea name="alamat" class="form-control" rows="2"><?= e($sekolah['alamat'] ?? '') ?></textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Kota/Kabupaten</label>
                    <input type="text" name="kota" class="form-control" value="<?= e($sekolah['kota'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Provinsi</label>
                    <input type="text" name="provinsi" class="form-control" value="<?= e($sekolah['provinsi'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Kode Pos</label>
                    <input type="text" name="kode_pos" class="form-control" value="<?= e($sekolah['kode_pos'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Telepon</label>
                    <input type="text" name="telepon" class="form-control" value="<?= e($sekolah['telepon'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($sekolah['email'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Website</label>
                    <input type="text" name="website" class="form-control" value="<?= e($sekolah['website'] ?? '') ?>">
                </div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-person-badge me-1"></i> Kepala Sekolah</h6>
                    <hr>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Nama Kepala Sekolah</label>
                    <input type="text" name="kepala_sekolah" class="form-control" value="<?= e($sekolah['kepala_sekolah'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">NIP Kepala Sekolah</label>
                    <input type="text" name="nip_kepsek" class="form-control" value="<?= e($sekolah['nip_kepsek'] ?? '') ?>">
                </div>

                <div class="col-12 mt-3">
                    <hr>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan Perubahan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
