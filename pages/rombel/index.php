<?php
$page_title = 'Data Rombel / Kelas';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$result = $conn->query("SELECT r.*, g.nama_lengkap as wali_nama, ta.nama as ta_nama FROM rombel r LEFT JOIN guru g ON r.wali_kelas_id=g.id LEFT JOIN tahun_ajaran ta ON r.tahun_ajaran_id=ta.id ORDER BY r.tingkat, r.nama_kelas");

// Hitung jumlah siswa per rombel
$siswa_count = [];
$sc = $conn->query("SELECT rombel_id, COUNT(*) as total FROM siswa WHERE status='aktif' GROUP BY rombel_id");
while ($row = $sc->fetch_assoc()) {
    $siswa_count[$row['rombel_id']] = $row['total'];
}

// Statistik
$total_rombel = $result->num_rows;
$total_siswa = array_sum($siswa_count);
$temp_result = $conn->query("SELECT COUNT(*) as total FROM rombel WHERE wali_kelas_id IS NOT NULL");
$rombel_dengan_wali = $temp_result->fetch_assoc()['total'];

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Validasi ID di URL jika ada (untuk aksi set_wali, edit, hapus)
if (isset($_GET['id'])) {
    $_GET['id'] = intval($_GET['id']);
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Rombel / Kelas — Premium Redesign
   ═══════════════════════════════════════ */

/* ── Hero ── */
.rombel-hero {
    background: linear-gradient(135deg, #4c1d95 0%, #6d28d9 30%, #8b5cf6 65%, #a78bfa 100%);
    border-radius: 20px; padding: 1.6rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(109,40,217,0.35);
}
.rombel-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    border-radius: 50%;
}
.rombel-hero::after {
    content: ''; position: absolute; bottom: -60px; left: 15%;
    width: 180px; height: 180px;
    background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 70%);
    border-radius: 50%;
}
.rombel-hero h4 { font-size: 1.25rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; letter-spacing: -0.3px; }
.rombel-hero p { font-size: 0.8rem; opacity: 0.8; margin-bottom: 0; position: relative; z-index: 1; }
.rombel-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.18);
}
.rombel-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    padding: 0.45rem 1rem; border: 1.5px solid rgba(255,255,255,0.35);
    transition: all 0.25s ease; backdrop-filter: blur(6px);
}
.rombel-hero .hero-actions .btn:hover {
    background: #fff; color: #4c1d95; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* ── Stat Cards (CSS Grid) ── */
.rombel-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.8rem; margin-bottom: 1.2rem; }
.rombel-stat {
    background: #fff; border-radius: 14px; padding: 1rem 1.1rem;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 0.8rem;
    transition: all 0.25s ease; position: relative; overflow: hidden;
}
.rombel-stat:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
.rombel-stat .stat-icon {
    width: 44px; height: 44px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; flex-shrink: 0;
}
.rombel-stat .stat-value { font-size: 1.5rem; font-weight: 800; line-height: 1; color: #0f172a; }
.rombel-stat .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.3px; }

/* ── Rombel Cards ── */
.rombel-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1rem; }
.rombel-card {
    background: #fff; border-radius: 16px; overflow: hidden;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    transition: all 0.3s ease; position: relative;
}
.rombel-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px;
    background: var(--card-color);
}
.rombel-card:hover { transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.08); }
.rombel-card .card-body { padding: 1.2rem 1.3rem; }

/* ── Class Avatar ── */
.class-avatar {
    width: 50px; height: 50px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem; font-weight: 800; color: #fff;
    background: linear-gradient(135deg, var(--card-color), var(--card-color-light));
    box-shadow: 0 4px 12px var(--card-shadow);
    flex-shrink: 0; transition: transform 0.25s ease;
}
.rombel-card:hover .class-avatar { transform: scale(1.08) rotate(-3deg); }

/* ── Student Badge ── */
.student-badge {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 10px; border-radius: 20px;
    font-size: 0.72rem; font-weight: 700;
    background: linear-gradient(135deg, var(--card-color), var(--card-color-light));
    color: #fff; box-shadow: 0 2px 8px var(--card-shadow);
}

/* ── Info Items ── */
.info-row {
    display: flex; align-items: center; gap: 10px;
    padding: 8px 10px; border-radius: 10px;
    background: #f8fafc; margin-bottom: 6px;
    transition: all 0.2s ease;
}
.info-row:last-child { margin-bottom: 0; }
.info-row:hover { background: #f1f5f9; transform: translateX(4px); }
.info-row .info-icon {
    width: 28px; height: 28px; border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.72rem; color: #fff; background: var(--card-color);
    flex-shrink: 0;
}
.info-row .info-label { font-size: 0.65rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.3px; }
.info-row .info-value { font-size: 0.8rem; color: #1e293b; font-weight: 600; }

/* ── Action Buttons ── */
.rombel-actions {
    display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px;
    margin-top: 12px; padding-top: 12px; border-top: 1px dashed #e2e8f0;
}
.rombel-actions .btn,
.rombel-actions form {
    padding: 0; border-radius: 8px; font-size: 0.7rem; font-weight: 600;
    transition: all 0.2s ease;
}
.rombel-actions .btn {
    display: flex; align-items: center; justify-content: center; gap: 3px;
    padding: 7px;
}
.rombel-actions .btn:hover { transform: translateY(-2px); }
.rombel-actions form { display: block; }
.rombel-actions form .btn {
    width: 100%; height: 100%; padding: 7px;
    display: flex; align-items: center; justify-content: center; gap: 3px;
}
.rombel-actions .btn-primary-action {
    background: linear-gradient(135deg, var(--card-color), var(--card-color-light));
    color: #fff; border: none;
}
.rombel-actions .btn-primary-action:hover { box-shadow: 0 4px 12px var(--card-shadow); }

/* ── Empty State ── */
.rombel-empty {
    padding: 4rem 1rem; text-align: center;
    background: #fff; border-radius: 16px;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
}
.rombel-empty i { font-size: 3.5rem; color: #c4b5fd; margin-bottom: 0.8rem; display: block; }
.rombel-empty p { color: #94a3b8; font-size: 0.88rem; margin-bottom: 0; }

/* ── Row stagger ── */
.rombel-card {
    opacity: 0; animation: rombelRowIn 0.4s ease forwards;
}
.rombel-card:nth-child(1) { animation-delay: 0.05s; }
.rombel-card:nth-child(2) { animation-delay: 0.1s; }
.rombel-card:nth-child(3) { animation-delay: 0.15s; }
.rombel-card:nth-child(4) { animation-delay: 0.2s; }
.rombel-card:nth-child(5) { animation-delay: 0.25s; }
.rombel-card:nth-child(6) { animation-delay: 0.3s; }
.rombel-card:nth-child(7) { animation-delay: 0.35s; }
.rombel-card:nth-child(8) { animation-delay: 0.4s; }
.rombel-card:nth-child(9) { animation-delay: 0.45s; }
.rombel-card:nth-child(n+10) { animation-delay: 0.5s; }
@keyframes rombelRowIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .rombel-stats { grid-template-columns: repeat(2, 1fr); gap: 0.6rem; }
    .rombel-hero .d-flex { flex-direction: column; gap: 0.8rem; }
    .rombel-hero .hero-actions { width: 100%; }
    .rombel-hero .hero-actions .btn { flex: 1; }
}
@media (max-width: 767.98px) {
    .rombel-stats { grid-template-columns: 1fr 1fr; }
    .rombel-grid { grid-template-columns: 1fr; }
    .rombel-hero h4 { font-size: 1.05rem; }
}
@media (max-width: 575.98px) {
    .rombel-stats { grid-template-columns: 1fr; }
    .rombel-hero { padding: 1.2rem; border-radius: 14px; }
    .rombel-card .card-body { padding: 1rem; }
    .rombel-actions { grid-template-columns: repeat(2, 1fr); }
}
@media print {
    .no-print { display:none !important; }
    body { background:#fff !important; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="rombel-hero no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-grid-3x3-gap-fill me-2"></i>Data Rombel / Kelas</h4>
            <p>Kelola rombongan belajar dan wali kelas dengan mudah</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-grid-3x3-gap me-1"></i><?= $total_rombel ?> Rombel Aktif</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/rombel/tambah.php') ?>" class="btn btn-warning">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Rombel
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Stat Cards ═══ -->
<div class="rombel-stats no-print">
    <div class="rombel-stat">
        <div class="stat-icon" style="background:#f3e8ff; color:#7c3aed;"><i class="bi bi-grid-3x3-gap-fill"></i></div>
        <div>
            <div class="stat-value" id="statTotal">0</div>
            <div class="stat-label">Total Rombel</div>
        </div>
    </div>
    <div class="rombel-stat">
        <div class="stat-icon" style="background:#dbeafe; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
        <div>
            <div class="stat-value" id="statSiswa">0</div>
            <div class="stat-label">Total Siswa</div>
        </div>
    </div>
    <div class="rombel-stat">
        <div class="stat-icon" style="background:#d1fae5; color:#059669;"><i class="bi bi-person-check-fill"></i></div>
        <div>
            <div class="stat-value" id="statWali">0</div>
            <div class="stat-label">Ada Wali Kelas</div>
        </div>
    </div>
    <div class="rombel-stat">
        <div class="stat-icon" style="background:#fee2e2; color:#dc2626;"><i class="bi bi-person-x-fill"></i></div>
        <div>
            <div class="stat-value" id="statBelum">0</div>
            <div class="stat-label">Belum Ada Wali</div>
        </div>
    </div>
</div>

<!-- ═══ Rombel Cards ═══ -->
<?php
$colors = [
    ['main' => '#7c3aed', 'light' => '#a78bfa', 'shadow' => 'rgba(124,58,237,0.3)'],
    ['main' => '#2563eb', 'light' => '#60a5fa', 'shadow' => 'rgba(37,99,235,0.3)'],
    ['main' => '#0891b2', 'light' => '#22d3ee', 'shadow' => 'rgba(8,145,178,0.3)'],
    ['main' => '#059669', 'light' => '#34d399', 'shadow' => 'rgba(5,150,105,0.3)'],
    ['main' => '#d97706', 'light' => '#fbbf24', 'shadow' => 'rgba(217,119,6,0.3)'],
    ['main' => '#dc2626', 'light' => '#f87171', 'shadow' => 'rgba(220,38,38,0.3)'],
    ['main' => '#db2777', 'light' => '#f472b6', 'shadow' => 'rgba(219,39,119,0.3)'],
    ['main' => '#4f46e5', 'light' => '#818cf8', 'shadow' => 'rgba(79,70,229,0.3)'],
];
$color_idx = 0;
?>

<div class="rombel-grid">
<?php while ($row = $result->fetch_assoc()):
    $c = $colors[$color_idx % count($colors)];
    $color_idx++;
    $siswa = $siswa_count[$row['id']] ?? 0;
    $initial = strtoupper(substr($row['nama_kelas'], 0, 2));
?>
    <div class="rombel-card" style="--card-color: <?= $c['main'] ?>; --card-color-light: <?= $c['light'] ?>; --card-shadow: <?= $c['shadow'] ?>;">
        <div class="card-body">
            <!-- Header: avatar + nama + jumlah siswa -->
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="class-avatar"><?= e($initial) ?></div>
                    <div>
                        <h5 class="mb-0 fw-bold" style="color: <?= $c['main'] ?>; font-size: 1.05rem;">
                            <?= e($row['nama_kelas']) ?>
                        </h5>
                        <small class="text-muted" style="font-size:0.72rem;">
                            <i class="bi bi-layers me-1"></i>Tingkat <?= e($row['tingkat']) ?>
                        </small>
                    </div>
                </div>
                <div class="student-badge">
                    <i class="bi bi-people-fill"></i> <?= $siswa ?>
                </div>
            </div>

            <!-- Info rows -->
            <div class="mb-2">
                <div class="info-row" style="--card-color: <?= $c['main'] ?>;">
                    <div class="info-icon"><i class="bi bi-person-badge"></i></div>
                    <div>
                        <div class="info-label">Wali Kelas</div>
                        <div class="info-value"><?= e($row['wali_nama'] ?? 'Belum ditentukan') ?></div>
                    </div>
                </div>
                <div class="info-row" style="--card-color: <?= $c['main'] ?>;">
                    <div class="info-icon"><i class="bi bi-calendar-event"></i></div>
                    <div>
                        <div class="info-label">Tahun Ajaran</div>
                        <div class="info-value"><?= e($row['ta_nama'] ?? '-') ?></div>
                    </div>
                </div>
                <div class="info-row" style="--card-color: <?= $c['main'] ?>;">
                    <div class="info-icon"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="info-label">Jumlah Siswa</div>
                        <div class="info-value"><?= $siswa ?> Orang Aktif</div>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div class="rombel-actions">
                <a href="siswa.php?id=<?= $row['id'] ?>" class="btn btn-primary-action" title="Lihat Siswa">
                    <i class="bi bi-people-fill"></i> Siswa
                </a>
                <a href="set_wali.php?id=<?= $row['id'] ?>" class="btn btn-outline-info" title="Set Wali Kelas">
                    <i class="bi bi-person-badge"></i> Wali
                </a>
                <a href="edit.php?id=<?= $row['id'] ?>" class="btn btn-outline-warning" title="Edit">
                    <i class="bi bi-pencil"></i> Ubah
                </a>
                <form method="POST" action="hapus.php" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus rombel ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                    <button type="submit" class="btn btn-outline-danger w-100" title="Hapus">
                        <i class="bi bi-trash"></i> Hapus
                    </button>
                </form>
            </div>
        </div>
    </div>
<?php endwhile; ?>
</div>

<!-- Empty State -->
<?php if ($result->num_rows === 0): ?>
<div class="rombel-empty">
    <i class="bi bi-grid-3x3-gap"></i>
    <h5 class="fw-bold mb-1">Belum Ada Data Rombel</h5>
    <p>Mulai tambahkan rombongan belajar untuk mengelola kelas dengan lebih baik</p>
    <a href="<?= base_url('/pages/rombel/tambah.php') ?>" class="btn mt-2" style="background:linear-gradient(135deg,#7c3aed,#8b5cf6); color:#fff; border:none; padding:10px 24px; border-radius:10px; font-weight:600;">
        <i class="bi bi-plus-circle me-1"></i> Tambah Rombel Pertama
    </a>
</div>
<?php endif; ?>

<script>
// Count-up animation
document.addEventListener('DOMContentLoaded', function() {
    const targets = { statTotal: <?= $total_rombel ?>, statSiswa: <?= $total_siswa ?>, statWali: <?= $rombel_dengan_wali ?>, statBelum: <?= $total_rombel - $rombel_dengan_wali ?> };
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
