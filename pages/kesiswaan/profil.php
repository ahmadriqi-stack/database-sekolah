<?php
$page_title = 'Data & Profil Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

$filter_kelas = intval($_GET['kelas'] ?? 0);
$filter_status = $_GET['status'] ?? 'aktif';
$search = $_GET['search'] ?? '';

$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE 1=1";
$params = [];
$types = '';
if (get_user_role() !== 'admin') { $sql .= " AND r.wali_kelas_id=?"; $params[] = get_current_guru_id(); $types .= 'i'; }
if ($filter_kelas) { $sql .= " AND s.rombel_id = ?"; $params[] = $filter_kelas; $types .= 'i'; }
if ($filter_status) { $sql .= " AND s.status = ?"; $params[] = $filter_status; $types .= 's'; }
if ($search) {
    $sql .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
    $sw = "%$search%"; $params[] = $sw; $params[] = $sw; $params[] = $sw; $types .= 'sss';
}
$sql .= " ORDER BY r.tingkat ASC, r.nama_kelas ASC, s.nama_lengkap ASC";
if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}
$total_hasil = $result->num_rows;
$kelas_list = get_user_role() === 'admin'
    ? $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas")
    : $conn->query("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=" . intval(get_current_guru_id()) . " ORDER BY tingkat, nama_kelas");

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-person-vcard me-2"></i>Data &amp; Profil Siswa</h4>
        <p>Master data siswa, mutasi, dan organisasi siswa</p>
    </div>

    <div class="ks-glass mb-4">
        <div class="card-body" style="padding:1rem 1.4rem;">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label mb-0" style="font-size:.72rem;">Kelas</label>
                    <select name="kelas" class="form-select form-select-sm">
                        <option value="">Semua Kelas</option>
                        <?php while ($k = $kelas_list->fetch_assoc()): ?>
                            <option value="<?= $k['id'] ?>" <?= $filter_kelas == $k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-0" style="font-size:.72rem;">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="aktif" <?= $filter_status == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="lulus" <?= $filter_status == 'lulus' ? 'selected' : '' ?>>Lulus</option>
                        <option value="keluar" <?= $filter_status == 'keluar' ? 'selected' : '' ?>>Keluar</option>
                        <option value="" <?= $filter_status == '' ? 'selected' : '' ?>>Semua</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-0" style="font-size:.72rem;">Cari</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Nama / NIS / NISN…" value="<?= e($search) ?>">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Tampilkan</button>
                    <a href="<?= base_url('/pages/kesiswaan/mutasi.php') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left-right me-1"></i> Mutasi</a>
                </div>
            </form>
        </div>
    </div>

    <div class="ks-glass">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-table me-2"></i>Daftar Siswa</span>
            <span class="badge bg-secondary" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $total_hasil ?> data</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>No</th><th>NIS</th><th>NISN</th><th>Nama</th><th>Kelas</th><th>L/P</th><th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total_hasil === 0): ?>
                            <tr><td colspan="7" class="text-center py-4" style="color:#64748b;">Tidak ada data</td></tr>
                        <?php else: $no = 1; while ($s = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= e($s['nis'] ?? '-') ?></td>
                                <td><?= e($s['nisn'] ?? '-') ?></td>
                                <td style="font-weight:500;"><?= e($s['nama_lengkap']) ?></td>
                                <td><?= e($s['nama_kelas'] ?? '-') ?></td>
                                <td><?= e($s['jenis_kelamin'] ?? '-') ?></td>
                                <td><span class="badge bg-<?= $s['status'] == 'aktif' ? 'success' : ($s['status'] == 'lulus' ? 'primary' : 'secondary') ?>"><?= e($s['status']) ?></span></td>
                            </tr>
                        <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
