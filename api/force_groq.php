<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_groq_force', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

// Force provider to groq
$conn->query("UPDATE settings SET setting_value = 'groq' WHERE setting_key = 'ai_provider'");

// Verify
$result = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key = 'ai_provider'");
$row = $result->fetch_assoc();

echo "Provider: " . $row['setting_value'] . "\n";

if ($row['setting_value'] === 'groq') {
    echo "OK - Provider sudah Groq\n";
} else {
    echo "ERROR\n";
}
?>
