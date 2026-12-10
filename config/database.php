<?php
// Load .env file if exists
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // Remove quotes
        if (strlen($value) >= 2 && $value[0] === '"' && $value[strlen($value)-1] === '"') {
            $value = substr($value, 1, -1);
        } elseif (strlen($value) >= 2 && $value[0] === "'" && $value[strlen($value)-1] === "'") {
            $value = substr($value, 1, -1);
        }
        if (!getenv($key)) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Konfigurasi Database
// Mendukung environment variable dengan fallback ke nilai default
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', intval(getenv('DB_PORT') ?: '3307'));
define('DB_USER', getenv('DB_USER') ?: 'erapor_user');
define('DB_NAME', getenv('DB_NAME') ?: 'db_erapor');

// Load APP_KEY for decrypting DB_PASS
if (!defined('APP_KEY')) {
    $appKeyFile = __DIR__ . '/app_key.php';
    if (file_exists($appKeyFile)) {
        require_once $appKeyFile;
    } else {
        define('APP_KEY', '');
    }
}

// Decrypt DB_PASS if encrypted (format: enc:base64(iv::ciphertext))
$dbPassRaw = getenv('DB_PASS') ?: '';
if (strpos($dbPassRaw, 'enc:') === 0 && defined('APP_KEY')) {
    $encData = base64_decode(substr($dbPassRaw, 4));
    if ($encData !== false) {
        $parts = explode('::', $encData, 2);
        if (count($parts) === 2) {
            $decrypted = openssl_decrypt($parts[1], 'aes-256-cbc', hex2bin(APP_KEY), OPENSSL_RAW_DATA, $parts[0]);
            define('DB_PASS', $decrypted !== false ? $decrypted : $dbPassRaw);
        } else {
            define('DB_PASS', $dbPassRaw);
        }
    } else {
        define('DB_PASS', $dbPassRaw);
    }
} else {
    define('DB_PASS', $dbPassRaw);
}

// Error reporting — use exceptions in development, suppress in production
if (getenv('APP_ENV') === 'production') {
    mysqli_report(MYSQLI_REPORT_OFF);
} else {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
}
