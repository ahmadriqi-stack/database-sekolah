<?php
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/helpers.php';

// Cek apakah user sudah login
if (!is_logged_in()) {
    // API/JSON → 401 JSON (bukan redirect HTML login)
    if (function_exists('is_api_request') && is_api_request()) {
        if (!headers_sent()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'error' => 'Unauthenticated',
            'message' => 'Silakan login terlebih dahulu.',
        ]);
        exit;
    }
    redirect(base_url('/login.php'));
}

// Sliding expiration: perpanjang cookie session setiap request selama user aktif
if (is_logged_in() && session_status() === PHP_SESSION_ACTIVE) {
    $params = session_get_cookie_params();
    setcookie(session_name(), session_id(), time() + 28800, $params['path'], $params['domain'] ?? '', $params['secure'] ?? false, true);
}

// Revalidasi sesi (throttle 60 dtk): role/status terbaru dari DB.
// DB gagal → jangan matikan sesi (try/catch).
if (is_logged_in() && isset($conn) && $conn instanceof mysqli) {
    $now = time();
    if (empty($_SESSION['revalidate_at']) || $now - (int)$_SESSION['revalidate_at'] >= 60) {
        $_SESSION['revalidate_at'] = $now;
        try {
            $uid = (int)($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare("SELECT status, role FROM users WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $uid);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row || ($row['status'] ?? '') !== 'aktif') {
                    $_SESSION = [];
                    session_destroy();
                    if (function_exists('is_api_request') && is_api_request()) {
                        if (!headers_sent()) {
                            http_response_code(401);
                            header('Content-Type: application/json; charset=utf-8');
                        }
                        echo json_encode([
                            'success' => false,
                            'error' => 'Unauthenticated',
                            'message' => 'Sesi tidak valid. Silakan login ulang.',
                        ]);
                        exit;
                    }
                    redirect(base_url('/login.php'));
                    exit;
                }
                if ($row && ($row['role'] ?? '') !== ($_SESSION['user_role'] ?? '')) {
                    $_SESSION['user_role'] = $row['role'];
                }
            }
        } catch (Throwable $e) {
            error_log('revalidate_sesi: ' . $e->getMessage());
        }
    }
}

// Role-based access control functions
function require_role($roles) {
    if (!is_array($roles)) $roles = [$roles];
    $userRole = get_user_role();
    if (!in_array($userRole, $roles)) {
        if (function_exists('is_api_request') && is_api_request()) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'error' => 'Forbidden',
                'message' => 'Anda tidak memiliki akses ke resource ini.',
            ]);
            exit;
        }
        set_flash('danger', 'Anda tidak memiliki akses ke halaman ini.');
        redirect(base_url('/index.php'));
        exit;
    }
}

function require_admin() {
    require_role(['admin']);
}

function require_guru_or_admin() {
    require_role(['admin', 'guru']);
}

function require_read_or_write() {
    require_role(['admin', 'guru', 'demo']);
}

// Akun demo hanya boleh GET. Blokir semua mutasi dari role demo.
if (($_SESSION['user_role'] ?? '') === 'demo' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    http_response_code(403);
    echo 'Akun demo hanya dapat melihat data. Perubahan tidak diizinkan.';
    exit;
}

// Log page access — hanya sekali per page per session (hemat audit I/O)
if (isset($_SESSION['user_id'])) {
    $page = basename($_SERVER['SCRIPT_NAME']);
    $pvKey = 'pv_logged_' . $page;
    if (empty($_SESSION[$pvKey])) {
        $_SESSION[$pvKey] = true;
        audit_log($conn, 'PAGE_VIEW', $page);
    }
}

// Handle logout logging
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    audit_log($conn, 'LOGOUT', 'User: ' . ($_SESSION['user_username'] ?? ''));
}
