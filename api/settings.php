<?php
/**
 * Consolidated API Settings
 * Combines functionality from: set_gemini.php, set_groq.php
 */

require_once __DIR__ . '/../includes/auth.php';
require_admin();

// Rate limit — 5 req / 60 detik
if (!check_rate_limit('api_admin_settings', 5, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if (!isset($_SESSION['user_id']) || get_user_role() !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

// Hanya terima POST untuk semua aksi write
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $action = $_GET['action'] ?? '';
    if ($action !== '') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit();
    }
    // GET tanpa action = ambil current settings (read-only)
    $result = $conn->query("SELECT setting_value FROM settings WHERE setting_key='ai_provider'");
    $provider = ($result && $result->num_rows > 0) ? $result->fetch_object()->setting_value : 'gemini';
    echo json_encode(['success' => true, 'provider' => $provider]);
    exit();
}

// Verify CSRF untuk semua POST
check_csrf();

$action = $_POST['action'] ?? '';

// Whitelist provider yang diizinkan
$validProviders = ['gemini', 'groq', 'openai', 'together', 'deepgram'];

if ($action === 'save_provider') {
    $provider = $_POST['provider'] ?? '';
    if (!in_array($provider, $validProviders)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Provider tidak valid']);
        exit();
    }
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Gagal menyimpan pengaturan. Silakan coba lagi.']);
        exit();
    }
    $key = 'ai_provider';
    $stmt->bind_param("ss", $key, $provider);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true, 'message' => "Provider set to: $provider"]);
} elseif ($action === 'save_api_key') {
    $key = trim($_POST['key'] ?? '');
    $provider = $_POST['provider'] ?? 'gemini';
    if (!in_array($provider, $validProviders)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Provider tidak valid']);
        exit();
    }
    if (empty($key)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'API key tidak boleh kosong']);
        exit();
    }
    $settingKey = $provider . '_api_key';
    saveSetting($conn, $settingKey, $key);
    echo json_encode(['success' => true, 'message' => "API key saved for: $provider"]);
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Action tidak valid']);
}
?>
