<?php
$page_title = 'Pengaturan Akun';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$stmt_u = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt_u->bind_param("i", $_SESSION['user_id']);
$stmt_u->execute();
$user = $stmt_u->get_result()->fetch_assoc();
$stmt_u->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama_lengkap'] ?? ''), 0, 100);
    $password_lama = $_POST['password_lama'] ?? '';
    $password_baru = $_POST['password_baru'] ?? '';
    $password_konfirmasi = $_POST['password_konfirmasi'] ?? '';

    if (empty($nama)) {
        $error = 'Nama lengkap harus diisi!';
    } elseif (!empty($password_baru)) {
        if (empty($password_lama)) {
            $error = 'Password lama harus diisi untuk mengubah password!';
        } elseif (!password_verify($password_lama, $user['password'])) {
            $error = 'Password lama salah!';
        } elseif ($password_baru !== $password_konfirmasi) {
            $error = 'Konfirmasi password baru tidak cocok!';
        } elseif (strlen($password_baru) < 8) {
            $error = 'Password baru minimal 8 karakter!';
        } else {
            $hashed = password_hash($password_baru, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET nama_lengkap=?, password=? WHERE id=?");
            $stmt->bind_param("ssi", $nama, $hashed, $user['id']);
            if ($stmt->execute()) {
                $_SESSION['user_nama'] = $nama;
                audit_log($conn, 'CHANGE_PASSWORD', 'User mengganti password sendiri');
                set_flash('success', 'Akun berhasil diupdate!');
                redirect(base_url('/pages/settings/akun.php'));
            } else {
                $error = 'Gagal mengupdate akun!';
            }
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare("UPDATE users SET nama_lengkap=? WHERE id=?");
        $stmt->bind_param("si", $nama, $user['id']);
        if ($stmt->execute()) {
            $_SESSION['user_nama'] = $nama;
            set_flash('success', 'Akun berhasil diupdate!');
            redirect(base_url('/pages/settings/akun.php'));
        } else {
            $error = 'Gagal mengupdate akun!';
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Pengaturan Akun</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-person-gear me-2"></i>Pengaturan Akun</h4></div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><i class="bi bi-person me-2"></i>Profil Saya</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" value="<?= e($user['username']) ?>" disabled>
                        <small class="text-muted">Username tidak dapat diubah</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <input type="text" class="form-control" value="<?= e(ucfirst($user['role'])) ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" class="form-control" required value="<?= e($user['nama_lengkap']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Terakhir Login</label>
                        <input type="text" class="form-control" value="<?= e($user['last_login'] ?? '-') ?>" disabled>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan Profil</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><i class="bi bi-lock me-2"></i>Ganti Password</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="nama_lengkap" value="<?= e($user['nama_lengkap']) ?>">
                    <div class="mb-3">
                        <label class="form-label">Password Lama</label>
                        <input type="password" name="password_lama" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password Baru</label>
                        <input type="password" name="password_baru" class="form-control" minlength="8">
                        <small class="text-muted">Minimal 8 karakter</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Konfirmasi Password Baru</label>
                        <input type="password" name="password_konfirmasi" class="form-control" minlength="8">
                    </div>
                    <button type="submit" class="btn btn-warning"><i class="bi bi-key me-1"></i> Ganti Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
