<?php
$page_title = 'Scan Absensi Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Hari ini
$today = date('Y-m-d');

// Ambil absensi guru hari ini
$absensi_hari = $conn->prepare("SELECT a.*, g.nama_lengkap, g.nip, g.mata_kuliah
    FROM absensi_guru a
    JOIN guru g ON a.guru_id = g.id
    WHERE a.tanggal = ?
    ORDER BY a.created_at DESC");
$absensi_hari->bind_param("s", $today);
$absensi_hari->execute();
$absensi_list = $absensi_hari->get_result()->fetch_all(MYSQLI_ASSOC);
$absensi_hari->close();

// Stats
$total_guru = $conn->query("SELECT COUNT(*) as jml FROM guru WHERE status='aktif'")->fetch_assoc()['jml'];
$sudah_scan = count($absensi_list);
$belum_scan = $total_guru - $sudah_scan;

// Status counts
$status_counts = ['hadir'=>0, 'sakit'=>0, 'izin'=>0, 'alpha'=>0];
foreach ($absensi_list as $a) {
    if (isset($status_counts[$a['status']])) $status_counts[$a['status']]++;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══ SCAN GURU - Teal Theme ═══ */
.sg-page {
    min-height:100vh;
    background:linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 50%, #a7f3d0 100%);
    padding:1.5rem;
    max-width:600px;
    margin:0 auto;
    position:relative;
    overflow:hidden;
}
.sg-page::before, .sg-page::after {
    content:''; position:fixed; border-radius:50%; pointer-events:none; opacity:0.3;
}
.sg-page::before {
    width:300px; height:300px;
    background:radial-gradient(circle, rgba(20,184,166,0.2) 0%, transparent 70%);
    top:-80px; right:-80px;
    animation:sgFloat 15s ease-in-out infinite;
}
.sg-page::after {
    width:250px; height:250px;
    background:radial-gradient(circle, rgba(6,182,212,0.15) 0%, transparent 70%);
    bottom:-50px; left:-50px;
    animation:sgFloat 12s ease-in-out infinite reverse;
}
@keyframes sgFloat { 0%,100%{transform:translate(0,0) scale(1);} 50%{transform:translate(30px,-30px) scale(1.1);} }

/* Header */
.sg-header { text-align:center; margin-bottom:1.5rem; }
.sg-header-icon {
    width:64px; height:64px; border-radius:18px;
    background:linear-gradient(135deg, #0d9488, #14b8a6, #2dd4bf);
    display:inline-flex; align-items:center; justify-content:center;
    font-size:1.8rem; color:#fff;
    box-shadow:0 8px 25px rgba(13,148,136,0.35);
    margin-bottom:0.8rem;
    animation:sgPulse 3s ease-in-out infinite;
}
@keyframes sgPulse { 0%,100%{transform:scale(1);} 50%{transform:scale(1.05);} }
.sg-header h4 { font-weight:900; color:#134e4a; margin-bottom:0.2rem; font-size:1.3rem; }
.sg-header p { color:#0d9488; font-size:0.85rem; margin:0; font-weight:500; }

/* Stats Bar */
.sg-stats {
    display:grid; grid-template-columns:repeat(3,1fr);
    gap:0.6rem; margin-bottom:1.2rem;
}
.sg-stat {
    background:rgba(255,255,255,0.9); backdrop-filter:blur(10px);
    border-radius:14px; padding:0.7rem; text-align:center;
    box-shadow:0 2px 12px rgba(0,0,0,0.04);
    border:1px solid rgba(0,0,0,0.04);
}
.sg-stat-num { font-size:1.3rem; font-weight:900; line-height:1; }
.sg-stat-num.green { color:#059669; }
.sg-stat-num.amber { color:#d97706; }
.sg-stat-num.teal { color:#0d9488; }
.sg-stat-lbl { font-size:0.6rem; color:#64748b; font-weight:700; text-transform:uppercase; margin-top:0.2rem; }

/* Progress */
.sg-progress-card {
    background:rgba(255,255,255,0.9); backdrop-filter:blur(20px);
    border-radius:14px; padding:0.8rem 1rem; margin-bottom:1.2rem;
    box-shadow:0 2px 12px rgba(0,0,0,0.04);
    border:1px solid rgba(0,0,0,0.04);
}
.sg-progress-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem; }
.sg-progress-title { font-weight:700; font-size:0.8rem; color:#134e4a; }
.sg-progress-percent { font-weight:800; font-size:1rem; color:#0d9488; }
.sg-progress-track { height:8px; background:#ccfbf1; border-radius:4px; overflow:hidden; }
.sg-progress-fill {
    height:100%; border-radius:4px;
    background:linear-gradient(90deg, #059669, #10b981, #34d399);
    transition:width 0.8s cubic-bezier(.4,0,.2,1);
}
.sg-progress-info { display:flex; justify-content:space-between; margin-top:0.4rem; font-size:0.68rem; color:#64748b; font-weight:600; }

/* Scanner Card */
.sg-card {
    background:rgba(255,255,255,0.95); backdrop-filter:blur(20px);
    border-radius:16px; padding:1.2rem; margin-bottom:1rem;
    box-shadow:0 4px 20px rgba(0,0,0,0.06);
    border:1px solid rgba(0,0,0,0.05);
    position:relative; overflow:hidden;
}
.sg-card::before {
    content:''; position:absolute; top:0; left:0; right:0; height:3px;
    background:linear-gradient(90deg, #0d9488, #14b8a6, #2dd4bf); z-index:10;
}
.sg-card-title {
    font-weight:700; font-size:0.85rem; color:#134e4a;
    margin-bottom:0.8rem; display:flex; align-items:center; gap:0.4rem;
}
.sg-card-title i { color:#0d9488; }

/* Scanner */
#scanner-reader-guru {
    width:100%; min-height:250px; border-radius:12px; overflow:hidden; background:#134e4a;
}
#scanner-reader-guru video { width:100% !important; height:auto !important; object-fit:cover; border-radius:12px; }
#scanner-reader-guru__scan_region { min-height:250px !important; border-radius:12px; overflow:hidden; }
#scanner-reader-guru__dashboard_section,
#scanner-reader-guru__dashboard_section_csr,
#scanner-reader-guru__dashboard_section_fsr { display:none !important; }
#scanner-reader-guru img[alt="Info icon"] { display:none !important; }

/* Status */
.sg-scan-status {
    text-align:center; padding:0.8rem; font-weight:600; font-size:0.82rem;
    border-radius:10px; margin-bottom:0.8rem;
}

/* Buttons */
.sg-btn {
    flex:1; padding:0.7rem; border-radius:10px; border:none;
    font-weight:700; font-size:0.85rem; cursor:pointer;
    display:flex; align-items:center; justify-content:center; gap:6px;
    transition:all 0.2s;
}
.sg-btn-primary {
    background:linear-gradient(135deg, #0d9488, #14b8a6);
    color:#fff; box-shadow:0 3px 12px rgba(13,148,136,0.3);
}
.sg-btn-primary:hover { transform:translateY(-1px); box-shadow:0 5px 16px rgba(13,148,136,0.4); }
.sg-btn-secondary {
    background:#f8fafc; color:#64748b; border:1.5px solid #e2e8f0;
}
.sg-btn-secondary:hover { background:#f1f5f9; color:#1e293b; }
.sg-controls { display:flex; gap:0.5rem; margin-top:1rem; }

/* Manual Input */
.sg-manual-input .input-group {
    background:#fff; border-radius:12px; overflow:hidden;
    box-shadow:0 2px 8px rgba(0,0,0,0.04);
}
.sg-manual-input .form-control {
    border:none; padding:0.8rem 1rem; font-weight:600; font-size:0.95rem;
}
.sg-manual-input .form-control:focus { box-shadow:none; }
.sg-manual-input .btn { padding:0.8rem 1.5rem; font-weight:700; }

/* Status Selector */
.sg-status-selector {
    display:flex; gap:0.4rem; margin-bottom:0.8rem; flex-wrap:wrap;
}
.sg-status-btn {
    flex:1; min-width:70px; padding:0.5rem; border-radius:10px;
    border:2px solid #e2e8f0; background:#fff;
    font-size:0.72rem; font-weight:700; cursor:pointer;
    transition:all 0.2s; text-align:center;
}
.sg-status-btn.active { border-color:#0d9488; background:rgba(13,148,136,0.1); color:#0d9488; }
.sg-status-btn:hover { border-color:#14b8a6; }

/* Result */
.sg-result {
    margin-top:0.8rem; padding:1rem; border-radius:12px;
    display:none; animation:sgSlide 0.3s ease;
}
@keyframes sgSlide { from{opacity:0;transform:translateY(10px);} to{opacity:1;transform:translateY(0);} }
.sg-result.success { background:linear-gradient(135deg,#f0fdfa,#ccfbf1); border:1px solid #99f6e4; color:#065f46; }
.sg-result.error { background:linear-gradient(135deg,#fef2f2,#fee2e2); border:1px solid #fecaca; color:#991b1b; }
.sg-result-icon { font-size:1.8rem; margin-bottom:0.3rem; }
.sg-result-text { font-weight:700; font-size:0.95rem; }
.sg-result-time { font-size:0.75rem; opacity:0.7; margin-top:0.2rem; }

/* History */
.sg-history {
    background:rgba(255,255,255,0.95); border-radius:14px;
    padding:1rem; box-shadow:0 2px 10px rgba(0,0,0,0.04);
    border:1px solid rgba(0,0,0,0.05);
}
.sg-history-header {
    display:flex; align-items:center; justify-content:space-between; margin-bottom:0.8rem;
}
.sg-history-header h6 { margin:0; font-weight:800; color:#134e4a; font-size:0.9rem; }
.sg-history-count {
    background:rgba(13,148,136,0.1); color:#0d9488;
    padding:0.2rem 0.6rem; border-radius:20px;
    font-size:0.72rem; font-weight:700;
}
.sg-history-list { max-height:350px; overflow-y:auto; }
.sg-history-item {
    display:flex; align-items:center; gap:0.7rem;
    padding:0.6rem 0; border-bottom:1px solid #f0fdfa;
}
.sg-history-item:last-child { border-bottom:none; }
.sg-history-avatar {
    width:36px; height:36px; border-radius:10px;
    display:flex; align-items:center; justify-content:center;
    font-weight:800; font-size:0.8rem; color:#fff; flex-shrink:0;
}
.sg-history-avatar.hadir { background:linear-gradient(135deg, #059669, #10b981); }
.sg-history-avatar.sakit { background:linear-gradient(135deg, #eab308, #facc15); }
.sg-history-avatar.izin { background:linear-gradient(135deg, #f97316, #fb923c); }
.sg-history-avatar.alpha { background:linear-gradient(135deg, #ef4444, #f87171); }
.sg-history-info { flex:1; min-width:0; }
.sg-history-name { font-weight:700; font-size:0.82rem; color:#134e4a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.sg-history-detail { font-size:0.68rem; color:#94a3b8; }
.sg-history-time { font-size:0.72rem; font-weight:700; color:#0d9488; flex-shrink:0; }
.sg-history-empty { text-align:center; padding:2rem; color:#94a3b8; }
.sg-history-empty i { font-size:2rem; margin-bottom:0.5rem; display:block; }

/* Audio */
.sg-beep { display:none; }
</style>

<!-- Audio feedback -->
<audio id="beepSound" class="sg-beep">
    <source src="data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdH+JkI+If3B0gYmRkY2HfXJ3hIySkY6IfnN5iI+SkY6JfnN6iY+SkY6Jf3R7io+SkY6KgHV9i5CStLe3tLGuq6OdmJmam5yampzCvLWopqGZl5eZnJycnZ2dm5qam5ycnZ2dnZ2dnZ2dnZ2dnZ6enp6enp6enp6enp6enp+fn5+fn5+fn5+goKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoA=" type="audio/wav">
</audio>

<div class="sg-page">
    <!-- Header -->
    <div class="sg-header">
        <div class="sg-header-icon"><i class="bi bi-person-badge-fill"></i></div>
        <h4>📱 Scan Absensi Guru</h4>
        <p>Arahkan kamera ke QR Code guru atau ketik NIP manual</p>
    </div>

    <!-- Stats -->
    <div class="sg-stats">
        <div class="sg-stat">
            <div class="sg-stat-num green"><?= (int)$sudah_scan ?></div>
            <div class="sg-stat-lbl">Sudah Scan</div>
        </div>
        <div class="sg-stat">
            <div class="sg-stat-num amber"><?= (int)$belum_scan ?></div>
            <div class="sg-stat-lbl">Belum Scan</div>
        </div>
        <div class="sg-stat">
            <div class="sg-stat-num teal"><?= (int)$total_guru ?></div>
            <div class="sg-stat-lbl">Total Guru</div>
        </div>
    </div>

    <!-- Progress -->
    <?php $persen = $total_guru > 0 ? round(($sudah_scan / $total_guru) * 100) : 0; ?>
    <div class="sg-progress-card">
        <div class="sg-progress-header">
            <div class="sg-progress-title"><i class="bi bi-graph-up me-1"></i> Kehadiran Hari Ini</div>
            <div class="sg-progress-percent"><?= (int)$persen ?>%</div>
        </div>
        <div class="sg-progress-track">
            <div class="sg-progress-fill" style="width:<?= (int)$persen ?>%"></div>
        </div>
        <div class="sg-progress-info">
            <span><i class="bi bi-person-check me-1"></i> <?= (int)$sudah_scan ?> dari <?= (int)$total_guru ?> guru sudah scan</span>
            <span><?= (int)$belum_scan ?> guru belum scan</span>
        </div>
    </div>

    <!-- Scanner -->
    <div class="sg-card">
        <div id="sg-scan-status" class="sg-scan-status" style="background:#f0fdfa; color:#0d9488;">
            Klik tombol di bawah untuk mengaktifkan kamera
        </div>
        <div id="scanner-reader-guru" style="min-height:250px; border-radius:12px; overflow:hidden;"></div>
        <div class="sg-controls">
            <button class="sg-btn sg-btn-primary" id="btn-start-guru" onclick="startGuruScanner()">
                <i class="bi bi-camera"></i> Mulai Scan
            </button>
            <button class="sg-btn sg-btn-secondary" id="btn-stop-guru" onclick="stopGuruScanner()" style="display:none;">
                <i class="bi bi-stop-circle"></i> Stop
            </button>
        </div>
    </div>

    <!-- Manual Input -->
    <div class="sg-card">
        <div class="sg-card-title"><i class="bi bi-keyboard"></i> Input Manual NIP</div>

        <!-- Status Selector -->
        <div class="sg-status-selector">
            <button class="sg-status-btn active" data-status="hadir" onclick="setStatus('hadir', this)">✅ Hadir</button>
            <button class="sg-status-btn" data-status="sakit" onclick="setStatus('sakit', this)">🤒 Sakit</button>
            <button class="sg-status-btn" data-status="izin" onclick="setStatus('izin', this)">📝 Izin</button>
            <button class="sg-status-btn" data-status="alpha" onclick="setStatus('alpha', this)">❌ Alpha</button>
        </div>

        <div class="sg-manual-input">
            <div class="input-group">
                <input type="text" id="input-nip-guru" class="form-control"
                       placeholder="Ketik atau paste NIP guru..." maxlength="30">
                <button class="btn btn-success" onclick="submitGuruManual()">
                    <i class="bi bi-check-lg"></i> Kirim
                </button>
            </div>
        </div>

        <!-- Keterangan -->
        <div style="margin-top:0.6rem;">
            <input type="text" id="input-ket-guru" class="form-control form-control-sm"
                   placeholder="Keterangan (opsional)..." style="border-radius:10px; border:1.5px solid #e2e8f0; font-size:0.8rem;">
        </div>

        <!-- Result -->
        <div class="sg-result" id="sg-result">
            <div class="sg-result-icon" id="sg-result-icon"></div>
            <div class="sg-result-text" id="sg-result-text"></div>
            <div class="sg-result-time" id="sg-result-time"></div>
        </div>
    </div>

    <!-- History -->
    <div class="sg-history">
        <div class="sg-history-header">
            <h6><i class="bi bi-clock-history me-1"></i> Absensi Guru Hari Ini</h6>
            <span class="sg-history-count" id="sg-history-count"><?= (int)$sudah_scan ?></span>
        </div>
        <div class="sg-history-list" id="sg-history-list">
            <?php if (empty($absensi_list)): ?>
                <div class="sg-history-empty">
                    <i class="bi bi-inbox"></i>
                    <div>Belum ada guru yang scan hari ini</div>
                </div>
            <?php else: ?>
                <?php foreach ($absensi_list as $a):
                    $initials = '';
                    $parts = explode(' ', $a['nama_lengkap']);
                    foreach ($parts as $p) { $initials .= mb_strtoupper($p[0]); if (mb_strlen($initials) >= 2) break; }
                ?>
                <div class="sg-history-item">
                    <div class="sg-history-avatar <?= e($a['status']) ?>"><?= e($initials) ?></div>
                    <div class="sg-history-info">
                        <div class="sg-history-name"><?= e($a['nama_lengkap']) ?></div>
                        <div class="sg-history-detail">
                            <?= e($a['nip'] ?? '-') ?>
                            <?php if (!empty($a['mata_kuliah'])): ?> · <?= e($a['mata_kuliah']) ?><?php endif; ?>
                            · <?= ucfirst(e($a['status'])) ?>
                        </div>
                    </div>
                    <div class="sg-history-time"><?= date('H:i', strtotime($a['created_at'])) ?></div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- html5-qrcode library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<script>
// ═══ CSRF ═══
const CSRF_TOKEN = '<?= generate_csrf() ?>';

// ═══ STATE ═══
let html5QrGuru = null;
let isScanningGuru = false;
let currentGuruStatus = 'hadir';
let guruScanCount = <?= json_encode((int)$sudah_scan) ?>;

// ═══ STATUS ═══
function setStatus(status, btn) {
    currentGuruStatus = status;
    document.querySelectorAll('.sg-status-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}

// ═══ SCANNER ═══
async function startGuruScanner() {
    const statusEl = document.getElementById('sg-scan-status');
    const startBtn = document.getElementById('btn-start-guru');
    const stopBtn = document.getElementById('btn-stop-guru');

    try {
        statusEl.textContent = '⏳ Memulai kamera...';
        statusEl.style.background = '#f0fdfa';
        statusEl.style.color = '#0d9488';

        if (html5QrGuru) {
            try { await html5QrGuru.stop(); } catch(e) { console.error(e); }
            html5QrGuru = null;
        }

        document.getElementById('scanner-reader-guru').innerHTML = '';
        html5QrGuru = new Html5Qrcode("scanner-reader-guru");

        const config = {
            fps: 10,
            qrbox: function(viewfinderWidth, viewfinderHeight) {
                let minEdge = Math.min(viewfinderWidth, viewfinderHeight);
                let qrboxSize = Math.floor(minEdge * 0.7);
                return { width: qrboxSize, height: qrboxSize };
            },
            aspectRatio: 1.0,
            disableFlip: false
        };

        await html5QrGuru.start(
            { facingMode: "environment" },
            config,
            onGuruScanSuccess,
            function(err) {}
        );

        isScanningGuru = true;
        statusEl.textContent = '✅ Kamera aktif — Arahkan ke QR Code guru';
        statusEl.style.background = '#f0fdf4';
        statusEl.style.color = '#059669';
        startBtn.style.display = 'none';
        stopBtn.style.display = 'flex';

    } catch (err) {
        console.error('Scanner error:', err);
        statusEl.innerHTML = '❌ Gagal akses kamera';
        statusEl.style.background = '#fef2f2';
        statusEl.style.color = '#dc2626';

        const tips = document.createElement('div');
        tips.style.cssText = 'font-size:0.72rem; color:#6b7280; margin-top:0.5rem; text-align:left;';
        tips.innerHTML = `
            <b>Kemungkinan penyebab:</b>
            <ul style="margin:0.3rem 0; padding-left:1.2rem;">
                <li>Kamera tidak tersedia</li>
                <li>Izin kamera ditolak browser</li>
                <li>Buka di HTTP (butuh HTTPS untuk kamera)</li>
            </ul>
            <i>Gunakan input manual NIP di bawah sebagai alternatif</i>
        `;
        statusEl.appendChild(tips);
    }
}

async function stopGuruScanner() {
    const statusEl = document.getElementById('sg-scan-status');
    const startBtn = document.getElementById('btn-start-guru');
    const stopBtn = document.getElementById('btn-stop-guru');

    if (html5QrGuru && isScanningGuru) {
        try { await html5QrGuru.stop(); } catch(e) { console.error(e); }
        isScanningGuru = false;
    }

    statusEl.textContent = 'Kamera dihentikan. Klik tombol untuk mulai lagi.';
    statusEl.style.background = '#f0fdfa';
    statusEl.style.color = '#0d9488';
    startBtn.style.display = 'flex';
    stopBtn.style.display = 'none';
}

// ═══ SCAN SUCCESS ═══
function onGuruScanSuccess(decodedText) {
    if (window._lastGuruScan === decodedText && Date.now() - (window._lastGuruScanTime || 0) < 3000) return;
    window._lastGuruScan = decodedText;
    window._lastGuruScanTime = Date.now();

    playBeep();

    const statusEl = document.getElementById('sg-scan-status');
    statusEl.textContent = '✅ QR Terdeteksi! Memproses...';

    submitGuruScan(decodedText.trim());
}

// ═══ SUBMIT ═══
async function submitGuruScan(codeOrNip) {
    if (!codeOrNip) return;

    const statusEl = document.getElementById('sg-scan-status');
    statusEl.textContent = '📡 Memproses...';
    statusEl.style.background = '#f0fdfa';
    statusEl.style.color = '#0d9488';

    // Build payload
    const payload = { status: currentGuruStatus };
    if (codeOrNip.startsWith('GURU:')) {
        payload.code = codeOrNip;
    } else {
        // NIP - cari guru berdasarkan NIP
        payload.nip = codeOrNip;
    }

    try {
        const response = await fetch('/siswa/api/absensi_guru_scan.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        });

        const text = await response.text();
        console.log('Guru scan response:', text);

        let result;
        try { result = JSON.parse(text); } catch(e) {
            showGuruResult({ success: false, message: 'Response tidak valid' });
            return;
        }

        showGuruResult(result);

        if (result.success) {
            addGuruHistory(result);
        }

        setTimeout(() => {
            statusEl.textContent = '✅ Arahkan ke QR Code guru';
            statusEl.style.background = '#f0fdf4';
            statusEl.style.color = '#059669';
        }, 1000);

    } catch (err) {
        console.error('Submit error:', err);
        showGuruResult({ success: false, message: '❌ Error koneksi: ' + err.message });
        statusEl.textContent = '✅ Arahkan ke QR Code guru';
    }
}

function submitGuruManual() {
    const nip = document.getElementById('input-nip-guru').value.trim();
    if (!nip) { document.getElementById('input-nip-guru').focus(); return; }
    submitGuruScan(nip);
    document.getElementById('input-nip-guru').value = '';
    document.getElementById('input-nip-guru').focus();
}

// ═══ UI ═══
function showGuruResult(result) {
    const el = document.getElementById('sg-result');
    const icon = document.getElementById('sg-result-icon');
    const text = document.getElementById('sg-result-text');
    const time = document.getElementById('sg-result-time');

    el.className = 'sg-result ' + (result.success ? 'success' : 'error');
    el.style.display = 'block';
    icon.textContent = result.success ? '✅' : '❌';

    if (result.success) {
        text.textContent = `${result.nama} — ${result.action === 'updated' ? 'Diperbarui' : 'Tercatat'} (${result.waktu})`;
    } else {
        text.textContent = result.error || result.message || 'Terjadi kesalahan';
    }

    time.textContent = new Date().toLocaleTimeString('id-ID') + ' WIB';
    setTimeout(() => { el.style.display = 'none'; }, 5000);
}

function addGuruHistory(result) {
    if (!result.success) return;

    const list = document.getElementById('sg-history-list');
    const countEl = document.getElementById('sg-history-count');

    const empty = list.querySelector('.sg-history-empty');
    if (empty) empty.remove();

    const nama = result.nama || '-';
    const nip = result.nip || result.identitas || '-';
    const mapel = result.mata_kuliah || '';
    const waktu = result.waktu || '-';
    const status = result.status || 'hadir';

    const initials = nama.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase();

    const item = document.createElement('div');
    item.className = 'sg-history-item';
    item.style.animation = 'sgSlide 0.3s ease';
    item.innerHTML = `
        <div class="sg-history-avatar ${status}">${initials}</div>
        <div class="sg-history-info">
            <div class="sg-history-name"></div>
            <div class="sg-history-detail"></div>
        </div>
        <div class="sg-history-time">${waktu}</div>
    `;
    item.querySelector('.sg-history-name').textContent = nama;
    item.querySelector('.sg-history-detail').textContent = nip + (mapel ? ' · ' + mapel : '') + ' · ' + status.charAt(0).toUpperCase() + status.slice(1);

    list.insertBefore(item, list.firstChild);
    guruScanCount++;
    countEl.textContent = guruScanCount;
}

function playBeep() {
    try {
        const audio = document.getElementById('beepSound');
        audio.currentTime = 0;
        audio.play().catch(() => {});
    } catch(e) { console.error(e); }
}

// ═══ KEYBOARD ═══
document.getElementById('input-nip-guru').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); submitGuruManual(); }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
