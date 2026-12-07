<?php
$page_title = 'Laporan & Evaluasi';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

$bulan = $_GET['bulan'] ?? date('Y-m');
if (!is_string($bulan) || !preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
// $bulan tervalidasi regex — aman untuk prepared statement

$wali_filter = get_user_role() === 'admin' ? '' : ' AND r.wali_kelas_id=' . intval(get_current_guru_id());
$stmt_poin = $conn->prepare("SELECT s.nama_lengkap, SUM(CASE WHEN p.jenis='pelanggaran' THEN p.poin ELSE 0 END) as pelanggaran, SUM(CASE WHEN p.jenis='penghargaan' THEN p.poin ELSE 0 END) as penghargaan FROM siswa s JOIN rombel r ON s.rombel_id=r.id LEFT JOIN kesiswaan_poin p ON p.siswa_id=s.id AND DATE_FORMAT(p.tanggal, '%Y-%m')=? WHERE s.status='aktif'" . $wali_filter . " GROUP BY s.id ORDER BY s.nama_lengkap");
$stmt_poin->bind_param("s", $bulan);
$stmt_poin->execute();
$rekap_poin = $stmt_poin->get_result();
$stmt_poin->close();

$stmt_absen = $conn->prepare("SELECT s.nama_lengkap, SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir, SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit, SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin, SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha FROM siswa s JOIN rombel r ON s.rombel_id=r.id LEFT JOIN absensi_siswa a ON a.siswa_id=s.id AND DATE_FORMAT(a.tanggal, '%Y-%m')=? WHERE s.status='aktif'" . $wali_filter . " GROUP BY s.id ORDER BY s.nama_lengkap");
$stmt_absen->bind_param("s", $bulan);
$stmt_absen->execute();
$rekap_absen = $stmt_absen->get_result();
$stmt_absen->close();

$stmt_insiden = $conn->prepare("SELECT i.*, s.nama_lengkap FROM kesiswaan_insiden i JOIN siswa s ON i.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE DATE_FORMAT(i.tanggal, '%Y-%m')=?" . $wali_filter . " ORDER BY i.tanggal DESC");
$stmt_insiden->bind_param("s", $bulan);
$stmt_insiden->execute();
$insiden_bulan = $stmt_insiden->get_result();
$stmt_insiden->close();

$evaluasi_terakhir = get_user_role() === 'admin'
    ? $conn->query("SELECT e.*, r.nama_kelas FROM kesiswaan_evaluasi_sop e LEFT JOIN rombel r ON e.rombel_id=r.id ORDER BY e.tanggal DESC LIMIT 10")
    : $conn->query("SELECT e.*, r.nama_kelas FROM kesiswaan_evaluasi_sop e JOIN rombel r ON e.rombel_id=r.id WHERE r.wali_kelas_id=" . intval(get_current_guru_id()) . " ORDER BY e.tanggal DESC LIMIT 10");

$insiden_count = $insiden_bulan->num_rows;
$eval_count = $evaluasi_terakhir->num_rows;
$periode_label = date('F Y', strtotime($bulan . '-01'));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#db2777;--g2:#be185d;--g3:#9d174d;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-file-earmark-bar-graph me-2"></i>Laporan &amp; Evaluasi</h4>
        <p>Laporan bulanan kesiswaan, evaluasi SOP, dan cetak dokumen</p>
    </div>

    <div class="ks-glass mb-4">
        <div class="card-body" style="padding:1rem 1.4rem;">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label mb-0" style="font-size:.72rem;">Periode</label>
                    <input type="month" name="bulan" class="form-control form-control-sm" value="<?= e($bulan) ?>">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Tampilkan</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i> Cetak</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="ks-glass mb-3">
                <div class="card-header"><i class="bi bi-shield-exclamation me-2"></i>Rekap Kedisiplinan — <?= $periode_label ?></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Siswa</th><th>Pelanggaran</th><th>Penghargaan</th><th>Skor</th></tr></thead>
                            <tbody>
                                <?php if ($rekap_poin && $rekap_poin->num_rows > 0): while ($r = $rekap_poin->fetch_assoc()): ?>
                                    <tr>
                                        <td style="font-weight:500;"><?= e($r['nama_lengkap']) ?></td>
                                        <td><span style="color:#dc2626;font-weight:700;"><?= intval($r['pelanggaran']) ?></span></td>
                                        <td><span style="color:#16a34a;font-weight:700;"><?= intval($r['penghargaan']) ?></span></td>
                                        <td><strong><?= intval($r['penghargaan']) - intval($r['pelanggaran']) ?></strong></td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="4" class="text-center py-4" style="color:#64748b;">Belum ada data</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-calendar-check me-2"></i>Rekap Kehadiran — <?= $periode_label ?></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Siswa</th><th>Hadir</th><th>Sakit</th><th>Izin</th><th>Alpha</th></tr></thead>
                            <tbody>
                                <?php if ($rekap_absen && $rekap_absen->num_rows > 0): while ($r = $rekap_absen->fetch_assoc()): ?>
                                    <tr>
                                        <td style="font-weight:500;"><?= e($r['nama_lengkap']) ?></td>
                                        <td><?= intval($r['hadir']) ?></td>
                                        <td><?= intval($r['sakit']) ?></td>
                                        <td><?= intval($r['izin']) ?></td>
                                        <td><?= intval($r['alpha']) ?></td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="5" class="text-center py-4" style="color:#64748b;">Belum ada data</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="ks-glass mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-exclamation-triangle me-2"></i>Insiden Bulan Ini</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $insiden_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Jenis</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php if (!$insiden_bulan || $insiden_bulan->num_rows === 0): ?>
                                    <tr><td colspan="4" class="text-center py-4" style="color:#64748b;">Tidak ada insiden</td></tr>
                                <?php else: while ($i = $insiden_bulan->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M', strtotime($i['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($i['nama_lengkap'] ?? $i['siswa_nama'] ?? '-') ?></td>
                                        <td><?= e($i['jenis']) ?></td>
                                        <td><span class="badge bg-<?= $i['status'] == 'selesai' ? 'success' : ($i['status'] == 'ditangani' ? 'info' : 'danger') ?>"><?= e($i['status']) ?></span></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-clipboard-check me-2"></i>Evaluasi SOP Terakhir</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $eval_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Kelas</th><th>Checklist</th></tr></thead>
                            <tbody>
                                <?php if (!$evaluasi_terakhir || $evaluasi_terakhir->num_rows === 0): ?>
                                    <tr><td colspan="3" class="text-center py-4" style="color:#64748b;">Belum ada evaluasi</td></tr>
                                <?php else: while ($e = $evaluasi_terakhir->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($e['tanggal'])) ?></td>
                                        <td><?= e($e['nama_kelas'] ?? '-') ?></td>
                                        <td>
                                            <?php if ($e['meja_aman']): ?><span class="badge bg-success me-1">Meja</span><?php endif; ?>
                                            <?php if ($e['laci_terkunci']): ?><span class="badge bg-success me-1">Laci</span><?php endif; ?>
                                            <?php if ($e['jalur_evakuasi']): ?><span class="badge bg-success me-1">Evakuasi</span><?php endif; ?>
                                            <?php if (!$e['meja_aman'] && !$e['laci_terkunci'] && !$e['jalur_evakuasi']): ?><span style="color:#64748b;">—</span><?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
