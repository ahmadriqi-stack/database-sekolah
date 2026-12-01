<?php
$page_title = 'e-Rapor SMP - Kurikulum Merdeka';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// ─── Ambil Data Master ───
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// ─── Filter ───
$filter_kelas = intval($_GET['kelas'] ?? 0);
$filter_nama = $_GET['nama'] ?? '';

// ─── Ambil Rombel ───
$rombels = $conn->query("SELECT r.*, g.nama_lengkap AS nama_wali FROM rombel r LEFT JOIN guru g ON r.wali_kelas_id=g.id ORDER BY r.tingkat, r.nama_kelas");

// ─── Hitung Statistik ───
$total_siswa = $conn->query("SELECT COUNT(*) AS jml FROM siswa WHERE status='aktif'")->fetch_assoc()['jml'];
$total_kelas = $conn->query("SELECT COUNT(*) AS jml FROM rombel")->fetch_assoc()['jml'];
$total_mapel = $conn->query("SELECT COUNT(*) AS jml FROM jabatan")->fetch_assoc()['jml'];
$total_nilai = $conn->query("SELECT COUNT(*) AS jml FROM nilai")->fetch_assoc()['jml'];
$total_rapor = $conn->query("SELECT COUNT(*) AS jml FROM rapor")->fetch_assoc()['jml'];

// ─── Nilai per Siswa ───
$nilai_stats = [];
$ns = $conn->query("SELECT siswa_id, COUNT(*) AS jml FROM nilai GROUP BY siswa_id");
while ($row = $ns->fetch_assoc()) {
    $nilai_stats[$row['siswa_id']] = $row['jml'];
}

// ─── Query Siswa untuk Tabel ───
$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
$params = [];
$types = '';

if ($filter_kelas) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($filter_nama) {
    $sql .= " AND s.nama_lengkap LIKE ?";
    $params[] = "%$filter_nama%";
    $types .= 's';
}

$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$total_showing = $result->num_rows;

// ─── Ketidakhadiran per siswa (rentang TA aktif — sama dengan cetak rapor) ───
$absensi_map = [];
$ta_nama = (string)($ta_aktif['nama'] ?? '');
$semester_ta = (string)($ta_aktif['semester'] ?? 'Ganjil');
$tahun_awal_ta = intval(substr($ta_nama, 0, 4));
if ($tahun_awal_ta > 0) {
    if ($semester_ta === 'Ganjil') { $b_awal = "$tahun_awal_ta-07-01"; $b_akhir = "$tahun_awal_ta-12-31"; }
    else { $b_awal = ($tahun_awal_ta + 1) . "-01-01"; $b_akhir = ($tahun_awal_ta + 1) . "-06-30"; }
    $siswa_ids = [];
    $result->data_seek(0);
    while ($r_ids = $result->fetch_assoc()) $siswa_ids[] = intval($r_ids['id']);
    $result->data_seek(0);
    if ($siswa_ids) {
        $in_ph = implode(',', array_fill(0, count($siswa_ids), '?'));
        $abs_q = $conn->prepare("SELECT siswa_id, SUM(status='sakit') AS sakit, SUM(status='izin') AS izin, SUM(status='alpha') AS alpha FROM absensi_siswa WHERE siswa_id IN ($in_ph) AND tanggal BETWEEN ? AND ? GROUP BY siswa_id");
        if ($abs_q) {
            $abs_types = str_repeat('i', count($siswa_ids)) . 'ss';
            $abs_params = array_merge($siswa_ids, [$b_awal, $b_akhir]);
            $abs_q->bind_param($abs_types, ...$abs_params);
            $abs_q->execute();
            $abs_r = $abs_q->get_result();
            while ($a = $abs_r->fetch_assoc()) {
                $absensi_map[intval($a['siswa_id'])] = [
                    'sakit' => intval($a['sakit']),
                    'izin'  => intval($a['izin']),
                    'alpha' => intval($a['alpha']),
                ];
            }
            $abs_q->close();
        }
    }
}

// Warna avatar per kelas (stabil)
$avatarColors = ['#3b82f6','#8b5cf6','#06b6d4','#10b981','#f59e0b','#ef4444','#ec4899','#6366f1'];

require_once __DIR__ . '/../../includes/header.php';
?>
<link href="<?= base_url('/assets/css/rapor.css') ?>" rel="stylesheet">

<style>
/* ═══ RAPOR INDEX — Polished ═══ */
.rp-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 35%, #2563eb 70%, #60a5fa 100%);
    border-radius: 20px;
    padding: 1.5rem 1.8rem;
    color: #fff;
    position: relative;
    overflow: hidden;
    margin-bottom: 1rem;
    box-shadow: 0 10px 36px rgba(30,64,175,0.35);
    animation: rpFadeUp 0.5s ease;
}
.rp-hero::before,
.rp-hero::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}
.rp-hero::before {
    width: 220px; height: 220px;
    top: -70px; right: -40px;
    background: radial-gradient(circle, rgba(255,255,255,0.16), transparent 70%);
    animation: rpPulse 5s ease-in-out infinite;
}
.rp-hero::after {
    width: 160px; height: 160px;
    bottom: -50px; left: -30px;
    background: radial-gradient(circle, rgba(147,197,253,0.2), transparent 70%);
    animation: rpPulse 6s ease-in-out infinite 1s;
}
.rp-hero .rp-hero-icon {
    width: 52px; height: 52px;
    border-radius: 14px;
    background: linear-gradient(135deg, rgba(255,255,255,0.22), rgba(255,255,255,0.08));
    border: 1px solid rgba(255,255,255,0.28);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    margin-right: 0.75rem;
    backdrop-filter: blur(8px);
}
.rp-hero h4 {
    font-weight: 800;
    font-size: 1.25rem;
    margin: 0;
    letter-spacing: -0.3px;
    position: relative;
    z-index: 1;
}
.rp-hero .rp-sub {
    font-size: 0.8rem;
    opacity: 0.88;
    margin: 0.25rem 0 0;
    position: relative;
    z-index: 1;
}
.rp-hero .rp-badges {
    position: relative;
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    justify-content: flex-end;
}
.rp-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    background: rgba(255,255,255,0.14);
    border: 1px solid rgba(255,255,255,0.28);
    backdrop-filter: blur(6px);
    border-radius: 999px;
    padding: 0.35rem 0.8rem;
    font-size: 0.72rem;
    font-weight: 600;
    color: #fff;
}
.rp-hero .btn-ghost-light {
    border-radius: 10px;
    font-size: 0.75rem;
    font-weight: 600;
    padding: 0.45rem 0.95rem;
    border: 1.5px solid rgba(255,255,255,0.4);
    color: #fff;
    background: rgba(255,255,255,0.08);
    transition: all 0.25s ease;
}
.rp-hero .btn-ghost-light:hover {
    background: #fff;
    color: #1e3a8a;
    border-color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.18);
}
.rp-hero .btn-white {
    border-radius: 10px;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 0.45rem 0.95rem;
    border: none;
    color: #1e3a8a;
    background: #fff;
    transition: all 0.25s ease;
}
.rp-hero .btn-white:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.18);
    color: #1e3a8a;
}

/* Menu bar */
.rp-menu {
    background: #fff;
    border-radius: 16px;
    border: 1px solid #e8eef7;
    box-shadow: 0 4px 18px rgba(15,23,42,0.05);
    padding: 0.55rem 0.65rem;
    margin-bottom: 1rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    animation: rpFadeUp 0.45s ease 0.05s both;
}
.rp-menu-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.78rem;
    font-weight: 600;
    color: #334155;
    text-decoration: none;
    border-radius: 10px;
    padding: 0.42rem 0.75rem;
    border: 1px solid transparent;
    background: transparent;
    transition: all 0.22s ease;
    white-space: nowrap;
}
.rp-menu-link i {
    width: 28px; height: 28px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    transition: transform 0.25s ease;
}
.rp-menu-link:hover {
    background: #f0f6ff;
    border-color: #bfdbfe;
    color: #1d4ed8;
    transform: translateY(-1px);
}
.rp-menu-link:hover i { transform: scale(1.08); }
.rp-menu-link.i-school i { background: #eff6ff; color: #2563eb; }
.rp-menu-link.i-nilai i { background: #fef3c7; color: #d97706; }
.rp-menu-link.i-rapor i { background: #f0fdf4; color: #16a34a; }
.rp-menu-link.i-import i { background: #ecfdf5; color: #059669; }
.rp-menu-link.i-cetak i { background: #fdf2f8; color: #db2777; }
.rp-menu-link.i-absen i { background: #fff1f2; color: #e11d48; }

.rp-chips {
    margin-left: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}
.rp-chip {
    font-size: 0.7rem;
    font-weight: 700;
    color: #475569;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    padding: 0.28rem 0.7rem;
}
.rp-chip b {
    color: #1e40af;
    font-weight: 800;
    margin-left: 0.2rem;
}

/* Overview strip */
.rp-overview {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0.65rem;
    margin-bottom: 1rem;
}
@media (max-width: 768px) {
    .rp-overview { grid-template-columns: repeat(2, 1fr); }
}
.rp-ov-card {
    background: #fff;
    border-radius: 14px;
    border: 1px solid #e8eef7;
    box-shadow: 0 2px 12px rgba(15,23,42,0.04);
    padding: 0.85rem 0.95rem;
    display: flex;
    align-items: center;
    gap: 0.7rem;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    animation: rpFadeUp 0.4s ease both;
}
.rp-ov-card:nth-child(1) { animation-delay: 0.08s; }
.rp-ov-card:nth-child(2) { animation-delay: 0.12s; }
.rp-ov-card:nth-child(3) { animation-delay: 0.16s; }
.rp-ov-card:nth-child(4) { animation-delay: 0.2s; }
.rp-ov-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(15,23,42,0.08);
}
.rp-ov-icon {
    width: 42px; height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.rp-ov-card:nth-child(1) .rp-ov-icon { background: #eff6ff; color: #2563eb; }
.rp-ov-card:nth-child(2) .rp-ov-icon { background: #f0fdf4; color: #16a34a; }
.rp-ov-card:nth-child(3) .rp-ov-icon { background: #fef3c7; color: #d97706; }
.rp-ov-card:nth-child(4) .rp-ov-icon { background: #fdf2f8; color: #db2777; }
.rp-ov-val {
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1;
    color: #0f172a;
}
.rp-ov-label {
    font-size: 0.68rem;
    font-weight: 600;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-top: 0.15rem;
}

/* Filter */
.rp-filter {
    background: #fff;
    border-radius: 14px;
    border: 1px solid #e8eef7;
    box-shadow: 0 2px 14px rgba(15,23,42,0.05);
    padding: 0.75rem 1rem;
    margin-bottom: 0.85rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    animation: rpFadeUp 0.45s ease 0.12s both;
}
.rp-filter label {
    font-size: 0.75rem;
    font-weight: 700;
    color: #475569;
    margin: 0;
}
.rp-filter .form-select,
.rp-filter .form-control {
    border-radius: 10px;
    border: 1.5px solid #e2e8f0;
    font-size: 0.78rem;
    padding: 0.42rem 0.65rem;
    background-color: #f8fafc;
    transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
}
.rp-filter .form-select:focus,
.rp-filter .form-control:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
    background: #fff;
}
.rp-filter .btn-primary {
    border-radius: 10px;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 0.42rem 0.95rem;
    border: none;
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    box-shadow: 0 3px 10px rgba(37,99,235,0.28);
}
.rp-filter .btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(37,99,235,0.35);
}
.rp-filter .btn-outline-secondary {
    border-radius: 10px;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 0.42rem 0.85rem;
}

/* Table shell */
.rp-table-shell {
    background: #fff;
    border-radius: 16px;
    border: 1px solid #e8eef7;
    box-shadow: 0 4px 22px rgba(15,23,42,0.06);
    overflow: hidden;
    animation: rpFadeUp 0.5s ease 0.16s both;
}
.rp-table-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem 1.05rem;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    border-bottom: 1px solid #e2e8f0;
}
.rp-table-head .rp-th-title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.86rem;
    font-weight: 800;
    color: #0f172a;
}
.rp-table-head .rp-th-title i { color: #2563eb; }
.rp-table-head .rp-th-meta {
    font-size: 0.72rem;
    font-weight: 600;
    color: #94a3b8;
}
.rp-table-shell .table {
    font-size: 0.79rem;
    margin: 0;
}
.rp-table-shell thead th {
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    color: #64748b;
    background: #fff;
    border-bottom: 2px solid #e2e8f0;
    padding: 0.75rem 0.85rem;
    white-space: nowrap;
}
.rp-table-shell tbody td {
    padding: 0.65rem 0.85rem;
    vertical-align: middle;
}
.rp-table-shell tbody tr {
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.2s ease;
}
.rp-table-shell tbody tr:hover {
    background: linear-gradient(90deg, #eff6ff, #f8fbff);
}
.rp-table-shell tbody tr:hover .rp-student-name { color: #1d4ed8; }
.rp-table-shell tbody tr { opacity: 0; animation: rpFadeLeft 0.35s ease forwards; }
.rp-table-shell tbody tr:nth-child(1) { animation-delay: 0.04s; }
.rp-table-shell tbody tr:nth-child(2) { animation-delay: 0.08s; }
.rp-table-shell tbody tr:nth-child(3) { animation-delay: 0.12s; }
.rp-table-shell tbody tr:nth-child(4) { animation-delay: 0.16s; }
.rp-table-shell tbody tr:nth-child(5) { animation-delay: 0.2s; }
.rp-table-shell tbody tr:nth-child(n+6) { animation-delay: 0.24s; }

.rp-no {
    color: #94a3b8;
    font-weight: 700;
    font-size: 0.75rem;
}
.rp-student {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    min-width: 160px;
}
.rp-avatar {
    width: 34px; height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 800;
    font-size: 0.78rem;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(0,0,0,0.12);
}
.rp-student-name {
    font-weight: 700;
    color: #1e293b;
    font-size: 0.82rem;
    line-height: 1.25;
    transition: color 0.2s ease;
}
.rp-student-id {
    font-size: 0.68rem;
    color: #94a3b8;
    font-family: Consolas, 'SF Mono', monospace;
    line-height: 1.35;
}
.rp-kelas {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1e40af;
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.28em 0.65em;
    border-radius: 8px;
}
.rp-fase {
    display: inline-flex;
    min-width: 28px;
    justify-content: center;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    color: #475569;
    font-size: 0.72rem;
    font-weight: 800;
    padding: 0.25em 0.55em;
    border-radius: 8px;
}
.rp-status {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 0.28rem;
    min-width: 72px;
}
.rp-status .badge {
    font-size: 0.68rem;
    font-weight: 700;
    padding: 0.3em 0.55em;
    border-radius: 8px;
    letter-spacing: 0.2px;
}
.rp-prog {
    width: 64px;
    height: 5px;
    background: #e2e8f0;
    border-radius: 99px;
    overflow: hidden;
}
.rp-prog > span {
    display: block;
    height: 100%;
    border-radius: 99px;
    transition: width 0.5s ease;
}
.rp-actions {
    display: flex;
    gap: 0.3rem;
    justify-content: center;
    flex-wrap: wrap;
}
.rp-act {
    width: 30px; height: 30px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    font-size: 0.78rem;
    border: 1.5px solid;
    background: #fff;
    transition: all 0.22s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    text-decoration: none;
}
.rp-act:hover {
    transform: translateY(-3px) scale(1.08);
    box-shadow: 0 6px 14px rgba(0,0,0,0.12);
}
.rp-act-nilai { color: #d97706; border-color: #fcd34d; }
.rp-act-nilai:hover { background: #d97706; color: #fff; border-color: #d97706; }
.rp-act-catatan { color: #2563eb; border-color: #93c5fd; }
.rp-act-catatan:hover { background: #2563eb; color: #fff; border-color: #2563eb; }
.rp-act-ekskul { color: #0891b2; border-color: #67e8f9; }
.rp-act-ekskul:hover { background: #0891b2; color: #fff; border-color: #0891b2; }
.rp-act-cetak { color: #16a34a; border-color: #86efac; }
.rp-act-cetak:hover { background: #16a34a; color: #fff; border-color: #16a34a; }

/* Ketidakhadiran — S/I/T (Sakit · Izin · Tanpa Keterangan) */
.rp-abs {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.25em 0.55em;
    font-size: 0.72rem;
    font-weight: 700;
    color: #475569;
    white-space: nowrap;
}
.rp-abs b {
    font-size: 0.62rem;
    font-weight: 800;
    margin-right: 0.08rem;
}
.rp-abs .a-s { color: #d97706; }
.rp-abs .a-i { color: #2563eb; }
.rp-abs .a-t { color: #dc2626; }
.rp-abs.has {
    background: #fffbeb;
    border-color: #fde68a;
}

.rp-empty {
    padding: 3rem 1rem;
    text-align: center;
    color: #94a3b8;
}
.rp-empty i {
    font-size: 2.8rem;
    opacity: 0.45;
    display: block;
    margin-bottom: 0.75rem;
}
.rp-empty p { margin: 0.15rem 0; font-weight: 500; font-size: 0.88rem; }
.rp-empty .hint { font-size: 0.72rem; color: #cbd5e1; }

@keyframes rpFadeUp {
    from { opacity: 0; transform: translateY(16px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes rpFadeLeft {
    from { opacity: 0; transform: translateX(-10px); }
    to { opacity: 1; transform: translateX(0); }
}
@keyframes rpPulse {
    0%, 100% { transform: scale(1); opacity: 0.45; }
    50% { transform: scale(1.08); opacity: 0.75; }
}

@media (max-width: 768px) {
    .rp-hero { padding: 1.15rem 1rem; border-radius: 16px; }
    .rp-hero h4 { font-size: 1.05rem; }
    .rp-hero .rp-badges { justify-content: flex-start; margin-top: 0.65rem; }
    .rp-chips { margin-left: 0; width: 100%; }
    .rp-table-shell thead th { font-size: 0.62rem; padding: 0.55rem 0.5rem; }
    .rp-table-shell tbody td { padding: 0.5rem 0.55rem; }
    .rp-act { width: 27px; height: 27px; font-size: 0.72rem; }
}
</style>

<!-- Hero -->
<div class="rp-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center" style="position:relative; z-index:1;">
            <div class="rp-hero-icon"><i class="bi bi-journal-richtext"></i></div>
            <div>
                <h4>e-Rapor SMP</h4>
                <p class="rp-sub">
                    <?= e($ta_aktif['nama'] ?? 'Tahun Ajaran') ?> · <?= e($ta_aktif['semester'] ?? '-') ?>
                    <?php if (!empty($sekolah['nama_sekolah'])): ?>
                        <br><span style="opacity:0.8;"><?= e($sekolah['nama_sekolah']) ?></span>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="d-flex flex-column align-items-end gap-2">
            <div class="rp-badges">
                <?php if ($ta_aktif): ?>
                <span class="rp-badge"><i class="bi bi-calendar3"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
                <?php endif; ?>
                <span class="rp-badge"><i class="bi bi-mortarboard"></i>Fase D / E / F</span>
            </div>
            <div class="d-flex gap-2 flex-wrap justify-content-end">
                <?php if (get_user_role() === 'admin'): ?>
                <a href="<?= base_url('/pages/rapor/setting.php') ?>" class="btn-ghost-light">
                    <i class="bi bi-gear me-1"></i> Setting
                </a>
                <?php endif; ?>
                <a href="<?= base_url('/pages/rapor/rekap.php' . ($filter_kelas ? '?kelas='.$filter_kelas : '')) ?>" class="btn-ghost-light">
                    <i class="bi bi-table me-1"></i> Rekap Nilai PSAS
                </a>
                <a href="<?= base_url('/pages/rapor/download.php') ?>" class="btn-ghost-light">
                    <i class="bi bi-file-earmark-excel me-1"></i> Download Excel
                </a>
                <a href="<?= base_url('/pages/rapor/cetak_massal.php') ?>" class="btn-white">
                    <i class="bi bi-printer me-1"></i> Cetak Massal
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Menu ringkas -->
<div class="rp-menu">
    <?php if (get_user_role() === 'admin'): ?>
    <a class="rp-menu-link i-school" href="<?= base_url('/pages/rapor/setting.php') ?>">
        <i class="bi bi-building"></i> Data Sekolah
    </a>
    <?php endif; ?>
    <a class="rp-menu-link i-nilai" href="<?= base_url('/pages/nilai/input.php') ?>">
        <i class="bi bi-pencil-square"></i> Input Nilai
    </a>
    <a class="rp-menu-link i-rapor" href="#tabel-siswa">
        <i class="bi bi-person-lines-fill"></i> Rapor PSAS
    </a>
    <a class="rp-menu-link i-school" href="<?= base_url('/pages/rapor/biodata.php') ?>">
        <i class="bi bi-person-vcard"></i> Biodata Siswa
    </a>
    <?php if (get_user_role() === 'admin'): ?>
    <a class="rp-menu-link i-import" href="<?= base_url('/pages/rapor/import_excel.php') ?>">
        <i class="bi bi-file-earmark-excel"></i> Import
    </a>
    <?php endif; ?>
    <a class="rp-menu-link i-cetak" href="<?= base_url('/pages/rapor/rekap.php' . ($filter_kelas ? '?kelas='.$filter_kelas : '')) ?>">
        <i class="bi bi-table"></i> Rekap Nilai PSAS
    </a>
    <a class="rp-menu-link i-cetak" href="<?= base_url('/pages/rapor/download.php') ?>">
        <i class="bi bi-file-earmark-excel"></i> Download Excel
    </a>
    <a class="rp-menu-link i-cetak" href="<?= base_url('/pages/rapor/cetak_massal.php') ?>">
        <i class="bi bi-printer"></i> Cetak Massal
    </a>
    <a class="rp-menu-link i-absen" href="<?= base_url('/pages/absensi_siswa/index.php') ?>">
        <i class="bi bi-calendar-check"></i> Ketidakhadiran
    </a>
    <div class="rp-chips">
        <span class="rp-chip">Kelas<b><?= $total_kelas ?></b></span>
        <span class="rp-chip">Siswa<b><?= $total_siswa ?></b></span>
        <span class="rp-chip">Nilai<b><?= $total_nilai ?></b></span>
        <span class="rp-chip">Rapor PSAS<b><?= $total_rapor ?></b></span>
    </div>
</div>

<!-- Overview -->
<div class="rp-overview">
    <div class="rp-ov-card">
        <div class="rp-ov-icon"><i class="bi bi-building"></i></div>
        <div>
            <div class="rp-ov-val"><?= $total_kelas ?></div>
            <div class="rp-ov-label">Kelas</div>
        </div>
    </div>
    <div class="rp-ov-card">
        <div class="rp-ov-icon"><i class="bi bi-people"></i></div>
        <div>
            <div class="rp-ov-val"><?= $total_siswa ?></div>
            <div class="rp-ov-label">Siswa Aktif</div>
        </div>
    </div>
    <div class="rp-ov-card">
        <div class="rp-ov-icon"><i class="bi bi-pencil-square"></i></div>
        <div>
            <div class="rp-ov-val"><?= $total_nilai ?></div>
            <div class="rp-ov-label">Record Nilai</div>
        </div>
    </div>
    <div class="rp-ov-card">
        <div class="rp-ov-icon"><i class="bi bi-file-earmark-text"></i></div>
        <div>
            <div class="rp-ov-val"><?= $total_rapor ?></div>
            <div class="rp-ov-label">Rapor PSAS</div>
        </div>
    </div>
</div>

<!-- Filter & Tabel -->
<div id="tabel-siswa">
    <div class="rp-filter">
        <label><i class="bi bi-funnel me-1"></i>Filter</label>
        <form method="GET" class="d-flex gap-2 align-items-center flex-wrap m-0">
            <select name="kelas" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Kelas</option>
                <?php $rombels->data_seek(0); while ($r = $rombels->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
            <input type="text" name="nama" class="form-control form-control-sm" style="width:auto; min-width:140px;" placeholder="Cari nama..." value="<?= e($filter_nama) ?>">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-search me-1"></i> Terapkan
            </button>
            <?php if ($filter_kelas || $filter_nama): ?>
                <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-circle me-1"></i> Reset
                </a>
            <?php endif; ?>
        </form>
    </div>

    <div class="rp-table-shell">
        <div class="rp-table-head">
            <span class="rp-th-title"><i class="bi bi-table"></i> Daftar Siswa & Status Rapor PSAS</span>
            <span class="rp-th-meta"><?= $total_showing ?> siswa ditampilkan</span>
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Nama</th>
                        <th class="text-center">Kelas</th>
                        <th class="text-center">Nilai</th>
                        <th class="text-center">Ketidakhadiran</th>
                        <th class="text-center">Rapor PSAS</th>
                        <th class="text-center" style="width:90px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1;
                    while ($row = $result->fetch_assoc()):
                        $sid = $row['id'];
                        $jml_nilai = $nilai_stats[$sid] ?? 0;
                        $total_mapel_aktif = max(1, intval($total_mapel));
                        $pctNilai = $total_mapel_aktif > 0 ? min(100, round(($jml_nilai / $total_mapel_aktif) * 100)) : 0;

                        $stmt_cek = $conn->prepare("SELECT COUNT(*) AS jml FROM rapor WHERE siswa_id=? AND rombel_id=?");
                        $stmt_cek->bind_param("ii", $sid, $row['rombel_id']);
                        $stmt_cek->execute();
                        $ada_rapor = $stmt_cek->get_result()->fetch_assoc()['jml'] > 0;
                        $stmt_cek->close();
                    ?>
                    <tr>
                        <td class="rp-no"><?= $no++ ?></td>
                        <td>
                            <span class="rp-student-name"><?= e($row['nama_lengkap']) ?></span>
                        </td>
                        <td class="text-center">
                            <span class="rp-kelas"><?= e($row['nama_kelas']) ?></span>
                        </td>
                        <td class="text-center">
                            <?php if ($pctNilai >= 100): ?>
                                <span class="badge bg-success">Lengkap</span>
                            <?php elseif ($jml_nilai > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $jml_nilai ?>/<?= $total_mapel_aktif ?></span>
                            <?php else: ?>
                                <span class="badge bg-danger">Belum</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php $ab = $absensi_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0]; ?>
                            <span class="rp-abs<?= ($ab['sakit'] + $ab['izin'] + $ab['alpha']) > 0 ? ' has' : '' ?>"
                                  title="Sakit <?= $ab['sakit'] ?> hari · Izin <?= $ab['izin'] ?> hari · Tanpa Keterangan <?= $ab['alpha'] ?> hari">
                                <b class="a-s">S</b><?= $ab['sakit'] ?>
                                <b class="a-i">I</b><?= $ab['izin'] ?>
                                <b class="a-t">T</b><?= $ab['alpha'] ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $ada_rapor ? 'bg-success' : 'bg-secondary' ?>">
                                <?= $ada_rapor ? 'Ada' : 'Belum' ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <div class="rp-actions">
                                <a href="input_catatan.php?siswa_id=<?= $sid ?>&kelas=<?= $row['rombel_id'] ?>" class="rp-act rp-act-catatan" title="Input Rapor PSAS"><i class="bi bi-journal-text"></i></a>
                                <a href="cetak.php?id=<?= $sid ?>" class="rp-act rp-act-cetak" title="Cetak Rapor" target="_blank"><i class="bi bi-printer"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($total_showing === 0): ?>
                    <tr>
                        <td colspan="7">
                            <div class="rp-empty">
                                <i class="bi bi-inbox"></i>
                                <p>Tidak ada data siswa ditemukan</p>
                                <p class="hint">Coba ubah filter kelas atau kata kunci nama</p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
