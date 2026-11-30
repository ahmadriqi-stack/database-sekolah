<?php
$page_title = 'Surat Edaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$filter_status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$sql = "SELECT * FROM surat WHERE jenis='edaran'";
$params = [];
$types = '';

if ($filter_status) {
    $sql .= " AND status = ?";
    $params[] = $filter_status;
    $types .= 's';
}
if ($search) {
    $sql .= " AND (nomor_surat LIKE ? OR perihal LIKE ? OR pengirim LIKE ? OR penerima LIKE ?)";
    $sw = "%$search%";
    $params[] = $sw; $params[] = $sw; $params[] = $sw; $params[] = $sw;
    $types .= 'ssss';
}

$sql .= " ORDER BY created_at DESC";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$total = $result->num_rows;

// Stats
$stats = $conn->query("SELECT status, COUNT(*) as jml FROM surat WHERE jenis='edaran' GROUP BY status");
$stat_data = ['diterima'=>0, 'diproses'=>0, 'selesai'=>0];
while ($r = $stats->fetch_assoc()) { $stat_data[$r['status']] = $r['jml']; }

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* Animated Background */
.surat-bg { position:fixed; top:0; left:0; width:100%; height:100%; z-index:-2; overflow:hidden; background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 50%,#fde68a 100%); }
.surat-bg .orb { position:absolute; border-radius:50%; animation:orbFloat 20s ease-in-out infinite; }
.surat-bg .orb:nth-child(1) { width:350px; height:350px; top:-120px; right:-80px; background:radial-gradient(circle,rgba(217,119,6,0.12) 0%,transparent 70%); }
.surat-bg .orb:nth-child(2) { width:280px; height:280px; bottom:-100px; left:-70px; background:radial-gradient(circle,rgba(245,158,11,0.1) 0%,transparent 70%); animation-delay:6s; }
.surat-bg .orb:nth-child(3) { width:220px; height:220px; top:45%; left:40%; background:radial-gradient(circle,rgba(251,191,36,0.08) 0%,transparent 70%); animation-delay:12s; }
@keyframes orbFloat { 0%,100%{transform:translate(0,0) scale(1);} 25%{transform:translate(35px,-35px) scale(1.08);} 50%{transform:translate(-25px,25px) scale(0.92);} 75%{transform:translate(25px,15px) scale(1.03);} }

/* Hero */
.surat-hero { background:linear-gradient(135deg,#92400e 0%,#d97706 30%,#f59e0b 60%,#fbbf24 100%); border-radius:22px; padding:2rem 2.5rem; color:#fff; position:relative; overflow:hidden; margin-bottom:1.5rem; box-shadow:0 20px 50px rgba(217,119,6,0.3); }
.surat-hero::before { content:''; position:absolute; top:-90px; right:-70px; width:300px; height:300px; background:radial-gradient(circle,rgba(255,255,255,0.12) 0%,transparent 60%); border-radius:50%; animation:heroGlow 8s ease-in-out infinite; }
.surat-hero::after { content:''; position:absolute; bottom:-80px; left:15%; width:250px; height:250px; background:radial-gradient(circle,rgba(255,255,255,0.07) 0%,transparent 60%); border-radius:50%; animation:heroGlow 10s ease-in-out infinite reverse; }
@keyframes heroGlow { 0%,100%{transform:scale(1);opacity:0.8;} 50%{transform:scale(1.15);opacity:1;} }
.surat-hero .hero-icon { width:72px; height:72px; border-radius:18px; background:rgba(255,255,255,0.15); backdrop-filter:blur(10px); display:flex; align-items:center; justify-content:center; font-size:2rem; border:2px solid rgba(255,255,255,0.2); position:relative; z-index:2; animation:iconPulse 3s ease-in-out infinite; }
@keyframes iconPulse { 0%,100%{box-shadow:0 0 0 0 rgba(255,255,255,0.3);} 50%{box-shadow:0 0 20px 5px rgba(255,255,255,0.15);} }
.surat-hero h4 { font-weight:800; margin-bottom:0.3rem; position:relative; z-index:2; letter-spacing:-0.5px; font-size:1.4rem; animation:slideInLeft 0.6s ease; }
.surat-hero p { opacity:0.9; margin-bottom:0; font-size:0.88rem; position:relative; z-index:2; }
.surat-hero .btn { position:relative; z-index:2; }
@keyframes slideInLeft { from{opacity:0;transform:translateX(-30px);} to{opacity:1;transform:translateX(0);} }
.hero-particles { position:absolute; top:0; left:0; width:100%; height:100%; pointer-events:none; z-index:1; }
.particle { position:absolute; width:4px; height:4px; background:rgba(255,255,255,0.3); border-radius:50%; animation:particleFloat 15s linear infinite; }
.particle:nth-child(1){left:10%;animation-delay:0s;animation-duration:12s;} .particle:nth-child(2){left:25%;animation-delay:2s;animation-duration:14s;} .particle:nth-child(3){left:45%;animation-delay:4s;animation-duration:11s;} .particle:nth-child(4){left:65%;animation-delay:1s;animation-duration:13s;} .particle:nth-child(5){left:80%;animation-delay:3s;animation-duration:15s;} .particle:nth-child(6){left:90%;animation-delay:5s;animation-duration:10s;}
@keyframes particleFloat { 0%{transform:translateY(100px) scale(0);opacity:0;} 10%{opacity:1;transform:translateY(80px) scale(1);} 90%{opacity:1;} 100%{transform:translateY(-200px) scale(0);opacity:0;} }

/* Stats */
.stat-card { border-radius:16px; padding:1.2rem 1.5rem; background:rgba(255,255,255,0.85); backdrop-filter:blur(12px); border:1px solid rgba(255,255,255,0.6); transition:all 0.4s cubic-bezier(0.175,0.885,0.32,1.275); position:relative; overflow:hidden; cursor:default; opacity:0; transform:translateY(25px); animation:fadeSlideUp 0.6s ease forwards; }
.stat-card::before { content:''; position:absolute; top:0; left:0; right:0; height:4px; background:var(--stat-color); transition:height 0.3s ease; }
.stat-card:hover::before { height:6px; }
.stat-card:hover { transform:translateY(-8px) scale(1.03); box-shadow:0 20px 40px rgba(0,0,0,0.12); }
.stat-card:nth-child(1){animation-delay:0.1s;} .stat-card:nth-child(2){animation-delay:0.2s;} .stat-card:nth-child(3){animation-delay:0.3s;}
@keyframes fadeSlideUp { to{opacity:1;transform:translateY(0);} }
.stat-card .stat-icon { width:50px; height:50px; border-radius:14px; background:linear-gradient(135deg,var(--stat-color),var(--stat-color-light)); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.4rem; box-shadow:0 6px 15px var(--stat-shadow); transition:transform 0.3s ease; }
.stat-card:hover .stat-icon { transform:scale(1.1) rotate(-5deg); }
.stat-card .stat-number { font-size:2rem; font-weight:800; color:#1e293b; line-height:1; margin-bottom:2px; }
.stat-card .stat-label { font-size:0.72rem; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; font-weight:600; }

/* Filter */
.filter-bar { background:rgba(255,255,255,0.85); backdrop-filter:blur(12px); border-radius:16px; padding:1rem 1.2rem; box-shadow:0 4px 20px rgba(0,0,0,0.05); border:1px solid rgba(255,255,255,0.6); margin-bottom:1rem; transition:all 0.3s ease; }
.filter-bar:focus-within { box-shadow:0 8px 30px rgba(217,119,6,0.15); border-color:rgba(217,119,6,0.3); }

/* Table */
.data-table { border-collapse:separate; border-spacing:0; }
.data-table thead th { font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; padding:0.8rem 1rem; background:linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e; border-bottom:2px solid #fcd34d; position:sticky; top:0; z-index:2; }
.data-table tbody td { font-size:0.82rem; padding:0.7rem 1rem; vertical-align:middle; border-bottom:1px solid #fef3c7; transition:all 0.2s ease; }
.data-table tbody tr { transition:all 0.3s cubic-bezier(0.175,0.885,0.32,1.275); animation:rowAppear 0.5s ease forwards; opacity:0; }
@keyframes rowAppear { from{opacity:0;transform:translateX(-20px);} to{opacity:1;transform:translateX(0);} }
.data-table tbody tr:hover { background:linear-gradient(90deg,#fffbeb,#fef3c7,#fffbeb); transform:scale(1.01); box-shadow:0 4px 15px rgba(217,119,6,0.1); }
.data-table tbody tr:nth-child(1){animation-delay:0.05s;} .data-table tbody tr:nth-child(2){animation-delay:0.08s;} .data-table tbody tr:nth-child(3){animation-delay:0.11s;} .data-table tbody tr:nth-child(4){animation-delay:0.14s;} .data-table tbody tr:nth-child(5){animation-delay:0.17s;} .data-table tbody tr:nth-child(n+6){animation-delay:0.20s;}

/* Badge */
.badge { border-radius:8px; font-weight:600; font-size:0.7rem; padding:4px 10px; display:inline-flex; align-items:center; gap:4px; transition:all 0.2s ease; }
.badge:hover { transform:scale(1.05); }

/* Action Buttons */
.action-btn { width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:10px; font-size:0.8rem; transition:all 0.3s cubic-bezier(0.175,0.885,0.32,1.275); border:none; position:relative; overflow:hidden; }
.action-btn::after { content:''; position:absolute; inset:0; background:radial-gradient(circle at center,rgba(255,255,255,0.3) 0%,transparent 70%); opacity:0; transition:opacity 0.3s; }
.action-btn:hover::after { opacity:1; }
.action-btn:hover { transform:translateY(-3px) scale(1.1); box-shadow:0 6px 15px rgba(0,0,0,0.15); }

/* Code */
.surat-code { font-size:0.73rem; color:#92400e; background:linear-gradient(135deg,#fef3c7,#fde68a); padding:3px 8px; border-radius:6px; font-family:'Courier New',monospace; font-weight:700; display:inline-block; transition:all 0.2s ease; border:1px solid #fcd34d; }
.surat-code:hover { background:linear-gradient(135deg,#fde68a,#fcd34d); transform:scale(1.05); }

/* Empty State */
.empty-state { padding:5rem 2rem; text-align:center; background:rgba(255,255,255,0.85); backdrop-filter:blur(12px); border-radius:24px; border:2px dashed #fcd34d; animation:emptyPulse 3s ease-in-out infinite; }
@keyframes emptyPulse { 0%,100%{border-color:#fcd34d;} 50%{border-color:#f59e0b;} }
.empty-state .empty-icon { width:110px; height:110px; border-radius:50%; background:linear-gradient(135deg,#fef3c7,#fde68a); display:flex; align-items:center; justify-content:center; margin:0 auto 1.5rem; font-size:3rem; color:#d97706; animation:emptyIconBounce 2s ease-in-out infinite; }
@keyframes emptyIconBounce { 0%,100%{transform:translateY(0);} 50%{transform:translateY(-10px);} }
.empty-state h5 { color:#1e293b; font-weight:700; margin-bottom:0.5rem; }
.empty-state p { color:#64748b; font-size:0.9rem; margin-bottom:1.5rem; }

/* Filter Badge */
.filter-badge { background:linear-gradient(135deg,#fef3c7,#fde68a); color:#92400e; font-size:0.72rem; padding:5px 12px; border-radius:20px; font-weight:600; display:inline-flex; align-items:center; gap:5px; border:1px solid #fcd34d; transition:all 0.2s ease; animation:badgePop 0.3s ease; }
@keyframes badgePop { from{transform:scale(0.8);opacity:0;} to{transform:scale(1);opacity:1;} }
.filter-badge:hover { transform:scale(1.05); }

/* Table Container */
.table-container { border-radius:16px; overflow:hidden; background:rgba(255,255,255,0.9); backdrop-filter:blur(12px); border:1px solid rgba(255,255,255,0.6); box-shadow:0 4px 20px rgba(0,0,0,0.06); transition:all 0.3s ease; }
.table-container:hover { box-shadow:0 8px 30px rgba(0,0,0,0.1); }

/* Print */
@media print { .no-print,.surat-bg,.stat-card,.filter-bar,.filter-badge,.empty-state{display:none!important;} body{background:#fff!important;} .surat-hero{display:none!important;} .table-container{box-shadow:none!important;border:none!important;background:#fff!important;} .data-table thead th{background:#e2e8f0!important;color:#000!important;-webkit-print-color-adjust:exact;print-color-adjust:exact;} .data-table tbody tr{opacity:1!important;animation:none!important;} .data-table tbody tr:hover{background:none!important;transform:none!important;box-shadow:none!important;} .action-btn{display:none!important;} .print-header{display:block!important;text-align:center;margin-bottom:20px;padding-bottom:10px;border-bottom:2px solid #000;} .print-header h3{font-size:14pt;margin:0;} .print-header p{font-size:10pt;color:#666;margin:3px 0 0;} }
.print-header { display:none; }

/* Responsive */
@media(max-width:768px) { .surat-hero{padding:1.5rem;border-radius:16px;} .surat-hero h4{font-size:1.1rem;} .hero-icon{width:55px;height:55px;font-size:1.5rem;} .stat-card .stat-number{font-size:1.5rem;} .data-table{font-size:0.75rem;} .data-table thead th,.data-table tbody td{padding:0.5rem 0.6rem;} }
</style>

<!-- Animated Background -->
<div class="surat-bg"><div class="orb"></div><div class="orb"></div><div class="orb"></div></div>

<!-- Hero -->
<div class="surat-hero no-print">
    <div class="hero-particles">
        <div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div><div class="particle"></div>
    </div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-4">
            <div class="hero-icon"><i class="bi bi-megaphone-fill"></i></div>
            <div>
                <h4>Surat Edaran</h4>
                <p>Kelola surat edaran internal sekolah</p>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= base_url('/pages/surat/index.php') ?>" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button onclick="window.print()" class="btn btn-outline-light btn-sm"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="<?= base_url('/pages/surat/tambah.php?jenis=edaran') ?>" class="btn btn-light btn-sm fw-bold" style="color:#92400e;"><i class="bi bi-plus-circle me-1"></i> Tambah Edaran</a>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card" style="--stat-color:#d97706;--stat-color-light:#fbbf24;--stat-shadow:rgba(217,119,6,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-file-earmark-text-fill"></i></div>
                <div><div class="stat-number" data-count="<?= $total ?>">0</div><div class="stat-label">Total Edaran</div></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card" style="--stat-color:#2563eb;--stat-color-light:#60a5fa;--stat-shadow:rgba(37,99,235,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div>
                <div><div class="stat-number" data-count="<?= $stat_data['diterima'] ?? 0 ?>">0</div><div class="stat-label">Diterima</div></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card" style="--stat-color:#16a34a;--stat-color-light:#4ade80;--stat-shadow:rgba(22,163,74,0.3);">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div>
                <div><div class="stat-number" data-count="<?= $stat_data['selesai'] ?? 0 ?>">0</div><div class="stat-label">Selesai</div></div>
            </div>
        </div>
    </div>
</div>

<!-- Filter -->
<div class="filter-bar no-print">
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-center">
        <?php if ($filter_status || $search): ?>
            <a href="<?= base_url('/pages/surat/edaran.php') ?>" class="btn btn-outline-secondary btn-sm" style="border-radius:10px;"><i class="bi bi-x-circle me-1"></i> Reset</a>
        <?php endif; ?>
        <select name="status" class="form-select form-select-sm" style="width:auto;border-radius:10px;border:1.5px solid #fde68a;">
            <option value="">Semua Status</option>
            <option value="diterima" <?= $filter_status=='diterima'?'selected':'' ?>>Diterima</option>
            <option value="diproses" <?= $filter_status=='diproses'?'selected':'' ?>>Diproses</option>
            <option value="selesai" <?= $filter_status=='selesai'?'selected':'' ?>>Selesai</option>
        </select>
        <div class="position-relative flex-grow-1" style="max-width:280px;">
            <i class="bi bi-search position-absolute" style="left:12px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:0.82rem;"></i>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nomor, perihal..." value="<?= e($search) ?>" style="padding-left:34px;border-radius:10px;border:1.5px solid #fde68a;">
        </div>
        <button type="submit" class="btn btn-sm fw-bold" style="background:linear-gradient(135deg,#d97706,#f59e0b);color:#fff;border-radius:10px;padding:0.45rem 1.2rem;box-shadow:0 4px 12px rgba(217,119,6,0.3);"><i class="bi bi-funnel me-1"></i> Filter</button>
    </form>
</div>

<!-- Active Filters -->
<?php if ($filter_status || $search): ?>
<div class="d-flex gap-2 flex-wrap mb-3 no-print">
    <?php if ($filter_status): ?><span class="filter-badge"><i class="bi bi-flag-fill"></i> Status: <?= ucfirst($filter_status) ?></span><?php endif; ?>
    <?php if ($search): ?><span class="filter-badge"><i class="bi bi-search"></i> "<?= e($search) ?>"</span><?php endif; ?>
</div>
<?php endif; ?>

<!-- Print Header -->
<div class="print-header"><h3>DAFTAR SURAT EDARAN</h3><p><?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?> &mdash; <?= date('d/m/Y') ?></p></div>

<!-- Table -->
<div class="table-container">
    <div class="table-responsive">
        <table class="table data-table mb-0">
            <thead><tr><th style="width:50px;">No</th><th>Nomor Surat</th><th>Perihal</th><th>Pengirim</th><th>Penerima</th><th>Tanggal</th><th>Status</th><th class="text-center" style="width:110px;">Aksi</th></tr></thead>
            <tbody>
                <?php $no=1; while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td class="text-muted fw-semibold"><?= $no++ ?></td>
                    <td><span class="surat-code"><?= e($row['nomor_surat'] ?? '-') ?></span></td>
                    <td class="fw-semibold" style="color:#1e293b;"><?= e($row['perihal'] ?? '-') ?></td>
                    <td style="color:#475569;"><?= e($row['pengirim'] ?? '-') ?></td>
                    <td style="color:#475569;"><?= e($row['penerima'] ?? '-') ?></td>
                    <td class="text-muted"><?= format_tanggal($row['tanggal_surat'],'d M Y') ?></td>
                    <td>
                        <?php $sc = match($row['status']) { 'diterima'=>['bg'=>'#dbeafe','color'=>'#1d4ed8','icon'=>'bi-check-circle','label'=>'Diterima'], 'diproses'=>['bg'=>'#fef3c7','color'=>'#b45309','icon'=>'bi-clock-history','label'=>'Diproses'], 'selesai'=>['bg'=>'#dcfce7','color'=>'#166534','icon'=>'bi-check-circle-fill','label'=>'Selesai'], default=>['bg'=>'#f1f5f9','color'=>'#64748b','icon'=>'bi-dash-circle','label'=>ucfirst($row['status'])] }; ?>
                        <span class="badge" style="background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;"><i class="bi <?= $sc['icon'] ?>"></i><?= e($sc['label']) ?></span>
                    </td>
                    <td class="text-center">
                        <a href="<?= base_url('/pages/surat/edit.php?id='.$row['id']) ?>" class="action-btn" style="background:#dbeafe;color:#1d4ed8;" title="Edit"><i class="bi bi-pencil-fill"></i></a>
                        <form method="POST" action="hapus.php" style="display:inline;" onsubmit="return confirm('Yakin hapus?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $row['id'] ?>"><button type="submit" class="action-btn" style="background:#fee2e2;color:#dc2626;" title="Hapus"><i class="bi bi-trash-fill"></i></button></form>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php if ($total===0): ?>
                <tr><td colspan="8"><div class="empty-state"><div class="empty-icon"><i class="bi bi-megaphone"></i></div><h5>Belum Ada Surat Edaran</h5><p>Mulai buat surat edaran untuk menginformasikan kegiatan sekolah</p><a href="<?= base_url('/pages/surat/tambah.php?jenis=edaran') ?>" class="btn btn-lg" style="background:linear-gradient(135deg,#d97706,#f59e0b);color:#fff;border:none;padding:12px 30px;border-radius:12px;box-shadow:0 8px 20px rgba(217,119,6,0.3);font-weight:700;"><i class="bi bi-plus-circle me-2"></i> Tambah Edaran Pertama</a></div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('.stat-number[data-count]').forEach(el=>{
        const target=parseInt(el.dataset.count)||0;let current=0;const step=Math.max(1,Math.ceil(target/40));
        const timer=setInterval(()=>{current+=step;if(current>=target){current=target;clearInterval(timer);}el.textContent=current;},30);
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
