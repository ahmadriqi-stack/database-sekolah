<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_gemini_set', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
if (empty($csrf) || !verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
    exit(1);
}

if (!isset($_POST['gemini_key']) || empty($_POST['gemini_key'])) {
    echo "ERROR: Kirim gemini_key melalui POST\n";
    exit(1);
}

$geminiKey = trim($_POST['gemini_key']);

saveSetting($conn, 'ai_provider', 'gemini');
saveSetting($conn, 'gemini_api_key', $geminiKey);

echo "✅ Provider: Gemini\n";
echo "✅ API Key tersimpan di database (terenkripsi)\n";
?>
