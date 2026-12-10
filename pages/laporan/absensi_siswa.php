<?php
$page_title = 'Laporan Absensi Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$bulan = $_GET['bulan'] ?? date('m');
$tahun = $_GET['tahun'] ?? date('Y');
$kelas_id = $_GET['kelas'] ?? '';

// Guru non-admin hanya boleh lihat laporan rombel yang diampu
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
        $kelas_id = '';
    } elseif ($kelas_id !== '' && !in_array(intval($kelas_id), $allowed_rombels, true)) {
        http_response_code(403);
        echo 'Akses ditolak — hanya wali kelas rombel tersebut';
        exit;
    } elseif ($kelas_id === '') {
        $kelas_id = $allowed_rombels[0];
    }
}

// Rekap per kelas
$sql = "SELECT r.nama_kelas, r.id as rombel_id,
        COUNT(DISTINCT s.id) as total_siswa,
        SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir,
        SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit,
        SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin,
        SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha
        FROM rombel r
        LEFT JOIN siswa s ON s.rombel_id=r.id AND s.status='aktif'
        LEFT JOIN absensi_siswa a ON a.siswa_id=s.id AND MONTH(a.tanggal)=? AND YEAR(a.tanggal)=?
        GROUP BY r.id, r.nama_kelas
        ORDER BY r.tingkat, r.nama_kelas";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $bulan, $tahun);
$stmt->execute();
$rekap = $stmt->get_result();

// Detail per kelas jika dipilih
$detail = null;
if ($kelas_id) {
    $stmt2 = $conn->prepare("SELECT s.nama_lengkap, s.nis,
        SUM(CASE WHEN a.status='hadir' THEN 1 ELSE 0 END) as hadir,
        SUM(CASE WHEN a.status='sakit' THEN 1 ELSE 0 END) as sakit,
        SUM(CASE WHEN a.status='izin' THEN 1 ELSE 0 END) as izin,
        SUM(CASE WHEN a.status='alpha' THEN 1 ELSE 0 END) as alpha
        FROM siswa s
        LEFT JOIN absensi_siswa a ON a.siswa_id=s.id AND MONTH(a.tanggal)=? AND YEAR(a.tanggal)=?
        WHERE s.rombel_id=? AND s.status='aktif'
        GROUP BY s.id, s.nama_lengkap, s.nis
        ORDER BY s.nama_lengkap");
    $stmt2->bind_param("iii", $bulan, $tahun, $kelas_id);
    $stmt2->execute();
    $detail = $stmt2->get_result();
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$nama_bulan = date('F', mktime(0,0,0,$bulan,1));

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.surat-bg { position:fixed; top:0; left:0; width:100%; height:100%; z-index:-2; overflow:hidden; background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 50%,#bfdbfe 100%); }
.surat-bg .orb { position:absolute; border-radius:50%; animation:orbFloat 20s ease-in-out infinite; }
.surat-bg .orb:nth-child(1) { width:350px; height:350px; top:-120px; right:-80px; background:radial-gradient(circle,rgba(37,99,235,0.12) 0%,transparent 70%); }
.surat-bg .orb:nth-child(2) { width:280px; height:280px; bottom:-100px; left:-70px; background:radial-gradient(circle,rgba(59,130,246,0.1) 0%,transparent 70%); animation-delay:6s; }
.surat-bg .orb:nth-child(3) { width:220px; height:220px; top:45%; left:40%; background:radial-gradient(circle,rgba(96,165,250,0.08) 0%,transparent 70%); animation-delay:12s; }
@keyframes orbFloat { 0%,100%{transform:translate(0,0) scale(1);} 25%{transform:translate(35px,-35px) scale(1.08);} 50%{transform:translate(-25px,25px) scale(0.92);} 75%{transform:translate(25px,15px) scale(1.03);} }

.surat-hero { background:linear-gradient(135deg,#1e3a8a 0%,#2563eb 30%,#3b82f6 60%,#60a5fa 100%); border-radius:22px; padding:2rem 2.5rem; color:#fff; position:relative; overflow:hidden; margin-bottom:1.5rem; box-shadow:0 20px 50px rgba(37,99,235,0.3); }
.surat-hero::before { content:''; position:absolute; top:-90px; right:-70px; width:300px; height:300px; background:radial-gradient(circle,rgba(255,255,255,0.12) 0%,transparent 60%); border-radius:50%; animation:heroGlow 8s ease-in-out infinite; }
.surat-hero::after { content:''; position:absolute; bottom:-80px; left:15%; width:250px; height:250px; background:radial-gradient(circle,rgba(255,255,255,0.07) 0%,transparent 60%); border-radius:50%; animation:heroGlow 10s ease-in-out infinite reverse; }
@keyframes heroGlow { 0%,100%{transform:scale(1);opacity:0.8;} 50%{transform:scale(1.15);opacity:1;} }
.surat-hero .hero-icon { width:72px; height:72px; border-radius:18px; background:rgba(255,255,255,0.15); backdrop-filter:blur(10px); display:flex; align-items:center; justify-content:center; font-size:2rem; border:2px solid rgba(255,255,255,0.2); position:relative; z-index:2; animation:iconPulse 3s ease-in-out infinite; }
@keyframes iconPulse { 0%,100%{box-shadow:0 0 0 0 rgba(255,255,255,0.3);} 50%{box-shadow:0 0 20px 5px rgba(255,255,255,0.15);} }
.surat-hero h4 { font-weight:800; margin-bottom:0.3rem; position:relative; z-index:2; font-size:1.4rem; }
.surat-hero p { opacity:0.9; margin-bottom:0; font-size:0.88rem; position:relative; z-index:2; }
.surat-hero .btn { position:relative; z-index:2; }
.hero-particles { position:absolute; top:0; left:0; width:100%; height:100%; pointer-events:none; z-index:1; }
.particle { position:absolute; width:4px; height:4px; background:rgba(255,255,255,0.3); border-radius:50%; animation:particleFloat 15s linear infinite; }
.particle:nth-child(1){left:10%;animation-delay:0s;animation-duration:12s;} .particle:nth-child(2){left:25%;animation-delay:2s;animation-duration:14s;} .particle:nth-child(3){left:45%;animation-delay:4s;animation-duration:11s;} .particle:nth-child(4){left:65%;animation-delay:1s;animation-duration:13s;} .particle:nth-child(5){left:80%;animation-delay:3s;animation-duration:15s;} .particle:nth-child(6){left:90%;animation-delay:5s;animation-duration:10s;}
@keyframes particleFloat { 0%{transform:translateY(100px) scale(0);opacity:0;} 10%{opacity:1;transform:translateY(80px) scale(1);} 90%{opacity:1;} 100%{transform:translateY(-200px) scale(0);opacity:0;} }

.stat-card { border-radius:16px; padding:1.2rem 1.5rem; background:rgba(255,255,255,0.85); backdrop-filter:blur(12px); border:1px solid rgba(255,255,255,0.6); transition:all 0.4s cubic-bezier(0.175,0.885,0.32,1.275); position:relative; overflow:hidden; opacity:0; transform:translateY(25px); animation:fadeSlideUp 0.6s ease forwards; }
.stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:4px; background:var(--stat-color); transition:height 0.3s; }
.stat-card:hover::before { height:6px; }
.stat-card:hover { transform:translateY(-8px) scale(1.03); box-shadow:0 20px 40px rgba(0,0,0,0.12); }
.stat-card:nth-child(1){animation-delay:0.1s;} .stat-card:nth-child(2){animation-delay:0.2s;} .stat-card:nth-child(3){animation-delay:0.3s;} .stat-card:nth-child(4){animation-delay:0.4s;} .stat-card:nth-child(5){animation-delay:0.5s;} .stat-card:nth-child(6){animation-delay:0.6s;}
@keyframes fadeSlideUp { to{opacity:1;transform:translateY(0);} }
.stat-card .stat-icon { width:50px; height:50px; border-radius:14px; background:linear-gradient(135deg,var(--stat-color),var(--stat-color-light)); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.4rem; box-shadow:0 6px 15px var(--stat-shadow); transition:transform 0.3s; }
.stat-card:hover .stat-icon { transform:scale(1.1) rotate(-5deg); }
.stat-card .stat-number { font-size:2rem; font-weight:800; color:#1e293b; line-height:1; margin-bottom:2px; }
.stat-card .stat-label { font-size:0.72rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600; }

.filter-bar { background:rgba(255,255,255,0.85); backdrop-filter:blur(12px); border-radius:16px; padding:1rem 1.2rem; box-shadow:0 4px 20px rgba(0,0,0,0.05); border:1px solid rgba(255,255,255,0.6); margin-bottom:1rem; transition:all 0.3s; }
.filter-bar:focus-within { box-shadow:0 8px 30px rgba(37,99,235,0.15); border-color:rgba(37,99,235,0.3); }

.data-table { border-collapse:separate; border-spacing:0; }
.data-table thead th { font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; padding:0.8rem 1rem; background:linear-gradient(135deg,#dbeafe,#bfdbfe); color:#1e40af; border-bottom:2px solid #93c5fd; position:sticky; top:0; z-index:2; }
.data-table tbody td { font-size:0.82rem; padding:0.7rem 1rem; vertical-align:middle; border-bottom:1px solid #dbeafe; transition:all 0.2s; }
.data-table tbody tr { transition:all 0.3s cubic-bezier(0.175,0.885,0.32,1.275); animation:rowAppear 0.5s ease forwards; opacity:0; cursor:pointer; }
@keyframes rowAppear { from{opacity:0;transform:translateX(-20px);} to{opacity:1;transform:translateX(0);} }
.data-table tbody tr:hover { background:linear-gradient(90deg,#eff6ff,#dbeafe,#eff6ff); transform:scale(1.01); box-shadow:0 4px 15px rgba(37,99,235,0.1); }
.data-table tbody tr:nth-child(1){animation-delay:0.05s;} .data-table tbody tr:nth-child(2){animation-delay:0.08s;} .data-table tbody tr:nth-child(3){animation-delay:0.11s;} .data-table tbody tr:nth-child(4){animation-delay:0.14s;} .data-table tbody tr:nth-child(5){animation-delay:0.17s;} .data-table tbody tr:nth-child(n+6){animation-delay:0.20s;}

.badge { border-radius:8px; font-weight:600; font-size:0.7rem; padding:4px 10px; display:inline-flex; align-items:center; gap:4px; transition:all 0.2s; }
.badge:hover { transform:scale(1.05); }

.surat-code { font-size:0.73rem; color:#1e40af; background:linear-gradient(135deg,#dbeafe,#bfdbfe); padding:3px 8px; border-radius:6px; font-family:'Courier New',monospace; font-weight:700; display:inline-block; transition:all 0.2s; border:1px solid #93c5fd; }
.surat-code:hover { background:linear-gradient(135deg,#bfdbfe,#93c5fd); transform:scale(1.05); }

.table-container { border-radius:16px; overflow:hidden; background:rgba(255,255,255,0.9); backdrop-filter:blur(12px); border:1px solid rgba(255,255,255,0.6); box-shadow:0 4px 20px rgba(0,0,0,0.06); transition:all 0.3s; }
.table-container:hover { box-shadow:0 8px 30px rgba(0,0,0,0.1); }

.detail-container { border-radius:16px; overflow:hidden; background:rgba(255,255,255,0.9); backdrop-filter:blur(12px); border:1px solid rgba(255,255,255,0.6); box-shadow:0 4px 20px rgba(0,0,0,0.06); transition:all 0.3s; margin-top:1.5rem; }

@media print { .no-print,.surat-bg,.stat-card,.filter-bar{display:none!important;} body{background:#fff!important;} .surat-hero{display:none!important;} .table-container,.detail-container{box-shadow:none!important;border:none!important;background:#fff!important;} .data-table thead th{background:#e2e8f0!important;color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact;} .data-table tbody tr{opacity:1!important;animation:none!important;} .print-header{display:block!important;text-align:center;margin-bottom:20px;padding-bottom:10px;border-bottom:2px solid #000;} .print-header h3{font-size:14pt;margin:0;} .print-header p{font-size:10pt;color:#666;margin:3px 0 0;} }
.print-header { display:none; }
@media(max-width:768px) { .surat-hero{padding:1.5rem;border-radius:16px;} .surat-hero h4{font-size:1.1rem;} .hero-icon{width:55px;height:55px;font-size:1.5rem;} .stat-card .stat-number{font-size:1.5rem;} .data-table{font-size:0.75rem;} .data-table thead th,.data-table tbody td{padding:0.5rem 0.6rem;} }
</style>

<div class="surat-bg"><div class="orb"></div><div class="orb"></div><div class="orb"></div></div>

<div class="surat-hero no-print">
    <div class="hero-particles"><div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div></div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-4">
            <div class="hero-icon"><i class="bi bi-journal-check"></i></div>
            <div><h4>Laporan Absensi Siswa</h4><p>Rekap kehadiran siswa per kelas</p></div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= base_url('/pages/laporan/index.php') ?>" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button onclick="window.print()" class="btn btn-light btn-sm fw-bold" style="color:#1e3a8a;"><i class="bi bi-printer me-1"></i> Cetak</button>
        </div>
    </div>
</div>

<?php
// Count totals
$rekap_data = [];
$total_siswa_all = $total_h = $total_s = $total_i = $total_a = 0;
while ($row = $rekap->fetch_assoc()) {
    $rekap_data[] = $row;
    $total_siswa_all += $row['total_siswa'];
    $total_h += $row['hadir'];
    $total_s += $row['sakit'];
    $total_i += $row['izin'];
    $total_a += $row['alpha'];
}
$total_kelas = count($rekap_data);
?>

<div class="row g-3 mb-4">
    <div class="col-md-3 col-6"><div class="stat-card" style="--stat-color:#2563eb;--stat-color-light:#60a5fa;--stat-shadow:rgba(37,99,235,0.3);"><div class="d-flex align-items-center gap-3"><div class="stat-icon"><i class="bi bi-grid-3x3-gap-fill"></i></div><div><div class="stat-number" data-count="<?= $total_kelas ?>">0</div><div class="stat-label">Total Kelas</div></div></div></div></div>
    <div class="col-md-3 col-6"><div class="stat-card" style="--stat-color:#7c3aed;--stat-color-light:#a855f7;--stat-shadow:rgba(124,58,237,0.3);"><div class="d-flex align-items-center gap-3"><div class="stat-icon"><i class="bi bi-people-fill"></i></div><div><div class="stat-number" data-count="<?= $total_siswa_all ?>">0</div><div class="stat-label">Total Siswa</div></div></div></div></div>
    <div class="col-md-3 col-6"><div class="stat-card" style="--stat-color:#16a34a;--stat-color-light:#4ade80;--stat-shadow:rgba(22,163,74,0.3);"><div class="d-flex align-items-center gap-3"><div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div><div><div class="stat-number" data-count="<?= $total_h ?>">0</div><div class="stat-label">Hadir</div></div></div></div></div>
    <div class="col-md-3 col-6"><div class="stat-card" style="--stat-color:#dc2626;--stat-color-light:#f87171;--stat-shadow:rgba(220,38,38,0.3);"><div class="d-flex align-items-center gap-3"><div class="stat-icon"><i class="bi bi-person-x-fill"></i></div><div><div class="stat-number" data-count="<?= $total_a ?>">0</div><div class="stat-label">Alpha</div></div></div></div></div>
</div>

<div class="filter-bar no-print">
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-center">
        <select name="kelas" class="form-select form-select-sm" style="width:auto;border-radius:10px;border:1.5px solid #bfdbfe;">
            <option value="">📋 Semua Kelas</option>
            <?php foreach ($rekap_data as $r): ?>
                <option value="<?= $r['rombel_id'] ?>" <?= $kelas_id == $r['rombel_id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="bulan" class="form-select form-select-sm" style="width:auto;border-radius:10px;border:1.5px solid #bfdbfe;">
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= str_pad($m, 2, '0', STR_PAD_LEFT) ?>" <?= $bulan == str_pad($m, 2, '0', STR_PAD_LEFT) ? 'selected' : '' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
            <?php endfor; ?>
        </select>
        <select name="tahun" class="form-select form-select-sm" style="width:auto;border-radius:10px;border:1.5px solid #bfdbfe;">
            <?php for ($y = date('Y')-2; $y <= date('Y')+1; $y++): ?>
                <option value="<?= $y ?>" <?= $tahun == $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
        </select>
        <button type="submit" class="btn btn-sm fw-bold" style="background:linear-gradient(135deg,#2563eb,#3b82f6);color:#fff;border-radius:10px;padding:0.45rem 1.2rem;box-shadow:0 4px 12px rgba(37,99,235,0.3);"><i class="bi bi-funnel me-1"></i> Filter</button>
    </form>
</div>

<div class="d-flex gap-2 flex-wrap mb-3 no-print">
    <span class="filter-badge" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1e40af;font-size:0.72rem;padding:5px 12px;border-radius:20px;font-weight:600;display:inline-flex;align-items:center;gap:5px;border:1px solid #93c5fd;"><i class="bi bi-calendar-fill"></i> <?= $nama_bulan ?> <?= $tahun ?></span>
    <span class="filter-badge" style="background:linear-gradient(135deg,#dcfce7,#bbf7d0);color:#166534;font-size:0.72rem;padding:5px 12px;border-radius:20px;font-weight:600;display:inline-flex;align-items:center;gap:5px;border:1px solid #86efac;"><i class="bi bi-check-circle-fill"></i> <?= $total_h ?> Hadir</span>
    <span class="filter-badge" style="background:linear-gradient(135deg,#fef3c7,#fde68a);color:#92400e;font-size:0.72rem;padding:5px 12px;border-radius:20px;font-weight:600;display:inline-flex;align-items:center;gap:5px;border:1px solid #fcd34d;"><i class="bi bi-thermometer-half"></i> <?= $total_s ?> Sakit</span>
    <span class="filter-badge" style="background:linear-gradient(135deg,#fee2e2,#fecaca);color:#991b1b;font-size:0.72rem;padding:5px 12px;border-radius:20px;font-weight:600;display:inline-flex;align-items:center;gap:5px;border:1px solid #fca5a5;"><i class="bi bi-person-x-fill"></i> <?= $total_a ?> Alpha</span>
</div>

<div class="print-header"><h3>LAPORAN ABSENSI SISWA</h3><p>Bulan <?= $nama_bulan ?> <?= $tahun ?> &mdash; <?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></p></div>

<!-- Rekap Per Kelas -->
<div class="table-container"><div class="table-responsive"><table class="table data-table mb-0">
    <thead><tr><th class="text-center" style="width:50px;">No</th><th>Kelas</th><th class="text-center">Total Siswa</th><th class="text-center">Hadir</th><th class="text-center">Sakit</th><th class="text-center">Izin</th><th class="text-center">Alpha</th><th class="text-center" style="width:80px;">Aksi</th></tr></thead>
    <tbody>
        <?php foreach ($rekap_data as $row): ?>
        <tr>
            <td class="text-center text-muted fw-semibold"><?= $row['_no'] ?? '' ?></td>
            <td class="fw-semibold" style="color:#1e293b;"><?= e($row['nama_kelas']) ?></td>
            <td class="text-center fw-bold" style="color:#1e40af;"><?= $row['total_siswa'] ?></td>
            <td class="text-center"><span class="badge" style="background:#dcfce7;color:#166534;"><i class="bi bi-check-circle"></i> <?= $row['hadir'] ?></span></td>
            <td class="text-center"><span class="badge" style="background:#fef3c7;color:#92400e;"><i class="bi bi-thermometer-half"></i> <?= $row['sakit'] ?></span></td>
            <td class="text-center"><span class="badge" style="background:#dbeafe;color:#1d4ed8;"><i class="bi bi-clock-history"></i> <?= $row['izin'] ?></span></td>
            <td class="text-center"><span class="badge" style="background:#fee2e2;color:#dc2626;"><i class="bi bi-person-x"></i> <?= $row['alpha'] ?></span></td>
            <td class="text-center">
                <a href="?kelas=<?= $row['rombel_id'] ?>&bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="action-btn" style="background:#dbeafe;color:#1d4ed8;width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:10px;font-size:0.8rem;transition:all 0.3s;border:none;position:relative;overflow:hidden;text-decoration:none;" title="Lihat Detail">
                    <i class="bi bi-eye-fill"></i>
                </a>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table></div></div>

<!-- Detail per Kelas -->
<?php if ($detail && $detail->num_rows > 0): ?>
<div class="detail-container">
    <div class="p-3" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe);border-bottom:2px solid #93c5fd;">
        <div class="d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0" style="color:#1e40af;"><i class="bi bi-list-ul me-1"></i> Detail Siswa</h6>
            <a href="?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn btn-sm" style="background:rgba(255,255,255,0.7);color:#1e40af;border-radius:10px;border:1px solid #93c5fd;" onclick="return confirm('Tutup detail?')"><i class="bi bi-x-circle me-1"></i> Tutup</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table data-table mb-0">
            <thead><tr><th class="text-center" style="width:50px;">No</th><th>Nama Siswa</th><th>NIS</th><th class="text-center">Hadir</th><th class="text-center">Sakit</th><th class="text-center">Izin</th><th class="text-center">Alpha</th></tr></thead>
            <tbody>
                <?php $no2 = 1; while ($d = $detail->fetch_assoc()): ?>
                <tr>
                    <td class="text-center text-muted fw-semibold"><?= $no2++ ?></td>
                    <td class="fw-semibold" style="color:#1e293b;"><?= e($d['nama_lengkap']) ?></td>
                    <td><span class="surat-code"><?= e($d['nis'] ?? '-') ?></span></td>
                    <td class="text-center"><span class="badge" style="background:#dcfce7;color:#166534;"><i class="bi bi-check-circle"></i> <?= $d['hadir'] ?></span></td>
                    <td class="text-center"><span class="badge" style="background:#fef3c7;color:#92400e;"><i class="bi bi-thermometer-half"></i> <?= $d['sakit'] ?></span></td>
                    <td class="text-center"><span class="badge" style="background:#dbeafe;color:#1d4ed8;"><i class="bi bi-clock-history"></i> <?= $d['izin'] ?></span></td>
                    <td class="text-center"><span class="badge" style="background:#fee2e2;color:#dc2626;"><i class="bi bi-person-x"></i> <?= $d['alpha'] ?></span></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="mt-3 text-center no-print">
    <small style="color:#64748b;font-size:0.75rem;"><i class="bi bi-info-circle me-1"></i> Dicetak: <?= date('d M Y H:i') ?> &mdash; Kepala Sekolah</small>
</div>

<script>document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('.stat-number[data-count]').forEach(el=>{const target=parseInt(el.dataset.count)||0;let current=0;const step=Math.max(1,Math.ceil(target/40));const timer=setInterval(()=>{current+=step;if(current>=target){current=target;clearInterval(timer);}el.textContent=current;},30);});});</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
