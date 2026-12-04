<?php
$page_title = 'Input Absensi Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$isAbsAdmin = (get_user_role() === 'admin');
$absGuruId = 0;
if (!$isAbsAdmin) {
    $stmtG = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
    $uid = $_SESSION['user_id'] ?? 0;
    $stmtG->bind_param("i", $uid);
    $stmtG->execute();
    $rowG = $stmtG->get_result()->fetch_assoc();
    $stmtG->close();
    $absGuruId = intval($rowG['referensi_id'] ?? 0);
    if ($absGuruId <= 0) {
        set_flash('danger', 'Akses input absensi hanya untuk admin atau wali kelas.');
        redirect(base_url('/index.php'));
    }
}

$tanggal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tanggal'] ?? '') ? $_GET['tanggal'] : date('Y-m-d');
$kelas_id = intval($_GET['kelas'] ?? 0);

// Ambil rombel (scoped: admin semua; guru = wali kelasnya)
if ($isAbsAdmin) {
    $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $stmtR = $conn->prepare("SELECT id, nama_kelas FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $stmtR->bind_param("i", $absGuruId);
    $stmtR->execute();
    $rombels = $stmtR->get_result();
}

// Tolak kelas di luar scope
if ($kelas_id > 0 && !is_wali_kelas($conn, $kelas_id)) {
    set_flash('danger', 'Anda bukan wali kelas tersebut.');
    redirect(base_url('/pages/absensi_siswa/input.php'));
}

// Ambil siswa berdasarkan kelas
$siswa_list = null;
$siswaMap = [];
if ($kelas_id) {
    $stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis, s.rombel_id, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.rombel_id=? AND s.status='aktif' ORDER BY s.nama_lengkap");
    $stmt->bind_param("i", $kelas_id);
    $stmt->execute();
    $siswa_list = $stmt->get_result();
    $stmt->close();
    if ($siswa_list) {
    while ($sw = $siswa_list->fetch_assoc()) {
        $siswaMap[intval($sw['id'])] = intval($sw['rombel_id'] ?? $kelas_id);
    }
    $siswa_list->data_seek(0);
    }
}

// Ambil data absensi yang sudah ada
$existing = [];
if ($kelas_id && $siswa_list) {
    $ids = array_keys($siswaMap);
    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids)) . 's';
        $params = array_merge($ids, [$tanggal]);
        $ex = $conn->prepare("SELECT * FROM absensi_siswa WHERE siswa_id IN ($placeholders) AND tanggal=?");
        $ex->bind_param($types, ...$params);
        $ex->execute();
        $ex_result = $ex->get_result();
        while ($row = $ex_result->fetch_assoc()) { $existing[$row['siswa_id']] = $row; }
        $ex->close();
    }
}

// Proses simpan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $tanggal_post = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tanggal'] ?? '') ? $_POST['tanggal'] : date('Y-m-d');
    $kelas_post = intval($_POST['kelas_id'] ?? 0);
    $absensi = $_POST['absensi'] ?? [];

    if ($kelas_post <= 0) {
        set_flash('danger', 'Kelas harus dipilih.');
        redirect(base_url('/pages/absensi_siswa/input.php?tanggal=' . urlencode($tanggal_post)));
    }
    if (!is_wali_kelas($conn, $kelas_post)) {
        set_flash('danger', 'Akses ditolak - hanya wali kelas atau admin.');
        redirect(base_url('/pages/absensi_siswa/input.php'));
    }

    // Hapus data lama kelas+tanggal
    $siswa_ids = array_map('intval', array_keys($absensi));
    if ($siswa_ids) {
        $placeholders = implode(',', array_fill(0, count($siswa_ids), '?'));
        $types = str_repeat('i', count($siswa_ids)) . 's';
        $params = array_merge($siswa_ids, [$tanggal_post]);
        $del = $conn->prepare("DELETE FROM absensi_siswa WHERE siswa_id IN ($placeholders) AND tanggal=?");
        $del->bind_param($types, ...$params);
        $del->execute();
        $del->close();
    }

    // Insert baru (dengan rombel_id)
    $stmt = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status, keterangan) VALUES (?, ?, ?, ?, ?)");
    foreach ($absensi as $siswa_id => $data) {
        $status = $data['status'] ?? 'hadir';
        $allowed_statuses = ['hadir', 'sakit', 'izin', 'alpha', 'terlambat'];
        if (!in_array($status, $allowed_statuses, true)) {
            $status = 'hadir';
        }
        $sid = intval($siswa_id);
        // Pastikan siswa milik kelas yang dipost (cegah IDOR antar kelas)
        if (!isset($siswaMap[$sid])) {
            $chk = $conn->prepare("SELECT rombel_id FROM siswa WHERE id=? LIMIT 1");
            $chk->bind_param("i", $sid);
            $chk->execute();
            $rowS = $chk->get_result()->fetch_assoc();
            $chk->close();
            $rid = intval($rowS['rombel_id'] ?? 0);
            if ($rid !== $kelas_post) {
                continue;
            }
            $siswaMap[$sid] = $rid;
        }
        $rid = $siswaMap[$sid];
        if ($rid !== $kelas_post) {
            continue;
        }
        $ket = trim($data['keterangan'] ?? '');
        $stmt->bind_param("iisis", $sid, $rid, $tanggal_post, $status, $ket);
        if (!$stmt->execute()) {
            // Fallback: tanpa terlambat bila ENUM ketat
            $safe = in_array($status, ['hadir', 'sakit', 'izin', 'alpha'], true) ? $status : 'hadir';
            $stmt->bind_param("iisis", $sid, $rid, $tanggal_post, $safe, $ket);
            $stmt->execute();
        }
    }
    $stmt->close();

    set_flash('success', 'Absensi siswa berhasil disimpan!');
    redirect(base_url('/pages/absensi_siswa/index.php?bulan=' . date('m', strtotime($tanggal_post)) . '&tahun=' . date('Y', strtotime($tanggal_post)) . '&kelas=' . $kelas_post));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.absen-siswa-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 50%, #60a5fa 100%);
    border-radius: 16px; padding: 1.3rem 1.8rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/absensi_siswa/index.php') ?>">Absensi Siswa</a></li>
        <li class="breadcrumb-item active">Input Absensi</li>
    </ol>
</nav>

<div class="absen-siswa-hero">
    <h4><i class="bi bi-pencil-square me-2"></i>Input Absensi Siswa</h4>
    <p>Input kehadiran siswa per kelas untuk tanggal tertentu<?= $isAbsAdmin ? '' : ' (kelas yang Andaampu)' ?></p>
</div>

<form method="POST">
    <?= csrf_field() ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row align-items-end g-2">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Tanggal <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal" class="form-control" value="<?= e($tanggal) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Kelas <span class="text-danger">*</span></label>
                    <select name="kelas_id" class="form-select" required onchange="this.form.submit()">
                        <option value="">-- Pilih Kelas --</option>
                        <?php if ($rombels) $rombels->data_seek(0); while ($r = $rombels ? $rombels->fetch_assoc() : null): ?>
                            <option value="<?= $r['id'] ?>" <?= $kelas_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <?php if ($siswa_list && $siswa_list->num_rows > 0): ?>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Total Siswa</label>
                    <input type="text" class="form-control" value="<?= $siswa_list->num_rows ?> Siswa" readonly style="background:#eff6ff;">
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($siswa_list && $siswa_list->num_rows > 0): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead style="background:#eff6ff;">
                        <tr>
                            <th style="font-size:0.78rem; width:40px;">No</th>
                            <th style="font-size:0.78rem;">Nama Siswa</th>
                            <th style="font-size:0.78rem;">NIS</th>
                            <th style="font-size:0.78rem; width:200px;">Status Kehadiran</th>
                            <th style="font-size:0.78rem;">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        if ($siswa_list) $siswa_list->data_seek(0);
                        while ($sw = $siswa_list ? $siswa_list->fetch_assoc() : null):
                        ?>
                        <tr>
                            <td style="font-size:0.8rem;"><?= $no++ ?></td>
                            <td class="fw-semibold" style="font-size:0.82rem;"><?= e($sw['nama_lengkap']) ?></td>
                            <td><code style="font-size:0.75rem;"><?= e($sw['nis'] ?? '-') ?></code></td>
                            <td>
                                <div class="d-flex gap-1 flex-wrap">
                                    <?php
                                    $current = $existing[$sw['id']]['status'] ?? 'hadir';
                                    $btns = [
                                        'hadir' => ['success', 'bi-check-circle', 'Hadir'],
                                        'sakit' => ['warning', 'bi-thermometer', 'Sakit'],
                                        'izin' => ['info', 'bi-file-earmark', 'Izin'],
                                        'alpha' => ['danger', 'bi-x-circle', 'Alpha'],
                                    ];
                                    foreach ($btns as $val => $cfg):
                                    ?>
                                    <label class="btn btn-outline-<?= $cfg[0] ?> btn-sm <?= ($current == $val) ? 'active' : '' ?>" style="font-size:0.68rem; padding:2px 6px; cursor:pointer;">
                                        <input type="radio" name="absensi[<?= $sw['id'] ?>][status]" value="<?= $val ?>" <?= ($current == $val) ? 'checked' : '' ?> class="d-none">
                                        <i class="bi <?= $cfg[1] ?> me-1"></i><?= $cfg[2] ?>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td>
                                <input type="text" name="absensi[<?= $sw['id'] ?>][keterangan]" class="form-control form-control-sm" placeholder="Keterangan..." value="<?= e($existing[$sw['id']]['keterangan'] ?? '') ?>" style="font-size:0.75rem;">
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3 d-flex gap-2">
        <a href="<?= base_url('/pages/absensi_siswa/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan Absensi</button>
    </div>
    <?php elseif ($kelas_id): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i> Tidak ada siswa aktif di kelas ini.</div>
    <?php else: ?>
    <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> Pilih kelas terlebih dahulu untuk input absensi.</div>
    <?php endif; ?>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
