<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Verifikasi file yang terdeteksi berbahaya
 * Cek apakah benar PHP code atau false positive dari binary JPEG
 */

$uploadDir = dirname(__DIR__) . '/uploads/guru';

echo "=== Verifikasi File Guru Uploads ===\n\n";

$files = glob($uploadDir . '/*.jpg');
foreach ($files as $file) {
    $name = basename($file);
    $size = filesize($file);
    $content = file_get_contents($file);

    // Cari pattern PHP
    $patterns = [
        ['name' => '<?php', 'found' => false],
        ['name' => '<?=', 'found' => false],
        ['name' => 'eval(', 'found' => false],
        ['name' => 'base64_decode(', 'found' => false],
        ['name' => '<script', 'found' => false],
    ];

    foreach ($patterns as &$p) {
        $pos = stripos($content, $p['name']);
        if ($pos !== false) {
            $p['found'] = true;
            // Tampilkan konteks di sekitar match
            $start = max(0, $pos - 20);
            $end = min(strlen($content), $pos + 40);
            $context = substr($content, $start, $end - $start);
            $p['context'] = $context;
            $p['position'] = $pos;
        }
    }

    echo "📄 $name ($size bytes)\n";
    foreach ($patterns as $p) {
        if ($p['found']) {
            echo "   ⚠️  Found: {$p['name']} at position {$p['position']}\n";
        }
    }

    // Cek apakah file ini valid JPEG
    $handle = fopen($file, 'rb');
    $header = fread($handle, 4);
    fclose($handle);
    $hexHeader = bin2hex($header);
    $isJpeg = (substr($hexHeader, 0, 4) === 'ffd8');
    echo "   📸 Valid JPEG header: " . ($isJpeg ? 'YES' : 'NO') . "\n";

    // Cek semua match di konten
    $allMatches = [];
    if (preg_match_all('/<\?php|<\?=|eval\s*\(|base64_decode\s*\(/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as $m) {
            $allMatches[] = ['match' => $m[0], 'pos' => $m[1]];
        }
    }

    if (!empty($allMatches)) {
        echo "   🔍 Detail matches:\n";
        foreach ($allMatches as $m) {
            $start = max(0, $m['pos'] - 10);
            $end = min(strlen($content), $m['pos'] + 30);
            $ctx = substr($content, $start, $end - $start);
            echo "      \"{$m['match']}\" at offset {$m['pos']}\n";
            // Tampilkan hex konteks
            $hexCtx = bin2hex(substr($content, $start, min(30, $end - $start)));
            echo "      Hex: $hexCtx\n";
        }
    }

    echo "\n";
}

// Cek apakah semua file identical
echo "=== Cek Kesamaan File ===\n";
$hashes = [];
foreach ($files as $file) {
    $hashes[md5_file($file)] = $hashes[md5_file($file)] ?? [];
    $hashes[md5_file($file)][] = basename($file);
}

foreach ($hashes as $hash => $fileList) {
    if (count($fileList) > 1) {
        echo "⚠️ " . count($fileList) . " file identical (MD5: $hash):\n";
        foreach ($fileList as $f) echo "   - $f\n";
    }
}
