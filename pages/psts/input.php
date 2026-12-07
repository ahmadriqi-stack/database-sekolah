<?php
$page_title = 'Input Nilai PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';

$siswa_id = intval($_GET['siswa_id'] ?? 0);
if (!$siswa_id) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

ensure_psts_tables($conn);

// Data siswa
$siswa = fetch_one($conn, "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id = ?", [$siswa_id], "i");
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

// Privilege: hanya admin atau wali kelas siswa yang boleh akses/input PSTS
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? 0;

// Fase
$fase = match(intval($siswa['tingkat'])) { 7=>'D', 8=>'E', 9=>'F', default=>'D' };

// Semester text
$semester_text = '-';
if ($ta_aktif) { $semester_text = $ta_aktif['semester'] === 'Ganjil' ? 'I (Satu)/ Ganjil' : 'II (Dua)/ Genap'; }

// Daftar mata pelajaran — filter berdasarkan tingkat siswa
$all_jabatans = $conn->query("SELECT * FROM jabatan ORDER BY kode ASC")->fetch_all(MYSQLI_ASSOC);
$siswa_tingkat = intval($siswa['tingkat']);

$jabatans = array_filter($all_jabatans, function($j) use ($siswa_tingkat) {
    $t = intval($j['tingkat'] ?? 0);
    // tingkat 0 = semua kelas, tingkat 89 = kelas 8 & 9
    if ($t === 0) return true;
    if ($t === 89 && ($siswa_tingkat === 8 || $siswa_tingkat === 9)) return true;
    return $t === $siswa_tingkat;
});

// Existing data (scope: tahun ajaran aktif)
$existing = [];
$ex_rows = fetch_all($conn, "SELECT * FROM psts WHERE siswa_id=? AND tahun_ajaran_id=?", [$siswa_id, $ta_id], "ii");
foreach ($ex_rows as $r) { $existing[$r['jabatan_id']] = $r; }

// Existing detail (scope: tahun ajaran aktif)
$det = fetch_one($conn, "SELECT * FROM psts_detail WHERE siswa_id=? AND tahun_ajaran_id=? LIMIT 1", [$siswa_id, $ta_id], "ii");

// PROSES SIMPAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $ta_id = $ta_aktif['id'] ?? null;
    $rombel_id = $siswa['rombel_id'];

    // Simpan nilai per mapel
    foreach (($_POST['nilai'] ?? []) as $jab_id => $v) {
        $sh1  = floatval($v['sh1'] ?? 0);
        $sh2  = floatval($v['sh2'] ?? 0);
        $pst  = floatval($v['psts'] ?? 0);
        $rata = floatval($v['rata'] ?? 0);
        $kktp = floatval($v['kktp'] ?? 75);

        $chk = fetch_one($conn, "SELECT id FROM psts WHERE siswa_id=? AND jabatan_id=? AND tahun_ajaran_id=?", [$siswa_id, intval($jab_id), intval($ta_id)], "iii");
        if ($chk) {
            $stmt = $conn->prepare("UPDATE psts SET sumatif_harian_1=?,sumatif_harian_2=?,psts=?,rata_rata_kelas=?,kktp=?,tahun_ajaran_id=?,rombel_id=? WHERE siswa_id=? AND jabatan_id=? AND tahun_ajaran_id=?");
            $stmt->bind_param("dddddiiiii", $sh1,$sh2,$pst,$rata,$kktp,$ta_id,$rombel_id,$siswa_id,$jab_id,$ta_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO psts (siswa_id,jabatan_id,rombel_id,tahun_ajaran_id,sumatif_harian_1,sumatif_harian_2,psts,rata_rata_kelas,kktp) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("iiiiddddd", $siswa_id,$jab_id,$rombel_id,$ta_id,$sh1,$sh2,$pst,$rata,$kktp);
        }
        $stmt->execute(); $stmt->close();
    }

    // Simpan detail
    $cm = mb_substr(trim($_POST['capaian_materi'] ?? ''), 0, 5000);
    $ht = mb_substr(trim($_POST['hafalan_terakhir'] ?? ''), 0, 1000);
    $sk = intval($_POST['sakit'] ?? 0);
    $iz = intval($_POST['izin'] ?? 0);
    $tk = intval($_POST['tanpa_keterangan'] ?? 0);
    $ct = mb_substr(trim($_POST['catatan_walas'] ?? ''), 0, 5000);

    $chkd = fetch_one($conn, "SELECT id FROM psts_detail WHERE siswa_id=? AND tahun_ajaran_id=?", [$siswa_id, intval($ta_id)], "ii");
    if ($chkd) {
        $stmt = $conn->prepare("UPDATE psts_detail SET capaian_materi=?,hafalan_terakhir=?,sakit=?,izin=?,tanpa_keterangan=?,catatan_walas=?,tahun_ajaran_id=? WHERE siswa_id=? AND tahun_ajaran_id=?");
        $stmt->bind_param("ssiiisiii", $cm,$ht,$sk,$iz,$tk,$ct,$ta_id,$siswa_id,$ta_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO psts_detail (siswa_id,tahun_ajaran_id,capaian_materi,hafalan_terakhir,sakit,izin,tanpa_keterangan,catatan_walas) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->bind_param("iissiiis", $siswa_id,$ta_id,$cm,$ht,$sk,$iz,$tk,$ct);
    }
    $stmt->execute(); $stmt->close();

    set_flash('success', 'Data PSTS berhasil disimpan!');
    redirect(base_url("/pages/psts/cetak.php?siswa_id=$siswa_id"));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.psts-inp { max-width:1100px; margin:0 auto; }
.hdr-psts {
    background:linear-gradient(135deg,#7c3aed,#a855f7); border-radius:16px;
    padding:1.2rem 1.5rem; color:#fff; margin-bottom:1rem;
    box-shadow:0 8px 30px rgba(124,58,237,0.3);
}
.siswa-card {
    background:#fff; border-radius:14px; padding:1.2rem; margin-bottom:1rem;
    box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1px solid #f1f5f9;
}
.inp-tbl-wrap {
    background:#fff; border-radius:14px; overflow:hidden; margin-bottom:1rem;
    box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1px solid #f1f5f9;
}
.inp-tbl { width:100%; font-size:0.78rem; border-collapse:collapse; }
.inp-tbl th {
    font-size:0.65rem; font-weight:700; text-transform:uppercase; letter-spacing:0.3px;
    color:#64748b; background:#faf5ff; padding:0.7rem 0.5rem;
    border-bottom:2px solid #e9d5ff; text-align:center; white-space:nowrap;
}
.inp-tbl td { padding:0.5rem 0.4rem; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
.inp-tbl tr.sep td { background:#f3e8ff; font-weight:700; color:#7c3aed; padding:0.4rem 0.6rem; }
.inp-num {
    width:70px; text-align:center; border:1.5px solid #e2e8f0; border-radius:8px;
    padding:0.35rem 0.4rem; font-size:0.78rem; font-weight:600;
}
.inp-num:focus { border-color:#7c3aed; box-shadow:0 0 0 3px rgba(124,58,237,0.1); outline:none; }
.section-card {
    background:#fff; border-radius:14px; padding:1.2rem; margin-bottom:1rem;
    box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1px solid #f1f5f9;
}
.section-card h6 { font-weight:800; color:#7c3aed; margin-bottom:0.8rem; display:flex; align-items:center; gap:8px; }
</style>

<div class="psts-inp">
    <!-- HEADER -->
    <div class="hdr-psts">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="bi bi-pencil-square me-2"></i>Input Nilai PSTS</h4>
                <p class="mb-0 opacity-75" style="font-size:0.82rem;">Penilaian Sumatif Tengah Semester</p>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <a href="<?= base_url("/pages/psts/cetak.php?siswa_id=$siswa_id") ?>" class="btn btn-success btn-sm" target="_blank">
                    <i class="bi bi-printer-fill me-1"></i>Cetak PSTS
                </a>
            </div>
        </div>
    </div>

    <!-- INFO SISWA -->
    <div class="siswa-card">
        <div class="row g-2" style="font-size:0.85rem;">
            <div class="col-md-4"><strong>Nama Peserta Didik :</strong> <?= e($siswa['nama_lengkap']) ?></div>
            <div class="col-md-3"><strong>Kelas :</strong> <?= e($siswa['nama_kelas']) ?>/Fase <?= $fase ?></div>
            <div class="col-md-2"><strong>NIPDN :</strong> <?= e($siswa['nisn'] ?? '-') ?></div>
            <div class="col-md-3"><strong>Tahun Ajaran :</strong> <?= $ta_aktif ? e($ta_aktif['nama']) : '-' ?></div>
        </div>
    </div>

    <form method="POST">
        <?= csrf_field() ?>

        <!-- TABEL INPUT NILAI -->
        <div class="inp-tbl-wrap">
            <div class="table-responsive">
                <table class="inp-tbl">
                    <thead>
                        <tr>
                            <th width="30">No</th>
                            <th style="text-align:left; padding-left:8px;">Bidang Studi</th>
                            <th width="85">Sumatif<br>Harian 1</th>
                            <th width="85">Sumatif<br>Harian 2</th>
                            <th width="75">PSTS</th>
                            <th width="85">Rata-rata<br>Kelas</th>
                            <th width="80">KKTP</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $no = 1;
                    $is_lokal_started = false;
                    foreach ($jabatans as $j):
                        $jid = $j['id'];
                        $is_lokal = (strtoupper(substr($j['kode'],0,1)) === 'L' || strtoupper(substr($j['kode'],0,2)) === 'ML');
                        $ex = $existing[$jid] ?? null;

                        if ($is_lokal && !$is_lokal_started):
                            $is_lokal_started = true;
                    ?>
                        <tr class="sep"><td colspan="7">Muatan Lokal</td></tr>
                    <?php endif; ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td style="text-align:left; padding-left:8px; font-weight:600; white-space:nowrap;"><?= e($j['nama_jabatan']) ?></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $jid ?>][sh1]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['sumatif_harian_1'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $jid ?>][sh2]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['sumatif_harian_2'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $jid ?>][psts]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['psts'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $jid ?>][rata]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['rata_rata_kelas'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $jid ?>][kktp]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['kktp'] : '75' ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- CAPAIAN AL-QURAN -->
        <div class="section-card">
            <h6><i class="bi bi-book-fill"></i>Capaian Pembelajaran Al-Quran</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Capaian Materi</label>
                    <input type="text" name="capaian_materi" class="form-control form-control-sm" placeholder="Contoh: Ghorib Hal.15" value="<?= e($det['capaian_materi'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Hafalan Terakhir</label>
                    <input type="text" name="hafalan_terakhir" class="form-control form-control-sm" placeholder="Contoh: Al-Baqarah ayat 23" value="<?= e($det['hafalan_terakhir'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- KETIDAKHADIRAN -->
        <div class="section-card">
            <h6><i class="bi bi-calendar-x-fill"></i>Ketidakhadiran</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Sakit (Hari)</label>
                    <input type="number" name="sakit" class="form-control form-control-sm" min="0" value="<?= $det['sakit'] ?? 0 ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Izin (Hari)</label>
                    <input type="number" name="izin" class="form-control form-control-sm" min="0" value="<?= $det['izin'] ?? 0 ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Tanpa Keterangan (Hari)</label>
                    <input type="number" name="tanpa_keterangan" class="form-control form-control-sm" min="0" value="<?= $det['tanpa_keterangan'] ?? 0 ?>">
                </div>
            </div>
        </div>

        <!-- CATATAN WALI KELAS -->
        <div class="section-card">
            <h6><i class="bi bi-chat-left-text-fill"></i>Catatan Wali Kelas</h6>
            <textarea name="catatan_walas" class="form-control" rows="3" placeholder="Masukkan catatan untuk siswa..."><?= e($det['catatan_walas'] ?? '') ?></textarea>
        </div>

        <!-- SUBMIT -->
        <div class="text-end mb-4">
            <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-secondary me-2">
                <i class="bi bi-x-circle me-1"></i>Batal
            </a>
            <button type="submit" class="btn btn-primary btn-lg px-5">
                <i class="bi bi-save me-2"></i>Simpan & Cetak PSTS
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
