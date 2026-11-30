<?php
$page_title = 'Input Ekstrakurikuler';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$siswa_id = intval($_GET['siswa_id'] ?? $_POST['siswa_id'] ?? 0);
$kelas_id = intval($_GET['kelas'] ?? $_POST['kelas'] ?? 0);

if (!$siswa_id || !$kelas_id) redirect(base_url('/pages/rapor/index.php'));

$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
$stmt_s->bind_param("i", $siswa_id);
$stmt_s->execute();
$siswa = $stmt_s->get_result()->fetch_assoc();
$stmt_s->close();
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan!'); redirect(base_url('/pages/rapor/index.php')); }

// Privilege: hanya admin atau wali kelas siswa yang boleh menulis ekskul
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/rapor/index.php'));
    exit;
}
if (intval($kelas_id) !== intval($siswa['rombel_id'])) {
    set_flash('danger', 'Kelas tidak sesuai dengan siswa tersebut.');
    redirect(base_url('/pages/rapor/index.php'));
    exit;
}

$stmt_rc = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=?");
$stmt_rc->bind_param("ii", $siswa_id, $kelas_id);
$stmt_rc->execute();
$rapor = $stmt_rc->get_result()->fetch_assoc();
$stmt_rc->close();
if (!$rapor) {
    $stmt_ins = $conn->prepare("INSERT INTO rapor (siswa_id, rombel_id) VALUES (?, ?)");
    $stmt_ins->bind_param("ii", $siswa_id, $kelas_id);
    $stmt_ins->execute();
    $stmt_ins->close();
    $stmt_rc2 = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=?");
    $stmt_rc2->bind_param("ii", $siswa_id, $kelas_id);
    $stmt_rc2->execute();
    $rapor = $stmt_rc2->get_result()->fetch_assoc();
    $stmt_rc2->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $ekskul = mb_substr(trim($_POST['ekskul'] ?? ''), 0, 500);
    $stmt = $conn->prepare("UPDATE rapor SET ekskul=? WHERE id=?");
    $stmt->bind_param("si", $ekskul, $rapor['id']);
    if ($stmt->execute()) {
        set_flash('success', 'Data ekstrakurikuler berhasil disimpan!');
    } else {
        set_flash('danger', 'Gagal menyimpan!');
    }
    $stmt->close();
    redirect(base_url("/pages/rapor/input_ekskul.php?siswa_id=$siswa_id&kelas=$kelas_id"));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/rapor/index.php') ?>">Data Rapor</a></li>
        <li class="breadcrumb-item active">Input Ekskul</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-trophy me-2"></i>Input Ekstrakurikuler</h4>
    <p class="text-muted mb-0"><?= e($siswa['nama_lengkap']) ?> - <?= e($siswa['nama_kelas']) ?></p>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" style="max-width: 600px;">
            <?= csrf_field() ?>
            <input type="hidden" name="siswa_id" value="<?= $siswa_id ?>">
            <input type="hidden" name="kelas" value="<?= $kelas_id ?>">

            <div class="mb-3">
                <label class="form-label">Ekstrakurikuler yang diikuti</label>
                <textarea name="ekskul" class="form-control" rows="5" placeholder="Contoh:&#10;- Tahfiz Al-Qur'an (Aktif)&#10;- Pramuka (Aktif)&#10;- Futsal (Aktif)"><?= e($rapor['ekskul'] ?? '') ?></textarea>
            </div>
            <hr>
            <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
