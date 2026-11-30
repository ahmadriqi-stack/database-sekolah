<?php
$page_title = 'Mapping Guru - Mapel';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Proses hapus mapping (menggunakan POST untuk keamanan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus'])) {
    check_csrf();
    $hapus_id = intval($_POST['hapus_id'] ?? 0);
    if ($hapus_id) {
        $stmt = $conn->prepare("DELETE FROM guru_mapel WHERE id = ?");
        $stmt->bind_param("i", $hapus_id);
        if ($stmt->execute()) {
            set_flash('success', 'Mapping berhasil dihapus!');
        } else {
            error_log("Gagal hapus mapping guru_mapel id=$hapus_id: " . $conn->error);
            set_flash('danger', 'Gagal menghapus mapping!');
        }
        $stmt->close();
    }
    redirect(base_url('/pages/guru/mapel_guru.php'));
}

// Proses tambah mapping
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    check_csrf();
    $guru_id = intval($_POST['guru_id'] ?? 0);
    $mapel_id = intval($_POST['mapel_id'] ?? 0);
    $rombel_id = intval($_POST['rombel_id'] ?? 0);

    if ($guru_id && $mapel_id && $rombel_id) {
        // Cek duplikat menggunakan prepared statement
        $cek = $conn->prepare("SELECT id FROM guru_mapel WHERE guru_id=? AND mapel_id=? AND rombel_id=?");
        $cek->bind_param("iii", $guru_id, $mapel_id, $rombel_id);
        $cek->execute();
        $cek_result = $cek->get_result();

        if ($cek_result->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO guru_mapel (guru_id, mapel_id, rombel_id) VALUES (?, ?, ?)");
            $stmt->bind_param("iii", $guru_id, $mapel_id, $rombel_id);
            if ($stmt->execute()) {
                set_flash('success', 'Mapping berhasil ditambahkan!');
            } else {
                error_log("Gagal tambah mapping guru_mapel: " . $conn->error);
                set_flash('danger', 'Gagal menambahkan mapping!');
            }
            $stmt->close();
        } else {
            set_flash('danger', 'Mapping sudah ada!');
        }
        $cek->close();
    }
    redirect(base_url('/pages/guru/mapel_guru.php'));
}

$gurus = $conn->query("SELECT id, nama_lengkap FROM guru WHERE status='aktif' ORDER BY nama_lengkap");
$mapels = $conn->query("SELECT id, nama_mapel FROM mapel ORDER BY nama_mapel");
$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$mappings = $conn->query("SELECT gm.*, g.nama_lengkap as guru_nama, m.nama_mapel, r.nama_kelas FROM guru_mapel gm JOIN guru g ON gm.guru_id=g.id JOIN mapel m ON gm.mapel_id=m.id JOIN rombel r ON gm.rombel_id=r.id ORDER BY g.nama_lengkap, m.nama_mapel");

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/guru/index.php') ?>">Data Guru</a></li>
        <li class="breadcrumb-item active">Mapping Guru - Mapel</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-link-45deg me-2"></i>Mapping Guru - Mata Pelajaran</h4>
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
                    <label class="form-label small">Mata Pelajaran</label>
                    <select name="mapel_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Mapel --</option>
                        <?php while ($m = $mapels->fetch_assoc()): ?>
                            <option value="<?= $m['id'] ?>"><?= e($m['nama_mapel']) ?></option>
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
                    <tr><th>#</th><th>Guru</th><th>Mata Pelajaran</th><th>Kelas</th><th width="80">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($m = $mappings->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= e($m['guru_nama']) ?></td>
                        <td><span class="badge bg-primary"><?= e($m['nama_mapel']) ?></span></td>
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
