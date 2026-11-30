<?php
/**
 * Consolidated API Test Endpoint
 * Replaces test_gemini.php, test_groq.php, test_generate.php
 * Access: http://localhost/siswa/api/test.php
 * Requires admin authentication
 */

header('Content-Type: text/plain; charset=utf-8');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}

require_once __DIR__ . '/../config/database.php';
// $conn dari auth.php → koneksi.php

// Determine provider
$provider = getSetting($conn, 'ai_provider', 'gemini');
$geminiKey = getSetting($conn, 'gemini_api_key', '');
$groqKey = getSetting($conn, 'groq_api_key', '');

echo "=== API Test ===\n";
echo "Provider: $provider\n\n";

if ($provider === 'gemini') {
    echo "Testing Gemini...\n";
    if (empty($geminiKey)) {
        echo "ERROR: Gemini API key not set!\n";
        exit();
    }
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent";
    $payload = [
        'contents' => [['parts' => [['text' => 'Halo, apakah Anda berfungsi? Jawab: Ya, saya aktif.']]]],
        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 100]
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $geminiKey],
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    echo $response;
    curl_close($ch);
} elseif ($provider === 'groq') {
    echo "Testing Groq...\n";
    if (empty($groqKey)) {
        echo "ERROR: Groq API key not set!\n";
        exit();
    }
    $url = "https://api.groq.com/openai/v1/chat/completions";
    $payload = [
        'model' => 'openai/gpt-oss-120b',
        'messages' => [['role' => 'user', 'content' => 'Halo, apakah anda aktif? Jawab singkat.']],
        'max_tokens' => 100, 'temperature' => 0.7
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $groqKey],
        CURLOPT_TIMEOUT => 60,
    ]);
    $response = curl_exec($ch);
    echo $response;
    curl_close($ch);
} else {
    echo "Unknown provider: $provider\n";
}

$conn->close();
?>