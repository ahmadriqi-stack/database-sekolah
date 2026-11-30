<?php
/**
 * Setup Gemini API Key — admin only, POST only, CSRF protected.
 */
header('Content-Type: application/json; charset=utf-8');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_setup_gemini', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

check_csrf();

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database tidak terkoneksi.']);
    exit;
}

$geminiKey = trim($_POST['gemini_key'] ?? '');
if (empty($geminiKey)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'API key tidak boleh kosong. Kirim dengan parameter: gemini_key']);
    exit;
}

require_once __DIR__ . '/../includes/helpers.php';

saveSetting($conn, 'ai_provider', 'gemini');
saveSetting($conn, 'gemini_api_key', $geminiKey);

$provider = getSetting($conn, 'ai_provider');
$keyCheck = getSettingRaw($conn, 'gemini_api_key');

echo json_encode([
    'success' => true,
    'message' => 'Gemini API key berhasil disimpan.',
    'provider' => $provider,
    'key_status' => is_encrypted($keyCheck) ? 'encrypted' : 'plaintext_warning',
]);

echo "\nSilakan tutup halaman ini dan coba generate di generator.php\n";