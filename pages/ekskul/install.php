<?php
/**
 * Install skema ekskul — admin only.
 * User app (erapor_user) tanpa CREATE; skema diinstal di sini sebagai root XAMPP.
 */
$page_title = 'Install Skema Ekskul';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal.');
}

$log = [];
$done = eskkul_ready($conn);
$fail = !$done;
$autoMsg = '';

// Catatan keamanan: instalasi HANYA via POST + CSRF (jangan auto-install on GET).
// Password root MySQL juga jangan di-brute-force dari web; hanya dari env.
// Alternatif aman: jalankan CLI php tools/install_ekskul_schema.php

function eks_install_log(&$log, $type, $msg) {
    $log[] = ['type' => $type, 'msg' => $msg];
    if ($type === 'fail') $GLOBALS['fail'] = true;
}

function eks_install_try_root() {
    $ports = [3307, 3306];
    $hosts = ['127.0.0.1', 'localhost'];
    $users = ['root'];
    // Hanya env root password — jangan brute-force default XAMPP dari web
    $passes = [];
    foreach (['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'] as $k) {
        $v = getenv($k);
        if ($v !== false && $v !== '') $passes[] = $v;
    }
    // Fallback minimal: hanya password kosong (XAMPP default) — tanpa daftar default panjang
    if (empty($passes)) {
        $passes = [''];
    }
    foreach ($hosts as $h) {
        foreach ($ports as $p) {
            foreach ($users as $u) {
                foreach ($passes as $pw) {
                    try {
                        mysqli_report(MYSQLI_REPORT_OFF);
                        $c = @new mysqli();
                        if (method_exists($c, 'options')) {
                            @$c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
                        }
                        @$c->real_connect($h, $u, $pw, '', $p);
                        if ($c && !$c->connect_error) {
                            return [$c, $u . '@' . $h . ':' . $p];
                        }
                    } catch (Throwable $e) {
                        // lanjut kombinasi berikutnya
                    }
                }
            }
        }
    }
    return [null, ''];
}

function eks_install_run_sql($conn, $sql, $label, &$log) {
    if ($conn->query($sql) === false) {
        eks_install_log($log, 'fail', $label . ': ' . $conn->error);
        return false;
    }
    eks_install_log($log, 'ok', $label);
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'install';

    if ($action === 'install') {
        [$rootConn, $used] = eks_install_try_root();
        if (!$rootConn) {
            eks_install_log($log, 'fail', 'Gagal login MySQL sebagai root. Password diambil dari env (MYSQL_ROOT_PASSWORD / DB_ROOT_PASS / MYSQL_PASS) atau password kosong.');
            eks_install_log($log, 'info', 'Alternatif aman: CLI php tools/install_ekskul_schema.php, atau phpMyAdmin import database/ekskul_pilihan.sql ke ' . (defined('DB_NAME') ? DB_NAME : 'db_erapor'));
        } else {
            eks_install_log($log, 'ok', 'Terhubung root via ' . $used);
            $dbName = defined('DB_NAME') ? DB_NAME : 'db_erapor';
            $rootConn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            if ($rootConn->select_db($dbName) === false) {
                eks_install_log($log, 'fail', 'Select DB ' . $dbName . ': ' . $rootConn->error);
            } else {
                eks_install_log($log, 'ok', 'Database aktif: ' . $dbName);

                $sqlEkskul = "CREATE TABLE IF NOT EXISTS ekskul (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    nama VARCHAR(100) NOT NULL,
                    hari ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL DEFAULT 'Sabtu',
                    jam_mulai TIME DEFAULT NULL,
                    jam_selesai TIME DEFAULT NULL,
                    pembina VARCHAR(100) DEFAULT NULL,
                    is_aktif TINYINT(1) NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uk_ekskul_nama (nama)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                eks_install_run_sql($rootConn, $sqlEkskul, 'CREATE ekskul', $log);

                $sqlJadwalFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    ekskul_id INT NOT NULL,
                    tanggal DATE NOT NULL,
                    status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
                    keterangan VARCHAR(255) DEFAULT NULL,
                    pertemuan INT NOT NULL DEFAULT 0,
                    tahun_ajaran_id INT NOT NULL,
                    semester VARCHAR(30) DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
                    INDEX idx_ej_ta (tahun_ajaran_id),
                    INDEX idx_ej_status (status),
                    FOREIGN KEY (ekskul_id) REFERENCES ekskul(id) ON DELETE CASCADE,
                    FOREIGN KEY (tahun_ajaran_id) REFERENCES tahun_ajaran(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                $sqlJadwalNoFk = "CREATE TABLE IF NOT EXISTS ekskul_jadwal (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    ekskul_id INT NOT NULL,
                    tanggal DATE NOT NULL,
                    status ENUM('belum_mulai','latihan','libur','cadangan') NOT NULL DEFAULT 'belum_mulai',
                    keterangan VARCHAR(255) DEFAULT NULL,
                    pertemuan INT NOT NULL DEFAULT 0,
                    tahun_ajaran_id INT NOT NULL,
                    semester VARCHAR(30) DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uk_ekskul_tgl (ekskul_id, tanggal, tahun_ajaran_id),
                    INDEX idx_ej_ta (tahun_ajaran_id),
                    INDEX idx_ej_status (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                if ($rootConn->query($sqlJadwalFk) === false) {
                    eks_install_run_sql($rootConn, $sqlJadwalNoFk, 'CREATE ekskul_jadwal (tanpa FK)', $log);
                } else {
                    eks_install_log($log, 'ok', 'CREATE ekskul_jadwal');
                }

                $appUser = defined('DB_USER') ? DB_USER : 'erapor_user';
                $grantSqls = [
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul TO '{$appUser}'@'localhost'",
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul_jadwal TO '{$appUser}'@'localhost'",
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul TO '{$appUser}'@'127.0.0.1'",
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul_jadwal TO '{$appUser}'@'127.0.0.1'",
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul TO '{$appUser}'@'%'",
                    "GRANT SELECT, INSERT, UPDATE, DELETE ON `$dbName`.ekskul_jadwal TO '{$appUser}'@'%'",
                ];
                $grantOk = 0;
                foreach ($grantSqls as $g) {
                    if ($rootConn->query($g) !== false) {
                        $grantOk++;
                        eks_install_log($log, 'ok', 'GRANT → ' . $g);
                    }
                }
                $rootConn->query('FLUSH PRIVILEGES');
                if ($grantOk === 0) {
                    eks_install_log($log, 'info', 'GRANT dilewati (user mungkin sudah punya akses ALL di db_erapor).');
                }

                foreach (['ekskul', 'ekskul_jadwal'] as $t) {
                    $res = $rootConn->query("SHOW TABLES LIKE '$t'");
                    if ($res && $res->num_rows > 0) {
                        eks_install_log($log, 'ok', "Tabel $t: ADA");
                    } else {
                        eks_install_log($log, 'fail', "Tabel $t: TIDAK ADA");
                    }
                }

                // Verifikasi prepare sebagai user app
                $r = $rootConn->query("SELECT 1 FROM ekskul LIMIT 1");
                if ($r !== false) {
                    eks_install_log($log, 'ok', 'SELECT ekskul via root OK');
                }
            }
            $rootConn->close();
        }

        // Verifikasi lewat koneksi aplikasi
        if (eskkul_ready($conn)) {
            eks_install_log($log, 'ok', 'Koneksi aplikasi (erapor_user) SIAP memakai tabel ekskul.');
            $done = true;
        } else {
            $st = $conn->prepare("SELECT 1 FROM ekskul LIMIT 1");
            if ($st) {
                eks_install_log($log, 'ok', 'Prepare SELECT ekskul via app OK');
                $st->close();
                $done = true;
            } else {
                eks_install_log($log, 'fail', 'App masih tidak bisa akses ekskul: ' . ($conn->error ?: 'prepare gagal'));
            }
        }
    }
}

$table_ok = eskkul_ready($conn);
$ensure_err = eskkul_force_ensure($conn);

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.eks-install-log { font-family: ui-monospace, Consolas, monospace; font-size: 0.82rem; }
.eks-install-log .ok { color: #047857; }
.eks-install-log .fail { color: #b91c1c; }
.eks-install-log .info { color: #475569; }
.eks-install-box {
    border-radius: 14px; padding: 1.25rem 1.4rem;
    background: linear-gradient(135deg, #059669, #065f46); color: #fff;
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/ekskul/index.php') ?>">Ekskul Pilihan</a></li>
        <li class="breadcrumb-item active">Install Skema</li>
    </ol>
</nav>

<div class="eks-install-box mb-3">
    <h4 class="mb-1"><i class="bi bi-database-add me-2"></i>Install Skema Ekskul</h4>
    <div style="opacity:0.9;font-size:0.85rem;">
        Membuat tabel <code>ekskul</code> &amp; <code>ekskul_jadwal</code> di
        <strong><?= e(defined('DB_NAME') ? DB_NAME : 'db_erapor') ?></strong>
        via MySQL root (XAMPP), lalu memberi hak DML ke user aplikasi.
        User aplikasi tetap <strong>tanpa CREATE</strong>.
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <span class="badge <?= $table_ok ? 'bg-success' : 'bg-danger' ?>">
                <?= $table_ok ? 'Tabel ekskul SIAP' : 'Tabel ekskul BELUM ADA' ?>
            </span>
            <?php if ($ensure_err !== ''): ?>
                <small class="text-muted">Ensure: <?= e($ensure_err) ?></small>
            <?php endif; ?>
        </div>

        <form method="POST" data-confirm="Jalankan instalasi skema ekskul sekarang?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="install">
            <button type="submit" class="btn btn-eks-add" <?= $table_ok ? 'disabled' : '' ?>>
                <i class="bi bi-rocket-takeoff me-1"></i>
                <?= $table_ok ? 'Sudah terinstal' : 'Install / Perbaiki Sekarang' ?>
            </button>
            <?php if ($table_ok): ?>
                <a href="<?= base_url('/pages/ekskul/tambah.php') ?>" class="btn btn-success ms-2">
                    <i class="bi bi-plus-circle me-1"></i> Buka Tambah Ekskul
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($log): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="fw-semibold mb-2">Hasil instalasi</h6>
            <div class="eks-install-log">
                <?php foreach ($log as $row): ?>
                    <div class="<?= e($row['type']) ?>">
                        [<?= e(strtoupper($row['type'])) ?>] <?= e($row['msg']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($done): ?>
                <div class="alert alert-success mt-3 mb-0">
                    <i class="bi bi-check-circle me-1"></i>
                    Instalasi berhasil. Lanjut ke
                    <a href="<?= base_url('/pages/ekskul/tambah.php') ?>">Tambah Ekskul</a>.
                </div>
            <?php elseif ($fail): ?>
                <div class="alert alert-danger mt-3 mb-0">
                    Instalasi belum berhasil. Salin log di atas atau jalankan CLI:
                    <code>php D:\htdocs\siswa\tools\install_ekskul_schema.php</code>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<style>
.btn-eks-add {
    background: linear-gradient(135deg, #10b981, #059669);
    border: none; color: #fff; font-weight: 600;
    border-radius: 10px; padding: 0.55rem 1.2rem;
}
.btn-eks-add:hover { color: #fff; }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
