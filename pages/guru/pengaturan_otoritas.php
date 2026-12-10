<?php
$page_title = 'Pengaturan Otoritas Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// ─── Pastikan kolom 'izin' (JSON) ada di tabel users ──────────────────
$hasIzinCol = false;
$cols = $conn->query("SHOW COLUMNS FROM users LIKE 'izin'");
if ($cols && $cols->num_rows > 0) {
    $hasIzinCol = true;
}
if (!$hasIzinCol) {
    $conn->query("ALTER TABLE users ADD COLUMN izin TEXT NULL COMMENT 'JSON: daftar izin fitur per user' AFTER status");
}

// ─── Simpan semua perubahan (bulk) ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_semua'])) {
    check_csrf();
    $saved = 0;
    $guruIds = $_POST['guru_id'] ?? []; // array
    if (!is_array($guruIds)) $guruIds = [$guruIds];

    $roles = $_POST['role_'] ?? [];
    $statuses = $_POST['status_'] ?? [];
    $izins = $_POST['izin_'] ?? [];

    foreach ($guruIds as $guruIdRaw) {
        $guruId = intval($guruIdRaw);
        if ($guruId <= 0) continue;

        $key = (string)$guruId;
        $role = $roles[$key] ?? 'guru';
        $status = $statuses[$key] ?? 'aktif';
        $izin = $izins[$key] ?? [];
        if (!is_array($izin)) $izin = [];
        if (!in_array($role, ['admin', 'guru'], true)) $role = 'guru';
        if (!in_array($status, ['aktif', 'nonaktif'], true)) $status = 'aktif';

        // Izin fitur (checkbox array)
        $izin = $_POST['izin_' . $guruId] ?? [];
        if (!is_array($izin)) $izin = [];
        $izinJson = json_encode(array_values(array_unique($izin)), JSON_UNESCAPED_UNICODE);

        // Cari user terkait guru
        $stmt_u = $conn->prepare("SELECT id FROM users WHERE referensi_id=? AND role='guru' LIMIT 1");
        $stmt_u->bind_param("i", $guruId);
        $stmt_u->execute();
        $u = $stmt_u->get_result()->fetch_assoc();
        $stmt_u->close();

        if ($u) {
            $stmt = $conn->prepare("UPDATE users SET role=?, status=?, izin=? WHERE id=?");
            $stmt->bind_param("sssi", $role, $status, $izinJson, $u['id']);
            if ($stmt->execute()) $saved++;
            $stmt->close();
        } else {
            // Buat akun baru jika belum ada (admin bisa menambah akun guru)
            $username = 'guru_' . $guruId;
            $hashed = password_hash('erapor123', PASSWORD_DEFAULT);
            $stmt_i = $conn->prepare("INSERT INTO users (username, password, role, referensi_id, nama_lengkap, status, izin) VALUES (?, ?, 'guru', ?, ?, ?, ?)");
            // ambil nama guru
            $stmt_g = $conn->prepare("SELECT nama_lengkap FROM guru WHERE id=?");
            $stmt_g->bind_param("i", $guruId);
            $stmt_g->execute();
            $gn = $stmt_g->get_result()->fetch_assoc();
            $stmt_g->close();
            $nama = $gn['nama_lengkap'] ?? 'Guru #' . $guruId;
            $stmt_i->bind_param("ssisss", $username, $hashed, $guruId, $nama, $status, $izinJson);
            $stmt_i->execute();
            $stmt_i->close();
            $saved++;
        }
    }
    audit_log($conn, 'SET_OTORITAS_GURU_BULK', "saved=$saved");
    set_flash('success', "Otoritas guru berhasil diupdate ($saved data).");
    redirect(base_url('/pages/guru/pengaturan_otoritas.php'));
}

// ─── Daftar guru + akun login terkait ─────────────────────────────────
$gurus = [];
$res = $conn->query("
    SELECT g.id, g.nip, g.nama_lengkap, g.status AS guru_status,
           u.id AS user_id, u.role, u.status AS user_status, u.username, u.izin
    FROM guru g
    LEFT JOIN users u ON u.referensi_id = g.id AND u.role='guru'
    WHERE g.nip NOT LIKE 'SYSTEM-%'
    ORDER BY g.nama_lengkap ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $row['izin_arr'] = [];
        if (!empty($row['izin'])) {
            $dec = json_decode($row['izin'], true);
            if (is_array($dec)) $row['izin_arr'] = $dec;
        }
        $gurus[] = $row;
    }
}

// Daftar fitur yang bisa diatur izinya (kode => label)
$fitur = [
    'nilai_input'      => 'Input Nilai',
    'nilai_import'     => 'Import Nilai',
    'rapor_cetak'      => 'Cetak Rapor',
    'rapor_rekap'      => 'Rekap Nilai',
    'rapor_massal'     => 'Cetak Rapor Massal',
    'absensi_siswa'    => 'Absensi Siswa',
    'absensi_guru'     => 'Absensi Guru',
    'jadwal'           => 'Jadwal Pelajaran',
    'pembelajaran'     => 'Modul Ajar / Pembelajaran',
    'ekskul'           => 'Ekskul',
    'kesiswaan'        => 'Kesiswaan',
    'surat'            => 'Surat',
    'akun_guru'        => 'Akun Login Guru',
];

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Pengaturan Otoritas</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-shield-check me-2"></i>Pengaturan Otoritas Guru</h4></div>
<p class="text-muted small mb-3">Hanya <strong>admin</strong> yang dapat mengatur hak akses per guru. Centang fitur yang diizinkan, pilih role & status, lalu klik <strong>Simpan Semua</strong> di bawah.</p>

<?php if (!empty($gurus)): ?>
<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="simpan_semua" value="1">

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th width="35">#</th>
                            <th>NIY</th>
                            <th>Nama Lengkap</th>
                            <th>Username</th>
                            <th class="text-center" width="120">Role</th>
                            <th class="text-center" width="110">Status</th>
                            <th class="text-center">Izin Fitur</th>
                            <th class="text-center" width="60">Semua</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($gurus as $g): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><code><?= e($g['nip'] ?? '-') ?></code></td>
                            <td><?= e($g['nama_lengkap']) ?></td>
                            <td><?= $g['username'] ? e($g['username']) : '<span class="text-muted small">-</span>' ?></td>
                            <td class="text-center">
                                <select name="role_[<?= $g['id'] ?>]" class="form-select form-select-sm">
                                    <option value="guru" <?= ($g['role'] ?? '') === 'guru' ? 'selected' : '' ?>>Guru</option>
                                    <option value="admin" <?= ($g['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                            </td>
                            <td class="text-center">
                                <select name="status_[<?= $g['id'] ?>]" class="form-select form-select-sm">
                                    <option value="aktif" <?= ($g['user_status'] ?? '') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                    <option value="nonaktif" <?= ($g['user_status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                </select>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1" style="font-size:0.72rem;">
                                    <?php foreach ($fitur as $kode => $label): ?>
                                    <label class="form-check form-check-inline p-1 mb-1">
                                        <input class="form-check-input" type="checkbox"
                                               name="izin_[<?= $g['id'] ?>][]"
                                               value="<?= e($kode) ?>"
                                               <?= in_array($kode, $g['izin_arr']) ? 'checked' : '' ?>>
                                        <?= e($label) ?>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                                <input type="hidden" name="guru_id[]" value="<?= $g['id'] ?>">
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline-primary btn-sm pilih-semua" data-guru="<?= $g['id'] ?>"><i class="bi bi-check2-all"></i></button>
                                <button type="button" class="btn btn-outline-secondary btn-sm hapus-semua" data-guru="<?= $g['id'] ?>"><i class="bi bi-x-circle"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-success pilih-semua-all"><i class="bi bi-check2-all me-1"></i> Centang Semua Fitur</button>
                <button type="button" class="btn btn-outline-secondary hapus-semua-all"><i class="bi bi-x-circle me-1"></i> Kosongkan Semua</button>
                <button type="submit" class="btn btn-primary ms-3"><i class="bi bi-save me-1"></i> Simpan Semua Perubahan</button>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<div class="alert alert-info">Belum ada data guru.</div>
<?php endif; ?>

<script>
// Toggle semua checkbox per baris
document.querySelectorAll('.pilih-semua').forEach(btn => {
    btn.addEventListener('click', function() {
        const guru = this.dataset.guru;
        const checks = document.querySelectorAll(`input[name="izin_[${guru}][]"]`);
        const isCheck = this.classList.contains('pilih-semua');
        checks.forEach(cb => cb.checked = isCheck);
    });
});
document.querySelectorAll('.hapus-semua').forEach(btn => {
    btn.addEventListener('click', function() {
        const guru = this.dataset.guru;
        document.querySelectorAll(`input[name="izin_[${guru}][]"]`).forEach(cb => cb.checked = false);
    });
});
// Toggle semua baris
document.querySelector('.pilih-semua-all').addEventListener('click', function() {
    const isCheck = this.classList.contains('pilih-semua-all');
    document.querySelectorAll('input[type="checkbox"][name^="izin_"]').forEach(cb => cb.checked = isCheck);
});
document.querySelector('.hapus-semua-all').addEventListener('click', function() {
    document.querySelectorAll('input[type="checkbox"][name^="izin_"]').forEach(cb => cb.checked = false);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
