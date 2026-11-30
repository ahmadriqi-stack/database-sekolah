<?php
$page_title = 'Generator Modul Ajar';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Load existing data if editing
$edit_id = $_GET['id'] ?? null;
$existing = null;
if ($edit_id) {
    $stmt = $conn->prepare("SELECT * FROM perangkat_pembelajaran WHERE id = ?");
    $stmt->bind_param('i', $edit_id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    if ($existing) {
        $konten = json_decode($existing['konten'], true);
    }
}

// Ambil data mapel dari database
$mapel_result = $conn->query("SELECT kode, nama_mapel FROM mapel ORDER BY nama_mapel");
$mapelList = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapelList[] = $row['nama_mapel'];
}

// Logo base64
$logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) {
    $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}

// Komponen list with icons & colors
$komponenList = [
    'profil_pancasila' => ['label' => 'Profil Pelajar Pancasila', 'icon' => 'bi-person-arms-up', 'color' => '#8b5cf6', 'bg' => '#f5f3ff', 'desc' => 'Dimensi & elemen profil pelajar'],
    'tujuan_pembelajaran' => ['label' => 'Tujuan Pembelajaran', 'icon' => 'bi-bullseye', 'color' => '#2563eb', 'bg' => '#eff6ff', 'desc' => 'Indikator keberhasilan belajar'],
    'pemahaman_bermakna' => ['label' => 'Pemahaman Bermakna', 'icon' => 'bi-lightbulb', 'color' => '#d97706', 'bg' => '#fffbeb', 'desc' => 'Koneksi antar konsep & dunia nyata'],
    'pertanyaan_pemantik' => ['label' => 'Pertanyaan Pemantik', 'icon' => 'bi-question-diamond', 'color' => '#059669', 'bg' => '#ecfdf5', 'desc' => 'Pemicu rasa ingin tahu siswa'],
    'kompetensi_dasar' => ['label' => 'Kompetensi Dasar & Indikator', 'icon' => 'bi-list-check', 'color' => '#0369a1', 'bg' => '#f0f9ff', 'desc' => 'KD & IPK terperinci'],
    'kegiatan_pembelajaran' => ['label' => 'Kegiatan Pembelajaran', 'icon' => 'bi-journal-bookmark', 'color' => '#7c3aed', 'bg' => '#f5f3ff', 'desc' => 'Pendahuluan, Inti & Penutup'],
    'asesmen' => ['label' => 'Asesmen', 'icon' => 'bi-clipboard2-check', 'color' => '#dc2626', 'bg' => '#fef2f2', 'desc' => 'Diagnostik, Formatif & Sumatif'],
    'lkpd' => ['label' => 'Lembar Kerja Siswa', 'icon' => 'bi-pencil-square', 'color' => '#0891b2', 'bg' => '#ecfeff', 'desc' => 'Aktivitas mandiri siswa'],
    'refleksi' => ['label' => 'Refleksi', 'icon' => 'bi-arrow-clockwise', 'color' => '#c2410c', 'bg' => '#fff7ed', 'desc' => 'Evaluasi diri & pemahaman'],
    'materi_pembelajaran' => ['label' => 'Materi Pembelajaran', 'icon' => 'bi-book-half', 'color' => '#4338ca', 'bg' => '#eef2ff', 'desc' => 'Konsep dasar & contoh'],
    'media_sarana' => ['label' => 'Media & Sarana', 'icon' => 'bi-tools', 'color' => '#6d28d9', 'bg' => '#faf5ff', 'desc' => 'Alat bantu & sumber belajar'],
    'target_peserta' => ['label' => 'Target Peserta Didik', 'icon' => 'bi-people', 'color' => '#0d9488', 'bg' => '#f0fdfa', 'desc' => 'Karakteristik & kebutuhan siswa'],
];

require_once __DIR__ . '/../../includes/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root {
    --gen-primary: #059669;
    --gen-primary-light: #34d399;
    --gen-primary-dark: #042f2e;
    --gen-accent: #d4af37;
    --gen-accent-soft: #f5d76e;
    --gen-success: #059669;
    --gen-warning: #d97706;
    --gen-danger: #dc2626;
    --gen-bg: #042f2e;
    --gen-card: rgba(255,255,255,0.98);
    --gen-border: #d1fae5;
    --gen-text: #0f172a;
    --gen-muted: #64748b;
    --gen-radius: 18px;
    --gen-shadow: 0 8px 28px rgba(4,47,46,0.08);
    --gen-gold: linear-gradient(135deg, #d4af37, #f5d76e 45%, #b8860b);
}
.gen-bg { position:fixed; inset:0; z-index:-1; background:linear-gradient(145deg, #042f2e 0%, #065f46 40%, #0f766e 70%, #064e3b 100%); overflow:hidden; }
.gen-bg-orb { position:absolute; border-radius:50%; filter:blur(90px); animation:genOrbFloat 14s ease-in-out infinite; }
.gen-bg-orb-1 { width:520px; height:520px; top:-12%; right:8%; background:rgba(52,211,153,0.18); }
.gen-bg-orb-2 { width:420px; height:420px; bottom:-5%; left:4%; background:rgba(212,175,55,0.12); animation-delay:4s; }
.gen-bg-orb-3 { width:300px; height:300px; top:42%; left:42%; background:rgba(16,185,129,0.1); animation-delay:8s; }
@keyframes genOrbFloat { 0%,100%{transform:translate(0,0) scale(1);} 33%{transform:translate(28px,-18px) scale(1.08);} 66%{transform:translate(-18px,28px) scale(0.92);} }

.gen-main { position:relative; z-index:1; max-width:1440px; margin:0 auto; padding:1rem 0; }
.gen-nav { display:flex; align-items:center; gap:1rem; margin-bottom:1.2rem; flex-wrap:wrap; }
.gen-back { display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.1); color:#d1fae5; border:1px solid rgba(255,255,255,0.16); border-radius:12px; padding:0.45rem 1rem; font-size:0.78rem; font-weight:600; text-decoration:none; transition:all 0.25s; backdrop-filter:blur(10px); }
.gen-back:hover { background:rgba(255,255,255,0.18); color:#fff; transform:translateX(-3px); }
.gen-nav-spacer { flex:1; }
.gen-badge-provider { display:inline-flex; align-items:center; gap:6px; background:rgba(212,175,55,0.14); color:#f5d76e; border:1px solid rgba(212,175,55,0.35); border-radius:999px; padding:0.35rem 0.95rem; font-size:0.7rem; font-weight:700; letter-spacing:0.3px; }
.gen-badge-provider::before { content:''; width:7px; height:7px; border-radius:50%; background:#f5d76e; box-shadow:0 0 8px #d4af37; animation:genPulse 2s infinite; }
@keyframes genPulse { 0%,100%{opacity:1;} 50%{opacity:0.4;} }

.gen-hero { background:var(--gen-card); border-radius:22px; padding:1.25rem 1.5rem; margin-bottom:1.2rem; box-shadow:var(--gen-shadow); border:1px solid var(--gen-border); display:flex; align-items:center; gap:1rem; flex-wrap:wrap; position:relative; overflow:hidden; }
.gen-hero::before { content:''; position:absolute; inset:0; background:radial-gradient(circle at 90% 10%, rgba(212,175,55,0.12), transparent 40%), radial-gradient(circle at 10% 90%, rgba(5,150,105,0.08), transparent 35%); pointer-events:none; }
.gen-hero > * { position:relative; z-index:1; }
.gen-hero-logo { width:58px; height:58px; border-radius:16px; background:linear-gradient(135deg, #ecfdf5, #d1fae5); display:flex; align-items:center; justify-content:center; border:2px solid #a7f3d0; flex-shrink:0; box-shadow:0 4px 14px rgba(5,150,105,0.18), inset 0 0 0 1px rgba(212,175,55,0.25); }
.gen-hero-logo img { width:40px; height:40px; object-fit:contain; }
.gen-hero-info { flex:1; min-width:200px; }
.gen-hero-info h4 { font-weight:900; font-size:1.12rem; color:var(--gen-text); margin:0; line-height:1.3; letter-spacing:-0.01em; }
.gen-hero-info h4 span { background:var(--gen-gold); -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; }
.gen-hero-info p { font-size:0.78rem; color:var(--gen-muted); margin:4px 0 0; }
.gen-hero-actions { display:flex; gap:0.5rem; flex-wrap:wrap; }

.gen-card { background:var(--gen-card); border-radius:var(--gen-radius); overflow:hidden; box-shadow:var(--gen-shadow); border:1px solid var(--gen-border); transition:box-shadow 0.3s, transform 0.3s; }
.gen-card:hover { box-shadow:0 10px 34px rgba(4,47,46,0.12); }
.gen-card-header { display:flex; align-items:center; gap:10px; padding:0.9rem 1.2rem; border-bottom:1px solid #ecfdf5; background:linear-gradient(90deg, #f0fdf4 0%, #ffffff 70%); }
.gen-card-header .icon-circle { width:34px; height:34px; border-radius:11px; display:flex; align-items:center; justify-content:center; flex-shrink:0; box-shadow:0 2px 8px rgba(4,47,46,0.08); }
.gen-card-header h6 { margin:0; font-weight:800; font-size:0.86rem; color:var(--gen-text); }
.gen-card-header .sub { font-size:0.7rem; color:var(--gen-muted); font-weight:500; }

.gen-form-scroll { max-height: calc(100vh - 200px); overflow-y: auto; scrollbar-width: thin; scrollbar-color: #6ee7b7 #ecfdf5; }
.gen-form-scroll::-webkit-scrollbar { width:6px; }
.gen-form-scroll::-webkit-scrollbar-track { background:#ecfdf5; border-radius:3px; }
.gen-form-scroll::-webkit-scrollbar-thumb { background:linear-gradient(180deg, #34d399, #059669); border-radius:3px; }
.gen-form-scroll::-webkit-scrollbar-thumb:hover { background:#047857; }

.gen-section { margin:1rem 0 0.7rem; padding-bottom:0.5rem; border-bottom:2px solid #ecfdf5; }
.gen-section-title { display:flex; align-items:center; gap:6px; font-weight:800; font-size:0.72rem; color:var(--gen-primary); text-transform:uppercase; letter-spacing:0.6px; margin-bottom:0.55rem; }
.gen-section-title i { font-size:0.82rem; color:var(--gen-accent); }

.gen-field-label { display:flex; align-items:center; gap:5px; font-weight:700; font-size:0.72rem; color:#334155; margin-bottom:0.28rem; text-transform:uppercase; letter-spacing:0.3px; }
.gen-field-label i { font-size:0.82rem; color:var(--gen-primary); }
.gen-input, .gen-textarea, .gen-select { width:100%; border:1.5px solid #d1fae5; border-radius:12px; padding:0.58rem 0.85rem; font-size:0.8rem; color:var(--gen-text); background:#f8fffb; transition:all 0.25s; outline:none; }
.gen-input:focus, .gen-textarea:focus, .gen-select:focus { border-color:var(--gen-primary); box-shadow:0 0 0 3px rgba(5,150,105,0.12); background:#fff; }
.gen-input::placeholder, .gen-textarea::placeholder { color:#94a3b8; font-size:0.76rem; }
.gen-input[readonly] { background:#f1f5f9 !important; color:#64748b; cursor:not-allowed; }
.gen-textarea { resize:vertical; min-height:60px; font-family:inherit; }
.gen-select { cursor:pointer; appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23059669' d='M6 8L1 3h10z'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 12px center; }

.gen-kom-grid { display:grid; grid-template-columns:1fr 1fr; gap:0.42rem; }
.gen-kom-card { display:flex; align-items:flex-start; gap:6px; padding:0.52rem 0.62rem; border-radius:12px; border:1.5px solid #d1fae5; background:linear-gradient(180deg, #f0fdf4, #ffffff); cursor:pointer; transition:all 0.25s; position:relative; overflow:hidden; }
.gen-kom-card:hover { border-color:#6ee7b7; transform:translateY(-1px); box-shadow:0 4px 12px rgba(5,150,105,0.08); }
.gen-kom-card.active { border-color:var(--gen-primary); background:linear-gradient(135deg, #ecfdf5, #d1fae5 60%, #fef9c3); box-shadow:0 2px 10px rgba(5,150,105,0.12); }
.gen-kom-card.active::after { content:''; position:absolute; top:0; left:0; right:0; height:2px; background:var(--gen-gold); }
.gen-kom-card input { display:none; }
.gen-kom-check { width:20px; height:20px; border-radius:7px; flex-shrink:0; border:2px solid #a7f3d0; display:flex; align-items:center; justify-content:center; transition:all 0.25s; margin-top:1px; background:#fff; }
.gen-kom-card.active .gen-kom-check { border-color:var(--gen-primary); background:var(--gen-primary); box-shadow:0 2px 8px rgba(5,150,105,0.3); }
.gen-kom-check i { font-size:0.65rem; color:#fff; opacity:0; transform:scale(0.5); transition:all 0.2s; }
.gen-kom-card.active .gen-kom-check i { opacity:1; transform:scale(1); }
.gen-kom-body { flex:1; min-width:0; }
.gen-kom-body .title { font-size:0.7rem; font-weight:700; color:var(--gen-text); line-height:1.2; }
.gen-kom-body .desc { font-size:0.58rem; color:var(--gen-muted); line-height:1.15; margin-top:1px; }
.gen-kom-counter { display:flex; align-items:center; justify-content:space-between; padding:0.48rem 0.7rem; background:linear-gradient(135deg, #ecfdf5, #fef9c3); border-radius:10px; margin-bottom:0.55rem; border:1px solid #fde68a; }
.gen-kom-counter-text { font-size:0.7rem; font-weight:700; color:#78350f; }
.gen-kom-counter-badge { background:var(--gen-gold); color:#1f2937; font-size:0.62rem; font-weight:800; padding:2px 9px; border-radius:7px; min-width:24px; text-align:center; }
.gen-kom-actions { display:flex; gap:0.3rem; }
.gen-kom-btn-sm { font-size:0.62rem; font-weight:700; color:var(--gen-primary); background:none; border:none; cursor:pointer; padding:2px 4px; text-decoration:underline; text-underline-offset:2px; }
.gen-kom-btn-sm:hover { color:#042f2e; }

.gen-btn-generate { width:100%; border:none; border-radius:16px; padding:0.85rem 1rem; font-size:0.92rem; font-weight:800; color:#fff; cursor:pointer; background:linear-gradient(135deg, #059669 0%, #047857 45%, #d4af37 140%); box-shadow:0 6px 24px rgba(5,150,105,0.35), inset 0 1px 0 rgba(255,255,255,0.15); transition:all 0.3s; position:relative; overflow:hidden; display:flex; align-items:center; justify-content:center; gap:10px; margin-top:0.9rem; letter-spacing:0.2px; }
.gen-btn-generate::before { content:''; position:absolute; top:0; left:-100%; width:100%; height:100%; background:linear-gradient(90deg, transparent, rgba(245,215,110,0.25), transparent); transition:left 0.6s; }
.gen-btn-generate:hover::before { left:100%; }
.gen-btn-generate:hover { transform:translateY(-2px); box-shadow:0 10px 32px rgba(5,150,105,0.45), 0 0 0 1px rgba(212,175,55,0.35); }
.gen-btn-generate:active { transform:translateY(0); }
.gen-btn-generate:disabled { opacity:0.5; cursor:not-allowed; transform:none !important; }

.gen-action-btn { display:inline-flex; align-items:center; gap:5px; padding:0.42rem 0.95rem; border-radius:12px; font-size:0.73rem; font-weight:700; border:none; cursor:pointer; transition:all 0.25s; text-decoration:none; white-space:nowrap; }
.gen-btn-download { background:var(--gen-gold); color:#1f2937; box-shadow:0 3px 14px rgba(212,175,55,0.35); }
.gen-btn-download:hover { transform:translateY(-2px); box-shadow:0 6px 18px rgba(212,175,55,0.45); color:#111827; }

.gen-preview-box { background:#fff; border:2px dashed #a7f3d0; border-radius:18px; min-height:420px; padding:1.5rem; transition:all 0.3s; }
.gen-preview-box.has-content { border-style:solid; border-color:#6ee7b7; background:linear-gradient(180deg, #ffffff, #f0fdf4); }
.gen-preview-box h5 { font-size:0.94rem; font-weight:800; color:var(--gen-text); margin:1.2rem 0 0.5rem; padding-bottom:0.45rem; border-bottom:2px solid #d1fae5; display:inline-block; }
.gen-preview-box h5:first-child { margin-top:0; }
.gen-preview-box h6 { font-size:0.82rem; font-weight:700; color:var(--gen-primary); margin:0.8rem 0 0.3rem; }
.gen-preview-box p { font-size:0.8rem; line-height:1.7; color:#334155; margin-bottom:0.5rem; }
.gen-preview-box li { font-size:0.8rem; line-height:1.6; color:#334155; margin-bottom:3px; }
.gen-preview-box ol, .gen-preview-box ul { padding-left:1.2rem; margin-bottom:0.8rem; }
.gen-preview-box .section-box { background:linear-gradient(135deg, #f0fdf4, #fefce8); border-left:4px solid var(--gen-primary); padding:0.85rem 1rem; margin:0.65rem 0; border-radius:0 12px 12px 0; box-shadow:inset 0 0 0 1px rgba(212,175,55,0.15); }
.gen-preview-box table { width:100%; border-collapse:collapse; margin:0.8rem 0; font-size:0.78rem; }
.gen-preview-box th { background:linear-gradient(135deg, #065f46, #059669); color:#fff; padding:0.45rem 0.65rem; text-align:left; font-weight:700; font-size:0.75rem; }
.gen-preview-box td { padding:0.4rem 0.65rem; border-bottom:1px solid #d1fae5; }
.gen-preview-box strong { color:var(--gen-text); }

.gen-empty-state { display:flex; flex-direction:column; align-items:center; justify-content:center; min-height:380px; text-align:center; padding:2rem; }
.gen-empty-icon { width:92px; height:92px; border-radius:26px; background:linear-gradient(135deg, #ecfdf5, #fef9c3); display:flex; align-items:center; justify-content:center; margin-bottom:1.2rem; border:2px solid #6ee7b7; box-shadow:0 8px 24px rgba(5,150,105,0.12); }
.gen-empty-icon img { width:50px; height:50px; }
.gen-empty-state h5 { font-weight:800; color:var(--gen-text); font-size:1.02rem; margin-bottom:0.35rem; }
.gen-empty-state p { color:var(--gen-muted); font-size:0.8rem; margin:0; max-width:280px; line-height:1.55; }
.gen-empty-steps { display:flex; gap:1.1rem; margin-top:1.5rem; }
.gen-empty-step { display:flex; flex-direction:column; align-items:center; gap:0.4rem; text-align:center; }
.gen-empty-step-num { width:36px; height:36px; border-radius:12px; background:linear-gradient(135deg, #059669, #042f2e); color:#fff; font-weight:800; font-size:0.8rem; display:flex; align-items:center; justify-content:center; box-shadow:0 4px 12px rgba(5,150,105,0.25); border:1px solid rgba(212,175,55,0.4); }
.gen-empty-step span { font-size:0.7rem; color:var(--gen-muted); font-weight:600; }

.gen-loading { position:fixed; inset:0; z-index:9999; background:rgba(4,47,46,0.88); backdrop-filter:blur(12px); display:none; align-items:center; justify-content:center; }
.gen-loading.show { display:flex; }
.gen-loading-card { background:#fff; border-radius:24px; padding:2.5rem 3.5rem; text-align:center; box-shadow:0 24px 80px rgba(0,0,0,0.3), 0 0 0 1px rgba(212,175,55,0.25); max-width:380px; position:relative; overflow:hidden; }
.gen-loading-card::before { content:''; position:absolute; top:0; left:0; right:0; height:3px; background:var(--gen-gold); }
.gen-loading-ring { width:64px; height:64px; margin:0 auto 1.5rem; position:relative; }
.gen-loading-ring::before, .gen-loading-ring::after { content:''; position:absolute; border-radius:50%; }
.gen-loading-ring::before { inset:0; border:4px solid #d1fae5; }
.gen-loading-ring::after { inset:0; border:4px solid transparent; border-top-color:#d4af37; border-right-color:#059669; animation:genSpin 1s linear infinite; }
@keyframes genSpin { 100%{transform:rotate(360deg);} }
.gen-loading-robot { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); font-size:1.5rem; }
.gen-loading-card h6 { font-weight:800; color:var(--gen-text); margin-bottom:0.3rem; }
.gen-loading-card p { color:var(--gen-muted); font-size:0.82rem; margin:0; }
.gen-loading-card small { color:#94a3b8; font-size:0.72rem; }
.gen-loading-dots { display:flex; gap:6px; justify-content:center; margin-top:1rem; }
.gen-loading-dots span { width:8px; height:8px; border-radius:50%; background:linear-gradient(135deg, #059669, #d4af37); animation:genDotBounce 1.4s ease-in-out infinite; }
.gen-loading-dots span:nth-child(2){animation-delay:0.2s;} .gen-loading-dots span:nth-child(3){animation-delay:0.4s;}
@keyframes genDotBounce { 0%,80%,100%{transform:scale(0.6);opacity:0.3;} 40%{transform:scale(1);opacity:1;} }

.gen-toast { position:fixed; bottom:1.5rem; right:1.5rem; z-index:10000; display:flex; align-items:center; gap:10px; padding:0.8rem 1.3rem; border-radius:14px; font-size:0.82rem; font-weight:600; box-shadow:0 12px 40px rgba(0,0,0,0.15); animation:genToastIn 0.5s cubic-bezier(0.34,1.56,0.64,1); max-width:400px; border:1px solid #d1fae5; }
.gen-toast-success { background:#fff; color:#166534; border-left:4px solid #059669; }
.gen-toast-error { background:#fff; color:#991b1b; border-left:4px solid #ef4444; }
@keyframes genToastIn { from{opacity:0;transform:translateY(30px) scale(0.9);} to{opacity:1;transform:translateY(0) scale(1);} }

.gen-steps { display:flex; align-items:center; gap:0; margin-bottom:1rem; background:var(--gen-card); border-radius:16px; padding:0.65rem 1rem; box-shadow:var(--gen-shadow); border:1px solid var(--gen-border); overflow-x:auto; }
.gen-step { display:flex; align-items:center; gap:7px; padding:0.32rem 0.65rem; border-radius:10px; font-size:0.72rem; font-weight:600; color:var(--gen-muted); transition:all 0.3s; white-space:nowrap; }
.gen-step.active { color:#042f2e; background:linear-gradient(135deg, #ecfdf5, #fef9c3); font-weight:700; }
.gen-step-num { width:22px; height:22px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:0.65rem; font-weight:800; color:#fff; background:#a7f3d0; transition:all 0.3s; }
.gen-step.active .gen-step-num { background:var(--gen-gold); color:#1f2937; box-shadow:0 2px 8px rgba(212,175,55,0.35); }
.gen-step-arrow { color:#a7f3d0; font-size:0.7rem; margin:0 0.3rem; flex-shrink:0; }

@media (max-width:991px) { .gen-kom-grid{grid-template-columns:1fr;} .gen-hero{padding:1rem;} .gen-empty-steps{gap:0.5rem;} }
@media (max-width:576px) { .gen-hero{flex-direction:column;align-items:flex-start;} .gen-hero-actions{width:100%;} .gen-loading-card{margin:1rem;padding:1.5rem 2rem;} .gen-steps{overflow-x:auto;flex-wrap:nowrap;} }
</style>

<!-- Loading Overlay -->
<div class="gen-loading" id="loadingOverlay">
    <div class="gen-loading-card">
        <div class="gen-loading-ring"><span class="gen-loading-robot">🤖</span></div>
        <h6>🤖 AI Sedang Bekerja...</h6>
        <p id="loadingText">Menyusun modul ajar</p>
        <div class="gen-loading-dots"><span></span><span></span><span></span></div>
        <small class="mt-2 d-block" id="loadingSub">Level Super = komponen besar dipotong jadi banyak panggilan AI · bisa 5–20 menit</small>
    </div>
</div>

<div class="gen-bg"><div class="gen-bg-orb gen-bg-orb-1"></div><div class="gen-bg-orb gen-bg-orb-2"></div><div class="gen-bg-orb gen-bg-orb-3"></div></div>

<div class="gen-main">
    <div class="gen-nav">
        <a href="<?= base_url('/pages/pembelajaran/index.php') ?>" class="gen-back"><i class="bi bi-arrow-left"></i> Kembali</a>
        <div class="gen-nav-spacer"></div>
        <div class="gen-badge-provider"><span>✦ AI Assistant</span></div>
    </div>

    <div class="gen-hero">
        <?php if ($logoBase64): ?><div class="gen-hero-logo"><img src="<?= $logoBase64 ?>" alt="Logo"></div><?php endif; ?>
        <div class="gen-hero-info">
            <h4><span><?= $existing ? 'Edit Modul' : 'Generator' ?></span> Ajar AI</h4>
            <p>Kurikulum Merdeka SMP &bull; <?= $existing ? 'ID #' . $existing['id'] : 'Buat Baru' ?> &bull; Asisten AI perangkat pembelajaran</p>
        </div>
        <div class="gen-hero-actions">
            <span class="badge" style="background:linear-gradient(135deg,#065f46,#059669); color:#fff; border-radius:999px; padding:0.35rem 0.8rem; font-size:0.68rem; font-weight:700; border:1px solid rgba(212,175,55,0.45);">
                <i class="bi bi-mortarboard-fill me-1"></i>KM Ready
            </span>
        </div>
    </div>

    <div class="gen-steps">
        <div class="gen-step active"><div class="gen-step-num">1</div><span>Isi Form</span></div>
        <div class="gen-step-arrow"><i class="bi bi-chevron-right"></i></div>
        <div class="gen-step <?= $existing ? 'active' : '' ?>"><div class="gen-step-num">2</div><span>Generate AI</span></div>
        <div class="gen-step-arrow"><i class="bi bi-chevron-right"></i></div>
        <div class="gen-step <?= $existing ? 'active' : '' ?>"><div class="gen-step-num">3</div><span>Preview</span></div>
        <div class="gen-step-arrow"><i class="bi bi-chevron-right"></i></div>
        <div class="gen-step <?= $existing ? 'active' : '' ?>"><div class="gen-step-num">4</div><span>Download DOC</span></div>
    </div>

    <div class="row g-3">
        <!-- ═══ FORM INPUT ═══ -->
        <div class="col-lg-5">
            <div class="gen-card">
                <div class="gen-card-header">
                    <div class="icon-circle" style="background:linear-gradient(135deg,#d1fae5,#a7f3d0);"><i class="bi bi-pencil-square" style="color:#047857;"></i></div>
                    <div><h6>Form Input Modul Ajar</h6><div class="sub">Lengkapi data pembelajaran</div></div>
                </div>
                <div class="card-body p-3 gen-form-scroll">
                    <form id="generatorForm">

                        <!-- ═══ BAGIAN 1: Identitas ═══ -->
                        <div class="gen-section">
                            <div class="gen-section-title"><i class="bi bi-person-badge-fill"></i> Identitas Pembelajaran</div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-book" style="color:var(--gen-primary);"></i> Mata Pelajaran</label>
                                <select name="mata_pelajaran" class="gen-select" required>
                                    <option value="">📚 Pilih Mata Pelajaran</option>
                                    <?php foreach ($mapelList as $m): ?>
                                        <option value="<?= $m ?>" <?= ($existing && $existing['mata_pelajaran'] == $m) ? 'selected' : '' ?>><?= $m ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-calendar3" style="color:var(--gen-accent);"></i> Kelas</label>
                                    <select name="kelas" class="gen-select" required id="kelasSelect">
                                        <option value="">Pilih</option>
                                        <option value="7" <?= ($existing && $existing['kelas'] == 7) ? 'selected' : '' ?>>Kelas 7</option>
                                        <option value="8" <?= ($existing && $existing['kelas'] == 8) ? 'selected' : '' ?>>Kelas 8</option>
                                        <option value="9" <?= ($existing && $existing['kelas'] == 9) ? 'selected' : '' ?>>Kelas 9</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-flag" style="color:var(--gen-warning);"></i> Fase</label>
                                    <input type="text" name="fase" class="gen-input" id="faseInput" readonly value="<?= $existing ? $existing['fase'] : '' ?>" placeholder="Otomatis">
                                </div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-clock" style="color:#0891b2;"></i> Waktu (JP)</label>
                                    <input type="number" name="alokasi_waktu" class="gen-input" min="1" max="10" required value="<?= $existing ? $existing['alokasi_waktu'] : '2' ?>">
                                </div>
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-collection" style="color:#d4af37;"></i> Pertemuan</label>
                                    <input type="number" name="jumlah_pertemuan" class="gen-input" min="1" max="20" required value="<?= $existing ? $existing['jumlah_pertemuan'] : '1' ?>">
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-sliders" style="color:#d4af37;"></i> Level Detail Output</label>
                                <select name="detail" class="gen-select" id="detailSelect">
                                    <option value="ringkas">⚡ Ringkas (cepat, ~1-2 mnt)</option>
                                    <option value="lengkap">📖 Lengkap (sedang, ~3-8 mnt)</option>
                                    <option value="super" selected>🚀 Super Panjang (banyak konten, ~8-20 mnt)</option>
                                </select>
                                <small style="font-size:0.62rem; color:#64748b; margin-top:4px; display:block;">
                                    Super = komponen besar dipotong jadi banyak panggilan AI + expand lebih banyak. Makin banyak pertemuan & komponen → makin panjang.
                                </small>
                            </div>
                        </div>

                        <!-- ═══ BAGIAN 2: Tema & Kompetensi ═══ -->
                        <div class="gen-section">
                            <div class="gen-section-title"><i class="bi bi-bookmark-fill"></i> Tema & Kompetensi</div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-bookmark-fill" style="color:var(--gen-danger);"></i> Tema / Bab</label>
                                <input type="text" name="tema" class="gen-input" required value="<?= $existing ? e($existing['tema']) : '' ?>" placeholder="Contoh: Bilangan Bulat, Sistem Pernapasan">
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-bookmark" style="color:var(--gen-success);"></i> Sub Tema</label>
                                <input type="text" name="sub_tema" class="gen-input" value="<?= $existing ? e($existing['sub_tema'] ?? '') : '' ?>" placeholder="Contoh: Operasi Hitung Bilangan Bulat">
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-list-check" style="color:#0369a1;"></i> Kompetensi Dasar (KD)</label>
                                <textarea name="kompetensi_dasar" class="gen-textarea" rows="2" placeholder="Contoh: 3.1 Memahami operasi hitung bilangan bulat"><?= $existing ? e($existing['kompetensi_dasar'] ?? '') : '' ?></textarea>
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-list-task" style="color:#0369a1;"></i> Indikator Pencapaian Kompetensi</label>
                                <textarea name="indikator" class="gen-textarea" rows="2" placeholder="Contoh: Siswa mampu menjumlahkan dua bilangan bulat"><?= $existing ? e($existing['indikator'] ?? '') : '' ?></textarea>
                            </div>
                        </div>

                        <!-- ═══ BAGIAN 3: Model & Metode ═══ -->
                        <div class="gen-section">
                            <div class="gen-section-title"><i class="bi bi-diagram-3-fill"></i> Model & Metode Pembelajaran</div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-mortarboard" style="color:#d4af37;"></i> Model Pembelajaran</label>
                                <select name="model_pembelajaran" class="gen-select">
                                    <option value="">Pilih Model</option>
                                    <option value="Problem Based Learning (PBL)" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Problem Based Learning (PBL)') ? 'selected' : '' ?>>Problem Based Learning (PBL)</option>
                                    <option value="Discovery Learning" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Discovery Learning') ? 'selected' : '' ?>>Discovery Learning</option>
                                    <option value="Project Based Learning (PjBL)" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Project Based Learning (PjBL)') ? 'selected' : '' ?>>Project Based Learning (PjBL)</option>
                                    <option value="Inquiry Based Learning" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Inquiry Based Learning') ? 'selected' : '' ?>>Inquiry Based Learning</option>
                                    <option value="Contextual Teaching and Learning (CTL)" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Contextual Teaching and Learning (CTL)') ? 'selected' : '' ?>>Contextual Teaching and Learning (CTL)</option>
                                    <option value="Cooperative Learning" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Cooperative Learning') ? 'selected' : '' ?>>Cooperative Learning</option>
                                    <option value="Scientific Approach" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Scientific Approach') ? 'selected' : '' ?>>Scientific Approach (5M)</option>
                                    <option value="Expository" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Expository') ? 'selected' : '' ?>>Expository</option>
                                    <option value="CARE" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'CARE') ? 'selected' : '' ?>>CARE (Context, Activity, Reflection, Experience)</option>
                                    <option value="Student Team Achievement Division (STAD)" <?= ($existing && ($existing['model_pembelajaran'] ?? '') == 'Student Team Achievement Division (STAD)') ? 'selected' : '' ?>>STAD</option>
                                </select>
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-gear" style="color:#64748b;"></i> Metode Pembelajaran</label>
                                <input type="text" name="metode_pembelajaran" class="gen-input" value="<?= $existing ? e($existing['metode_pembelajaran'] ?? '') : '' ?>" placeholder="Contoh: Diskusi, Ceramah, Tanya Jawab, Praktik">
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-laptop" style="color:#2563eb;"></i> Moda Pembelajaran</label>
                                    <select name="moda_pembelajaran" class="gen-select">
                                        <option value="Luring" <?= ($existing && ($existing['moda_pembelajaran'] ?? '') == 'Luring') ? 'selected' : '' ?>>Luring (Offline)</option>
                                        <option value="Daring" <?= ($existing && ($existing['moda_pembelajaran'] ?? '') == 'Daring') ? 'selected' : '' ?>>Daring (Online)</option>
                                        <option value="Blended" <?= ($existing && ($existing['moda_pembelajaran'] ?? '') == 'Blended') ? 'selected' : '' ?>>Blended Learning</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="gen-field-label"><i class="bi bi-geo" style="color:#059669;"></i> Lingkungan Belajar</label>
                                    <select name="lingkungan_belajar" class="gen-select">
                                        <option value="Kelas" <?= ($existing && ($existing['lingkungan_belajar'] ?? '') == 'Kelas') ? 'selected' : '' ?>>Kelas</option>
                                        <option value="Laboratorium" <?= ($existing && ($existing['lingkungan_belajar'] ?? '') == 'Laboratorium') ? 'selected' : '' ?>>Laboratorium</option>
                                        <option value="Luar Kelas" <?= ($existing && ($existing['lingkungan_belajar'] ?? '') == 'Luar Kelas') ? 'selected' : '' ?>>Luar Kelas</option>
                                        <option value="Perpustakaan" <?= ($existing && ($existing['lingkungan_belajar'] ?? '') == 'Perpustakaan') ? 'selected' : '' ?>>Perpustakaan</option>
                                        <option value="Online" <?= ($existing && ($existing['lingkungan_belajar'] ?? '') == 'Online') ? 'selected' : '' ?>>Online</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-tools" style="color:#d4af37;"></i> Media & Sarana</label>
                                <input type="text" name="media_sarana" class="gen-input" value="<?= $existing ? e($existing['media_sarana'] ?? '') : '' ?>" placeholder="Contoh: Laptop, Proyektor, Lembar Kerja, LKS">
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-bullseye" style="color:#dc2626;"></i> Target Peserta Didik</label>
                                <input type="text" name="target_peserta" class="gen-input" value="<?= $existing ? e($existing['target_peserta'] ?? '') : '' ?>" placeholder="Contoh: Seluruh siswa, 32 orang">
                            </div>

                            <div class="mb-2">
                                <label class="gen-field-label"><i class="bi bi-chat-left-text" style="color:#d97706;"></i> Konteks /-catatan khusus</label>
                                <textarea name="konteks" class="gen-textarea" rows="2" placeholder="Catatan khusus tentang kondisi siswa atau kegiatan pendukung"><?= $existing ? e($existing['konteks'] ?? '') : '' ?></textarea>
                            </div>
                        </div>

                        <!-- ═══ BAGIAN 4: Komponen AI ═══ -->
                        <div class="gen-section" style="border-bottom:none;">
                            <div class="gen-section-title"><i class="bi bi-stars"></i> Komponen yang Dibuatkan AI</div>

                            <div class="gen-kom-counter">
                                <span class="gen-kom-counter-text">Komponen dipilih:</span>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="gen-kom-counter-badge" id="komCount"><?= count($komponenList) ?></span>
                                    <div class="gen-kom-actions">
                                        <button type="button" class="gen-kom-btn-sm" onclick="toggleAllKomponen(true)">Pilih Semua</button>
                                        <span style="color:#d1d5db;">|</span>
                                        <button type="button" class="gen-kom-btn-sm" onclick="toggleAllKomponen(false)">Hapus Semua</button>
                                    </div>
                                </div>
                            </div>
                            <div class="gen-kom-grid" id="komponenGrid">
                                <?php foreach ($komponenList as $key => $k): ?>
                                <label class="gen-kom-card active" data-key="<?= $key ?>">
                                    <input type="checkbox" name="komponen[]" value="<?= $key ?>" checked>
                                    <div class="gen-kom-check"><i class="bi bi-check-lg"></i></div>
                                    <div class="gen-kom-body">
                                        <div class="title"><?= $k['label'] ?></div>
                                        <div class="desc"><?= $k['desc'] ?></div>
                                    </div>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <button type="button" class="gen-btn-generate" id="btnGenerate" onclick="generateWithAI()">
                            <i class="bi bi-stars"></i> Generate Modul Ajar dengan AI
                            <span style="font-weight:600; opacity:0.85; font-size:0.72rem;">✦ premium</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ═══ PREVIEW ═══ -->
        <div class="col-lg-7">
            <div class="gen-card">
                <div class="gen-card-header">
                    <div class="icon-circle" style="background:linear-gradient(135deg,#fef3c7,#fde68a);"><i class="bi bi-eye" style="color:#b45309;"></i></div>
                    <div><h6>Preview Hasil</h6><div class="sub">Modul ajar akan muncul di sini</div></div>
                    <div class="ms-auto d-flex gap-2" id="actionButtons" style="display:<?= $existing ? 'flex' : 'none' ?> !important;">
                        <form id="downloadForm" method="POST" action="<?= base_url('/pages/pembelajaran/download.php') ?>" target="_blank" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="html_content" id="downloadHtmlContent">
                            <input type="hidden" name="mata_pelajaran" id="downloadMapel">
                            <input type="hidden" name="kelas" id="downloadKelas">
                            <input type="hidden" name="fase" id="downloadFase">
                            <input type="hidden" name="tema" id="downloadTema">
                            <input type="hidden" name="sub_tema" id="downloadSubTema">
                            <input type="hidden" name="alokasi_waktu" id="downloadWaktu">
                            <input type="hidden" name="jumlah_pertemuan" id="downloadPertemuan">
                            <button type="submit" class="gen-action-btn gen-btn-download" id="btnDownload" style="<?= !$existing ? 'display:none' : '' ?>">
                                <i class="bi bi-download"></i> Download DOC
                            </button>
                        </form>
                        <button type="button" class="gen-action-btn" id="btnExtend" onclick="extendResult()" style="<?= !$existing ? 'display:none' : 'display:inline-flex' ?>; background:linear-gradient(135deg,#059669,#047857); color:#fff; box-shadow:0 3px 14px rgba(5,150,105,0.35);">
                            <i class="bi bi-arrows-expand"></i> Perpanjang Hasil
                        </button>
                        <button type="button" class="gen-action-btn" id="btnExtend" onclick="extendResult()" style="display:none; background:linear-gradient(135deg,#059669,#047857); color:#fff; box-shadow:0 3px 14px rgba(5,150,105,0.35);">
                            <i class="bi bi-arrows-expand"></i> Perpanjang Hasil
                        </button>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="gen-preview-box <?= $existing ? 'has-content' : '' ?>" id="previewArea">
                        <?php if ($existing && $existing['konten']): ?>
                            <?php
                            $kontenData = json_decode($existing['konten'], true);
                            if (is_array($kontenData) && isset($kontenData['full_html'])) {
                                echo sanitize_html($kontenData['full_html']);
                            } elseif (is_array($kontenData)) {
                                foreach ($kontenData as $key => $val) {
                                    if (!empty($val)) echo '<div class="section-box">' . sanitize_html($val) . '</div>';
                                }
                            } else {
                                echo sanitize_html($existing['konten']);
                            }
                            ?>
                        <?php else: ?>
                            <div class="gen-empty-state" id="emptyPreview">
                                <div class="gen-empty-icon">
                                    <?php if ($logoBase64): ?>
                                        <img src="<?= $logoBase64 ?>" alt="Logo" style="opacity:0.85;">
                                    <?php else: ?>
                                        <i class="bi bi-robot" style="font-size:2.5rem; color:#059669;"></i>
                                    <?php endif; ?>
                                </div>
                                <h5>Siap Dibuatkan ✨</h5>
                                <p>Isi form di sebelah kiri, pilih Level Detail <b>Super Panjang</b>, lalu klik Generate untuk modul ajar yang jauh lebih lengkap. Makin banyak pertemuan & komponen → makin panjang.</p>
                                <div class="gen-empty-steps">
                                    <div class="gen-empty-step"><div class="gen-empty-step-num">1</div><span>Isi Data</span></div>
                                    <div class="gen-empty-step"><div class="gen-empty-step-num">2</div><span>Level Super</span></div>
                                    <div class="gen-empty-step"><div class="gen-empty-step-num">3</div><span>Generate</span></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const CSRF_TOKEN = '<?= generate_csrf() ?>';
const EDIT_ID = <?= intval($edit_id ?: 0) ?>;

// Auto-set fase based on kelas
document.getElementById('kelasSelect')?.addEventListener('change', function() {
    const faseMap = { '7': 'D', '8': 'E', '9': 'F' };
    document.getElementById('faseInput').value = faseMap[this.value] || '';
});

// Komponen toggle
document.querySelectorAll('.gen-kom-card').forEach(card => {
    card.addEventListener('click', function(e) {
        if (e.target.tagName === 'INPUT') return;
        const cb = this.querySelector('input[type="checkbox"]');
        cb.checked = !cb.checked;
        this.classList.toggle('active', cb.checked);
        updateKomCount();
    });
});

function updateKomCount() {
    document.getElementById('komCount').textContent = document.querySelectorAll('.gen-kom-card.active').length;
}

function toggleAllKomponen(state) {
    document.querySelectorAll('.gen-kom-card').forEach(card => {
        const cb = card.querySelector('input[type="checkbox"]');
        cb.checked = state;
        card.classList.toggle('active', state);
    });
    updateKomCount();
}

// Fill download form with existing data
<?php if ($existing): ?>
(function() {
    var html = <?= json_encode($existing['konten']) ?>;
    var decoded;
    try { decoded = JSON.parse(html); } catch(e) { decoded = null; }
    var content = (decoded && decoded.full_html) ? decoded.full_html : html;
    document.getElementById('downloadHtmlContent').value = content;
    document.getElementById('downloadMapel').value = <?= json_encode($existing['mata_pelajaran']) ?>;
    document.getElementById('downloadKelas').value = '<?= $existing['kelas'] ?>';
    document.getElementById('downloadFase').value = '<?= $existing['fase'] ?>';
    document.getElementById('downloadTema').value = <?= json_encode($existing['tema']) ?>;
    document.getElementById('downloadSubTema').value = <?= json_encode($existing['sub_tema'] ?? '') ?>;
    document.getElementById('downloadWaktu').value = '<?= $existing['alokasi_waktu'] ?>';
    document.getElementById('downloadPertemuan').value = '<?= $existing['jumlah_pertemuan'] ?>';
})();
<?php endif; ?>

function sleep(ms) { return new Promise(function(r) { setTimeout(r, ms); }); }

function setLoading(step, title, sub) {
    const overlay = document.getElementById('loadingOverlay');
    overlay.classList.add('show');
    document.getElementById('loadingText').textContent = title || 'Menyiapkan...';
    if (sub) document.getElementById('loadingSub').textContent = sub;
}

async function callAI(payload) {
    const response = await fetch('<?= base_url('/api/ai.php') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': CSRF_TOKEN
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload)
    });
    const text = await response.text();
    try { return JSON.parse(text); } catch (e) {
        return { success: false, error: 'Respons tidak valid dari server.' };
    }
}

const KOMPONEN_LABEL = {
    profil_pancasila: 'Profil Pelajar Pancasila',
    tujuan_pembelajaran: 'Tujuan Pembelajaran',
    pemahaman_bermakna: 'Pemahaman Bermakna',
    pertanyaan_pemantik: 'Pertanyaan Pemantik',
    kompetensi_dasar: 'Kompetensi Dasar & IPK',
    kegiatan_pembelajaran: 'Kegiatan Pembelajaran',
    asesmen: 'Asesmen',
    lkpd: 'LKPD',
    refleksi: 'Refleksi',
    materi_pembelajaran: 'Materi Pembelajaran',
    media_sarana: 'Media & Sarana',
    target_peserta: 'Target Peserta Didik'
};

// Generate with AI — per komponen, output panjang
async function generateWithAI() {
    const form = document.getElementById('generatorForm');
    const formData = new FormData(form);

    if (!formData.get('mata_pelajaran') || !formData.get('kelas') || !formData.get('tema')) {
        genToast('Mohon lengkapi Mata Pelajaran, Kelas, dan Tema!', 'error');
        return;
    }

    const komponen = [];
    document.querySelectorAll('.gen-kom-card.active input').forEach(cb => komponen.push(cb.value));
    if (komponen.length === 0) { genToast('Pilih minimal satu komponen!', 'error'); return; }

    document.getElementById('btnGenerate').disabled = true;

    const formPayload = {
        id: EDIT_ID || null,
        mata_pelajaran: formData.get('mata_pelajaran'),
        kelas: parseInt(formData.get('kelas')),
        fase: document.getElementById('faseInput').value,
        tema: formData.get('tema'),
        sub_tema: formData.get('sub_tema'),
        alokasi_waktu: parseInt(formData.get('alokasi_waktu')),
        jumlah_pertemuan: parseInt(formData.get('jumlah_pertemuan')),
        kompetensi_dasar: formData.get('kompetensi_dasar'),
        indikator: formData.get('indikator'),
        model_pembelajaran: formData.get('model_pembelajaran'),
        metode_pembelajaran: formData.get('metode_pembelajaran'),
        moda_pembelajaran: formData.get('moda_pembelajaran'),
        lingkungan_belajar: formData.get('lingkungan_belajar'),
        media_sarana: formData.get('media_sarana'),
        target_peserta: formData.get('target_peserta'),
        konteks: formData.get('konteks'),
        detail: formData.get('detail') || 'super',
        komponen: komponen
    };

    const total = komponen.length;
    let allHtml = '';
    let totalChars = 0;
    const errors = [];
    const started = Date.now();
    const detailName = formPayload.detail === 'super' ? 'Super Panjang' : (formPayload.detail === 'lengkap' ? 'Lengkap' : 'Ringkas');

    try {
        for (let i = 0; i < total; i++) {
            const key = komponen[i];
            const label = KOMPONEN_LABEL[key] || key;
            const stepNo = i + 1;
            const elapsed = Math.round((Date.now() - started) / 1000);
            setLoading(
                stepNo,
                '✨ ' + label,
                'Komponen ' + stepNo + '/' + total + ' · ' + elapsed + ' dtk · level ' + detailName + ' · mungkin 1–5 mnt/komponen'
            );

            const res = await callAI({
                action: 'generate_perangkat_pembelajaran',
                mode: 'generate',
                ...formPayload,
                komponen: [key]
            });

            if (res && res.success && res.html) {
                allHtml += res.html + '\n\n';
                if (res.char_count) totalChars += res.char_count;
            } else {
                const msg = (res && res.error) ? res.error : 'Gagal generate ' + label;
                errors.push(label + ': ' + msg);
            }

            if (i < total - 1) await sleep(400);
        }

        if (!allHtml.trim()) {
            genToast('Gagal: ' + (errors[0] || 'tidak ada komponen yang berhasil digenerate'), 'error');
            return;
        }

        setLoading(total + 1, '💾 Menyimpan modul ajar...', 'Menggabungkan ' + total + ' komponen · level ' + detailName);
        const saveRes = await callAI({
            action: 'generate_perangkat_pembelajaran',
            mode: 'save',
            id: EDIT_ID || null,
            ...formPayload,
            komponen: komponen,
            final_html: allHtml
        });

        if (!saveRes || !saveRes.success) {
            genToast('Generate OK tapi gagal simpan: ' + ((saveRes && saveRes.error) || 'server'), 'error');
            // tetap tampilkan preview
        }

        const previewArea = document.getElementById('previewArea');
        previewArea.classList.add('has-content');
        previewArea.innerHTML = allHtml;
        document.getElementById('emptyPreview')?.remove();
        document.getElementById('actionButtons').style.display = 'flex';
        document.getElementById('btnDownload').style.display = 'inline-flex';
        document.getElementById('btnExtend').style.display = 'inline-flex';

        document.getElementById('downloadHtmlContent').value = allHtml;
        document.getElementById('downloadMapel').value = formData.get('mata_pelajaran');
        document.getElementById('downloadKelas').value = formData.get('kelas');
        document.getElementById('downloadFase').value = document.getElementById('faseInput').value;
        document.getElementById('downloadTema').value = formData.get('tema');
        document.getElementById('downloadSubTema').value = formData.get('sub_tema');
        document.getElementById('downloadWaktu').value = formData.get('alokasi_waktu');
        document.getElementById('downloadPertemuan').value = formData.get('jumlah_pertemuan');

        if (saveRes && saveRes.id) {
            window.__lastGenId = saveRes.id;
        }

        document.querySelectorAll('.gen-step').forEach(s => s.classList.add('active'));

        const charLabel = totalChars > 0
            ? (totalChars >= 1000
                ? (Math.round(totalChars / 100) / 10) + 'k karakter'
                : totalChars + ' karakter')
            : '';
        const errNote = errors.length ? ' · ' + errors.length + ' error' : '';
        genToast(
            'Berhasil! ' + total + ' komponen · level ' + detailName + (charLabel ? ' · ' + charLabel : '') + errNote,
            'success'
        );
    } catch (err) {
        genToast('Kesalahan: ' + err.message, 'error');
    } finally {
        document.getElementById('loadingOverlay').classList.remove('show');
        document.getElementById('btnGenerate').disabled = false;
    }
}

// Perpanjang hasil yang sudah ada (tanpa regenerate semua komponen)
async function extendResult() {
    const form = document.getElementById('generatorForm');
    const formData = new FormData(form);
    const previewArea = document.getElementById('previewArea');
    const currentHtml = previewArea ? previewArea.innerHTML : '';
    if (!currentHtml || currentHtml.indexOf('gen-empty-state') !== -1) {
        genToast('Belum ada hasil untuk diperpanjang. Generate dulu!', 'error');
        return;
    }

    document.getElementById('btnGenerate').disabled = true;
    const btn = document.getElementById('btnExtend');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Memperpanjang...'; }

    try {
        setLoading(1, '🚀 Memperpanjang Konten...', 'AI menambah detail ke seluruh modul ajar...');
        const res = await callAI({
            action: 'generate_perangkat_pembelajaran',
            mode: 'generate',
            detail: formData.get('detail') || 'super',
            ...Object.fromEntries([
                ['mata_pelajaran', formData.get('mata_pelajaran')],
                ['kelas', parseInt(formData.get('kelas')) || 7],
                ['fase', document.getElementById('faseInput').value],
                ['tema', formData.get('tema')],
                ['sub_tema', formData.get('sub_tema')],
                ['alokasi_waktu', parseInt(formData.get('alokasi_waktu')) || 2],
                ['jumlah_pertemuan', parseInt(formData.get('jumlah_pertemuan')) || 1],
                ['kompetensi_dasar', formData.get('kompetensi_dasar')],
                ['indikator', formData.get('indikator')],
                ['model_pembelajaran', formData.get('model_pembelajaran')],
                ['metode_pembelajaran', formData.get('metode_pembelajaran')],
                ['moda_pembelajaran', formData.get('moda_pembelajaran')],
                ['lingkungan_belajar', formData.get('lingkungan_belajar')],
                ['media_sarana', formData.get('media_sarana')],
                ['target_peserta', formData.get('target_peserta')],
                ['konteks', formData.get('konteks')],
                ['html_before', currentHtml],
                ['expand_only', 1],
                ['komponen', []]
            ])
        });

        if (res && res.success && res.html) {
            previewArea.innerHTML = res.html;
            previewArea.classList.add('has-content');
            document.getElementById('downloadHtmlContent').value = res.html;
            document.getElementById('btnDownload').style.display = 'inline-flex';
            document.getElementById('btnExtend').style.display = 'inline-flex';

            // simpan jika ada form mapel/tema
            if (formData.get('mata_pelajaran') && formData.get('tema')) {
                const komponen = [];
                document.querySelectorAll('.gen-kom-card.active input').forEach(cb => komponen.push(cb.value));
                await callAI({
                    action: 'generate_perangkat_pembelajaran',
                    mode: 'save',
                    id: EDIT_ID || null,
                    mata_pelajaran: formData.get('mata_pelajaran'),
                    kelas: parseInt(formData.get('kelas')),
                    fase: document.getElementById('faseInput').value,
                    tema: formData.get('tema'),
                    sub_tema: formData.get('sub_tema'),
                    alokasi_waktu: parseInt(formData.get('alokasi_waktu')),
                    jumlah_pertemuan: parseInt(formData.get('jumlah_pertemuan')),
                    kompetensi_dasar: formData.get('kompetensi_dasar'),
                    indikator: formData.get('indikator'),
                    model_pembelajaran: formData.get('model_pembelajaran'),
                    metode_pembelajaran: formData.get('metode_pembelajaran'),
                    moda_pembelajaran: formData.get('moda_pembelajaran'),
                    lingkungan_belajar: formData.get('lingkungan_belajar'),
                    media_sarana: formData.get('media_sarana'),
                    target_peserta: formData.get('target_peserta'),
                    konteks: formData.get('konteks'),
                    komponen: komponen,
                    final_html: res.html
                });
            }
            const chars = res.char_count || 0;
            const charLabel = chars >= 1000 ? (Math.round(chars / 100) / 10) + 'k karakter' : chars + ' karakter';
            genToast('Diperpanjang! Total ' + charLabel, 'success');
        } else {
            genToast('Gagal memperpanjang: ' + ((res && res.error) || 'server'), 'error');
        }
    } catch (err) {
        genToast('Kesalahan: ' + err.message, 'error');
    } finally {
        document.getElementById('loadingOverlay').classList.remove('show');
        document.getElementById('btnGenerate').disabled = false;
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrows-expand"></i> Perpanjang Hasil'; }
    }
}

function genToast(msg, type) {
    const old = document.querySelector('.gen-toast');
    if (old) old.remove();
    const toast = document.createElement('div');
    toast.className = 'gen-toast gen-toast-' + type;
    toast.innerHTML = '<i class="bi bi-' + (type === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill') + '" style="font-size:1.1rem;"></i> <span>' + msg + '</span>';
    document.body.appendChild(toast);
    setTimeout(() => { toast.style.opacity='0'; toast.style.transform='translateY(20px)'; toast.style.transition='all 0.3s ease'; setTimeout(() => toast.remove(), 300); }, 5500);
}

updateKomCount();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
