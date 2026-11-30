<?php
$page_title = 'Detail Alumni';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$siswa_id = intval($_GET['id'] ?? 0);
if (!$siswa_id) redirect(base_url('/pages/alumni/index.php'));

// Ambil data siswa
$stmt = $conn->prepare("SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
$stmt->bind_param("i", $siswa_id);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$siswa) { set_flash('danger', 'Data alumni tidak ditemukan!'); redirect(base_url('/pages/alumni/index.php')); }

// Nilai per mapel
$nilai_stmt = $conn->prepare("SELECT n.*, j.nama_jabatan, j.kode FROM nilai n JOIN jabatan j ON n.jabatan_id=j.id WHERE n.siswa_id=? ORDER BY j.urutan ASC, j.id ASC");
$nilai_stmt->bind_param("i", $siswa_id);
$nilai_stmt->execute();
$nilai_result = $nilai_stmt->get_result();
$nilai_list = [];
while ($n = $nilai_result->fetch_assoc()) $nilai_list[] = $n;
$nilai_stmt->close();

// Rapor
$rapor_stmt = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=?");
$rapor_stmt->bind_param("i", $siswa_id);
$rapor_stmt->execute();
$rapor = $rapor_stmt->get_result()->fetch_assoc();
$rapor_stmt->close();

// Absensi
$abs_stmt = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? GROUP BY status");
$abs_stmt->bind_param("i", $siswa_id);
$abs_stmt->execute();
$abs_r = $abs_stmt->get_result();
$absensi = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
while ($a = $abs_r->fetch_assoc()) $absensi[$a['status']] = intval($a['jumlah']);
$abs_stmt->close();

// Fase
$faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
$fase = $faseMap[$siswa['tingkat']] ?? '-';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.page-hero {
    background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 50%, #a78bfa 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(124,58,237,0.3);
}
.page-hero h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.2rem; }
.page-hero p { font-size: 0.8rem; opacity: 0.85; margin-bottom: 0; }
.info-card {
    background: #fff; border-radius: 14px; padding: 1rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
}
.info-card .info-label { font-size: 0.7rem; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
.info-card .info-value { font-size: 0.85rem; font-weight: 600; color: #1e293b; }
.section-header {
    background: linear-gradient(180deg, #e5e7eb, #d1d5db);
    font-weight: 700; text-transform: uppercase; font-size: 9pt;
    padding: 4px 8px; border: 1px solid #9ca3af; border-bottom: none;
    margin-top: 10px; letter-spacing: 0.5px;
}
table.dt { width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 8px; }
table.dt th, table.dt td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: top; }
table.dt th { background: linear-gradient(180deg, #f3f4f6, #e5e7eb); text-align: center; font-weight: 700; font-size: 8.5pt; }
.badge-kelas {
    background: linear-gradient(135deg, #ede9fe, #ddd6fe);
    color: #6d28d9; font-size: 0.72rem; font-weight: 700;
    padding: 0.3em 0.6em; border-radius: 6px;
}
.badge-status {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: #065f46; font-size: 0.72rem; font-weight: 700;
    padding: 0.3em 0.6em; border-radius: 6px;
}
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-person-badge me-2"></i>Detail Alumni</h4>
            <p>Data lengkap siswa yang telah lulus</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= base_url('/pages/rapor/cetak.php?id=' . $siswa['id']) ?>" class="btn btn-light btn-sm" style="border-radius:10px;" target="_blank">
                <i class="bi bi-printer me-1"></i> Cetak Rapor
            </a>
            <a href="<?= base_url('/pages/alumni/index.php') ?>" class="btn btn-outline-light btn-sm" style="border-radius:10px;">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>
</div>

<!-- Data Diri -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="info-card h-100">
            <h6 class="fw-bold mb-3" style="font-size:0.85rem;"><i class="bi bi-person-lines-fill me-1" style="color:#7c3aed;"></i> Data Diri</h6>
            <table style="width:100%; font-size:0.8rem; border-collapse:collapse;">
                <tr><td style="width:130px; color:#94a3b8; padding:3px 0;">Nama Lengkap</td><td style="padding:3px 0; font-weight:700;"><?= e($siswa['nama_lengkap']) ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">NIS</td><td style="padding:3px 0;"><?= e($siswa['nis'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">NISN</td><td style="padding:3px 0;"><?= e($siswa['nisn'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Jenis Kelamin</td><td style="padding:3px 0;"><?= $siswa['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Tempat, Tanggal Lahir</td><td style="padding:3px 0;"><?= e($siswa['tempat_lahir'] ?? '-') ?>, <?= format_tanggal($siswa['tanggal_lahir'] ?? '') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Agama</td><td style="padding:3px 0;"><?= e($siswa['agama'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Alamat</td><td style="padding:3px 0;"><?= e($siswa['alamat'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">No. HP</td><td style="padding:3px 0;"><?= e($siswa['no_hp'] ?? '-') ?></td></tr>
            </table>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="info-card h-100">
            <h6 class="fw-bold mb-3" style="font-size:0.85rem;"><i class="bi bi-house-fill me-1" style="color:#7c3aed;"></i> Orang Tua / Wali</h6>
            <table style="width:100%; font-size:0.8rem; border-collapse:collapse;">
                <tr><td style="width:130px; color:#94a3b8; padding:3px 0;">Nama Orang Tua</td><td style="padding:3px 0; font-weight:700;"><?= e($siswa['nama_ortu'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">No. HP Orang Tua</td><td style="padding:3px 0;"><?= e($siswa['no_hp_ortu'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Nama Ayah</td><td style="padding:3px 0;"><?= e($siswa['nama_ayah'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Nama Ibu</td><td style="padding:3px 0;"><?= e($siswa['nama_ibu'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">No. Rekening</td><td style="padding:3px 0;"><?= e($siswa['no_rekening'] ?? '-') ?></td></tr>
                <tr><td style="color:#94a3b8; padding:3px 0;">Nama Bank</td><td style="padding:3px 0;"><?= e($siswa['nama_bank'] ?? '-') ?></td></tr>
            </table>
        </div>
    </div>
</div>

<!-- Status Info -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="info-card text-center">
            <div class="info-label">Kelas Terakhir</div>
            <div class="info-value mt-1"><span class="badge-kelas"><?= e($siswa['nama_kelas'] ?? '-') ?></span></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="info-card text-center">
            <div class="info-label">Fase</div>
            <div class="info-value mt-1" style="font-size:1.2rem;"><?= e($fase) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="info-card text-center">
            <div class="info-label">Status</div>
            <div class="info-value mt-1"><span class="badge-status">Lulus</span></div>
        </div>
    </div>
</div>

<!-- Nilai / Intrakurikuler -->
<div class="section-header">KELOMPOK A — MATA PELAJARAN</div>
<table class="dt">
    <thead>
        <tr>
            <th style="width:4%;">No</th>
            <th style="width:30%;">Mata Pelajaran</th>
            <th style="width:10%;">Tugas</th>
            <th style="width:10%;">UTS</th>
            <th style="width:10%;">UAS</th>
            <th style="width:10%;">Akhir</th>
            <th style="width:10%;">Predikat</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $ids_q = $conn->query("SELECT id FROM jabatan WHERE kode IN ('BT','AKHLAK')");
        $ids_alquran = [];
        while ($row = $ids_q->fetch_assoc()) $ids_alquran[] = $row['id'];
        if (empty($ids_alquran)) $ids_alquran = [11, 12]; // fallback
        $no = 1; $total_a = 0; $count_a = 0;
        foreach ($nilai_list as $n):
            if (!in_array(intval($n['jabatan_id']), $ids_alquran)):
                $na = floatval($n['nilai_akhir']);
                $total_a += $na; $count_a++;
        ?>
        <tr>
            <td class="text-center"><?= $no++ ?></td>
            <td><?= e($n['nama_jabatan']) ?></td>
            <td class="text-center"><?= number_format($n['tugas'], 0, ',', '.') ?></td>
            <td class="text-center"><?= number_format($n['uts'], 0, ',', '.') ?></td>
            <td class="text-center"><?= number_format($n['uas'], 0, ',', '.') ?></td>
            <td class="text-center" style="font-weight:700;"><?= number_format($na, 0, ',', '.') ?></td>
            <td class="text-center" style="font-weight:700;"><?= e($n['predikat'] ?? '-') ?></td>
        </tr>
        <?php endif; endforeach; ?>
        <?php if ($count_a > 0): ?>
        <tr style="background:#f9fafb;">
            <td colspan="5" class="text-end" style="font-weight:700;">Jumlah / Rata-rata</td>
            <td class="text-center" style="font-weight:700;"><?= number_format($total_a, 0, ',', '.') ?> / <?= number_format($total_a / $count_a, 2, ',', '.') ?></td>
            <td></td>
        </tr>
        <?php endif; ?>
        <?php if ($count_a == 0): ?>
        <tr><td colspan="7" class="text-center" style="padding:10px; color:#9ca3af;">Tidak ada data nilai</td></tr>
        <?php endif; ?>
    </tbody>
</table>

<!-- Program Al-Quran -->
<?php
$kelompok_b = array_filter($nilai_list, fn($n) => in_array(intval($n['jabatan_id']), $ids_alquran));
if (!empty($kelompok_b)):
?>
<div class="section-header">KELOMPOK B — PROGRAM AL-QUR'AN</div>
<table class="dt">
    <thead>
        <tr>
            <th style="width:4%;">No</th>
            <th style="width:30%;">Kegiatan</th>
            <th style="width:10%;">Nilai</th>
            <th style="width:10%;">Predikat</th>
            <th style="width:46%;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        <?php $no = 1; foreach ($kelompok_b as $n): ?>
        <tr>
            <td class="text-center"><?= $no++ ?></td>
            <td><?= e($n['nama_jabatan']) ?></td>
            <td class="text-center" style="font-weight:700;">
                <?php if (floatval($n['nilai_akhir']) > 0): ?>
                    <?= number_format($n['nilai_akhir'], 0, ',', '.') ?>
                <?php else: ?>
                    <?= e($n['predikat'] ?? '-') ?>
                <?php endif; ?>
            </td>
            <td class="text-center" style="font-weight:700;"><?= e($n['predikat'] ?? '-') ?></td>
            <td style="font-size:8.5pt;">Program <?= e($n['nama_jabatan']) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- Kokurikuler & Absensi -->
<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="section-header">KOKURIKULER — PENGEMBANGAN KARAKTER</div>
        <table class="dt">
            <thead><tr><th style="width:5%;">No</th><th style="width:25%;">Elemen</th><th style="width:45%;">Deskripsi</th><th style="width:15%;">Predikat</th></tr></thead>
            <tbody>
                <tr>
                    <td class="text-center">1</td>
                    <td><strong>Sikap Spiritual</strong></td>
                    <td style="font-size:8.5pt;"><?= e($rapor['sikap_spiritual'] ?? '-') ?></td>
                    <td class="text-center" style="font-weight:700;"><?= !empty($rapor['sikap_spiritual']) && strtolower($rapor['sikap_spiritual']) !== '-' ? 'Baik' : '-' ?></td>
                </tr>
                <tr>
                    <td class="text-center">2</td>
                    <td><strong>Sikap Sosial</strong></td>
                    <td style="font-size:8.5pt;"><?= e($rapor['sikap_sosial'] ?? '-') ?></td>
                    <td class="text-center" style="font-weight:700;"><?= !empty($rapor['sikap_sosial']) && strtolower($rapor['sikap_sosial']) !== '-' ? 'Baik' : '-' ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="col-lg-5">
        <div class="section-header">KETIDAKHADIRAN</div>
        <table class="dt" style="margin-bottom:0;">
            <tr><td style="width:60%;">Sakit</td><td class="text-center" style="font-weight:700;"><?= $absensi['sakit'] ?> Hari</td></tr>
            <tr><td>Izin</td><td class="text-center" style="font-weight:700;"><?= $absensi['izin'] ?> Hari</td></tr>
            <tr><td>Tanpa Keterangan</td><td class="text-center" style="font-weight:700;"><?= $absensi['alpha'] ?> Hari</td></tr>
        </table>
    </div>
</div>

<!-- Catatan Wali Kelas -->
<div class="section-header">CATATAN WALI KELAS</div>
<div style="border:1px solid #9ca3af; padding:8px; min-height:50px; font-size:9pt; margin-bottom:8px;">
    <?= nl2br(e($rapor['catatan_walas'] ?? '-')) ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
