<?php
$page_title = 'Data Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Ambil semua data dari tabel jabatan
$res_all = $conn->query("SELECT * FROM jabatan ORDER BY urutan ASC, id ASC");
if (!$res_all) {
    error_log("Query error jabatan: " . $conn->error);
    die("Terjadi kesalahan. Silakan coba lagi.");
}
$all_list = $res_all->fetch_all(MYSQLI_ASSOC);
$total_count = count($all_list);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
.page-hero {
    background: linear-gradient(135deg, #0891b2 0%, #06b6d4 40%, #22d3ee 70%, #67e8f9 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(6,182,212,0.3);
}
.page-hero::before {
    content: ''; position: absolute; top: -60px; right: -40px;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    border-radius: 50%;
}
.page-hero h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.2rem; position: relative; z-index: 1; }
.page-hero p { font-size: 0.8rem; opacity: 0.85; margin-bottom: 0; position: relative; z-index: 1; }
.page-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.2); padding: 0.35em 0.8em; border-radius: 10px;
    font-size: 0.75rem; font-weight: 600; backdrop-filter: blur(4px);
    border: 1px solid rgba(255,255,255,0.2);
}
.page-hero .hero-actions { position: relative; z-index: 1; }
.page-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 500; padding: 0.45rem 1rem;
    border: 1.5px solid rgba(255,255,255,0.4); transition: all 0.3s ease;
}
.page-hero .hero-actions .btn:hover {
    background: #fff; color: #0891b2; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.15);
}

/* Table Card */
.page-table-card { border: none; border-radius: 14px; overflow: hidden; box-shadow: 0 2px 16px rgba(0,0,0,0.06); margin-bottom: 1.2rem; }
.page-table-card .card-header-custom {
    background: linear-gradient(135deg, #f0fdfa, #ecfeff);
    padding: 0.8rem 1rem; border-bottom: 2px solid #cffafe;
    display: flex; align-items: center; justify-content: space-between;
}
.page-table-card .card-header-custom h6 { font-size: 0.88rem; font-weight: 700; color: #0e7490; margin: 0; display: flex; align-items: center; gap: 0.5rem; }
.page-table-card .table { font-size: 0.78rem; margin-bottom: 0; }
.page-table-card .table thead th {
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.65rem 0.8rem; border-bottom: 2px solid #e2e8f0;
}
.page-table-card .table tbody td { padding: 0.55rem 0.8rem; vertical-align: middle; }
.page-table-card .table tbody tr { transition: all 0.2s ease; border-bottom: 1px solid #f1f5f9; }
.page-table-card .table tbody tr:hover { background: linear-gradient(90deg, #ecfeff, #f0fdfa); }

/* Badge */
.badge-kode { background: linear-gradient(135deg, #cffafe, #a5f3fc); color: #0e7490; font-size: 0.75rem; font-weight: 700; padding: 0.3em 0.6em; border-radius: 6px; font-family: 'Courier New', monospace; }
.badge-jenis-bs { background: #dbeafe; color: #1e40af; padding: 0.25em 0.6em; border-radius: 5px; font-size: 0.72rem; font-weight: 600; }
.badge-jenis-mulok { background: #fef3c7; color: #92400e; padding: 0.25em 0.6em; border-radius: 5px; font-size: 0.72rem; font-weight: 600; }
.badge-kelas { padding: 0.25em 0.6em; border-radius: 5px; font-size: 0.72rem; font-weight: 600; background: #e0e7ff; color: #3730a3; }

/* Action Buttons */
.jabatan-actions .btn { padding: 0.25rem 0.6rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 7px; font-size: 0.75rem; font-weight: 600; transition: all 0.3s ease; border: 1.5px solid; }
.jabatan-actions .btn:hover { transform: translateY(-2px) scale(1.05); }

/* Override animasi dari components.css */
.page-table-card { opacity: 1 !important; animation: none !important; }
.page-table-card tbody tr { opacity: 1 !important; animation: none !important; }
</style>

<!-- Hero Header -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-book me-2"></i>Data Mata Pelajaran</h4>
            <p>Kelola daftar mata pelajaran bidang studi dan muatan lokal.</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <span class="hero-badge"><i class="bi bi-book-fill me-1"></i><?= $total_count ?> Mata Pelajaran</span>

            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/jabatan/tambah.php') ?>" class="btn btn-light">
                    <i class="bi bi-plus-circle me-1"></i> Tambah
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="card page-table-card">
    <div class="card-header-custom">
        <h6><i class="bi bi-grid-fill"></i> Daftar Mata Pelajaran</h6>
        <a href="<?= base_url('/pages/jabatan/tambah.php') ?>" class="btn btn-sm btn-outline-primary" style="border-radius:8px; font-size:0.75rem; font-weight:600;">
            <i class="bi bi-plus me-1"></i>Tambah
        </a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th width="40">No</th>
                        <th>Kode</th>
                        <th>Nama Mata Pelajaran</th>
                        <th>Jenis</th>
                        <th>Kelas</th>
                        <th>Keterangan</th>
                        <th class="text-center" width="90">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($all_list as $i => $row): ?>
                    <tr>
                        <td class="text-center fw-bold" style="color:#0891b2;"><?= $i + 1 ?></td>
                        <td><span class="badge-kode"><?= e($row['kode']) ?></span></td>
                        <td><strong><?= e($row['nama_jabatan']) ?></strong></td>
                        <td>
                            <?php if (($row['jenis'] ?? '') === 'mulok'): ?>
                                <span class="badge-jenis-mulok"><i class="bi bi-star me-1"></i>Muatan Lokal</span>
                            <?php else: ?>
                                <span class="badge-jenis-bs"><i class="bi bi-book me-1"></i>Bidang Studi</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $t = intval($row['tingkat'] ?? 0);
                            if ($t === 0): ?>
                                <span class="badge bg-light text-dark border" style="font-size:0.72rem;" title="Berlaku untuk Kelas 7, 8, dan 9">
                                    <i class="bi bi-check2-all text-success me-1"></i>Semua Kelas
                                </span>
                            <?php elseif ($t === 89): ?>
                                <span class="badge-kelas"><i class="bi bi-tag-fill me-1"></i>Kelas 8 & 9</span>
                            <?php else: ?>
                                <span class="badge-kelas"><i class="bi bi-tag-fill me-1"></i>Kelas <?= $t ?></span>
                            <?php endif; ?>
                        </td>
                        <td><small class="text-muted"><?= e($row['keterangan'] ?? '-') ?></small></td>
                        <td>
                            <div class="d-flex gap-1 justify-content-center jabatan-actions">
                                <a href="edit.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-warning" title="Ubah"><i class="bi bi-pencil me-1"></i>Edit</a>
                                <form method="POST" action="hapus.php" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash me-1"></i>Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($all_list)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">
                        Belum ada mata pelajaran.
                    </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
