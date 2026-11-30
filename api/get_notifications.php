<?php
require_once __DIR__ . '/../includes/auth.php';
// Semua role bisa akses notifikasi
require_once __DIR__ . '/../includes/notifications.php';
ensure_notification_table($conn);

// Rate limit — 30 req / 60 detik per user+IP
if (!check_rate_limit('api_notif', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

header('Content-Type: application/json');

$action = $_GET['action'] ?? 'list';

if ($action === 'list') {
    $user_id = $_SESSION['user_id'];
    $perPage = isset($_GET['perPage']) ? (int)$_GET['perPage'] : 10;
    $perPage = max(1, min(100, $perPage)); // clamp — cegah pagination tanpa batas
    $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

    $notifications = get_all_notifications($conn, $user_id, $perPage, $offset);
    $unread = get_unread_count($conn, $user_id);

    // Convert to array for JSON
    $notifArray = [];
    foreach ($notifications as $n) {
        $notifArray[] = $n;
    }

    echo json_encode([
        'success' => true,
        'notifications' => $notifArray,
        'unread' => $unread
    ]);
} elseif ($action === 'mark_read') {
    // POST only + CSRF — hindari perubahan state via GET
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit;
    }
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (empty($csrf) || !verify_csrf($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
        exit;
    }
    if (isset($_POST['id'])) {
        // Wajib scope ke user login — cegah IDOR
        mark_notification_read($conn, (int)$_POST['id'], (int)$_SESSION['user_id']);
        echo json_encode(['success' => true]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'id wajib']);
    }
} elseif ($action === 'mark_all_read') {
    // POST only + CSRF
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit;
    }
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (empty($csrf) || !verify_csrf($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true]);
}
?>