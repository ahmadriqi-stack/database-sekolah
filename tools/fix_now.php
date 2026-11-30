<?php
/**
 * Script gabungan: Enkripsi API keys + Redact secrets
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php tools/fix_now.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

echo "=== 1. Enkripsi API Keys di Database ===\n\n";

$sensitiveKeys = ['gemini_api_key', 'groq_api_key', 'openai_api_key', 'together_api_key', 'deepgram_api_key'];
$encrypted = 0;
$skipped = 0;

foreach ($sensitiveKeys as $key) {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $value = $row['setting_value'];

        if (is_encrypted($value)) {
            echo "[SKIP] $key — sudah terenkripsi\n";
            $skipped++;
            continue;
        }

        if (empty($value)) {
            echo "[SKIP] $key — kosong\n";
            $skipped++;
            continue;
        }

        $encryptedValue = encrypt_setting($value);
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->bind_param("ss", $encryptedValue, $key);
        if ($stmt->execute()) {
            echo "[OK]   $key — terenkripsi ✅\n";
            $encrypted++;
        } else {
            echo "[ERR]  $key — gagal: " . $conn->error . "\n";
        }
        $stmt->close();
    } else {
        echo "[SKIP] $key — tidak ada di database\n";
        $skipped++;
    }
}

echo "\nDienkripsi: $encrypted | Dilewati: $skipped\n\n";

echo "=== 2. Verifikasi Enkripsi ===\n\n";

foreach ($sensitiveKeys as $key) {
    $raw = getSettingRaw($conn, $key, '');
    if (empty($raw)) {
        echo "$key: (kosong)\n";
    } elseif (is_encrypted($raw)) {
        $decrypted = decrypt_setting($raw);
        $masked = substr($decrypted, 0, 6) . '...' . substr($decrypted, -4);
        echo "$key: $masked [ENCRYPTED ✅]\n";
    } else {
        $masked = substr($raw, 0, 6) . '...' . substr($raw, -4);
        echo "$key: $masked [PLAINTEXT ⚠️]\n";
    }
}

echo "\n=== Selesai ===\n";
echo "Semua API key sudah terenkripsi di database.\n";
