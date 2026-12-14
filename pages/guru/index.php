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
$result ? $result->data_seek(0) : null;

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

require_once __DIR__ . '/../../includes/header.php';

$avatarColors = [
    ['#059669','#047857'], // emerald (brand)
    ['#0d9488','#0f766e'], // teal
    ['#2563eb','#1d4ed8'], // blue
    ['#475569','#334155'], // slate
];
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Data Guru — Professional flat
   ═══════════════════════════════════════ */

/* ── Background halaman (gradasi brand + pola titik halus) ── */
body {
    background-color: #e8f3ee;
    background-image:
        radial-gradient(ellipse 900px 420px at 85% -5%, rgba(5,150,105,0.16), transparent 60%),
        radial-gradient(ellipse 700px 380px at 8% 0%, rgba(37,99,235,0.10), transparent 55%),
        radial-gradient(rgba(15,23,42,0.055) 1px, transparent 1px),
        linear-gradient(160deg, #f2f9f5 0%, #e9f2ec 45%, #e4edf4 100%);
    background-size: auto, auto, 22px 22px, auto;
    background-attachment: fixed;
}
[data-theme="dark"] body {
    background-color: #0b1220;
    background-image:
        radial-gradient(ellipse 900px 420px at 85% -5%, rgba(5,150,105,0.22), transparent 60%),
        radial-gradient(ellipse 700px 380px at 8% 0%, rgba(37,99,235,0.16), transparent 55%),
        radial-gradient(rgba(255,255,255,0.05) 1px, transparent 1px),
        linear-gradient(160deg, #0f172a 0%, #0b1220 55%, #0d1526 100%);
    background-size: auto, auto, 22px 22px, auto;
}

/* ── Hero ── */
.guru-hero {
    background: #fff;
    border-radius: 12px; padding: 1.15rem 1.4rem; color: #0f172a;
    position: relative; margin-bottom: 1rem;
    box-shadow: 0 1px 3px rgba(15,23,42,0.07);
    border: 1px solid #dbe3ee; border-top: 3px solid #059669;
}
.guru-hero h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.15rem; letter-spacing: -0.2px; color: #0f172a; }
.guru-hero h4 i { color: #059669; }
.guru-hero p { font-size: 0.8rem; color: #64748b; margin-bottom: 0; }
.guru-hero .hero-badge {
    background: #f1f5f9; color: #334155; padding: 0.35em 0.8em;
    border-radius: 8px; font-size: 0.72rem; font-weight: 600;
    border: 1px solid #e2e8f0;
}
.guru-hero .hero-actions .btn {
    border-radius: 8px; font-size: 0.76rem; font-weight: 600;
    padding: 0.42rem 0.85rem; transition: all 0.15s ease;
}
.guru-hero .hero-actions .btn-outline-secondary {
    background: #fff; color: #334155; border: 1px solid #cbd5e1;
}
.guru-hero .hero-actions .btn-outline-secondary:hover {
    background: #f8fafc; border-color: #94a3b8; color: #0f172a;
}
.guru-hero .hero-actions .btn-warning {
    background: #059669; border-color: #059669; color: #fff;
}
.guru-hero .hero-actions .btn-warning:hover {
    background: #047857; border-color: #047857; color: #fff;
}

/* ── Stat Cards ── */
.guru-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 1rem; }
.guru-stat {
    background: #fff; border-radius: 12px; padding: 0.95rem 1.15rem;
    box-shadow: 0 1px 3px rgba(15,23,42,0.07);
    border: 1px solid #dbe3ee;
    display: flex; align-items: center; gap: 0.85rem;
}
.guru-stat .stat-icon {
    width: 44px; height: 44px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem; flex-shrink: 0;
}
.guru-stat .stat-value { font-size: 1.5rem; font-weight: 700; line-height: 1; color: #0f172a; }
.guru-stat .stat-label { font-size: 0.68rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3px; }

/* ── Toolbar ── */
.guru-toolbar {
    background: #fff; border-radius: 12px; padding: 0.8rem 1.1rem;
    box-shadow: 0 1px 3px rgba(15,23,42,0.07);
    border: 1px solid #dbe3ee;
    margin-bottom: 1rem; display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;
}
.guru-toolbar .form-control {
    border-radius: 8px; border: 1px solid #cbd5e1;
    font-size: 0.82rem; padding: 0.5rem 0.9rem; background: #fff;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.guru-toolbar .form-control:focus {
    border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,0.15); background: #fff;
}
.guru-toolbar .btn { border-radius: 8px; font-size: 0.8rem; font-weight: 600; padding: 0.5rem 1rem; }
.guru-toolbar .toolbar-count {
    font-size: 0.75rem; color: #64748b; margin-left: auto;
    background: #f8fafc; padding: 0.35em 0.7em; border-radius: 8px; font-weight: 600;
    border: 1px solid #e2e8f0;
}

/* ── Table Card ── */
.guru-table-wrap {
    background: #fff; border-radius: 12px; overflow: hidden;
    box-shadow: 0 1px 3px rgba(15,23,42,0.07);
    border: 1px solid #dbe3ee;
}
.guru-table { width: 100%; min-width: 860px; font-size: 0.82rem; margin-bottom: 0; border-collapse: collapse; }
.guru-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.4px; color: #475569; background: #f8fafc;
    padding: 0.7rem 0.75rem; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}
.guru-table tbody td {
    padding: 0.55rem 0.75rem; border-bottom: 1px solid #eef2f7;
    vertical-align: middle;
}
.guru-table tbody tr:nth-child(even) td { background: #f8fafc; }
.guru-table tbody tr:hover td { background: #ecfdf5; }
.guru-table tbody tr:last-child td { border-bottom: none; }

/* ── Avatar ── */
.guru-avatar {
    width: 34px; height: 34px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.74rem; font-weight: 700; color: #fff;
    flex-shrink: 0;
}
.guru-avatar-img {
    width: 34px; height: 34px; border-radius: 50%;
    object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0;
}

/* ── Name link ── */
.guru-nama { font-weight: 600; color: #0f172a; text-decoration: none; }
.guru-nama:hover { color: #047857; text-decoration: underline; }

/* ── Badges ── */
.badge-l { background: #eff6ff; color: #1e40af; font-size: 0.7rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; border: 1px solid #bfdbfe; white-space: nowrap; }
.badge-p { background: #fdf2f8; color: #9d174d; font-size: 0.7rem; font-weight: 600; padding: 0.25em 0.55em; border-radius: 6px; border: 1px solid #fbcfe8; white-space: nowrap; }
.badge-mapel { background: #ecfdf5; color: #065f46; font-size: 0.72rem; font-weight: 600; padding: 0.28em 0.6em; border-radius: 6px; border: 1px solid #a7f3d0; white-space: nowrap; }
.badge-aktif { background: #ecfdf5; color: #065f46; font-size: 0.7rem; font-weight: 700; padding: 0.28em 0.6em; border-radius: 6px; border: 1px solid #6ee7b7; white-space: nowrap; }
.badge-nonaktif { background: #f1f5f9; color: #64748b; font-size: 0.7rem; font-weight: 600; padding: 0.28em 0.6em; border-radius: 6px; border: 1px solid #cbd5e1; white-space: nowrap; }
.badge-usia { background: #fff; color: #475569; font-size: 0.7rem; font-weight: 600; padding: 0.25em 0.5em; border-radius: 5px; border: 1px solid #e2e8f0; white-space: nowrap; }

/* ── Action btns ── */
.guru-aksi { display: flex; gap: 4px; justify-content: center; }
.guru-aksi .btn {
    width: 30px; height: 30px; padding: 0; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem;
}

/* ── Empty state ── */
.guru-empty { padding: 3rem 1rem; text-align: center; }
.guru-empty i { font-size: 2.6rem; color: #cbd5e1; margin-bottom: 0.7rem; display: block; }
.guru-empty p { color: #94a3b8; font-size: 0.88rem; margin-bottom: 0; }

/* ── Disabled btn ── */
#btnDoHapus:disabled { opacity: 0.45 !important; cursor: not-allowed !important; transform: none !important; }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .guru-table { min-width: 760px; }
}
@media (max-width: 767.98px) {
    .guru-stats { grid-template-columns: 1fr; }
    .guru-hero { padding: 1rem 1.1rem; }
    .guru-hero h4 { font-size: 1.05rem; }
    .guru-hero .d-flex { flex-direction: column; align-items: stretch !important; gap: 0.7rem; }
    .guru-hero .hero-actions { display: flex !important; flex-wrap: wrap; gap: 0.4rem; }
    .guru-hero .hero-actions .btn { flex: 1 1 auto; font-size: 0.72rem; padding: 0.4rem 0.6rem; }
}

/* ── Dark mode ── */
[data-theme="dark"] .guru-hero,
[data-theme="dark"] .guru-stat,
[data-theme="dark"] .guru-toolbar,
[data-theme="dark"] .guru-table-wrap { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .guru-hero h4 { color: #f1f5f9; }
[data-theme="dark"] .guru-hero p { color: #94a3b8; }
[data-theme="dark"] .guru-hero .hero-badge { background: #0f172a; color: #cbd5e1; border-color: #334155; }
[data-theme="dark"] .guru-hero .hero-actions .btn-outline-secondary { background: #0f172a; color: #e2e8f0; border-color: #475569; }
[data-theme="dark"] .guru-stat .stat-value { color: #f1f5f9; }
[data-theme="dark"] .guru-toolbar .form-control { background: #0f172a; border-color: #334155; color: #f1f5f9; }
[data-theme="dark"] .guru-table thead th { background: #0f172a; color: #94a3b8; border-bottom-color: #334155; }
[data-theme="dark"] .guru-table tbody td { border-bottom-color: #1e293b; color: #e2e8f0; }
[data-theme="dark"] .guru-table tbody tr:nth-child(even) td { background: #16213a; }
[data-theme="dark"] .guru-table tbody tr:hover td { background: #064e3b; }
[data-theme="dark"] .guru-nama { color: #f1f5f9; }
[data-theme="dark"] .guru-nama:hover { color: #6ee7b7; }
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
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/guru/import.php') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-upload me-1"></i> Import
                </a>
                <a href="<?= base_url('/pages/guru/cetak.php') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-credit-card me-1"></i> Cetak Kartu
                </a>
                <a href="<?= base_url('/pages/guru/akun.php') ?>" class="btn btn-outline-secondary">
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
        <div class="stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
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
        <div class="stat-icon" style="background:#f1f5f9; color:#64748b;"><i class="bi bi-pause-circle-fill"></i></div>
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
                            <a href="edit.php?id=<?= $row['id'] ?>" class="btn btn-outline-warning" title="Ubah"><i class="bi bi-pencil"></i></a>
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
