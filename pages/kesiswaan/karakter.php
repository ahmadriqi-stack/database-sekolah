<?php
$page_title = 'Pembinaan Karakter & Keagamaan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $siswa_id = intval($_POST['siswa_id'] ?? 0);
    $siswa_scope = $siswa_id ? fetch_one($conn, "SELECT rombel_id FROM siswa WHERE id=?", [$siswa_id], "i") : null;
    if ($siswa_id > 0 && (!$siswa_scope || (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa_scope['rombel_id']))))) {
        set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
        redirect(base_url('/pages/kesiswaan/karakter.php'));
        exit;
    }
    if ($aksi === 'mutabaah' && $siswa_id > 0) {
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $shalat = intval($_POST['shalat'] ?? 0);
        $tilawah = intval($_POST['tilawah'] ?? 0);
        $puasa_sunnah = intval($_POST['puasa_sunnah'] ?? 0);
        $catatan = trim($_POST['catatan'] ?? '');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_mutabaah (siswa_id, tanggal, shalat, tilawah, puasa_sunnah, catatan) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE shalat=VALUES(shalat), tilawah=VALUES(tilawah), puasa_sunnah=VALUES(puasa_sunnah), catatan=VALUES(catatan)");
        if ($stmt) {
            $stmt->bind_param("isiiis", $siswa_id, $tanggal, $shalat, $tilawah, $puasa_sunnah, $catatan);
            $stmt->execute();
            $stmt->close();
        } else {
            set_flash('danger', 'Gagal menyimpan: ' . $conn->error);
        }
        set_flash('success', "Mutaba'ah berhasil disimpan");
    } elseif ($aksi === 'bpm' && $siswa_id > 0) {
        $pembina = trim($_POST['pembina'] ?? '');
        $topik = trim($_POST['topik'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_bpm (siswa_id, pembina, topik, catatan, tanggal) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $siswa_id, $pembina, $topik, $catatan, $tanggal);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'BPM/Mentoring berhasil disimpan');
    }
    redirect(base_url('/pages/kesiswaan/karakter.php'));
}

if (get_user_role() === 'admin') {
    $siswa_aktif = $conn->query("SELECT id, nama_lengkap, nis FROM siswa WHERE status='aktif' ORDER BY nama_lengkap");
    $mutabaah_list = $conn->query("SELECT m.*, s.nama_lengkap FROM kesiswaan_mutabaah m LEFT JOIN siswa s ON m.siswa_id=s.id ORDER BY m.tanggal DESC LIMIT 50");
    $bpm_list = $conn->query("SELECT b.*, s.nama_lengkap FROM kesiswaan_bpm b LEFT JOIN siswa s ON b.siswa_id=s.id ORDER BY b.tanggal DESC LIMIT 50");
} else {
    $guru_id = get_current_guru_id();
    $siswa_stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=? ORDER BY s.nama_lengkap");
    $siswa_stmt->bind_param("i", $guru_id); $siswa_stmt->execute(); $siswa_aktif = $siswa_stmt->get_result();
    $mut_stmt = $conn->prepare("SELECT m.*, s.nama_lengkap FROM kesiswaan_mutabaah m JOIN siswa s ON m.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY m.tanggal DESC LIMIT 50");
    $mut_stmt->bind_param("i", $guru_id); $mut_stmt->execute(); $mutabaah_list = $mut_stmt->get_result();
    $bpm_stmt = $conn->prepare("SELECT b.*, s.nama_lengkap FROM kesiswaan_bpm b JOIN siswa s ON b.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY b.tanggal DESC LIMIT 50");
    $bpm_stmt->bind_param("i", $guru_id); $bpm_stmt->execute(); $bpm_list = $bpm_stmt->get_result();
}
$mut_count = $mutabaah_list->num_rows;
$bpm_count = $bpm_list->num_rows;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#ca8a04;--g2:#a16207;--g3:#854d0e;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-heart-fill me-2"></i>Pembinaan Karakter &amp; Keagamaan</h4>
        <p>Mutaba'ah yaumiyah, BPM/mentoring, dan program keasramaan</p>
    </div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="ks-glass mb-3">
                <div class="card-header"><i class="bi bi-book-half me-2"></i>Mutaba'ah Yaumiyah</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="mutabaah">
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Siswa</label>
                            <select name="siswa_id" class="form-select form-select-sm" required>
                                <option value="">Pilih Siswa</option>
                                <?php while ($s = $siswa_aktif->fetch_assoc()): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nama_lengkap']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label mb-0" style="font-size:.72rem;">Shalat</label>
                                <select name="shalat" class="form-select form-select-sm"><option value="0">Belum</option><option value="1">Sudah</option></select>
                            </div>
                            <div class="col-4">
                                <label class="form-label mb-0" style="font-size:.72rem;">Tilawah</label>
                                <select name="tilawah" class="form-select form-select-sm"><option value="0">Belum</option><option value="1">Sudah</option></select>
                            </div>
                            <div class="col-4">
                                <label class="form-label mb-0" style="font-size:.72rem;">Puasa</label>
                                <select name="puasa_sunnah" class="form-select form-select-sm"><option value="0">Belum</option><option value="1">Sudah</option></select>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Catatan</label>
                            <textarea name="catatan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan</button>
                    </form>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-people-fill me-2"></i>BPM / Mentoring</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="bpm">
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Siswa</label>
                            <select name="siswa_id" class="form-select form-select-sm" required>
                                <option value="">Pilih Siswa</option>
                                <?php $siswa_aktif ? $siswa_aktif->data_seek(0) : null; while ($s = $siswa_aktif->fetch_assoc()): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nama_lengkap']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Pembina</label>
                            <input type="text" name="pembina" class="form-control form-control-sm">
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Topik</label>
                            <input type="text" name="topik" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Catatan</label>
                            <textarea name="catatan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="ks-glass mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-book-half me-2"></i>Riwayat Mutaba'ah</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $mut_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Shalat</th><th>Tilawah</th><th>Puasa</th><th>Catatan</th></tr></thead>
                            <tbody>
                                <?php if (!$mutabaah_list || $mutabaah_list->num_rows === 0): ?>
                                    <tr><td colspan="6" class="text-center py-4" style="color:#64748b;">Belum ada data</td></tr>
                                <?php else: while ($m = $mutabaah_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($m['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($m['nama_lengkap'] ?? '-') ?></td>
                                        <td><span class="badge bg-<?= $m['shalat'] ? 'success' : 'secondary' ?>"><?= $m['shalat'] ? 'Ya' : 'Tidak' ?></span></td>
                                        <td><span class="badge bg-<?= $m['tilawah'] ? 'success' : 'secondary' ?>"><?= $m['tilawah'] ? 'Ya' : 'Tidak' ?></span></td>
                                        <td><span class="badge bg-<?= $m['puasa_sunnah'] ? 'success' : 'secondary' ?>"><?= $m['puasa_sunnah'] ? 'Ya' : 'Tidak' ?></span></td>
                                        <td><?= e($m['catatan'] ?? '-') ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-people-fill me-2"></i>Riwayat BPM / Mentoring</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $bpm_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Pembina</th><th>Topik</th><th>Catatan</th></tr></thead>
                            <tbody>
                                <?php if (!$bpm_list || $bpm_list->num_rows === 0): ?>
                                    <tr><td colspan="5" class="text-center py-4" style="color:#64748b;">Belum ada data</td></tr>
                                <?php else: while ($b = $bpm_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($b['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($b['nama_lengkap'] ?? '-') ?></td>
                                        <td><?= e($b['pembina'] ?? '-') ?></td>
                                        <td><?= e($b['topik']) ?></td>
                                        <td><?= e($b['catatan'] ?? '-') ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
