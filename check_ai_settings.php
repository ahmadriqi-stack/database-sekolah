<?php
/**
 * Dump AI settings (admin only)
 */
require_once __DIR__ . '/includes/auth.php';
require_admin();

header('Content-Type: text/plain; charset=utf-8');

echo "=== AI SETTINGS ===\n";
$res = $conn->query("SELECT * FROM settings WHERE setting_key LIKE '%ai%' OR setting_key LIKE '%gemini%' OR setting_key LIKE '%groq%' OR setting_key LIKE '%deepgram%' OR setting_key LIKE '%openai%'");
while ($r = $res->fetch_assoc()) {
    $val = $r['setting_value'] ?? '';
    // Jangan tampilkan nilai penuh API key
    $display = is_encrypted($val) ? '[ENCRYPTED]' : (strlen($val) > 20 ? substr($val, 0, 20) . '...' : $val);
    echo htmlspecialchars($r['setting_key']) . " = " . htmlspecialchars($display) . "\n";
}
?>
