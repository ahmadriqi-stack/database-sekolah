<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/helpers.php';

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_ai_settings', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

$provider = getSetting($conn, 'ai_provider', '(not set)');

$apiKeys = ['gemini_api_key', 'groq_api_key', 'openai_api_key', 'together_api_key', 'deepgram_api_key'];

echo "=== AI Provider Settings ===\n";
echo "ai_provider: $provider\n\n";

foreach ($apiKeys as $key) {
    $raw = getSettingRaw($conn, $key, '');
    if (empty($raw)) {
        echo "$key: (not set)\n";
    } elseif (is_encrypted($raw)) {
        $decrypted = decrypt_setting($raw);
        $masked = substr($decrypted, 0, 6) . '...' . substr($decrypted, -4);
        echo "$key: $masked [ENCRYPTED ✅]\n";
    } else {
        $masked = substr($raw, 0, 6) . '...' . substr($raw, -4);
        echo "$key: $masked [PLAINTEXT ⚠️ - jalankan encrypt_api_keys.php]\n";
    }
}
?>
