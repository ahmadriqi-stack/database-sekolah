<?php
$page_title = 'Mapping Guru - Jabatan';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Proses hapus mapping (menggunakan POST untuk keamanan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus'])) {
    check_csrf();
    $hapus_id = intval($_POST['hapus_id'] ?? 0);
    if ($hapus_id) {
        $stmt = $conn->prepare("DELETE FROM guru_jabatan WHERE id = ?");
        $stmt->bind_param("i", $hapus_id);
        if ($stmt->execute()) {
            set_flash('success', 'Mapping berhasil dihapus!');
        } else {
            error_log("Gagal hapus mapping guru_jabatan id=$hapus_id: " . $conn->error);
            set_flash('danger', 'Gagal menghapus mapping!');
        }
        $stmt->close();
    }
    redirect(base_url('/pages/guru/jabatan_guru.php'));
}

// Proses tambah mapping
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    check_csrf();
    $guru_id = intval($_POST['guru_id'] ?? 0);
    $jabatan_id = intval($_POST['jabatan_id'] ?? 0);
    $rombel_id = intval($_POST['rombel_id'] ?? 0);

    if ($guru_id && $jabatan_id && $rombel_id) {
        // Cek duplikat menggunakan prepared statement
        $cek = $conn->prepare("SELECT id FROM guru_jabatan WHERE guru_id=? AND jabatan_id=? AND rombel_id=?");
        $cek->bind_param("iii", $guru_id, $jabatan_id, $rombel_id);
        $cek->execute();
        $cek_result = $cek->get_result();

        if ($cek_result->num_rows === 0) {
            $cek->close();
            $stmt = $conn->prepare("INSERT INTO guru_jabatan (guru_id, jabatan_id, rombel_id) VALUES (?, ?, ?)");
            $stmt->bind_param("iii", $guru_id, $jabatan_id, $rombel_id);
            if ($stmt->execute()) {
                set_flash('success', 'Mapping berhasil ditambahkan!');
            } else {
                error_log("Gagal tambah mapping guru_jabatan: " . $conn->error);
                set_flash('danger', 'Gagal menambahkan mapping!');
            }
            $stmt->close();
        } else {
            $cek->close();
            set_flash('danger', 'Mapping sudah ada!');
        }
    }
    redirect(base_url('/pages/guru/jabatan_guru.php'));
}

$gurus = $conn->query("SELECT id, nama_lengkap FROM guru WHERE status='aktif' ORDER BY nama_lengkap");
$jabatans = $conn->query("SELECT id, nama_jabatan FROM jabatan ORDER BY nama_jabatan");
$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$mappings = $conn->query("SELECT gj.*, g.nama_lengkap as guru_nama, j.nama_jabatan, r.nama_kelas FROM guru_jabatan gj JOIN guru g ON gj.guru_id=g.id JOIN jabatan j ON gj.jabatan_id=j.id JOIN rombel r ON gj.rombel_id=r.id ORDER BY g.nama_lengkap, j.nama_jabatan");

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Mapping Guru - Jabatan</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-link-45deg me-2"></i>Mapping Guru - Jabatan</h4>
</div>

<!-- Form Tambah Mapping -->
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Tambah Mapping</div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="tambah" value="1">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small">Guru</label>
                    <select name="guru_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Guru --</option>
                        <?php while ($g = $gurus->fetch_assoc()): ?>
                            <option value="<?= $g['id'] ?>"><?= e($g['nama_lengkap']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Jabatan</label>
                    <select name="jabatan_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Jabatan --</option>
                        <?php while ($j = $jabatans->fetch_assoc()): ?>
                            <option value="<?= $j['id'] ?>"><?= e($j['nama_jabatan']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Kelas</label>
                    <select name="rombel_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>"><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-circle me-1"></i> Tambah</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Mapping -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>#</th><th>Guru</th><th>Jabatan</th><th>Kelas</th><th width="80">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($m = $mappings->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= e($m['guru_nama']) ?></td>
                        <td><span class="badge bg-primary"><?= e($m['nama_jabatan']) ?></span></td>
                        <td><span class="badge bg-light text-dark"><?= e($m['nama_kelas']) ?></span></td>
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus mapping ini?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="hapus" value="1">
                                <input type="hidden" name="hapus_id" value="<?= $m['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($mappings->num_rows === 0): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data mapping</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
