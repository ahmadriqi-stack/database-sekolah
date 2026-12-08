<?php
$page_title = 'QR Code Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$kelas = $_GET['kelas'] ?? '';
$print = isset($_GET['print']);

// Get list of kelas (semua rombel)
$kelasList = $conn->query("SELECT r.id, r.nama_kelas,
    (SELECT COUNT(*) FROM siswa s WHERE s.rombel_id = r.id AND s.status = 'aktif') as jumlah_siswa
    FROM rombel r
    ORDER BY r.nama_kelas")->fetch_all(MYSQLI_ASSOC);

// Get students
$siswaList = [];
if ($kelas) {
    $stmt = $conn->prepare("SELECT s.*, r.nama_kelas
        FROM siswa s
        LEFT JOIN rombel r ON s.rombel_id = r.id
        WHERE s.status = 'aktif' AND r.nama_kelas = ?
        ORDER BY s.nama_lengkap");
    $stmt->bind_param("s", $kelas);
    $stmt->execute();
    $siswaList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    // Tampilkan semua siswa aktif
    $siswaList = $conn->query("SELECT s.*, r.nama_kelas
        FROM siswa s
        LEFT JOIN rombel r ON s.rombel_id = r.id
        WHERE s.status = 'aktif'
        ORDER BY r.nama_kelas, s.nama_lengkap")->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══ QR SISWA PAGE - Purple Theme ═══ */
.qr-page {
    min-height:100vh;
    background:linear-gradient(135deg, #faf5ff 0%, #f3e8ff 50%, #ede9fe 100%);
    padding:1.5rem;
    position:relative;
    overflow:hidden;
}

/* Animated background orbs */
.qr-page::before,
.qr-page::after {
    content:'';
    position:fixed;
    border-radius:50%;
    pointer-events:none;
    opacity:0.4;
}
.qr-page::before {
    width:400px; height:400px;
    background:radial-gradient(circle, rgba(168,85,247,0.2) 0%, transparent 70%);
    top:-100px; right:-100px;
    animation:floatOrb 15s ease-in-out infinite;
}
.qr-page::after {
    width:300px; height:300px;
    background:radial-gradient(circle, rgba(139,92,246,0.15) 0%, transparent 70%);
    bottom:-50px; left:-50px;
    animation:floatOrb 12s ease-in-out infinite reverse;
}
@keyframes floatOrb {
    0%,100%{transform:translate(0,0) scale(1);}
    50%{transform:translate(30px,-30px) scale(1.1);}
}

/* Header */
.qr-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:1.5rem;
    flex-wrap:wrap;
    gap:0.8rem;
    position:relative;
    z-index:1;
}
.qr-header-left {
    display:flex;
    align-items:center;
    gap:1rem;
}
.qr-header-icon {
    width:56px; height:56px;
    border-radius:16px;
    background:linear-gradient(135deg, #8b5cf6, #a78bfa, #c4b5fd);
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:1.5rem;
    color:#fff;
    box-shadow:0 8px 25px rgba(139,92,246,0.35);
    animation:pulseIcon 3s ease-in-out infinite;
}
@keyframes pulseIcon {
    0%,100%{transform:scale(1); box-shadow:0 8px 25px rgba(139,92,246,0.35);}
    50%{transform:scale(1.05); box-shadow:0 12px 35px rgba(139,92,246,0.45);}
}
.qr-header h4 {
    font-weight:800;
    color:#1e1b4b;
    margin:0;
    font-size:1.4rem;
    letter-spacing:-0.5px;
}
.qr-header p {
    font-size:0.8rem;
    color:#7c3aed;
    margin:0;
    font-weight:500;
}

/* Action buttons */
.qr-actions {
    display:flex;
    gap:0.5rem;
    flex-wrap:wrap;
}
.qr-btn {
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:0.6rem 1.2rem;
    border-radius:12px;
    font-size:0.82rem;
    font-weight:700;
    border:none;
    cursor:pointer;
    transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
    text-decoration:none;
}
.qr-btn-print {
    background:linear-gradient(135deg, #8b5cf6, #a78bfa);
    color:#fff;
    box-shadow:0 4px 15px rgba(139,92,246,0.35);
}
.qr-btn-print:hover {
    transform:translateY(-2px) scale(1.02);
    box-shadow:0 8px 25px rgba(139,92,246,0.45);
    color:#fff;
}
.qr-btn-back {
    background:rgba(255,255,255,0.9);
    color:#6b21a8;
    border:2px solid #e9d5ff;
}
.qr-btn-back:hover {
    background:#f5f3ff;
    border-color:#c4b5fd;
    transform:translateY(-2px);
    color:#6b21a8;
}

/* Filter Card */
.qr-filter {
    background:rgba(255,255,255,0.85);
    backdrop-filter:blur(20px);
    border-radius:20px;
    padding:1.2rem 1.5rem;
    margin-bottom:1.5rem;
    box-shadow:0 4px 20px rgba(139,92,246,0.1);
    border:1px solid rgba(139,92,246,0.15);
    display:flex;
    gap:1rem;
    align-items:end;
    flex-wrap:wrap;
    position:relative;
    z-index:1;
}
.qr-filter label {
    font-weight:700;
    font-size:0.78rem;
    color:#6b21a8;
    margin-bottom:0.4rem;
    display:block;
}
.qr-filter select {
    border-radius:10px;
    border:2px solid #e9d5ff;
    padding:0.6rem 1rem;
    font-size:0.85rem;
    font-weight:600;
    color:#1e1b4b;
    background:#fff;
    transition:all 0.3s;
    min-width:180px;
}
.qr-filter select:focus {
    border-color:#8b5cf6;
    box-shadow:0 0 0 4px rgba(139,92,246,0.15);
    outline:none;
}

/* Stats ribbon */
.qr-stats {
    display:flex;
    gap:0.8rem;
    margin-bottom:1.5rem;
    position:relative;
    z-index:1;
}
.qr-stat-card {
    background:rgba(255,255,255,0.9);
    backdrop-filter:blur(10px);
    border-radius:14px;
    padding:0.8rem 1.2rem;
    display:flex;
    align-items:center;
    gap:0.8rem;
    box-shadow:0 2px 12px rgba(139,92,246,0.08);
    border:1px solid rgba(139,92,246,0.1);
    flex:1;
}
.qr-stat-icon {
    width:42px; height:42px;
    border-radius:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:1.1rem;
}
.qr-stat-icon.purple { background:linear-gradient(135deg, #8b5cf6, #a78bfa); color:#fff; }
.qr-stat-icon.pink { background:linear-gradient(135deg, #ec4899, #f472b6); color:#fff; }
.qr-stat-icon.indigo { background:linear-gradient(135deg, #6366f1, #818cf8); color:#fff; }
.qr-stat-num {
    font-size:1.3rem;
    font-weight:800;
    color:#1e1b4b;
    line-height:1;
}
.qr-stat-label {
    font-size:0.68rem;
    color:#7c3aed;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:0.3px;
}

/* QR Grid */
.qr-grid {
    display:grid;
    grid-template-columns:repeat(auto-fill, minmax(200px, 1fr));
    gap:1.2rem;
    position:relative;
    z-index:1;
}

/* QR Card - Glassmorphism */
.qr-card {
    background:rgba(255,255,255,0.92);
    backdrop-filter:blur(20px);
    border-radius:20px;
    padding:1.2rem;
    text-align:center;
    box-shadow:0 4px 20px rgba(139,92,246,0.1);
    border:1px solid rgba(139,92,246,0.15);
    transition:all 0.35s cubic-bezier(0.4,0,0.2,1);
    position:relative;
    overflow:hidden;
}
.qr-card::before {
    content:'';
    position:absolute;
    top:0; left:0; right:0;
    height:4px;
    background:linear-gradient(90deg, #8b5cf6, #a78bfa, #c4b5fd, #a78bfa, #8b5cf6);
    background-size:200% 100%;
    animation:shimmer 3s linear infinite;
}
@keyframes shimmer {
    0%{background-position:200% 0;}
    100%{background-position:-200% 0;}
}
.qr-card:hover {
    transform:translateY(-6px) scale(1.02);
    box-shadow:0 12px 40px rgba(139,92,246,0.2);
    border-color:rgba(139,92,246,0.3);
}
.qr-card-avatar {
    width:56px;
    height:56px;
    border-radius:14px;
    margin:0 auto 0.6rem;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:800;
    font-size:1.3rem;
    color:#fff;
    background:linear-gradient(135deg, #8b5cf6, #a78bfa);
    box-shadow:0 4px 15px rgba(139,92,246,0.35);
    position:relative;
}
.qr-card-avatar::after {
    content:'';
    position:absolute;
    inset:-3px;
    border-radius:17px;
    background:linear-gradient(135deg, #c4b5fd, #e9d5ff, #c4b5fd);
    z-index:-1;
    opacity:0.5;
}
.qr-card-name {
    font-weight:700;
    font-size:0.88rem;
    color:#1e1b4b;
    margin-bottom:0.15rem;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}
.qr-card-class {
    font-size:0.68rem;
    color:#7c3aed;
    font-weight:600;
    margin-bottom:0.7rem;
    display:inline-block;
    background:#f3e8ff;
    padding:0.2em 0.6em;
    border-radius:6px;
}
.qr-card-qr {
    margin:0 auto 0.6rem;
    background:#fff;
    padding:8px;
    border-radius:12px;
    display:inline-block;
    box-shadow:0 2px 10px rgba(139,92,246,0.1);
    border:2px dashed #e9d5ff;
}
.qr-card-qr img {
    border-radius:8px;
    display:block;
}
.qr-card-nisn {
    font-size:0.78rem;
    font-weight:700;
    color:#6b21a8;
    font-family:'Courier New',monospace;
    letter-spacing:1.5px;
    background:linear-gradient(135deg, #f3e8ff, #ede9fe);
    padding:0.3em 0.8em;
    border-radius:8px;
    display:inline-block;
}

/* Print button per card */
.qr-card-print {
    position:absolute;
    top:8px; right:8px;
    width:28px; height:28px;
    border-radius:8px;
    border:none;
    background:rgba(139,92,246,0.1);
    color:#8b5cf6;
    font-size:0.75rem;
    cursor:pointer;
    opacity:0;
    transform:scale(0.8);
    transition:all 0.25s;
    display:flex;
    align-items:center;
    justify-content:center;
}
.qr-card:hover .qr-card-print {
    opacity:1;
    transform:scale(1);
}
.qr-card-print:hover {
    background:#8b5cf6;
    color:#fff;
}

/* Empty State */
.qr-empty {
    grid-column:1/-1;
    text-align:center;
    padding:4rem 2rem;
    position:relative;
    z-index:1;
}
.qr-empty-icon {
    width:100px; height:100px;
    border-radius:50%;
    background:linear-gradient(135deg, #f3e8ff, #e9d5ff);
    display:flex;
    align-items:center;
    justify-content:center;
    margin:0 auto 1.5rem;
    font-size:2.5rem;
    color:#8b5cf6;
    animation:bounce 2s ease-in-out infinite;
}
@keyframes bounce {
    0%,100%{transform:translateY(0);}
    50%{transform:translateY(-10px);}
}
.qr-empty h5 {
    font-weight:700;
    color:#1e1b4b;
    margin-bottom:0.5rem;
}
.qr-empty p {
    color:#7c3aed;
    font-size:0.9rem;
}

/* ═══ PRINT STYLES ═══ */
@media print {
    * { visibility:hidden !important; }
    .qr-print-area, .qr-print-area * { visibility:visible !important; }
    .qr-print-area {
        position:absolute;
        left:0; top:0;
        width:100%;
    }
    .qr-page {
        background:#fff !important;
        padding:0 !important;
    }
    .qr-page::before, .qr-page::after { display:none !important; }
    .qr-grid {
        grid-template-columns:repeat(4, 1fr);
        gap:5mm;
    }
    .qr-card {
        border:1.5px solid #8b5cf6 !important;
        padding:4mm !important;
        box-shadow:none !important;
        page-break-inside:avoid;
        background:#fff !important;
        border-radius:3mm;
    }
    .qr-card::before { display:none !important; }
    .qr-card-avatar {
        background:#8b5cf6 !important;
        -webkit-print-color-adjust:exact;
        print-color-adjust:exact;
    }
    .qr-card-print { display:none !important; }
    .qr-btn, .qr-filter, .qr-header, .qr-stats { display:none !important; }
}

/* Single print */
/* Simple responsive layout */
.qr-page {
    min-height: auto;
    padding: 1rem;
    background: #f8fafc;
    overflow-x: hidden;
}
.qr-page::before,
.qr-page::after,
.qr-card::before,
.qr-card-avatar::after { display: none; }
.qr-header,
.qr-filter,
.qr-stats,
.qr-card { backdrop-filter: none; }
.qr-header { margin-bottom: 1rem; }
.qr-header-icon { width: 44px; height: 44px; border-radius: 12px; animation: none; }
.qr-header h4 { font-size: 1.15rem; }
.qr-header p { font-size: .75rem; }
.qr-actions { width: 100%; }
.qr-btn { justify-content: center; min-height: 42px; padding: .6rem .85rem; }
.qr-filter { padding: .85rem; margin-bottom: 1rem; }
.qr-filter > div,
.qr-filter form,
.qr-filter select { width: 100%; }
.qr-filter select { min-width: 0; }
.qr-stats { gap: .5rem; }
.qr-stat-card { padding: .7rem; border-radius: 12px; }
.qr-stat-icon { width: 34px; height: 34px; border-radius: 9px; }
.qr-stat-num { font-size: 1.1rem; }
.qr-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: .75rem; }
.qr-card { padding: 1rem .75rem; border-radius: 14px; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
.qr-card:hover { transform: none; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
.qr-card-print { opacity: 1; transform: none; }
.qr-card-qr img { width: min(110px, 100%); height: auto; }

@media (max-width: 480px) {
    .qr-page { padding: .75rem; }
    .qr-header-left { gap: .65rem; }
    .qr-header { align-items: flex-start; }
    .qr-actions { display: grid; grid-template-columns: 1fr 1fr; }
    .qr-stats { display: grid; grid-template-columns: 1fr 1fr; }
    .qr-stat-card:last-child { grid-column: 1 / -1; }
    .qr-grid { grid-template-columns: 1fr; }
}

@media print and (orientation:portrait) {
    .qr-single {
        width:85.6mm;
        height:54mm;
        border:1.5px solid #8b5cf6;
        border-radius:3mm;
        margin:5mm auto;
        display:flex;
        align-items:center;
        gap:5mm;
        padding:5mm;
        page-break-inside:avoid;
    }
    .qr-single-qr { flex-shrink:0; }
    .qr-single-info { flex:1; }
    .qr-single-name { font-size:12pt; font-weight:800; }
    .qr-single-nisn { font-size:10pt; color:#6b21a8; font-weight:700; }
    .qr-single-school { font-size:8pt; color:#666; margin-top:2mm; }
}
</style>

<div class="qr-page">
    <!-- Header -->
    <div class="qr-header">
        <div class="qr-header-left">
            <div class="qr-header-icon">
                <i class="bi bi-qr-code"></i>
            </div>
            <div>
                <h4>QR Code Siswa</h4>
                <p>Scan untuk absensi otomatis</p>
            </div>
        </div>
        <div class="qr-actions">
            <a href="<?= base_url('/pages/absensi/scan.php') ?>" class="qr-btn qr-btn-back">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
            <?php if ($kelas): ?>
                <button onclick="window.print()" class="qr-btn qr-btn-print">
                    <i class="bi bi-printer"></i> Cetak Semua
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filter -->
    <div class="qr-filter">
        <div>
            <label><i class="bi bi-grid-3x3-gap me-1"></i> Pilih Kelas</label>
            <form method="GET">
                <select name="kelas" onchange="this.form.submit()">
                    <option value="">-- Semua Kelas --</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= e($k['nama_kelas']) ?>" <?= $kelas === $k['nama_kelas'] ? 'selected' : '' ?>>
                            <?= e($k['nama_kelas']) ?> (<?= $k['jumlah_siswa'] ?> siswa)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    </div>

    <!-- Stats -->
    <?php if ($kelas && !empty($siswaList)): ?>
    <div class="qr-stats">
        <div class="qr-stat-card">
            <div class="qr-stat-icon purple">
                <i class="bi bi-people-fill"></i>
            </div>
            <div>
                <div class="qr-stat-num"><?= count($siswaList) ?></div>
                <div class="qr-stat-label">Total Siswa</div>
            </div>
        </div>
        <div class="qr-stat-card">
            <div class="qr-stat-icon pink">
                <i class="bi bi-qr-code"></i>
            </div>
            <div>
                <div class="qr-stat-num"><?= count($siswaList) ?></div>
                <div class="qr-stat-label">QR Generated</div>
            </div>
        </div>
        <div class="qr-stat-card">
            <div class="qr-stat-icon indigo">
                <i class="bi bi-building"></i>
            </div>
            <div>
                <div class="qr-stat-num"><?= e($kelas) ?></div>
                <div class="qr-stat-label">Kelas</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- QR Grid -->
    <div class="qr-print-area">
        <div class="qr-grid">
            <?php if (empty($siswaList)): ?>
                <div class="qr-empty">
                    <div class="qr-empty-icon">
                        <i class="bi bi-qr-code"></i>
                    </div>
                    <h5>Pilih Kelas untuk Generate QR</h5>
                    <p>Pilih kelas di atas untuk menampilkan QR Code setiap siswa</p>
                </div>
            <?php else: ?>
                <?php foreach ($siswaList as $idx => $s): ?>
                    <?php
                    // Format: SISWA:{id} - kompatibel dengan scanner
                    $qrCode = 'SISWA:' . $s['id'];
                    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($qrCode) . '&color=7c3aed&bgcolor=ffffff&margin=10';
                    ?>
                    <div class="qr-card" style="animation-delay:<?= $idx * 0.05 ?>s;">
                        <button class="qr-card-print" onclick="printSingle(this.closest('.qr-card'))" title="Cetak">
                            <i class="bi bi-printer"></i>
                        </button>
                        <div class="qr-card-avatar">
                            <?= strtoupper(mb_substr($s['nama_lengkap'], 0, 1)) ?>
                        </div>
                        <div class="qr-card-name" title="<?= e($s['nama_lengkap']) ?>"><?= e($s['nama_lengkap']) ?></div>
                        <div class="qr-card-class"><?= e($s['nama_kelas'] ?? '') ?></div>
                        <div class="qr-card-qr">
                            <img src="<?= $qrUrl ?>" alt="QR <?= e($s['nama_lengkap']) ?>" width="110" height="110">
                        </div>
                        <div class="qr-card-nisn"><?= e($s['nisn']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Auto-print if print param
<?php if ($print && $kelas): ?>
window.onload = function() { window.print(); };
<?php endif; ?>

// Print single card
function printSingle(card) {
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
        <head>
            <title>QR Code</title>
            <style>
                body { font-family: 'Inter', Arial, sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; background: #f5f3ff; }
                .card { background: #fff; border-radius: 12px; padding: 20px; text-align: center; box-shadow: 0 4px 20px rgba(139,92,246,0.15); border: 2px solid #e9d5ff; max-width: 280px; }
                .avatar { width: 50px; height: 50px; border-radius: 12px; background: linear-gradient(135deg, #8b5cf6, #a78bfa); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.2rem; margin: 0 auto 10px; }
                .name { font-weight: 700; font-size: 14px; color: #1e1b4b; margin-bottom: 4px; }
                .class { font-size: 11px; color: #7c3aed; font-weight: 600; margin-bottom: 12px; background: #f3e8ff; display: inline-block; padding: 2px 8px; border-radius: 4px; }
                .qr { margin-bottom: 10px; }
                .nisn { font-size: 12px; font-weight: 700; color: #6b21a8; font-family: monospace; letter-spacing: 1px; background: #f3e8ff; padding: 4px 10px; border-radius: 6px; display: inline-block; }
                @media print { body { background: #fff; } .card { box-shadow: none; border: 1.5px solid #8b5cf6; } }
            </style>
        </head>
        <body>
            <div class="card">
                <div class="avatar">${card.querySelector('.qr-card-avatar').textContent.trim()}</div>
                <div class="name">${card.querySelector('.qr-card-name').textContent.trim()}</div>
                <div class="class">${card.querySelector('.qr-card-class').textContent.trim()}</div>
                <div class="qr"><img src="${card.querySelector('.qr-card-qr img').src}" width="120" height="120"></div>
                <div class="nisn">${card.querySelector('.qr-card-nisn').textContent.trim()}</div>
            </div>
        </body>
        </html>
    `);
    printWindow.document.close();
    setTimeout(() => { printWindow.print(); }, 500);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
