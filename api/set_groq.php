<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_groq_set', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
if (empty($csrf) || !verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
    exit;
}

// Get API key from POST
$groqKey = $_POST['api_key'] ?? '';

if (empty($groqKey)) {
    echo json_encode([
        'success' => false,
        'message' => 'API key is required. Provide it via POST parameter: api_key=YOUR_KEY'
    ]);
    exit;
}

saveSetting($conn, 'groq_api_key', $groqKey);
saveSetting($conn, 'ai_provider', 'groq');

echo json_encode([
    'success' => true,
    'message' => 'Groq API key berhasil disimpan (terenkripsi) dan provider diatur ke Groq'
]);
?>
