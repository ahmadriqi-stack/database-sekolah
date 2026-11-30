<?php
$page_title = 'Laporan Surat';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$jenis = $_GET['jenis'] ?? '';
$bulan = $_GET['bulan'] ?? date('m');
$tahun = $_GET['tahun'] ?? date('Y');

$where = "WHERE MONTH(tanggal_surat)=? AND YEAR(tanggal_surat)=?";
$params = [$bulan, $tahun];
$types = "ii";

if ($jenis && in_array($jenis, ['masuk', 'keluar'])) {
    $where .= " AND jenis=?";
    $params[] = $jenis;
    $types .= "s";
}

$sql = "SELECT * FROM surat $where ORDER BY tanggal_surat DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$surats = $stmt->get_result();

// Stats
$stats_sql = "SELECT jenis, COUNT(*) as jml FROM surat WHERE MONTH(tanggal_surat)=? AND YEAR(tanggal_surat)=? GROUP BY jenis";
$stmt_s = $conn->prepare($stats_sql);
$stmt_s->bind_param("ii", $bulan, $tahun);
$stmt_s->execute();
$stats = [];
$st = $stmt_s->get_result();
while ($r = $st->fetch_assoc()) {
    $stats[$r['jenis']] = $r['jml'];
}

$nama_bulan = date('F', mktime(0,0,0,$bulan,1));

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.print-area { max-width: 900px; margin: 0 auto; }
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; }
}
.report-header { text-align: center; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 3px double #0d9488; }
.report-header h3 { font-weight: 800; color:#115e59; margin-bottom: 0.2rem; }
.report-header p { color: #6b7280; font-size: 0.85rem; margin-bottom: 0; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3">
    <a href="<?= base_url('/pages/laporan/index.php') ?>" class="btn btn-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
    <div class="d-flex gap-2">
        <form method="GET" class="d-flex gap-2 align-items-center">
            <select name="jenis" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua</option>
                <option value="masuk" <?= $jenis == 'masuk' ? 'selected' : '' ?>>Surat Masuk</option>
                <option value="keluar" <?= $jenis == 'keluar' ? 'selected' : '' ?>>Surat Keluar</option>
            </select>
            <select name="bulan" class="form-select form-select-sm" style="width:auto;">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= str_pad($m, 2, '0', STR_PAD_LEFT) ?>" <?= $bulan == str_pad($m, 2, '0', STR_PAD_LEFT) ? 'selected' : '' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                <?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto;">
                <?php for ($y = date('Y')-2; $y <= date('Y')+1; $y++): ?>
                    <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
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
            <div class="card border-0 text-center py-3" style="background:#f0fdfa;">
                <div class="fw-bold" style="color:#0d9488; font-size:1.5rem;"><?= ($stats['masuk'] ?? 0) + ($stats['keluar'] ?? 0) ?></div>
                <div style="color:#6b7280; font-size:0.78rem;">Total Surat</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 text-center py-3" style="background:#ccfbf1;">
                <div class="fw-bold" style="color:#0f766e; font-size:1.5rem;"><?= $stats['masuk'] ?? 0 ?></div>
                <div style="color:#6b7280; font-size:0.78rem;">Surat Masuk</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 text-center py-3" style="background:#ccfbf1;">
                <div class="fw-bold" style="color:#0f766e; font-size:1.5rem;"><?= $stats['keluar'] ?? 0 ?></div>
                <div style="color:#6b7280; font-size:0.78rem;">Surat Keluar</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="report-header">
                <h3>LAPORAN SURAT</h3>
                <p><?= $nama_bulan ?> <?= $tahun ?> &mdash; SMPIT SALSABILA</p>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered" style="font-size:0.78rem;">
                    <thead style="background:#0d9488; color:#fff;">
                        <tr>
                            <th class="text-center">No</th>
                            <th>No. Surat</th>
                            <th class="text-center">Jenis</th>
                            <th>Perihal</th>
                            <th>Pengirim/Penerima</th>
                            <th>Tgl Surat</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; while ($row = $surats->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td><code style="font-size:0.72rem;"><?= e($row['nomor_surat'] ?? '-') ?></code></td>
                            <td class="text-center">
                                <span class="badge <?= $row['jenis'] == 'masuk' ? 'bg-success' : 'bg-primary' ?>">
                                    <?= e(ucfirst($row['jenis'])) ?>
                                </span>
                            </td>
                            <td class="fw-semibold"><?= e($row['perihal']) ?></td>
                            <td><?= e($row['pengirim'] ?? $row['penerima'] ?? '-') ?></td>
                            <td style="font-size:0.75rem;"><?= format_tanggal($row['tanggal_surat'], 'd M Y') ?></td>
                            <td class="text-center">
                                <?php
                                $status_color = match($row['status'] ?? 'diterima') {
                                    'diterima' => 'bg-success',
                                    'diproses' => 'bg-warning text-dark',
                                    'selesai' => 'bg-info',
                                    default => 'bg-secondary'
                                };
                                ?>
                                <span class="badge <?= $status_color ?>"><?= ucfirst($row['status']) ?></span>
                            </td>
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
