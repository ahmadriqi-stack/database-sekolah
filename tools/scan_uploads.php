<?php
/**
 * Security Scanner: Scan semua file di uploads/ directory
 * Cek MIME type asli, ukuran, dan potensi file berbahaya
 *
 * CLI ONLY — jangan diekspos via web.
 * Jalankan: php tools/scan_uploads.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$uploadDir = dirname(__DIR__) . '/uploads';
$dangerousMimes = [
    'application/x-httpd-php',
    'application/x-php',
    'text/x-php',
    'application/x-executable',
    'application/x-msdos-program',
    'application/x-msdownload',
    'text/x-perl',
    'text/x-python',
    'application/x-sh',
    'text/x-shellscript',
    'application/x-bat',
    'text/html',
    'application/javascript',
    'text/javascript',
];

$stats = [
    'total' => 0,
    'safe' => 0,
    'warning' => 0,
    'danger' => 0,
];

$allFiles = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($uploadDir, RecursiveDirectoryIterator::SKIP_DOTS)
);

echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║        🔒 UPLOAD FILE SECURITY SCANNER — e-Rapor           ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

echo "📂 Scanning: $uploadDir\n\n";

// Whitelist: ekstensi yang diizinkan di uploads/
$allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'pdf'];

foreach ($allFiles as $file) {
    if ($file->isDir()) continue;
    if ($file->getFilename() === '.htaccess' || $file->getFilename() === 'index.html') continue;

    $stats['total']++;
    $path = $file->getPathname();
    $relPath = str_replace(dirname(__DIR__) . '/', '', $path);
    $ext = strtolower($file->getExtension());
    $size = $file->getSize();
    $sizeKB = round($size / 1024, 1);

    // Check MIME type using finfo
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $path);
    finfo_close($finfo);

    // Check actual file content (magic bytes)
    $handle = fopen($path, 'rb');
    $header = fread($handle, 8);
    fclose($handle);
    $hexHeader = bin2hex($header);

    $status = '✅ SAFE';
    $issues = [];

    // 1. Check if MIME is dangerous
    if (in_array($mime, $dangerousMimes)) {
        $status = '🔴 DANGEROUS';
        $issues[] = "MIME type berbahaya: $mime";
        $stats['danger']++;
    } else {
        $stats['safe']++;
    }

    // 2. Check if extension matches MIME
    $extMimeMap = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'svg'  => ['image/svg+xml'],
        'pdf'  => ['application/pdf'],
    ];

    if (isset($extMimeMap[$ext])) {
        if (!in_array($mime, $extMimeMap[$ext])) {
            $status = '⚠️ WARNING';
            $issues[] = "MIME mismatch: .$ext tapi MIME='$mime'";
            $stats['warning']++;
            if ($status !== '🔴 DANGEROUS') $stats['safe']--;
        }
    } elseif (!in_array($ext, $allowedExts)) {
        $status = '⚠️ WARNING';
        $issues[] = "Ekstensi tidak dikenal: .$ext";
        $stats['warning']++;
        if ($status !== '🔴 DANGEROUS') $stats['safe']--;
    }

    // 3. Check magic bytes
    $magicBytes = [
        'jpg'  => ['ffd8ff'],
        'jpeg' => ['ffd8ff'],
        'png'  => ['89504e47'],
        'gif'  => ['47494638'],
        'webp' => ['52494646'],
        'svg'  => ['3c3f786d', '3c737667'], // <?xml or <svg
        'pdf'  => ['25504446'], // %PDF
    ];

    if (isset($magicBytes[$ext])) {
        $found = false;
        foreach ($magicBytes[$ext] as $magic) {
            if (strpos($hexHeader, $magic) === 0) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $status = '⚠️ WARNING';
            $issues[] = "Magic bytes tidak cocok untuk .$ext (header: $hexHeader)";
            $stats['warning']++;
        }
    }

    // 4. Check for double extensions (e.g., image.php.jpg)
    $filename = $file->getFilename();
    $parts = explode('.', $filename);
    if (count($parts) > 2) {
        $innerExts = array_slice($parts, 1, -1);
        foreach ($innerExts as $innerExt) {
            if (in_array(strtolower($innerExt), ['php', 'phtml', 'php5', 'pht', 'cgi', 'pl', 'py', 'sh', 'bat', 'hta'])) {
                $status = '🔴 DANGEROUS';
                $issues[] = "Double extension berbahaya: .$innerExt dalam $filename";
                $stats['danger']++;
                $stats['safe']--;
            }
        }
    }

    // 5. Check for PHP content in image files (exact patterns only, avoid binary false positives)
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
        $content = file_get_contents($path);
        // Use word-boundary and exact tags only — binary JPEG data often contains stray <? bytes
        if (preg_match('/<\?php\b|<\?=\s|[<]script\b/i', $content)) {
            $status = '🔴 DANGEROUS';
            $issues[] = "Kode PHP/Script tersembunyi ditemukan dalam file gambar!";
            $stats['danger']++;
            $stats['safe']--;
        }
    }

    // Output
    $color = match(true) {
        str_contains($status, 'DANGEROUS') => "\033[31m", // red
        str_contains($status, 'WARNING')   => "\033[33m", // yellow
        default                             => "\033[32m", // green
    };
    $reset = "\033[0m";

    echo "$color$status$reset  $relPath\n";
    echo "     📁 Size: {$sizeKB}KB | 📋 MIME: $mime | 🔤 Ext: .$ext\n";

    if (!empty($issues)) {
        foreach ($issues as $issue) {
            echo "     ⛔ $issue\n";
        }
    }
    echo "\n";
}

// Summary
echo "══════════════════════════════════════════════════════════════\n";
echo "📊 RINGKASAN SCAN\n";
echo "══════════════════════════════════════════════════════════════\n";
echo "📁 Total files scanned: {$stats['total']}\n";
echo "✅ Safe:               {$stats['safe']}\n";
echo "⚠️  Warnings:          {$stats['warning']}\n";
echo "🔴 Dangerous:         {$stats['danger']}\n";
echo "\n";

if ($stats['danger'] > 0) {
    echo "🔴🔴🔴 ADA FILE BERBAHAYA! Segera hapus file yang terdeteksi! 🔴🔴🔴\n";
} elseif ($stats['warning'] > 0) {
    echo "⚠️ Ada file yang perlu diperiksa manual.\n";
} else {
    echo "✅ Semua file aman!\n";
}
