<?php
$page_title = 'Edit Surat';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/surat/index.php'));

$stmt = $conn->prepare("SELECT * FROM surat WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$surat = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$surat) { set_flash('danger', 'Surat tidak ditemukan!'); redirect(base_url('/pages/surat/index.php')); }

// Parse notulen_rapat keterangan into structured fields
if ($surat['jenis'] === 'notulen_rapat' && !empty($surat['keterangan'])) {
    $ket = $surat['keterangan'];
    $surat['presensi_hadir'] = '';
    $surat['presensi_tidak_hadir'] = '';
    $surat['presensi_tamu'] = '';
    $surat['isi_notulen'] = '';
    $surat['keputusan'] = '';
    $surat['tindak_lanjut'] = '';

    // Extract sections using regex
    if (preg_match('/PRESENSI.*?Hadir:\s*\n(.+?)(?=\n\nTidak Hadir)/s', $ket, $m)) $surat['presensi_hadir'] = trim($m[1]);
    if (preg_match('/Tidak Hadir:\s*\n(.+?)(?=\n\n(?:Tamu:|---))/s', $ket, $m)) $surat['presensi_tidak_hadir'] = trim($m[1]);
    if (preg_match('/Tamu:\s*\n(.+?)(?=\n\n---)/s', $ket, $m)) $surat['presensi_tamu'] = trim($m[1]);
    if (preg_match('/PEMBAHASAN.*?\n(.+?)(?=---.*?KEPUTUSAN)/s', $ket, $m)) $surat['isi_notulen'] = trim($m[1]);
    if (preg_match('/KEPUTUSAN.*?\n(.+?)(?=---.*?TINDAK LANJUT)/s', $ket, $m)) $surat['keputusan'] = trim($m[1]);
    if (preg_match('/TINDAK LANJUT.*?\n(.+)$/s', $ket, $m)) $surat['tindak_lanjut'] = trim($m[1]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nomor = mb_substr(trim($_POST['nomor_surat'] ?? ''), 0, 50);
    $jenis = $_POST['jenis'] ?? 'masuk';
    $perihal = mb_substr(trim($_POST['perihal'] ?? ''), 0, 255);
    $pengirim = mb_substr(trim($_POST['pengirim'] ?? ''), 0, 100);
    $penerima = mb_substr(trim($_POST['penerima'] ?? ''), 0, 100);
    $tgl_surat = $_POST['tanggal_surat'] ?? '';
    $tgl_diterima = $_POST['tanggal_diterima'] ?? '';
    $status = $_POST['status'] ?? 'diterima';

    // Surat tugas specific fields
    $waktu = mb_substr(trim($_POST['waktu'] ?? ''), 0, 50);
    $lokasi = mb_substr(trim($_POST['lokasi'] ?? ''), 0, 100);

    // Handle surat_tugas: multi-guru selection
    $penerima_data = null;
    if ($jenis === 'surat_tugas' && !empty($_POST['penerima_data'])) {
        $penerima_data = mb_substr(trim($_POST['penerima_data']), 0, 10000);
        $decoded = json_decode($penerima_data, true);
        if (is_array($decoded) && !empty($decoded)) {
            $penerima_data = json_encode($decoded);
            if (empty($penerima)) {
                $penerima = $decoded[0]['nama'] ?? '';
            }
        } else {
            $penerima_data = null;
        }
    }

    $ket_parts = [];
    $skip_fields = ['nomor_surat','jenis','perihal','pengirim','penerima','tanggal_surat','tanggal_diterima','status','csrf_token','penerima_data','guru_ids'];
    if ($jenis === 'notulen_rapat') {
        // Build structured notulen for keterangan
        $notulen = "NOTULEN RAPAT\n";
        $notulen .= "=====================================\n\n";
        $notulen .= "Hari/Tanggal : " . date('d/m/Y', strtotime($tgl_surat ?: date('Y-m-d'))) . "\n";
        $notulen .= "Waktu        : " . ($_POST['waktu_mulai'] ?? '-') . " - " . ($_POST['waktu_selesai'] ?? '-') . "\n";
        $notulen .= "Lokasi       : " . ($_POST['tempat'] ?? '-') . "\n";
        $notulen .= "Kegiatan     : $perihal\n";
        $notulen .= "Pimpinan Rapat : $pengirim\n";
        $notulen .= "Notulis        : $penerima\n\n";
        $notulen .= "-------------------------------------\nPRESENSI\n-------------------------------------\n";
        $hadir = mb_substr(trim($_POST['presensi_hadir'] ?? ''), 0, 5000);
        $notHadir = mb_substr(trim($_POST['presensi_tidak_hadir'] ?? ''), 0, 5000);
        $tamu = mb_substr(trim($_POST['presensi_tamu'] ?? ''), 0, 1000);
        $notulen .= "Hadir:\n" . ($hadir ?: '-') . "\n\n";
        $notulen .= "Tidak Hadir:\n" . ($notHadir ?: '-') . "\n\n";
        if ($tamu) $notulen .= "Tamu:\n$tamu\n\n";
        $notulen .= "-------------------------------------\nISI NOTULEN / PEMBAHASAN\n-------------------------------------\n";
        $notulen .= (trim($_POST['isi_notulen'] ?? '') ?: '-') . "\n\n";
        $notulen .= "-------------------------------------\nKEPUTUSAN / KESIMPULAN\n-------------------------------------\n";
        $notulen .= (trim($_POST['keputusan'] ?? '') ?: '-') . "\n\n";
        $notulen .= "-------------------------------------\nTINDAK LANJUT\n-------------------------------------\n";
        $notulen .= (trim($_POST['tindak_lanjut'] ?? '') ?: '-') . "\n";
        $keterangan = $notulen;
    } else {
        foreach ($_POST as $k => $v) {
            if (in_array($k, $skip_fields)) continue;
            if (is_array($v)) continue;
            if (!empty(trim($v))) {
                $label = ucwords(str_replace('_', ' ', $k));
                $ket_parts[] = "$label: " . trim($v);
            }
        }
        $keterangan = implode("\n", $ket_parts);
    }

    if (empty($perihal)) {
        $error = 'Perihal surat harus diisi!';
    } else {
        // Surat tugas: update waktu & lokasi ke kolom terpisah
        if ($jenis === 'surat_tugas') {
            $stmt = $conn->prepare("UPDATE surat SET nomor_surat=?, jenis=?, perihal=?, pengirim=?, penerima=?, penerima_data=?, waktu=?, lokasi=?, tanggal_surat=?, tanggal_diterima=?, keterangan=?, status=? WHERE id=?");
            $stmt->bind_param("ssssssssssssi", $nomor, $jenis, $perihal, $pengirim, $penerima, $penerima_data, $waktu, $lokasi, $tgl_surat, $tgl_diterima, $keterangan, $status, $id);
        } else {
            $stmt = $conn->prepare("UPDATE surat SET nomor_surat=?, jenis=?, perihal=?, pengirim=?, penerima=?, penerima_data=?, tanggal_surat=?, tanggal_diterima=?, keterangan=?, status=? WHERE id=?");
            $stmt->bind_param("ssssssssssi", $nomor, $jenis, $perihal, $pengirim, $penerima, $penerima_data, $tgl_surat, $tgl_diterima, $keterangan, $status, $id);
        }
        if ($stmt->execute()) {
            set_flash('success', 'Surat berhasil diupdate!');
            $redirect_map = ['edaran'=>'edaran.php','keterangan'=>'keterangan.php','nota_dinas'=>'nota_dinas.php','sk_guru'=>'sk_guru.php','surat_tugas'=>'surat_tugas.php','notulen_rapat'=>'notulen_rapat.php'];
            $redir = isset($redirect_map[$jenis]) ? $redirect_map[$jenis] : 'index.php';
            redirect(base_url('/pages/surat/'.$redir));
        } else {
            error_log("Surat edit error: " . $conn->error);
        $error = 'Gagal update data. Silakan coba lagi.';
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';

$jenis_list = [
    'masuk' => ['label' => 'Surat Masuk', 'icon' => 'bi-envelope-arrow-down-fill', 'color' => '#0891b2', 'bg' => '#ecfeff'],
    'keluar' => ['label' => 'Surat Keluar', 'icon' => 'bi-envelope-arrow-up-fill', 'color' => '#64748b', 'bg' => '#f1f5f9'],
    'edaran' => ['label' => 'Surat Edaran', 'icon' => 'bi-megaphone-fill', 'color' => '#d97706', 'bg' => '#fffbeb'],
    'keterangan' => ['label' => 'Surat Keterangan', 'icon' => 'bi-file-earmark-text-fill', 'color' => '#2563eb', 'bg' => '#eff6ff'],
    'nota_dinas' => ['label' => 'Nota Dinas', 'icon' => 'bi-sticky-fill', 'color' => '#dc2626', 'bg' => '#fef2f2'],
    'sk_guru' => ['label' => 'SK Guru', 'icon' => 'bi-person-badge-fill', 'color' => '#9333ea', 'bg' => '#faf5ff'],
    'surat_tugas' => ['label' => 'Surat Tugas', 'icon' => 'bi-clipboard-check-fill', 'color' => '#059669', 'bg' => '#ecfdf5'],
    'notulen_rapat' => ['label' => 'Notulen Rapat', 'icon' => 'bi-journal-text', 'color' => '#2563eb', 'bg' => '#eff6ff'],
];

$jenisInfo = $jenis_list[$surat['jenis']] ?? $jenis_list['masuk'];
$redirect_map = ['edaran'=>'edaran.php','keterangan'=>'keterangan.php','nota_dinas'=>'nota_dinas.php','sk_guru'=>'sk_guru.php','surat_tugas'=>'surat_tugas.php','notulen_rapat'=>'notulen_rapat.php'];
?>

<style>
.form-hero {
    background: linear-gradient(135deg, <?= $jenisInfo['color'] ?> 0%, <?= $jenisInfo['color'] ?>cc 100%);
    border-radius:18px; padding:1.5rem 2rem; color:#fff;
    position:relative; overflow:hidden; margin-bottom:1.5rem;
}
.form-hero::before { content:''; position:absolute; top:-50px; right:-40px; width:200px; height:200px; background:radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%); border-radius:50%; }
.form-hero::after { content:''; position:absolute; bottom:-60px; left:30%; width:180px; height:180px; background:radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%); border-radius:50%; }
.form-hero h4 { font-weight:800; margin-bottom:0.2rem; position:relative; z-index:1; }
.form-hero p { opacity:0.85; margin-bottom:0; font-size:0.82rem; position:relative; z-index:1; }
.form-section { background:#fff; border-radius:14px; padding:1.2rem 1.4rem; box-shadow:0 2px 10px rgba(0,0,0,0.04); margin-bottom:1rem; border:1px solid #f1f5f9; }
.form-section-title { font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:0.8rem; padding-bottom:0.5rem; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; gap:6px; }
.form-control, .form-select { border-radius:10px; border:1.5px solid #e2e8f0; font-size:0.85rem; padding:0.55rem 0.8rem; transition:border-color 0.2s, box-shadow 0.2s; }
.form-control:focus, .form-select:focus { border-color:<?= $jenisInfo['color'] ?>; box-shadow:0 0 0 3px <?= $jenisInfo['color'] ?>20; }
.form-label { font-size:0.78rem; font-weight:600; color:#334155; margin-bottom:0.3rem; }
.form-text { font-size:0.7rem; }
.btn-update { background:<?= $jenisInfo['color'] ?>; color:#fff; border:none; border-radius:10px; padding:0.55rem 1.8rem; font-weight:600; font-size:0.85rem; transition:all 0.2s; }
.btn-update:hover { opacity:0.9; color:#fff; transform:translateY(-1px); box-shadow:0 4px 15px <?= $jenisInfo['color'] ?>40; }
</style>

<div class="no-print mb-3">
    <?php $back = isset($redirect_map[$surat['jenis']]) ? $redirect_map[$surat['jenis']] : 'index.php'; ?>
    <a href="<?= base_url('/pages/surat/'.$back) ?>" class="btn btn-sm" style="background:#f1f5f9; color:#64748b; border-radius:8px;">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="form-hero">
    <h4><i class="bi bi-pencil-square me-2"></i>Edit <?= $jenisInfo['label'] ?></h4>
    <p>Ubah data surat #<?= e($surat['nomor_surat'] ?? $surat['id']) ?></p>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2" style="border-radius:10px; font-size:0.85rem;">
        <i class="bi bi-exclamation-triangle-fill"></i> <?= e($error) ?>
    </div>
<?php endif; ?>

<form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="jenis" value="<?= e($surat['jenis']) ?>">

    <?php if ($surat['jenis'] === 'masuk'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-info-circle" style="color:#0891b2;"></i> Informasi Surat Masuk</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor Surat <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Surat <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Diterima</label><input type="date" name="tanggal_diterima" class="form-control" value="<?= e($surat['tanggal_diterima']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-building" style="color:#0891b2;"></i> Pengirim & Perihal</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Asal Surat <span class="text-danger">*</span></label><input type="text" name="pengirim" class="form-control" required value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Ditujukan Kepada</label><input type="text" name="penerima" class="form-control" value="<?= e($surat['penerima']) ?>"></div>
            <div class="col-12"><label class="form-label">Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-chat-left-text" style="color:#0891b2;"></i> Keterangan</div>
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label">Isi / Ringkasan</label><textarea name="keterangan" class="form-control" rows="3"><?= e($surat['keterangan']) ?></textarea></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Diterima</option>
                    <option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Diproses</option>
                    <option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>

    <?php elseif ($surat['jenis'] === 'keluar'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-info-circle" style="color:#64748b;"></i> Informasi Surat Keluar</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor Surat <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Surat <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📤 Terkirim</option>
                    <option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Diproses</option>
                    <option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-send" style="color:#64748b;"></i> Penerima & Perihal</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Ditujukan Kepada <span class="text-danger">*</span></label><input type="text" name="penerima" class="form-control" required value="<?= e($surat['penerima']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Pengirim (Dari)</label><input type="text" name="pengirim" class="form-control" value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-12"><label class="form-label">Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-chat-left-text" style="color:#64748b;"></i> Isi Surat</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Isi / Ringkasan</label><textarea name="keterangan" class="form-control" rows="3"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <?php elseif ($surat['jenis'] === 'edaran'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-info-circle" style="color:#b45309;"></i> Informasi Edaran</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select"><option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Berlaku</option><option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Dalam Proses</option><option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option></select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-megaphone" style="color:#b45309;"></i> Detail Edaran</div>
        <div class="row g-3">
            <div class="col-12"><label class="form-label">Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Dikeluarkan Oleh</label><input type="text" name="pengirim" class="form-control" value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Target Audiens</label><input type="text" name="penerima" class="form-control" value="<?= e($surat['penerima']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-chat-left-text" style="color:#b45309;"></i> Isi Edaran</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Isi / Poin-Poin</label><textarea name="keterangan" class="form-control" rows="5"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <?php elseif ($surat['jenis'] === 'keterangan'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-info-circle" style="color:#1d4ed8;"></i> Informasi Surat Keterangan</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select"><option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Diterbitkan</option><option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Diproses</option><option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option></select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-person" style="color:#1d4ed8;"></i> Data Yang Bersangkutan</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Yang Diberi Keterangan <span class="text-danger">*</span></label><input type="text" name="penerima" class="form-control" required value="<?= e($surat['penerima']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Keperluan <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Diterbitkan Oleh</label><input type="text" name="pengirim" class="form-control" value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Berlaku Hingga</label><input type="date" name="tanggal_diterima" class="form-control" value="<?= e($surat['tanggal_diterima']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-chat-left-text" style="color:#1d4ed8;"></i> Isi Keterangan</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Uraian</label><textarea name="keterangan" class="form-control" rows="4"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <?php elseif ($surat['jenis'] === 'nota_dinas'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-info-circle" style="color:#b91c1c;"></i> Informasi Nota Dinas</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select"><option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Diterima</option><option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Diproses</option><option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option></select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-sticky" style="color:#b91c1c;"></i> Detail Nota Dinas</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Dari <span class="text-danger">*</span></label><input type="text" name="pengirim" class="form-control" required value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Kepada <span class="text-danger">*</span></label><input type="text" name="penerima" class="form-control" required value="<?= e($surat['penerima']) ?>"></div>
            <div class="col-12"><label class="form-label">Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-chat-left-text" style="color:#b91c1c;"></i> Isi Nota Dinas</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Isi / Intruksi</label><textarea name="keterangan" class="form-control" rows="4"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <?php elseif ($surat['jenis'] === 'sk_guru'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-info-circle" style="color:#6b21a8;"></i> Informasi SK</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor SK <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal SK <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select"><option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Diterbitkan</option><option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Diproses</option><option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Berlaku</option></select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-person-badge" style="color:#6b21a8;"></i> Data Guru</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Nama Guru <span class="text-danger">*</span></label><input type="text" name="penerima" class="form-control" required value="<?= e($surat['penerima']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Jabatan / Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Dikeluarkan Oleh</label><input type="text" name="pengirim" class="form-control" value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Berlaku Hingga</label><input type="date" name="tanggal_diterima" class="form-control" value="<?= e($surat['tanggal_diterima']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-chat-left-text" style="color:#6b21a8;"></i> Isi SK</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Uraian</label><textarea name="keterangan" class="form-control" rows="4"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <?php elseif ($surat['jenis'] === 'surat_tugas'): ?>
    <?php
    // Ambil data guru untuk dropdown
    $guru_list_edit = $conn->query("SELECT id, nama_lengkap, mata_kuliah, nip FROM guru WHERE status='aktif' ORDER BY nama_lengkap")->fetch_all(MYSQLI_ASSOC);
    // Parse existing penerima_data
    $existing_gurus = [];
    if (!empty($surat['penerima_data'])) {
        $decoded = json_decode($surat['penerima_data'], true);
        if (is_array($decoded)) {
            $existing_gurus = $decoded;
        }
    }
    ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-info-circle" style="color:#065f46;"></i> Informasi Surat Tugas</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nomor <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select"><option value="diterima" <?= $surat['status']=='diterima'?'selected':'' ?>>📥 Diterbitkan</option><option value="diproses" <?= $surat['status']=='diproses'?'selected':'' ?>>⏳ Berlangsung</option><option value="selesai" <?= $surat['status']=='selesai'?'selected':'' ?>>✅ Selesai</option></select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-people-fill" style="color:#065f46;"></i> Guru yang Ditugaskan</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Pilih Guru (bisa multiple)</label>
                <select name="guru_ids[]" id="guruSelect" class="form-select" multiple size="8" style="border-radius:10px;">
                    <?php foreach ($guru_list_edit as $g):
                        // Check if this guru is in existing data
                        $selected = false;
                        foreach ($existing_gurus as $eg) {
                            if (($eg['nama'] ?? '') === $g['nama_lengkap']) {
                                $selected = true;
                                break;
                            }
                        }
                    ?>
                        <option value="<?= $g['id'] ?>" data-nama="<?= e($g['nama_lengkap']) ?>" data-jabatan="<?= e($g['mata_kuliah'] ?: 'Guru') ?>" data-nip="<?= e($g['nip'] ?? '') ?>" <?= $selected ? 'selected' : '' ?>>
                            <?= e($g['nama_lengkap']) ?> — <?= e($g['mata_kuliah'] ?: 'Guru') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text text-muted">Tekan Ctrl/Cmd + klik untuk memilih beberapa guru.</div>
                <input type="hidden" name="penerima_data" id="penerimaDataInput" value="<?= e($surat['penerima_data'] ?? '') ?>">
            </div>
        </div>
        <!-- Preview Tabel Guru -->
        <div id="guruPreview" style="margin-top:12px; <?= !empty($existing_gurus) ? '' : 'display:none;' ?>">
            <label class="form-label fw-semibold" style="color:#065f46;"><i class="bi bi-table me-1"></i>Preview Tabel Guru:</label>
            <div style="border:1px solid #d1fae5; border-radius:8px; overflow:hidden;">
                <table class="table table-sm mb-0" style="font-size:0.8rem;">
                    <thead style="background:#d1fae5;">
                        <tr>
                            <th style="width:40px; text-align:center;">No</th>
                            <th>Nama Guru</th>
                            <th>Jabatan</th>
                        </tr>
                    </thead>
                    <tbody id="guruPreviewBody"></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-clipboard-check" style="color:#065f46;"></i> Detail Tugas</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Ditugaskan Oleh</label><input type="text" name="pengirim" class="form-control" value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Jenis Tugas / Perihal <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Waktu Pelaksanaan</label><input type="text" name="waktu" class="form-control" value="<?= e($surat['waktu'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Lokasi</label><input type="text" name="lokasi" class="form-control" value="<?= e($surat['lokasi'] ?? '') ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-chat-left-text" style="color:#065f46;"></i> Keterangan Tugas</div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Deskripsi</label><textarea name="keterangan" class="form-control" rows="4"><?= e($surat['keterangan']) ?></textarea></div></div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const guruSelect = document.getElementById('guruSelect');
        const previewBody = document.getElementById('guruPreviewBody');
        const previewDiv = document.getElementById('guruPreview');
        const hiddenInput = document.getElementById('penerimaDataInput');

        function updatePreview() {
            const selected = Array.from(guruSelect.selectedOptions);
            previewBody.innerHTML = '';
            if (selected.length === 0) {
                previewDiv.style.display = 'none';
                hiddenInput.value = '';
                return;
            }
            previewDiv.style.display = 'block';
            const data = [];
            selected.forEach((opt, i) => {
                const nama = opt.dataset.nama;
                const jabatan = opt.dataset.jabatan;
                data.push({nama: nama, jabatan: jabatan});
                const tr = document.createElement('tr');
                tr.innerHTML = '<td style="text-align:center;">' + (i + 1) + '</td><td>' + nama + '</td><td>' + jabatan + '</td>';
                previewBody.appendChild(tr);
            });
            hiddenInput.value = JSON.stringify(data);
        }

        if (guruSelect) {
            guruSelect.addEventListener('change', updatePreview);
            // Initialize preview on load
            updatePreview();
        }
    });
    </script>

    <?php elseif ($surat['jenis'] === 'notulen_rapat'): ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-info-circle" style="color:#1e3a5f;"></i> Informasi Rapat</div>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Nomor Notulen <span class="text-danger">*</span></label><input type="text" name="nomor_surat" class="form-control" required value="<?= e($surat['nomor_surat']) ?>"></div>
            <div class="col-md-3"><label class="form-label">Hari/Tanggal <span class="text-danger">*</span></label><input type="date" name="tanggal_surat" class="form-control" required value="<?= e($surat['tanggal_surat']) ?>"></div>
            <div class="col-md-3"><label class="form-label">Waktu Mulai</label><input type="time" name="waktu_mulai" class="form-control" value="<?= e($surat['waktu_mulai'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label">Waktu Selesai</label><input type="time" name="waktu_selesai" class="form-control" value="<?= e($surat['waktu_selesai'] ?? '') ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-geo-alt" style="color:#1e3a5f;"></i> Lokasi & Kegiatan</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Lokasi/Tempat Rapat <span class="text-danger">*</span></label><input type="text" name="tempat" class="form-control" required value="<?= e($surat['tempat'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Kegiatan/Agenda <span class="text-danger">*</span></label><input type="text" name="perihal" class="form-control" required value="<?= e($surat['perihal']) ?>"></div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-person-badge" style="color:#1e3a5f;"></i> Pimpinan & Notulis</div>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Pimpinan Rapat <span class="text-danger">*</span></label><input type="text" name="pengirim" class="form-control" required value="<?= e($surat['pengirim']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Notulis <span class="text-danger">*</span></label><input type="text" name="penerima" class="form-control" required value="<?= e($surat['penerima']) ?>"></div>
        </div>
    </div>

    <!-- Voice Note Panel -->
    <div class="form-section" id="voiceNotePanel" style="border: 2px dashed #3b82f6; background: linear-gradient(135deg, #eff6ff 0%, #f0f9ff 100%);">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-mic-fill" style="color:#ef4444;"></i> Voice Note - Rekam Rapat</div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:1rem;">
            Rekam percakapan rapat secara real-time. Transkrip akan otomatis tercatat dan bisa dirangkum dengan AI.
            <a href="<?= base_url('/pages/settings/gemini.php') ?>" target="_blank" style="color:#3b82f6; font-size:0.72rem;">
                <i class="bi bi-gear me-1"></i>Pengaturan Gemini AI
            </a>
        </p>

        <!-- Control Buttons -->
        <div class="d-flex gap-2 flex-wrap mb-3">
            <button type="button" id="btnStartRecord" class="btn btn-sm" style="background:#ef4444; color:#fff; border-radius:8px; padding:0.5rem 1rem;">
                <i class="bi bi-mic-fill me-1"></i> Mulai Rekam
            </button>
            <button type="button" id="btnBtnStopRecord" class="btn btn-sm" style="background:#6b7280; color:#fff; border-radius:8px; padding:0.5rem 1rem; opacity:0.5;" disabled>
                <i class="bi bi-stop-fill me-1"></i> Stop
            </button>
            <button type="button" id="btnResetTranscript" class="btn btn-sm btn-outline-secondary" style="border-radius:8px; padding:0.5rem 1rem;">
                <i class="bi bi-trash me-1"></i> Reset
            </button>
            <button type="button" id="btnSummarize" class="btn btn-sm" style="background:#22c55e; color:#fff; border-radius:8px; padding:0.5rem 1rem; opacity:0.5;" disabled>
                <i class="bi bi-lightbulb me-1"></i> Rangkuman
            </button>
            <button type="button" id="btnNotulen" class="btn btn-sm" style="background:#8b5cf6; color:#fff; border-radius:8px; padding:0.5rem 1rem; opacity:0.5;" disabled>
                <i class="bi bi-robot me-1"></i> Buat Notulen
            </button>
        </div>

        <!-- Status -->
        <div id="voiceStatus" class="voice-status voice-status-idle mb-2" style="font-size:0.78rem; padding:0.5rem 0.8rem; border-radius:8px; background:#f8fafc; color:#64748b;">
            🎤 Siap merekam
        </div>

        <!-- Transcript Display -->
        <label class="form-label fw-semibold" style="font-size:0.78rem; color:#1e3a5f;">
            <i class="bi bi-chat-left-text me-1"></i>Transkrip Real-time:
        </label>
        <textarea id="voiceTranscript" class="form-control" rows="4" readonly
                  placeholder="Transkrip akan muncul di sini saat Anda berbicara..."
                  style="background:#fff; border:1px solid #e2e8f0; font-size:0.82rem; color:#334155;"></textarea>

        <div class="mt-2" style="font-size:0.7rem; color:#94a3b8;">
            <i class="bi bi-info-circle me-1"></i>
            Transkrip disimpan sementara di browser. Klik "Rangkuman" atau "Buat Notulen" untuk memproses.
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-people-fill" style="color:#1e3a5f;"></i> Presensi / Daftar Hadir</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Hadir</label>
                <textarea name="presensi_hadir" class="form-control" rows="3" placeholder="Tulis nama yang hadir, satu per baris atau koma.&#10;Contoh: Budi (Kepala Sekolah), Siti (Wali Kelas 7A), Ahmad (Guru Matematika)"><?= e($surat['presensi_hadir'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">Tidak Hadir</label>
                <textarea name="presensi_tidak_hadir" class="form-control" rows="2" placeholder="Nama + keterangan (sakit/izin/tugas lain)&#10;Contoh: Andi (sakit), Rina (izin)"><?= e($surat['presensi_tidak_hadir'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">Undangan / Tamu</label>
                <textarea name="presensi_tamu" class="form-control" rows="2" placeholder="Tamu undangan jika ada"><?= e($surat['presensi_tamu'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-chat-left-dots" style="color:#1e3a5f;"></i> Isi Notulen / Pembahasan</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Pembahasan / Notulensi Rapat</label>
                <textarea name="isi_notulen" id="keterangan" class="form-control" rows="8" placeholder="Tuliskan poin-poin pembahasan dalam rapat secara lengkap dan terstruktur.&#10;&#10;Contoh:&#10;1. Pembukaan - Pimpinan rapat membuka acara pada pukul 08.00 WIB...&#10;2. Pembahasan Kurikulum - ...&#10;3. Pembahasan Kegiatan Sekolah - ..."><?= e($surat['isi_notulen'] ?? $surat['keterangan'] ?? '') ?></textarea>
                <small class="text-muted" style="font-size:0.7rem;">
                    <i class="bi bi-robot me-1"></i>Hasil AI "Buat Notulen" akan otomatis mengisi kolom ini.
                </small>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-check2-square" style="color:#1e3a5f;"></i> Keputusan / Kesimpulan</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Keputusan Rapat</label>
                <textarea name="keputusan" class="form-control" rows="4" placeholder="Tuliskan keputusan/kesimpulan yang diambil dalam rapat.&#10;Contoh:&#10;1. Disetujui jadwal ujian tengah semester mulai 20 September...&#10;2. Setiap wali kelas wajib input nilai sebelum 25 September..."><?= e($surat['keputusan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-list-check" style="color:#1e3a5f;"></i> Tindak Lanjut</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Rencana Tindak Lanjut</label>
                <textarea name="tindak_lanjut" class="form-control" rows="4" placeholder="Tuliskan SIAPA yang mengerjakan, APA yang dilakukan, KAPAN deadline-nya.&#10;Contoh:&#10;- Pak Budi: Buat jadwal ujian → Deadline 18 Sept&#10;- Ibu Siti: Input nilai rapor → Deadline 25 Sept&#10;- Pak Ahmad: Koordinasi pengawasan ujian → H-1 ujian"><?= e($surat['tindak_lanjut'] ?? '') ?></textarea>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mt-3">
        <?php $back = isset($redirect_map[$surat['jenis']]) ? $redirect_map[$surat['jenis']] : 'index.php'; ?>
        <a href="<?= base_url('/pages/surat/'.$back) ?>" class="btn btn-secondary" style="border-radius:10px;"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
        <button type="submit" class="btn-update"><i class="bi bi-check-circle me-1"></i> Update <?= $jenisInfo['label'] ?></button>
    </div>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

<script src="<?= base_url('/assets/js/voice-note.js') ?>?v=2.2"></script>

<style>
.voice-status {
    padding: 0.5rem 0.8rem;
    border-radius: 8px;
    font-size: 0.78rem;
    transition: all 0.2s;
}
.voice-status-idle { background: #f8fafc; color: #64748b; }
.voice-status-recording { background: #fef2f2; color: #dc2626; animation: pulse 1.5s infinite; }
.voice-status-processing { background: #faf5ff; color: #7c3aed; }
.voice-status-success { background: #f0fdf4; color: #16a34a; }
.voice-status-stopped { background: #f0fdf4; color: #16a34a; }
.voice-status-error { background: #fef2f2; color: #dc2626; }
.voice-status-warning { background: #fffbeb; color: #d97706; }

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.7; }
}

#voiceNotePanel.voice-recording {
    border-color: #ef4444;
    background: linear-gradient(135deg, #fef2f2 0%, #fff1f2 100%);
}

#voiceNotePanel.voice-processing {
    border-color: #8b5cf6;
    background: linear-gradient(135deg, #faf5ff 0%, #f5f3ff 100%);
}

#voiceNotePanel.voice-done {
    border-color: #10b981;
    background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
}
</style>
