<?php
$page_title = 'Pengaturan AI Provider';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Auto-create settings table (hanya jika belum ada)
$chk = $conn->query("SHOW TABLES LIKE 'settings'");
if ($chk->num_rows === 0) {
    $conn->query("CREATE TABLE settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

$message = '';
$messageType = '';

function testProvider($provider, $apiKey) {
    switch ($provider) {
        case 'gemini':
            $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-latest');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                ...get_curl_ssl_options(),
                CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $apiKey],
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) return ['success' => false, 'message' => '❌ Kesalahan: ' . $err];
            if ($httpCode === 200) return ['success' => true, 'message' => '✅ Gemini API terhubung! Key valid.'];
            if ($httpCode === 400) return ['success' => false, 'message' => '⚠️ API Key tidak valid.'];
            if ($httpCode === 403) return ['success' => false, 'message' => '🚫 Akses ditolak. Pastikan Generative Language API sudah diaktifkan di Google Cloud Console.'];
            return ['success' => false, 'message' => '❌ HTTP ' . $httpCode];
        case 'groq':
            $ch = curl_init('https://api.groq.com/openai/v1/models');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                ...get_curl_ssl_options(),
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) return ['success' => false, 'message' => '❌ Kesalahan: ' . $err];
            if ($httpCode === 200) return ['success' => true, 'message' => '✅ Groq API terhubung! Key valid.'];
            if ($httpCode === 401) return ['success' => false, 'message' => '⚠️ API Key tidak valid.'];
            return ['success' => false, 'message' => '❌ HTTP ' . $httpCode];
        case 'openai':
            $ch = curl_init('https://api.openai.com/v1/models');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                ...get_curl_ssl_options(),
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) return ['success' => false, 'message' => '❌ Kesalahan: ' . $err];
            if ($httpCode === 200) return ['success' => true, 'message' => '✅ OpenAI API terhubung! Key valid.'];
            if ($httpCode === 401) return ['success' => false, 'message' => '⚠️ API Key tidak valid.'];
            return ['success' => false, 'message' => '❌ HTTP ' . $httpCode];
        case 'deepgram':
            $ch = curl_init('https://api.deepgram.com/v1/projects');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                ...get_curl_ssl_options(),
                CURLOPT_HTTPHEADER => ['Authorization: Token ' . $apiKey],
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) return ['success' => false, 'message' => '❌ Kesalahan: ' . $err];
            if ($httpCode === 200) return ['success' => true, 'message' => '✅ Deepgram API terhubung! Key valid.'];
            if ($httpCode === 401) return ['success' => false, 'message' => '⚠️ API Key tidak valid.'];
            return ['success' => false, 'message' => '❌ HTTP ' . $httpCode];
    }
    return ['success' => false, 'message' => 'Unknown provider'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $message = 'Token keamanan tidak valid.';
        $messageType = 'danger';
    } else {
        $postAction = $_POST['form_action'] ?? '';

        if ($postAction === 'save_provider') {
            $provider = $_POST['ai_provider'] ?? 'gemini';
            if (in_array($provider, ['gemini', 'groq', 'openai', 'deepgram'])) {
                saveSetting($conn, 'ai_provider', $provider);
                $message = 'AI Provider berhasil disimpan: ' . ucfirst($provider);
                $messageType = 'success';
            }
        } elseif ($postAction === 'save_gemini') {
            $key = trim($_POST['api_key'] ?? '');
            if (empty($key)) {
                $message = 'API Key Gemini harus diisi!';
                $messageType = 'danger';
            } else {
                saveSetting($conn, 'gemini_api_key', $key);
                $message = 'API Key Gemini berhasil disimpan!';
                $messageType = 'success';
            }
        } elseif ($postAction === 'save_groq') {
            $key = trim($_POST['api_key'] ?? '');
            if (empty($key)) {
                $message = 'API Key Groq harus diisi!';
                $messageType = 'danger';
            } else {
                saveSetting($conn, 'groq_api_key', $key);
                $message = 'API Key Groq berhasil disimpan!';
                $messageType = 'success';
            }
        } elseif ($postAction === 'save_openai') {
            $key = trim($_POST['api_key'] ?? '');
            if (empty($key)) {
                $message = 'API Key OpenAI harus diisi!';
                $messageType = 'danger';
            } else {
                saveSetting($conn, 'openai_api_key', $key);
                $message = 'API Key OpenAI berhasil disimpan!';
                $messageType = 'success';
            }
        } elseif ($postAction === 'save_deepgram') {
            $key = trim($_POST['api_key'] ?? '');
            if (empty($key)) {
                $message = 'API Key Deepgram harus diisi!';
                $messageType = 'danger';
            } else {
                saveSetting($conn, 'deepgram_api_key', $key);
                $message = 'API Key Deepgram berhasil disimpan!';
                $messageType = 'success';
            }
        } elseif ($postAction === 'test') {
            $provider = $_POST['test_provider'] ?? getSetting($conn, 'ai_provider', 'gemini');
            $apiKeyMap = ['gemini' => 'gemini_api_key', 'groq' => 'groq_api_key', 'openai' => 'openai_api_key', 'deepgram' => 'deepgram_api_key'];
            $apiKey = getSetting($conn, $apiKeyMap[$provider] ?? '');
            if (empty($apiKey)) {
                $message = 'API Key ' . ucfirst($provider) . ' belum diisi! Silakan simpan terlebih dahulu.';
                $messageType = 'warning';
            } else {
                $testResult = testProvider($provider, $apiKey);
                $message = $testResult['message'];
                $messageType = $testResult['success'] ? 'success' : 'danger';
            }
        }
    }
}

// Get current settings
$currentProvider = getSetting($conn, 'ai_provider', 'gemini');
$geminiKey = getSetting($conn, 'gemini_api_key');
$groqKey = getSetting($conn, 'groq_api_key');
$openaiKey = getSetting($conn, 'openai_api_key');
$deepgramKey = getSetting($conn, 'deepgram_api_key');

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.ai-hero {
    background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #a855f7 100%);
    border-radius: 18px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.5rem;
}
.ai-hero::before { content:''; position:absolute; top:-50px; right:-40px; width:200px; height:200px; background:radial-gradient(circle,rgba(255,255,255,0.08) 0%,transparent 70%); border-radius:50%; }
.ai-hero h4 { font-weight: 800; margin-bottom: 0.2rem; }
.ai-hero p { opacity: 0.85; margin-bottom: 0; font-size: 0.82rem; }

.ai-card { background: #fff; border-radius: 14px; padding: 1.5rem; box-shadow: 0 2px 10px rgba(0,0,0,0.04); border: 1px solid #f1f5f9; margin-bottom: 1rem; }
.ai-card h5 { font-size: 0.95rem; font-weight: 700; color: #1e293b; margin-bottom: 1rem; display: flex; align-items: center; gap: 8px; }

.provider-option { border: 2px solid #e2e8f0; border-radius: 12px; padding: 1rem; cursor: pointer; transition: all 0.2s; position: relative; text-align:center; }
.provider-option:hover { border-color: #a5b4fc; background: #f8faff; }
.provider-option.active { border-color: #6366f1; background: #eef2ff; }
.provider-option input[type="radio"] { display: none; }
.provider-option .badge-active { display: none; position: absolute; top: 8px; right: 8px; background: #6366f1; color: #fff; font-size: 0.65rem; padding: 2px 8px; border-radius: 10px; }
.provider-option.active .badge-active { display: inline-block; }

.provider-logo { font-size: 2rem; margin-bottom: 0.5rem; }
.provider-name { font-weight: 700; font-size: 0.9rem; color: #1e293b; }
.provider-desc { font-size: 0.75rem; color: #64748b; margin-top: 0.3rem; }
.provider-tags { margin-top: 0.5rem; }
.provider-tags span { font-size: 0.65rem; padding: 2px 6px; border-radius: 6px; margin-right: 4px; }
.tag-free { background: #dcfce7; color: #166534; }
.tag-fast { background: #fef3c7; color: #92400e; }
.tag-paid { background: #fce7f3; color: #9d174d; }

.api-key-input { font-family: 'Courier New', monospace; font-size: 0.85rem; letter-spacing: 0.5px; }
.btn-save { background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff; border: none; border-radius: 10px; padding: 0.6rem 1.5rem; font-weight: 600; }
.btn-save:hover { opacity: 0.9; color: #fff; transform: translateY(-1px); }
.btn-test { background: #10b981; color: #fff; border: none; border-radius: 10px; padding: 0.6rem 1.5rem; font-weight: 600; }
.btn-test:hover { background: #059669; color: #fff; }

.key-section { display: none; }
.key-section.active { display: block; }
</style>

<!-- Back -->
<div class="no-print mb-3">
    <a href="<?= base_url('/pages/surat/notulen_rapat.php') ?>" class="btn btn-sm" style="background:#f1f5f9; color:#64748b; border-radius:8px;">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<!-- Hero -->
<div class="ai-hero">
    <h4><i class="bi bi-cpu me-2"></i>Pengaturan AI Provider</h4>
    <p>Pilih dan konfigurasi layanan AI untuk transkripsi audio & notulen rapat</p>
</div>

<!-- Alert -->
<?php if ($message): ?>
<div class="alert alert-<?= $messageType ?> d-flex align-items-center gap-2" style="border-radius:10px; font-size:0.85rem;">
    <i class="bi bi-<?= $messageType === 'success' ? 'check-circle-fill' : 'exclamation-circle-fill' ?>"></i>
    <?= $message ?>
</div>
<?php endif; ?>

<!-- Provider Selection -->
<div class="ai-card">
    <h5><i class="bi bi-grid-3x3-gap" style="color:#6366f1;"></i> Pilih AI Provider</h5>
    <p style="font-size:0.78rem; color:#64748b; margin-bottom:1rem;">Pilih layanan AI yang ingin digunakan. Setiap provider memiliki kelebihan masing-masing.</p>

    <form method="POST">
        <input type="hidden" name="form_action" value="save_provider">
        <?= csrf_field() ?>

        <div class="row g-3 mb-3">
            <!-- Gemini -->
            <div class="col-md-4">
                <div class="provider-option <?= $currentProvider === 'gemini' ? 'active' : '' ?>" onclick="selectProvider('gemini')">
                    <input type="radio" name="ai_provider" value="gemini" <?= $currentProvider === 'gemini' ? 'checked' : '' ?>>
                    <span class="badge-active">Aktif</span>
                    <div class="provider-logo">🌟</div>
                    <div class="provider-name">Google Gemini</div>
                    <div class="provider-desc">AI Google multimodal (teks, audio, video)</div>
                    <div class="provider-tags">
                        <span class="tag-free">Free Tier</span>
                        <span class="tag-fast">Multimodal</span>
                    </div>
                </div>
            </div>

            <!-- Groq -->
            <div class="col-md-4">
                <div class="provider-option <?= $currentProvider === 'groq' ? 'active' : '' ?>" onclick="selectProvider('groq')">
                    <input type="radio" name="ai_provider" value="groq" <?= $currentProvider === 'groq' ? 'checked' : '' ?>>
                    <span class="badge-active">Aktif</span>
                    <div class="provider-logo">⚡</div>
                    <div class="provider-name">Groq</div>
                    <div class="provider-desc">Ultra-fast inference dengan Whisper & Llama</div>
                    <div class="provider-tags">
                        <span class="tag-free">Free Tier</span>
                        <span class="tag-fast">Ultra Fast</span>
                    </div>
                </div>
            </div>

            <!-- OpenAI -->
            <div class="col-md-4">
                <div class="provider-option <?= $currentProvider === 'openai' ? 'active' : '' ?>" onclick="selectProvider('openai')">
                    <input type="radio" name="ai_provider" value="openai" <?= $currentProvider === 'openai' ? 'checked' : '' ?>>
                    <span class="badge-active">Aktif</span>
                    <div class="provider-logo">🤖</div>
                    <div class="provider-name">OpenAI</div>
                    <div class="provider-desc">Whisper & GPT-4o — kualitas terbaik</div>
                    <div class="provider-tags">
                        <span class="tag-paid">Paid</span>
                        <span class="tag-fast">High Quality</span>
                    </div>
                </div>
            </div>

            <!-- Deepgram -->
            <div class="col-md-3">
                <div class="provider-option <?= $currentProvider === 'deepgram' ? 'active' : '' ?>" onclick="selectProvider('deepgram')">
                    <input type="radio" name="ai_provider" value="deepgram" <?= $currentProvider === 'deepgram' ? 'checked' : '' ?>>
                    <span class="badge-active">Aktif</span>
                    <div class="provider-logo">🎯</div>
                    <div class="provider-name">Deepgram</div>
                    <div class="provider-desc">Transkripsi ultra-fast & akurat</div>
                    <div class="provider-tags">
                        <span class="tag-free">$200 Free</span>
                        <span class="tag-fast">Nova-3</span>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-save">
            <i class="bi bi-check-circle me-1"></i> Simpan Pilihan
        </button>
    </form>
</div>

<!-- API Key Configuration -->
<div class="ai-card">
    <h5><i class="bi bi-key-fill" style="color:#f59e0b;"></i> Konfigurasi API Key</h5>

    <!-- Gemini Key -->
    <div class="key-section <?= $currentProvider === 'gemini' ? 'active' : '' ?>" id="key-gemini">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span style="font-size:1.2rem;">🌟</span>
            <strong style="font-size:0.85rem;">Google Gemini API Key</strong>
            <?php if (!empty($geminiKey)): ?>
                <span class="badge bg-success" style="font-size:0.65rem;">✓ Tersimpan</span>
            <?php endif; ?>
        </div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:0.8rem;">
            Dapatkan gratis di <a href="https://aistudio.google.com/app/apikey" target="_blank" style="color:#6366f1;">Google AI Studio</a>
            <br>⚠️ Jika error "invalid credentials", buka <a href="https://console.cloud.google.com/apis/library/generativelanguage.googleapis.com" target="_blank" style="color:#6366f1;">Google Cloud Console</a> → klik <strong>ENABLE</strong>
        </p>
        <form method="POST" class="mb-3">
            <input type="hidden" name="form_action" value="save_gemini">
            <?= csrf_field() ?>
            <div class="input-group mb-2">
                <input type="password" name="api_key" class="form-control api-key-input" value="<?= e($geminiKey) ?>" placeholder="AIzaSy...">
                <button class="btn btn-outline-secondary toggle-key" type="button"><i class="bi bi-eye"></i></button>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn-save" style="font-size:0.8rem; padding:0.4rem 1rem;">
                    <i class="bi bi-check me-1"></i> Simpan
                </button>
                <button type="button" class="btn-test" style="font-size:0.8rem; padding:0.4rem 1rem;" onclick="testProviderAction('gemini')">
                    <i class="bi bi-lightning me-1"></i> Test
                </button>
            </div>
        </form>
    </div>

    <!-- Groq Key -->
    <div class="key-section <?= $currentProvider === 'groq' ? 'active' : '' ?>" id="key-groq">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span style="font-size:1.2rem;">⚡</span>
            <strong style="font-size:0.85rem;">Groq API Key</strong>
            <?php if (!empty($groqKey)): ?>
                <span class="badge bg-success" style="font-size:0.65rem;">✓ Tersimpan</span>
            <?php endif; ?>
        </div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:0.8rem;">
            Daftar gratis di <a href="https://console.groq.com/keys" target="_blank" style="color:#6366f1;">Groq Console</a> → Login dengan Google → Create API Key
            <br>⚡ Groq ultra-fast: Whisper V3 Turbo + Llama 3.3 70B
        </p>
        <form method="POST" class="mb-3">
            <input type="hidden" name="form_action" value="save_groq">
            <?= csrf_field() ?>
            <div class="input-group mb-2">
                <input type="password" name="api_key" class="form-control api-key-input" value="<?= e($groqKey) ?>" placeholder="gsk_...">
                <button class="btn btn-outline-secondary toggle-key" type="button"><i class="bi bi-eye"></i></button>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn-save" style="font-size:0.8rem; padding:0.4rem 1rem;">
                    <i class="bi bi-check me-1"></i> Simpan
                </button>
                <button type="button" class="btn-test" style="font-size:0.8rem; padding:0.4rem 1rem;" onclick="testProviderAction('groq')">
                    <i class="bi bi-lightning me-1"></i> Test
                </button>
            </div>
        </form>
    </div>

    <!-- OpenAI Key -->
    <div class="key-section <?= $currentProvider === 'openai' ? 'active' : '' ?>" id="key-openai">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span style="font-size:1.2rem;">🤖</span>
            <strong style="font-size:0.85rem;">OpenAI API Key</strong>
            <?php if (!empty($openaiKey)): ?>
                <span class="badge bg-success" style="font-size:0.65rem;">✓ Tersimpan</span>
            <?php endif; ?>
        </div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:0.8rem;">
            Dapatkan di <a href="https://platform.openai.com/api-keys" target="_blank" style="color:#6366f1;">OpenAI Platform</a>
            <br>Whisper ~$0.006/menit, GPT-4o-mini ~$0.15/1M tokens
        </p>
        <form method="POST" class="mb-3">
            <input type="hidden" name="form_action" value="save_openai">
            <?= csrf_field() ?>
            <div class="input-group mb-2">
                <input type="password" name="api_key" class="form-control api-key-input" value="<?= e($openaiKey) ?>" placeholder="sk-...">
                <button class="btn btn-outline-secondary toggle-key" type="button"><i class="bi bi-eye"></i></button>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn-save" style="font-size:0.8rem; padding:0.4rem 1rem;">
                    <i class="bi bi-check me-1"></i> Simpan
                </button>
                <button type="button" class="btn-test" style="font-size:0.8rem; padding:0.4rem 1rem;" onclick="testProviderAction('openai')">
                    <i class="bi bi-lightning me-1"></i> Test
                </button>
            </div>
        </form>
    </div>

    <!-- Deepgram Key -->
    <div class="key-section <?= $currentProvider === 'deepgram' ? 'active' : '' ?>" id="key-deepgram">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span style="font-size:1.2rem;">🎯</span>
            <strong style="font-size:0.85rem;">Deepgram API Key</strong>
            <?php if (!empty($deepgramKey)): ?>
                <span class="badge bg-success" style="font-size:0.65rem;">✓ Tersimpan</span>
            <?php endif; ?>
        </div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:0.8rem;">
            Daftar gratis di <a href="https://console.deepgram.com/signup" target="_blank" style="color:#6366f1;">Deepgram Console</a> → dapatkan $200 free credit
            <br>🎯 Nova-3 model: transkripsi ultra-fast, akurat, support bahasa Indonesia
            <br>⚠️ Deepgram hanya untuk transkripsi audio — untuk rangkum/notulen gunakan Groq/Gemini
        </p>
        <form method="POST" class="mb-3">
            <input type="hidden" name="form_action" value="save_deepgram">
            <?= csrf_field() ?>
            <div class="input-group mb-2">
                <input type="password" name="api_key" class="form-control api-key-input" value="<?= e($deepgramKey) ?>" placeholder="dee...">
                <button class="btn btn-outline-secondary toggle-key" type="button"><i class="bi bi-eye"></i></button>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn-save" style="font-size:0.8rem; padding:0.4rem 1rem;">
                    <i class="bi bi-check me-1"></i> Simpan
                </button>
                <button type="button" class="btn-test" style="font-size:0.8rem; padding:0.4rem 1rem;" onclick="testProviderAction('deepgram')">
                    <i class="bi bi-lightning me-1"></i> Test
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Comparison Table -->
<div class="ai-card">
    <h5><i class="bi bi-bar-chart" style="color:#10b981;"></i> Perbandingan Provider</h5>
    <div class="table-responsive">
        <table class="table table-sm" style="font-size:0.78rem;">
            <thead>
                <tr><th>Fitur</th><th>🌟 Gemini</th><th>⚡ Groq</th><th>🤖 OpenAI</th><th>🎯 Deepgram</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Harga</strong></td>
                    <td><span class="badge bg-success">Free</span></td>
                    <td><span class="badge bg-success">Free Tier</span></td>
                    <td><span class="badge bg-warning text-dark">Paid</span></td>
                    <td><span class="badge bg-success">$200 Free</span></td>
                </tr>
                <tr>
                    <td><strong>Transkripsi</strong></td>
                    <td>Gemini Multimodal</td>
                    <td>Whisper V3 Turbo</td>
                    <td>Whisper V1</td>
                    <td>Nova-3</td>
                </tr>
                <tr>
                    <td><strong>LLM</strong></td>
                    <td>Gemini Flash</td>
                    <td>Llama 3.1 8B</td>
                    <td>GPT-4o Mini</td>
                    <td>❌ Tidak ada</td>
                </tr>
                <tr>
                    <td><strong>Kecepatan</strong></td>
                    <td>⭐⭐⭐</td>
                    <td>⭐⭐⭐⭐⭐</td>
                    <td>⭐⭐⭐⭐</td>
                    <td>⭐⭐⭐⭐⭐</td>
                </tr>
                <tr>
                    <td><strong>Bhs Indonesia</strong></td>
                    <td>✅ Baik</td>
                    <td>✅ Baik</td>
                    <td>✅ Sangat Baik</td>
                    <td>✅ Sangat Baik</td>
                </tr>
                <tr>
                    <td><strong>Rate Limit</strong></td>
                    <td>15 RPM</td>
                    <td>30 RPM</td>
                    <td>No Limit</td>
                    <td>No Limit</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
function selectProvider(name) {
    document.querySelectorAll('.provider-option').forEach(function(el) { el.classList.remove('active'); });
    var radio = document.querySelector('input[name="ai_provider"][value="' + name + '"]');
    radio.closest('.provider-option').classList.add('active');
    radio.checked = true;
    document.querySelectorAll('.key-section').forEach(function(el) { el.classList.remove('active'); });
    document.getElementById('key-' + name).classList.add('active');
    document.getElementById('testProviderInput').value = name;
}

document.querySelectorAll('.toggle-key').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var input = this.closest('.input-group').querySelector('input');
        var icon = this.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text'; icon.classList.replace('bi-eye', 'bi-eye-slash');
        } else {
            input.type = 'password'; icon.classList.replace('bi-eye-slash', 'bi-eye');
        }
    });
});

function testProviderAction(name) {
    // Create a temporary form to test
    var form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = '<input type="hidden" name="form_action" value="test">' +
        '<input type="hidden" name="test_provider" value="' + name + '">' +
        '<?= csrf_field() ?>';
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
