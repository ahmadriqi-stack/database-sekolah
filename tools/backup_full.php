<?php
/**
 * Backup penuh: database (schema+data) + file uploads/_private.
 * CLI only:
 *   php tools/backup_full.php
 * Output: _private/backup/db_erapor-YYYYMMDD_HHMMSS.sql
 *         _private/backup/files-YYYYMMDD_HHMMSS.zip  (uploads + _private non-backup)
 *         _private/backup/MANIFEST-YYYYMMDD_HHMMSS.txt
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$root = dirname(__DIR__);
require_once $root . '/config/database.php';

$stamp = date('Ymd_His');
$backupDir = $root . '/_private/backup';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

$sqlFile = $backupDir . '/db_erapor-' . $stamp . '.sql';
$manifest = $backupDir . '/MANIFEST-' . $stamp . '.txt';
$log = [];

function bak_log($msg) {
    global $log;
    $line = '[' . date('H:i:s') . '] ' . $msg;
    echo $line . "\n";
    $log[] = $line;
}

bak_log('Root: ' . $root);
bak_log('DB: ' . DB_NAME . ' @ ' . DB_HOST . ':' . DB_PORT . ' as ' . DB_USER);

// ─── 1) DATABASE DUMP ───────────────────────────────────────────
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
}
if ($conn->connect_error) {
    bak_log('FATAL DB: ' . $conn->connect_error);
    file_put_contents($manifest, implode("\n", $log) . "\n", FILE_APPEND);
    exit(1);
}
$conn->set_charset('utf8mb4');

$tables = [];
$res = $conn->query('SHOW TABLES');
if ($res) {
    while ($row = $res->fetch_row()) {
        $tables[] = $row[0];
    }
}
sort($tables);
bak_log('Tabel: ' . count($tables));

$sql = "-- e-Rapor SMPIT Salsabila — full backup\n";
$sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
$sql .= "-- Database: " . DB_NAME . "\n";
$sql .= "-- Tables: " . count($tables) . "\n\n";
$sql .= "SET NAMES utf8mb4;\n";
$sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

$totalRows = 0;
foreach ($tables as $table) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) continue;

    $create = $conn->query("SHOW CREATE TABLE `$table`");
    if (!$create) {
        bak_log("  SKIP structure $table: " . $conn->error);
        continue;
    }
    $row = $create->fetch_assoc();
    $sql .= "-- --------------------------------------------------------\n";
    $sql .= "-- Table `$table`\n";
    $sql .= "-- --------------------------------------------------------\n\n";
    $sql .= "DROP TABLE IF EXISTS `$table`;\n";
    $sql .= ($row['Create Table'] ?? '') . ";\n\n";

    $rows = $conn->query("SELECT * FROM `$table`");
    if (!$rows) {
        bak_log("  SKIP data $table: " . $conn->error);
        continue;
    }
    $n = 0;
    if ($rows->num_rows > 0) {
        $colsRes = $conn->query("SHOW COLUMNS FROM `$table`");
        $colNames = [];
        if ($colsRes) {
            while ($c = $colsRes->fetch_assoc()) $colNames[] = $c['Field'];
        }
        $colList = '`' . implode('`,`', $colNames) . '`';
        $sql .= "-- Data `$table`\n";
        while ($r = $rows->fetch_assoc()) {
            $vals = [];
            foreach ($colNames as $cn) {
                $val = $r[$cn] ?? null;
                if ($val === null) {
                    $vals[] = 'NULL';
                } elseif (is_numeric($val) && !is_string($r[$cn])) {
                    $vals[] = $val;
                } elseif (is_string($val) && is_numeric($val) && preg_match('/^-?\d+(\.\d+)?$/', $val) && !isset($r[$cn . '_raw'])) {
                    // keep numeric strings as numbers only when original was numeric type — safer: always escape as string unless null/int-float from PHP
                    // mysqli returns strings; keep as quoted unless pure int/float that matches column type loosely — quote all non-null for safety
                    $vals[] = "'" . $conn->real_escape_string($val) . "'";
                } else {
                    $vals[] = "'" . $conn->real_escape_string($val) . "'";
                }
            }
            $sql .= "INSERT INTO `$table` ($colList) VALUES (" . implode(',', $vals) . ");\n";
            $n++;
        }
        $sql .= "\n";
    }
    $totalRows += $n;
    bak_log(sprintf('  %s: %d baris', $table, $n));
}

$sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

$written = file_put_contents($sqlFile, $sql);
if ($written === false) {
    bak_log('FATAL: gagal tulis SQL: ' . $sqlFile);
    exit(1);
}
$sqlSize = filesize($sqlFile);
bak_log(sprintf('SQL OK: %s (%.2f MB, %d baris total)', basename($sqlFile), $sqlSize / 1048576, $totalRows));

// Quick verify
$verifyTables = 0;
$vres = $conn->query('SHOW TABLES');
if ($vres) $verifyTables = $vres->num_rows;
bak_log('Verifikasi tabel di DB: ' . $verifyTables);

$conn->close();

// ─── 2) FILE BACKUP (uploads + data non-vendor) ─────────────────
$zipTool = null;
foreach ([
    'C:\\xampp\\php\\php.exe',
    'C:\\Program Files\\PHP\\php.exe',
] as $p) {
    if (is_file($p)) { $zipTool = $p; break; }
}

// Prefer system zip via PHP ZipArchive
$zipFile = $backupDir . '/files-' . $stamp . '.zip';
$zipOk = false;
if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $includeDirs = ['_private', 'uploads', 'assets/uploads'];
        // also any top-level data-ish dirs commonly used
        foreach (['uploads', 'files', 'media', 'docs'] as $d) {
            if (is_dir($root . '/' . $d) && !in_array($d, $includeDirs, true)) {
                $includeDirs[] = $d;
            }
        }
        $fileCount = 0;
        foreach ($includeDirs as $rel) {
            $abs = $root . '/' . $rel;
            if (!is_dir($abs)) continue;
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($it as $file) {
                /** @var SplFileInfo $file */
                if (!$file->isFile()) continue;
                $path = $file->getPathname();
                $base = basename($path);
                // jangan ikut backup file backup lama
                if (strpos($path, $backupDir . DIRECTORY_SEPARATOR) === 0) continue;
                if (preg_match('/^(db_erapor-|files-|MANIFEST-)/', $base)) continue;
                $local = $rel . '/' . str_replace('\\', '/', substr($path, strlen($root) + 1));
                // normalize
                $local = preg_replace('#\\\\#', '/', $local);
                $local = preg_replace('#^(\./)+#', '', $local);
                if ($zip->addFile($path, $local)) $fileCount++;
            }
        }
        // kunci sensitif tetap ikut? TIDAK — .env sengaja tidak di-zip publik;
        // tetap salin terpisah ke folder backup lokal (tidak lewat HTTP)
        $zip->close();
        $zipOk = true;
        bak_log(sprintf('ZIP OK: %s (%d file, %.2f MB)', basename($zipFile), $fileCount, @filesize($zipFile) / 1048576));
    } else {
        bak_log('ZIP gagal dibuka/ dibuat');
    }
} else {
    bak_log('ZipArchive tidak tersedia — lewati zip file');
}

// Salin .env + app_key secara lokal (bukan lewat web; folder _private sudah diblokir utama + backup)
$sensTargets = ['.env', 'config/app_key.php', 'tmp/app_key.txt'];
foreach ($sensTargets as $s) {
    $src = $root . '/' . $s;
    if (!is_file($src)) continue;
    $dst = $backupDir . '/secrets-' . $stamp . '-' . str_replace('/', '_', $s);
    if (@copy($src, $dst)) {
        bak_log('Secret copy: ' . basename($dst));
    }
}

// ─── 3) MANIFEST ────────────────────────────────────────────────
$mf = "e-Rapor Full Backup\n";
$mf .= "Generated: " . date('Y-m-d H:i:s') . "\n";
$mf .= "DB: " . DB_NAME . " tables=" . count($tables) . " rows=" . $totalRows . "\n";
$mf .= "SQL: " . basename($sqlFile) . " size=" . $sqlSize . "\n";
$mf .= "ZIP: " . ($zipOk ? basename($zipFile) . ' size=' . @filesize($zipFile) : 'n/a') . "\n";
$mf .= "\nLog:\n" . implode("\n", $log) . "\n";
file_put_contents($manifest, $mf);

// ─── Retention: simpan 5 backup terakhir, hapus yang lebih lama ────
$keep = 5;
$bakFiles = [];
foreach (['db_erapor-', 'files-', 'MANIFEST-', 'secrets-'] as $prefix) {
    $it = new RegexIterator(
        new FilesystemIterator($backupDir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS),
        '/^' . preg_quote($prefix, '/') . '/'
    );
    foreach ($it as $f) $bakFiles[] = $f->getPathname();
}
usort($bakFiles, fn($a, $b) => filemtime($b) <=> filemtime($a));
foreach (array_slice($bakFiles, $keep) as $old) {
    @unlink($old);
    bak_log('Retention hapus: ' . basename($old));
}
bak_log('DONE.');
bak_log('Folder: ' . $backupDir);
echo "\n=== BACKUP SELESAI ===\n";
echo "SQL : $sqlFile\n";
if ($zipOk) echo "ZIP : $zipFile\n";
echo "Log : $manifest\n";
