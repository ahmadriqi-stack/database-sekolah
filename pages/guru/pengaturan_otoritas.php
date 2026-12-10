<?php
$page_title = 'Pengaturan Otoritas Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Simpan perubahan otoritas (role + status) per guru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_otoritas'])) {
    check_csrf();
    $guru_id = intval($_POST['guru_id'] ?? 0);
    $role = $_POST['role'] ?? 'guru';
    $status = $_POST['status'] ?? 'aktif';

    if (!in_array($role, ['admin', 'guru'], true)) {
        $role = 'guru';
    }
    if (!in_array($status, ['aktif', 'nonaktif'], true)) {
        $status = 'aktif';
    }

    if ($guru_id > 0) {
        // Cari user terkait guru ini
        $stmt_u = $conn->prepare("SELECT id, role FROM users WHERE referensi_id=? AND role='guru' LIMIT 1");
        $stmt_u->bind_param("i", $guru_id);
        $stmt_u->execute();
        $u = $stmt_u->get_result()->fetch_assoc();
        $stmt_u->close();

        if ($u) {
            $stmt = $conn->prepare("UPDATE users SET role=?, status=? WHERE id=?");
            $stmt->bind_param("ssi", $role, $status, $u['id']);
            if ($stmt->execute()) {
                audit_log($conn, 'SET_OTORITAS_GURU', "guru_id=$guru_id role=$role status=$status");
                set_flash('success', 'Otoritas guru berhasil diupdate.');
            } else {
                set_flash('danger', 'Gagal mengupdate otoritas guru.');
            }
            $stmt->close();
        } else {
            set_flash('danger', 'Guru tidak memiliki akun login terkait.');
        }
    }
    redirect(base_url('/pages/guru/pengaturan_otoritas.php'));
}

// Daftar guru beserta akun login terkait
$gurus = [];
$res = $conn->query("
    SELECT g.id, g.nip, g.nama_lengkap, g.status AS guru_status,
           u.id AS user_id, u.role, u.status AS user_status, u.username
    FROM guru g
    LEFT JOIN users u ON u.referensi_id = g.id AND u.role='guru'
    WHERE g.nip NOT LIKE 'SYSTEM-%'
    ORDER BY g.nama_lengkap ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $gurus[] = $row;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Pengaturan Otoritas</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-person-gear me-2"></i>Pengaturan Otoritas Guru</h4></div>
<p class="text-muted small mb-3">Hanya <strong>admin</strong> yang dapat mengubah hak akses (role) dan status aktivasi akun guru. Perubahan berlaku segera untuk login dan menu yang tersedia.</p>

<?php if (!empty($gurus)): ?>
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th width="35">#</th>
                        <th>NIY</th>
                        <th>Nama Lengkap</th>
                        <th>Username</th>
                        <th class="text-center" width="130">Role (Hak Akses)</th>
                        <th class="text-center" width="110">Status Akun</th>
                        <th class="text-center" width="120">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; foreach ($gurus as $g): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><code><?= e($g['nip'] ?? '-') ?></code></td>
                        <td><?= e($g['nama_lengkap']) ?></td>
                        <td><?= $g['username'] ? e($g['username']) : '<span class="text-muted">-</span>' ?></td>
                        <td class="text-center">
                            <?php if ($g['user_id']): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Ubah role guru ini?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="simpan_otoritas" value="1">
                                <input type="hidden" name="guru_id" value="<?= $g['id'] ?>">
                                <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="guru" <?= ($g['role'] ?? '') === 'guru' ? 'selected' : '' ?>>Guru</option>
                                    <option value="admin" <?= ($g['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                            </form>
                            <?php else: ?>
                            <span class="text-muted small">Belum punya akun</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($g['user_id']): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Ubah status akun <?= e($g['nama_lengkap']) ?> menjadi <?= $_POST['new_status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="simpan_otoritas" value="1">
                                <input type="hidden" name="guru_id" value="<?= $g['id'] ?>">
                                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="aktif" <?= ($g['user_status'] ?? '') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                    <option value="nonaktif" <?= ($g['user_status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                </select>
                            </form>
                            <?php else: ?>
                            <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($g['user_id']): ?>
                            <span class="badge bg-<?= ($g['role'] ?? '') === 'admin' ? 'danger' : 'primary' ?>"><?= e(ucfirst($g['role'] ?? 'guru')) ?></span>
                            <?php else: ?>
                            <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info">Belum ada data guru.</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
