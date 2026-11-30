<?php
$page_title = 'Laporan Data Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$gurus = $conn->query("SELECT * FROM guru WHERE status='aktif' ORDER BY nama_lengkap");

// Stats
$stats = $conn->query("SELECT COUNT(*) as jml FROM guru WHERE status='aktif'")->fetch_assoc();
$total_guru = $stats['jml'] ?? 0;

$jabatan_stats = $conn->query("SELECT mata_kuliah, COUNT(*) as jml FROM guru WHERE status='aktif' GROUP BY mata_kuliah ORDER BY jml DESC");

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.print-area { max-width: 900px; margin: 0 auto; }
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; }
}
.report-header { text-align: center; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 3px double #15803d; }
.report-header h3 { font-weight: 800; color:#166534; margin-bottom: 0.2rem; }
.report-header p { color: #6b7280; font-size: 0.85rem; margin-bottom: 0; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3">
    <a href="<?= base_url('/pages/laporan/index.php') ?>" class="btn btn-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
    <button onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="bi bi-printer me-1"></i> Cetak
    </button>
</div>

<div class="print-area">
    <!-- Stats -->
    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-0 text-center py-3" style="background:#f0fdf4;">
                <div class="fw-bold" style="color:#15803d; font-size:1.8rem;"><?= $total_guru ?></div>
                <div style="color:#6b7280; font-size:0.78rem;">Total Guru Aktif</div>
            </div>
        </div>
        <div class="col-md-8">
            <div class="card border-0 py-3" style="background:#f0fdf4;">
                <div class="px-3">
                    <div style="color:#6b7280; font-size:0.75rem; margin-bottom:0.4rem;">Berdasarkan Jabatan:</div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php while ($js = $jabatan_stats->fetch_assoc()): ?>
                            <span class="badge" style="background:#166534; font-size:0.72rem;"><?= e($js['mata_kuliah'] ?? '-') ?>: <?= $js['jml'] ?></span>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="report-header">
                <h3>LAPORAN DATA GURU</h3>
                <p>SMPIT SALSABILA &mdash; Data Guru Aktif</p>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered" style="font-size:0.75rem;">
                    <thead style="background:#15803d; color:#fff;">
                        <tr>
                            <th class="text-center">No</th>
                            <th>Nama Guru</th>
                            <th>NIY</th>
                            <th>Jabatan</th>
                            <th class="text-center">JK</th>
                            <th>Pendidikan</th>
                            <th>No. HP</th>
                            <th>Email</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; while ($row = $gurus->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td class="fw-semibold"><?= e($row['nama_lengkap']) ?></td>
                            <td><code style="font-size:0.68rem;"><?= e($row['nip'] ?? '-') ?></code></td>
                            <td><?= e($row['mata_kuliah'] ?? '-') ?></td>
                            <td class="text-center"><?= e($row['jk'] ?? '-') ?></td>
                            <td><?= e($row['pendidikan'] ?? '-') ?></td>
                            <td style="font-size:0.7rem;"><?= e($row['no_hp'] ?? '-') ?></td>
                            <td style="font-size:0.7rem;"><?= e($row['email'] ?? '-') ?></td>
                            <td class="text-center"><span class="badge bg-success">Aktif</span></td>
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
