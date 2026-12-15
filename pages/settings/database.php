<?php
$page_title = 'Database Manager';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Hanya admin yang boleh akses Database Manager
if (get_user_role() !== 'admin') {
    set_flash('danger', 'Anda tidak memiliki akses ke Database Manager!');
    redirect(base_url('/index.php'));
}

$message = '';
$error = '';
$action = $_GET['action'] ?? 'tables';
$table = $_GET['table'] ?? '';
$row_id = $_GET['id'] ?? '';

// Validasi action yang diizinkan
$allowedActions = ['tables', 'browse', 'edit', 'insert', 'query'];
if (!in_array($action, $allowedActions)) {
    $action = 'tables';
}

// Validasi nama tabel
if (!empty($table) && !validate_table_name($table)) {
    $error = "Nama tabel tidak valid!";
    $action = 'tables';
    $table = '';
}

// Fungsi untuk log aktivitas database
function log_db_activity($conn, $action, $details) {
    $user_id = $_SESSION['user_id'] ?? 0;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    try {
        $stmt = $conn->prepare("INSERT INTO audit_log (user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($stmt) {
            $stmt->bind_param("isss", $user_id, $action, $details, $ip);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log("audit_log skip: " . $e->getMessage());
    }
}

// Fungsi untuk validasi nama tabel (hanya karakter aman)
function validate_table_name($table) {
    return preg_match('/^[a-zA-Z0-9_]+$/', $table);
}

// Fungsi untuk validasi nama kolom
function validate_column_name($column) {
    return preg_match('/^[a-zA-Z0-9_]+$/', $column);
}

// Semua aksi POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $postAction = $_POST['db_action'] ?? '';

    // ---- EDIT ROW ----
    if ($postAction === 'edit_row') {
        $tbl = $_POST['table'] ?? '';
        $id_col = $_POST['id_column'] ?? '';
        $id_val = $_POST['id_value'] ?? '';
        $fields = $_POST['fields'] ?? [];

        // Validasi nama tabel dan kolom
        if (!validate_table_name($tbl) || !validate_column_name($id_col)) {
            $error = "Nama tabel atau kolom tidak valid!";
        } else {
            // Bangun query dengan prepared statement
            $setParts = [];
            $params = [];
            $types = '';

            foreach ($fields as $col => $val) {
                if (!validate_column_name($col)) continue;
                $setParts[] = "`$col` = ?";
                $params[] = $val;
                $types .= 's';
            }

            if (empty($setParts)) {
                $error = "Tidak ada kolom yang diupdate!";
            } else {
                $sql = "UPDATE `$tbl` SET " . implode(', ', $setParts) . " WHERE `$id_col` = ?";
                $params[] = $id_val;
                $types .= 's';

                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param($types, ...$params);
                    if ($stmt->execute()) {
                        log_db_activity($conn, 'EDIT_ROW', "Table: $tbl, ID: $id_val");
                        $message = "Baris berhasil diupdate!";
                        $action = 'browse';
                        $table = $tbl;
                    } else {
                        $error = "Gagal update data!";
                    }
                    $stmt->close();
                } else {
                    $error = "Gagal mempersiapkan query!";
                }
            }
        }
    }

    // ---- INSERT ROW ----
    if ($postAction === 'insert_row') {
        $tbl = $_POST['table'] ?? '';
        $fields = $_POST['fields'] ?? [];

        if (!validate_table_name($tbl)) {
            $error = "Nama tabel tidak valid!";
        } else {
            $cols = [];
            $placeholders = [];
            $params = [];
            $types = '';

            foreach ($fields as $col => $val) {
                if (!validate_column_name($col)) continue;

                if ($val === '' && isset($_POST['null_fields'][$col])) {
                    $cols[] = "`$col`";
                    $placeholders[] = "NULL";
                } else {
                    $cols[] = "`$col`";
                    $placeholders[] = "?";
                    $params[] = $val;
                    $types .= 's';
                }
            }

            if (empty($cols)) {
                $error = "Tidak ada kolom yang diisi!";
            } else {
                $sql = "INSERT INTO `$tbl` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    if (!empty($params)) {
                        $stmt->bind_param($types, ...$params);
                    }
                    if ($stmt->execute()) {
                        log_db_activity($conn, 'INSERT_ROW', "Table: $tbl, New ID: " . $conn->insert_id);
                        $message = "Baris baru berhasil ditambahkan!";
                        $action = 'browse';
                        $table = $tbl;
                    } else {
                        $error = "Gagal menambahkan data!";
                    }
                    $stmt->close();
                } else {
                    $error = "Gagal mempersiapkan query!";
                }
            }
        }
    }

    // ---- DELETE ROW ----
    if ($postAction === 'delete_row') {
        $tbl = $_POST['table'] ?? '';
        $id_col = $_POST['id_column'] ?? '';
        $id_val = $_POST['id_value'] ?? '';

        if (!validate_table_name($tbl) || !validate_column_name($id_col)) {
            $error = "Nama tabel atau kolom tidak valid!";
        } else {
            $sql = "DELETE FROM `$tbl` WHERE `$id_col` = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("s", $id_val);
                if ($stmt->execute()) {
                    log_db_activity($conn, 'DELETE_ROW', "Table: $tbl, ID: $id_val");
                    $message = "Baris berhasil dihapus!";
                    $action = 'browse';
                    $table = $tbl;
                } else {
                    $error = "Gagal menghapus data!";
                }
                $stmt->close();
            } else {
                $error = "Gagal mempersiapkan query!";
            }
        }
    }

    // ---- DELETE MULTIPLE ----
    if ($postAction === 'delete_multi') {
        $tbl = $_POST['table'] ?? '';
        $id_col = $_POST['id_column'] ?? '';
        $ids = $_POST['row_ids'] ?? [];

        if (!validate_table_name($tbl) || !validate_column_name($id_col)) {
            $error = "Nama tabel atau kolom tidak valid!";
        } else {
            $deleted = 0;
            $sql = "DELETE FROM `$tbl` WHERE `$id_col` = ?";
            $stmt = $conn->prepare($sql);

            if ($stmt) {
                foreach ($ids as $id_val) {
                    $stmt->bind_param("s", $id_val);
                    if ($stmt->execute() && $stmt->affected_rows > 0) {
                        $deleted++;
                    }
                }
                $stmt->close();

                log_db_activity($conn, 'DELETE_MULTI', "Table: $tbl, Deleted: $deleted rows");
                $message = "$deleted baris berhasil dihapus!";
                $action = 'browse';
                $table = $tbl;
            } else {
                $error = "Gagal mempersiapkan query!";
            }
        }
    }

    // ---- INLINE EDIT (AJAX) ----
    if ($postAction === 'inline_edit') {
        check_csrf();
        header('Content-Type: text/plain');
        $tbl = $_POST['table'] ?? '';
        $id_col = $_POST['id_column'] ?? '';
        $id_val = $_POST['id_value'] ?? '';
        $field = $_POST['field'] ?? '';
        $value = $_POST['value'] ?? '';

        if (!validate_table_name($tbl) || !validate_column_name($id_col) || !validate_column_name($field)) {
            http_response_code(400);
            echo 'INVALID_NAMES';
            exit;
        }

        $stmt = $conn->prepare("UPDATE `$tbl` SET `$field` = ? WHERE `$id_col` = ?");
        if ($stmt) {
            $stmt->bind_param("ss", $value, $id_val);
            if ($stmt->execute()) {
                log_db_activity($conn, 'INLINE_EDIT', "Table: $tbl, ID: $id_val, Field: $field");
                echo 'OK';
            } else {
                http_response_code(500);
                echo 'EXEC_FAILED';
            }
            $stmt->close();
        } else {
            http_response_code(500);
            echo 'PREPARE_FAILED';
        }
        exit;
    }

    // ---- RUN SQL (Hanya SELECT) ----
    if ($postAction === 'run_sql') {
        $sql = trim($_POST['sql_query'] ?? '');
        if (empty($sql)) {
            $error = 'SQL query kosong!';
        } else {
            // Hanya izinkan SELECT, SHOW, DESCRIBE, EXPLAIN
            $allowedPrefixes = ['SELECT', 'SHOW', 'DESCRIBE', 'EXPLAIN'];
            $isAllowed = false;
            foreach ($allowedPrefixes as $prefix) {
                if (stripos($sql, $prefix) === 0) {
                    $isAllowed = true;
                    break;
                }
            }

            if (!$isAllowed) {
                $error = "Hanya query SELECT, SHOW, DESCRIBE, EXPLAIN yang diizinkan!";
            } else {
                // Block queries that could be harmful even in SELECT context
                $blockedPatterns = [
                    '/\bSLEEP\s*\(/i',
                    '/\bBENCHMARK\s*\(/i',
                    '/\bLOAD_FILE\s*\(/i',
                    '/\bINTO\s+(OUTFILE|DUMPFILE)\b/i',
                    '/\bINTO\s+@/i',
                    '/\bINFORMATION_SCHEMA\b/i',
                    '/\bmysql\.\w+/i',
                    '/\bsys\.\w+/i',
                    '/\bperformance_schema\b/i',
                    '/\busers\b/i',
                    '/\bguru\b/i',
                    '/\bsiswa\b/i',
                    '/\brapor\b/i',
                    '/\babsensi\b/i',
                    // P1 hardening: single statement only, no comments, no user vars, no stacked queries
                    '/;/',
                    '/--/',
                    '/#/',
                    '/\/\*/',
                    '/@/',
                ];
                $isBlocked = false;
                foreach ($blockedPatterns as $pattern) {
                    if (preg_match($pattern, $sql)) {
                        $isBlocked = true;
                        break;
                    }
                }
                if ($isBlocked) {
                    $error = "Query mengandung pola yang tidak diizinkan.";
                } else {
                // Batasi jumlah baris yang dikembalikan
                if (stripos($sql, 'LIMIT') === false && stripos($sql, 'SHOW') === false && stripos($sql, 'DESCRIBE') === false && stripos($sql, 'EXPLAIN') === false) {
                    $sql .= " LIMIT 1000";
                }

                $result = $conn->query($sql);
                if ($result === false) {
                    $error = "Query gagal dijalankan!";
                    audit_log($conn, 'RUN_SQL_FAIL', substr($sql, 0, 200));
                } elseif ($result instanceof mysqli_result) {
                    // Simpan result untuk ditampilkan
                    $_SESSION['sql_result'] = [];
                    $_SESSION['sql_fields'] = [];
                    while ($field = $result->fetch_field()) {
                        $_SESSION['sql_fields'][] = $field->name;
                    }
                    while ($row = $result->fetch_assoc()) {
                        $_SESSION['sql_result'][] = $row;
                    }
                    $_SESSION['sql_query'] = $sql;
                    $_SESSION['sql_affected'] = $result->num_rows;
                    $result->free();

                    log_db_activity($conn, 'RUN_SQL', substr($sql, 0, 500));
                    $message = "Query berhasil! " . count($_SESSION['sql_result']) . " baris ditemukan.";
                    $action = 'query';
                } else {
                    $message = "Query berhasil! " . $conn->affected_rows . " baris terpengaruh.";
                }
                } // end !isBlocked
            }
        }
    }
}

// Ambil daftar tabel
$tables = $conn->query("SHOW TABLES");
$allTables = [];
while ($t = $tables->fetch_row()) { $allTables[] = $t[0]; }

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/settings/sekolah.php') ?>">Pengaturan</a></li>
        <li class="breadcrumb-item active">Database Manager</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-database-fill-gear me-2"></i>Database Manager</h4>
    <p class="text-muted mb-0">Kelola semua data di database secara langsung.</p>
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
    <!-- Sidebar Tabel -->
    <div class="col-md-3">
        <div class="card">
            <div class="card-header fw-bold">
                <i class="bi bi-table me-1"></i> Tabel Database
            </div>
            <div class="list-group list-group-flush" style="max-height:600px; overflow-y:auto;">
                <?php foreach ($allTables as $t): ?>
                    <a href="?action=browse&table=<?= urlencode($t) ?>"
                       class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?= ($action === 'browse' && $table === $t) ? 'active' : '' ?>">
                        <span><i class="bi bi-table me-2"></i><?= e($t) ?></span>
                        <?php
                        $cnt = $conn->query("SELECT COUNT(*) as c FROM `$t`")->fetch_assoc()['c'];
                        ?>
                        <span class="badge bg-secondary rounded-pill"><?= $cnt ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card mt-3">
            <div class="card-body">
                <a href="?action=query" class="btn btn-outline-primary btn-sm w-100 mb-2">
                    <i class="bi bi-code-slash me-1"></i> SQL Query
                </a>
                <a href="?action=tables" class="btn btn-outline-secondary btn-sm w-100">
                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh
                </a>
                <hr style="margin:0.5rem 0; border-color:rgba(59,130,246,0.1);">
                <a href="<?= base_url('/pages/settings/backup.php') ?>" class="btn btn-outline-success btn-sm w-100 mb-1">
                    <i class="bi bi-cloud-download me-1"></i> Backup Database
                </a>
                <a href="<?= base_url('/pages/settings/backup.php') ?>" class="btn btn-outline-info btn-sm w-100">
                    <i class="bi bi-upload me-1"></i> Restore
                </a>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="col-md-9">
        <?php if ($action === 'tables'): ?>
            <!-- Ringkasan Database -->
            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-info-circle me-1"></i> Ringkasan Database: db_erapor
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <?php foreach ($allTables as $t): ?>
                            <div class="col-md-4">
                                <a href="?action=browse&table=<?= urlencode($t) ?>" class="text-decoration-none">
                                    <div class="p-3 rounded border">
                                        <h6 class="mb-1"><i class="bi bi-table me-1"></i><?= e($t) ?></h6>
                                        <?php
                                        $cols = $conn->query("SHOW COLUMNS FROM `$t`")->num_rows;
                                        $cnt = $conn->query("SELECT COUNT(*) as c FROM `$t`")->fetch_assoc()['c'];
                                        ?>
                                        <small class="text-muted"><?= $cols ?> kolom · <?= $cnt ?> baris</small>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

        <?php elseif ($action === 'browse' && $table): ?>
            <!-- Browse Tabel -->
            <?php
            $colInfo = $conn->query("SHOW COLUMNS FROM `$table`");
            $columns = [];
            $pk = '';
            while ($c = $colInfo->fetch_assoc()) {
                $columns[] = $c;
                if ($c['Key'] === 'PRI' && $pk === '') $pk = $c['Field'];
            }

            $page = max(1, intval($_GET['page'] ?? 1));
            $perPage = 25;
            $offset = ($page - 1) * $perPage;
            $total = $conn->query("SELECT COUNT(*) as c FROM `$table`")->fetch_assoc()['c'];
            $totalPages = max(1, ceil($total / $perPage));

            $rows = $conn->query("SELECT * FROM `$table` ORDER BY `$pk` ASC LIMIT $perPage OFFSET $offset");
            $isAuditLog = ($table === 'audit_log');
            ?>

            <?php if ($isAuditLog): ?>
            <!-- Custom Audit Log View -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-shield-lock me-1"></i> <?= e($table) ?> (<?= $total ?> baris)</span>
                    <div class="d-flex gap-2">
                        <a href="?action=insert&table=<?= urlencode($table) ?>" class="btn btn-success btn-sm">
                            <i class="bi bi-plus-circle me-1"></i> Tambah Log
                        </a>
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">Struktur</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <?php foreach ($columns as $c): ?>
                                    <li class="dropdown-item small">
                                        <code><?= e($c['Field']) ?></code>
                                        <span class="text-muted ms-1"><?= e($c['Type']) ?></span>
                                        <?php if ($c['Key'] === 'PRI'): ?><span class="badge bg-warning text-dark ms-1">PK</span><?php endif; ?>
                                        <?php if ($c['Null'] === 'YES'): ?><span class="badge bg-light text-dark ms-1">NULL</span><?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead style="background:linear-gradient(135deg,#1e293b,#334155); color:#fff;">
                                <tr>
                                    <th width="50" class="text-center">#</th>
                                    <th width="80">User</th>
                                    <th width="120">Aksi</th>
                                    <th>Detail</th>
                                    <th width="120">IP</th>
                                    <th width="150">Waktu</th>
                                    <th width="80">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = $offset + 1; while ($row = $rows->fetch_assoc()): ?>
                                <?php
                                    // Badge color based on action
                                    $actBadge = 'secondary';
                                    $actIcon = 'bi-info-circle';
                                    $act = $row['action'] ?? '';
                                    if (stripos($act, 'LOGIN') !== false) { $actBadge = 'success'; $actIcon = 'bi-box-arrow-in-right'; }
                                    elseif (stripos($act, 'LOGOUT') !== false) { $actBadge = 'warning'; $actIcon = 'bi-box-arrow-left'; }
                                    elseif (stripos($act, 'DELETE') !== false) { $actBadge = 'danger'; $actIcon = 'bi-trash'; }
                                    elseif (stripos($act, 'INSERT') !== false || stripos($act, 'CREATE') !== false) { $actBadge = 'primary'; $actIcon = 'bi-plus-circle'; }
                                    elseif (stripos($act, 'UPDATE') !== false || stripos($act, 'EDIT') !== false) { $actBadge = 'info'; $actIcon = 'bi-pencil'; }
                                    elseif (stripos($act, 'ERROR') !== false || stripos($act, 'GAGAL') !== false) { $actBadge = 'danger'; $actIcon = 'bi-exclamation-triangle'; }
                                    elseif (stripos($act, 'BACKUP') !== false) { $actBadge = 'secondary'; $actIcon = 'bi-cloud-arrow-up'; }
                                    elseif (stripos($act, 'RESTORE') !== false) { $actBadge = 'secondary'; $actIcon = 'bi-cloud-arrow-down'; }

                                    // Format waktu
                                    $waktu = $row['created_at'] ?? '';
                                    $waktuFormatted = '';
                                    if ($waktu) {
                                        $ts = strtotime($waktu);
                                        $waktuFormatted = date('d M Y', $ts) . '<br><small class="text-muted">' . date('H:i:s', $ts) . '</small>';
                                    }
                                ?>
                                <tr style="border-left:3px solid var(--bs-<?= $actBadge ?>);">
                                    <td class="text-center text-muted"><?= $no++ ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2" style="width:32px;height:32px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:0.75rem;font-weight:700;">
                                                <?= strtoupper(substr($row['user_id'] ?? '?', 0, 2)) ?>
                                            </div>
                                            <span class="fw-semibold">User #<?= e($row['user_id'] ?? '-') ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $actBadge ?> rounded-pill px-2 py-1">
                                            <i class="bi <?= $actIcon ?> me-1"></i><?= e($act) ?>
                                        </span>
                                    </td>
                                    <td class="text-break" style="max-width:400px;">
                                        <small class="text-muted"><?= e(mb_strimwidth($row['details'] ?? '-', 0, 120, '…')) ?></small>
                                    </td>
                                    <td>
                                        <code class="small"><?= e($row['ip_address'] ?? '-') ?></code>
                                    </td>
                                    <td><?= $waktuFormatted ?: '-' ?></td>
                                    <td>
                                        <a href="?action=edit&table=<?= urlencode($table) ?>&id=<?= urlencode($row[$pk]) ?>" class="btn btn-outline-primary btn-sm" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                                <?php if ($total === 0): ?>
                                <tr><td colspan="7" class="text-center text-muted py-4"><i class="bi bi-inbox" style="font-size:2rem;"></i><br>Tabel kosong</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php else: ?>
            <!-- Default Browse View -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-table me-1"></i> <?= e($table) ?> (<?= $total ?> baris)</span>
                    <div class="d-flex gap-2">
                        <a href="?action=insert&table=<?= urlencode($table) ?>" class="btn btn-success btn-sm">
                            <i class="bi bi-plus-circle me-1"></i> Tambah Baris
                        </a>
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">Struktur</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <?php foreach ($columns as $c): ?>
                                    <li class="dropdown-item small">
                                        <code><?= e($c['Field']) ?></code>
                                        <span class="text-muted ms-1"><?= e($c['Type']) ?></span>
                                        <?php if ($c['Key'] === 'PRI'): ?><span class="badge bg-warning text-dark ms-1">PK</span><?php endif; ?>
                                        <?php if ($c['Null'] === 'YES'): ?><span class="badge bg-light text-dark ms-1">NULL</span><?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <!-- Inline Edit Status Bar -->
                    <div id="editStatusBar" class="d-none" style="background:linear-gradient(135deg,#7c3aed,#a855f7); color:#fff; padding:8px 16px; display:flex; align-items:center; justify-content:space-between;">
                        <span><i class="bi bi-pencil-square me-1"></i> <span id="editCount">0</span> perubahan belum disimpan — <small>Klik sel untuk edit, lalu Simpan</small></span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-light" id="cancelEditBtn"><i class="bi bi-x-circle me-1"></i>Batal</button>
                            <button type="button" class="btn btn-sm btn-warning fw-bold" id="saveAllBtn"><i class="bi bi-check-circle me-1"></i>Simpan Perubahan</button>
                        </div>
                    </div>

                    <form method="POST" id="multiDeleteForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="db_action" value="delete_multi">
                        <input type="hidden" name="table" value="<?= e($table) ?>">
                        <input type="hidden" name="id_column" value="<?= e($pk) ?>">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0" id="browseTable">
                                <thead class="table-dark">
                                    <tr>
                                        <th width="30"><input type="checkbox" class="form-check-input" id="checkAll"></th>
                                        <th width="50">#</th>
                                        <?php foreach ($columns as $c): ?>
                                            <th class="text-nowrap"><?= e($c['Field']) ?></th>
                                        <?php endforeach; ?>
                                        <th width="80">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = $offset + 1; while ($row = $rows->fetch_assoc()): ?>
                                    <tr>
                                        <td><input type="checkbox" name="row_ids[]" value="<?= e($row[$pk]) ?>" class="form-check-input row-check"></td>
                                        <td><?= $no++ ?></td>
                                        <?php foreach ($columns as $c): ?>
                                            <?php
                                            $fld = $c['Field'];
                                            $val = $row[$fld];
                                            $isPK = ($fld === $pk);
                                            $displayVal = $val === null ? '' : $val;
                                            $showVal = $val === null ? '<span class="text-muted fst-italic">NULL</span>' : e($val);
                                            ?>
                                            <td class="editable-cell text-truncate <?= $isPK ? 'bg-light' : '' ?>"
                                                style="max-width:200px; <?= $isPK ? '' : 'cursor:pointer;' ?>"
                                                title="<?= $isPK ? 'Primary Key' : 'Klik dua kali untuk edit: ' . e($val) ?>"
                                                <?= $isPK ? '' : "data-pk='" . e($row[$pk]) . "' data-col='" . e($fld) . "' data-orig='" . e($displayVal) . "'" ?>>
                                                <?php if ($isPK): ?>
                                                    <span class="fw-semibold"><?= e($val) ?></span>
                                                <?php else: ?>
                                                    <?= $showVal ?: '<span class="text-muted fst-italic">kosong</span>' ?>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="?action=edit&table=<?= urlencode($table) ?>&id=<?= urlencode($row[$pk]) ?>"
                                                   class="btn btn-outline-primary btn-sm" title="Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Hapus baris ini?')">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="db_action" value="delete_row">
                                                    <input type="hidden" name="table" value="<?= e($table) ?>">
                                                    <input type="hidden" name="id_column" value="<?= e($pk) ?>">
                                                    <input type="hidden" name="id_value" value="<?= e($row[$pk]) ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                    <?php if ($total === 0): ?>
                                    <tr><td colspan="<?= count($columns) + 3 ?>" class="text-center text-muted py-4">Tabel kosong</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <!-- Bulk Delete -->
                        <div class="card-footer d-flex justify-content-between align-items-center">
                            <div>
                                <button type="button" class="btn btn-outline-danger btn-sm" id="bulkDeleteBtn" disabled>
                                    <i class="bi bi-trash me-1"></i> Hapus Terpilih
                                </button>
                            </div>
                            <div>
                                <small class="text-muted">Halaman <?= $page ?> / <?= $totalPages ?></small>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <nav class="mt-3">
                <ul class="pagination pagination-sm justify-content-center">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?action=browse&table=<?= urlencode($table) ?>&page=<?= $page - 1 ?>">«</a>
                    </li>
                    <?php
                    $start = max(1, $page - 3);
                    $end = min($totalPages, $page + 3);
                    for ($i = $start; $i <= $end; $i++):
                    ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?action=browse&table=<?= urlencode($table) ?>&page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?action=browse&table=<?= urlencode($table) ?>&page=<?= $page + 1 ?>">»</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
            <?php endif; // end else isAuditLog ?>

        <?php elseif ($action === 'edit' && $table && $row_id): ?>
            <!-- Edit Row -->
            <?php
            $colInfo = $conn->query("SHOW COLUMNS FROM `$table`");
            $columns = [];
            $pk = '';
            while ($c = $colInfo->fetch_assoc()) {
                $columns[] = $c;
                if ($c['Key'] === 'PRI' && $pk === '') $pk = $c['Field'];
            }
            $stmt_row = $conn->prepare("SELECT * FROM `$table` WHERE `$pk`=?");
            $stmt_row->bind_param("s", $row_id);
            $stmt_row->execute();
            $row = $stmt_row->get_result()->fetch_assoc();
            $stmt_row->close();
            ?>

            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-pencil-square me-1"></i> Edit: <?= e($table) ?> (ID: <?= e($row_id) ?>)
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="db_action" value="edit_row">
                        <input type="hidden" name="table" value="<?= e($table) ?>">
                        <input type="hidden" name="id_column" value="<?= e($pk) ?>">
                        <input type="hidden" name="id_value" value="<?= e($row_id) ?>">

                        <div class="row g-3">
                            <?php foreach ($columns as $c): ?>
                                <div class="col-md-6">
                                    <label class="form-label">
                                        <code><?= e($c['Field']) ?></code>
                                        <small class="text-muted">(<?= e($c['Type']) ?>)</small>
                                        <?php if ($c['Key'] === 'PRI'): ?>
                                            <span class="badge bg-warning text-dark ms-1">PK</span>
                                        <?php endif; ?>
                                    </label>
                                    <?php if ($c['Key'] === 'PRI'): ?>
                                        <input type="text" class="form-control" value="<?= e($row[$c['Field']]) ?>" disabled>
                                        <input type="hidden" name="fields[<?= e($c['Field']) ?>]" value="<?= e($row[$c['Field']]) ?>">
                                    <?php else: ?>
                                        <input type="text" name="fields[<?= e($c['Field']) ?>]"
                                               class="form-control"
                                               value="<?= e($row[$c['Field']]) ?>"
                                               <?= $c['Null'] === 'YES' ? '' : 'required' ?>>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-4">
                            <a href="?action=browse&table=<?= urlencode($table) ?>" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Kembali
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle me-1"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        <?php elseif ($action === 'insert' && $table): ?>
            <!-- Insert Row -->
            <?php
            $colInfo = $conn->query("SHOW COLUMNS FROM `$table`");
            $columns = [];
            while ($c = $colInfo->fetch_assoc()) { $columns[] = $c; }
            ?>

            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-plus-circle me-1"></i> Tambah Baris Baru: <?= e($table) ?>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="db_action" value="insert_row">
                        <input type="hidden" name="table" value="<?= e($table) ?>">

                        <div class="row g-3">
                            <?php foreach ($columns as $c): ?>
                                <?php if ($c['Extra'] === 'auto_increment'): continue; endif; ?>
                                <div class="col-md-6">
                                    <label class="form-label">
                                        <code><?= e($c['Field']) ?></code>
                                        <small class="text-muted">(<?= e($c['Type']) ?>)</small>
                                        <?php if ($c['Null'] === 'YES'): ?>
                                            <span class="badge bg-light text-dark ms-1">opsional</span>
                                        <?php else: ?>
                                            <span class="text-danger">*</span>
                                        <?php endif; ?>
                                    </label>
                                    <input type="text" name="fields[<?= e($c['Field']) ?>]"
                                           class="form-control"
                                           placeholder="<?= e($c['Type']) ?>"
                                           <?= $c['Null'] !== 'YES' ? 'required' : '' ?>>
                                    <?php if ($c['Null'] === 'YES'): ?>
                                        <div class="form-check mt-1">
                                            <input type="checkbox" name="null_fields[<?= e($c['Field']) ?>]" class="form-check-input" id="null_<?= e($c['Field']) ?>" checked>
                                            <label class="form-check-label small text-muted" for="null_<?= e($c['Field']) ?>">Set NULL</label>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-4">
                            <a href="?action=browse&table=<?= urlencode($table) ?>" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Kembali
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-plus-circle me-1"></i> Tambah Baris
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        <?php elseif ($action === 'query'): ?>
            <!-- SQL Query -->
            <div class="card">
                <div class="card-header fw-bold">
                    <i class="bi bi-code-slash me-1"></i> SQL Query
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="db_action" value="run_sql">
                        <div class="mb-3">
                            <textarea name="sql_query" class="form-control font-monospace" rows="6"
                                      placeholder="SELECT * FROM siswa LIMIT 10"><?= e($_SESSION['sql_query'] ?? '') ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-play-fill me-1"></i> Jalankan
                        </button>
                        <a href="?action=tables" class="btn btn-outline-secondary ms-1">Tabel</a>
                    </form>
                </div>
            </div>

            <?php if (isset($_SESSION['sql_result'])): ?>
            <div class="card mt-3">
                <div class="card-header fw-bold">
                    Hasil Query (<?= count($_SESSION['sql_result']) ?> baris)
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <?php foreach ($_SESSION['sql_fields'] as $f): ?>
                                        <th class="text-nowrap"><?= e($f) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($_SESSION['sql_result'] as $r): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <?php foreach ($_SESSION['sql_fields'] as $f): ?>
                                        <td class="text-truncate" style="max-width:200px;" title="<?= e($r[$f] ?? '') ?>"><?= e($r[$f] ?? '') ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php unset($_SESSION['sql_result'], $_SESSION['sql_fields'], $_SESSION['sql_query']); endif; ?>

        <?php endif; ?>
    </div>
</div>

<script>
// CSRF & table info for inline edit
const _dbTable = '<?= e($table ?? "") ?>';
const _dbPk = '<?= e($pk ?? "") ?>';
const _csrfToken = '<?= csrf_token() ?>';
const _currentAction = '<?= e($action ?? "") ?>';

document.getElementById('checkAll')?.addEventListener('change', function() {
    document.querySelectorAll('.row-check').forEach(c => c.checked = this.checked);
    toggleBulkDelete();
});
document.querySelectorAll('.row-check').forEach(c => c.addEventListener('change', toggleBulkDelete));
function toggleBulkDelete() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    const btn = document.getElementById('bulkDeleteBtn');
    if (btn) btn.disabled = checked === 0;
}
document.getElementById('bulkDeleteBtn')?.addEventListener('click', function() {
    if (confirm('Hapus semua baris terpilih?')) {
        document.getElementById('multiDeleteForm').submit();
    }
});
// Toggle NULL checkboxes
document.querySelectorAll('input[name^="fields["]').forEach(input => {
    input.addEventListener('input', function() {
        const nullCb = document.getElementById('null_' + this.name.replace('fields[', '').replace(']', ''));
        if (nullCb && this.value !== '') nullCb.checked = false;
    });
});

// ── Inline Editing ──
if (_currentAction === 'browse' && _dbTable) {
    const pendingChanges = {};

    document.querySelectorAll('.editable-cell').forEach(cell => {
        if (cell.dataset.pk === undefined) return;

        // Double-click to edit
        cell.addEventListener('dblclick', function() {
            if (this.querySelector('input')) return; // already editing
            const col = this.dataset.col;
            const origVal = this.dataset.orig;
            const pk = this.dataset.pk;

            const input = document.createElement('input');
            input.type = 'text';
            input.value = origVal;
            input.className = 'form-control form-control-sm';
            input.style.cssText = 'width:100%;min-width:80px;padding:2px 6px;font-size:0.82rem;border:2px solid #7c3aed;border-radius:6px;';

            this.dataset.orig = origVal;
            this.innerHTML = '';
            this.appendChild(input);
            this.style.background = '#f5f3ff';
            input.focus();
            input.select();

            const saveValue = () => {
                const newVal = input.value;
                const key = pk + '|||' + col;

                if (newVal !== origVal) {
                    pendingChanges[key] = { pk, col, val: newVal, orig: origVal };
                    this.textContent = newVal || 'kosong';
                    if (!newVal) { this.innerHTML = '<span class="text-muted fst-italic">kosong</span>'; }
                    this.style.background = '#fef3c7';
                    this.style.borderBottom = '2px solid #f59e0b';
                    this.title = 'Diubah: "' + origVal + '" → "' + newVal + '"';
                } else {
                    this.textContent = origVal || 'kosong';
                    if (!origVal) { this.innerHTML = '<span class="text-muted fst-italic">kosong</span>'; }
                    this.style.background = '';
                    this.style.borderBottom = '';
                    this.title = 'Klik dua kali untuk edit: ' + origVal;
                    delete pendingChanges[key];
                }
                updateEditBar();
            };

            input.addEventListener('blur', saveValue);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') { e.preventDefault(); this.blur(); }
                if (e.key === 'Escape') { input.value = origVal; this.blur(); }
                if (e.key === 'Tab') { e.preventDefault(); this.blur(); const next = cell.nextElementSibling?.querySelector('input') || cell.parentElement.nextElementSibling?.querySelector('.editable-cell'); if (next) next.dispatchEvent(new MouseEvent('dblclick')); }
            });
        });
    });

    function updateEditBar() {
        const count = Object.keys(pendingChanges).length;
        const bar = document.getElementById('editStatusBar');
        const counter = document.getElementById('editCount');
        if (bar && counter) {
            counter.textContent = count;
            bar.className = count > 0 ? '' : 'd-none';
            bar.style.display = count > 0 ? 'flex' : 'none';
        }
    }

    // Save All button
    document.getElementById('saveAllBtn')?.addEventListener('click', async function() {
        const keys = Object.keys(pendingChanges);
        if (keys.length === 0) return;

        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Menyimpan...';

        let saved = 0, failed = 0;
        for (const key of keys) {
            const ch = pendingChanges[key];
            try {
                const fd = new FormData();
                fd.append('db_action', 'inline_edit');
                fd.append('table', _dbTable);
                fd.append('id_column', _dbPk);
                fd.append('id_value', ch.pk);
                fd.append('field', ch.col);
                fd.append('value', ch.val);
                fd.append('csrf_token', _csrfToken);

                const res = await fetch(window.location.href, { method: 'POST', body: fd });
                const text = await res.text();
                if (res.ok && text.includes('OK')) {
                    saved++;
                    delete pendingChanges[key];
                } else {
                    failed++;
                }
            } catch(e) {
                failed++;
            }
        }

        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i>Simpan Perubahan';

        if (failed === 0) {
            alert('✓ ' + saved + ' perubahan berhasil disimpan!');
            location.reload();
        } else {
            alert('✓ ' + saved + ' berhasil, ✗ ' + failed + ' gagal.');
            if (saved > 0) location.reload();
        }
    });

    // Cancel button
    document.getElementById('cancelEditBtn')?.addEventListener('click', function() {
        location.reload();
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
