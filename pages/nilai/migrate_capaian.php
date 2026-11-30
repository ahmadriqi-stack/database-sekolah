<?php
/**
 * Migrasi Capaian Pembelajaran per siswa — admin only.
 * Jalankan migrasi HANYA via POST + CSRF; GET hanya menampilkan status.
 * Buka: /pages/nilai/migrate_capaian.php
 */
$page_title = 'Migrasi Capaian Pembelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$hasil = [];
$err = null;

function capaian_snapshot($conn) {
    $snap = [
        'kolom_siswa_id' => false,
        'total_baris' => 0,
        'per_siswa' => 0,
        'kelas_null' => 0,
        'index_list' => [],
    ];
    $chk = $conn->query("SHOW COLUMNS FROM `capaian_pembelajaran` LIKE 'siswa_id'");
    $snap['kolom_siswa_id'] = ($chk && $chk->num_rows > 0);
    $st = $conn->query("SELECT COUNT(*) c FROM `capaian_pembelajaran`")->fetch_assoc();
    $snap['total_baris'] = intval($st['c'] ?? 0);
    if ($snap['kolom_siswa_id']) {
        $st2 = $conn->query("SELECT COALESCE(SUM(siswa_id IS NOT NULL),0) ps, COALESCE(SUM(siswa_id IS NULL),0) kn FROM `capaian_pembelajaran`")->fetch_assoc();
        $snap['per_siswa'] = intval($st2['ps'] ?? 0);
        $snap['kelas_null'] = intval($st2['kn'] ?? 0);
    }
    $ix = $conn->query("SHOW INDEX FROM `capaian_pembelajaran`");
    if ($ix) {
        while ($row = $ix->fetch_assoc()) {
            $snap['index_list'][] = $row['Key_name'] . ' (' . $row['Column_name'] . ')';
        }
    }
    return $snap;
}

// Status awal (selalu tampilkan)
$hasil['sebelum'] = capaian_snapshot($conn);
$doMigrate = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'migrate';
    if ($action === 'migrate') {
        $doMigrate = true;
    }
}

if ($doMigrate) {
    try {
        $ok = capaian_run_migration($conn);
        $hasil['migrasi_ok'] = $ok;
        $hasil['sesudah'] = capaian_snapshot($conn);

        if ($ok) {
            set_flash('success', 'Migrasi Capaian per siswa selesai. Kolom siswa_id aktif.');
        } else {
            set_flash('warning', 'Migrasi belum sepenuhnya berhasil. Cek log error PHP.');
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
        error_log("migrate_capaian page: " . $err);
        set_flash('danger', 'Gagal migrasi: ' . $err);
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="container py-4">
    <h3 class="mb-3"><i class="bi bi-database-gear me-2"></i>Migrasi Capaian Pembelajaran per Siswa</h3>

    <div class="alert alert-info">
        Halaman ini <strong>admin only</strong>. Migrasi dijalankan lewat tombol (POST + CSRF),
        bukan otomatis saat halaman dibuka.
        Alternatif CLI: <code>php tools/fix_capaian_schema.php</code>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h6 class="fw-semibold mb-2">Status sebelum migrasi</h6>
            <ul class="mb-0">
                <li>Kolom <code>siswa_id</code>: <?= $hasil['sebelum']['kolom_siswa_id'] ? 'ADA' : 'BELUM ADA' ?></li>
                <li>Total baris: <?= (int)$hasil['sebelum']['total_baris'] ?></li>
                <li>Per siswa: <?= (int)$hasil['sebelum']['per_siswa'] ?> | Kelas (NULL): <?= (int)$hasil['sebelum']['kelas_null'] ?></li>
                <li>Index: <?= e(implode(', ', $hasil['sebelum']['index_list']) ?: '(tidak ada)') ?></li>
            </ul>
        </div>
    </div>

    <?php if (!empty($hasil['sesudah'])): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h6 class="fw-semibold mb-2">Status sesudah migrasi</h6>
            <ul class="mb-0">
                <li>Kolom <code>siswa_id</code>: <?= $hasil['sesudah']['kolom_siswa_id'] ? 'ADA' : 'BELUM ADA' ?></li>
                <li>Total baris: <?= (int)$hasil['sesudah']['total_baris'] ?></li>
                <li>Per siswa: <?= (int)$hasil['sesudah']['per_siswa'] ?> | Kelas (NULL): <?= (int)$hasil['sesudah']['kelas_null'] ?></li>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($err): ?>
        <div class="alert alert-danger"><?= e($err) ?></div>
    <?php endif; ?>

    <form method="POST" class="d-inline" data-confirm="Jalankan migrasi capaian per siswa sekarang?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="migrate">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-play-circle me-1"></i> Jalankan Migrasi
        </button>
        <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-secondary ms-2">Kembali</a>
    </form>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
