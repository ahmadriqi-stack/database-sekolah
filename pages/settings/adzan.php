<?php
$page_title = 'Pengaturan Adhan';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/prayer_times.php';

$message = '';

// Ambil pengaturan adzan dari database
$settings = $conn->query("SELECT * FROM adzan_settings LIMIT 1")->fetch_assoc();

// Buat tabel jika belum ada (hanya jika tabel belum ditemukan)
if (!$settings && $conn->errno === 1146) {
    $conn->query("CREATE TABLE IF NOT EXISTS adzan_settings (
        id INT PRIMARY KEY AUTO_INCREMENT,
        latitude DECIMAL(10,6) DEFAULT -7.35,
        longitude DECIMAL(10,6) DEFAULT 112.75,
        timezone INT DEFAULT 7,
        auto_play TINYINT DEFAULT 1,
        volume INT DEFAULT 80,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $conn->query("INSERT INTO adzan_settings (latitude, longitude, timezone) VALUES (-7.35, 112.75, 7)");
    $settings = $conn->query("SELECT * FROM adzan_settings LIMIT 1")->fetch_assoc();
}

// Simpan pengaturan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $lat = floatval($_POST['latitude'] ?? -7.35);
    $lng = floatval($_POST['longitude'] ?? 112.75);
    $tz = intval($_POST['timezone'] ?? 7);
    $auto = isset($_POST['auto_play']) ? 1 : 0;
    $vol = intval($_POST['volume'] ?? 80);

    $stmt = $conn->prepare("UPDATE adzan_settings SET latitude=?, longitude=?, timezone=?, auto_play=?, volume=? WHERE id=?");
    $stmt->bind_param("dddiii", $lat, $lng, $tz, $auto, $vol, $settings['id']);
    if ($stmt->execute()) {
        $message = 'Pengaturan berhasil disimpan!';
        $settings['latitude'] = $lat;
        $settings['longitude'] = $lng;
        $settings['timezone'] = $tz;
        $settings['auto_play'] = $auto;
        $settings['volume'] = $vol;
    } else {
        error_log("Gagal update pengaturan adzan: " . $conn->error);
    }
    $stmt->close();
}

// Hitung waktu sholat
$pt = new PrayerTimes($settings['latitude'], $settings['longitude'], $settings['timezone']);
$times = $pt->getTimes();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.adzan-test-btn { transition: all 0.3s; }
.adzan-test-btn:hover { transform: scale(1.05); }
.time-card {
    background: linear-gradient(135deg, #f8fafc, #f1f5f9);
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 15px;
    text-align: center;
    transition: all 0.3s;
}
.time-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
}
.time-card .time-value {
    font-size: 1.8rem;
    font-weight: 700;
    font-family: 'Courier New', monospace;
    color: #1e293b;
}
.time-card .time-label {
    font-size: 0.85rem;
    color: #64748b;
    margin-top: 5px;
}
.time-card .time-icon {
    font-size: 1.5rem;
    margin-bottom: 8px;
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Pengaturan Adhan</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-mosque-fill me-2"></i>Pengaturan Adhan 5 Waktu</h4>
</div>

<?php if ($message): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle me-1"></i> <?= e($message) ?></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Pengaturan -->
    <div class="col-lg-5">
        <div class="card" style="border-radius: 12px;">
            <div class="card-header fw-bold" style="background: linear-gradient(135deg, #f5f3ff, #fff);">
                <i class="bi bi-gear-fill me-2"></i>Pengaturan Lokasi & Waktu
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Latitude (Lintang)</label>
                        <input type="number" step="any" name="latitude" class="form-control" value="<?= e($settings['latitude']) ?>" required>
                        <small class="text-muted">Contoh: -7.35 (Surabaya)</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Longitude (Bujur)</label>
                        <input type="number" step="any" name="longitude" class="form-control" value="<?= e($settings['longitude']) ?>" required>
                        <small class="text-muted">Contoh: 112.75 (Surabaya)</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Timezone (UTC+)</label>
                        <select name="timezone" class="form-select">
                            <option value="7" <?= $settings['timezone']==7?'selected':'' ?>>WIB (UTC+7)</option>
                            <option value="8" <?= $settings['timezone']==8?'selected':'' ?>>WITA (UTC+8)</option>
                            <option value="9" <?= $settings['timezone']==9?'selected':'' ?>>WIT (UTC+9)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Volume Adhan</label>
                        <input type="range" name="volume" class="form-range" min="0" max="100" value="<?= $settings['volume'] ?>" id="volumeRange"
                               data-oninput="1" data-fn="updateAdzanVolumeLabel" data-arg-this="1">
                        <div class="text-center"><span id="volumeValue" class="fw-bold"><?= $settings['volume'] ?>%</span></div>
                    </div>
                    <div class="mb-3 form-check form-switch">
                        <input type="checkbox" name="auto_play" class="form-check-input" id="autoPlay" <?= $settings['auto_play']?'checked':'' ?>>
                        <label class="form-check-label fw-semibold" for="autoPlay">Putar Adhan otomatis</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-check-lg me-1"></i> Simpan Pengaturan
                    </button>
                </form>

                <hr>

                <!-- Lokasi Populer -->
                <div class="small">
                    <strong>Lokasi Populer:</strong>
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(-7.2575,112.7521,7)">Surabaya</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(-6.2088,106.8456,7)">Jakarta</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(-7.7956,110.3695,7)">Yogyakarta</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(-6.9175,107.6191,7)">Bandung</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(-8.6705,115.2126,8)">Bali</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="setLocation(5.5483,95.3238,7)">Aceh</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Waktu Sholat Hari Ini -->
    <div class="col-lg-7">
        <div class="card" style="border-radius: 12px;">
            <div class="card-header fw-bold" style="background: linear-gradient(135deg, #f0fdf4, #fff);">
                <i class="bi bi-calendar-day-fill me-2"></i>Waktu Sholat Hari Ini — <?= date('d M Y') ?>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #6366f1;"><i class="bi bi-moon-stars-fill"></i></div>
                            <div class="time-value" style="color: #6366f1;"><?= $times['imsak'] ?></div>
                            <div class="time-label">Imsak</div>
                        </div>
                    </div>
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #8b5cf6;"><i class="bi bi-stars"></i></div>
                            <div class="time-value" style="color: #8b5cf6;"><?= $times['subuh'] ?></div>
                            <div class="time-label">Subuh</div>
                        </div>
                    </div>
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #f59e0b;"><i class="bi bi-sunrise-fill"></i></div>
                            <div class="time-value" style="color: #f59e0b;"><?= $times['terbit'] ?></div>
                            <div class="time-label">Terbit</div>
                        </div>
                    </div>
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #ef4444;"><i class="bi bi-sun-fill"></i></div>
                            <div class="time-value" style="color: #ef4444;"><?= $times['dzuhur'] ?></div>
                            <div class="time-label">Dzuhur</div>
                        </div>
                    </div>
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #f97316;"><i class="bi bi-sun-half"></i></div>
                            <div class="time-value" style="color: #f97316;"><?= $times['ashar'] ?></div>
                            <div class="time-label">Ashar</div>
                        </div>
                    </div>
                    <div class="col-4 col-md-4">
                        <div class="time-card">
                            <div class="time-icon" style="color: #dc2626;"><i class="bi bi-sunset-fill"></i></div>
                            <div class="time-value" style="color: #dc2626;"><?= $times['maghrib'] ?></div>
                            <div class="time-label">Maghrib</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="time-card" style="background: linear-gradient(135deg, #1e1b4b, #312e81); color: #fff;">
                            <div class="time-icon"><i class="bi bi-moon-fill"></i></div>
                            <div class="time-value" style="color: #fff;"><?= $times['isya'] ?></div>
                            <div class="time-label" style="color: #a5b4fc;">Isya</div>
                        </div>
                    </div>
                </div>

                <hr>

                <!-- Test Adhan -->
                <div class="text-center">
                    <p class="text-muted small mb-2">Klik untuk mendengarkan suara adhan:</p>
                    <button class="btn btn-lg btn-primary adzan-test-btn" onclick="testAdhan()" style="border-radius: 50px; padding: 12px 40px;">
                        <i class="bi bi-volume-up-fill me-2"></i>Test Suara Adhan
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Test Adhan Modal -->
<div class="modal fade" id="testAdzanModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 20px; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,0.3);">
            <div class="modal-body text-center p-5" style="background: linear-gradient(135deg, #1e1b4b, #312e81, #4338ca); color: #fff;">
                <div style="font-size: 4rem; margin-bottom: 10px; animation: iconPulse 1.5s ease-in-out infinite;">
                    <i class="bi bi-mosque-fill"></i>
                </div>
                <h3 style="font-family: 'Georgia', serif;">أَللَّهُ أَكْبَرُ</h3>
                <h4 style="color: #c4b5fd;">Test Suara Adhan</h4>
                <hr style="border-color: rgba(255,255,255,0.3); margin: 15px auto; width: 60%;">
                <button class="btn btn-lg px-4" style="background: rgba(255,255,255,0.15); color: #fff; border: 1px solid rgba(255,255,255,0.3); border-radius: 12px;" onclick="stopTestAdzan()">
                    <i class="bi bi-stop-circle-fill me-2"></i>Stop
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let testAudioCtx = null;
let testPlaying = false;

function playTestTone(freq, dur, start, vol = 0.35) {
    if (!testAudioCtx) return;
    const osc = testAudioCtx.createOscillator();
    const gain = testAudioCtx.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(0, start);
    gain.gain.linearRampToValueAtTime(vol, start + 0.1);
    gain.gain.setValueAtTime(vol, start + dur - 0.3);
    gain.gain.linearRampToValueAtTime(0, start + dur);
    osc.connect(gain);
    gain.connect(testAudioCtx.destination);
    osc.start(start);
    osc.stop(start + dur);
}

function testAdhan() {
    testAudioCtx = new (window.AudioContext || window.webkitAudioContext)();
    if (testAudioCtx.state === 'suspended') testAudioCtx.resume();
    testPlaying = true;
    const t = testAudioCtx.currentTime;

    playTestTone(440, 2.0, t);
    playTestTone(523, 2.0, t + 2.2);
    playTestTone(440, 2.0, t + 4.6);
    playTestTone(523, 2.0, t + 6.8);
    playTestTone(494, 2.0, t + 9.2);
    playTestTone(587, 2.0, t + 11.4);
    playTestTone(494, 2.0, t + 13.8);
    playTestTone(587, 2.0, t + 16.0);
    playTestTone(523, 1.5, t + 18.4);
    playTestTone(587, 1.5, t + 20.1);
    playTestTone(659, 1.5, t + 21.8);
    playTestTone(523, 2.0, t + 23.5);
    playTestTone(440, 2.5, t + 26);
    playTestTone(494, 2.5, t + 28.7);

    const modal = new bootstrap.Modal(document.getElementById('testAdzanModal'));
    modal.show();
}

function stopTestAdzan() {
    testPlaying = false;
    if (testAudioCtx) { testAudioCtx.close(); testAudioCtx = null; }
    bootstrap.Modal.getInstance(document.getElementById('testAdzanModal'))?.hide();
}

function setLocation(lat, lng, tz) {
    document.querySelector('input[name="latitude"]').value = lat;
    document.querySelector('input[name="longitude"]').value = lng;
    document.querySelector('select[name="timezone"]').value = tz;
}

function updateAdzanVolumeLabel(input) {
    var el = document.getElementById('volumeValue');
    if (el && input) el.textContent = input.value + '%';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
