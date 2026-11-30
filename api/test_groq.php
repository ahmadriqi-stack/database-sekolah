<?php
header('Content-Type: text/plain; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}
require_once __DIR__ . '/../includes/helpers.php';

// Get API key from database (auto-decrypt)
$apiKey = getSetting($conn, 'groq_api_key', '');

if (empty($apiKey)) {
    echo "ERROR: API key belum dikonfigurasi di database.\n";
    exit(1);
}

$modelsToTry = [
    'openai/gpt-oss-120b',
    'openai/gpt-oss-20b',
    'qwen/qwen3-32b',
    'meta-llama/llama-4-scout-17b-16e-instruct',
    'llama-3.1-8b-instant',
];
echo "=== Test Groq API ===\n";
echo "Model kandidat: " . implode(', ', $modelsToTry) . "\n\n";

$lastErr = '';
$ok = false;
foreach ($modelsToTry as $model) {
    $payload = [
        'model' => $model,
        'messages' => [
            ['role' => 'user', 'content' => 'Halo, apakah anda aktif? Jawab singkat.']
        ],
        'max_tokens' => 100,
        'temperature' => 0.7,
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
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200) {
        $data = json_decode($response, true);
        echo "✅ BERHASIL — model: $model\n";
        echo "Respons: " . ($data['choices'][0]['message']['content'] ?? 'N/A') . "\n";
        $ok = true;
        break;
    }
    $data = json_decode($response, true);
    $msg = $data['error']['message'] ?? "HTTP $httpCode";
    $lastErr = "$model → $msg";
    echo "❌ $model → $msg\n";
}

if (!$ok) {
    echo "❌ SEMUA MODEL GAGAL\n";
    echo "Error terakhir: $lastErr\n";
}
?>
