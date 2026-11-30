<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Enkripsi password di .env file
 * Jalankan: php tools/encrypt_env.php
 *
 * Mengenkripsi DB_PASS di .env menggunakan APP_KEY
 * sehingga password tidak terbaca plain text.
 *
 * Format di .env: DB_PASS=enc:base64(iv::ciphertext)
 * Config database.php akan otomatis decrypt sebelum koneksi.
 */

require_once dirname(__DIR__) . '/config/app_key.php';

$envFile = dirname(__DIR__) . '/.env';

if (!file_exists($envFile)) {
    echo "❌ File .env tidak ditemukan\n";
    exit(1);
}

$content = file_get_contents($envFile);
$lines = explode("\n", $content);
$changed = false;
$method = 'aes-256-cbc';
$key = hex2bin(APP_KEY);

foreach ($lines as &$line) {
    $trimmed = trim($line);

    // Skip comments and empty lines
    if ($trimmed === '' || $trimmed[0] === '#') continue;

    // Only process DB_PASS
    if (strpos($trimmed, 'DB_PASS=') !== 0) continue;

    $value = substr($trimmed, 8); // Remove 'DB_PASS='

    // Skip if already encrypted or empty
    if (strpos($value, 'enc:') === 0) {
        echo "[SKIP] DB_PASS sudah terenkripsi\n";
        continue;
    }
    if (empty($value)) {
        echo "[SKIP] DB_PASS kosong\n";
        continue;
    }

    // Encrypt
    $iv = random_bytes(openssl_cipher_iv_length($method));
    $encrypted = openssl_encrypt($value, $method, $key, OPENSSL_RAW_DATA, $iv);
    if ($encrypted === false) {
        echo "[ERR] Gagal mengenkripsi: " . openssl_error_string() . "\n";
        continue;
    }

    $encValue = 'enc:' . base64_encode($iv . '::' . $encrypted);
    $line = 'DB_PASS=' . $encValue;
    $changed = true;

    echo "[OK] DB_PASS berhasil dienkripsi ✅\n";
    echo "     Plain (before): " . substr($value, 0, 3) . str_repeat('*', strlen($value) - 3) . "\n";
    echo "     Encrypted: " . substr($encValue, 0, 30) . "...\n";
}

file_put_contents($envFile, implode("\n", $lines));

if ($changed) {
    echo "\n✅ .env sudah diupdate. Password terenkripsi.\n";
} else {
    echo "\nTidak ada perubahan.\n";
}
