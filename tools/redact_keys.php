<?php
/**
 * Redact API keys dari .claude/settings.local.json
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php tools/redact_keys.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$file = dirname(__DIR__) . '/.claude/settings.local.json';

if (!file_exists($file)) {
    echo "File tidak ditemukan: $file\n";
    exit(1);
}

$content = file_get_contents($file);
$original = $content;

// Redact Groq API keys (gsk_...)
$content = preg_replace('/gsk_[a-zA-Z0-9]{20,}/', '[REDACTED]', $content);

// Redact Deepgram-style keys (8353b644...)
$content = preg_replace('/8353b644[a-f0-9]{20,}/', '[REDACTED]', $content);

// Redact Gemini-style keys (AQ.Ab...)
$content = preg_replace('/AQ\.[a-zA-Z0-9_-]{20,}/', '[REDACTED]', $content);

// Redact generic long hex strings that look like keys (32+ hex chars in quotes)
$content = preg_replace('/"([a-f0-9]{32,})"/', '"[REDACTED]"', $content);

// Redact passwords in URLs (password=xxx)
$content = preg_replace('/password=[a-zA-Z0-9!@#$%^&*]{4,}/', 'password=[REDACTED]', $content);

if ($content === $original) {
    echo "Tidak ada perubahan — semua sudah bersih.\n";
} else {
    file_put_contents($file, $content);
    $changes = substr_count($original, 'gsk_') + substr_count($original, '8353b644') + substr_count($original, 'AQ.');
    echo "✅ Secrets berhasil di-redact dari settings.local.json\n";
    echo "File: $file\n";
}
