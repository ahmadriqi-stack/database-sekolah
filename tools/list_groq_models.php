<?php
/**
 * CLI-only: list Groq model IDs available to the configured key.
 * Does NOT print the API key value.
 * Usage: php tools/list_groq_models.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(410);
    echo "Gone\n";
    exit;
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

$provider = getSetting($conn, 'ai_provider', 'gemini');
$groqKey = getSetting($conn, 'groq_api_key', '');
$geminiKey = getSetting($conn, 'gemini_api_key', '');
$togetherKey = getSetting($conn, 'together_api_key', '');
$openaiKey = getSetting($conn, 'openai_api_key', '');

echo "=== Provider AI ===\n";
echo "ai_provider: $provider\n";
echo "groq_api_key: " . (empty($groqKey) ? '(kosong)' : '(ada, len=' . strlen($groqKey) . ')') . "\n";
echo "gemini_api_key: " . (empty($geminiKey) ? '(kosong)' : '(ada)') . "\n";
echo "together_api_key: " . (empty($togetherKey) ? '(kosong)' : '(ada)') . "\n";
echo "openai_api_key: " . (empty($openaiKey) ? '(kosong)' : '(ada)') . "\n";

if (empty($groqKey)) {
    echo "\nTidak ada Groq API key untuk diuji.\n";
    $conn->close();
    exit(0);
}

echo "\n=== Groq Models (available to this key) ===\n";
$ch = curl_init('https://api.groq.com/openai/v1/models');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $groqKey],
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true,
]);
$response = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($err) {
    echo "cURL error: $err\n";
    $conn->close();
    exit(1);
}
if ($http !== 200) {
    echo "HTTP $http\n";
    echo substr((string)$response, 0, 500) . "\n";
    $conn->close();
    exit(1);
}

$data = json_decode($response, true);
$ids = [];
if (!empty($data['data']) && is_array($data['data'])) {
    foreach ($data['data'] as $m) {
        if (!empty($m['id'])) $ids[] = $m['id'];
    }
}
sort($ids);
echo "Jumlah model: " . count($ids) . "\n";
foreach ($ids as $id) {
    echo "- $id\n";
}

// Prefer production chat models that look usable for free tier
$prefer = [
    'llama-3.1-8b-instant',
    'llama-3.3-70b-versatile',
    'qwen/qwen3-32b',
    'openai/gpt-oss-120b',
    'openai/gpt-oss-20b',
    'meta-llama/llama-4-scout-17b-16e-instruct',
    'moonshotai/kimi-k2-instruct-0905',
    'deepseek-r1-distill-llama-70b',
];
echo "\n=== Preferensi yang cocok ===\n";
$matched = [];
foreach ($prefer as $p) {
    $ok = in_array($p, $ids, true);
    echo ($ok ? "[ADA] " : "[---] ") . $p . "\n";
    if ($ok) $matched[] = $p;
}
if (empty($matched)) {
    // list any llama/qwen/gpt chat-looking models
    echo "\nKandidat umum dari daftar key:\n";
    foreach ($ids as $id) {
        if (stripos($id, 'llama') !== false || stripos($id, 'qwen') !== false
            || stripos($id, 'gpt') !== false || stripos($id, 'mixtral') !== false
            || stripos($id, 'gemma') !== false || stripos($id, 'kimi') !== false) {
            echo "- $id\n";
        }
    }
}

$conn->close();
