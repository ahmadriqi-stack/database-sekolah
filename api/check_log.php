<?php
/**
 * Check PHP error log for KONTEN_DEBUG entries + direct DB test
 * Admin only — defense in depth (jangan andalkan .htaccess saja)
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_log', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo "Method not allowed. Gunakan POST.\n";
    exit();
}
check_csrf();

// Check PHP error log for KONTEN_DEBUG entries
$logFile = ini_get('error_log');
if (empty($logFile)) {
    $logFile = sys_get_temp_dir() . '/php_error.log';
}

echo "Error log: " . htmlspecialchars($logFile) . "\n\n";

if (file_exists($logFile)) {
    $lines = file($logFile, FILE_IGNORE_NEW_LINES);
    $debugLines = array_filter($lines, fn($l) => strpos($l, 'KONTEN_DEBUG') !== false || strpos($l, 'KONTEN_VERIFY') !== false || strpos($l, 'generate_perangkat') !== false);
    $debugLines = array_slice($debugLines, -20);
    if (!empty($debugLines)) {
        echo "=== Recent Debug Lines ===\n";
        foreach ($debugLines as $line) {
            echo htmlspecialchars($line) . "\n";
        }
    } else {
        echo "Tidak ada debug lines ditemukan.\n";
    }
} else {
    echo "Log file tidak ditemukan.\n";
}

// Direct check: buat data test
echo "\n=== Direct Test ===\n";

$testKonten = ['full_html' => '<h5>Test</h5><p>Ini test konten</p>'];
$testJson = json_encode($testKonten, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
echo "json_encode result type: " . gettype($testJson) . "\n";
echo "json_encode result: " . htmlspecialchars($testJson) . "\n\n";

// Try direct insert
$stmt = $conn->prepare("INSERT INTO perangkat_pembelajaran (mata_pelajaran, kelas, fase, tema, sub_tema, alokasi_waktu, jumlah_pertemuan, konten) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$mapel = 'Test';
$kelas = 7;
$fase = 'F';
$tema = 'Test Tema';
$subtema = '';
$waktu = 2;
$pertemuan = 1;
$stmt->bind_param('sissssii', $mapel, $kelas, $fase, $tema, $subtema, $waktu, $pertemuan, $testJson);

if ($stmt->execute()) {
    $newId = $stmt->insert_id;
    echo "Insert OK! ID: $newId\n";
    $vstmt = $conn->prepare("SELECT LENGTH(konten) as kl, SUBSTRING(konten, 1, 200) as kp FROM perangkat_pembelajaran WHERE id = ?");
    $vstmt->bind_param('i', $newId);
    $vstmt->execute();
    $vrow = $vstmt->get_result()->fetch_assoc();
    $vstmt->close();
    echo "Verify: length={$vrow['kl']} preview=" . htmlspecialchars($vrow['kp']) . "\n";
    // Clean up test data
    $dstmt = $conn->prepare("DELETE FROM perangkat_pembelajaran WHERE id = ?");
    $dstmt->bind_param('i', $newId);
    $dstmt->execute();
    $dstmt->close();
    echo "Test data cleaned up.\n";
} else {
    echo "Insert FAILED: " . $conn->error . "\n";
}
$stmt->close();

audit_log($conn, 'CHECK_LOG', 'Debug log + DB test');
?>
