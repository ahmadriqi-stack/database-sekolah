<?php
$page_title = 'Rapor PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';
ensure_psts_tables($conn);

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// All subjects with jenis and tingkat — kecuali Al-Qur'an (kode 001) yang tidak dipakai PSTS
$all_mapel = $conn->query("SELECT id, nama_jabatan, kode, jenis, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, kode ASC")->fetch_all(MYSQLI_ASSOC);

$total_siswa = $conn->query("SELECT COUNT(*) AS jml FROM siswa WHERE status='aktif'")->fetch_assoc()['jml'];
$total_kelas = $conn->query("SELECT COUNT(*) AS jml FROM rombel")->fetch_assoc()['jml'];

// Count PSTS per jabatan
$mapel_stats = [];
if ($ta_aktif) {
    $ta_id = intval($ta_aktif['id']);
    $mapel_ids = array_map('intval', array_column($all_mapel, 'id'));
    if (!empty($mapel_ids)) {
        $placeholders = implode(',', array_fill(0, count($mapel_ids), '?'));
        $types_count = str_repeat('i', count($mapel_ids)) . 'i';
        $params_count = array_merge($mapel_ids, [$ta_id]);
        $stmt_count = $conn->prepare("SELECT jabatan_id, COUNT(DISTINCT siswa_id) AS jml_ada FROM psts WHERE jabatan_id IN ($placeholders) AND tahun_ajaran_id = ? GROUP BY jabatan_id");
        $stmt_count->bind_param($types_count, ...$params_count);
        $stmt_count->execute();
        $res_count = $stmt_count->get_result();
        while ($rc = $res_count->fetch_assoc()) { $mapel_stats[$rc['jabatan_id']] = $rc['jml_ada']; }
        $stmt_count->close();
    }
}

// Filter
$filter_kelas = intval($_GET['kelas'] ?? 0);
$filter_tingkat = intval($_GET['tingkat'] ?? 0);

// Query siswa
$sql_s = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
if (get_user_role() !== 'admin') { $sql_s .= " AND r.wali_kelas_id=" . intval(get_current_guru_id()); }
$params_s = []; $types_s = '';
if ($filter_kelas) { $sql_s .= " AND s.rombel_id=?"; $params_s[] = $filter_kelas; $types_s .= 'i'; }
if ($filter_tingkat) { $sql_s .= " AND r.tingkat=?"; $params_s[] = $filter_tingkat; $types_s .= 'i'; }
$sql_s .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";
if ($types_s) {
    $stmt_s = $conn->prepare($sql_s); $stmt_s->bind_param($types_s, ...$params_s); $stmt_s->execute();
    $result_siswa = $stmt_s->get_result();
} else {
    $result_siswa = $conn->query($sql_s);
}

$rombels = get_user_role() === 'admin'
    ? $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas")
    : $conn->query("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=" . intval(get_current_guru_id()) . " ORDER BY tingkat, nama_kelas");

// Kelas filter for mapel tab (use rombel_id)
$kelas_filter = intval($_GET['kelas_mapel'] ?? 0);
$kelas_nama = '';
if ($kelas_filter > 0) {
    $kr = fetch_one($conn, "SELECT nama_kelas FROM rombel WHERE id=?", [$kelas_filter], "i");
    if ($kr) $kelas_nama = $kr['nama_kelas'];
}

// Get rombel list for sub-tabs
$rombel_list_query = get_user_role() === 'admin'
    ? $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas")
    : $conn->query("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=" . intval(get_current_guru_id()) . " ORDER BY tingkat, nama_kelas");
$rombel_list = $rombel_list_query->fetch_all(MYSQLI_ASSOC);

// Get siswa count per rombel
$rombel_siswa_count = [];
$rc_data = get_user_role() === 'admin'
    ? $conn->query("SELECT rombel_id, COUNT(*) as jml FROM siswa WHERE status='aktif' GROUP BY rombel_id")
    : $conn->query("SELECT s.rombel_id, COUNT(*) as jml FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=" . intval(get_current_guru_id()) . " GROUP BY s.rombel_id");
while ($row = $rc_data->fetch_assoc()) {
    $rombel_siswa_count[$row['rombel_id']] = $row['jml'];
}

// Separate subjects by jenis from database
$bidang_studi = [];
$mulok = [];
foreach ($all_mapel as $m) {
    if ($m['jenis'] === 'mulok') {
        $mulok[] = $m;
    } else {
        $bidang_studi[] = $m;
    }
}

// Filter by rombel if selected (show subjects that apply to that class)
function filterByRombel($list, $rombel_id, $rombel_list) {
    if ($rombel_id <= 0) return $list;
    $tingkat = 0;
    foreach ($rombel_list as $r) {
        if ($r['id'] == $rombel_id) { $tingkat = $r['tingkat']; break; }
    }
    if ($tingkat <= 0) return $list;
    return array_filter($list, function($m) use ($tingkat) {
        $mt = intval($m['tingkat']);
        if ($mt == 0) return true;
        if ($mt == 89 && ($tingkat == 8 || $tingkat == 9)) return true;
        return $mt == $tingkat;
    });
}

$bidang_filtered = filterByRombel($bidang_studi, $kelas_filter, $rombel_list);
$mulok_filtered = filterByRombel($mulok, $kelas_filter, $rombel_list);

$avatarColors = ['#7c3aed','#a855f7','#2563eb','#0891b2','#059669','#d97706','#db2777','#6366f1'];

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══ PSTS — Polished purple theme ═══ */
.ps-page-bg {
    min-height: 40vh;
}

.ps-hero {
    background: linear-gradient(135deg, #2e1065 0%, #5b21b6 30%, #7c3aed 60%, #a855f7 100%);
    border-radius: 20px;
    padding: 1.5rem 1.8rem;
    color: #fff;
    position: relative;
    overflow: hidden;
    margin-bottom: 1rem;
    box-shadow: 0 10px 36px rgba(109,40,217,0.35);
    animation: psFadeUp 0.45s ease;
}
.ps-hero::before,
.ps-hero::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}
.ps-hero::before {
    width: 220px; height: 220px;
    top: -70px; right: -40px;
    background: radial-gradient(circle, rgba(255,255,255,0.16), transparent 70%);
    animation: psPulse 5s ease-in-out infinite;
}
.ps-hero::after {
    width: 150px; height: 150px;
    bottom: -40px; left: -20px;
    background: radial-gradient(circle, rgba(216,180,254,0.22), transparent 70%);
    animation: psPulse 6s ease-in-out infinite 0.8s;
}
.ps-hero .ps-icon {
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
.ps-hero h4 {
    font-weight: 800;
    font-size: 1.25rem;
    margin: 0;
    letter-spacing: -0.3px;
    position: relative;
    z-index: 1;
}
.ps-hero .ps-sub {
    font-size: 0.8rem;
    opacity: 0.88;
    margin: 0.25rem 0 0;
    position: relative;
    z-index: 1;
}
.ps-badge {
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
    text-decoration: none;
    transition: all 0.2s ease;
}
.ps-badge:hover {
    background: rgba(255,255,255,0.24);
    transform: translateY(-1px);
    color: #fff;
}

/* Stats */
.ps-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.7rem;
    margin-bottom: 1rem;
}
@media (max-width: 768px) { .ps-stats { grid-template-columns: 1fr; } }
.ps-stat {
    background: #fff;
    border-radius: 14px;
    padding: 0.9rem 1rem;
    box-shadow: 0 2px 14px rgba(46,16,101,0.05);
    border: 1px solid #ede9fe;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    animation: psFadeUp 0.4s ease both;
}
.ps-stat:nth-child(1) { animation-delay: 0.06s; }
.ps-stat:nth-child(2) { animation-delay: 0.1s; }
.ps-stat:nth-child(3) { animation-delay: 0.14s; }
.ps-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(46,16,101,0.08);
}
.ps-stat .stat-icon {
    width: 42px; height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.ps-stat .stat-value {
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1;
    color: #0f172a;
}
.ps-stat .stat-label {
    font-size: 0.68rem;
    color: #94a3b8;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-top: 0.15rem;
}

/* Main tabs */
.ps-tabs {
    display: flex;
    gap: 0.45rem;
    margin-bottom: 0.85rem;
    flex-wrap: wrap;
}
.ps-tab {
    padding: 0.55rem 1.15rem;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 700;
    border: 2px solid #e9d5ff;
    background: #fff;
    color: #6b7280;
    cursor: pointer;
    transition: all 0.25s ease;
    display: flex;
    align-items: center;
    gap: 0.4rem;
    user-select: none;
}
.ps-tab:hover {
    border-color: #c4b5fd;
    color: #6d28d9;
    background: #faf5ff;
}
.ps-tab.active {
    background: linear-gradient(135deg, #7c3aed, #a855f7);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 4px 14px rgba(124,58,237,0.32);
}

/* Filter bar */
.ps-filter {
    background: #fff;
    border-radius: 14px;
    border: 1px solid #ede9fe;
    box-shadow: 0 2px 14px rgba(46,16,101,0.04);
    padding: 0.75rem 1rem;
    margin-bottom: 0.85rem;
    animation: psFadeUp 0.4s ease 0.08s both;
}
.ps-filter form {
    display: flex;
    flex-wrap: wrap;
    gap: 0.55rem;
    align-items: center;
}
.ps-filter label {
    font-size: 0.75rem;
    font-weight: 700;
    color: #5b21b6;
    margin: 0;
}
.ps-filter .form-select {
    border-radius: 10px;
    border: 1.5px solid #e9d5ff;
    font-size: 0.78rem;
    padding: 0.42rem 0.65rem;
    background-color: #faf5ff;
    min-width: 140px;
    transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
}
.ps-filter .form-select:focus {
    border-color: #7c3aed;
    box-shadow: 0 0 0 3px rgba(124,58,237,0.12);
    background: #fff;
}
.ps-filter .btn-apply {
    border-radius: 10px;
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0.42rem 0.95rem;
    border: none;
    color: #fff;
    background: linear-gradient(135deg, #7c3aed, #9333ea);
    box-shadow: 0 3px 10px rgba(124,58,237,0.28);
    transition: all 0.2s ease;
}
.ps-filter .btn-apply:hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(124,58,237,0.35);
    color: #fff;
}

/* Subject cards */
.ps-section-title {
    font-size: 0.74rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #6b7280;
    margin-bottom: 0.55rem;
    padding-left: 2px;
}
.ps-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
    gap: 0.65rem;
    margin-bottom: 1.1rem;
}
.ps-card {
    background: #fff;
    border-radius: 14px;
    padding: 0.95rem 1rem;
    border: 1.5px solid #f3e8ff;
    box-shadow: 0 2px 10px rgba(46,16,101,0.04);
    transition: all 0.22s ease;
    cursor: pointer;
    text-decoration: none;
    color: inherit;
    display: block;
    position: relative;
    overflow: hidden;
    animation: psFadeUp 0.35s ease both;
}
.ps-card::after {
    content: '';
    position: absolute;
    bottom: 0; left: 0; right: 0;
    height: 3px;
    background: transparent;
    transition: background 0.25s ease;
}
.ps-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(46,16,101,0.1);
    border-color: #c4b5fd;
    color: inherit;
}
.ps-card:hover::after {
    background: linear-gradient(90deg, #7c3aed, #c084fc);
}
.ps-card.is-mulok { border-color: #fde68a; background: linear-gradient(180deg, #fffbeb, #fff); }
.ps-card.is-mulok::after { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
.ps-card.is-mulok:hover { border-color: #fbbf24; }
.ps-card .ps-card-name {
    font-size: 0.82rem;
    font-weight: 800;
    color: #1e1b4b;
    margin-bottom: 0.35rem;
    line-height: 1.3;
}
.ps-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.66rem;
    font-weight: 700;
    padding: 0.22em 0.55em;
    border-radius: 7px;
}
.ps-chip-ok { background: #dcfce7; color: #166534; }
.ps-chip-no { background: #fef3c7; color: #92400e; }
.ps-chip-kelas {
    background: #ede9fe;
    color: #6d28d9;
    margin-left: 0.25rem;
}
.ps-kode {
    display: inline-block;
    margin-top: 0.45rem;
    font-family: Consolas, 'Courier New', monospace;
    font-size: 0.68rem;
    font-weight: 700;
    color: #7c3aed;
    background: linear-gradient(135deg, #f3e8ff, #e9d5ff);
    padding: 0.2em 0.5em;
    border-radius: 6px;
}
.ps-card.is-mulok .ps-kode {
    color: #92400e;
    background: linear-gradient(135deg, #fef3c7, #fde68a);
}

/* Table */
.ps-table-shell {
    background: #fff;
    border-radius: 16px;
    border: 1px solid #ede9fe;
    box-shadow: 0 4px 22px rgba(46,16,101,0.06);
    overflow: hidden;
    animation: psFadeUp 0.45s ease 0.1s both;
}
.ps-table-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem 1.05rem;
    background: linear-gradient(180deg, #faf5ff, #f3e8ff);
    border-bottom: 1px solid #e9d5ff;
    flex-wrap: wrap;
    gap: 0.4rem;
}
.ps-table-head .ps-th-title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.86rem;
    font-weight: 800;
    color: #2e1065;
}
.ps-table-head .ps-th-title i { color: #7c3aed; }
.ps-table-head .ps-th-meta {
    font-size: 0.72rem;
    font-weight: 600;
    color: #a78bfa;
}
.ps-table {
    width: 100%;
    font-size: 0.79rem;
    margin: 0;
    border-collapse: collapse;
}
.ps-table thead th {
    font-size: 0.68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    color: #6b7280;
    background: #fff;
    border-bottom: 2px solid #e9d5ff;
    padding: 0.75rem 0.85rem;
    white-space: nowrap;
}
.ps-table tbody td {
    padding: 0.65rem 0.85rem;
    border-bottom: 1px solid #f5f3ff;
    vertical-align: middle;
}
.ps-table tbody tr {
    transition: background 0.18s ease;
    opacity: 0;
    animation: psFadeLeft 0.32s ease forwards;
}
.ps-table tbody tr:nth-child(1) { animation-delay: 0.04s; }
.ps-table tbody tr:nth-child(2) { animation-delay: 0.08s; }
.ps-table tbody tr:nth-child(3) { animation-delay: 0.12s; }
.ps-table tbody tr:nth-child(4) { animation-delay: 0.16s; }
.ps-table tbody tr:nth-child(5) { animation-delay: 0.2s; }
.ps-table tbody tr:nth-child(n+6) { animation-delay: 0.24s; }
.ps-table tbody tr:hover { background: linear-gradient(90deg, #faf5ff, #f5f3ff); }
.ps-table tbody tr:hover .ps-student-name { color: #6d28d9; }

.ps-no { color: #a78bfa; font-weight: 700; font-size: 0.75rem; }
.ps-student {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    min-width: 160px;
}
.ps-avatar {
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
.ps-student-name {
    font-weight: 700;
    color: #1e1b4b;
    font-size: 0.82rem;
    line-height: 1.25;
    transition: color 0.2s ease;
}
.ps-student-id {
    font-size: 0.68rem;
    color: #a78bfa;
    font-family: Consolas, 'SF Mono', monospace;
    line-height: 1.35;
}
.ps-kelas {
    display: inline-flex;
    background: linear-gradient(135deg, #ede9fe, #ddd6fe);
    color: #5b21b6;
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.28em 0.65em;
    border-radius: 8px;
}
.ps-badge-ok,
.ps-badge-no {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.32em 0.65em;
    border-radius: 8px;
    font-size: 0.7rem;
    font-weight: 700;
}
.ps-badge-ok { background: #dcfce7; color: #166534; }
.ps-badge-no { background: #fef3c7; color: #92400e; }

.ps-actions {
    display: flex;
    gap: 0.3rem;
    justify-content: center;
    flex-wrap: wrap;
}
.ps-act {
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
.ps-act:hover {
    transform: translateY(-3px) scale(1.08);
    box-shadow: 0 6px 14px rgba(0,0,0,0.12);
}
.ps-act-input { color: #7c3aed; border-color: #c4b5fd; }
.ps-act-input:hover { background: #7c3aed; color: #fff; border-color: #7c3aed; }
.ps-act-cetak { color: #16a34a; border-color: #86efac; }
.ps-act-cetak:hover { background: #16a34a; color: #fff; border-color: #16a34a; }
.ps-act-detail { color: #0891b2; border-color: #67e8f9; }
.ps-act-detail:hover { background: #0891b2; color: #fff; border-color: #0891b2; }

.ps-empty {
    padding: 2.5rem 1rem;
    text-align: center;
    color: #a78bfa;
}
.ps-empty i {
    font-size: 2.5rem;
    opacity: 0.4;
    display: block;
    margin-bottom: 0.6rem;
}
.ps-empty p { margin: 0.15rem 0; font-weight: 500; font-size: 0.86rem; }

@keyframes psFadeUp {
    from { opacity: 0; transform: translateY(14px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes psFadeLeft {
    from { opacity: 0; transform: translateX(-8px); }
    to { opacity: 1; transform: translateX(0); }
}
@keyframes psPulse {
    0%, 100% { transform: scale(1); opacity: 0.45; }
    50% { transform: scale(1.08); opacity: 0.75; }
}

@media (max-width: 768px) {
    .ps-hero { padding: 1.15rem 1rem; border-radius: 16px; }
    .ps-hero h4 { font-size: 1.05rem; }
    .ps-table thead th { font-size: 0.62rem; padding: 0.55rem 0.5rem; }
    .ps-table tbody td { padding: 0.5rem 0.55rem; }
    .ps-act { width: 27px; height: 27px; font-size: 0.72rem; }
    .ps-filter .form-select { min-width: 120px; }
}
</style>

<!-- HERO -->
<div class="ps-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center" style="position:relative; z-index:1;">
            <div class="ps-icon"><i class="bi bi-journal-bookmark-fill"></i></div>
            <div>
                <h4>Rapor PSTS</h4>
                <p class="ps-sub">Penilaian Sumatif Tengah Semester — Kurikulum Merdeka</p>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap" style="position:relative; z-index:1;">
            <?php if ($ta_aktif): ?>
                <span class="ps-badge"><i class="bi bi-calendar3"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <a href="<?= base_url('/pages/psts/atur_urutan.php') ?>" class="ps-badge">
                <i class="bi bi-sort-numeric-down"></i> Atur Urutan
            </a>
        </div>
    </div>
</div>

<!-- STATS -->
<div class="ps-stats">
    <div class="ps-stat">
        <div class="stat-icon" style="background:linear-gradient(135deg,#ede9fe,#ddd6fe); color:#5b21b6;"><i class="bi bi-people-fill"></i></div>
        <div><div class="stat-value"><?= $total_siswa ?></div><div class="stat-label">Total Siswa</div></div>
    </div>
    <div class="ps-stat">
        <div class="stat-icon" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1e40af;"><i class="bi bi-grid-3x3-gap-fill"></i></div>
        <div><div class="stat-value"><?= $total_kelas ?></div><div class="stat-label">Total Kelas</div></div>
    </div>
    <div class="ps-stat">
        <div class="stat-icon" style="background:linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e;"><i class="bi bi-journal-bookmark-fill"></i></div>
        <div><div class="stat-value"><?= count($all_mapel) ?></div><div class="stat-label">Mata Pelajaran</div></div>
    </div>
</div>

<!-- MAIN TABS -->
<?php $tab = ($_GET['tab'] ?? 'mapel') === 'siswa' ? 'siswa' : 'mapel'; ?>
<div class="ps-tabs">
    <div class="ps-tab <?= $tab==='mapel' ? 'active' : '' ?>" onclick="switchMainTab('mapel')">
        <i class="bi bi-grid-3x3-gap"></i> Per Mapel
    </div>
    <div class="ps-tab <?= $tab==='siswa' ? 'active' : '' ?>" onclick="switchMainTab('siswa')">
        <i class="bi bi-people"></i> Daftar Siswa
    </div>
</div>

<?php if ($tab === 'mapel'): ?>
<!-- ═══ VIEW PER MAPEL ═══ -->

<?php if (!empty($bidang_filtered)): ?>
<div class="ps-section-title"><i class="bi bi-journal-bookmark me-1"></i>Bidang Studi</div>
<div class="ps-grid">
<?php foreach ($bidang_filtered as $m):
    $ada = $mapel_stats[$m['id']] ?? 0;
?>
    <a href="<?= base_url("/pages/psts/input_mapel.php?jabatan_id={$m['id']}") ?>" class="ps-card">
        <div class="ps-card-name">
            <?= e($m['nama_jabatan']) ?>
            <?php if ($m['tingkat'] == 89): ?>
                <span class="ps-chip ps-chip-kelas">Kelas 8 & 9</span>
            <?php elseif ($m['tingkat'] > 0): ?>
                <span class="ps-chip ps-chip-kelas">Kelas <?= $m['tingkat'] ?></span>
            <?php endif; ?>
        </div>
        <span class="ps-chip <?= $ada >= $total_siswa ? 'ps-chip-ok' : 'ps-chip-no' ?>">
            <i class="bi <?= $ada >= $total_siswa ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i>
            <?= $ada ?>/<?= $total_siswa ?> siswa
        </span>
        <div><span class="ps-kode"><?= e($m['kode']) ?></span></div>
    </a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($mulok_filtered)): ?>
<div class="ps-section-title" style="margin-top:0.35rem;"><i class="bi bi-star me-1"></i>Muatan Lokal</div>
<div class="ps-grid">
<?php foreach ($mulok_filtered as $m):
    $ada = $mapel_stats[$m['id']] ?? 0;
?>
    <a href="<?= base_url("/pages/psts/input_mapel.php?jabatan_id={$m['id']}") ?>" class="ps-card is-mulok">
        <div class="ps-card-name">
            <?= e($m['nama_jabatan']) ?>
            <?php if ($m['tingkat'] == 89): ?>
                <span class="ps-chip ps-chip-kelas">Kelas 8 & 9</span>
            <?php elseif ($m['tingkat'] > 0): ?>
                <span class="ps-chip ps-chip-kelas">Kelas <?= $m['tingkat'] ?></span>
            <?php endif; ?>
        </div>
        <span class="ps-chip <?= $ada >= $total_siswa ? 'ps-chip-ok' : 'ps-chip-no' ?>">
            <i class="bi <?= $ada >= $total_siswa ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i>
            <?= $ada ?>/<?= $total_siswa ?> siswa
        </span>
        <div><span class="ps-kode"><?= e($m['kode']) ?></span></div>
    </a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (empty($bidang_filtered) && empty($mulok_filtered)): ?>
<div class="ps-empty">
    <i class="bi bi-inbox"></i>
    <p>Tidak ada mata pelajaran untuk <?= $kelas_nama ? e($kelas_nama) : 'kelas ini' ?>.</p>
</div>
<?php endif; ?>

<?php else: ?>
<!-- ═══ VIEW DAFTAR SISWA ═══ -->

<div class="ps-filter">
    <form method="GET">
        <input type="hidden" name="tab" value="siswa">
        <label><i class="bi bi-funnel me-1"></i>Filter</label>
        <select name="tingkat" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Tingkat</option>
            <option value="7" <?= $filter_tingkat==7 ? 'selected' : '' ?>>Kelas 7</option>
            <option value="8" <?= $filter_tingkat==8 ? 'selected' : '' ?>>Kelas 8</option>
            <option value="9" <?= $filter_tingkat==9 ? 'selected' : '' ?>>Kelas 9</option>
        </select>
        <select name="kelas" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Kelas</option>
            <?php $rombels ? $rombels->data_seek(0) : null; while ($r = $rombels->fetch_assoc()): ?>
                <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
            <?php endwhile; ?>
        </select>
        <button type="submit" class="btn-apply"><i class="bi bi-search me-1"></i>Terapkan</button>
        <?php if ($filter_kelas || $filter_tingkat): ?>
            <a href="?tab=siswa" class="btn btn-outline-secondary btn-sm" style="border-radius:10px; font-size:0.76rem;">
                <i class="bi bi-x-circle me-1"></i>Reset
            </a>
        <?php endif; ?>
    </form>
</div>

<div class="ps-table-shell">
    <div class="ps-table-head">
        <span class="ps-th-title"><i class="bi bi-table"></i> Daftar Siswa</span>
        <span class="ps-th-meta"><?= $result_siswa->num_rows ?> siswa ditampilkan</span>
    </div>
    <div class="table-responsive">
        <table class="ps-table">
            <thead>
                <tr>
                    <th width="40">No</th>
                    <th>Nama Siswa</th>
                    <th class="text-center">Kelas</th>
                    <th class="text-center">Status PSTS</th>
                    <th class="text-center" width="110">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php $no = 1; while ($s = $result_siswa->fetch_assoc()):
                $ta_id = $ta_aktif['id'] ?? 0;
                $chk_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM psts WHERE siswa_id = ? AND tahun_ajaran_id = ?");
                $chk_stmt->bind_param("ii", $s['id'], $ta_id);
                $chk_stmt->execute();
                $chk = $chk_stmt->get_result()->fetch_assoc();
                $chk_stmt->close();
                $has = $chk['c'] > 0;
                $initial = mb_strtoupper(mb_substr($s['nama_lengkap'], 0, 1));
                $avColor = $avatarColors[($no - 1) % count($avatarColors)];
            ?>
                <tr>
                    <td class="ps-no"><?= $no++ ?></td>
                    <td>
                        <div class="ps-student">
                            <span class="ps-avatar" style="background:linear-gradient(135deg, <?= $avColor ?>, <?= $avColor ?>cc);"><?= $initial ?></span>
                            <div>
                                <div class="ps-student-name"><?= e($s['nama_lengkap']) ?></div>
                                <div class="ps-student-id">NIS <?= e($s['nis'] ?? '-') ?> · NISN <?= e($s['nisn'] ?? '-') ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="text-center"><span class="ps-kelas"><?= e($s['nama_kelas']) ?></span></td>
                    <td class="text-center">
                        <?php if ($has): ?>
                            <span class="ps-badge-ok"><i class="bi bi-check-circle-fill"></i>Lengkap</span>
                        <?php else: ?>
                            <span class="ps-badge-no"><i class="bi bi-exclamation-circle-fill"></i>Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <div class="ps-actions">
                            <a href="<?= base_url("/pages/psts/input.php?siswa_id={$s['id']}") ?>" class="ps-act ps-act-input" title="Input PSTS"><i class="bi bi-pencil-square"></i></a>
                            <a href="<?= base_url("/pages/psts/cetak.php?siswa_id={$s['id']}") ?>" class="ps-act ps-act-cetak" target="_blank" title="Cetak PSTS"><i class="bi bi-printer-fill"></i></a>
                            <a href="<?= base_url("/pages/psts/detail.php?siswa_id={$s['id']}") ?>" class="ps-act ps-act-detail" title="Detail"><i class="bi bi-eye-fill"></i></a>
                        </div>
                    </td>
                </tr>
            <?php endwhile; ?>
            <?php if ($no === 1): ?>
                <tr><td colspan="5">
                    <div class="ps-empty">
                        <i class="bi bi-inbox"></i>
                        <p>Tidak ada data siswa</p>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; ?>

<script>
function switchMainTab(tab) {
    window.location.href = '?tab=' + tab;
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
