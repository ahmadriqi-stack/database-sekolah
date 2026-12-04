<?php
/**
 * Redirect to ai.php with generate_perangkat_pembelajaran action
 * Kept for backward compatibility
 */
require_once __DIR__ . '/../includes/auth.php';
require_guru_or_admin();

if (!check_rate_limit('api_perangkat_redirect', 30, 60)) {
    http_response_code(429);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

header('Location: ' . base_url('/api/ai.php?action=generate_perangkat_pembelajaran'));
exit();
