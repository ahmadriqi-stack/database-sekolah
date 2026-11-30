<?php
$page_title = 'Cetak Kartu Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$id = intval($_GET['id'] ?? 0);

// Ambil data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

if ($id) {
    // Gunakan prepared statement
    $stmt = $conn->prepare("SELECT * FROM guru WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $guru = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$guru) {
        set_flash('danger', 'Data guru tidak ditemukan!');
        redirect(base_url('/pages/guru/index.php'));
    }
    $guru_list = [$guru];
} else {
    $search = $_GET['search'] ?? '';
    $sql = "SELECT *, nip AS niy FROM guru WHERE status='aktif'";
    if ($search) {
        $searchWildcard = "%$search%";
        $sql .= " AND (nama_lengkap LIKE ? OR nip LIKE ? OR niy LIKE ? OR mata_kuliah LIKE ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $searchWildcard, $searchWildcard, $searchWildcard, $searchWildcard);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql . " ORDER BY nama_lengkap");
    }
    $guru_list = [];
    while ($row = $result->fetch_assoc()) $guru_list[] = $row;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* === Kartu Guru Premium === */
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; margin: 0; padding: 0; }
    .kartu-guru {
        break-inside: avoid;
        page-break-inside: avoid;
        margin: 5mm auto;
        box-shadow: none !important;
        border: 1px solid #ccc;
        width: 5.5cm;
        height: 8.5cm;
    }
}

.kartu-guru {
    width: 5.5cm;
    height: 8.5cm;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 10px 40px rgba(0,0,0,0.12);
    margin: 10px;
    display: inline-block;
    vertical-align: top;
    font-family: 'Inter', 'Segoe UI', sans-serif;
    position: relative;
    background: #fff;
}

/* === Top Header Premium === */
.kartu-guru-top {
    background: linear-gradient(135deg, #0f4c2e 0%, #166534 35%, #16a34a 70%, #22c55e 100%);
    padding: 5px 10px 16px;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.kartu-guru-top::before {
    content: '';
    position: absolute;
    top: -30px; right: -20px;
    width: 100px; height: 100px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
    border-radius: 50%;
}
.kartu-guru-top::after {
    content: '';
    position: absolute;
    bottom: -20px; left: -15px;
    width: 70px; height: 70px;
    background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 60%);
    border-radius: 50%;
}
/* Decorative pattern */
.kartu-guru-top .deco-line {
    position: absolute;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    width: 80%;
    left: 10%;
}
.kartu-guru-top .deco-line:nth-child(1) { top: 12px; }
.kartu-guru-top .deco-line:nth-child(2) { top: 15px; width: 60%; left: 20%; }

.kartu-guru-top .header-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    margin-bottom: 2px;
    position: relative;
    z-index: 1;
}
.kartu-guru-top .school-crest {
    width: 26px; height: 26px;
    border-radius: 50%;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(8px);
    border: 2px solid rgba(255,255,255,0.35);
    flex-shrink: 0;
    overflow: hidden;
}
.kartu-guru-top .school-crest img {
    width: 100%; height: 100%;
    object-fit: contain;
    border-radius: 50%;
}
.kartu-guru-top .school-crest i {
    font-size: 0.8rem;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%; height: 100%;
}
.kartu-guru-top .sekolah-name {
    font-size: 12px;
    font-weight: 800;
    color: #fff;
    text-transform: uppercase;
    letter-spacing: 1px;
    position: relative;
    z-index: 1;
    text-shadow: 0 1px 3px rgba(0,0,0,0.15);
}
.kartu-guru-top .sekolah-sub {
    font-size: 8px;
    color: rgba(255,255,255,0.65);
    letter-spacing: 0.3px;
    position: relative;
    z-index: 1;
}
.kartu-guru-top .kartu-title {
    font-size: 10px;
    font-weight: 700;
    color: #fff;
    background: rgba(255,255,255,0.18);
    display: inline-block;
    padding: 2px 10px;
    border-radius: 10px;
    margin-top: 3px;
    text-transform: uppercase;
    letter-spacing: 2px;
    position: relative;
    z-index: 1;
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255,255,255,0.15);
}

/* === Photo === */
.kartu-guru-photo {
    text-align: center;
    margin-top: -18px;
    position: relative;
    z-index: 2;
}
.kartu-guru-photo .photo-ring {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    padding: 3px;
    background: linear-gradient(135deg, #16a34a, #22c55e, #86efac);
    margin: 0 auto;
    box-shadow: 0 4px 12px rgba(22,163,74,0.3);
}
.kartu-guru-photo .photo-inner {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    overflow: hidden;
    border: 2px solid #fff;
    background: linear-gradient(135deg, #dcfce7, #f0fdf4);
    display: flex;
    align-items: center;
    justify-content: center;
}
.kartu-guru-photo .photo-inner img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.kartu-guru-photo .photo-inner .initial {
    font-size: 1.4rem;
    font-weight: 800;
    color: #16a34a;
}

/* === Name Badge === */
.kartu-guru-name {
    text-align: center;
    padding: 1px 10px 0;
}
.kartu-guru-name .nama {
    font-size: 12px;
    font-weight: 800;
    color: #0f4c2e;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-bottom: 1px;
}
.kartu-guru-name .nip {
    font-size: 8px;
    color: #64748b;
    font-family: 'Courier New', monospace;
    letter-spacing: 0.5px;
}
.kartu-guru-name .jabatan-badge {
    display: inline-block;
    background: linear-gradient(135deg, #dcfce7, #bbf7d0);
    color: #166534;
    font-size: 7px;
    font-weight: 700;
    padding: 1px 7px;
    border-radius: 8px;
    margin-top: 2px;
    border: 1px solid #bbf7d0;
}

/* === Info Grid === */
.kartu-guru-grid {
    padding: 1px 10px 1px;
}
.kartu-guru-grid .info-item {
    display: flex;
    padding: 1.5px 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 8px;
    align-items: center;
}
.kartu-guru-grid .info-item:last-child { border-bottom: none; }
.kartu-guru-grid .info-icon {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 4px;
    flex-shrink: 0;
}
.kartu-guru-grid .info-icon i {
    font-size: 0.35rem;
    color: #fff;
}
.kartu-guru-grid .info-icon.green { background: linear-gradient(135deg, #16a34a, #22c55e); }
.kartu-guru-grid .info-icon.blue { background: linear-gradient(135deg, #2563eb, #60a5fa); }
.kartu-guru-grid .info-icon.purple { background: linear-gradient(135deg, #7c3aed, #a78bfa); }
.kartu-guru-grid .info-icon.orange { background: linear-gradient(135deg, #ea580c, #fb923c); }
.kartu-guru-grid .info-icon.pink { background: linear-gradient(135deg, #db2777, #f472b6); }
.kartu-guru-grid .info-icon.teal { background: linear-gradient(135deg, #0d9488, #5eead4); }
.kartu-guru-grid .info-label {
    color: #94a3b8;
    font-weight: 500;
    min-width: 38px;
}
.kartu-guru-grid .info-value {
    color: #1e293b;
    font-weight: 600;
    flex: 1;
    text-align: right;
    font-size: 8px;
}

/* === QR Code === */
.kartu-guru-bottom {
    padding: 1px 10px;
    border-top: 1px dashed #e2e8f0;
    text-align: center;
}
.kartu-guru-bottom .qr-area {
    display: flex;
    flex-direction: column;
    align-items: center;
    margin: 0 auto;
}
.kartu-guru-bottom .qr-area img {
    display: block;
    margin-bottom: 1px;
}
.kartu-guru-bottom .qr-label {
    font-size: 4.5px;
    color: #94a3b8;
    letter-spacing: 0.3px;
}

/* === Footer === */
.kartu-guru-footer {
    background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
    padding: 1px 10px;
    text-align: center;
    border-top: 1px solid #dcfce7;
}
.kartu-guru-footer p {
    font-size: 4px;
    color: #86efac;
    margin: 0;
    font-weight: 500;
}

/* Print area */
#print-area {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
}
</style>

<div class="no-print page-header d-flex justify-content-between align-items-center">
    <h4><i class="bi bi-person-badge me-2"></i>Cetak Kartu Guru</h4>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-success btn-sm">
            <i class="bi bi-printer me-1"></i> Cetak
        </button>
        <button onclick="downloadAll()" class="btn btn-primary btn-sm">
            <i class="bi bi-download me-1"></i> Download Kartu
        </button>
        <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<div class="no-print mb-3">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small">Cari Guru</label>
            <input type="text" name="search" class="form-control form-control-sm"
                   placeholder="Nama, NIY, atau Mata Pelajaran..." value="<?= e($search ?? '') ?>">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-search me-1"></i> Cari</button>
        </div>
    </form>
</div>

<div id="print-area">
<?php foreach ($guru_list as $g): ?>
<div class="kartu-guru">
    <!-- Header -->
    <div class="kartu-guru-top">
        <div class="deco-line"></div>
        <div class="deco-line"></div>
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
        <div class="sekolah-sub"><?= e($sekolah['alamat'] ?? '') ?></div>
        <div class="kartu-title">Kartu Guru</div>
    </div>

    <!-- Photo -->
    <div class="kartu-guru-photo">
        <div class="photo-ring">
            <div class="photo-inner">
                <?php if (!empty($g['foto']) && file_exists(__DIR__ . '/../../' . $g['foto'])): ?>
                    <img src="<?= base_url('/' . $g['foto']) ?>" alt="Foto">
                <?php else: ?>
                    <span class="initial"><?= strtoupper(substr($g['nama_lengkap'], 0, 1)) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Name & NIY -->
    <div class="kartu-guru-name">
        <div class="nama"><?= e($g['nama_lengkap']) ?></div>
        <div class="nip">NIY. <?= e($g['nip'] ?? '-') ?></div>
        <?php if (!empty($g['mata_kuliah'])): ?>
            <div class="jabatan-badge"><?= e($g['mata_kuliah']) ?></div>
        <?php endif; ?>
    </div>

    <!-- Info Grid -->
    <div class="kartu-guru-grid">
        <div class="info-item">
            <div class="info-icon green"><i class="bi bi-gender-male"></i></div>
            <span class="info-label">JK</span>
            <span class="info-value"><?= $g['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon purple"><i class="bi bi-book-fill"></i></div>
            <span class="info-label">Pendidikan</span>
            <span class="info-value"><?= e($g['pendidikan'] ?? '-') ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon pink"><i class="bi bi-telephone-fill"></i></div>
            <span class="info-label">HP</span>
            <span class="info-value"><?= e($g['no_hp'] ?? '-') ?></span>
        </div>
        <div class="info-item">
            <div class="info-icon teal"><i class="bi bi-geo-alt-fill"></i></div>
            <span class="info-label">Alamat</span>
            <span class="info-value" style="max-width:140px;"><?= e($g['alamat'] ?? '-') ?></span>
        </div>
    </div>

    <!-- QR Code -->
    <?php $qrData = json_encode(['niy'=>$g['nip']??'','nama'=>$g['nama_lengkap'],'jabatan'=>$g['mata_kuliah']??'','sekolah'=>$sekolah['nama_sekolah']??'SMPIT SALSABILA']); ?>
    <div class="kartu-guru-bottom">
        <div class="qr-area">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=45x45&data=<?= urlencode($qrData) ?>&color=166534&bgcolor=ffffff" alt="QR Code" width="22" height="22">
            <div class="qr-label">Scan Identitas</div>
        </div>
    </div>

    <!-- Footer -->
    <div class="kartu-guru-footer">
        <p>Berlaku selama terdaftar sebagai guru aktif &middot; Kartu ini adalah milik sekolah</p>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($guru_list)): ?>
<div class="text-center text-muted py-5">
    <i class="bi bi-inbox display-4"></i>
    <p class="mt-2">Tidak ada data guru untuk dicetak</p>
</div>
<?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script>
function downloadAll() {
    var cards = document.querySelectorAll('.kartu-guru');
    if (cards.length === 0) { alert('Tidak ada kartu untuk didownload'); return; }
    if (cards.length === 1) {
        downloadCard(cards[0], 'kartu-guru.png');
        return;
    }
    cards.forEach(function(card, i) {
        setTimeout(function() { downloadCard(card, 'kartu-guru-' + (i+1) + '.png'); }, i * 500);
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
