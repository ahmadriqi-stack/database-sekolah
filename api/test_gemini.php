<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

// $conn dari auth.php → koneksi.php

$provider = getSetting($conn, 'ai_provider', 'gemini');
$apiKey = getSetting($conn, 'gemini_api_key', '');

echo "Provider: $provider\n";
echo "API Key: " . substr($apiKey, 0, 10) . "..." . substr($apiKey, -4) . "\n";
echo "Key length: " . strlen($apiKey) . "\n\n";

if ($provider !== 'gemini') {
    echo "ERROR: Provider bukan gemini!\n";
    exit();
}

// Test Gemini API
$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent";

$payload = [
    'contents' => [['parts' => [['text' => 'Halo, apakah Anda berfungsi? Jawab: Ya, saya aktif.']]]],
    'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 100]
];

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-goog-api-key: ' . $apiKey
    ],
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => true,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "Kode HTTP: $httpCode\n";

if ($curlError) {
    echo "Kesalahan Curl: $curlError\n";
} else {
    $data = json_decode($response, true);
    echo "Respons: " . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

    if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
        echo "\nâœ… Gemini BERHASIL! Text: " . $data['candidates'][0]['content']['parts'][0]['text'] . "\n";
    } elseif (isset($data['error'])) {
        echo "\nâŒ Gemini ERROR: " . $data['error']['message'] . "\n";
        if (isset($data['error']['status'])) {
            echo "Status: " . $data['error']['status'] . "\n";
        }
    }
}

$conn->close();
?>
