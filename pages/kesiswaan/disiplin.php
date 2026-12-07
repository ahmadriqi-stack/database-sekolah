<?php
$page_title = 'Kedisiplinan & Tata Tertib';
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
        redirect(base_url('/pages/kesiswaan/disiplin.php'));
        exit;
    }
    if ($aksi === 'poin' && $siswa_id > 0) {
        $jenis = $_POST['jenis'] ?? 'pelanggaran';
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $poin = intval($_POST['poin'] ?? 0);
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_poin (siswa_id, jenis, deskripsi, poin, tanggal) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issis", $siswa_id, $jenis, $deskripsi, $poin, $tanggal);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'Poin berhasil disimpan');
    } elseif ($aksi === 'sp' && $siswa_id > 0) {
        $level = $_POST['level'] ?? 'SP1';
        $alasan = trim($_POST['alasan'] ?? '');
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_sp (siswa_id, level, alasan, tanggal) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $siswa_id, $level, $alasan, $tanggal);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'SP berhasil diterbitkan');
    }
    redirect(base_url('/pages/kesiswaan/disiplin.php'));
}

if (get_user_role() === 'admin') {
    $siswa_aktif = $conn->query("SELECT id, nama_lengkap, nis FROM siswa WHERE status='aktif' ORDER BY nama_lengkap");
    $poin_list = $conn->query("SELECT p.*, s.nama_lengkap FROM kesiswaan_poin p LEFT JOIN siswa s ON p.siswa_id=s.id ORDER BY p.tanggal DESC LIMIT 50");
    $sp_list = $conn->query("SELECT sp.*, s.nama_lengkap FROM kesiswaan_sp sp LEFT JOIN siswa s ON sp.siswa_id=s.id ORDER BY sp.tanggal DESC LIMIT 50");
} else {
    $guru_id = get_current_guru_id();
    $siswa_stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=? ORDER BY s.nama_lengkap");
    $siswa_stmt->bind_param("i", $guru_id); $siswa_stmt->execute(); $siswa_aktif = $siswa_stmt->get_result();
    $poin_stmt = $conn->prepare("SELECT p.*, s.nama_lengkap FROM kesiswaan_poin p JOIN siswa s ON p.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY p.tanggal DESC LIMIT 50");
    $poin_stmt->bind_param("i", $guru_id); $poin_stmt->execute(); $poin_list = $poin_stmt->get_result();
    $sp_stmt = $conn->prepare("SELECT sp.*, s.nama_lengkap FROM kesiswaan_sp sp JOIN siswa s ON sp.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY sp.tanggal DESC LIMIT 50");
    $sp_stmt->bind_param("i", $guru_id); $sp_stmt->execute(); $sp_list = $sp_stmt->get_result();
}
$total_poin = $poin_list->num_rows;
$total_sp = $sp_list->num_rows;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#dc2626;--g2:#b91c1c;--g3:#991b1b;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-shield-exclamation me-2"></i>Kedisiplinan &amp; Tata Tertib</h4>
        <p>Poin pelanggaran, penghargaan, dan surat peringatan</p>
    </div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="ks-glass mb-3">
                <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Tambah Poin</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="poin">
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
                            <label class="form-label mb-0" style="font-size:.72rem;">Jenis</label>
                            <select name="jenis" class="form-select form-select-sm">
                                <option value="pelanggaran">Pelanggaran</option>
                                <option value="penghargaan">Penghargaan</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Deskripsi</label>
                            <input type="text" name="deskripsi" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Poin</label>
                            <input type="number" name="poin" class="form-control form-control-sm" value="1" min="1" max="100">
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan</button>
                    </form>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-envelope-exclamation me-2"></i>Terbitkan SP</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="sp">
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
                            <label class="form-label mb-0" style="font-size:.72rem;">Level</label>
                            <select name="level" class="form-select form-select-sm">
                                <option value="SP1">SP 1</option>
                                <option value="SP2">SP 2</option>
                                <option value="SP3">SP 3</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Alasan</label>
                            <textarea name="alasan" class="form-control form-control-sm" rows="2" required></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm w-100"><i class="bi bi-send me-1"></i> Terbitkan SP</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="ks-glass mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-list-check me-2"></i>Riwayat Poin</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $total_poin ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Jenis</th><th>Deskripsi</th><th>Poin</th></tr></thead>
                            <tbody>
                                <?php if ($total_poin === 0): ?>
                                    <tr><td colspan="5" class="text-center py-4" style="color:#64748b;">Belum ada data</td></tr>
                                <?php else: while ($p = $poin_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($p['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($p['nama_lengkap'] ?? '-') ?></td>
                                        <td><span class="badge bg-<?= $p['jenis'] == 'penghargaan' ? 'success' : 'danger' ?>"><?= e($p['jenis']) ?></span></td>
                                        <td><?= e($p['deskripsi']) ?></td>
                                        <td style="font-weight:700;"><?= intval($p['poin']) ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-envelope-exclamation me-2"></i>Riwayat SP</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $total_sp ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Level</th><th>Alasan</th></tr></thead>
                            <tbody>
                                <?php if ($total_sp === 0): ?>
                                    <tr><td colspan="4" class="text-center py-4" style="color:#64748b;">Belum ada SP</td></tr>
                                <?php else: while ($sp = $sp_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($sp['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($sp['nama_lengkap'] ?? '-') ?></td>
                                        <td><span class="badge bg-danger"><?= e($sp['level']) ?></span></td>
                                        <td><?= e($sp['alasan']) ?></td>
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
