<?php
$page_title = 'Laporan Data Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$kelas_id = $_GET['kelas'] ?? '';

$where = "WHERE s.status='aktif'";
$params = [];
$types = "";

if ($kelas_id) {
    $where .= " AND s.rombel_id=?";
    $params[] = $kelas_id;
    $types = "i";
}

$sql = "SELECT s.*, r.nama_kelas, r.tingkat
        FROM siswa s
        LEFT JOIN rombel r ON s.rombel_id=r.id
        $where
        ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";
$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$siswas = $stmt->get_result();

// Stats
$total = $conn->prepare("SELECT COUNT(*) as jml FROM siswa WHERE status='aktif' " . ($kelas_id ? "AND rombel_id=?" : ""));
if ($kelas_id) {
    $total->bind_param('i', $kelas_id);
}
$total->execute();
$total = $total->get_result()->fetch_assoc()['jml'] ?? 0;
$total->close();

$per_kelas = $conn->prepare("SELECT r.nama_kelas, COUNT(s.id) as jml FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' " . ($kelas_id ? "AND s.rombel_id=?" : "") . " GROUP BY r.id, r.nama_kelas ORDER BY r.tingkat, r.nama_kelas");
if ($kelas_id) {
    $per_kelas->bind_param('i', $kelas_id);
}
$per_kelas->execute();
$per_kelas = $per_kelas->get_result();

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.print-area { max-width: 900px; margin: 0 auto; }
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; }
}
.report-header { text-align: center; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 3px double #1d4ed8; }
.report-header h3 { font-weight: 800; color:#1e40af; margin-bottom: 0.2rem; }
.report-header p { color: #6b7280; font-size: 0.85rem; margin-bottom: 0; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3">
    <a href="<?= base_url('/pages/laporan/index.php') ?>" class="btn btn-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
    <div class="d-flex gap-2">
        <form method="GET" class="d-flex gap-2 align-items-center">
            <select name="kelas" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Kelas</option>
                <?php while ($r = $rombels->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>" <?= $kelas_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="btn btn-outline-primary btn-sm"><i class="bi bi-funnel me-1"></i> Filter</button>
        </form>
        <button onclick="window.print()" class="btn btn-primary btn-sm">
            <i class="bi bi-printer me-1"></i> Cetak
        </button>
    </div>
</div>

<div class="print-area">
    <!-- Stats -->
    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-0 text-center py-3" style="background:#eff6ff;">
                <div class="fw-bold" style="color:#1d4ed8; font-size:1.8rem;"><?= $total ?></div>
                <div style="color:#6b7280; font-size:0.78rem;">Total Siswa Aktif</div>
            </div>
        </div>
        <div class="col-md-8">
            <div class="card border-0 py-3" style="background:#eff6ff;">
                <div class="px-3">
                    <div style="color:#6b7280; font-size:0.75rem; margin-bottom:0.4rem;">Per Kelas:</div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php while ($pk = $per_kelas->fetch_assoc()): ?>
                            <span class="badge" style="background:#1d4ed8; font-size:0.72rem;"><?= e($pk['nama_kelas'] ?? '-') ?>: <?= $pk['jml'] ?></span>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="report-header">
                <h3>LAPORAN DATA SISWA</h3>
                <p>SMPIT SALSABILA &mdash; Data Siswa Aktif</p>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered" style="font-size:0.75rem;">
                    <thead style="background:#1d4ed8; color:#fff;">
                        <tr>
                            <th class="text-center">No</th>
                            <th>Nama Siswa</th>
                            <th>NIS</th>
                            <th>Kelas</th>
                            <th class="text-center">JK</th>
                            <th>Tgl Lahir</th>
                            <th>Alamat</th>
                            <th>No. HP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; while ($row = $siswas->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td class="fw-semibold"><?= e($row['nama_lengkap']) ?></td>
                            <td><code style="font-size:0.68rem;"><?= e($row['nis'] ?? '-') ?></code></td>
                            <td><span class="badge bg-primary"><?= e($row['nama_kelas'] ?? '-') ?></span></td>
                            <td class="text-center"><?= e($row['jk'] ?? '-') ?></td>
                            <td style="font-size:0.7rem;"><?= $row['tanggal_lahir'] ? format_tanggal($row['tanggal_lahir'], 'd M Y') : '-' ?></td>
                            <td style="font-size:0.7rem; max-width:150px;"><?= e($row['alamat'] ?? '-') ?></td>
                            <td style="font-size:0.7rem;"><?= e($row['no_hp'] ?? '-') ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-4 d-flex justify-content-between" style="font-size:0.82rem;">
                <div>Dicetak: <?= date('d M Y H:i') ?></div>
                <div>Kepala Sekolah</div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
