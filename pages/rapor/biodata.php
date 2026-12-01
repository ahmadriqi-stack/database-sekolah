<?php
$page_title = 'Biodata Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$kelas_id = (int)($_GET['kelas'] ?? 0);
$siswa_id = (int)($_GET['id'] ?? 0);
$search = trim((string)($_GET['search'] ?? ''));

$rombels = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc() ?: [];

$sql = "SELECT s.id, s.nis, s.nisn, s.nama_lengkap, s.jenis_kelamin,
               s.tempat_lahir, s.tanggal_lahir, s.agama, s.status_keluarga, s.anak_ke,
               s.sekolah_asal, s.tanggal_diterima, s.diterima_kelas, s.alamat, s.alamat_ortu, s.no_hp,
               s.nama_ortu, s.nama_ayah, s.nama_ibu, s.pekerjaan_ayah, s.pekerjaan_ibu,
               s.no_hp_ortu, s.status, r.nama_kelas, r.tingkat
        FROM siswa s
        LEFT JOIN rombel r ON r.id = s.rombel_id
        WHERE s.status = 'aktif'";
$params = [];
$types = '';

if ($kelas_id > 0) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $kelas_id;
    $types .= 'i';
}
if ($search !== '') {
    $sql .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
    $term = '%' . $search . '%';
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $types .= 'sss';
}
$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$siswa_list = $stmt->get_result();

$selected = null;
while ($row = $siswa_list->fetch_assoc()) {
    if ($selected === null) $selected = $row;
    if ($siswa_id > 0 && (int)$row['id'] === $siswa_id) $selected = $row;
}
$siswa_list->data_seek(0);

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.bio-hero { background: linear-gradient(135deg,#0f172a,#1d4ed8,#60a5fa); border-radius:20px; padding:1.5rem 1.8rem; color:#fff; margin-bottom:1rem; }
.bio-card { border:1px solid #e5e7eb; border-radius:16px; box-shadow:0 4px 18px rgba(15,23,42,.06); }
.bio-sheet { position:relative; background:#fff; border:1px solid #111827; padding:28px 34px; min-height:275mm; color:#111; font-family:Arial,sans-serif; }
.bio-sheet-head { text-align:center; border-bottom:2px solid #111; padding-bottom:10px; margin-bottom:14px; }
.bio-sheet-head h4 { margin:0; font-size:16px; font-weight:700; text-transform:uppercase; }
.bio-sheet-head p { margin:3px 0 0; font-size:12px; }
.bio-table { width:100%; border-collapse:collapse; font-size:12px; }
.bio-table th, .bio-table td { border:1px solid #555; padding:5px 7px; vertical-align:top; }
.bio-table th { width:34px; text-align:center; font-weight:700; }
.bio-table td:nth-child(2) { width:36%; font-weight:600; }
.bio-table td:nth-child(3) { width:46%; }
.bio-section td { background:#e5e7eb; font-weight:700 !important; }
.bio-photo-row { display:flex; justify-content:flex-end; margin-top:12px; min-height:113px; padding-right:35px; }
.bio-photo { width:85px; height:113px; border:1px solid #555; display:flex; align-items:center; justify-content:center; text-align:center; font-size:10px; background:#fff; }
.bio-sign { width:260px; margin-left:auto; text-align:center; font-size:12px; line-height:1.5; padding-top:18px; }
.bio-sign .name { margin-top:52px; font-weight:700; text-decoration:underline; }
@media print { @page { size:215mm 330mm; margin:12mm; } body { background:#fff !important; } .no-print, .sidebar, .topbar, footer { display:none !important; } .main-content { margin:0 !important; padding:0 !important; } .bio-card { border:0; box-shadow:none; } .bio-sheet { border:0; padding:0; min-height:275mm; } }
</style>

<div class="bio-hero d-flex justify-content-between align-items-center gap-3">
    <div>
        <h4 class="mb-1"><i class="bi bi-person-vcard me-2"></i>Biodata Siswa</h4>
        <div class="opacity-75">Data peserta didik untuk kebutuhan rapor</div>
    </div>
    <?php if ($selected): ?>
    <button type="button" class="btn btn-light no-print" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    <?php endif; ?>
</div>

<div class="card bio-card mb-3 no-print">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Kelas</label>
                <select name="kelas" class="form-select">
                    <option value="0">Semua kelas</option>
                    <?php while ($kelas = $rombels->fetch_assoc()): ?>
                    <option value="<?= (int)$kelas['id'] ?>" <?= $kelas_id === (int)$kelas['id'] ? 'selected' : '' ?>><?= e($kelas['nama_kelas']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Cari siswa</label>
                <input type="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Nama, NIS, atau NISN">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Cari</button>
                <a href="<?= base_url('/pages/rapor/biodata.php') ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4 no-print">
        <div class="card bio-card">
            <div class="card-header bg-white fw-bold"><i class="bi bi-people me-2"></i>Daftar Siswa</div>
            <div class="list-group list-group-flush" style="max-height:560px;overflow:auto">
                <?php while ($row = $siswa_list->fetch_assoc()): ?>
                <a class="list-group-item list-group-item-action <?= $selected && (int)$selected['id'] === (int)$row['id'] ? 'active' : '' ?>" href="<?= base_url('/pages/rapor/biodata.php?' . http_build_query(['kelas' => $kelas_id, 'search' => $search, 'id' => $row['id']])) ?>">
                    <div class="fw-semibold"><?= e($row['nama_lengkap']) ?></div>
                    <small><?= e($row['nama_kelas'] ?? '-') ?> · NISN <?= e($row['nisn'] ?? '-') ?></small>
                </a>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <?php if (!$selected): ?>
            <div class="card bio-card"><div class="card-body text-center text-muted py-5">Data siswa tidak ditemukan.</div></div>
        <?php else: ?>
        <div class="bio-sheet">
            <div class="bio-sheet-head">
                <h4>Keterangan Tentang Diri Peserta Didik</h4>
                <p><?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></p>
            </div>
            <table class="bio-table">
                <tr><th>1</th><td>Nama Peserta Didik (Lengkap)</td><td><?= e($selected['nama_lengkap']) ?></td></tr>
                <tr><th>2</th><td>Nomor Induk</td><td><?= e($selected['nis'] ?: '-') ?></td></tr>
                <tr><th>3</th><td>Tempat Tanggal Lahir</td><td><?= e($selected['tempat_lahir'] ?: '-') ?>, <?= $selected['tanggal_lahir'] ? e(format_tanggal($selected['tanggal_lahir'], 'd M Y')) : '-' ?></td></tr>
                <tr><th>4</th><td>Jenis Kelamin</td><td><?= ($selected['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
                <tr><th>5</th><td>Agama</td><td><?= e($selected['agama'] ?: '-') ?></td></tr>
                <tr><th>6</th><td>Status dalam keluarga</td><td><?= e($selected['status_keluarga'] ?: '-') ?></td></tr>
                <tr><th>7</th><td>Anak ke-</td><td><?= e($selected['anak_ke'] ?: '-') ?></td></tr>
                <tr><th>8</th><td>Alamat Peserta Didik</td><td><?= nl2br(e($selected['alamat'] ?: '-')) ?></td></tr>
                <tr><th>9</th><td>Nomor Telepon Rumah</td><td><?= e($selected['no_hp'] ?: '-') ?></td></tr>
                <tr><th>10</th><td>Sekolah Asal</td><td><?= e($selected['sekolah_asal'] ?: '-') ?></td></tr>
                <tr><th>11</th><td>Diterima di sekolah ini</td><td><div>a. Di kelas: <?= e($selected['diterima_kelas'] ?: '-') ?></div><div>b. Pada tanggal: <?= $selected['tanggal_diterima'] ? e(format_tanggal($selected['tanggal_diterima'], 'd M Y')) : '-' ?></div></td></tr>
                <tr class="bio-section"><td colspan="3">12. Nama Orang Tua</td></tr>
                <tr><th>a.</th><td>Ayah</td><td><?= e(($selected['nama_ayah'] ?? '') ?: ($selected['nama_ortu'] ?? '-')) ?></td></tr>
                <tr><th>b.</th><td>Ibu</td><td><?= e($selected['nama_ibu'] ?? '-') ?></td></tr>
                <tr><th>13</th><td>Alamat Orangtua</td><td><?= nl2br(e(($selected['alamat_ortu'] ?? '') ?: ($selected['alamat'] ?? '-'))) ?></td></tr>
                <tr><th>14</th><td>Nomor Telepon Rumah</td><td><?= e($selected['no_hp_ortu'] ?: '-') ?></td></tr>
                <tr><th>15</th><td>Pekerjaan Orang Tua</td><td><div>a. Ayah: <?= e($selected['pekerjaan_ayah'] ?? '-') ?></div><div>b. Ibu: <?= e($selected['pekerjaan_ibu'] ?? '-') ?></div></td></tr>
            </table>
            <div class="bio-photo-row"><div class="bio-photo">Pas foto<br>3 x 4</div></div>
            <div class="bio-sign">
                <?= e($sekolah['kota'] ?? '-') ?>, <?= date('d F Y') ?><br>
                Kepala <?= e($sekolah['nama_sekolah'] ?? 'Sekolah') ?>
                <div class="name"><?= e($sekolah['kepala_sekolah'] ?? '-') ?></div>
                NIP. <?= e($sekolah['nip_kepsek'] ?? '-') ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
