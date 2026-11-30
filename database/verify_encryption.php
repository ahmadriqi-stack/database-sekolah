<?php
/**
 * Verifikasi: Cek apakah API keys sudah terenkripsi
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php database/verify_encryption.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

echo "=== Verifikasi Enkripsi API Keys ===\n\n";

$sensitiveKeys = ['gemini_api_key', 'groq_api_key', 'openai_api_key', 'together_api_key', 'deepgram_api_key'];

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE '%api_key%'");
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

$allEncrypted = true;

while ($row = $result->fetch_assoc()) {
    $key = $row['setting_key'];
    $value = $row['setting_value'];
    $isEnc = is_encrypted($value);
    $status = $isEnc ? '✅ TERenkripsi' : '❌ BELUM';

    echo "$status | $key\n";

    if ($isEnc) {
        // Test dekripsi
        $decrypted = decrypt_setting($value);
        $valid = !empty($decrypted) && $decrypted !== $value;
        $decryptStatus = $valid ? '   ↳ Dekripsi OK (panjang: ' . strlen($decrypted) . ')' : '   ↳ ⚠️  Dekripsi GAGAL';
        echo "$decryptStatus\n";
    } else {
        $allEncrypted = false;
        echo "   ↳ Value: " . substr($value, 0, 8) . "...\n";
    }
}

echo "\n" . ($allEncrypted ? "✅ Semua API key sudah terenkripsi!" : "⚠️  Ada API key yang belum terenkripsi.") . "\n";
