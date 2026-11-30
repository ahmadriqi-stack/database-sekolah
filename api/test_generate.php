<?php
/**
 * Test generate perangkat pembelajaran langsung
 * Admin only. Rate-limited.
 */
header('Content-Type: text/plain; charset=utf-8');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)
set_time_limit(120);

echo "=== TEST GENERATE PERANGKAT PEMBELAJARAN ===\n\n";

require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    exit("Database tidak terkoneksi.\n");
}

// Test parameters
$input = [
    'action' => 'generate_perangkat_pembelajaran',
    'mata_pelajaran' => 'Matematika',
    'kelas' => 7,
    'fase' => 'F',
    'tema' => 'Bilangan Bulat',
    'sub_tema' => 'Operasi Hitung Bilangan Bulat',
    'alokasi_waktu' => 2,
    'jumlah_pertemuan' => 1,
    'komponen' => ['tujuan_pembelajaran', 'pertanyaan_pemantik']
];

echo "Input:\n";
echo json_encode($input, JSON_PRETTY_PRINT) . "\n\n";

// Get provider & key from DB
$provider = getSetting($conn, 'ai_provider', 'groq');
$groqKey = getSetting($conn, 'groq_api_key', '');

if (empty($groqKey)) {
    echo "ERROR: Groq API key belum dikonfigurasi.\n";
    exit(1);
}

echo "Provider: $provider\n";
echo "Key: " . substr($groqKey, 0, 6) . "...\n\n";

// Build prompt
$context = "Mata Pelajaran: Matematika\nKelas: 7\nFase: F\nTema: Bilangan Bulat\nSub Tema: Operasi Hitung Bilangan Bulat\nAlokasi Waktu: 2 JP x 1 pertemuan";

$fullPrompt = "Anda adalah ahli Kurikulum Merdeka untuk tingkat SMP.\n\n";
$fullPrompt .= "INFORMASI:\n{$context}\n\n";
$fullPrompt .= "BUATKAN komponen berikut:\n";
$fullPrompt .= "1. Tujuan Pembelajaran: buatkan 3-5 tujuan yang SPESIFIK dan TERUKUR\n";
$fullPrompt .= "2. Pertanyaan Pemantik: buatkan 3-5 pertanyaan pemantik\n\n";
$fullPrompt .= "ATURAN: Gunakan HTML sederhana (<h5>, <p>, <ol>, <strong>). Maksimal 500 kata total.";

echo "Prompt (first 500 chars):\n";
echo substr($fullPrompt, 0, 500) . "\n\n";

// Call Groq
$payload = [
    'model' => 'openai/gpt-oss-120b',
    'messages' => [
        ['role' => 'system', 'content' => 'Anda adalah ahli Kurikulum Merdeka. Jawab dalam format HTML.'],
        ['role' => 'user', 'content' => $fullPrompt]
    ],
    'temperature' => 0.7,
    'max_tokens' => 800,
];

echo "Calling Groq API...\n";
$ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $groqKey
    ],
    CURLOPT_TIMEOUT => 60,
    CURLOPT_SSL_VERIFYPEER => true,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "HTTP Code: $httpCode\n";

if ($curlError) {
    echo "Kesalahan Curl: $curlError\n";
} else {
    $data = json_decode($response, true);
    if (isset($data['choices'][0]['message']['content'])) {
        $text = $data['choices'][0]['message']['content'];
        $tokens = $data['usage']['completion_tokens'] ?? 0;
        echo "Tokens: $tokens\n";
        echo "Response length: " . strlen($text) . " chars\n\n";
        echo "=== RESPONSE ===\n";
        echo $text . "\n";
        echo "=== END ===\n";
    } elseif (isset($data['error'])) {
        echo "Kesalahan: " . $data['error']['message'] . "\n";
    } else {
        echo "Raw response:\n" . $response . "\n";
    }
}