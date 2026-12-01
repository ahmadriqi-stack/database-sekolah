<?php
/**
 * Fix AI Provider - Set to Groq
 * Buka: http://localhost:8080/siswa/api/fix_provider.php
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'Metode tidak diizinkan. Gunakan POST.']);
    exit();
}
check_csrf();
// $conn dari auth.php → koneksi.php

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_provider_fix', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

echo "=== FIX AI PROVIDER ===\n\n";

// Check current
$current = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key = 'ai_provider'")->fetch_assoc();
echo "Current provider: " . ($current['setting_value'] ?? 'NOT SET') . "\n";

// Fix to groq
$conn->query("UPDATE settings SET setting_value = 'groq' WHERE setting_key = 'ai_provider'");
$affected = $conn->affected_rows;
echo "Updated to 'groq': " . ($affected >= 0 ? 'OK' : 'FAILED') . "\n";

// Verify
$fixed = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'ai_provider'")->fetch_assoc();
echo "New provider: " . $fixed['setting_value'] . "\n\n";

$conn->close();
echo "âœ… Provider fixed! Silakan coba generate ulang.\n";
?>
