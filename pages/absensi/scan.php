<?php
$page_title = 'Scan Absensi';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/header.php';

// Get list of kelas for filter
$kelasList = $conn->query("SELECT DISTINCT nama_kelas FROM rombel ORDER BY nama_kelas")->fetch_all(MYSQLI_ASSOC);
?>

<style>
/* ═══ SCAN ABSENSI - Purple Theme ═══ */
.scan-page {
    min-height:100vh;
    background:linear-gradient(135deg, #faf5ff 0%, #f3e8ff 50%, #ede9fe 100%);
    padding:1.5rem;
    max-width:600px;
    margin:0 auto;
    position:relative;
    overflow:hidden;
}

/* Animated background orbs */
.scan-page::before,
.scan-page::after {
    content:'';
    position:fixed;
    border-radius:50%;
    pointer-events:none;
    opacity:0.3;
}
.scan-page::before {
    width:300px; height:300px;
    background:radial-gradient(circle, rgba(168,85,247,0.2) 0%, transparent 70%);
    top:-80px; right:-80px;
    animation:floatOrb 15s ease-in-out infinite;
}
.scan-page::after {
    width:250px; height:250px;
    background:radial-gradient(circle, rgba(139,92,246,0.15) 0%, transparent 70%);
    bottom:-50px; left:-50px;
    animation:floatOrb 12s ease-in-out infinite reverse;
}
@keyframes floatOrb {
    0%,100%{transform:translate(0,0) scale(1);}
    50%{transform:translate(30px,-30px) scale(1.1);}
}

/* Header */
.scan-header {
    text-align:center;
    margin-bottom:1.5rem;
}
.scan-header h4 {
    font-weight:900;
    color:#1e293b;
    margin-bottom:0.2rem;
    font-size:1.3rem;
}
.scan-header p {
    color:#64748b;
    font-size:0.85rem;
    margin:0;
}

/* Scanner Area */
.scanner-container {
    background:#fff;
    border-radius:20px;
    padding:1.5rem;
    margin-bottom:1.5rem;
    box-shadow:0 4px 20px rgba(0,0,0,0.06);
    border:1px solid rgba(0,0,0,0.05);
    position:relative;
    overflow:hidden;
}
.scanner-container::before {
    content:'';
    position:absolute;
    top:0; left:0; right:0;
    height:4px;
    background:linear-gradient(90deg, #8b5cf6, #a78bfa, #8b5cf6);
    z-index:10;
}

/* Html5Qrcode styles */
#scanner-reader {
    width:100%;
    min-height:250px;
    border-radius:12px;
    overflow:hidden;
    background:#1e1b4b;
}
#scanner-reader video {
    width:100% !important;
    height:auto !important;
    object-fit:cover;
    border-radius:12px;
}
#scanner-reader__scan_region {
    min-height:250px !important;
    border-radius:12px;
    overflow:hidden;
}
#scanner-reader__dashboard_section,
#scanner-reader__dashboard_section_csr,
#scanner-reader__dashboard_section_fsr {
    display:none !important;
}
#scanner-reader img[alt="Info icon"] {
    display:none !important;
}

/* Scanner controls */
.scan-controls {
    display:flex;
    gap:0.5rem;
    margin-top:1rem;
}
.scan-btn {
    flex:1;
    padding:0.7rem;
    border-radius:10px;
    border:none;
    font-weight:700;
    font-size:0.85rem;
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    transition:all 0.2s;
}
.scan-btn-primary {
    background:linear-gradient(135deg, #8b5cf6, #a78bfa);
    color:#fff;
    box-shadow:0 3px 12px rgba(139,92,246,0.3);
}
.scan-btn-primary:hover {
    transform:translateY(-1px);
    box-shadow:0 5px 16px rgba(139,92,246,0.4);
}
.scan-btn-secondary {
    background:#f8fafc;
    color:#64748b;
    border:1px solid #e2e8f0;
}
.scan-btn-secondary:hover {
    background:#f1f5f9;
    color:#1e293b;
}

/* Scan Type Selector */
.scan-type-selector {
    display:flex;
    gap:0.5rem;
    margin-bottom:1rem;
}
.scan-type-btn {
    flex:1;
    padding:0.6rem;
    border-radius:10px;
    border:2px solid #e2e8f0;
    background:#fff;
    font-size:0.75rem;
    font-weight:700;
    cursor:pointer;
    transition:all 0.2s;
    text-align:center;
}
.scan-type-btn.active {
    border-color:#8b5cf6;
    background:rgba(139,92,246,0.1);
    color:#7c3aed;
}
.scan-type-btn:hover {
    border-color:#a78bfa;
}

/* Manual Input */
.manual-input {
    margin-bottom:1rem;
}
.manual-input .input-group {
    background:#fff;
    border-radius:12px;
    overflow:hidden;
    box-shadow:0 2px 8px rgba(0,0,0,0.04);
}
.manual-input .form-control {
    border:none;
    padding:0.8rem 1rem;
    font-weight:600;
    font-size:1rem;
}
.manual-input .form-control:focus {
    box-shadow:none;
}
.manual-input .btn {
    padding:0.8rem 1.5rem;
    font-weight:700;
}

/* Result */
.scan-result {
    margin-top:1rem;
    padding:1rem;
    border-radius:12px;
    display:none;
    animation:slideUp 0.3s ease;
}
@keyframes slideUp {
    from { opacity:0; transform:translateY(10px); }
    to { opacity:1; transform:translateY(0); }
}
.scan-result.success {
    background:linear-gradient(135deg, #f5f3ff, #ede9fe);
    border:1px solid #c4b5fd;
    color:#5b21b6;
}
.scan-result.error {
    background:linear-gradient(135deg, #fef2f2, #fee2e2);
    border:1px solid #fecaca;
    color:#991b1b;
}
.scan-result-icon {
    font-size:2rem;
    margin-bottom:0.5rem;
}
.scan-result-text {
    font-weight:700;
    font-size:1rem;
}
.scan-result-time {
    font-size:0.8rem;
    opacity:0.7;
    margin-top:0.3rem;
}

/* History Log */
.scan-history {
    background:#fff;
    border-radius:16px;
    padding:1rem;
    box-shadow:0 2px 10px rgba(0,0,0,0.04);
    border:1px solid rgba(0,0,0,0.05);
}
.scan-history-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:0.8rem;
}
.scan-history-header h6 {
    margin:0;
    font-weight:800;
    color:#1e293b;
    font-size:0.9rem;
}
.scan-history-count {
    background:rgba(139,92,246,0.1);
    color:#7c3aed;
    padding:0.2rem 0.6rem;
    border-radius:20px;
    font-size:0.75rem;
    font-weight:700;
}
.scan-history-list {
    max-height:300px;
    overflow-y:auto;
}
.scan-history-item {
    display:flex;
    align-items:center;
    gap:0.7rem;
    padding:0.6rem 0;
    border-bottom:1px solid #f1f5f9;
}
.scan-history-item:last-child {
    border-bottom:none;
}
.scan-history-avatar {
    width:36px;
    height:36px;
    border-radius:10px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:800;
    font-size:0.8rem;
    color:#fff;
    flex-shrink:0;
}
.scan-history-avatar.hadir { background:linear-gradient(135deg, #8b5cf6, #a78bfa); }
.scan-history-avatar.terlambat { background:linear-gradient(135deg, #f59e0b, #fbbf24); }
.scan-history-info {
    flex:1;
    min-width:0;
}
.scan-history-name {
    font-weight:700;
    font-size:0.85rem;
    color:#1e293b;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}
.scan-history-detail {
    font-size:0.7rem;
    color:#94a3b8;
}
.scan-history-time {
    font-size:0.75rem;
    font-weight:700;
    color:#64748b;
    flex-shrink:0;
}

/* Empty state */
.scan-history-empty {
    text-align:center;
    padding:2rem;
    color:#94a3b8;
}
.scan-history-empty i {
    font-size:2rem;
    margin-bottom:0.5rem;
    display:block;
}

/* Sound feedback */
.beep { display:none; }
</style>

<!-- Audio feedback -->
<audio id="beepSound" class="beep">
    <source src="data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdH+JkI+If3B0gYmRkY2HfXJ3hIySkY6IfnN5iI6SkY6JfnN6iY+SkY6Jf3R7io+SkY6KgHV9i5CStLe3tLGuq6OdmJmam5yampzCvLWopqGZl5eZnJycnZ2dm5qam5ycnZ2dnZ2dnZ2dnZ2dnZ6enp6enp6enp6enp6enp+fn5+fn5+fn5+goKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoA=" type="audio/wav">
</audio>

<div class="scan-page">
    <!-- Header -->
    <div class="scan-header">
        <h4>📱 Scan Absensi QR Code</h4>
        <p>Arahkan kamera ke QR Code siswa atau ketik NISN manual</p>
    </div>

    <!-- Scan Type -->
    <div class="scan-type-selector">
        <button class="scan-type-btn active" data-type="guru_piket" onclick="setScanType('guru_piket', this)">
            🏫 Guru Piket
        </button>
        <button class="scan-type-btn" data-type="wali_kelas" onclick="setScanType('wali_kelas', this)">
            👨‍🏫 Wali Kelas
        </button>
    </div>

    <!-- Scanner -->
    <div class="scanner-container">
        <!-- Status text -->
        <div id="scan-status" style="text-align:center; padding:1rem; font-weight:600; color:#6b7280;">
            Klik tombol di bawah untuk mengaktifkan kamera
        </div>

        <!-- Scanner container - Html5Qrcode render di sini -->
        <div id="scanner-reader" style="min-height:250px; border-radius:12px; overflow:hidden;"></div>

        <!-- Scanner Controls -->
        <div class="scan-controls">
            <button class="scan-btn scan-btn-primary" id="btn-start-scan" onclick="startScanner()">
                <i class="bi bi-camera"></i> Mulai Scan
            </button>
            <button class="scan-btn scan-btn-secondary" id="btn-stop-scan" onclick="stopScanner()" style="display:none;">
                <i class="bi bi-stop-circle"></i> Stop
            </button>
        </div>
    </div>

    <!-- Manual Input -->
    <div class="scanner-container">
        <div style="font-weight:700; font-size:0.85rem; color:#475569; margin-bottom:0.8rem;">
            <i class="bi bi-keyboard me-1"></i> Input Manual NISN
        </div>
        <div class="manual-input">
            <div class="input-group">
                <input type="text" id="input-nisn" class="form-control"
                       placeholder="Ketik atau paste NISN siswa..." maxlength="20">
                <button class="btn btn-primary" onclick="submitManual()">
                    <i class="bi bi-check-lg"></i> Kirim
                </button>
            </div>
        </div>

        <!-- Result -->
        <div class="scan-result" id="scan-result">
            <div class="scan-result-icon" id="result-icon"></div>
            <div class="scan-result-text" id="result-text"></div>
            <div class="scan-result-time" id="result-time"></div>
        </div>
    </div>

    <!-- History -->
    <div class="scan-history">
        <div class="scan-history-header">
            <h6><i class="bi bi-clock-history me-1"></i> Absensi Hari Ini</h6>
            <span class="scan-history-count" id="history-count">0</span>
        </div>
        <div class="scan-history-list" id="history-list">
            <div class="scan-history-empty">
                <i class="bi bi-inbox"></i>
                <div>Belum ada absensi hari ini</div>
            </div>
        </div>
    </div>
</div>

<!-- html5-qrcode library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<script>
// ═══ CSRF TOKEN ═══
const CSRF_TOKEN = '<?= generate_csrf() ?>';

// ═══ STATE ═══
let html5QrCode = null;
let isScanning = false;
let currentScanType = 'guru_piket';
let scanHistory = [];

// ═══ SCAN TYPE ═══
function setScanType(type, btn) {
    currentScanType = type;
    document.querySelectorAll('.scan-type-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}

// ═══ SCANNER ═══
async function startScanner() {
    const statusEl = document.getElementById('scan-status');
    const startBtn = document.getElementById('btn-start-scan');
    const stopBtn = document.getElementById('btn-stop-scan');

    try {
        statusEl.textContent = '⏳ Memulai kamera...';
        statusEl.style.color = '#7c3aed';

        // Destroy existing instance if any
        if (html5QrCode) {
            try { await html5QrCode.stop(); } catch(e) { console.error(e); }
            html5QrCode = null;
        }

        // Clear the container
        document.getElementById('scanner-reader').innerHTML = '';

        // Create new instance
        html5QrCode = new Html5Qrcode("scanner-reader");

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

        await html5QrCode.start(
            { facingMode: "environment" },
            config,
            onScanSuccess,
            onScanError
        );

        isScanning = true;
        statusEl.textContent = '✅ Kamera aktif - Arahkan ke QR Code';
        statusEl.style.color = '#059669';
        startBtn.style.display = 'none';
        stopBtn.style.display = 'flex';

    } catch (err) {
        console.error('Scanner error:', err);
        statusEl.innerHTML = '❌ Gagal akses kamera';
        statusEl.style.color = '#dc2626';

        // Tampilkan tips
        const tips = document.createElement('div');
        tips.style.cssText = 'font-size:0.75rem; color:#6b7280; margin-top:0.5rem; text-align:left;';
        tips.innerHTML = `
            <b>Kemungkinan penyebab:</b>
            <ul style="margin:0.3rem 0; padding-left:1.2rem;">
                <li>Kamera tidak tersedia</li>
                <li>Izin kamera ditolak browser</li>
                <li>Buka di HTTP (butuh HTTPS untuk kamera)</li>
            </ul>
            <i>Gunakan input manual NISN di bawah sebagai alternatif</i>
        `;
        statusEl.appendChild(tips);
    }
}

async function stopScanner() {
    const statusEl = document.getElementById('scan-status');
    const startBtn = document.getElementById('btn-start-scan');
    const stopBtn = document.getElementById('btn-stop-scan');

    if (html5QrCode && isScanning) {
        try {
            await html5QrCode.stop();
        } catch(e) { console.error(e); }
        isScanning = false;
    }

    statusEl.textContent = 'Kamera dihentikan. Klik tombol untuk mulai lagi.';
    statusEl.style.color = '#6b7280';
    startBtn.style.display = 'flex';
    stopBtn.style.display = 'none';
}

// ═══ SCAN SUCCESS ═══
function onScanSuccess(decodedText) {
    // Prevent rapid-fire scanning (3 second cooldown)
    if (window._lastScan === decodedText && Date.now() - (window._lastScanTime || 0) < 3000) {
        return;
    }
    window._lastScan = decodedText;
    window._lastScanTime = Date.now();

    console.log('QR Scanned:', decodedText);

    // Play feedback sound
    playBeep();

    // Show scan feedback
    const statusEl = document.getElementById('scan-status');
    statusEl.textContent = '✅ QR Terdeteksi! Memproses...';

    // Kirim ke API
    submitScan(decodedText.trim());
}

function onScanError(error) {
    // Silent - continuous scanning
}

// ═══ SUBMIT ═══
async function submitScan(codeOrNisn) {
    if (!codeOrNisn) return;

    const statusEl = document.getElementById('scan-status');
    statusEl.textContent = '📡 Memproses...';

    // Build payload berdasarkan format
    const payload = {};
    if (codeOrNisn.startsWith('SISWA:') || codeOrNisn.startsWith('GURU:')) {
        payload.code = codeOrNisn;
    } else {
        // Anggap sebagai NISN
        payload.nisn = codeOrNisn;
    }

    try {
        const response = await fetch('/siswa/api/absensi_scan.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        });

        const text = await response.text();
        console.log('API response:', text);

        if (!text) {
            showResult({ success: false, message: 'Response kosong dari server' });
            return;
        }

        let result;
        try {
            result = JSON.parse(text);
        } catch(e) {
            showResult({ success: false, message: 'Response bukan JSON: ' + text.substring(0, 100) });
            return;
        }

        showResult(result);

        if (result.success) {
            addHistory(result);
        }

        // Reset status
        setTimeout(() => {
            statusEl.textContent = '✅ Arahkan ke QR Code siswa';
        }, 1000);

    } catch (err) {
        console.error('Submit error:', err);
        showResult({ success: false, message: '❌ Error koneksi: ' + err.message });
        statusEl.textContent = '✅ Arahkan ke QR Code siswa';
    }
}

function submitManual() {
    const nisn = document.getElementById('input-nisn').value.trim();
    if (!nisn) {
        document.getElementById('input-nisn').focus();
        return;
    }
    submitScan(nisn);
    document.getElementById('input-nisn').value = '';
    document.getElementById('input-nisn').focus();
}

// ═══ UI ═══
function showResult(result) {
    const el = document.getElementById('scan-result');
    const icon = document.getElementById('result-icon');
    const text = document.getElementById('result-text');
    const time = document.getElementById('result-time');

    el.className = 'scan-result ' + (result.success ? 'success' : 'error');
    el.style.display = 'block';

    icon.textContent = result.success ? '✅' : '❌';

    // API returns 'error' for failure, 'nama' for success
    if (result.success) {
        const kelas = result.kelas ? ` (${result.kelas})` : '';
        text.textContent = `${result.nama}${kelas} - ${result.action === 'updated' ? 'Perbarui' : 'Hadir'} (${result.waktu})`;
    } else {
        text.textContent = result.error || result.message || 'Terjadi kesalahan';
    }

    time.textContent = new Date().toLocaleTimeString('id-ID') + ' WIB';

    // Auto-hide after 5s
    setTimeout(() => { el.style.display = 'none'; }, 5000);
}

function addHistory(result) {
    if (!result.success) return;

    const list = document.getElementById('history-list');
    const countEl = document.getElementById('history-count');

    // Remove empty state
    const empty = list.querySelector('.scan-history-empty');
    if (empty) empty.remove();

    // API returns: { nama, identitas, kelas, waktu, action, type }
    const nama = result.nama || result.siswa?.nama_lengkap || '-';
    const identitas = result.identitas || result.siswa?.nisn || '-';
    const kelas = result.kelas || '-';
    const waktu = result.waktu || '-';
    const action = result.action === 'updated' ? 'Perbarui' : 'Baru';
    const isSiswa = result.type === 'SISWA';

    const item = document.createElement('div');
    item.className = 'scan-history-item';
    item.style.animation = 'slideUp 0.3s ease';
    item.innerHTML = `
        <div class="scan-history-avatar hadir">${nama.charAt(0).toUpperCase()}</div>
        <div class="scan-history-info">
            <div class="scan-history-name"></div>
            <div class="scan-history-detail"></div>
        </div>
        <div class="scan-history-time">${waktu}</div>
    `;
    item.querySelector('.scan-history-name').textContent = nama;
    item.querySelector('.scan-history-detail').textContent = (isSiswa ? kelas : 'Guru') + ' • ' + identitas + ' • ' + action;

    list.insertBefore(item, list.firstChild);

    scanHistory.unshift(result);
    countEl.textContent = scanHistory.length;
}

function playBeep() {
    try {
        const audio = document.getElementById('beepSound');
        audio.currentTime = 0;
        audio.play().catch(() => {});
    } catch(e) { console.error(e); }
}

// ═══ KEYBOARD SHORTCUT ═══
document.getElementById('input-nisn').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        submitManual();
    }
});

// ═══ LOAD TODAY'S DATA ═══
async function loadTodayAbsensi() {
    try {
        const response = await fetch('/siswa/api/absensi.php?action=today', {
            credentials: 'same-origin'
        });
        const text = await response.text();
        if (!text) return;
        const data = JSON.parse(text);
        if (data.success && data.absensi) {
            data.absensi.forEach(a => {
                // Format sesuai API absensi_scan.php
                const result = {
                    success: true,
                    type: 'SISWA',
                    nama: a.nama_lengkap,
                    identitas: a.nisn,
                    kelas: a.nama_kelas,
                    waktu: a.jam_masuk || '-',
                    action: 'loaded'
                };
                addHistory(result);
            });
        }
    } catch(e) {
        console.log('Load history error:', e);
    }
}

// Load on page ready
document.addEventListener('DOMContentLoaded', loadTodayAbsensi);
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
