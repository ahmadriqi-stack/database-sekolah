<?php
$page_title = 'Data Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$is_admin = get_user_role() === 'admin';

// Filter
$filter_kelas = intval($_GET['kelas'] ?? 0);
$search = $_GET['search'] ?? '';

// Query
$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE 1=1";
$params = [];
if (!$is_admin) {
    $sql .= " AND r.wali_kelas_id = ?";
    $params[] = intval(get_current_guru_id());
    $types = 'i';
} else {
    $types = '';
}

if ($filter_kelas) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($search) {
    $sql .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
    $search_wildcard = "%$search%";
    $params[] = $search_wildcard;
    $params[] = $search_wildcard;
    $params[] = $search_wildcard;
    $types .= 'sss';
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

// Daftar rombel untuk filter
if ($is_admin) {
    $rombels = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $rombels = $conn->prepare("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $guru_id = intval(get_current_guru_id());
    $rombels->bind_param('i', $guru_id);
    $rombels->execute();
    $rombels = $rombels->get_result();
}

// Stats — efficient COUNT query terpisah
$total_siswa = $result->num_rows;
$genderSql = "SELECT jenis_kelamin, COUNT(*) as jml FROM siswa GROUP BY jenis_kelamin";
$genderResult = $conn->query($genderSql);
$laki = 0;
$perempuan = 0;
while ($g = $genderResult->fetch_assoc()) {
    if ($g['jenis_kelamin'] === 'L') $laki = intval($g['jml']);
    else $perempuan = intval($g['jml']);
}

require_once __DIR__ . '/../../includes/header.php';

// Avatar color palette
$avatarColors = [
    ['#3b82f6','#2563eb'], // blue
    ['#8b5cf6','#7c3aed'], // purple
    ['#ec4899','#db2777'], // pink
    ['#10b981','#059669'], // green
    ['#f59e0b','#d97706'], // amber
    ['#ef4444','#dc2626'], // red
    ['#06b6d4','#0891b2'], // cyan
    ['#84cc16','#65a30d'], // lime
];
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Data Siswa — Premium Redesign
   ═══════════════════════════════════════ */

/* ── Hero ── */
.siswa-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 30%, #2563eb 70%, #3b82f6 100%);
    border-radius: 20px; padding: 1.6rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(37,99,235,0.35);
}
.siswa-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    border-radius: 50%;
}
.siswa-hero::after {
    content: ''; position: absolute; bottom: -60px; left: 15%;
    width: 180px; height: 180px;
    background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 70%);
    border-radius: 50%;
}
.siswa-hero h4 { font-size: 1.25rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; letter-spacing: -0.3px; }
.siswa-hero p { font-size: 0.8rem; opacity: 0.8; margin-bottom: 0; position: relative; z-index: 1; }
.siswa-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.18);
}
.siswa-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    padding: 0.45rem 1rem; border: 1.5px solid rgba(255,255,255,0.35);
    transition: all 0.25s ease; backdrop-filter: blur(6px);
}
.siswa-hero .hero-actions .btn:hover {
    background: #fff; color: #0f172a; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* ── Stat Cards ── */
.siswa-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.8rem; margin-bottom: 1rem; }
.siswa-stat {
    background: #fff; border-radius: 14px; padding: 1rem 1.1rem;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 0.8rem;
    transition: all 0.25s ease; position: relative; overflow: hidden;
}
.siswa-stat:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
.siswa-stat .stat-icon {
    width: 44px; height: 44px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; flex-shrink: 0;
}
.siswa-stat .stat-value { font-size: 1.5rem; font-weight: 800; line-height: 1; color: #0f172a; }
.siswa-stat .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.3px; }

/* ── Toolbar ── */
.siswa-toolbar {
    background: #fff; border-radius: 14px; padding: 0.9rem 1.2rem;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    margin-bottom: 1rem; display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;
}
.siswa-toolbar .form-control, .siswa-toolbar .form-select {
    border-radius: 10px; border: 1.5px solid #e2e8f0;
    font-size: 0.8rem; padding: 0.5rem 0.8rem; background: #f8fafc;
    transition: all 0.2s ease;
}
.siswa-toolbar .form-control:focus, .siswa-toolbar .form-select:focus {
    border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.1); background: #fff;
}
.siswa-toolbar .btn { border-radius: 10px; font-size: 0.78rem; font-weight: 600; padding: 0.5rem 1rem; }
.siswa-toolbar .toolbar-count {
    font-size: 0.75rem; color: #64748b; margin-left: auto;
    background: #f1f5f9; padding: 0.3em 0.7em; border-radius: 8px; font-weight: 600;
}

/* ── Table Card ── */
.siswa-table-wrap {
    background: #fff; border-radius: 14px; overflow: hidden;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
}
.siswa-table { width: 100%; font-size: 0.78rem; margin-bottom: 0; border-collapse: collapse; }
.siswa-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b; background: #f8fafc;
    padding: 0.7rem 0.7rem; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap; position: sticky; top: 0; z-index: 2;
}
.siswa-table tbody td {
    padding: 0.55rem 0.7rem; border-bottom: 1px solid #f1f5f9;
    vertical-align: middle; transition: background 0.15s ease;
}
.siswa-table tbody tr:hover td { background: #f0f7ff; }
.siswa-table tbody tr:last-child td { border-bottom: none; }

/* ── Avatar ── */
.siswa-avatar {
    width: 34px; height: 34px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.75rem; font-weight: 700; color: #fff;
    flex-shrink: 0; border: 2px solid rgba(255,255,255,0.5);
    box-shadow: 0 2px 8px rgba(0,0,0,0.12);
    transition: transform 0.2s ease;
}
.siswa-avatar:hover { transform: scale(1.12) rotate(-3deg); }

/* ── Name link ── */
.siswa-nama { font-weight: 600; color: #0f172a; text-decoration: none; transition: color 0.2s ease; }
.siswa-nama:hover { color: #2563eb; }

/* ── Badges ── */
.badge-l { background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #1e40af; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; }
.badge-p { background: linear-gradient(135deg, #fce7f3, #fbcfe8); color: #9d174d; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; }
.badge-kelas { background: linear-gradient(135deg, #eff6ff, #dbeafe); color: #1d4ed8; font-size: 0.68rem; font-weight: 700; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-aktif { background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46; font-size: 0.68rem; font-weight: 700; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-nonaktif { background: #f1f5f9; color: #64748b; font-size: 0.68rem; font-weight: 600; padding: 0.3em 0.6em; border-radius: 6px; }

/* ── Action btns ── */
.siswa-aksi { display: flex; gap: 4px; justify-content: center; }
.siswa-aksi .btn {
    width: 30px; height: 30px; padding: 0; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem; border: 1.5px solid; transition: all 0.2s ease;
}
.siswa-aksi .btn:hover { transform: translateY(-2px); }

/* ── Row stagger ── */
.siswa-table tbody tr { opacity: 0; animation: siswaRowIn 0.35s ease forwards; }
.siswa-table tbody tr:nth-child(1) { animation-delay: 0.03s; }
.siswa-table tbody tr:nth-child(2) { animation-delay: 0.06s; }
.siswa-table tbody tr:nth-child(3) { animation-delay: 0.09s; }
.siswa-table tbody tr:nth-child(4) { animation-delay: 0.12s; }
.siswa-table tbody tr:nth-child(5) { animation-delay: 0.15s; }
.siswa-table tbody tr:nth-child(6) { animation-delay: 0.18s; }
.siswa-table tbody tr:nth-child(7) { animation-delay: 0.21s; }
.siswa-table tbody tr:nth-child(8) { animation-delay: 0.24s; }
.siswa-table tbody tr:nth-child(9) { animation-delay: 0.27s; }
.siswa-table tbody tr:nth-child(10) { animation-delay: 0.30s; }
.siswa-table tbody tr:nth-child(n+11) { animation-delay: 0.33s; }
@keyframes siswaRowIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }

/* ── Empty state ── */
.siswa-empty { padding: 3.5rem 1rem; text-align: center; }
.siswa-empty i { font-size: 3.5rem; color: #dbeafe; margin-bottom: 0.8rem; display: block; }
.siswa-empty p { color: #94a3b8; font-size: 0.88rem; margin-bottom: 0; }

/* ── Usia badge ── */
.badge-usia { background: #f8fafc; color: #475569; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.5em; border-radius: 5px; border: 1px solid #e2e8f0; }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .siswa-stats { grid-template-columns: repeat(3, 1fr); gap: 0.5rem; }
    .siswa-hero { padding: 1.2rem 1.2rem; }
    .siswa-hero .hero-actions { width: 100%; }
    .siswa-hero .hero-actions .btn { flex: 1; }
    .siswa-toolbar { padding: 0.7rem; }
}
@media (max-width: 767.98px) {
    .siswa-stats { grid-template-columns: 1fr; }
    .siswa-hero h4 { font-size: 1.05rem; }
    .siswa-hero .d-flex { flex-direction: column; gap: 0.8rem; }
    .siswa-hero .hero-actions { display: flex !important; flex-wrap: wrap; gap: 0.4rem; }
    .siswa-hero .hero-actions .btn { font-size: 0.7rem; padding: 0.4rem 0.7rem; }
    .siswa-table { font-size: 0.72rem; }
    .siswa-table thead th, .siswa-table tbody td { padding: 0.45rem 0.5rem; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="siswa-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-people-fill me-2"></i>Data Siswa</h4>
            <p>Kelola data siswa — tambah, edit, import, dan export data</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-mortarboard me-1"></i><?= $total_siswa ?> Siswa Terdaftar</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <?php if ($is_admin): ?>
                <a href="<?= base_url('/pages/siswa/import_8355.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-upload me-1"></i> Import 8355
                </a>
                <a href="<?= base_url('/pages/siswa/import.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-file-earmark-excel me-1"></i> Import
                </a>
                <a href="<?= base_url('/pages/siswa/export.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-download me-1"></i> Export
                </a>
                <?php endif; ?>
                <a href="<?= base_url('/pages/siswa/tambah.php') ?>" class="btn btn-warning">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Siswa
                </a>
                <?php if ($is_admin): ?>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#hapusSemuaModal">
                    <i class="bi bi-trash3 me-1"></i> Hapus Semua
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Stat Cards ═══ -->
<div class="siswa-stats">
    <div class="siswa-stat">
        <div class="stat-icon" style="background:#eff6ff; color:#3b82f6;"><i class="bi bi-people-fill"></i></div>
        <div>
            <div class="stat-value" id="statTotal">0</div>
            <div class="stat-label">Total Siswa</div>
        </div>
    </div>
    <div class="siswa-stat">
        <div class="stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-gender-male"></i></div>
        <div>
            <div class="stat-value" id="statLaki">0</div>
            <div class="stat-label">Laki-laki</div>
        </div>
    </div>
    <div class="siswa-stat">
        <div class="stat-icon" style="background:#fdf2f8; color:#db2777;"><i class="bi bi-gender-female"></i></div>
        <div>
            <div class="stat-value" id="statPerempuan">0</div>
            <div class="stat-label">Perempuan</div>
        </div>
    </div>
</div>

<!-- ═══ Toolbar: Filter + Search ═══ -->
<div class="siswa-toolbar">
    <form method="GET" class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
        <div style="min-width:160px;">
            <select name="kelas" class="form-select" onchange="this.form.submit()">
                <option value="">Semua Kelas</option>
                <?php while ($r = $rombels->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="input-group" style="max-width:300px;">
            <span class="input-group-text" style="background:#f1f5f9; border:1.5px solid #e2e8f0; border-right:none; border-radius:10px 0 0 10px; font-size:0.8rem; color:#94a3b8;">
                <i class="bi bi-search"></i>
            </span>
            <input type="text" name="search" class="form-control" placeholder="Cari nama, NIS, NISN..."
                   value="<?= e($search) ?>" style="border-radius:0 10px 10px 0;">
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i> Cari</button>
        <?php if ($search || $filter_kelas): ?>
            <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-x-lg"></i>
            </a>
        <?php endif; ?>
        <span class="toolbar-count"><?= $total_siswa ?> data</span>
    </form>
</div>

<!-- ═══ Table ═══ -->
<div class="siswa-table-wrap">
    <div class="table-responsive">
        <table class="siswa-table">
            <thead>
                <tr>
                    <th width="35">#</th>
                    <th width="40"></th>
                    <th>NIS</th>
                    <th>NISN</th>
                    <th>Nama Lengkap</th>
                    <th>Kelas</th>
                    <th>JK</th>
                    <th>Tempat, Tanggal Lahir</th>
                    <th>Usia</th>
                    <th>Orang Tua</th>
                    <th>Alamat</th>
                    <th class="text-center">Status</th>
                    <th class="text-center" width="90">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; while ($row = $result->fetch_assoc()):
                    $colorIdx = ($no - 1) % count($avatarColors);
                    $c1 = $avatarColors[$colorIdx][0];
                    $c2 = $avatarColors[$colorIdx][1];
                ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td>
                        <div class="siswa-avatar" style="background:linear-gradient(135deg, <?= $c1 ?>, <?= $c2 ?>);">
                            <?= e(strtoupper(mb_substr($row['nama_lengkap'], 0, 1, 'UTF-8'))) ?>
                        </div>
                    </td>
                    <td><code style="font-size:0.7rem; background:#f1f5f9; padding:0.15em 0.4em; border-radius:4px;"><?= e($row['nis'] ?? '-') ?></code></td>
                    <td><code style="font-size:0.7rem; background:#f1f5f9; padding:0.15em 0.4em; border-radius:4px;"><?= e($row['nisn'] ?? '-') ?></code></td>
                    <td><a href="detail.php?id=<?= $row['id'] ?>" class="siswa-nama"><?= e($row['nama_lengkap']) ?></a></td>
                    <td><span class="badge-kelas"><?= e($row['nama_kelas'] ?? '-') ?></span></td>
                    <td>
                        <span class="<?= $row['jenis_kelamin'] == 'L' ? 'badge-l' : 'badge-p' ?>">
                            <?= $row['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                        </span>
                    </td>
                    <td style="white-space:nowrap;">
                        <?= e($row['tempat_lahir'] ?? '-') ?>, <?= format_tanggal($row['tanggal_lahir'], 'd M Y') ?>
                    </td>
                    <td>
                        <?php if (!empty($row['tanggal_lahir'])):
                            try { $usia = (new DateTime($row['tanggal_lahir']))->diff(new DateTime())->y; ?>
                                <span class="badge-usia"><?= $usia ?> thn</span>
                        <?php } catch (Exception $e) { echo '-'; }
                        endif; ?>
                    </td>
                    <td style="max-width:110px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= e($row['nama_ortu'] ?? '') ?>"><?= e($row['nama_ortu'] ?? '-') ?></td>
                    <td style="max-width:100px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= e($row['alamat'] ?? '') ?>"><?= e($row['alamat'] ?? '-') ?></td>
                    <td class="text-center">
                        <?php if ($row['status'] == 'aktif'): ?>
                            <span class="badge-aktif"><i class="bi bi-check-circle-fill me-1"></i>Aktif</span>
                        <?php else: ?>
                            <span class="badge-nonaktif"><i class="bi bi-x-circle-fill me-1"></i><?= e(ucfirst($row['status'] ?? '')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="siswa-aksi">
                            <a href="detail.php?id=<?= $row['id'] ?>" class="btn btn-outline-info" title="Detail"><i class="bi bi-eye"></i></a>
                            <a href="edit.php?id=<?= $row['id'] ?>" class="btn btn-outline-warning" title="Edit"><i class="bi bi-pencil"></i></a>
                            <?php if ($is_admin): ?>
                            <form method="POST" action="hapus.php" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus <?= e($row['nama_lengkap']) ?>?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php if ($result->num_rows === 0): ?>
                <tr>
                    <td colspan="13">
                        <div class="siswa-empty">
                            <i class="bi bi-inbox"></i>
                            <p>Tidak ada data siswa ditemukan</p>
                            <?php if ($search || $filter_kelas): ?>
                                <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-sm btn-outline-primary mt-2">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ═══ Modal Hapus Semua Siswa ═══ -->
<div class="modal fade" id="hapusSemuaModal" tabindex="-1" aria-labelledby="hapusSemuaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="hapusSemuaModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Hapus Semua
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div style="font-size:3rem; color:#dc3545; margin-bottom:1rem;">
                    <i class="bi bi-trash3"></i>
                </div>
                <h4 class="text-danger mb-2">⚠️ PERINGATAN!</h4>
                <p class="text-muted mb-1">Anda akan menghapus <strong>SEMUAA</strong> data siswa yang terdaftar.</p>
                <p class="text-muted mb-1">Tindakan ini <strong>tidak dapat dibatalkan</strong>.</p>
                <?php if ($ta_aktif): ?>
                    <p class="text-muted mb-0">Tahun Ajaran: <strong><?= e($ta_aktif['nama']) ?></strong> (<?= e($ta_aktif['semester']) ?>)</p>
                <?php endif; ?>
                <p class="mt-3 mb-1"><strong>Total siswa yang akan dihapus:</strong> <span class="badge bg-danger" style="font-size:1rem;"><?= $total_siswa ?> siswa</span></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Batal
                </button>
                <form method="POST" action="<?= base_url('/pages/siswa/hapus_semua.php') ?>" style="display:inline;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger" onclick="return confirm('HAPUS SEMUA? Tindakan ini tidak bisa dibatalkan!')">
                        <i class="bi bi-trash3 me-1"></i> Ya, Hapus Semua
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const targets = { statTotal: <?= $total_siswa ?>, statLaki: <?= $laki ?>, statPerempuan: <?= $perempuan ?> };
    Object.entries(targets).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (!el) return;
        let cur = 0;
        const step = Math.max(1, Math.ceil(val / 25));
        const timer = setInterval(() => {
            cur += step;
            if (cur >= val) { cur = val; clearInterval(timer); }
            el.textContent = cur.toLocaleString('id-ID');
        }, 25);
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
