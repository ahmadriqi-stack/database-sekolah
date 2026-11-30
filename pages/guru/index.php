<?php
$page_title = 'Data Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$is_admin = (get_user_role() === 'admin');
// Referensi guru milik user login (untuk gate tombol edit diri sendiri)
$my_guru_id = 0;
if (!$is_admin) {
    $stmt_u = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
    $stmt_u->bind_param("i", $_SESSION['user_id']);
    $stmt_u->execute();
    $urow = $stmt_u->get_result()->fetch_assoc();
    $stmt_u->close();
    $my_guru_id = intval($urow['referensi_id'] ?? 0);
}

$search = $_GET['search'] ?? '';
$sql = "SELECT *, nip AS niy FROM guru WHERE nip NOT LIKE 'SYSTEM-%'";
if ($search) {
    $searchWildcard = "%$search%";
    $sql .= " AND (nama_lengkap LIKE ? OR nip LIKE ? OR mata_kuliah LIKE ? OR niy LIKE ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssss", $searchWildcard, $searchWildcard, $searchWildcard, $searchWildcard);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql . " ORDER BY nama_lengkap ASC");
}

// Stats
$total_guru = $result->num_rows;
$aktif = 0;
$nonaktif = 0;
$temp = $result;
while ($r = $temp->fetch_assoc()) {
    if ($r['status'] == 'aktif') $aktif++; else $nonaktif++;
}
$result->data_seek(0);

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

require_once __DIR__ . '/../../includes/header.php';

$avatarColors = [
    ['#10b981','#059669'], // green
    ['#3b82f6','#2563eb'], // blue
    ['#8b5cf6','#7c3aed'], // purple
    ['#f59e0b','#d97706'], // amber
    ['#ec4899','#db2777'], // pink
    ['#ef4444','#dc2626'], // red
    ['#06b6d4','#0891b2'], // cyan
    ['#84cc16','#65a30d'], // lime
];
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Data Guru — Glossy Glassmorphism
   ═══════════════════════════════════════ */

/* ── Hero ── */
.guru-hero {
    background: linear-gradient(135deg, rgba(6,78,59,0.6) 0%, rgba(4,120,87,0.55) 30%, rgba(16,185,129,0.5) 70%, rgba(52,211,153,0.45) 100%);
    backdrop-filter: blur(24px) saturate(1.4);
    -webkit-backdrop-filter: blur(24px) saturate(1.4);
    border-radius: 24px; padding: 1.8rem 2.2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.4rem;
    box-shadow: 0 8px 32px rgba(16,185,129,0.35), inset 0 1px 0 rgba(255,255,255,0.2);
    border: 1px solid rgba(255,255,255,0.18);
}
.guru-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    border-radius: 50%;
}
.guru-hero::after {
    content: ''; position: absolute; bottom: -60px; left: 15%;
    width: 180px; height: 180px;
    background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
    border-radius: 50%;
}
.guru-hero h4 { font-size: 1.25rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; letter-spacing: -0.3px; }
.guru-hero p { font-size: 0.8rem; opacity: 0.85; margin-bottom: 0; position: relative; z-index: 1; }
.guru-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.2);
}
.guru-hero .hero-actions .btn {
    border-radius: 12px; font-size: 0.75rem; font-weight: 600;
    padding: 0.45rem 1rem; border: 1.5px solid rgba(255,255,255,0.35);
    transition: all 0.25s ease; backdrop-filter: blur(6px);
    background: rgba(255,255,255,0.1);
}
.guru-hero .hero-actions .btn:hover {
    background: rgba(255,255,255,0.95); color: #064e3b; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* ── Stat Cards ── */
.guru-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 1.2rem; }
.guru-stat {
    background: rgba(255,255,255,0.45); backdrop-filter: blur(20px) saturate(1.3);
    -webkit-backdrop-filter: blur(20px) saturate(1.3);
    border-radius: 18px; padding: 1.1rem 1.2rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06), inset 0 1px 0 rgba(255,255,255,0.6);
    border: 1px solid rgba(255,255,255,0.35);
    display: flex; align-items: center; gap: 0.9rem;
    transition: all 0.3s ease; position: relative; overflow: hidden;
}
.guru-stat::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.8), transparent);
}
.guru-stat:hover { transform: translateY(-4px); box-shadow: 0 8px 30px rgba(0,0,0,0.1), inset 0 1px 0 rgba(255,255,255,0.6); }
.guru-stat .stat-icon {
    width: 48px; height: 48px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.2rem; flex-shrink: 0;
    background: rgba(255,255,255,0.5); backdrop-filter: blur(8px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}
.guru-stat .stat-value { font-size: 1.6rem; font-weight: 800; line-height: 1; color: #0f172a; }
.guru-stat .stat-label { font-size: 0.68rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3px; }

/* ── Toolbar ── */
.guru-toolbar {
    background: rgba(255,255,255,0.45); backdrop-filter: blur(20px) saturate(1.3);
    -webkit-backdrop-filter: blur(20px) saturate(1.3);
    border-radius: 18px; padding: 1rem 1.3rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06), inset 0 1px 0 rgba(255,255,255,0.6);
    border: 1px solid rgba(255,255,255,0.35);
    margin-bottom: 1.2rem; display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;
}
.guru-toolbar .form-control {
    border-radius: 12px; border: 1.5px solid rgba(226,232,240,0.8);
    font-size: 0.8rem; padding: 0.5rem 0.9rem; background: rgba(248,250,252,0.8);
    backdrop-filter: blur(8px); transition: all 0.2s ease;
}
.guru-toolbar .form-control:focus {
    border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,0.15); background: #fff;
}
.guru-toolbar .btn { border-radius: 12px; font-size: 0.78rem; font-weight: 600; padding: 0.5rem 1rem; }
.guru-toolbar .toolbar-count {
    font-size: 0.75rem; color: #64748b; margin-left: auto;
    background: rgba(241,245,249,0.8); padding: 0.3em 0.7em; border-radius: 8px; font-weight: 600;
    border: 1px solid rgba(226,232,240,0.6);
}

/* ── Table Card ── */
.guru-table-wrap {
    background: rgba(255,255,255,0.45); backdrop-filter: blur(20px) saturate(1.3);
    -webkit-backdrop-filter: blur(20px) saturate(1.3);
    border-radius: 18px; overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06), inset 0 1px 0 rgba(255,255,255,0.6);
    border: 1px solid rgba(255,255,255,0.35);
}
.guru-table { width: 100%; font-size: 0.78rem; margin-bottom: 0; border-collapse: collapse; }
.guru-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b; background: rgba(248,250,252,0.8);
    padding: 0.75rem 0.7rem; border-bottom: 2px solid rgba(226,232,240,0.8);
    white-space: nowrap; position: sticky; top: 0; z-index: 2;
    backdrop-filter: blur(8px);
}
.guru-table tbody td {
    padding: 0.6rem 0.7rem; border-bottom: 1px solid rgba(241,245,249,0.8);
    vertical-align: middle; transition: background 0.15s ease;
}
.guru-table tbody tr:hover td { background: rgba(240,253,244,0.6); }
.guru-table tbody tr:last-child td { border-bottom: none; }

/* ── Avatar ── */
.guru-avatar {
    width: 36px; height: 36px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.75rem; font-weight: 700; color: #fff;
    flex-shrink: 0; border: 2px solid rgba(255,255,255,0.6);
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    transition: transform 0.2s ease;
}
.guru-avatar:hover { transform: scale(1.12) rotate(-3deg); }
.guru-avatar-img {
    width: 36px; height: 36px; border-radius: 12px;
    object-fit: cover; border: 2px solid rgba(226,232,240,0.8);
    flex-shrink: 0; transition: all 0.2s ease;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
}
.guru-avatar-img:hover { border-color: #10b981; transform: scale(1.1); }

/* ── Name link ── */
.guru-nama { font-weight: 600; color: #0f172a; text-decoration: none; transition: color 0.2s ease; }
.guru-nama:hover { color: #10b981; }

/* ── Badges ── */
.badge-l { background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #1e40af; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; }
.badge-p { background: linear-gradient(135deg, #fce7f3, #fbcfe8); color: #9d174d; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; }
.badge-mapel { background: linear-gradient(135deg, #ecfdf5, #d1fae5); color: #065f46; font-size: 0.68rem; font-weight: 600; padding: 0.3em 0.6em; border-radius: 6px; border: 1px solid #a7f3d0; }
.badge-aktif { background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46; font-size: 0.68rem; font-weight: 700; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-nonaktif { background: #f1f5f9; color: #64748b; font-size: 0.68rem; font-weight: 600; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-usia { background: #f8fafc; color: #475569; font-size: 0.68rem; font-weight: 600; padding: 0.25em 0.5em; border-radius: 5px; border: 1px solid #e2e8f0; }

/* ── Action btns ── */
.guru-aksi { display: flex; gap: 4px; justify-content: center; }
.guru-aksi .btn {
    width: 32px; height: 32px; padding: 0; border-radius: 10px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem; border: 1.5px solid; transition: all 0.2s ease;
    background: rgba(255,255,255,0.5); backdrop-filter: blur(4px);
}
.guru-aksi .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }

/* ── Row stagger ── */
.guru-table tbody tr { opacity: 0; animation: guruRowIn 0.35s ease forwards; }
.guru-table tbody tr:nth-child(1) { animation-delay: 0.03s; }
.guru-table tbody tr:nth-child(2) { animation-delay: 0.06s; }
.guru-table tbody tr:nth-child(3) { animation-delay: 0.09s; }
.guru-table tbody tr:nth-child(4) { animation-delay: 0.12s; }
.guru-table tbody tr:nth-child(5) { animation-delay: 0.15s; }
.guru-table tbody tr:nth-child(6) { animation-delay: 0.18s; }
.guru-table tbody tr:nth-child(7) { animation-delay: 0.21s; }
.guru-table tbody tr:nth-child(8) { animation-delay: 0.24s; }
.guru-table tbody tr:nth-child(9) { animation-delay: 0.27s; }
.guru-table tbody tr:nth-child(10) { animation-delay: 0.30s; }
.guru-table tbody tr:nth-child(n+11) { animation-delay: 0.33s; }
@keyframes guruRowIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }

/* ── Empty state ── */
.guru-empty { padding: 3.5rem 1rem; text-align: center; }
.guru-empty i { font-size: 3.5rem; color: #d1fae5; margin-bottom: 0.8rem; display: block; }
.guru-empty p { color: #94a3b8; font-size: 0.88rem; margin-bottom: 0; }

/* ── Disabled btn ── */
#btnDoHapus:disabled { opacity: 0.45 !important; cursor: not-allowed !important; transform: none !important; }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .guru-stats { grid-template-columns: repeat(3, 1fr); gap: 0.6rem; }
    .guru-hero { padding: 1.3rem 1.3rem; }
    .guru-hero .hero-actions { width: 100%; }
    .guru-hero .hero-actions .btn { flex: 1; }
}
@media (max-width: 767.98px) {
    .guru-stats { grid-template-columns: 1fr; }
    .guru-hero h4 { font-size: 1.05rem; }
    .guru-hero .d-flex { flex-direction: column; gap: 0.8rem; }
    .guru-hero .hero-actions { display: flex !important; flex-wrap: wrap; gap: 0.4rem; }
    .guru-hero .hero-actions .btn { font-size: 0.7rem; padding: 0.4rem 0.7rem; }
    .guru-table { font-size: 0.72rem; }
    .guru-table thead th, .guru-table tbody td { padding: 0.45rem 0.5rem; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="guru-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-person-badge-fill me-2"></i>Data Guru</h4>
            <p>Kelola data guru — tambah, edit, dan hapus informasi guru</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-person-badge me-1"></i><?= $total_guru ?> Guru Terdaftar</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/guru/import.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-upload me-1"></i> Import
                </a>
                <a href="<?= base_url('/pages/guru/cetak.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-credit-card me-1"></i> Cetak Kartu
                </a>
                <a href="<?= base_url('/pages/guru/akun.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-key me-1"></i> Akun Login
                </a>
                <a href="<?= base_url('/pages/guru/tambah.php') ?>" class="btn btn-warning">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Guru
                </a>
                <?php if ($is_admin): ?>
                <button type="button" class="btn btn-outline-success" onclick="confirmAktifkanSemua()" style="border-radius:10px; font-size:0.75rem; font-weight:600; padding:0.45rem 1rem;">
                    <i class="bi bi-play-circle-fill me-1"></i> Aktifkan Semua
                </button>
                <button type="button" class="btn btn-danger" onclick="confirmHapusSemua()" style="border-radius:10px; font-size:0.75rem; font-weight:600; padding:0.45rem 1rem;">
                    <i class="bi bi-trash3-fill me-1"></i> Hapus Semua
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Stat Cards ═══ -->
<div class="guru-stats">
    <div class="guru-stat">
        <div class="stat-icon" style="background:#ecfdf5; color:#10b981;"><i class="bi bi-people-fill"></i></div>
        <div>
            <div class="stat-value" id="statTotal">0</div>
            <div class="stat-label">Total Guru</div>
        </div>
    </div>
    <div class="guru-stat">
        <div class="stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-check-circle-fill"></i></div>
        <div>
            <div class="stat-value" id="statAktif">0</div>
            <div class="stat-label">Aktif</div>
        </div>
    </div>
    <div class="guru-stat">
        <div class="stat-icon" style="background:#fef2f2; color:#ef4444;"><i class="bi bi-pause-circle-fill"></i></div>
        <div>
            <div class="stat-value" id="statNonaktif">0</div>
            <div class="stat-label">Nonaktif</div>
        </div>
    </div>
</div>

<!-- ═══ Toolbar: Search ═══ -->
<div class="guru-toolbar">
    <form method="GET" class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
        <div class="input-group" style="max-width:350px;">
            <span class="input-group-text" style="background:#f1f5f9; border:1.5px solid #e2e8f0; border-right:none; border-radius:10px 0 0 10px; font-size:0.8rem; color:#94a3b8;">
                <i class="bi bi-search"></i>
            </span>
            <input type="text" name="search" class="form-control" placeholder="Cari nama, NIY, atau mata pelajaran..."
                   value="<?= e($search) ?>" style="border-radius:0 10px 10px 0;">
        </div>
        <button type="submit" class="btn btn-success"><i class="bi bi-search me-1"></i> Cari</button>
        <?php if ($search): ?>
            <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                <i class="bi bi-x-lg"></i>
            </a>
        <?php endif; ?>
        <span class="toolbar-count"><?= $total_guru ?> data</span>
    </form>
</div>

<!-- ═══ Table ═══ -->
<div class="guru-table-wrap">
    <div class="table-responsive">
        <table class="guru-table">
            <thead>
                <tr>
                    <th width="35">#</th>
                    <th width="40"></th>
                    <th>NIY</th>
                    <th>Nama Lengkap</th>
                    <th>JK</th>
                    <th>Tempat, Tanggal Lahir</th>
                    <th>Usia</th>
                    <th>Mata Pelajaran</th>
                    <th>Pendidikan</th>
                    <th>Alamat</th>
                    <th>No. HP</th>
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
                        <?php if (!empty($row['foto']) && file_exists(__DIR__ . '/../../' . $row['foto'])): ?>
                            <img src="<?= base_url('/' . $row['foto']) ?>" alt="Foto" class="guru-avatar-img">
                        <?php else: ?>
                            <div class="guru-avatar" style="background:linear-gradient(135deg, <?= $c1 ?>, <?= $c2 ?>);">
                                <?= e(strtoupper(mb_substr($row['nama_lengkap'], 0, 1, 'UTF-8'))) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><code style="font-size:0.7rem; background:#f1f5f9; padding:0.15em 0.4em; border-radius:4px;"><?= e($row['niy'] ?? $row['nip'] ?? '-') ?></code></td>
                    <td><a href="detail.php?id=<?= $row['id'] ?>" class="guru-nama"><?= e($row['nama_lengkap']) ?></a></td>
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
                    <td><span class="badge-mapel"><?= e($row['mata_kuliah'] ?? '-') ?></span></td>
                    <td style="white-space:nowrap;"><?= e($row['pendidikan'] ?? '-') ?></td>
                    <td style="max-width:110px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= e($row['alamat'] ?? '') ?>"><?= e($row['alamat'] ?? '-') ?></td>
                    <td style="white-space:nowrap;"><?= e($row['no_hp'] ?? '-') ?></td>
                    <td class="text-center">
                        <?php if ($row['status'] == 'aktif'): ?>
                            <span class="badge-aktif"><i class="bi bi-check-circle-fill me-1"></i>Aktif</span>
                        <?php else: ?>
                            <span class="badge-nonaktif"><i class="bi bi-x-circle-fill me-1"></i>Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="guru-aksi">
                            <a href="detail.php?id=<?= $row['id'] ?>" class="btn btn-outline-info" title="Detail"><i class="bi bi-eye"></i></a>
                            <?php if ($is_admin || (int)$row['id'] === $my_guru_id): ?>
                            <a href="edit.php?id=<?= $row['id'] ?>" class="btn btn-outline-warning" title="Ubah"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if ($is_admin): ?>
                            <form method="POST" action="aktifkan.php" style="display:inline;" onsubmit="return confirm('<?= $row['status'] == 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?> guru <?= e($row['nama_lengkap']) ?>?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <button type="submit" class="btn btn-outline-<?= $row['status'] == 'aktif' ? 'secondary' : 'success' ?>" title="<?= $row['status'] == 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"><i class="bi bi-<?= $row['status'] == 'aktif' ? 'pause-circle' : 'play-circle' ?>"></i></button>
                            </form>
                            <form method="POST" action="hapus.php" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus guru <?= e($row['nama_lengkap']) ?>?')">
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
                        <div class="guru-empty">
                            <i class="bi bi-inbox"></i>
                            <p>Tidak ada data guru ditemukan</p>
                            <?php if ($search): ?>
                                <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-sm btn-outline-success mt-2">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Pencarian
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

<script>
// Count-up animation
document.addEventListener('DOMContentLoaded', function() {
    const targets = { statTotal: <?= $total_guru ?>, statAktif: <?= $aktif ?>, statNonaktif: <?= $nonaktif ?> };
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

function confirmHapusSemua() {
    var total = <?= $total_guru ?>;
    if (total === 0) {
        alert('Tidak ada data guru untuk dihapus.');
        return;
    }
    var modal = document.getElementById('modalHapusSemua');
    document.getElementById('hapusCount').textContent = total + ' guru';
    var bsModal = new bootstrap.Modal(modal);
    bsModal.show();
}

function doHapusSemua() {
    document.getElementById('formHapusSemua').submit();
}

function confirmAktifkanSemua() {
    var total = <?= $nonaktif ?>;
    if (total === 0) {
        alert('Semua guru sudah aktif.');
        return;
    }
    var modal = document.getElementById('modalAktifkanSemua');
    document.getElementById('aktifkanCount').textContent = total + ' guru nonaktif';
    var bsModal = new bootstrap.Modal(modal);
    bsModal.show();
}

function doAktifkanSemua() {
    document.getElementById('formAktifkanSemua').submit();
}

function toggleHapusSemuaBtn(input) {
    var btn = document.getElementById('btnDoHapus');
    if (!btn || !input) return;
    var ok = (input.value === 'HAPUS');
    btn.disabled = !ok;
    btn.style.opacity = ok ? '1' : '0.5';
}
</script>

<!-- Modal Konfirmasi Hapus Semua -->
<div class="modal fade" id="modalHapusSemua" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:none; box-shadow:0 20px 60px rgba(0,0,0,0.2);">
            <div class="modal-header border-0 pb-0" style="background:linear-gradient(135deg,#fef2f2,#fee2e2); border-radius:16px 16px 0 0;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:48px;height:48px;border-radius:12px;background:#ef4444;color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.3rem;">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold" style="color:#991b1b;">Hapus Semua Guru</h6>
                        <small style="color:#b91c1c;">Tindakan ini tidak dapat dibatalkan</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <p class="mb-2" style="font-size:0.88rem; color:#475569;">
                    Anda yakin ingin menghapus <strong id="hapusCount" style="color:#dc2626;"></strong> secara permanen?
                </p>
                <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:0.7rem 1rem; font-size:0.8rem; color:#991b1b;">
                    <i class="bi bi-info-circle me-1"></i>
                    Semua data terkait (akun login, mapel, nilai, rapor) juga akan ikut terhapus.
                </div>
                <div class="mt-3">
                    <label class="form-label fw-bold" style="font-size:0.78rem; color:#64748b;">
                        Ketik <span style="color:#dc2626; font-weight:800;">HAPUS</span> untuk konfirmasi:
                    </label>
                    <input type="text" id="confirmHapusInput" class="form-control form-control-sm" placeholder="Ketik HAPUS"
                           style="border-radius:10px; border:1.5px solid #e2e8f0; font-size:0.85rem;"
                           data-oninput="1" data-fn="toggleHapusSemuaBtn" data-arg-this="1">
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" style="border-radius:10px; padding:0.5rem 1.2rem;">
                    <i class="bi bi-x-lg me-1"></i>Batal
                </button>
                <button type="button" class="btn btn-danger btn-sm" id="btnDoHapus" disabled onclick="doHapusSemua()" style="border-radius:10px; padding:0.5rem 1.2rem; opacity:0.5;">
                    <i class="bi bi-trash3-fill me-1"></i>Ya, Hapus Semua
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Form Hapus Semua -->
<form id="formHapusSemua" method="POST" action="<?= base_url('/pages/guru/hapus_semua.php') ?>" style="display:none;">
    <?= csrf_field() ?>
</form>

<!-- ══════════════════════════════════════════════════════════════════════════
     Modal Aktifkan Semua
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalAktifkanSemua" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:none; box-shadow:0 20px 60px rgba(0,0,0,0.2);">
            <div class="modal-header border-0 pb-0" style="background:linear-gradient(135deg,#ecfdf5,#d1fae5); border-radius:16px 16px 0 0;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width:48px;height:48px;border-radius:12px;background:#10b981;color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.3rem;">
                        <i class="bi bi-play-circle-fill"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold" style="color:#065f46;">Aktifkan Semua Guru</h6>
                        <small style="color:#059669;">Mengubah status guru menjadi aktif</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <p class="mb-2" style="font-size:0.88rem; color:#475569;">
                    Anda yakin ingin mengaktifkan <strong id="aktifkanCount" style="color:#059669;"></strong>?
                </p>
                <div style="background:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; padding:0.7rem 1rem; font-size:0.8rem; color:#065f46;">
                    <i class="bi bi-info-circle me-1"></i>
                    Semua guru akan dikembalikan ke status aktif.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" style="border-radius:10px; padding:0.5rem 1.2rem;">
                    <i class="bi bi-x-lg me-1"></i>Batal
                </button>
                <button type="button" class="btn btn-success btn-sm" onclick="doAktifkanSemua()" style="border-radius:10px; padding:0.5rem 1.2rem;">
                    <i class="bi bi-play-circle-fill me-1"></i>Ya, Aktifkan Semua
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Form Aktifkan Semua -->
<form id="formAktifkanSemua" method="POST" action="<?= base_url('/pages/guru/aktifkan_semua.php') ?>" style="display:none;">
    <?= csrf_field() ?>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
