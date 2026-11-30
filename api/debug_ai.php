<?php
/**
 * Debug AI - Test Groq API langsung
 * Hanya untuk admin
 */
header('Content-Type: text/plain; charset=utf-8');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)
require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}
require_once __DIR__ . '/../includes/helpers.php';

// Get API key from database (auto-decrypt)
$apiKey = getSetting($conn, 'groq_api_key', '');

echo "=== DEBUG AI GENERATION ===\n\n";

if (empty($apiKey)) {
    echo "ERROR: API key belum dikonfigurasi.\n";
    exit(1);
}

echo "1. Menguji API Key...\n";
echo "   Key: " . substr($apiKey, 0, 4) . '****' . "\n";
echo "   Length: " . strlen($apiKey) . "\n\n";

echo "2. Menguji permintaan sederhana...\n";
$payload = [
    'model' => 'openai/gpt-oss-120b',
    'messages' => [
        ['role' => 'user', 'content' => 'Halo, jawab: aktif']
    ],
    'max_tokens' => 50,
];

$ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ],
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => true,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "   HTTP Code: $httpCode\n";
$data = json_decode($response, true);
if (isset($data['choices'][0]['message']['content'])) {
    echo "   Respons: " . $data['choices'][0]['message']['content'] . "\n";
    echo "   ✅ API BERHASIL!\n\n";
} elseif (isset($data['error'])) {
    echo "   Kesalahan: " . $data['error']['message'] . "\n";
    echo "   ❌ API GAGAL\n\n";
} else {
    echo "   Respons tidak dikenal\n\n";
}

echo "3. Memeriksa pengaturan database...\n";
$provider = getSetting($conn, 'ai_provider');
$groqKey = getSetting($conn, 'groq_api_key');
echo "   Provider: $provider\n";
echo "   Key valid: " . (strlen($groqKey) > 20 ? 'YA' : 'TIDAK') . "\n\n";

echo "=== SELESAI DEBUG ===\n";
?>
