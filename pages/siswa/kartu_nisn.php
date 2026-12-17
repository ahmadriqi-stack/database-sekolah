<?php
$page_title = 'Kartu NISN';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$nisn = $_GET['nisn'] ?? '';
$siswa = null;
$is_admin = get_user_role() === 'admin';
$allowed_rombels = [];

if (!$is_admin) {
    $guru_id = get_current_guru_id();
    if ($guru_id <= 0) {
        set_flash('danger', 'Data guru tidak ditemukan.');
        redirect(base_url('/pages/siswa/index.php'));
        exit;
    }
    $stmt = $conn->prepare("SELECT id FROM rombel WHERE wali_kelas_id=?");
    $stmt->bind_param('i', $guru_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $allowed_rombels[] = intval($r['id']);
    }
    $stmt->close();
}

if ($nisn) {
    $stmt = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.nisn=? LIMIT 1");
    $stmt->bind_param("s", $nisn);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($siswa && !$is_admin && !in_array(intval($siswa['rombel_id'] ?? 0), $allowed_rombels, true)) {
        set_flash('danger', 'Anda tidak diizinkan melihat data siswa rombel tersebut.');
        $siswa = null;
        redirect(base_url('/pages/siswa/index.php'));
        exit;
    }
}

$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

$logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) {
    $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══ KARTU NISN — MOTIF EDITION ═══ */
.nisn-page {
    min-height:100vh;
    background:
        radial-gradient(circle at 20% 30%, rgba(26,82,118,0.04) 0%, transparent 50%),
        radial-gradient(circle at 80% 70%, rgba(41,128,185,0.04) 0%, transparent 50%),
        linear-gradient(180deg, #e2e8f0 0%, #cbd5e1 100%);
    padding:2rem 0;
}
.nisn-toolbar {
    display:flex; align-items:center; justify-content:space-between;
    margin-bottom:1.5rem; flex-wrap:wrap; gap:0.5rem;
    max-width:720px; margin-left:auto; margin-right:auto;
}
.nisn-toolbar h5 { margin:0; font-weight:800; color:#1e293b; font-size:1rem; }
.nisn-toolbar-actions { display:flex; gap:0.5rem; }
.nisn-btn {
    display:inline-flex; align-items:center; gap:6px;
    padding:0.5rem 1.1rem; border-radius:10px; font-size:0.78rem;
    font-weight:700; border:none; cursor:pointer; transition:all 0.25s;
    text-decoration:none;
}
.nisn-btn-print {
    background:linear-gradient(135deg, #1a5276, #2471a3);
    color:#fff; box-shadow:0 3px 12px rgba(26,82,118,0.3);
}
.nisn-btn-print:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(26,82,118,0.4); color:#fff; }
.nisn-btn-back { background:rgba(255,255,255,0.9); color:#475569; border:1px solid rgba(0,0,0,0.08); }
.nisn-btn-back:hover { background:#fff; color:#1e293b; }

/* ═══ CARD ═══ */
.nisn-card-wrap {
    display:flex; justify-content:center; padding:0.5rem;
    perspective:1200px;
}
.nisn-card {
    width:85.6mm; height:54mm;
    border-radius:3.5mm; overflow:hidden;
    background:#fff; position:relative;
    box-shadow:
        0 2px 4px rgba(0,0,0,0.06),
        0 8px 24px rgba(0,0,0,0.1),
        0 20px 60px rgba(26,82,118,0.12);
    font-family:'Segoe UI','Helvetica Neue',Arial,sans-serif;
    transition:transform 0.4s cubic-bezier(.4,.2,.2,1);
}
.nisn-card:hover {
    transform:rotateY(-2deg) rotateX(1deg) scale(1.01);
}

/* ═══ MOTIF PATTERNS (SVG Based) ═══ */

/* Kawung / Batik pattern overlay — full card */
.nisn-motif-bg {
    position:absolute; inset:0; z-index:0; pointer-events:none;
    opacity:0.025;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='60' height='60'%3E%3Ccircle cx='30' cy='30' r='14' fill='none' stroke='%231a5276' stroke-width='1'/%3E%3Ccircle cx='30' cy='30' r='8' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3Ccircle cx='30' cy='16' r='6' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3Ccircle cx='30' cy='44' r='6' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3Ccircle cx='16' cy='30' r='6' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3Ccircle cx='44' cy='30' r='6' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3C/svg%3E");
    background-size:30px 30px;
}

/* Parang / Diagonal batik stripe — body area */
.nisn-motif-parang {
    position:absolute; top:12mm; left:0; right:0; bottom:5mm;
    z-index:0; pointer-events:none;
    opacity:0.018;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20'%3E%3Cpath d='M0 20L20 0' stroke='%231a5276' stroke-width='0.5' fill='none'/%3E%3Cpath d='M5 20L20 5' stroke='%231a5276' stroke-width='0.3' fill='none'/%3E%3Cpath d='M10 20L20 10' stroke='%231a5276' stroke-width='0.5' fill='none'/%3E%3C/svg%3E");
    background-size:8px 8px;
}

/* Mega Mendung / Cloud motif — top right */
.nisn-motif-cloud {
    position:absolute; top:0; right:0; width:35mm; height:20mm;
    z-index:0; pointer-events:none;
    opacity:0.03;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='40' height='20'%3E%3Cellipse cx='20' cy='14' rx='16' ry='6' fill='none' stroke='%232980b9' stroke-width='0.8'/%3E%3Cellipse cx='14' cy='10' rx='10' ry='5' fill='none' stroke='%232980b9' stroke-width='0.6'/%3E%3Cellipse cx='26' cy='10' rx='10' ry='5' fill='none' stroke='%232980b9' stroke-width='0.6'/%3E%3Cellipse cx='20' cy='6' rx='7' ry='4' fill='none' stroke='%232980b9' stroke-width='0.5'/%3E%3C/svg%3E");
    background-size:20px 10px;
}

/* Security guilloche lines */
.nisn-motif-guilloche {
    position:absolute; inset:0; z-index:0; pointer-events:none;
    opacity:0.02;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='100' height='100'%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(0 50 50)'/%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(30 50 50)'/%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(60 50 50)'/%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(90 50 50)'/%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(120 50 50)'/%3E%3Cellipse cx='50' cy='50' rx='45' ry='20' fill='none' stroke='%231a5276' stroke-width='0.3' transform='rotate(150 50 50)'/%3E%3C/svg%3E");
    background-size:50px 50px;
}

/* Micro text "NISN" repeating — security feature */
.nisn-motif-microtext {
    position:absolute; bottom:5.5mm; left:0; right:0;
    height:2mm; z-index:2; pointer-events:none;
    overflow:hidden; opacity:0.08;
    font-size:1.5pt; font-weight:700; color:#1a5276;
    letter-spacing:0.3px; line-height:1;
    display:flex; align-items:center;
    white-space:nowrap;
}
.nisn-motif-microtext span {
    display:inline-block;
    animation:none;
}

/* ═══ TOP HEADER ═══ */
.nisn-top {
    background:linear-gradient(135deg, #1a5276 0%, #1f6f9c 35%, #2980b9 100%);
    color:#fff; padding:2.2mm 3.5mm 2mm;
    display:flex; align-items:center; gap:2.5mm;
    position:relative; overflow:hidden; z-index:1;
}
/* Decorative circles */
.nisn-top::before {
    content:''; position:absolute; right:-8mm; top:-8mm;
    width:25mm; height:25mm; border-radius:50%;
    background:rgba(255,255,255,0.06);
}
.nisn-top::after {
    content:''; position:absolute; right:5mm; bottom:-5mm;
    width:15mm; height:15mm; border-radius:50%;
    background:rgba(255,255,255,0.04);
}
/* Motif strip inside header */
.nisn-top-motif {
    position:absolute; bottom:0; left:0; right:0; height:1.5mm;
    background:repeating-linear-gradient(
        90deg,
        rgba(255,255,255,0.1) 0px,
        rgba(255,255,255,0.1) 2px,
        transparent 2px,
        transparent 4px
    );
    z-index:1;
}
/* Kawung motif in header */
.nisn-top-kawung {
    position:absolute; right:2mm; top:1mm;
    width:8mm; height:8mm; z-index:0;
    opacity:0.08;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20'%3E%3Ccircle cx='10' cy='10' r='8' fill='none' stroke='%23fff' stroke-width='0.5'/%3E%3Ccircle cx='10' cy='10' r='4' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3Ccircle cx='10' cy='2' r='3' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3Ccircle cx='10' cy='18' r='3' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3Ccircle cx='2' cy='10' r='3' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3Ccircle cx='18' cy='10' r='3' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3C/svg%3E");
    background-size:10px 10px;
}

.nisn-top-logo {
    width:11mm; height:11mm; flex-shrink:0;
    background:rgba(255,255,255,0.15);
    border-radius:50%; display:flex; align-items:center; justify-content:center;
    border:0.4mm solid rgba(255,255,255,0.25);
    backdrop-filter:blur(4px);
    box-shadow:0 1px 4px rgba(0,0,0,0.2);
    position:relative; z-index:2;
}
.nisn-top-logo img { width:8mm; height:8mm; object-fit:contain; border-radius:50%; }
.nisn-top-text { flex:1; position:relative; z-index:2; }
.nisn-top-kemendikbud {
    font-size:2.8pt; text-transform:uppercase; letter-spacing:0.8px;
    opacity:0.75; font-weight:600; line-height:1;
}
.nisn-top-title {
    font-size:6pt; font-weight:900; text-transform:uppercase;
    letter-spacing:1.2px; line-height:1.4;
    text-shadow:0 1px 2px rgba(0,0,0,0.2);
}
.nisn-top-sub {
    font-size:2.8pt; opacity:0.65; line-height:1;
    letter-spacing:0.3px;
}
.nisn-top-badge {
    position:absolute; right:3mm; top:2mm;
    width:7mm; height:7mm; border-radius:50%;
    background:linear-gradient(135deg, #f1c40f, #e67e22);
    display:flex; align-items:center; justify-content:center;
    font-size:3pt; font-weight:900; color:#7d5a00;
    box-shadow:0 1px 4px rgba(0,0,0,0.25);
    z-index:3;
    border:0.3mm solid rgba(255,255,255,0.3);
}

/* ═══ BODY ═══ */
.nisn-body {
    display:flex; padding:2mm 3mm 2mm; gap:3mm;
    position:relative; z-index:1;
}

/* Photo */
.nisn-photo-area {
    flex-shrink:0; width:19mm; display:flex; flex-direction:column;
    align-items:center; gap:0.8mm;
}
.nisn-photo-frame {
    width:17mm; height:21mm;
    border:0.4mm solid #1a5276;
    border-radius:2mm; overflow:hidden;
    background:#f0f4f8;
    position:relative;
    box-shadow:0 1px 4px rgba(0,0,0,0.1);
}
.nisn-photo-frame img { width:100%; height:100%; object-fit:cover; }
.nisn-photo-initial {
    width:100%; height:100%;
    display:flex; align-items:center; justify-content:center;
    background:linear-gradient(135deg, #d4e6f1, #aed6f1, #85c1e9);
    color:#1a5276; font-weight:900; font-size:9pt;
}
/* Motif inside photo frame */
.nisn-photo-motif {
    position:absolute; inset:0; pointer-events:none;
    opacity:0.04;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16'%3E%3Cpath d='M8 0L16 8L8 16L0 8Z' fill='none' stroke='%231a5276' stroke-width='0.5'/%3E%3Ccircle cx='8' cy='8' r='3' fill='none' stroke='%231a5276' stroke-width='0.3'/%3E%3C/svg%3E");
    background-size:8px 8px;
}
.nisn-photo-frame::after {
    content:''; position:absolute; bottom:0; left:0; right:0;
    height:3mm;
    background:linear-gradient(to top, rgba(26,82,118,0.08), transparent);
}
.nisn-photo-label {
    font-size:2.2pt; color:#94a3b8; text-align:center;
    text-transform:uppercase; letter-spacing:0.5px; font-weight:600;
}

/* Info */
.nisn-info-area { flex:1; min-width:0; display:flex; flex-direction:column; }

/* NISN Number */
.nisn-number-highlight {
    background:linear-gradient(135deg, #1a5276 0%, #2471a3 50%, #2980b9 100%);
    color:#fff; padding:1.5mm 2.5mm; border-radius:1.5mm;
    margin-bottom:1.5mm; display:flex; align-items:center; justify-content:space-between;
    box-shadow:0 1px 4px rgba(26,82,118,0.25);
    position:relative; overflow:hidden;
}
.nisn-number-highlight::before {
    content:''; position:absolute; right:-3mm; top:-3mm;
    width:10mm; height:10mm; border-radius:50%;
    background:rgba(255,255,255,0.08);
}
/* Motif inside NISN box */
.nisn-number-motif {
    position:absolute; inset:0; pointer-events:none; z-index:0;
    opacity:0.06;
    background-image:
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24'%3E%3Ccircle cx='12' cy='12' r='10' fill='none' stroke='%23fff' stroke-width='0.3'/%3E%3Ccircle cx='12' cy='12' r='6' fill='none' stroke='%23fff' stroke-width='0.2'/%3E%3Ccircle cx='12' cy='2' r='4' fill='none' stroke='%23fff' stroke-width='0.2'/%3E%3Ccircle cx='12' cy='22' r='4' fill='none' stroke='%23fff' stroke-width='0.2'/%3E%3C/svg%3E");
    background-size:12px 12px;
}
.nisn-number-label {
    font-size:2.8pt; text-transform:uppercase; letter-spacing:1px;
    opacity:0.85; font-weight:700; position:relative; z-index:1;
}
.nisn-number-value {
    font-size:8.5pt; font-weight:900; letter-spacing:2.5px;
    font-family:'Courier New',monospace;
    text-shadow:0 1px 2px rgba(0,0,0,0.2);
    position:relative; z-index:1;
}

/* Data Grid */
.nisn-data-grid {
    display:grid; grid-template-columns:1fr 1fr;
    gap:0.6mm 2.5mm; flex:1;
}
.nisn-data-item { display:flex; flex-direction:column; }
.nisn-data-label {
    font-size:2.2pt; color:#94a3b8; text-transform:uppercase;
    letter-spacing:0.4px; font-weight:700; line-height:1;
    margin-bottom:0.2mm;
}
.nisn-data-value {
    font-size:3.8pt; color:#1e293b; font-weight:700;
    line-height:1.2; white-space:nowrap;
    overflow:hidden; text-overflow:ellipsis;
}
.nisn-data-value.nisn-accent { color:#1a5276; font-weight:800; }
.nisn-data-divider {
    grid-column:1/-1; height:0.2mm;
    background:linear-gradient(90deg, transparent, #e2e8f0, transparent);
    margin:0.3mm 0;
    position:relative;
}
/* Decorative dots on divider */
.nisn-data-divider::before,
.nisn-data-divider::after {
    content:''; position:absolute; top:50%; transform:translateY(-50%);
    width:0.6mm; height:0.6mm; border-radius:50%;
    background:#cbd5e1;
}
.nisn-data-divider::before { left:0; }
.nisn-data-divider::after { right:0; }

/* ═══ BOTTOM ═══ */
.nisn-bottom {
    position:absolute; bottom:0; left:0; right:0;
    background:linear-gradient(180deg, #f8fafc, #f1f5f9);
    border-top:0.2mm solid #e2e8f0;
    padding:1.2mm 3.5mm;
    display:flex; align-items:center; justify-content:space-between;
    z-index:2;
}
/* Bottom motif strip */
.nisn-bottom-motif {
    position:absolute; top:0; left:0; right:0; height:0.3mm;
    background:repeating-linear-gradient(
        90deg,
        #1a5276 0px,
        #1a5276 1px,
        transparent 1px,
        transparent 3px,
        #2980b9 3px,
        #2980b9 4px,
        transparent 4px,
        transparent 6px
    );
    opacity:0.3;
}
.nisn-bottom-school {
    font-size:2.6pt; color:#64748b; font-weight:700;
    max-width:50mm; white-space:nowrap;
    overflow:hidden; text-overflow:ellipsis;
    letter-spacing:0.2px;
}
.nisn-bottom-qr {
    display:flex; align-items:center; gap:1.2mm;
}
.nisn-bottom-qr-box {
    width:6mm; height:6mm; border-radius:1mm;
    border:0.2mm solid #e2e8f0; overflow:hidden;
    background:#fff; display:flex; align-items:center; justify-content:center;
}
.nisn-bottom-qr-box img { width:5mm; height:5mm; }
.nisn-bottom-qr-info {
    font-size:2pt; color:#94a3b8; line-height:1.3;
    font-weight:500;
}

/* ═══ HOLOGRAPHIC STRIP ═══ */
.nisn-holo-strip {
    position:absolute; right:0; top:12mm; bottom:5.5mm;
    width:1.5mm; z-index:3; pointer-events:none;
    background:linear-gradient(
        180deg,
        rgba(26,82,118,0.05) 0%,
        rgba(41,128,185,0.08) 20%,
        rgba(142,68,173,0.06) 40%,
        rgba(39,174,96,0.06) 60%,
        rgba(241,196,15,0.08) 80%,
        rgba(26,82,118,0.05) 100%
    );
    border-left:0.1mm solid rgba(26,82,118,0.05);
    border-right:0.1mm solid rgba(26,82,118,0.05);
}

/* ═══ INFO TABLE ═══ */
.nisn-info-table {
    max-width:720px; margin:2rem auto 0;
}
.nisn-info-card {
    background:#fff; border-radius:14px; overflow:hidden;
    box-shadow:0 2px 12px rgba(0,0,0,0.06);
    border:1px solid rgba(0,0,0,0.06);
}
.nisn-info-card-header {
    padding:0.8rem 1.2rem;
    background:linear-gradient(135deg, #f8fafc, #fff);
    border-bottom:1px solid #f1f5f9;
    display:flex; align-items:center; gap:8px;
}
.nisn-info-card-header i { color:#1a5276; font-size:1rem; }
.nisn-info-card-header h6 { margin:0; font-weight:800; font-size:0.85rem; color:#1e293b; }

/* ═══ NOT FOUND ═══ */
.nisn-notfound {
    text-align:center; padding:4rem 2rem;
    max-width:500px; margin:2rem auto;
}
.nisn-notfound-icon {
    width:90px; height:90px; border-radius:24px;
    background:linear-gradient(135deg, #fee2e2, #fecaca);
    display:flex; align-items:center; justify-content:center;
    margin:0 auto 1.2rem;
    box-shadow:0 4px 16px rgba(239,68,68,0.15);
}
.nisn-notfound-icon i { font-size:2.2rem; color:#dc2626; }
.nisn-notfound h5 { color:#1e293b; margin-bottom:0.3rem; font-weight:800; }
.nisn-notfound p { color:#64748b; font-size:0.85rem; line-height:1.5; }

/* ═══ PRINT ═══ */
@media print {
    body { background:#fff !important; margin:0; padding:0; }
    .nisn-toolbar, .breadcrumb, .page-header, nav, .no-print,
    .nisn-card-label, .nisn-info-table { display:none !important; }
    .nisn-page { background:#fff; padding:0; min-height:auto; }
    .nisn-card-wrap { padding:0; margin:0; perspective:none; }
    .nisn-card {
        box-shadow:none; border:0.2mm solid #aaa;
        margin:8mm auto;
        page-break-inside:avoid;
        transform:none !important;
    }
    .nisn-card:hover { transform:none !important; }
}

/* ═══ RESPONSIVE ═══ */
@media (max-width:600px) {
    .nisn-card-wrap { transform:scale(0.85); transform-origin:top center; }
    .nisn-toolbar { flex-direction:column; align-items:flex-start; }
}
</style>

<div class="nisn-page">
    <div class="nisn-toolbar no-print">
        <div class="d-flex align-items-center gap-2">
            <a href="<?= base_url('/pages/siswa/nisn.php?nisn=' . $nisn) ?>" class="nisn-btn nisn-btn-back">
                <i class="bi bi-arrow-left"></i>
            </a>
            <h5>🪪 Kartu NISN</h5>
        </div>
        <div class="nisn-toolbar-actions">
            <?php if ($siswa): ?>
            <button onclick="window.print()" class="nisn-btn nisn-btn-print">
                <i class="bi bi-printer"></i> Cetak Kartu
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($siswa): ?>
    <div class="nisn-card-wrap">
        <div>
            <div class="nisn-card">
                <!-- ═══ MOTIF OVERLAYS ═══ -->
                <div class="nisn-motif-bg"></div>
                <div class="nisn-motif-parang"></div>
                <div class="nisn-motif-cloud"></div>
                <div class="nisn-motif-guilloche"></div>
                <div class="nisn-holo-strip"></div>

                <!-- Micro text -->
                <div class="nisn-motif-microtext">
                    <span>NISN <?= e($siswa['nisn']) ?> &middot; NOMOR INDUK SISWA NASIONAL &middot; <?= e($siswa['nisn']) ?> &middot; KEMENTERIAN PENDIDIKAN &middot; <?= e($siswa['nisn']) ?> &middot; REPUBLIK INDONESIA &middot; <?= e($siswa['nisn']) ?> &middot; NOMOR INDUK SISWA NASIONAL &middot; <?= e($siswa['nisn']) ?> &middot; KEMENTERIAN PENDIDIKAN &middot; <?= e($siswa['nisn']) ?> &middot; REPUBLIK INDONESIA &middot;</span>
                </div>

                <!-- ═══ TOP HEADER ═══ -->
                <div class="nisn-top">
                    <div class="nisn-top-motif"></div>
                    <div class="nisn-top-kawung"></div>

                    <div class="nisn-top-logo">
                        <?php if ($logoBase64): ?>
                            <img src="<?= $logoBase64 ?>" alt="Logo">
                        <?php else: ?>
                            <svg viewBox="0 0 100 100" width="28" height="28">
                                <circle cx="50" cy="50" r="48" fill="none" stroke="#fff" stroke-width="3"/>
                                <path d="M50 15C30 15 20 30 20 45C20 55 25 62 35 65L35 80L45 75L50 82L55 75L65 80L65 65C75 62 80 55 80 45C80 30 70 15 50 15Z" fill="#fff"/>
                                <circle cx="50" cy="42" r="8" fill="#1a5276"/>
                                <path d="M42 52L50 48L58 52L55 62L45 62Z" fill="#1a5276"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <div class="nisn-top-text">
                        <div class="nisn-top-kemendikbud">Kementerian Pendidikan Dasar dan Menengah</div>
                        <div class="nisn-top-title">Nomor Induk Siswa Nasional</div>
                        <div class="nisn-top-sub">Republik Indonesia</div>
                    </div>
                    <div class="nisn-top-badge">RI</div>
                </div>

                <!-- ═══ BODY ═══ -->
                <div class="nisn-body">
                    <div class="nisn-photo-area">
                        <div class="nisn-photo-frame">
                            <div class="nisn-photo-motif"></div>
                            <?php if (!empty($siswa['foto']) && file_exists(__DIR__ . '/../../' . $siswa['foto'])): ?>
                                <img src="<?= base_url('/' . $siswa['foto']) ?>" alt="Foto">
                            <?php else: ?>
                                <div class="nisn-photo-initial">
                                    <?= strtoupper(mb_substr($siswa['nama_lengkap'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="nisn-photo-label">Pas Foto</div>
                    </div>

                    <div class="nisn-info-area">
                        <div class="nisn-number-highlight">
                            <div class="nisn-number-motif"></div>
                            <div class="nisn-number-label">N I S N</div>
                            <div class="nisn-number-value"><?= e($siswa['nisn']) ?></div>
                        </div>

                        <div class="nisn-data-grid">
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">Nama Lengkap</div>
                                <div class="nisn-data-value"><?= e($siswa['nama_lengkap']) ?></div>
                            </div>
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">NIS</div>
                                <div class="nisn-data-value nisn-accent"><?= e($siswa['nis'] ?? '-') ?></div>
                            </div>
                            <div class="nisn-data-divider"></div>
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">Tempat / Tgl Lahir</div>
                                <div class="nisn-data-value">
                                    <?= e($siswa['tempat_lahir'] ?? '-') ?>,
                                    <?= format_tanggal($siswa['tanggal_lahir'], 'd-M-Y') ?>
                                </div>
                            </div>
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">Jenis Kelamin</div>
                                <div class="nisn-data-value"><?= $siswa['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></div>
                            </div>
                            <div class="nisn-data-divider"></div>
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">Agama</div>
                                <div class="nisn-data-value"><?= e($siswa['agama'] ?? '-') ?></div>
                            </div>
                            <div class="nisn-data-item">
                                <div class="nisn-data-label">Kelas / Rombel</div>
                                <div class="nisn-data-value"><?= e($siswa['nama_kelas'] ?? '-') ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ═══ BOTTOM ═══ -->
                <div class="nisn-bottom">
                    <div class="nisn-bottom-motif"></div>
                    <div class="nisn-bottom-school">
                        <?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?>
                    </div>
                    <div class="nisn-bottom-qr">
                        <div class="nisn-bottom-qr-info">
                            NIS: <?= e($siswa['nis'] ?? '-') ?><br>
                            <?= date('d/m/Y') ?>
                        </div>
                        <?php $qrData = json_encode(['nisn'=>$siswa['nisn'],'nama'=>$siswa['nama_lengkap'],'nis'=>$siswa['nis']??'']); ?>
                        <div class="nisn-bottom-qr-box">
                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data=<?= urlencode($qrData) ?>&color=1a5276" alt="QR">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ INFO TABLE ═══ -->
    <div class="nisn-info-table no-print">
        <div class="nisn-info-card">
            <div class="nisn-info-card-header">
                <i class="bi bi-person-lines-fill"></i>
                <h6>Data Lengkap Siswa</h6>
            </div>
            <div class="card-body p-3">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:0.78rem;">
                            <tr><td class="text-muted" style="width:110px;">NIS</td><td><strong><?= e($siswa['nis'] ?? '-') ?></strong></td></tr>
                            <tr><td class="text-muted">NISN</td><td><strong style="color:#1a5276;"><?= e($siswa['nisn']) ?></strong></td></tr>
                            <tr><td class="text-muted">Nama Lengkap</td><td><strong><?= e($siswa['nama_lengkap']) ?></strong></td></tr>
                            <tr><td class="text-muted">Jenis Kelamin</td><td><?= $siswa['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
                            <tr><td class="text-muted">Kelas</td><td><span class="badge" style="background:#1a5276;"><?= e($siswa['nama_kelas'] ?? '-') ?></span></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:0.78rem;">
                            <tr><td class="text-muted" style="width:110px;">Tempat Lahir</td><td><?= e($siswa['tempat_lahir'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Tanggal Lahir</td><td><?= format_tanggal($siswa['tanggal_lahir']) ?></td></tr>
                            <tr><td class="text-muted">Agama</td><td><?= e($siswa['agama'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Alamat</td><td><?= e($siswa['alamat'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Orang Tua</td><td><?= e($siswa['nama_ortu'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php else: ?>
    <div class="nisn-notfound">
        <div class="nisn-notfound-icon">
            <i class="bi bi-person-x"></i>
        </div>
        <h5>Data Tidak Ditemukan</h5>
        <p>Siswa dengan NISN <strong><?= e($nisn) ?></strong> tidak ditemukan di database.</p>
        <a href="<?= base_url('/pages/siswa/nisn.php') ?>" class="nisn-btn nisn-btn-back mt-2">
            <i class="bi bi-search"></i> Cari NISN Lain
        </a>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
