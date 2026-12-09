<?php
/**
 * Backup & Restore Database Page
 */
$page_title = 'Backup Database';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if (get_user_role() !== 'admin') {
    set_flash('danger', 'Anda tidak memiliki akses!');
    redirect(base_url('/index.php'));
}

$message = '';
$error = '';

// Handle backup (POST only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'backup') {
    check_csrf();
    $tables = $_POST['tables'] ?? '';
    $conn->real_query("FLUSH TABLES");

    // Get all tables if not specified or 'all'
    if (empty($tables) || $tables === 'all') {
        $allTables = $conn->query("SHOW TABLES");
        $tableList = [];
        while ($t = $allTables->fetch_row()) $tableList[] = $t[0];
    } else {
        // Hanya izinkan nama tabel alfanumerik + underscore
        $tableList = array_filter(array_map('trim', explode(',', $tables)), function($t) {
            return preg_match('/^[a-zA-Z0-9_]+$/', $t);
        });
    }

    $backup = "-- e-Rapo Backup\n";
    $backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $backup .= "-- Database: db_erapor\n\n";

    foreach ($tableList as $table) {
        $table = trim($table);
        // Validasi nama tabel — hanya huruf, angka, underscore yang diizinkan
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            continue; // Skip tabel dengan nama tidak valid
        }
        $backup .= "\n-- --------------------------------------------------------\n";
        $backup .= "-- Table structure for table `$table`\n";
        $backup .= "-- --------------------------------------------------------\n\n";

        $structure = $conn->query("SHOW CREATE TABLE `$table`")->fetch_assoc();
        if (!$structure) continue;
        $backup .= $structure['Create Table'] . ";\n\n";

        $rows = $conn->query("SELECT * FROM `$table`");
        if ($rows->num_rows > 0) {
            $backup .= "-- --------------------------------------------------------\n";
            $backup .= "-- Dumping data for table `$table`\n";
            $backup .= "-- --------------------------------------------------------\n\n";

            $columns = $conn->query("SHOW COLUMNS FROM `$table`");
            $colNames = [];
            while ($c = $columns->fetch_assoc()) $colNames[] = $c['Field'];
            $colList = implode('`,`', $colNames);

            while ($row = $rows->fetch_assoc()) {
                $values = [];
                // Redact API keys in settings table
                $isSensitive = ($table === 'settings' && isset($row['setting_key']) && strpos($row['setting_key'], '_api_key') !== false);
                foreach ($colNames as $cn) {
                    $val = $row[$cn] ?? null;
                    if ($isSensitive && $cn === 'setting_value') {
                        $val = '[REDACTED]';
                    }
                    if ($val === null) {
                        $values[] = 'NULL';
                    } elseif (is_numeric($val)) {
                        $values[] = $val;
                    } else {
                        $values[] = "'" . $conn->real_escape_string($val) . "'";
                    }
                }
                $backup .= "INSERT INTO `$table` (`$colList`) VALUES (" . implode(',', $values) . ");\n";
            }
            $backup .= "\n";
        }
    }

    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="erapor-backup-' . date('Y-m-d-H-i-s') . '.sql"');
    echo $backup;
    exit;
}

// Handle restore
if (isset($_POST['restore'])) {
    check_csrf();
    if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['sql'];
        $ext = strtolower(pathinfo($_FILES['backup_file']['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['backup_file']['tmp_name']);
        $allowedMime = ['text/plain', 'application/sql', 'text/x-sql', 'application/x-sql'];
        if (!in_array($ext, $allowed)) {
            $error = 'Hanya file .sql yang diizinkan!';
        } elseif ($_FILES['backup_file']['size'] > 52428800) { // Max 50MB
            $error = 'File terlalu besar! Maksimal 50MB.';
        } elseif (!in_array($mime, $allowedMime)) {
            $error = 'Tipe file tidak valid! Hanya file SQL yang diizinkan.';
        } else {
            $content = file_get_contents($_FILES['backup_file']['tmp_name']);
            if (!empty($content)) {
                // Hapus komentar SQL (baris yang dimulai dengan --)
                $lines = explode("\n", $content);
                $cleanLines = [];
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    // Skip komentar SQL
                    if (strpos($trimmed, '--') === 0) continue;
                    $cleanLines[] = $line;
                }
                $content = implode("\n", $cleanLines);

                // Split into queries
                $queries = array_filter(array_map('trim', explode(';', $content)));
                $executed = 0;
                $skipped = 0;

                // Hanya izinkan INSERT INTO — restore aman (data rows, bukan schema)
                $allowedPrefixes = ['INSERT INTO'];

                // Blokir statement berbahaya
                $dangerousPatterns = [
                    '/\bDROP\s+TABLE\b/i',
                    '/\bDROP\s+DATABASE\b/i',
                    '/\bTRUNCATE\b/i',
                    '/\bDELETE\s+FROM\b/i',
                    '/\bUPDATE\s+\w+\s+SET\b/i',
                    '/\bGRANT\b/i',
                    '/\bREVOKE\b/i',
                    '/\bLOAD\s+DATA\b/i',
                    '/\bINTO\s+(OUTFILE|DUMPFILE)\b/i',
                    '/\bSET\s+PASSWORD\b/i',
                    '/\bCREATE\s+USER\b/i',
                    '/\bDROP\s+USER\b/i',
                    '/\bFLUSH\b/i',
                ];

                // Daftar tabel valid di DB (whitelist)
                $validTables = [];
                $tr = $conn->query('SHOW TABLES');
                if ($tr) { while ($r = $tr->fetch_row()) { $validTables[$r[0]] = true; } }

                $conn->begin_transaction();
                foreach ($queries as $query) {
                    $upperQuery = strtoupper(trim($query));
                    if (empty($query)) continue;

                    // Cek prefix yang diizinkan
                    $isAllowed = false;
                    foreach ($allowedPrefixes as $prefix) {
                        if (strpos($upperQuery, $prefix) === 0) {
                            $isAllowed = true;
                            break;
                        }
                    }
                    if (!$isAllowed) {
                        $skipped++;
                        continue;
                    }

                    // Hanya izinkan INSERT ... VALUES; jangan eksekusi SELECT/subquery atau komentar terselubung.
                    if (preg_match('/\bSELECT\b|\/\*|\*\//i', $query) || !preg_match('/^INSERT\s+INTO\s+`?([A-Za-z0-9_]+)`?\s*(?:\([^;]*\))?\s+VALUES\s*\(/i', $query, $tm)) {
                        $skipped++;
                        continue;
                    }
                    $targetTable = $tm[1] ?? '';
                    if (!isset($validTables[$targetTable])) {
                        $skipped++;
                        continue;
                    }
                    $isDangerous = false;
                    foreach ($dangerousPatterns as $pattern) {
                        if (preg_match($pattern, $query)) {
                            $isDangerous = true;
                            break;
                        }
                    }
                    if ($isDangerous) {
                        $skipped++;
                        continue;
                    }

                    if ($conn->query($query)) {
                        $executed++;
                    } else {
                        $conn->rollback();
                        error_log("Backup restore error: " . $conn->error);
                        $error = "Gagal restore data. Silakan coba lagi.";
                        break;
                    }
                }
                if (empty($error)) {
                    $conn->commit();
                    $msgParts = ["Restore berhasil! $executed query dieksekusi."];
                    if ($skipped > 0) {
                        $msgParts[] = "$skipped query dilewati (tidak diizinkan/diabaikan).";
                    }
                    $message = implode(' ', $msgParts);
                    audit_log($conn, 'DB_RESTORE', "Restored backup file: $executed executed, $skipped skipped");
                }
            } else {
                $error = 'File kosong!';
            }
        }
    } else {
        $error = 'Silakan pilih file backup!';
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/settings/database.php') ?>">Database Manager</a></li>
        <li class="breadcrumb-item active">Backup & Restore</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-stack me-2"></i>Backup & Restore Database</h4>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-1"></i> <?= e($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-3">
    <!-- Backup Card -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-bold">
                <i class="bi bi-download me-2"></i>Backup Database
            </div>
            <div class="card-body">
                <p class="text-muted small">Download seluruh database sebagai file SQL.</p>
                <form method="POST" onsubmit="return confirm('Backup semua tabel?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="backup">
                    <button type="submit" class="btn btn-primary w-100 mb-2">
                        <i class="bi bi-cloud-download me-1"></i> Backup Semua Tabel
                    </button>
                </form>
                <div class="mt-3">
                    <details>
                        <summary class="btn btn-outline-secondary btn-sm cursor-pointer">Pilih Tabel Tertentu</summary>
                        <div class="mt-2">
                            <form method="POST" onsubmit="return confirm('Backup tabel utama?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="backup">
                                <input type="hidden" name="tables" value="siswa,guru,nilai,rombel,absensi_siswa,surat,mapel">
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                    <i class="bi bi-table me-1"></i> Backup Tabel Utama
                                </button>
                            </form>
                        </div>
                    </details>
                </div>
            </div>
        </div>
    </div>

    <!-- Restore Card -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-bold">
                <i class="bi bi-upload me-2"></i>Restore Database
            </div>
            <div class="card-body">
                <p class="text-muted small">Upload file SQL untuk mengembalikan database.</p>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="restore" value="1">
                    <div class="mb-3">
                        <label class="form-label">File Backup (.sql)</label>
                        <input type="file" name="backup_file" class="form-control" accept=".sql" required>
                    </div>
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-upload me-1"></i> Restore
                    </button>
                </form>
                <div class="alert alert-warning mt-3" style="font-size:0.8rem;">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    <strong>Peringatan:</strong> Restore akan menambah data. Pastikan backup kompatibel!
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>