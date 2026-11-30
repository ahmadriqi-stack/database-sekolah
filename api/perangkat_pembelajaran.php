<?php
/**
 * Redirect to ai.php with generate_perangkat_pembelajaran action
 * Kept for backward compatibility
 */
require_once __DIR__ . '/../includes/auth.php';
require_guru_or_admin();
header('Location: ' . base_url('/api/ai.php?action=generate_perangkat_pembelajaran'));
exit();
?>
