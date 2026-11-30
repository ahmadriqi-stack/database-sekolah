<?php
$page_title = 'Laporan Surat Izin/Sakit';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$jenis = $_GET['jenis'] ?? '';
$status = $_GET['status'] ?? '';
$bulan = $_GET['bulan'] ?? date('m');
$tahun = $_GET['tahun'] ?? date('Y');

$where = "WHERE MONTH(s.created_at)=? AND YEAR(s.created_at)=?";
$params = [$bulan, $tahun];
$types = "ii";

if ($jenis && in_array($jenis, ['izin', 'sakit'])) {
    $where .= " AND s.jenis=?";
    $params[] = $jenis;
    $types .= "s";
}
if ($status && in_array($status, ['pending', 'diterima', 'ditolak'])) {
    $where .= " AND s.status=?";
    $params[] = $status;
    $types .= "s";
}

$sql = "SELECT s.*, sw.nama_lengkap, sw.nis, sw.rombel_id
        FROM surat_izin_sakit s
        LEFT JOIN siswa sw ON s.siswa_id=sw.id
        $where
        ORDER BY s.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$surats = $stmt->get_result();

// Stats
$stats_sql = "SELECT jenis, status, COUNT(*) as jml FROM surat_izin_sakit WHERE MONTH(created_at)=? AND YEAR(created_at)=? GROUP BY jenis, status";
$stmt_s = $conn->prepare($stats_sql);
$stmt_s->bind_param("ii", $bulan, $tahun);
$stmt_s->execute();
$stats = ['izin'=>0, 'sakit'=>0, 'pending'=>0, 'diterima'=>0, 'ditolak'=>0];
$st = $stmt_s->get_result();
while ($r = $st->fetch_assoc()) {
    $stats[$r['jenis']] = $r['jml'];
    $stats[$r['status']] += $r['jml'];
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
.report-header { text-align: center; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 3px double #dc2626; }
.report-header h3 { font-weight: 800; color:#991b1b; margin-bottom: 0.2rem; }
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
                <option value="izin" <?= $jenis == 'izin' ? 'selected' : '' ?>>Izin</option>
                <option value="sakit" <?= $jenis == 'sakit' ? 'selected' : '' ?>>Sakit</option>
            </select>
            <select name="status" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Status</option>
                <option value="pending" <?= $status == 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="diterima" <?= $status == 'diterima' ? 'selected' : '' ?>>Diterima</option>
                <option value="ditolak" <?= $status == 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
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
        <div class="col-md-3">
            <div class="card border-0 text-center py-3" style="background:#fef2f2;">
                <div class="fw-bold" style="color:#dc2626; font-size:1.4rem;"><?= ($stats['izin'] ?? 0) + ($stats['sakit'] ?? 0) ?></div>
                <div style="color:#6b7280; font-size:0.75rem;">Total</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 text-center py-3" style="background:#fef2f2;">
                <div class="fw-bold" style="color:#b91c1c; font-size:1.4rem;"><?= $stats['izin'] ?? 0 ?></div>
                <div style="color:#6b7280; font-size:0.75rem;">Izin</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 text-center py-3" style="background:#fef2f2;">
                <div class="fw-bold" style="color:#b91c1c; font-size:1.4rem;"><?= $stats['sakit'] ?? 0 ?></div>
                <div style="color:#6b7280; font-size:0.75rem;">Sakit</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 text-center py-3" style="background:#fef2f2;">
                <div class="fw-bold" style="color:#f59e0b; font-size:1.4rem;"><?= $stats['pending'] ?? 0 ?></div>
                <div style="color:#6b7280; font-size:0.75rem;">Pending</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="report-header">
                <h3>LAPORAN SURAT IZIN / SAKIT</h3>
                <p><?= $nama_bulan ?> <?= $tahun ?> &mdash; SMPIT SALSABILA</p>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered" style="font-size:0.78rem;">
                    <thead style="background:#dc2626; color:#fff;">
                        <tr>
                            <th class="text-center">No</th>
                            <th>Nama Siswa</th>
                            <th>NIS</th>
                            <th class="text-center">Jenis</th>
                            <th>Tgl Mulai</th>
                            <th>Tgl Selesai</th>
                            <th>Keterangan</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; while ($row = $surats->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td class="fw-semibold"><?= e($row['nama_lengkap'] ?? '-') ?></td>
                            <td><code style="font-size:0.72rem;"><?= e($row['nis'] ?? '-') ?></code></td>
                            <td class="text-center">
                                <span class="badge <?= $row['jenis'] == 'sakit' ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                    <?= e(ucfirst($row['jenis'])) ?>
                                </span>
                            </td>
                            <td style="font-size:0.75rem;"><?= format_tanggal($row['tanggal_mulai'], 'd M Y') ?></td>
                            <td style="font-size:0.75rem;"><?= $row['tanggal_selesai'] ? format_tanggal($row['tanggal_selesai'], 'd M Y') : '-' ?></td>
                            <td style="font-size:0.75rem; max-width:150px;"><?= e($row['keterangan'] ?? '-') ?></td>
                            <td class="text-center">
                                <?php
                                $sc = match($row['status'] ?? 'pending') {
                                    'pending' => 'bg-warning text-dark',
                                    'diterima' => 'bg-success',
                                    'ditolak' => 'bg-danger',
                                    default => 'bg-secondary'
                                };
                                ?>
                                <span class="badge <?= $sc ?>"><?= ucfirst($row['status']) ?></span>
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
