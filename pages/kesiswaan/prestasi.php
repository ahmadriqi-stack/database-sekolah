<?php
$page_title = 'Prestasi & Ekstrakurikuler';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['aksi'] ?? '') === 'prestasi') {
        $siswa_id = intval($_POST['siswa_id'] ?? 0);
        $siswa_scope = fetch_one($conn, "SELECT rombel_id FROM siswa WHERE id=? AND status='aktif'", [$siswa_id], "i");
        if (!$siswa_scope || (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa_scope['rombel_id'])))) {
            set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
            redirect(base_url('/pages/kesiswaan/prestasi.php'));
            exit;
        }
        $jenis = $_POST['jenis'] ?? 'akademik';
        $nama_prestasi = trim($_POST['nama_prestasi'] ?? '');
        $tingkat = $_POST['tingkat'] ?? 'sekolah';
        $peringkat = trim($_POST['peringkat'] ?? '');
        $penyelenggara = trim($_POST['penyelenggara'] ?? '');
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_prestasi (siswa_id, jenis, nama_prestasi, tingkat, peringkat, penyelenggara, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssss", $siswa_id, $jenis, $nama_prestasi, $tingkat, $peringkat, $penyelenggara, $tanggal);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'Prestasi berhasil disimpan');
    }
    redirect(base_url('/pages/kesiswaan/prestasi.php'));
}

if (get_user_role() === 'admin') {
    $prestasi_list = $conn->query("SELECT p.*, s.nama_lengkap FROM kesiswaan_prestasi p LEFT JOIN siswa s ON p.siswa_id=s.id ORDER BY p.tanggal DESC LIMIT 50");
    $siswa_aktif = $conn->query("SELECT id, nama_lengkap, nis FROM siswa WHERE status='aktif' ORDER BY nama_lengkap");
} else {
    $guru_id = get_current_guru_id();
    $prestasi_stmt = $conn->prepare("SELECT p.*, s.nama_lengkap FROM kesiswaan_prestasi p JOIN siswa s ON p.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY p.tanggal DESC LIMIT 50");
    $prestasi_stmt->bind_param("i", $guru_id);
    $prestasi_stmt->execute();
    $prestasi_list = $prestasi_stmt->get_result();
    $siswa_stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=? ORDER BY s.nama_lengkap");
    $siswa_stmt->bind_param("i", $guru_id);
    $siswa_stmt->execute();
    $siswa_aktif = $siswa_stmt->get_result();
}
$ekskul_list = $conn->query("SELECT e.*, (SELECT COUNT(*) FROM ekskul_jadwal j WHERE j.ekskul_id=e.id AND j.tanggal >= CURDATE()) as jadwal_aktif FROM ekskul e WHERE e.is_aktif=1 ORDER BY e.nama");
if (!$ekskul_list) $ekskul_list = null;
$prestasi_count = $prestasi_list->num_rows;
$ekskul_count = $ekskul_list ? $ekskul_list->num_rows : 0;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#ea580c;--g2:#c2410c;--g3:#9a3412;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-trophy-fill me-2"></i>Prestasi &amp; Ekstrakurikuler</h4>
        <p>Pencatatan prestasi, arsip sertifikat, dan manajemen ekskul</p>
    </div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Tambah Prestasi</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="prestasi">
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
                                <option value="akademik">Akademik</option>
                                <option value="non-akademik">Non-Akademik</option>
                                <option value="keagamaan">Keagamaan</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Nama Prestasi</label>
                            <input type="text" name="nama_prestasi" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tingkat</label>
                            <select name="tingkat" class="form-select form-select-sm">
                                <option value="sekolah">Sekolah</option>
                                <option value="kota">Kota</option>
                                <option value="provinsi">Provinsi</option>
                                <option value="nasional">Nasional</option>
                                <option value="internasional">Internasional</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Peringkat</label>
                            <input type="text" name="peringkat" class="form-control form-control-sm" placeholder="Juara 1, 2, 3…">
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Penyelenggara</label>
                            <input type="text" name="penyelenggara" class="form-control form-control-sm">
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
                    <span><i class="bi bi-trophy me-2"></i>Riwayat Prestasi</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $prestasi_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Prestasi</th><th>Tingkat</th><th>Peringkat</th></tr></thead>
                            <tbody>
                                <?php if ($prestasi_count === 0): ?>
                                    <tr><td colspan="5" class="text-center py-4" style="color:#64748b;">Belum ada prestasi</td></tr>
                                <?php else: while ($p = $prestasi_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($p['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($p['nama_lengkap'] ?? '-') ?></td>
                                        <td><?= e($p['nama_prestasi']) ?></td>
                                        <td><span class="badge bg-<?= $p['tingkat'] == 'nasional' ? 'danger' : ($p['tingkat'] == 'provinsi' ? 'warning' : 'info') ?>"><?= e($p['tingkat']) ?></span></td>
                                        <td><?= e($p['peringkat'] ?? '-') ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-calendar-event me-2"></i>Ekstrakurikuler Aktif</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $ekskul_count ?> ekskul</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Nama Ekskul</th><th>Pembina</th><th>Jadwal Aktif</th></tr></thead>
                            <tbody>
                                <?php if (!$ekskul_list || $ekskul_count === 0): ?>
                                    <tr><td colspan="3" class="text-center py-4" style="color:#64748b;">Belum ada ekskul aktif</td></tr>
                                <?php else: while ($e = $ekskul_list->fetch_assoc()): ?>
                                    <tr>
                                        <td style="font-weight:500;"><?= e($e['nama']) ?></td>
                                        <td><?= e($e['pembina'] ?? '-') ?></td>
                                        <td><span class="badge bg-<?= $e['jadwal_aktif'] > 0 ? 'success' : 'secondary' ?>"><?= $e['jadwal_aktif'] ?> jadwal</span></td>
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
