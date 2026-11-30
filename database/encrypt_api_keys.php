<?php
/**
 * Migrasi: Enkripsi API keys yang sudah ada di database
 * CLI ONLY — jangan diekspos via web.
 * Jalankan sekali: php database/encrypt_api_keys.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

echo "=== Enkripsi API Keys ===\n\n";

$sensitiveKeys = ['gemini_api_key', 'groq_api_key', 'openai_api_key', 'together_api_key', 'deepgram_api_key'];
$encrypted = 0;
$skipped = 0;
$errors = 0;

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

        // Enkripsi value
        $encryptedValue = encrypt_setting($value);

        // Simpan ke database
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->bind_param("ss", $encryptedValue, $key);
        if ($stmt->execute()) {
            echo "[OK]   $key — terenkripsi\n";
            $encrypted++;
        } else {
            echo "[ERR]  $key — gagal: " . $conn->error . "\n";
            $errors++;
        }
        $stmt->close();
    } else {
        echo "[SKIP] $key — tidak ada di database\n";
        $skipped++;
    }
}

echo "\n=== Selesai ===\n";
echo "Dienkripsi: $encrypted\n";
echo "Dilewati:   $skipped\n";
echo "Error:      $errors\n";
echo "\nUntuk verifikasi, jalankan: php database/verify_encryption.php\n";
