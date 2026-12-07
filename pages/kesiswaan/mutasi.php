<?php
$page_title = 'Mutasi & Kelulusan';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $siswa_id = intval($_POST['siswa_id'] ?? 0);
    $jenis = $_POST['jenis'] ?? 'masuk';
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $keterangan = trim($_POST['keterangan'] ?? '');
    if ($siswa_id > 0) {
        $siswa_scope = fetch_one($conn, "SELECT rombel_id FROM siswa WHERE id=?", [$siswa_id], "i");
        if (!$siswa_scope || (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa_scope['rombel_id'])))) {
            set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
            redirect(base_url('/pages/kesiswaan/mutasi.php'));
            exit;
        }
        $stmt = $conn->prepare("INSERT INTO kesiswaan_mutasi (siswa_id, jenis, tanggal, keterangan) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $siswa_id, $jenis, $tanggal, $keterangan);
        $stmt->execute(); $stmt->close();
        if ($jenis === 'lulus' || $jenis === 'keluar') {
            $stmt_status = $conn->prepare("UPDATE siswa SET status = ? WHERE id = ?");
            $stmt_status->bind_param("si", $jenis, $siswa_id);
            $stmt_status->execute();
            $stmt_status->close();
        }
        set_flash('success', 'Mutasi berhasil disimpan');
    } else {
        set_flash('danger', 'Siswa harus dipilih');
    }
    redirect(base_url('/pages/kesiswaan/mutasi.php'));
}

if (get_user_role() === 'admin') {
    $list = $conn->query("SELECT m.*, s.nama_lengkap, s.nis FROM kesiswaan_mutasi m LEFT JOIN siswa s ON m.siswa_id=s.id ORDER BY m.tanggal DESC LIMIT 50");
    $siswa_aktif = $conn->query("SELECT id, nama_lengkap, nis FROM siswa WHERE status='aktif' ORDER BY nama_lengkap");
} else {
    $guru_id = get_current_guru_id();
    $list_stmt = $conn->prepare("SELECT m.*, s.nama_lengkap, s.nis FROM kesiswaan_mutasi m JOIN siswa s ON m.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY m.tanggal DESC LIMIT 50");
    $list_stmt->bind_param("i", $guru_id); $list_stmt->execute(); $list = $list_stmt->get_result();
    $siswa_stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=? ORDER BY s.nama_lengkap");
    $siswa_stmt->bind_param("i", $guru_id); $siswa_stmt->execute(); $siswa_aktif = $siswa_stmt->get_result();
}
$mutasi_count = $list->num_rows;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#7c3aed;--g2:#6d28d9;--g3:#5b21b6;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-arrow-left-right me-2"></i>Mutasi &amp; Kelulusan</h4>
        <p>Catatan siswa masuk, keluar, atau lulus</p>
    </div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Tambah Mutasi</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Siswa</label>
                            <select name="siswa_id" class="form-select form-select-sm" required>
                                <option value="">Pilih Siswa</option>
                                <?php while ($s = $siswa_aktif->fetch_assoc()): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nama_lengkap']) ?> (<?= e($s['nis']) ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Jenis Mutasi</label>
                            <select name="jenis" class="form-select form-select-sm">
                                <option value="masuk">Masuk</option>
                                <option value="keluar">Keluar</option>
                                <option value="lulus">Lulus</option>
                                <option value="pindah_kelas">Pindah Kelas</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Keterangan</label>
                            <textarea name="keterangan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-8">
            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-clock-history me-2"></i>Riwayat Mutasi</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $mutasi_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Jenis</th><th>Keterangan</th></tr></thead>
                            <tbody>
                                <?php if ($mutasi_count === 0): ?>
                                    <tr><td colspan="4" class="text-center py-4" style="color:#64748b;">Belum ada mutasi</td></tr>
                                <?php else: while ($m = $list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($m['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($m['nama_lengkap'] ?? '-') ?></td>
                                        <td><span class="badge bg-<?= $m['jenis'] == 'lulus' ? 'primary' : ($m['jenis'] == 'keluar' ? 'danger' : 'success') ?>"><?= e($m['jenis']) ?></span></td>
                                        <td><?= e($m['keterangan'] ?? '-') ?></td>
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
