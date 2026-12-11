<?php
$page_title = 'Ubah Guru';
require_once __DIR__ . '/../../includes/auth.php';
// Admin: boleh edit guru mana pun. Guru: hanya data diri sendiri.
require_guru_or_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/guru/index.php'));

$role = get_user_role();
$is_admin = ($role === 'admin');

// Guru non-admin hanya boleh edit data diri sendiri
if (!$is_admin) {
    $me_user_id = $_SESSION['user_id'] ?? 0;
    $me = $conn->prepare("SELECT id FROM guru WHERE referensi_id=? LIMIT 1");
    $me->bind_param("i", $me_user_id);
    $me->execute();
    $me_row = $me->get_result()->fetch_assoc();
    $me->close();
    if (!$me_row || $me_row['id'] !== $id) {
        set_flash('danger', 'Anda hanya boleh mengedit data guru Anda sendiri.');
        redirect(base_url('/pages/guru/index.php'));
    }
}

$stmt_g = $conn->prepare("SELECT * FROM guru WHERE id=?");
$stmt_g->bind_param("i", $id);
$stmt_g->execute();
$guru = $stmt_g->get_result()->fetch_assoc();
$stmt_g->close();
if (!$guru) { set_flash('danger', 'Data guru tidak ditemukan!'); redirect(base_url('/pages/guru/index.php')); }

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guru non-admin hanya boleh edit data diri sendiri (POST juga divalidasi)
    if (!$is_admin) {
        $me_user_id = $_SESSION['user_id'] ?? 0;
        $me = $conn->prepare("SELECT id FROM guru WHERE referensi_id=? LIMIT 1");
        $me->bind_param("i", $me_user_id);
        $me->execute();
        $me_row = $me->get_result()->fetch_assoc();
        $me->close();
        if (!$me_row || $me_row['id'] !== $id) {
            set_flash('danger', 'Anda hanya boleh mengedit data guru Anda sendiri.');
            redirect(base_url('/pages/guru/index.php'));
        }
    }

    check_csrf();

    // Sanitasi input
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
    $status = $is_admin ? ($_POST['status'] ?? 'aktif') : ($guru['status'] ?? 'aktif');

    // Validasi
    if (empty($nama)) {
        $error = 'Nama lengkap wajib diisi!';
    } elseif (empty($jk)) {
        $error = 'Jenis kelamin wajib diisi!';
    } elseif (!empty($tanggal) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $error = 'Format tanggal lahir tidak valid!';
    } else {
        // Upload foto
        $foto_path = $guru['foto'] ?? null;
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));

            // Reject double extensions (e.g. file.php.jpg)
            $nameParts = explode('.', $_FILES['foto']['name']);
            if (count($nameParts) > 2 && in_array(strtolower($nameParts[count($nameParts) - 2]), ['php', 'phtml', 'php5', 'pht', 'cgi', 'pl', 'py'])) {
                $error = 'Nama file tidak diizinkan!';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['foto']['tmp_name']);

                if (!in_array($ext, $allowedExts)) {
                    $error = 'Format file tidak didukung! Gunakan: ' . implode(', ', $allowedExts);
                } elseif (!in_array($mime, $allowedMime)) {
                    $error = 'Tipe file tidak valid!';
                } elseif ($_FILES['foto']['size'] > 2048000) {
                    $error = 'Ukuran file terlalu besar! Maksimal 2MB.';
                } else {
                    $uploadDir = __DIR__ . '/../../uploads/guru';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                    $targetPath = $uploadDir . '/' . $filename;

                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $targetPath)) {
                        if ($foto_path && file_exists(__DIR__ . '/../../' . $foto_path)) {
                            $base = realpath(__DIR__ . '/../../uploads/guru');
                            $old = realpath(__DIR__ . '/../../' . $foto_path);
                            if ($base && $old && strpos($old, $base) === 0 && is_file($old)) {
                                unlink($old);
                            }
                        }
                        $foto_path = 'uploads/guru/' . $filename;
                    $success = 'Foto berhasil diupload.';
                } else {
                    $error = 'Gagal menyimpan foto. Silakan coba lagi.';
                }
            }
        }

        // Hapus foto
        if (isset($_POST['hapus_foto']) && $foto_path && (!isset($_FILES['foto']) || $_FILES['foto']['error'] === UPLOAD_ERR_NO_FILE)) {
            $base = realpath(__DIR__ . '/../../uploads/guru');
            $old = realpath(__DIR__ . '/../../' . $foto_path);
            if ($base && $old && strpos($old, $base) === 0 && is_file($old)) {
                unlink($old);
            }
            $foto_path = null;
            $success = 'Foto berhasil dihapus.';
        }

        // Update database jika tidak ada error
        if (empty($error)) {
            $sql = "UPDATE guru SET nip=?, nama_lengkap=?, jenis_kelamin=?, tempat_lahir=?, tanggal_lahir=?, agama=?, alamat=?, no_hp=?, email=?, mata_kuliah=?, bidang_studi=?, pendidikan=?, status_kawin=?, nama_istri_suami=?, jumlah_anak=?, nama_ayah=?, nama_ibu=?, no_rekening=?, nama_bank=?, foto=?, status=? WHERE id=?";
            $stmt = $conn->prepare($sql);

            if (!$stmt) {
                $error = 'Database error: ' . $conn->error;
                error_log("Guru edit prepare failed: " . $conn->error);
            } else {
                $stmt->bind_param("ssssssssssssssissssssi", $nip, $nama, $jk, $tempat, $tanggal, $agama, $alamat, $no_hp, $email, $mata_kuliah, $bidang, $pendidikan, $status_kawin, $nama_pasangan, $jml_anak, $nama_ayah, $nama_ibu, $no_rek, $nama_bank, $foto_path, $status, $id);

                if ($stmt->execute()) {
                    $affected = $stmt->affected_rows;
                    $stmt->close();

                    if ($affected > 0 || $success) {
                        $msg = 'Data guru berhasil diupdate!';
                        if ($success) $msg .= ' ' . $success;
                        set_flash('success', $msg);
                        redirect(base_url('/pages/guru/index.php'));
                    } else {
                        $success = 'Tidak ada perubahan pada data.';
                    }
                } else {
                    $error = 'Gagal mengupdate data: ' . $stmt->error;
                    error_log("Guru edit execute failed: " . $stmt->error);
                    $stmt->close();
                }
            }
        }
    }
}
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.guru-edit-page {
    --glass-bg: rgba(255,255,255,.68);
    --glass-border: rgba(255,255,255,.72);
    --ink: #172554;
    min-height: calc(100vh - 90px);
    padding: 1rem;
    border-radius: 28px;
    background:
        radial-gradient(circle at 8% 5%, rgba(129,140,248,.28), transparent 34%),
        radial-gradient(circle at 92% 12%, rgba(45,212,191,.22), transparent 30%),
        linear-gradient(135deg, #eef2ff 0%, #f8fafc 48%, #ecfeff 100%);
}
.guru-edit-page .glass-panel {
    background: var(--glass-bg);
    border: 1px solid var(--glass-border);
    box-shadow: 0 18px 55px rgba(30,41,59,.12), inset 0 1px 0 rgba(255,255,255,.7);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border-radius: 22px;
}
.guru-edit-page .page-header {
    margin: 1rem 0 1.25rem;
    padding: 1.25rem 1.5rem;
    color: var(--ink);
}
.guru-edit-page .page-header h4 { margin: 0; font-weight: 800; letter-spacing: -.02em; }
.guru-edit-page .form-card { padding: clamp(1rem, 2vw, 2rem); }
.guru-edit-page .section-title {
    display: flex; align-items: center; gap: .5rem;
    margin: .5rem 0 .8rem; color: #3730a3; font-weight: 800;
}
.guru-edit-page hr { border-color: rgba(99,102,241,.18); opacity: 1; }
.guru-edit-page .form-control,
.guru-edit-page .form-select {
    background: rgba(255,255,255,.58);
    border-color: rgba(148,163,184,.42);
    border-radius: 12px;
    color: #172554;
}
.guru-edit-page .form-control:focus,
.guru-edit-page .form-select:focus {
    background: rgba(255,255,255,.9);
    border-color: #6366f1;
    box-shadow: 0 0 0 4px rgba(99,102,241,.13);
}
.guru-edit-page .form-label { color: #334155; font-weight: 600; }
.guru-edit-page .photo-panel {
    padding: 1rem; border-radius: 18px;
    background: rgba(255,255,255,.42);
    border: 1px solid rgba(255,255,255,.7);
}
.guru-edit-page .action-row { border-top: 1px solid rgba(99,102,241,.16); padding-top: 1.25rem; }
.guru-edit-page .btn { border-radius: 12px; font-weight: 700; }
@media (max-width: 576px) {
    .guru-edit-page { padding: .5rem; border-radius: 18px; }
    .guru-edit-page .page-header { padding: 1rem; }
}
</style>

<div class="guru-edit-page">
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Ubah Guru</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-pencil me-2"></i>Ubah Guru: <?= e($guru['nama_lengkap']) ?></h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i><?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i><?= e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="glass-panel form-card">
    <form method="POST" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">

                <!-- Foto -->
                <div class="col-md-2 photo-panel">
                    <label class="form-label fw-bold">Foto</label>
                    <div class="text-center mb-2">
                        <?php if (!empty($guru['foto']) && file_exists(__DIR__ . '/../../' . $guru['foto'])): ?>
                            <img src="<?= base_url('/' . $guru['foto']) ?>?t=<?= time() ?>" id="fotoPreview"
                                 alt="Foto" class="rounded" style="max-height:120px; max-width:100px; object-fit:cover;">
                            <div class="mt-1">
                                <label class="form-check-label small text-danger">
                                    <input type="checkbox" name="hapus_foto" value="1" class="form-check-input">
                                    Hapus foto
                                </label>
                            </div>
                        <?php else: ?>
                            <div class="border rounded d-flex align-items-center justify-content-center"
                                 id="fotoPreview" style="width:100px; height:120px; margin:0 auto; background:#f8f9fa;">
                                <i class="bi bi-person text-muted" style="font-size:3rem;"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <input type="file" name="foto" class="form-control form-control-sm" accept="image/*"
                           data-fn="previewGuruFoto" data-arg-this="1">
                </div>

                <div class="col-md-10">
                    <!-- Identitas -->
                    <h6 class="section-title"><i class="bi bi-person-badge"></i> Identitas</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">NIY</label>
                            <input type="text" name="nip" class="form-control" value="<?= e($guru['nip']) ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="nama_lengkap" class="form-control" required value="<?= e($guru['nama_lengkap']) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                            <select name="jenis_kelamin" class="form-select" required>
                                <option value="L" <?= $guru['jenis_kelamin'] == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= $guru['jenis_kelamin'] == 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="aktif" <?= $guru['status'] == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="nonaktif" <?= $guru['status'] == 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tempat Lahir</label>
                            <input type="text" name="tempat_lahir" class="form-control" value="<?= e($guru['tempat_lahir'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" class="form-control" value="<?= e($guru['tanggal_lahir'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Agama</label>
                            <select name="agama" class="form-select">
                                <?php foreach (['Islam','Kristen','Katolik','Hindu','Buddha','Konghucu'] as $ag): ?>
                                    <option value="<?= $ag ?>" <?= ($guru['agama'] ?? '') == $ag ? 'selected' : '' ?>><?= $ag ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pendidikan</label>
                            <input type="text" name="pendidikan" class="form-control" value="<?= e($guru['pendidikan'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Kontak -->
                    <h6 class="section-title mt-3"><i class="bi bi-telephone"></i> Kontak</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Alamat</label>
                            <textarea name="alamat" class="form-control" rows="2"><?= e($guru['alamat'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">No. HP</label>
                            <input type="text" name="no_hp" class="form-control" value="<?= e($guru['no_hp'] ?? '') ?>">
                        </div>
                        <!-- Email disembunyikan (tidak divalidasi) -->
                    </div>

                    <!-- Keahlian -->
                    <h6 class="section-title mt-3"><i class="bi bi-book"></i> Keahlian</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Mata Pelajaran</label>
                            <input type="text" name="mata_kuliah" class="form-control" value="<?= e($guru['mata_kuliah'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Bidang Studi</label>
                            <input type="text" name="bidang_studi" class="form-control" value="<?= e($guru['bidang_studi'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Keluarga -->
                    <h6 class="section-title mt-3"><i class="bi bi-heart"></i> Keluarga</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Status Kawin</label>
                            <select name="status_kawin" class="form-select">
                                <option value="">-- Pilih --</option>
                                <option value="Belum Kawin" <?= ($guru['status_kawin'] ?? '') == 'Belum Kawin' ? 'selected' : '' ?>>Belum Kawin</option>
                                <option value="Kawin" <?= ($guru['status_kawin'] ?? '') == 'Kawin' ? 'selected' : '' ?>>Kawin</option>
                                <option value="Cerai" <?= ($guru['status_kawin'] ?? '') == 'Cerai' ? 'selected' : '' ?>>Cerai</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nama Suami/Istri</label>
                            <input type="text" name="nama_istri_suami" class="form-control" value="<?= e($guru['nama_istri_suami'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Jml Anak</label>
                            <input type="number" name="jumlah_anak" class="form-control" min="0" value="<?= e($guru['jumlah_anak'] ?? 0) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nama Ayah</label>
                            <input type="text" name="nama_ayah" class="form-control" value="<?= e($guru['nama_ayah'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Nama Ibu</label>
                            <input type="text" name="nama_ibu" class="form-control" value="<?= e($guru['nama_ibu'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Rekening -->
                    <h6 class="section-title mt-3"><i class="bi bi-bank"></i> Rekening</h6><hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Bank</label>
                            <input type="text" name="nama_bank" class="form-control" value="<?= e($guru['nama_bank'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">No. Rekening</label>
                            <input type="text" name="no_rekening" class="form-control" value="<?= e($guru['no_rekening'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="col-12 mt-3">
                    <hr>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                        <div class="d-flex gap-2">
                            <?php if ($is_admin): ?>
                            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#hapusModal">
                                <i class="bi bi-trash me-1"></i> Hapus Guru
                            </button>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Perbarui</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
</div>
</div>

<script>
function previewGuruFoto(input) {
    if (!input || !input.files || !input.files[0]) return;
    var el = document.getElementById('fotoPreview');
    if (!el) return;
    var img = document.createElement('img');
    img.id = 'fotoPreview';
    img.src = URL.createObjectURL(input.files[0]);
    img.className = 'rounded';
    img.alt = 'Foto';
    img.style.maxHeight = '120px';
    img.style.maxWidth = '100px';
    img.style.objectFit = 'cover';
    el.parentNode.replaceChild(img, el);
}
</script>

<?php if ($is_admin): ?>
<!-- Modal Konfirmasi Hapus -->
<div class="modal fade" id="hapusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Konfirmasi Hapus</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Anda akan menghapus data guru:</p>
                <div class="alert alert-warning">
                    <strong><?= e($guru['nama_lengkap']) ?></strong><br>
                    <small>NIP: <?= e($guru['nip'] ?? '-') ?></small>
                </div>
                <p class="text-danger mb-0"><strong>Data yang dihapus tidak dapat dikembalikan!</strong></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <form method="POST" action="<?= base_url('/pages/guru/hapus.php') ?>" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i> Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
