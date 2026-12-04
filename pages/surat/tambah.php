<?php
$page_title = 'Tambah Surat';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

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
    $keterangan_tugas = mb_substr(trim($_POST['keterangan_tugas'] ?? ''), 0, 5000);
    $lokasi = mb_substr(trim($_POST['lokasi'] ?? ''), 0, 100);
    $tanggal_hijriah = mb_substr(trim($_POST['tanggal_hijriah'] ?? ''), 0, 100);

    // Handle surat_tugas: multi-guru selection
    $penerima_data = null;
    if ($jenis === 'surat_tugas' && !empty($_POST['penerima_data'])) {
        $penerima_data = mb_substr(trim($_POST['penerima_data']), 0, 10000);
        // Decode and re-encode to validate JSON
        $decoded = json_decode($penerima_data, true);
        if (is_array($decoded) && !empty($decoded)) {
            $penerima_data = json_encode($decoded);
            // Set penerima from first guru for backward compatibility
            if (empty($penerima)) {
                $penerima = $decoded[0]['nama'] ?? '';
            }
        } else {
            $penerima_data = null;
        }
    }

    // Build keterangan from per-type fields
    $ket_parts = [];
    $skip_fields = ['nomor_surat','jenis','perihal','pengirim','penerima','tanggal_surat','tanggal_diterima','status','csrf_token','penerima_data','guru_ids'];
    if ($jenis === 'notulen_rapat') {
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
        // Surat tugas: simpan waktu & lokasi ke kolom terpisah
        if ($jenis === 'surat_tugas') {
            $stmt = $conn->prepare("INSERT INTO surat (nomor_surat, jenis, perihal, pengirim, penerima, penerima_data, waktu, lokasi, tanggal_surat, tanggal_diterima, keterangan, keterangan_tugas, tanggal_hijriah, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssssssss", $nomor, $jenis, $perihal, $pengirim, $penerima, $penerima_data, $waktu, $lokasi, $tgl_surat, $tgl_diterima, $keterangan, $keterangan_tugas, $tanggal_hijriah, $status);
        } else {
            $stmt = $conn->prepare("INSERT INTO surat (nomor_surat, jenis, perihal, pengirim, penerima, penerima_data, tanggal_surat, tanggal_diterima, keterangan, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssss", $nomor, $jenis, $perihal, $pengirim, $penerima, $penerima_data, $tgl_surat, $tgl_diterima, $keterangan, $status);
        }
        if ($stmt->execute()) {
            set_flash('success', 'Surat berhasil ditambahkan!');
            // Redirect back to the right page
            $redirect_map = ['edaran'=>'edaran.php','keterangan'=>'keterangan.php','nota_dinas'=>'nota_dinas.php','sk_guru'=>'sk_guru.php','surat_tugas'=>'surat_tugas.php','notulen_rapat'=>'notulen_rapat.php'];
            $redir = isset($redirect_map[$jenis]) ? $redirect_map[$jenis] : 'index.php';
            redirect(base_url('/pages/surat/'.$redir));
        } else {
            error_log("Surat tambah error: " . $conn->error);
        $error = 'Gagal menyimpan data. Silakan coba lagi.';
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

$selected_jenis = $_GET['jenis'] ?? 'masuk';
$jenisInfo = $jenis_list[$selected_jenis] ?? $jenis_list['masuk'];
?>

<style>
.form-hero {
    background: linear-gradient(135deg, <?= $jenisInfo['color'] ?> 0%, <?= $jenisInfo['color'] ?>cc 100%);
    border-radius:18px; padding:1.5rem 2rem; color:#fff;
    position:relative; overflow:hidden; margin-bottom:1.5rem;
}
.form-hero::before {
    content:''; position:absolute; top:-50px; right:-40px;
    width:200px; height:200px;
    background:radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
    border-radius:50%;
}
.form-hero::after {
    content:''; position:absolute; bottom:-60px; left:30%;
    width:180px; height:180px;
    background:radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%);
    border-radius:50%;
}
.form-hero h4 { font-weight:800; margin-bottom:0.2rem; position:relative; z-index:1; letter-spacing:-0.3px; }
.form-hero p { opacity:0.85; margin-bottom:0; font-size:0.82rem; position:relative; z-index:1; }

.form-section {
    background:#fff; border-radius:14px; padding:1.2rem 1.4rem;
    box-shadow:0 2px 10px rgba(0,0,0,0.04); margin-bottom:1rem;
    border:1px solid #f1f5f9;
}
.form-section-title {
    font-size:0.78rem; font-weight:700; text-transform:uppercase;
    letter-spacing:0.5px; margin-bottom:0.8rem;
    padding-bottom:0.5rem; border-bottom:1px solid #f1f5f9;
    display:flex; align-items:center; gap:6px;
}

.form-control, .form-select {
    border-radius:10px; border:1.5px solid #e2e8f0;
    font-size:0.85rem; padding:0.55rem 0.8rem;
    transition:border-color 0.2s, box-shadow 0.2s;
}
.form-control:focus, .form-select:focus {
    border-color:<?= $jenisInfo['color'] ?>;
    box-shadow:0 0 0 3px <?= $jenisInfo['color'] ?>20;
}
.form-label { font-size:0.78rem; font-weight:600; color:#334155; margin-bottom:0.3rem; }
.form-text { font-size:0.7rem; }

.btn-simpan {
    background:<?= $jenisInfo['color'] ?>; color:#fff;
    border:none; border-radius:10px; padding:0.55rem 1.8rem;
    font-weight:600; font-size:0.85rem;
    transition:all 0.2s;
}
.btn-simpan:hover { opacity:0.9; color:#fff; transform:translateY(-1px); box-shadow:0 4px 15px <?= $jenisInfo['color'] ?>40; }

/* Jenis selector */
.jenis-pill {
    display:inline-flex; align-items:center; gap:4px;
    padding:6px 12px; border-radius:20px; font-size:0.72rem; font-weight:600;
    border:2px solid transparent; cursor:pointer; transition:all 0.2s;
    text-decoration:none;
}
.jenis-pill:hover { transform:translateY(-1px); }
.jenis-pill.active { border-color:currentColor; box-shadow:0 2px 8px rgba(0,0,0,0.1); }
</style>

<!-- Back -->
<div class="no-print mb-3">
    <?php $back = isset($redirect_map[$selected_jenis]) ? $redirect_map[$selected_jenis] : 'index.php'; ?>
    <a href="<?= base_url('/pages/surat/'.$back) ?>" class="btn btn-sm" style="background:#f1f5f9; color:#64748b; border-radius:8px;">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<!-- Hero -->
<div class="form-hero">
    <h4><i class="bi bi-plus-circle me-2"></i>Tambah <?= $jenisInfo['label'] ?></h4>
    <p>Isi data surat sesuai jenis yang dipilih</p>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2" style="border-radius:10px; font-size:0.85rem;">
        <i class="bi bi-exclamation-triangle-fill"></i> <?= e($error) ?>
    </div>
<?php endif; ?>

<!-- Jenis Selector Pills -->
<div class="no-print mb-3">
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($jenis_list as $key => $j): ?>
            <a href="?jenis=<?= $key ?>" class="jenis-pill <?= $selected_jenis == $key ? 'active' : '' ?>" style="background:<?= $j['bg'] ?>; color:<?= $j['color'] ?>;">
                <i class="bi <?= $j['icon'] ?>"></i> <?= $j['label'] ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="jenis" value="<?= e($selected_jenis) ?>">

    <?php if ($selected_jenis === 'masuk'): ?>
    <!-- ============================================ -->
    <!-- SURAT MASUK -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-info-circle" style="color:#0891b2;"></i> Informasi Surat Masuk</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Surat <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/SMK/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Surat <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Diterima</label>
                <input type="date" name="tanggal_diterima" class="form-control" value="<?= e($_POST['tanggal_diterima'] ?? date('Y-m-d')) ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-building" style="color:#0891b2;"></i> Pengirim & Perihal</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Asal Surat / Pengirim <span class="text-danger">*</span></label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" required placeholder="Instansi / nama pengirim" value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Ditujukan Kepada</label>
                <input type="text" name="penerima" class="form-control" maxlength="100" placeholder="Kepala Sekolah / Bagian..." value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Perihal <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Perihal surat masuk..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#0891b2;"><i class="bi bi-chat-left-text" style="color:#0891b2;"></i> Keterangan</div>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label">Isi / Ringkasan Surat</label>
                <textarea name="keterangan" class="form-control" rows="3" placeholder="Ringkasan isi surat masuk..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Diterima</option>
                    <option value="diproses">⏳ Diproses</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'keluar'): ?>
    <!-- ============================================ -->
    <!-- SURAT KELUAR -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-info-circle" style="color:#64748b;"></i> Informasi Surat Keluar</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Surat <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/SMK/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Surat <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📤 Terkirim</option>
                    <option value="diproses">⏳ Diproses</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-send" style="color:#64748b;"></i> Penerima & Perihal</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Ditujukan Kepada <span class="text-danger">*</span></label>
                <input type="text" name="penerima" class="form-control" maxlength="100" required placeholder="Instansi / nama penerima" value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Pengirim (Dari)</label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah / ..." value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Perihal <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Perihal surat keluar..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#64748b;"><i class="bi bi-chat-left-text" style="color:#64748b;"></i> Isi Surat</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Isi / Ringkasan Surat</label>
                <textarea name="keterangan" class="form-control" rows="3" placeholder="Ringkasan isi surat keluar..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'edaran'): ?>
    <!-- ============================================ -->
    <!-- SURAT EDARAN -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-info-circle" style="color:#b45309;"></i> Informasi Edaran</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Edaran <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/EDR/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Edaran <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Berlaku</option>
                    <option value="diproses">⏳ Dalam Proses</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-megaphone" style="color:#b45309;"></i> Detail Edaran</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Perihal Edaran <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Judul / perihal edaran..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Dikeluarkan Oleh</label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah / ..." value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Target Audiens</label>
                <input type="text" name="penerima" class="form-control" maxlength="100" placeholder="Semua Guru / Kelas VII / ..." value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b45309;"><i class="bi bi-chat-left-text" style="color:#b45309;"></i> Isi Edaran</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Isi / Poin-Poin Edaran</label>
                <textarea name="keterangan" class="form-control" rows="5" placeholder="1. Poin pertama...&#10;2. Poin kedua...&#10;3. Poin ketiga..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
                <div class="form-text text-muted">Tuliskan poin-poin penting dari edaran ini</div>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'keterangan'): ?>
    <!-- ============================================ -->
    <!-- SURAT KETERANGAN -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-info-circle" style="color:#1d4ed8;"></i> Informasi Surat Keterangan</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Surat <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/SKT/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Surat <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Diterbitkan</option>
                    <option value="diproses">⏳ Diproses</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-person" style="color:#1d4ed8;"></i> Data Yang Bersangkutan</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Yang Diberi Keterangan <span class="text-danger">*</span></label>
                <input type="text" name="penerima" class="form-control" maxlength="100" required placeholder="Nama lengkap / NIP" value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Keperluan <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Untuk keperluan apa..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Diterbitkan Oleh</label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah" value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Berlaku Hingga</label>
                <input type="date" name="tanggal_diterima" class="form-control" value="<?= e($_POST['tanggal_diterima'] ?? '') ?>">
                <div class="form-text text-muted">Kosongkan jika tidak berbatas waktu</div>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1d4ed8;"><i class="bi bi-chat-left-text" style="color:#1d4ed8;"></i> Isi Keterangan</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Uraian Keterangan</label>
                <textarea name="keterangan" class="form-control" rows="4" placeholder="Yang bersangkutan adalah siswa/guru...&#10;Dengan ini menerangkan bahwa..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'nota_dinas'): ?>
    <!-- ============================================ -->
    <!-- NOTA DINAS -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-info-circle" style="color:#b91c1c;"></i> Informasi Nota Dinas</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Nota <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/ND/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Diterima</option>
                    <option value="diproses">⏳ Diproses</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-sticky" style="color:#b91c1c;"></i> Detail Nota Dinas</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Dari (Pengirim) <span class="text-danger">*</span></label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" required placeholder="Kepala Sekolah / ..." value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Kepada (Penerima) <span class="text-danger">*</span></label>
                <input type="text" name="penerima" class="form-control" maxlength="100" required placeholder="Bagian TU / Guru..." value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Perihal <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Perihal nota dinas..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#b91c1c;"><i class="bi bi-chat-left-text" style="color:#b91c1c;"></i> Isi Nota Dinas</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Isi / Intruksi Nota Dinas</label>
                <textarea name="keterangan" class="form-control" rows="4" placeholder="Dengan hormat,&#10;Mohon untuk...&#10;Demikian nota dinas ini dibuat..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'sk_guru'): ?>
    <!-- ============================================ -->
    <!-- SK GURU -->
    <!-- ============================================ -->
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-info-circle" style="color:#6b21a8;"></i> Informasi SK</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor SK <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/SK/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal SK <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Diterbitkan</option>
                    <option value="diproses">⏳ Diproses</option>
                    <option value="selesai">✅ Berlaku</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-person-badge" style="color:#6b21a8;"></i> Data Guru</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Nama Guru <span class="text-danger">*</span></label>
                <input type="text" name="penerima" class="form-control" maxlength="100" required placeholder="Nama lengkap guru" value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Jabatan / Perihal SK <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="SK pengangkatan / ..." value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Dikeluarkan Oleh</label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah" value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Berlaku Hingga</label>
                <input type="date" name="tanggal_diterima" class="form-control" value="<?= e($_POST['tanggal_diterima'] ?? '') ?>">
                <div class="form-text text-muted">Kosongkan jika berlaku selamanya</div>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#6b21a8;"><i class="bi bi-chat-left-text" style="color:#6b21a8;"></i> Isi SK</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Uraian SK</label>
                <textarea name="keterangan" class="form-control" rows="4" placeholder="Menimbang:...&#10;Mengingat:...&#10;MEMUTUSKAN:&#10;Menetapkan..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <?php elseif ($selected_jenis === 'surat_tugas'): ?>
    <!-- ============================================ -->
    <!-- SURAT TUGAS -->
    <!-- ============================================ -->
    <?php
    // Ambil data guru untuk dropdown
    $guru_list = $conn->query("SELECT id, nama_lengkap, mata_kuliah, nip FROM guru WHERE status='aktif' ORDER BY nama_lengkap")->fetch_all(MYSQLI_ASSOC);

    // Auto-generate nomor surat tugas
    $bulan_romawi = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII'];
    $thn_sekarang = date('Y');
    $bln_romawi = $bulan_romawi[date('n')];
    // Cari nomor terakhir surat tugas tahun ini
    $last = $conn->query("SELECT nomor_surat FROM surat WHERE jenis='surat_tugas' AND nomor_surat LIKE '%/STgs/%/$bln_romawi/$thn_sekarang' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $no_urut = 1;
    if ($last && preg_match('/^(\d+)\//', $last['nomor_surat'], $m)) {
        $no_urut = intval($m[1]) + 1;
    }
    $auto_nomor = sprintf('%03d', $no_urut) . '/STgs/SMPIT-S/YAKPI/' . $bln_romawi . '/' . $thn_sekarang;
    ?>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-info-circle" style="color:#065f46;"></i> Informasi Surat Tugas</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nomor Surat Tugas <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="<?= e($auto_nomor) ?>" required value="<?= e($_POST['nomor_surat'] ?? $auto_nomor) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="diterima">📥 Diterbitkan</option>
                    <option value="diproses">⏳ Berlangsung</option>
                    <option value="selesai">✅ Selesai</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Guru yang Ditugaskan -->
    <div class="form-section" style="border-left: 3px solid #065f46;">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-person-plus-fill" style="color:#065f46;"></i> Guru yang Ditugaskan <span class="text-danger">*</span></div>

        <!-- Tambah Guru -->
        <div class="row g-2 mb-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label fw-semibold" style="font-size:0.78rem;">Pilih Guru</label>
                <select id="guruSelect" class="form-select form-select-sm" style="border-radius:10px; font-size:0.82rem;">
                    <option value="">— Pilih Guru —</option>
                    <?php foreach ($guru_list as $g): ?>
                        <option value="<?= $g['id'] ?>"
                                data-nama="<?= e($g['nama_lengkap']) ?>"
                                data-jabatan="<?= e($g['mata_kuliah'] ?: 'Guru') ?>"
                                data-nip="<?= e($g['nip'] ?? '') ?>">
                            <?= e($g['nama_lengkap']) ?> — <?= e($g['mata_kuliah'] ?: 'Guru') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold" style="font-size:0.78rem;">Jabatan / Tugas</label>
                <input type="text" id="guruJabatan" class="form-control form-control-sm" placeholder="Contoh: Bendahara, Sekretaris..." style="font-size:0.82rem;">
            </div>
            <div class="col-md-3">
                <button type="button" id="btnAddGuru" class="btn btn-sm w-100" style="background:#065f46; color:#fff; border-radius:10px; font-weight:600; padding:0.5rem;">
                    <i class="bi bi-plus-circle me-1"></i> Tambah
                </button>
            </div>
        </div>

        <!-- Tabel Guru yang Sudah Dipilih -->
        <div id="guruEmptyMsg" style="text-align:center; padding:1.5rem; background:#f0fdf4; border-radius:10px; border:1px dashed #bbf7d0;">
            <i class="bi bi-people" style="font-size:1.5rem; color:#86efac; display:block; margin-bottom:0.3rem;"></i>
            <span style="font-size:0.8rem; color:#6b7280;">Belum ada guru yang ditugaskan. Klik <b>"Tambah"</b> untuk memilih guru.</span>
        </div>

        <div id="guruTableWrap" style="display:none; margin-top:8px;">
            <div style="border:1px solid #d1fae5; border-radius:10px; overflow:hidden;">
                <table class="table table-sm mb-0" style="font-size:0.8rem;">
                    <thead style="background:#d1fae5;">
                        <tr>
                            <th style="width:40px; text-align:center; color:#065f46;">No</th>
                            <th style="color:#065f46;">Nama Guru</th>
                            <th style="color:#065f46;">NIY</th>
                            <th style="color:#065f46;">Jabatan / Tugas</th>
                            <th style="width:50px; text-align:center; color:#065f46;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="guruPreviewBody"></tbody>
                </table>
            </div>
            <div style="font-size:0.72rem; color:#6b7280; margin-top:6px;">
                <i class="bi bi-info-circle me-1"></i>Total: <strong id="guruCount">0</strong> guru ditugaskan
            </div>
        </div>

        <input type="hidden" name="penerima_data" id="penerimaDataInput" value="">
        <input type="hidden" name="guru_ids" id="guruIdsInput" value="">
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-clipboard-check" style="color:#065f46;"></i> Detail Tugas</div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Ditugaskan Oleh</label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah" value="<?= e($_POST['pengirim'] ?? $sekolah['kepala_sekolah'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Waktu Pelaksanaan <span class="text-danger">*</span></label>
                <input type="text" name="waktu" class="form-control" required placeholder="Sabtu, 27 Juni 2026" value="<?= e($_POST['waktu'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Lokasi</label>
                <input type="text" name="lokasi" class="form-control" placeholder="Ruang Guru / Aula / ..." value="<?= e($_POST['lokasi'] ?? '') ?>">
            </div>
            <div class="col-md-12">
                <label class="form-label">Kegiatan <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" required placeholder="Pembagian Raport Penilaian Sumatif Akhir Tahun II (PSAT Genap)" value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Tanggal Hijriah <small class="text-muted">— manual</small></label>
                <input type="text" name="tanggal_hijriah" class="form-control" placeholder="9 Rabiul Akhir 1448 H" value="<?= e($_POST['tanggal_hijriah'] ?? '') ?>">
                <small class="text-muted">Kosongkan untuk otomatis</small>
            </div>
            <div class="col-md-6">
                <label class="form-label">Teks Keterangan Tugas <small class="text-muted">— opsional</small></label>
                <textarea name="keterangan_tugas" class="form-control" rows="3" placeholder="Jika diisi, menggantikan teks otomatis di surat..."><?= e($_POST['keterangan_tugas'] ?? '') ?></textarea>
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#065f46;"><i class="bi bi-chat-left-text" style="color:#065f46;"></i> Keterangan Tugas</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Deskripsi Tugas (opsional)</label>
                <textarea name="keterangan" class="form-control" rows="3" placeholder="Deskripsi tambahan mengenai tugas yang diberikan..."><?= e($_POST['keterangan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const guruSelect = document.getElementById('guruSelect');
        const guruJabatan = document.getElementById('guruJabatan');
        const btnAdd = document.getElementById('btnAddGuru');
        const previewBody = document.getElementById('guruPreviewBody');
        const tableWrap = document.getElementById('guruTableWrap');
        const emptyMsg = document.getElementById('guruEmptyMsg');
        const hiddenData = document.getElementById('penerimaDataInput');
        const hiddenIds = document.getElementById('guruIdsInput');
        const guruCount = document.getElementById('guruCount');

        let guruList = [];

        function updateTable() {
            previewBody.innerHTML = '';
            if (guruList.length === 0) {
                tableWrap.style.display = 'none';
                emptyMsg.style.display = 'block';
                hiddenData.value = '';
                hiddenIds.value = '';
                guruCount.textContent = '0';
                return;
            }
            tableWrap.style.display = 'block';
            emptyMsg.style.display = 'none';
            guruCount.textContent = guruList.length;

            const data = [];
            const ids = [];
            guruList.forEach((g, i) => {
                data.push({nama: g.nama, jabatan: g.jabatan, nip: g.nip});
                ids.push(g.id);

                const tr = document.createElement('tr');
                const numberCell = document.createElement('td');
                numberCell.style.cssText = 'text-align:center; color:#6b7280;';
                numberCell.textContent = String(i + 1);
                const nameCell = document.createElement('td');
                const strong = document.createElement('strong');
                strong.textContent = g.nama || '';
                nameCell.appendChild(strong);
                const nipCell = document.createElement('td');
                nipCell.style.cssText = 'font-size:0.72rem; color:#94a3b8; font-family:monospace;';
                nipCell.textContent = g.nip || '—';
                const roleCell = document.createElement('td');
                const role = document.createElement('span');
                role.style.cssText = 'background:#ecfdf5; color:#065f46; padding:2px 8px; border-radius:6px; font-size:0.72rem; font-weight:600;';
                role.textContent = g.jabatan || '';
                roleCell.appendChild(role);
                const actionCell = document.createElement('td');
                actionCell.style.textAlign = 'center';
                const removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.className = 'btn btn-sm';
                removeButton.dataset.fn = 'removeGuru';
                removeButton.dataset.arg1 = String(i);
                removeButton.style.cssText = 'background:#fef2f2; color:#dc2626; border:1px solid #fecaca; border-radius:6px; padding:2px 6px; font-size:0.7rem;';
                const icon = document.createElement('i');
                icon.className = 'bi bi-trash';
                removeButton.appendChild(icon);
                actionCell.appendChild(removeButton);
                tr.append(numberCell, nameCell, nipCell, roleCell, actionCell);
                previewBody.appendChild(tr);
            });

            hiddenData.value = JSON.stringify(data);
            hiddenIds.value = ids.join(',');
        }

        function addGuru() {
            const opt = guruSelect.options[guruSelect.selectedIndex];
            if (!opt || !opt.value) {
                alert('Pilih guru terlebih dahulu!');
                return;
            }
            const id = parseInt(opt.value);
            // Cek duplikat
            if (guruList.some(g => g.id === id)) {
                alert('Guru ini sudah ditambahkan!');
                return;
            }
            const jabatan = guruJabatan.value.trim() || opt.dataset.jabatan || 'Guru';
            guruList.push({
                id: id,
                nama: opt.dataset.nama,
                jabatan: jabatan,
                nip: opt.dataset.nip || ''
            });
            guruSelect.selectedIndex = 0;
            guruJabatan.value = '';
            guruSelect.focus();
            updateTable();
        }

        window.removeGuru = function(index) {
            guruList.splice(index, 1);
            updateTable();
        };

        btnAdd.addEventListener('click', addGuru);

        // Enter key to add
        guruJabatan.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addGuru();
            }
        });
        guruSelect.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                guruJabatan.focus();
            }
        });
    });
    </script>

    <?php elseif ($selected_jenis === 'notulen_rapat'): ?>
    <!-- ============================================ -->
    <!-- NOTULEN RAPAT -->
    <!-- ============================================ -->
    <?php
    // Auto-create settings table if not exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'settings'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        $conn->query("CREATE TABLE IF NOT EXISTS settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    // Cek apakah minimal 1 AI API Key sudah dikonfigurasi
    $aiKeyReady = false;
    $chk_stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    foreach (['gemini_api_key', 'groq_api_key', 'openai_api_key', 'deepgram_api_key'] as $ak) {
        $chk_stmt->bind_param("s", $ak);
        $chk_stmt->execute();
        $chk = $chk_stmt->get_result();
        if ($chk && $chk->num_rows > 0) {
            $sv = $chk->fetch_assoc();
            if (!empty(trim($sv['setting_value']))) { $aiKeyReady = true; break; }
        }
    }
    $chk_stmt->close();
    ?>
    <?php if (!$aiKeyReady): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2" style="border-radius:10px; font-size:0.85rem; border-left:4px solid #f59e0b;">
        <i class="bi bi-exclamation-triangle-fill" style="font-size:1.2rem; color:#d97706;"></i>
        <div>
            <strong>AI Provider belum dikonfigurasi.</strong> Fitur Rangkuman, Notulen, dan Transkripsi Audio memerlukan API Key.
            <a href="<?= base_url('/pages/settings/gemini.php') ?>" target="_blank" style="color:#3b82f6; text-decoration:underline; font-weight:600;">
                <i class="bi bi-gear me-1"></i>Atur API Key di sini
            </a>
        </div>
    </div>
    <?php endif; ?>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-info-circle" style="color:#1e3a5f;"></i> Informasi Rapat</div>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Nomor Notulen <span class="text-danger">*</span></label>
                <input type="text" name="nomor_surat" class="form-control" maxlength="50" placeholder="001/NR/2026" required value="<?= e($_POST['nomor_surat'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Hari/Tanggal <span class="text-danger">*</span></label>
                <input type="date" name="tanggal_surat" class="form-control" required value="<?= e($_POST['tanggal_surat'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Waktu Mulai</label>
                <input type="time" name="waktu_mulai" class="form-control" value="<?= e($_POST['waktu_mulai'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Waktu Selesai</label>
                <input type="time" name="waktu_selesai" class="form-control" value="<?= e($_POST['waktu_selesai'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-geo-alt" style="color:#1e3a5f;"></i> Lokasi & Kegiatan</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Lokasi/Tempat Rapat <span class="text-danger">*</span></label>
                <input type="text" name="tempat" class="form-control" placeholder="Ruang Guru / Aula / ..." required value="<?= e($_POST['tempat'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Kegiatan/Agenda <span class="text-danger">*</span></label>
                <input type="text" name="perihal" class="form-control" maxlength="255" placeholder="Rapat Koordinasi / ..." required value="<?= e($_POST['perihal'] ?? '') ?>">
            </div>
        </div>
    </div>
    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-person-badge" style="color:#1e3a5f;"></i> Pimpinan & Notulis</div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Pimpinan Rapat <span class="text-danger">*</span></label>
                <input type="text" name="pengirim" class="form-control" maxlength="100" placeholder="Kepala Sekolah / ..." required value="<?= e($_POST['pengirim'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Notulis <span class="text-danger">*</span></label>
                <input type="text" name="penerima" class="form-control" maxlength="100" placeholder="Nama Notulis..." required value="<?= e($_POST['penerima'] ?? '') ?>">
            </div>
        </div>
    </div>
    <!-- Voice Note Panel -->
    <div class="form-section" id="voiceNotePanel" style="border: 2px dashed #3b82f6; background: linear-gradient(135deg, #eff6ff 0%, #f0f9ff 100%);">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-mic-fill" style="color:#ef4444;"></i> Voice Note - Rekam Rapat</div>
        <p style="font-size:0.75rem; color:#64748b; margin-bottom:1rem;">
            Rekam percakapan rapat secara real-time <strong>atau</strong> upload file audio untuk ditranskripsi oleh AI.
            <a href="<?= base_url('/pages/settings/gemini.php') ?>" target="_blank" style="color:#3b82f6; font-size:0.72rem;">
                <i class="bi bi-gear me-1"></i>Pengaturan AI Provider
            </a>
        </p>

        <!-- Language Selector -->
        <div class="d-flex align-items-center gap-2 mb-2" style="font-size:0.78rem;">
            <label for="voiceLangSelect" class="fw-semibold" style="color:#1e3a5f; white-space:nowrap;">
                <i class="bi bi-translate me-1"></i>Bahasa:
            </label>
            <select id="voiceLangSelect" class="form-select form-select-sm" style="width:auto; font-size:0.75rem; border-radius:6px;">
                <option value="id-ID">🇮🇩 Indonesia</option>
                <option value="en-US">🇺🇸 English</option>
                <option value="ms-MY">🇲🇾 Malay</option>
                <option value="ar-SA">🇸🇦 العربية</option>
            </select>
        </div>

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

        <!-- Tips -->
        <div id="voiceNoteTips" style="font-size:0.7rem; color:#475569; margin-bottom:0.8rem; background:#f0fdf4; padding:0.5rem 0.8rem; border-radius:8px; border-left:3px solid #22c55e;">
            <i class="bi bi-lightbulb me-1" style="color:#22c55e;"></i>
            <strong>3 Cara Membuat Notulen AI:</strong><br>
            <span style="color:#334155;">① <strong>Tempel teks</strong> rapat → klik <b>Rangkuman</b> (ringkas) atau <b>Buat Notulen</b> (lengkap)</span><br>
            <span style="color:#334155;">② <strong>Rekam suara</strong> (Chrome/Edge) → "Mulai Rekam" → berbicara → "Stop" → pilih tombol AI</span><br>
            <span style="color:#334155;">③ <strong>Upload audio/video</strong> → pilih file → "Transkripsi dengan AI" → pilih tombol AI</span>
        </div>

        <!-- Upload Audio Section -->
        <hr style="border-color:#c7d2fe; margin:0.8rem 0;">
        <div class="d-flex align-items-center gap-2 mb-2" style="font-size:0.78rem; color:#1e3a5f; font-weight:600;">
            <i class="bi bi-upload" style="color:#3b82f6;"></i>
            Atau Upload File Audio:
        </div>
        <div id="audioUploadZone" class="text-center p-3 mb-2" style="border:2px dashed #93c5fd; border-radius:10px; background:#f0f9ff; cursor:pointer; transition:all 0.2s;">
            <i class="bi bi-cloud-arrow-up-fill" style="font-size:1.8rem; color:#3b82f6;"></i>
            <p class="mb-1" style="font-size:0.78rem; color:#475569;">
                <strong>Klik untuk memilih</strong> atau seret file audio/video ke sini
            </p>
            <small class="text-muted" style="font-size:0.68rem;">MP3, WAV, M4A, OGG, WebM, MP4 (Maks. 50MB)</small>
            <input type="file" id="audioFileInput" accept=".mp3,.wav,.m4a,.ogg,.webm,.mp4,audio/*,video/mp4" style="display:none;">
        </div>
        <div id="audioFileName" class="small text-muted mb-2" style="font-size:0.72rem; display:none;">
            <i class="bi bi-file-earmark-music me-1"></i><span id="audioFileNameText"></span>
            <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-danger" id="btnRemoveAudio" style="font-size:0.7rem; text-decoration:none;">
                <i class="bi bi-x-circle"></i> Hapus
            </button>
        </div>
        <button type="button" id="btnUploadAudio" class="btn btn-sm mb-3" style="background:#3b82f6; color:#fff; border-radius:8px; padding:0.5rem 1rem; opacity:0.5;" disabled>
            <i class="bi bi-cpu me-1"></i> Transkripsi dengan AI
        </button>

        <!-- Status -->
        <div id="voiceStatus" class="voice-status voice-status-idle mb-2" style="font-size:0.78rem; padding:0.5rem 0.8rem; border-radius:8px; background:#f8fafc; color:#64748b;">
            ✅ Siap — Tempel teks, rekam, atau upload audio lalu klik "Rangkuman" atau "Buat Notulen"
        </div>

        <!-- Transcript Display -->
        <label class="form-label fw-semibold" style="font-size:0.78rem; color:#1e3a5f;">
            <i class="bi bi-chat-left-text me-1"></i>Transkrip:
        </label>
        <textarea id="voiceTranscript" class="form-control" rows="4"
                  placeholder="Transkrip akan muncul di sini saat Anda berbicara.&#10;Anda juga bisa menempel teks rapat secara manual lalu klik 'Rangkuman' atau 'Buat Notulen'."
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
                <textarea name="presensi_hadir" class="form-control" rows="3" placeholder="Tulis nama yang hadir, satu per baris atau koma.&#10;Contoh: Budi (Kepala Sekolah), Siti (Wali Kelas 7A), Ahmad (Guru Matematika)"><?= e($_POST['presensi_hadir'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">Tidak Hadir</label>
                <textarea name="presensi_tidak_hadir" class="form-control" rows="2" placeholder="Nama + keterangan (sakit/izin/tugas lain)&#10;Contoh: Andi (sakit), Rina (izin)"><?= e($_POST['presensi_tidak_hadir'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">Undangan / Tamu</label>
                <textarea name="presensi_tamu" class="form-control" rows="2" placeholder="Tamu undangan jika ada"><?= e($_POST['presensi_tamu'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-chat-left-dots" style="color:#1e3a5f;"></i> Isi Notulen / Pembahasan</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Pembahasan / Notulensi Rapat</label>
                <textarea name="isi_notulen" id="isi_notulen" class="form-control isi-notulen-field" rows="8" placeholder="Tuliskan poin-poin pembahasan dalam rapat secara lengkap dan terstruktur.&#10;&#10;Contoh:&#10;1. Pembukaan - Pimpinan rapat membuka acara pada pukul 08.00 WIB...&#10;2. Pembahasan Kurikulum - ...&#10;3. Pembahasan Kegiatan Sekolah - ..."><?= e($_POST['isi_notulen'] ?? '') ?></textarea>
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
                <textarea name="keputusan" class="form-control" rows="4" placeholder="Tuliskan keputusan/kesimpulan yang diambil dalam rapat.&#10;Contoh:&#10;1. Disetujui jadwal ujian tengah semester mulai 20 September...&#10;2. Setiap wali kelas wajib input nilai sebelum 25 September..."><?= e($_POST['keputusan'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title" style="color:#1e3a5f;"><i class="bi bi-list-check" style="color:#1e3a5f;"></i> Tindak Lanjut</div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Rencana Tindak Lanjut</label>
                <textarea name="tindak_lanjut" class="form-control" rows="4" placeholder="Tuliskan SIAPA yang mengerjakan, APA yang dilakukan, KAPAN deadline-nya.&#10;Contoh:&#10;- Pak Budi: Buat jadwal ujian → Deadline 18 Sept&#10;- Ibu Siti: Input nilai rapor → Deadline 25 Sept&#10;- Pak Ahmad: Koordinasi pengawasan ujian → H-1 ujian"><?= e($_POST['tindak_lanjut'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <!-- Actions -->
    <div class="d-flex justify-content-between align-items-center mt-3">
        <?php $back = isset($redirect_map[$selected_jenis]) ? $redirect_map[$selected_jenis] : 'index.php'; ?>
        <a href="<?= base_url('/pages/surat/'.$back) ?>" class="btn btn-secondary" style="border-radius:10px;">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
        <button type="submit" class="btn-simpan">
            <i class="bi bi-check-circle me-1"></i> Simpan <?= $jenisInfo['label'] ?>
        </button>
    </div>
</form>

<script src="<?= base_url('/assets/js/voice-note.js') ?>?v=2.2"></script>
<script>
// Debug: check initialization + auto-test
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        var statusEl = document.getElementById('voiceStatus');
        var panelEl = document.getElementById('voiceNotePanel');
        var vn = window.voiceNote;

        if (!panelEl) { console.error('voiceNotePanel NOT found'); return; }
        if (!vn) {
            console.error('voiceNote NOT initialized');
            if (statusEl) statusEl.innerHTML = '❌ JS tidak terinisialisasi. Tekan F12 → Console untuk lihat error.';
            return;
        }
        console.log('VoiceNote OK', {canRecord: vn.canRecord, el: Object.keys(vn.el).map(function(k){ return k+':'+!!vn.el[k]; }).join(', ')});
    }, 800);

    // Quick test: paste sample text & test API in 2 seconds
    setTimeout(function() {
        var vn = window.voiceNote;
        if (!vn) return;
        // If transcript is empty, add sample for testing
        if (!vn.el.transcript.value.trim() && vn.el.transcript) {
            vn.el.transcript.value = 'Pak Budi: Selamat pagi, mari kita mulai rapat koordinasi.\nBu Ani: Baik, saya laporkan untuk minggu ini prestasi siswa sudah naik.\nPak Budi: Bagus, kita pertahankan. Ada hal lain?\nBu Ani: Untuk kegiatan MPLS minggu depan sudah siap.\nPak Budi: Oke, terima kasih. Rapat ditutup.';
            vn.el.transcript.dispatchEvent(new Event('input', {bubbles:true}));
        }
    }, 1500);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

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
#voiceNotePanel.voice-recording #voiceTranscript {
    border-color: #fca5a5;
    animation: textarea-pulse 1.5s infinite;
}
@keyframes textarea-pulse {
    0%, 100% { border-color: #fca5a5; box-shadow: 0 0 0 0 rgba(239,68,68,0.1); }
    50% { border-color: #ef4444; box-shadow: 0 0 0 4px rgba(239,68,68,0.08); }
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
