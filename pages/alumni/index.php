<?php
$page_title = 'Data Alumni';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Filter
$search = $_GET['search'] ?? '';

// Query alumni (siswa dengan status 'lulus')
$sql = "SELECT s.*, r.nama_kelas,
        (SELECT COUNT(*) FROM nilai WHERE siswa_id=s.id) as jml_nilai,
        (SELECT COUNT(*) FROM rapor WHERE siswa_id=s.id) as jml_rapor
        FROM siswa s
        LEFT JOIN rombel r ON s.rombel_id=r.id
        WHERE s.status='lulus'";
$params = [];
$types = '';

if ($search) {
    $sql .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
    $sw = "%$search%";
    $params[] = $sw; $params[] = $sw; $params[] = $sw;
    $types .= 'sss';
}

$sql .= " ORDER BY s.nama_lengkap ASC";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$total_alumni = $result->num_rows;
$laki = 0; $perempuan = 0;
$temp = $result;
while ($r = $temp->fetch_assoc()) {
    if ($r['jenis_kelamin'] == 'L') $laki++; else $perempuan++;
}
$result ? $result->data_seek(0) : null;

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.page-hero {
    background: linear-gradient(135deg, #7c3aed 0%, #8b5cf6 50%, #a78bfa 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(124,58,237,0.3);
}
.page-hero h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.2rem; }
.page-hero p { font-size: 0.8rem; opacity: 0.85; margin-bottom: 0; }
.stat-card {
    background: #fff; border-radius: 14px; padding: 1rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    transition: all 0.3s ease;
}
.stat-card:hover { transform: translateY(-4px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
.stat-card .stat-icon { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; }
.stat-card .stat-value { font-size: 1.4rem; font-weight: 800; line-height: 1; }
.stat-card .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; margin-top: 0.2rem; }
.page-search {
    border: none; border-radius: 14px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06); margin-bottom: 1rem;
}
.page-search .form-select, .page-search .form-control {
    border-radius: 8px; border: 1.5px solid #e2e8f0;
    font-size: 0.78rem; padding: 0.4rem 0.6rem;
}
.table-card {
    border: none; border-radius: 14px; overflow: hidden;
    box-shadow: 0 2px 16px rgba(0,0,0,0.06);
}
.table-card .table { font-size: 0.78rem; margin-bottom: 0; }
.table-card .table thead th {
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.7rem 0.8rem; border-bottom: 2px solid #e2e8f0;
}
.table-card .table tbody td { padding: 0.6rem 0.8rem; vertical-align: middle; }
.table-card .table tbody tr { transition: all 0.3s ease; border-bottom: 1px solid #f1f5f9; }
.table-card .table tbody tr:hover { background: linear-gradient(90deg, #f5f3ff, #ede9fe); }
.table-card tbody tr { opacity: 0; animation: fadeInLeft 0.4s ease forwards; }
@keyframes fadeInLeft { from { opacity:0; transform:translateX(-12px); } to { opacity:1; transform:translateX(0); } }
.table-card tbody tr:nth-child(1) { animation-delay:0.05s; }
.table-card tbody tr:nth-child(2) { animation-delay:0.1s; }
.table-card tbody tr:nth-child(3) { animation-delay:0.15s; }
.table-card tbody tr:nth-child(4) { animation-delay:0.2s; }
.table-card tbody tr:nth-child(5) { animation-delay:0.25s; }
.badge-kelas {
    background: linear-gradient(135deg, #ede9fe, #ddd6fe);
    color: #6d28d9; font-size: 0.72rem; font-weight: 700;
    padding: 0.3em 0.6em; border-radius: 6px;
}
.badge-status {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: #065f46; font-size: 0.72rem; font-weight: 700;
    padding: 0.3em 0.6em; border-radius: 6px;
}
.alumni-actions .btn {
    width: 30px; height: 30px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 8px; font-size: 0.75rem;
    transition: all 0.3s ease; border: 1.5px solid;
}
.alumni-actions .btn:hover { transform: translateY(-3px) scale(1.1); }
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-mortarboard-fill me-2"></i>Data Alumni</h4>
            <p>Data siswa yang telah lulus — tersimpan permanen setiap tahun</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <div class="d-flex gap-2">
            <a href="<?= base_url('/pages/alumni/atur.php') ?>" class="btn btn-light btn-sm" style="border-radius:10px;">
                <i class="bi bi-person-check me-1"></i> Jadikan Alumni
            </a>
            <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-outline-light btn-sm" style="border-radius:10px;">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
            </div>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="bi bi-mortarboard-fill"></i></div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $total_alumni ?></div>
                    <div class="stat-label">Total Alumni</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-gender-male"></i></div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $laki ?></div>
                    <div class="stat-label">Laki-laki</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md">
        <div class="stat-card">
            <div class="d-flex align-items-center gap-3">
                <div class="stat-icon" style="background:#fdf2f8; color:#db2777;"><i class="bi bi-gender-female"></i></div>
                <div>
                    <div class="stat-value" style="color:#1e293b;"><?= $perempuan ?></div>
                    <div class="stat-label">Perempuan</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filter -->
<div class="card page-search mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
            <div style="flex:2; min-width:200px;">
                <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Cari Nama / NIS / NISN</label>
                <input type="text" name="search" class="form-control" placeholder="Ketik nama atau nomor..." value="<?= e($search) ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Cari</button>
            <?php if ($search): ?>
                <a href="<?= base_url('/pages/alumni/index.php') ?>" class="btn btn-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Tabel Alumni -->
<div class="card table-card">
    <div class="card-header" style="background:linear-gradient(180deg,#f8fafc,#f1f5f9); font-weight:700; font-size:0.8rem;">
        <i class="bi bi-list-ul me-1" style="color:#7c3aed;"></i> Daftar Alumni (<?= $total_alumni ?> siswa)
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:8%;">NIS</th>
                    <th style="width:10%;">NISN</th>
                    <th style="width:22%;">Nama Lengkap</th>
                    <th style="width:8%;">JK</th>
                    <th style="width:14%;">Kelas</th>
                    <th style="width:14%;">Tahun Lulus</th>
                    <th style="width:8%;">Nilai</th>
                    <th style="width:20%;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; if ($result->num_rows > 0): ?>
                <?php while ($s = $result->fetch_assoc()): ?>
                <tr>
                    <td class="text-center"><?= $no++ ?></td>
                    <td><?= e($s['nis'] ?? '-') ?></td>
                    <td><?= e($s['nisn'] ?? '-') ?></td>
                    <td><strong><?= e($s['nama_lengkap']) ?></strong></td>
                    <td class="text-center">
                        <?php if ($s['jenis_kelamin'] == 'L'): ?>
                            <span style="color:#2563eb;"><i class="bi bi-gender-male"></i> L</span>
                        <?php else: ?>
                            <span style="color:#db2777;"><i class="bi bi-gender-female"></i> P</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge-kelas"><?= e($s['nama_kelas'] ?? '-') ?></span></td>
                    <td class="text-center">-</td>
                    <td class="text-center">
                        <span class="badge bg-success bg-opacity-10 text-success fw-bold" style="font-size:0.7rem;">
                            <?= $s['jml_nilai'] ?> mapel
                        </span>
                    </td>
                    <td>
                        <div class="d-flex gap-1 alumni-actions">
                            <a href="<?= base_url('/pages/alumni/detail.php?id=' . $s['id']) ?>" class="btn btn-outline-primary" title="Detail">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="<?= base_url('/pages/rapor/cetak.php?id=' . $s['id']) ?>" class="btn btn-outline-success" title="Cetak Rapor" target="_blank">
                                <i class="bi bi-printer"></i>
                            </a>
                            <form method="POST" action="<?= base_url('/pages/alumni/proses.php') ?>" class="d-inline"
                                  onsubmit="return confirm('Kembalikan <?= e($s['nama_lengkap']) ?> ke status aktif?')">
                                <?php csrf_field() ?>
                                <input type="hidden" name="action" value="aktifkan">
                                <input type="hidden" name="siswa_id" value="<?= $s['id'] ?>">
                                <button type="submit" class="btn btn-outline-warning" title="Aktifkan Kembali">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php else: ?>
                <tr>
                    <td colspan="9" class="text-center" style="padding:2rem; color:#9ca3af;">
                        <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:0.5rem;"></i>
                        Belum ada data alumni
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
