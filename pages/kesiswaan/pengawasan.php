<?php
$page_title = 'Pengawasan & Keamanan Kelas';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/kesiswaan_schema.php';
kesiswaan_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'insiden') {
        $siswa_id = intval($_POST['siswa_id'] ?? 0);
        $siswa_scope = $siswa_id ? fetch_one($conn, "SELECT rombel_id FROM siswa WHERE id=?", [$siswa_id], "i") : null;
        if ($siswa_id > 0 && (!$siswa_scope || (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa_scope['rombel_id']))))) {
            set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
            redirect(base_url('/pages/kesiswaan/pengawasan.php'));
            exit;
        }
        $siswa_nama = trim($_POST['siswa_nama'] ?? '');
        $jenis = $_POST['jenis'] ?? 'lainnya';
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $tindakan = trim($_POST['tindakan'] ?? '');
        $tindak_lanjut = trim($_POST['tindak_lanjut'] ?? '');
        $status = $_POST['status'] ?? 'baru';
        $stmt = $conn->prepare("INSERT INTO kesiswaan_insiden (siswa_id, siswa_nama, jenis, deskripsi, tindakan, tindak_lanjut, status, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("issssss", $siswa_id, $siswa_nama, $jenis, $deskripsi, $tindakan, $tindak_lanjut, $status);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'Laporan insiden berhasil disimpan');
    } elseif ($aksi === 'evaluasi') {
        $rombel_id = intval($_POST['rombel_id'] ?? 0);
        if (!$rombel_id || (get_user_role() !== 'admin' && !is_wali_kelas($conn, $rombel_id))) {
            set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
            redirect(base_url('/pages/kesiswaan/pengawasan.php'));
            exit;
        }
        $kelas = trim($_POST['kelas'] ?? '');
        $meja_aman = isset($_POST['meja_aman']) ? 1 : 0;
        $laci_terkunci = isset($_POST['laci_terkunci']) ? 1 : 0;
        $jalur_evakuasi = isset($_POST['jalur_evakuasi']) ? 1 : 0;
        $catatan = trim($_POST['catatan'] ?? '');
        $evaluator = trim($_POST['evaluator'] ?? '');
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $stmt = $conn->prepare("INSERT INTO kesiswaan_evaluasi_sop (rombel_id, kelas, meja_aman, laci_terkunci, jalur_evakuasi, catatan, evaluator, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isiiisss", $rombel_id, $kelas, $meja_aman, $laci_terkunci, $jalur_evakuasi, $catatan, $evaluator, $tanggal);
        $stmt->execute(); $stmt->close();
        set_flash('success', 'Evaluasi SOP berhasil disimpan');
    }
    redirect(base_url('/pages/kesiswaan/pengawasan.php'));
}

if (get_user_role() === 'admin') {
    $insiden_list = $conn->query("SELECT i.*, s.nama_lengkap FROM kesiswaan_insiden i LEFT JOIN siswa s ON i.siswa_id=s.id ORDER BY i.tanggal DESC LIMIT 50");
    $evaluasi_list = $conn->query("SELECT e.*, r.nama_kelas FROM kesiswaan_evaluasi_sop e LEFT JOIN rombel r ON e.rombel_id=r.id ORDER BY e.tanggal DESC LIMIT 50");
    $siswa_aktif = $conn->query("SELECT id, nama_lengkap, nis FROM siswa WHERE status='aktif' ORDER BY nama_lengkap");
    $rombel_list = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $guru_id = get_current_guru_id();
    $insiden_stmt = $conn->prepare("SELECT i.*, s.nama_lengkap FROM kesiswaan_insiden i JOIN siswa s ON i.siswa_id=s.id JOIN rombel r ON s.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY i.tanggal DESC LIMIT 50");
    $insiden_stmt->bind_param("i", $guru_id); $insiden_stmt->execute(); $insiden_list = $insiden_stmt->get_result();
    $eval_stmt = $conn->prepare("SELECT e.*, r.nama_kelas FROM kesiswaan_evaluasi_sop e JOIN rombel r ON e.rombel_id=r.id WHERE r.wali_kelas_id=? ORDER BY e.tanggal DESC LIMIT 50");
    $eval_stmt->bind_param("i", $guru_id); $eval_stmt->execute(); $evaluasi_list = $eval_stmt->get_result();
    $siswa_stmt = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif' AND r.wali_kelas_id=? ORDER BY s.nama_lengkap");
    $siswa_stmt->bind_param("i", $guru_id); $siswa_stmt->execute(); $siswa_aktif = $siswa_stmt->get_result();
    $rombel_stmt = $conn->prepare("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $rombel_stmt->bind_param("i", $guru_id); $rombel_stmt->execute(); $rombel_list = $rombel_stmt->get_result();
}
$insiden_count = $insiden_list->num_rows;
$eval_count = $evaluasi_list->num_rows;

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/kesiswaan_glass.php';
?>

<div class="ks-page" style="--g1:#16a34a;--g2:#15803d;--g3:#166534;">
    <div class="ks-hero-glass">
        <h4><i class="bi bi-cctv me-2"></i>Pengawasan &amp; Keamanan Kelas</h4>
        <p>Monitoring kehadiran, laporan insiden, dan audit SOP</p>
    </div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="ks-glass mb-3">
                <div class="card-header"><i class="bi bi-exclamation-triangle me-2"></i>Laporkan Insiden</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="insiden">
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Siswa (opsional)</label>
                            <select name="siswa_id" class="form-select form-select-sm">
                                <option value="0">— Umum —</option>
                                <?php while ($s = $siswa_aktif->fetch_assoc()): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nama_lengkap']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Jenis Insiden</label>
                            <select name="jenis" class="form-select form-select-sm">
                                <option value="cedera">Cedera</option>
                                <option value="konflik">Konflik</option>
                                <option value="kerusakan">Kerusakan Fasilitas</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Deskripsi Kejadian</label>
                            <textarea name="deskripsi" class="form-control form-control-sm" rows="2" required></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tindakan</label>
                            <textarea name="tindakan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tindak Lanjut</label>
                            <textarea name="tindak_lanjut" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="baru">Baru</option>
                                <option value="ditangani">Ditangani</option>
                                <option value="selesai">Selesai</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan Laporan</button>
                    </form>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header"><i class="bi bi-clipboard-check me-2"></i>Audit &amp; Evaluasi SOP</div>
                <div class="card-body" style="padding:1rem 1.2rem;">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="evaluasi">
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Kelas</label>
                            <select name="rombel_id" class="form-select form-select-sm">
                                <option value="">Pilih Kelas</option>
                                <?php while ($r = $rombel_list->fetch_assoc()): ?>
                                    <option value="<?= $r['id'] ?>"><?= e($r['nama_kelas']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Checklist</label>
                            <div class="form-check"><input type="checkbox" name="meja_aman" id="meja_aman" class="form-check-input"><label for="meja_aman" class="form-check-label" style="font-size:.8rem;">Meja Aman</label></div>
                            <div class="form-check"><input type="checkbox" name="laci_terkunci" id="laci_terkunci" class="form-check-input"><label for="laci_terkunci" class="form-check-label" style="font-size:.8rem;">Laci Terkunci</label></div>
                            <div class="form-check"><input type="checkbox" name="jalur_evakuasi" id="jalur_evakuasi" class="form-check-input"><label for="jalur_evakuasi" class="form-check-label" style="font-size:.8rem;">Jalur Evakuasi</label></div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Catatan</label>
                            <textarea name="catatan" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Evaluator</label>
                            <input type="text" name="evaluator" class="form-control form-control-sm">
                        </div>
                        <div class="mb-2">
                            <label class="form-label mb-0" style="font-size:.72rem;">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-save me-1"></i> Simpan Evaluasi</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="ks-glass mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-clipboard-data me-2"></i>Log Insiden</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $insiden_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Siswa</th><th>Jenis</th><th>Status</th><th>Tindakan</th></tr></thead>
                            <tbody>
                                <?php if ($insiden_count === 0): ?>
                                    <tr><td colspan="5" class="text-center py-4" style="color:#64748b;">Belum ada insiden</td></tr>
                                <?php else: while ($i = $insiden_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($i['tanggal'])) ?></td>
                                        <td style="font-weight:500;"><?= e($i['nama_lengkap'] ?? $i['siswa_nama'] ?? '-') ?></td>
                                        <td><span class="badge bg-<?= $i['jenis'] == 'cedera' ? 'danger' : ($i['jenis'] == 'konflik' ? 'warning' : 'secondary') ?>"><?= e($i['jenis']) ?></span></td>
                                        <td><span class="badge bg-<?= $i['status'] == 'selesai' ? 'success' : ($i['status'] == 'ditangani' ? 'info' : 'danger') ?>"><?= e($i['status']) ?></span></td>
                                        <td><?= e($i['tindakan'] ?? '-') ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="ks-glass">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-clipboard-check me-2"></i>Riwayat Evaluasi SOP</span>
                    <span class="badge" style="background:rgba(15,23,42,.08);color:#0f172a;"><?= $eval_count ?> data</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Tanggal</th><th>Kelas</th><th>Checklist</th><th>Evaluator</th></tr></thead>
                            <tbody>
                                <?php if ($eval_count === 0): ?>
                                    <tr><td colspan="4" class="text-center py-4" style="color:#64748b;">Belum ada evaluasi</td></tr>
                                <?php else: while ($e = $evaluasi_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= date('d M Y', strtotime($e['tanggal'])) ?></td>
                                        <td><?= e($e['nama_kelas'] ?? '-') ?></td>
                                        <td>
                                            <?php if ($e['meja_aman']): ?><span class="badge bg-success me-1">Meja</span><?php endif; ?>
                                            <?php if ($e['laci_terkunci']): ?><span class="badge bg-success me-1">Laci</span><?php endif; ?>
                                            <?php if ($e['jalur_evakuasi']): ?><span class="badge bg-success me-1">Evakuasi</span><?php endif; ?>
                                            <?php if (!$e['meja_aman'] && !$e['laci_terkunci'] && !$e['jalur_evakuasi']): ?><span style="color:#64748b;">—</span><?php endif; ?>
                                        </td>
                                        <td><?= e($e['evaluator'] ?? '-') ?></td>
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
