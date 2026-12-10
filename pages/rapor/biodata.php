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
               s.tempat_lahir, s.tanggal_lahir, s.agama, s.status_keluarga, s.anak_ke, s.foto,
               s.sekolah_asal, s.tanggal_diterima, s.diterima_kelas, s.alamat, s.alamat_ortu, s.no_hp,
               s.nama_ortu, s.nama_ayah, s.nama_ibu, s.pekerjaan_ayah, s.pekerjaan_ibu,
               s.no_hp_ortu, s.status, r.nama_kelas, r.tingkat
        FROM siswa s
        LEFT JOIN rombel r ON r.id = s.rombel_id
        WHERE s.status = 'aktif'";
$params = [];
$types = '';

// Guru non-admin hanya melihat siswa rombel yang diampunya
if (get_user_role() !== 'admin') {
    $guru_id = get_current_guru_id();
    $allowed_rombels = [];
    if ($guru_id > 0) {
        $st = $conn->prepare("SELECT DISTINCT rombel_id FROM guru_jabatan WHERE guru_id=? UNION SELECT DISTINCT rombel_id FROM guru_mapel WHERE guru_id=?");
        $st->bind_param('ii', $guru_id, $guru_id);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_row()) { $allowed_rombels[] = intval($r[0]); }
        $st->close();
    }
    if (empty($allowed_rombels)) {
        $sql .= " AND 1=0";
    } else {
        $placeholders = implode(',', array_fill(0, count($allowed_rombels), '?'));
        $sql .= " AND s.rombel_id IN ($placeholders)";
        foreach ($allowed_rombels as $rid) { $params[] = $rid; $types .= 'i'; }
    }
}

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

// Non-admin: tolak jika siswa yang dipilih bukan rombel yang diampu
if ($selected && get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($selected['rombel_id'] ?? 0))) {
    $selected = null;
}

$siswa_list ? $siswa_list->data_seek(0) : null;

$nama_ayah_tampil = trim((string)($selected['nama_ayah'] ?? ''));
$nama_ibu_tampil = trim((string)($selected['nama_ibu'] ?? ''));
if ($nama_ayah_tampil === '' && $nama_ibu_tampil === '' && !empty($selected['nama_ortu'])) {
    $nama_ortu_parts = array_map('trim', explode('/', (string)$selected['nama_ortu'], 2));
    $nama_ayah_tampil = $nama_ortu_parts[0] ?? '';
    $nama_ibu_tampil = $nama_ortu_parts[1] ?? '';
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.bio-hero { background: linear-gradient(135deg,#0f172a,#1d4ed8,#60a5fa); border-radius:20px; padding:1.5rem 1.8rem; color:#fff; margin-bottom:1rem; }
.bio-card { border:1px solid #e5e7eb; border-radius:16px; box-shadow:0 4px 18px rgba(15,23,42,.06); }
.bio-sheet { position:relative; background:#fff; border:0; padding:30mm 24mm 18mm; min-height:275mm; color:#111; font-family:Arial,sans-serif; }
.bio-sheet-head { text-align:center; margin-bottom:24px; }
.bio-sheet-head .school-name, .bio-sheet-head .school-address, .bio-sheet-head p { display:none; }
.bio-sheet-head h4 { margin:0; font-size:16px; font-weight:700; text-transform:uppercase; }
.bio-table { width:100%; table-layout:fixed; border-collapse:collapse; font-size:12px; line-height:1.5; }
.bio-table th, .bio-table td { border:0; padding:2px 0; vertical-align:top; }
.bio-table th { width:34px; text-align:left; font-weight:400; }
.bio-table td:nth-child(2) { width:42%; padding-right:10px; }
.bio-table td:nth-child(2)::after { content: ':'; float:right; }
.bio-table .bio-subitem { padding-left:18px; }
.bio-section td { padding-top:4px; }
.bio-photo-row { display:grid; grid-template-columns:1fr 190px; align-items:start; margin-top:30px; min-height:113px; padding-right:0; }
.bio-photo { width:85px; height:113px; justify-self:center; align-self:start; border:1px solid #999; display:flex; align-items:center; justify-content:center; text-align:center; font-size:10px; background:#fff; overflow:hidden; }
.bio-photo img { width:100%; height:100%; object-fit:cover; }
.bio-sign { width:190px; justify-self:end; align-self:start; transform:none; text-align:left; font-size:12px; line-height:1.45; }
.bio-sign .name { margin-top:58px; font-weight:700; text-decoration:underline; }
@media print {
    @page { size:215mm 330mm; margin:12mm; }
    body { background:#fff !important; }
    .no-print, .sidebar, .topbar, footer { display:none !important; }
    .main-content { margin:0 !important; padding:0 !important; }
    .bio-card { border:0; box-shadow:none; }
    .bio-sheet { border:0; padding:0; min-height:275mm; }
    .bio-table, .bio-photo-row { page-break-inside:avoid; }
}
</style>

<div class="bio-hero d-flex justify-content-end align-items-center gap-3">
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
                <div class="school-name"><?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></div>
                <div class="school-address"><?= e($sekolah['alamat'] ?? $sekolah['alamat_sekolah'] ?? '') ?></div>
                <h4>Keterangan Tentang Diri Peserta Didik</h4>
                <p><?= e($selected['nama_kelas'] ?? '') ?></p>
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
                <tr><th>11</th><td>Diterima di sekolah ini</td><td></td></tr>
                <tr><th></th><td class="bio-subitem">Di kelas</td><td><?= e($selected['diterima_kelas'] ?: '-') ?></td></tr>
                <tr><th></th><td class="bio-subitem">Pada tanggal</td><td><?= $selected['tanggal_diterima'] ? e(format_tanggal($selected['tanggal_diterima'], 'd F Y')) : '-' ?></td></tr>
                <tr class="bio-section"><th>12</th><td>Nama Orang Tua</td><td></td></tr>
                <tr><th></th><td class="bio-subitem">a. Ayah</td><td><?= e($nama_ayah_tampil ?: '-') ?></td></tr>
                <tr><th></th><td class="bio-subitem">b. Ibu</td><td><?= e($nama_ibu_tampil ?: '-') ?></td></tr>
                <tr><th>13</th><td>Alamat Orangtua</td><td><?= nl2br(e(($selected['alamat_ortu'] ?? '') ?: ($selected['alamat'] ?? '-'))) ?></td></tr>
                <tr><th>14</th><td>Nomor Telepon Rumah</td><td><?= e($selected['no_hp_ortu'] ?: '-') ?></td></tr>
                <tr class="bio-section"><th>15</th><td>Pekerjaan Orang Tua</td><td></td></tr>
                <tr><th></th><td class="bio-subitem">a. Ayah</td><td><?= e(trim((string)($selected['pekerjaan_ayah'] ?? '')) ?: '-') ?></td></tr>
                <tr><th></th><td class="bio-subitem">b. Ibu</td><td><?= e(trim((string)($selected['pekerjaan_ibu'] ?? '')) ?: '-') ?></td></tr>
            </table>
            <div class="bio-photo-row"><div class="bio-photo"><?php if (!empty($selected['foto'])): ?><img src="<?= e(base_url('/uploads/siswa/' . basename($selected['foto']))) ?>" alt="Pas foto siswa"><?php else: ?>Pas foto<br>3 x 4<?php endif; ?></div></div>
            <div class="bio-sign">
                <?= e($sekolah['kota'] ?? 'Kota Bekasi') ?>, <?= date('d F Y') ?><br>
                Kepala <?= e($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?>
                <div class="name"><?= e($sekolah['kepala_sekolah'] ?? '-') ?></div>
                NIP. <?= e($sekolah['nip_kepsek'] ?? '-') ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
