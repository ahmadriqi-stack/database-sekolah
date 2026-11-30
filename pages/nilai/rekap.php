<?php
$page_title = 'Rekapitulasi Nilai';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$rombel_id = intval($_GET['kelas'] ?? '');
$jabatan_id = intval($_GET['jabatan'] ?? '');

$rekap = null;
if ($rombel_id) {
    // Rekap per kelas menggunakan prepared statement
    $sql = "SELECT j.nama_jabatan, j.kode,
            COUNT(DISTINCT n.siswa_id) as total_siswa,
            ROUND(AVG(n.nilai_akhir), 2) as rata_rata,
            MIN(n.nilai_akhir) as min_nilai,
            MAX(n.nilai_akhir) as max_nilai,
            SUM(CASE WHEN n.nilai_akhir >= 90 THEN 1 ELSE 0 END) as jml_a,
            SUM(CASE WHEN n.nilai_akhir >= 80 AND n.nilai_akhir < 90 THEN 1 ELSE 0 END) as jml_b,
            SUM(CASE WHEN n.nilai_akhir >= 70 AND n.nilai_akhir < 80 THEN 1 ELSE 0 END) as jml_c,
            SUM(CASE WHEN n.nilai_akhir >= 60 AND n.nilai_akhir < 70 THEN 1 ELSE 0 END) as jml_d,
            SUM(CASE WHEN n.nilai_akhir < 60 THEN 1 ELSE 0 END) as jml_e
            FROM nilai n JOIN jabatan j ON n.jabatan_id=j.id WHERE n.rombel_id=?";

    $sql .= " GROUP BY j.id, j.nama_jabatan, j.kode ORDER BY j.nama_jabatan";

    if ($jabatan_id) {
        $sql_with_jab = str_replace("WHERE n.rombel_id=?", "WHERE n.rombel_id=? AND n.jabatan_id=?", $sql);
        $stmt = $conn->prepare($sql_with_jab);
        $stmt->bind_param("ii", $rombel_id, $jabatan_id);
    } else {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $rombel_id);
    }

    $stmt->execute();
    $rekap = $stmt->get_result();
    $stmt->close();
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$jabatans = $conn->query("SELECT id, nama_jabatan FROM jabatan ORDER BY nama_jabatan");

// Info rombel
$rombel_info = null;
if ($rombel_id) {
    $stmt_info = $conn->prepare("SELECT nama_kelas FROM rombel WHERE id=?");
    $stmt_info->bind_param("i", $rombel_id);
    $stmt_info->execute();
    $rombel_info = $stmt_info->get_result()->fetch_assoc();
    $stmt_info->close();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Rekapitulasi Nilai</li>
    </ol>
</nav>

<div class="page-header"><h4><i class="bi bi-bar-chart me-2"></i>Rekapitulasi Nilai</h4></div>

<!-- Filter -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small">Kelas <span class="text-danger">*</span></label>
                <select name="kelas" class="form-select" required>
                    <option value="">-- Pilih Kelas --</option>
                    <?php while ($r = $rombels->fetch_assoc()): ?>
                        <option value="<?= $r['id'] ?>" <?= $rombel_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Jabatan (opsional)</label>
                <select name="jabatan" class="form-select">
                    <option value="">Semua Jabatan</option>
                    <?php while ($j = $jabatans->fetch_assoc()): ?>
                        <option value="<?= $j['id'] ?>" <?= $jabatan_id == $j['id'] ? 'selected' : '' ?>><?= e($j['nama_jabatan']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search me-1"></i> Lihat Rekap</button>
            </div>
        </form>
    </div>
</div>

<?php if ($rombel_id && $rekap && $rekap->num_rows > 0): ?>
<div class="card">
    <div class="card-header">
        <i class="bi bi-table me-2"></i>Rekap Nilai - <?= e($rombel_info['nama_kelas'] ?? '') ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Kode</th>
                        <th>Jabatan</th>
                        <th class="text-center">Siswa</th>
                        <th class="text-center">Rata-rata</th>
                        <th class="text-center">Min</th>
                        <th class="text-center">Max</th>
                        <th class="text-center">A</th>
                        <th class="text-center">B</th>
                        <th class="text-center">C</th>
                        <th class="text-center">D</th>
                        <th class="text-center">E</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($row = $rekap->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><code><?= e($row['kode']) ?></code></td>
                        <td><strong><?= e($row['nama_jabatan']) ?></strong></td>
                        <td class="text-center"><?= $row['total_siswa'] ?></td>
                        <td class="text-center fw-bold"><?= $row['rata_rata'] ?></td>
                        <td class="text-center text-danger"><?= $row['min_nilai'] ?></td>
                        <td class="text-center text-success"><?= $row['max_nilai'] ?></td>
                        <td class="text-center"><span class="badge bg-success"><?= $row['jml_a'] ?></span></td>
                        <td class="text-center"><span class="badge bg-primary"><?= $row['jml_b'] ?></span></td>
                        <td class="text-center"><span class="badge bg-warning"><?= $row['jml_c'] ?></span></td>
                        <td class="text-center"><span class="badge bg-danger"><?= $row['jml_d'] ?></span></td>
                        <td class="text-center"><span class="badge bg-dark"><?= $row['jml_e'] ?></span></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php elseif ($rombel_id): ?>
    <div class="alert alert-info">Belum ada data nilai untuk kelas ini.</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
