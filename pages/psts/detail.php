<?php
$page_title = 'Detail PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';

$siswa_id = intval($_GET['siswa_id'] ?? 0);
if (!$siswa_id) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

ensure_psts_tables($conn);

$siswa = fetch_one($conn, "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id = ?", [$siswa_id], "i");
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? 0;

$fase = match(intval($siswa['tingkat'])) { 7=>'D', 8=>'E', 9=>'F', default=>'D' };

// Existing detail (scope: tahun ajaran aktif)
$det = fetch_one($conn, "SELECT * FROM psts_detail WHERE siswa_id=? AND tahun_ajaran_id=? LIMIT 1", [$siswa_id, $ta_id], "ii");

// Nilai (scope: tahun ajaran aktif) — filter by tingkat siswa
$siswa_tingkat = intval($siswa['tingkat']);
$all_nilai = fetch_all($conn, "SELECT p.*, j.nama_jabatan, j.kode, j.tingkat FROM psts p JOIN jabatan j ON p.jabatan_id=j.id WHERE p.siswa_id=? AND p.tahun_ajaran_id=? ORDER BY j.urutan ASC, j.id ASC", [$siswa_id, $ta_id], "ii");
$nilai_rows = array_filter($all_nilai, function($n) use ($siswa_tingkat) {
    $t = intval($n['tingkat'] ?? 0);
    if ($t === 0) return true;
    if ($t === 89 && ($siswa_tingkat === 8 || $siswa_tingkat === 9)) return true;
    return $t === $siswa_tingkat;
});

$t_sh1 = $t_sh2 = $t_psts = $cnt = 0;
foreach ($nilai_rows as $n) { $t_sh1 += $n['sumatif_harian_1']; $t_sh2 += $n['sumatif_harian_2']; $t_psts += $n['psts']; $cnt++; }

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.dt-hdr { background:linear-gradient(135deg,#7c3aed,#a855f7); border-radius:20px; padding:1.2rem 1.5rem; color:#fff; margin-bottom:1rem; box-shadow:0 8px 30px rgba(124,58,237,0.3); }
.dt-card { background:#fff; border-radius:14px; padding:1.2rem; box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1px solid #f1f5f9; margin-bottom:1rem; }
.dt-card h6 { font-weight:800; color:#7c3aed; margin-bottom:0.8rem; padding-bottom:0.5rem; border-bottom:2px solid #f3e8ff; display:flex; align-items:center; gap:8px; }
.dt-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(140px,1fr)); gap:0.8rem; }
.dt-item { background:linear-gradient(135deg,#faf5ff,#f3e8ff); border-radius:12px; padding:0.9rem; border:1px solid #e9d5ff; text-align:center; }
.dt-item .val { font-size:1.6rem; font-weight:900; color:#7c3aed; }
.dt-item .lbl { font-size:0.65rem; color:#64748b; font-weight:600; text-transform:uppercase; letter-spacing:0.3px; margin-top:0.3rem; }
.mapel-row { display:flex; align-items:center; padding:0.7rem 0.8rem; background:#f8fafc; border-radius:10px; border:1px solid #e9d5ff; margin-bottom:0.5rem; transition:all 0.2s; }
.mapel-row:hover { background:#f3e8ff; transform:translateX(3px); }
.mapel-name { font-weight:700; color:#0f172a; min-width:180px; }
.mapel-scores { display:flex; gap:6px; margin-left:auto; }
.score-chip { background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:3px 8px; text-align:center; min-width:60px; }
.score-chip .sv { font-weight:800; color:#7c3aed; font-size:0.85rem; }
.score-chip .sl { font-size:0.58rem; color:#94a3b8; font-weight:600; }
</style>

<div style="max-width:1000px; margin:0 auto;">
    <div class="dt-hdr">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-0"><i class="bi bi-clipboard-data me-2"></i>Detail PSTS</h4>
                <small class="opacity-75"><?= e($siswa['nama_lengkap']) ?> — <?= e($siswa['nama_kelas']) ?></small>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= base_url("/pages/psts/input.php?siswa_id=$siswa_id") ?>" class="btn btn-outline-light btn-sm"><i class="bi bi-pencil-square me-1"></i>Ubah</a>
                <a href="<?= base_url("/pages/psts/cetak.php?siswa_id=$siswa_id") ?>" class="btn btn-light btn-sm" target="_blank"><i class="bi bi-printer-fill me-1"></i>Cetak</a>
                <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
            </div>
        </div>
    </div>

    <!-- Rata-rata -->
    <div class="dt-card">
        <h6><i class="bi bi-graph-up"></i>Ringkasan Nilai</h6>
        <div class="dt-grid">
            <div class="dt-item"><div class="val"><?= $cnt > 0 ? number_format($t_sh1/$cnt,1) : 0 ?></div><div class="lbl">Rata-rata SH 1</div></div>
            <div class="dt-item"><div class="val"><?= $cnt > 0 ? number_format($t_sh2/$cnt,1) : 0 ?></div><div class="lbl">Rata-rata SH 2</div></div>
            <div class="dt-item"><div class="val"><?= $cnt > 0 ? number_format($t_psts/$cnt,1) : 0 ?></div><div class="lbl">Rata-rata PSTS</div></div>
            <div class="dt-item"><div class="val"><?= $cnt ?></div><div class="lbl">Total Mapel</div></div>
        </div>
    </div>

    <!-- Per Mapel -->
    <div class="dt-card">
        <h6><i class="bi bi-book-fill"></i>Nilai per Mata Pelajaran</h6>
        <?php foreach ($nilai_rows as $n): ?>
        <div class="mapel-row">
            <div class="mapel-name"><?= e($n['nama_jabatan']) ?></div>
            <div class="mapel-scores">
                <div class="score-chip"><div class="sl">SH1</div><div class="sv"><?= number_format($n['sumatif_harian_1'],0) ?></div></div>
                <div class="score-chip"><div class="sl">SH2</div><div class="sv"><?= number_format($n['sumatif_harian_2'],0) ?></div></div>
                <div class="score-chip"><div class="sl">PSTS</div><div class="sv"><?= number_format($n['psts'],0) ?></div></div>
                <div class="score-chip"><div class="sl">KKTP</div><div class="sv"><?= number_format($n['kktp'],0) ?></div></div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($nilai_rows)): ?>
            <div class="text-center text-muted py-4"><i class="bi bi-inbox d-block mb-2" style="font-size:2rem; opacity:0.3;"></i>Belum ada data nilai</div>
        <?php endif; ?>
    </div>

    <?php if ($det): ?>
    <!-- Al-Quran & Ketidakhadiran -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
        <div class="dt-card">
            <h6><i class="bi bi-book-half"></i>Capaian Al-Quran</h6>
            <div class="info-row" style="padding:0.6rem; background:#faf5ff; border-radius:8px; margin-bottom:0.5rem;">
                <div style="min-width:100px; font-weight:700; font-size:0.82rem;">Capaian Materi</div>
                <div style="font-size:0.82rem;">: <?= e($det['capaian_materi'] ?? '-') ?></div>
            </div>
            <div class="info-row" style="padding:0.6rem; background:#faf5ff; border-radius:8px;">
                <div style="min-width:100px; font-weight:700; font-size:0.82rem;">Hafalan Terakhir</div>
                <div style="font-size:0.82rem;">: <?= e($det['hafalan_terakhir'] ?? '-') ?></div>
            </div>
        </div>
        <div class="dt-card">
            <h6><i class="bi bi-calendar-x"></i>Ketidakhadiran</h6>
            <div class="dt-grid" style="grid-template-columns:1fr 1fr 1fr;">
                <div class="dt-item"><div class="val" style="font-size:1.3rem;"><?= $det['sakit'] ?? 0 ?></div><div class="lbl">Sakit</div></div>
                <div class="dt-item"><div class="val" style="font-size:1.3rem;"><?= $det['izin'] ?? 0 ?></div><div class="lbl">Izin</div></div>
                <div class="dt-item"><div class="val" style="font-size:1.3rem;"><?= $det['tanpa_keterangan'] ?? 0 ?></div><div class="lbl">Alpha</div></div>
            </div>
        </div>
    </div>

    <!-- Catatan -->
    <div class="dt-card">
        <h6><i class="bi bi-chat-left-text"></i>Catatan Wali Kelas</h6>
        <div style="background:#faf5ff; border-radius:10px; padding:0.8rem 1rem; border:1px solid #e9d5ff; min-height:40px;">
            <?= nl2br(e($det['catatan_walas'] ?? 'Tidak ada catatan')) ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
