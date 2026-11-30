<?php
/**
 * Migrasi tabel PSTS (sekali jalan)
 * - CLI:  php database/migrate_psts.php
 * - Web:  hanya jika folder database diizinkan; default .htaccess menolak HTTP
 * Skema kanonik: database/create_psts_table.sql
 * Halaman psts juga auto-create via includes/psts_schema.php
 */
$isCli = (php_sapi_name() === 'cli');

if ($isCli) {
    require_once __DIR__ . '/../koneksi.php';
    require_once __DIR__ . '/../includes/helpers.php';
} else {
    require_once __DIR__ . '/../includes/auth.php';
    require_admin();
}

require_once __DIR__ . '/../includes/psts_schema.php';

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

ensure_psts_tables($conn);

$tables = ['psts', 'psts_detail'];
$ok = true;
foreach ($tables as $t) {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->bind_param('s', $t);
    $stmt->execute();
    $c = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
    $line = ($c > 0 ? "[OK]   " : "[FAIL] ") . "Tabel `$t`";
    if ($c <= 0) $ok = false;
    echo $line . "\n";
}

if (!$isCli && isset($_SESSION['user_id'])) {
    audit_log($conn, 'MIGRATE_PSTS', 'Ensure psts tables');
}

echo $ok ? "\nMigrasi PSTS selesai.\n" : "\nMigrasi PSTS BELUM lengkap.\n";
exit($ok ? 0 : 1);
?>
