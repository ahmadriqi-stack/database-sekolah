<?php
$page_title = 'Cetak Kartu Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$id = intval($_GET['id'] ?? 0);
$kelas = intval($_GET['kelas'] ?? 0);
$is_admin = get_user_role() === 'admin';

// Kumpulkan rombel yang diampu guru sebagai wali kelas.
$allowed_rombels = [];
if (!$is_admin) {
    $guru_id = get_current_guru_id();
    if ($guru_id <= 0) {
        set_flash('danger', 'Data guru tidak ditemukan.');
        redirect(base_url('/pages/siswa/index.php'));
        exit;
    }
    $stmt = $conn->prepare("SELECT id FROM rombel WHERE wali_kelas_id=?");
    $stmt->bind_param('i', $guru_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $allowed_rombels[] = intval($r['id']);
    }
    $stmt->close();
}

// Ambil data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

$siswa_list = [];
if ($id) {
    // Cetak satu siswa — wali hanya boleh rombel yang diampunya.
    $stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
    $stmt_s->bind_param("i", $id);
    $stmt_s->execute();
    $siswa = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();
    if (!$siswa) {
        set_flash('danger', 'Data siswa tidak ditemukan!');
        redirect(base_url('/pages/siswa/index.php'));
    }
    if (!$is_admin && !in_array(intval($siswa['rombel_id'] ?? 0), $allowed_rombels, true)) {
        set_flash('danger', 'Anda tidak diizinkan mencetak kartu siswa rombel tersebut.');
        redirect(base_url('/pages/siswa/index.php'));
    }
    $siswa_list = [$siswa];
} else {
    // Cetak semua siswa aktif (atau berdasarkan filter rombel yang diampu)
    if (!$is_admin && empty($allowed_rombels)) {
        set_flash('danger', 'Anda tidak diampu rombel manapun.');
        redirect(base_url('/pages/siswa/index.php'));
    }

    if ($kelas) {
        if (!$is_admin && !in_array($kelas, $allowed_rombels, true)) {
            set_flash('danger', 'Anda tidak diizinkan mencetak rombel tersebut.');
            redirect(base_url('/pages/siswa/index.php'));
        }
    } elseif (!$is_admin) {
        $kelas = $allowed_rombels[0];
    }

    $sql = "SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
    $params = [];
    $types = '';
    if ($kelas) {
        $sql .= " AND s.rombel_id=?";
        $params[] = $kelas;
        $types .= 'i';
    }
    $sql .= " ORDER BY s.nama_lengkap";
    if ($types) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }
    while ($row = $result->fetch_assoc()) {
        $siswa_list[] = $row;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* === Kartu Pelajar Modern === */
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; margin: 0; padding: 0; }
    .kartu-pelajar {
        break-inside: avoid;
        page-break-inside: avoid;
        margin: 5mm auto;
        box-shadow: none !important;
        border: 1px solid #ccc;
        width: 5.5cm;
        height: 8.5cm;
    }
}

.kartu-pelajar {
    width: 5.5cm;
    height: 8.5cm;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(0,0,0,0.15);
    margin: 10px;
    display: inline-block;
    vertical-align: top;
    font-family: 'Inter', 'Segoe UI', sans-serif;
    position: relative;
    background: #fff;
}

/* Top Header */
.kartu-top {
    background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 50%, #3b82f6 100%);
    padding: 6px 10px 22px;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.kartu-top::before {
    content: '';
    position: absolute;
    top: -20px; right: -20px;
    width: 60px; height: 60px;
    background: rgba(255,255,255,0.08);
    border-radius: 50%;
}
.kartu-top::after {
    content: '';
    position: absolute;
    bottom: -15px; left: -15px;
    width: 50px; height: 50px;
    background: rgba(255,255,255,0.05);
    border-radius: 50%;
}
.kartu-top .sekolah-name {
    font-size: 9px;
    font-weight: 800;
    color: #fff;
    text-transform: uppercase;
    letter-spacing: 1px;
    position: relative;
    z-index: 1;
}
.kartu-top .sekolah-alamat {
    font-size: 6px;
    color: rgba(255,255,255,0.7);
    position: relative;
    z-index: 1;
}
.kartu-top .kartu-title {
    font-size: 7px;
    font-weight: 700;
    color: #fff;
    background: rgba(255,255,255,0.15);
    display: inline-block;
    padding: 2px 10px;
    border-radius: 10px;
    margin-top: 5px;
    text-transform: uppercase;
    letter-spacing: 2px;
    position: relative;
    z-index: 1;
    backdrop-filter: blur(4px);
}
.kartu-top .header-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-bottom: 3px;
    position: relative;
    z-index: 1;
}
.kartu-top .school-crest {
    width: 24px; height: 24px;
    border-radius: 50%;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(8px);
    border: 2px solid rgba(255,255,255,0.35);
    flex-shrink: 0;
    overflow: hidden;
}
.kartu-top .school-crest img {
    width: 100%; height: 100%;
    object-fit: contain;
    border-radius: 50%;
}
.kartu-top .school-crest i {
    font-size: 0.7rem;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%; height: 100%;
}

/* Photo Area */
.kartu-photo {
    text-align: center;
    margin-top: -22px;
    position: relative;
    z-index: 2;
}
.kartu-photo .photo-ring {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    padding: 3px;
    background: linear-gradient(135deg, #2563eb, #60a5fa, #93c5fd);
    margin: 0 auto;
    box-shadow: 0 4px 12px rgba(37,99,235,0.3);
}
.kartu-photo .photo-inner {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    overflow: hidden;
    border: 2px solid #fff;
    background: linear-gradient(135deg, #dbeafe, #eff6ff);
    display: flex;
    align-items: center;
    justify-content: center;
}
.kartu-photo .photo-inner img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.kartu-photo .photo-inner .initial {
    font-size: 1.3rem;
    font-weight: 700;
    color: #2563eb;
}

/* Student Info */
.kartu-info {
    padding: 2px 10px 1px;
    text-align: center;
}
.kartu-info .siswa-nama {
    font-size: 8px;
    font-weight: 800;
    color: #1e293b;
    margin: 2px 0 1px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.kartu-info .siswa-nis {
    font-size: 5.5px;
    color: #64748b;
    margin-bottom: 2px;
}

/* Info Grid (icon style like guru card) */
.kartu-grid {
    padding: 2px 10px 2px;
}
.kartu-grid .info-item {
    display: flex;
    padding: 1.5px 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 6px;
    align-items: center;
}
.kartu-grid .info-item:last-child { border-bottom: none; }
.kartu-grid .info-icon {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 4px;
    flex-shrink: 0;
}
.kartu-grid .info-icon i {
    font-size: 0.35rem;
    color: #fff;
}
.kartu-grid .info-icon.blue { background: linear-gradient(135deg, #2563eb, #60a5fa); }
.kartu-grid .info-icon.pink { background: linear-gradient(135deg, #db2777, #f472b6); }
.kartu-grid .info-icon.purple { background: linear-gradient(135deg, #7c3aed, #a78bfa); }
.kartu-grid .info-icon.orange { background: linear-gradient(135deg, #ea580c, #fb923c); }
.kartu-grid .info-label {
    color: #94a3b8;
    font-weight: 500;
    min-width: 38px;
}
.kartu-grid .info-value {
    color: #1e293b;
    font-weight: 600;
    flex: 1;
    text-align: right;
    font-size: 5.5px;
}

/* QR Code Area */
.kartu-qr {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 2px 10px;
    border-top: 1px dashed #e2e8f0;
}
.kartu-qr img {
    display: block;
    margin-bottom: 1px;
}
.kartu-qr .qr-text {
    font-size: 4.5px;
    color: #94a3b8;
    font-family: 'Courier New', monospace;
    letter-spacing: 0.5px;
}

/* Footer */
.kartu-footer {
    background: #f8fafc;
    padding: 2px 10px;
    text-align: center;
    border-top: 1px solid #e2e8f0;
}
.kartu-footer p {
    font-size: 4px;
    color: #94a3b8;
    margin: 0;
}

/* Print area */
#print-area {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
}
</style>

<div class="no-print page-header d-flex justify-content-between align-items-center">
    <h4><i class="bi bi-credit-card me-2"></i>Cetak Kartu Pelajar</h4>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-primary btn-sm">
            <i class="bi bi-printer me-1"></i> Cetak
        </button>
        <button onclick="downloadAll()" class="btn btn-success btn-sm">
            <i class="bi bi-download me-1"></i> Download Kartu
        </button>
        <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<div class="no-print mb-3">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small">Filter Kelas</label>
            <select name="kelas" class="form-select form-select-sm">
                <option value="">Semua Kelas</option>
                <?php
                $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat");
                while ($r = $rombels->fetch_assoc()):
                ?>
                    <option value="<?= $r['id'] ?>" <?= ($kelas ?? 0) == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i> Filter</button>
        </div>
    </form>
</div>

<div id="print-area">
<?php foreach ($siswa_list as $s): ?>
<div class="kartu-pelajar">
    <!-- Header -->
    <div class="kartu-top">
        <div class="header-brand">
            <div class="school-crest">
                <?php if (!empty($sekolah['logo']) && file_exists(__DIR__ . '/../../' . $sekolah['logo'])): ?>
                    <img src="<?= base_url('/' . $sekolah['logo']) ?>" alt="Logo" style="width:100%; height:100%; object-fit:contain; border-radius:50%;">
                <?php else: ?>
                    <i class="bi bi-mortarboard-fill"></i>
                <?php endif; ?>
            </div>
            <div class="sekolah-name"><?= e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></div>
        </div>
        <div class="sekolah-alamat"><?= e($sekolah['alamat'] ?? '') ?></div>
        <div class="kartu-title">Kartu Pelajar</div>
    </div>

    <!-- Photo -->
    <div class="kartu-photo">
        <div class="photo-ring">
            <div class="photo-inner">
                <?php if (!empty($s['foto']) && file_exists(__DIR__ . '/../../' . $s['foto'])): ?>
                    <img src="<?= base_url('/' . $s['foto']) ?>" alt="Foto">
                <?php else: ?>
                    <span class="initial"><?= strtoupper(substr($s['nama_lengkap'], 0, 1)) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Name & NIS -->
    <div class="kartu-info">
        <div class="siswa-nama"><?= e($s['nama_lengkap']) ?></div>
        <div class="siswa-nis">NIS: <?= e($s['nis'] ?? '-') ?> &middot; NISN: <?= e($s['nisn'] ?? '-') ?></div>
    </div>

    <!-- Info Grid -->
    <div class="kartu-grid">
        <div class="info-item">
            <div class="info-icon blue"><i class="bi bi-book-fill"></i></div>
            <span class="info-label">Kelas</span>
            <span class="info-value"><?= e($s['nama_kelas'] ?? '-') ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon pink"><i class="bi bi-gender-male"></i></div>
            <span class="info-label">JK</span>
            <span class="info-value"><?= $s['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon purple"><i class="bi bi-calendar-fill"></i></div>
            <span class="info-label">Tgl Lahir</span>
            <span class="info-value"><?= format_tanggal($s['tanggal_lahir'], 'd-M-Y') ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon orange"><i class="bi bi-geo-alt-fill"></i></div>
            <span class="info-label">Alamat</span>
            <span class="info-value" style="max-width:140px;"><?= e($s['alamat'] ?? '-') ?></span>
        </div>
    </div>

    <!-- QR Code -->
    <?php $qrData = json_encode(['nis'=>$s['nis']??'','nisn'=>$s['nisn']??'','nama'=>$s['nama_lengkap'],'kelas'=>$s['nama_kelas']??'','sekolah'=>$sekolah['nama_sekolah']??'SMPIT SALSABILA']); ?>
    <div class="kartu-qr">
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=45x45&data=<?= urlencode($qrData) ?>&color=1e293b&bgcolor=ffffff" alt="QR Code" width="22" height="22">
        <div class="qr-text">NIS: <?= e($s['nis'] ?? '-') ?></div>
    </div>

    <!-- Footer -->
    <div class="kartu-footer">
        <p>Berlaku selama terdaftar sebagai siswa aktif &middot; Kartu ini adalah milik sekolah</p>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($siswa_list)): ?>
<div class="text-center text-muted py-5">
    <i class="bi bi-inbox display-4"></i>
    <p class="mt-2">Tidak ada data siswa untuk dicetak</p>
</div>
<?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script>
function downloadAll() {
    var cards = document.querySelectorAll('.kartu-pelajar');
    if (cards.length === 0) { alert('Tidak ada kartu untuk didownload'); return; }
    if (cards.length === 1) {
        downloadCard(cards[0], 'kartu-pelajar.png');
        return;
    }
    cards.forEach(function(card, i) {
        setTimeout(function() { downloadCard(card, 'kartu-pelajar-' + (i+1) + '.png'); }, i * 500);
    });
}
function downloadCard(el, filename) {
    html2canvas(el, { scale: 3, useCORS: true, backgroundColor: '#ffffff' }).then(function(canvas) {
        var link = document.createElement('a');
        link.download = filename;
        link.href = canvas.toDataURL('image/png');
        link.click();
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
