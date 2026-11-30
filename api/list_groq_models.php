<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (!check_rate_limit('api_ai_test', 10, 60)) {
    http_response_code(429);
    exit("Terlalu banyak request. Coba lagi nanti.\n");
}
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

$groqKey = getSetting($conn, 'groq_api_key', '');

if (empty($groqKey)) {
    echo "ERROR: Groq API key belum dikonfigurasi.\n";
    exit(1);
}

// List models
$ch = curl_init('https://api.groq.com/openai/v1/models');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $groqKey],
    CURLOPT_TIMEOUT => 15,
]);

$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);
if (isset($data['data'])) {
    echo "=== Groq Models ===\n";
    foreach ($data['data'] as $m) {
        echo $m['id'] . "\n";
    }
} else {
    echo "Kesalahan: " . json_encode($data) . "\n";
}

$conn->close();
?>
