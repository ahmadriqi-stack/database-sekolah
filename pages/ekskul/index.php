<?php
$page_title = 'Jadwal Ekskul Pilihan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal.');
}
eskkul_bootstrap_schema($conn);

$ta_list = eskkul_safe_query($conn, "SELECT id, nama, semester, is_aktif FROM tahun_ajaran ORDER BY is_aktif DESC, nama DESC");
$ta_aktif = eskkul_safe_assoc($conn, "SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
if (!$ta_aktif && $ta_list) {
    $ta_aktif = $ta_list[0];
}
$ta_id = (int)($ta_aktif['id'] ?? 0);
$ta_nama = (string)($ta_aktif['nama'] ?? '');
$ta_semester = (string)($ta_aktif['semester'] ?? 'Ganjil');

$ekskuls = eskkul_safe_query($conn, "
    SELECT e.*,
           (SELECT COUNT(*) FROM ekskul_jadwal j
             WHERE j.ekskul_id = e.id AND j.tahun_ajaran_id = " . (int)$ta_id . ") AS jml_pertemuan,
           (SELECT COUNT(*) FROM ekskul_jadwal j
             WHERE j.ekskul_id = e.id AND j.tahun_ajaran_id = " . (int)$ta_id . "
               AND j.status = 'latihan') AS jml_latihan
    FROM ekskul e
    ORDER BY e.is_aktif DESC, e.nama ASC
");

$aktif_cnt = 0;
$nonaktif_cnt = 0;
$total_latihan = 0;
$total_pertemuan = 0;
foreach ($ekskuls as $ek) {
    if ((int)$ek['is_aktif'] === 1) $aktif_cnt++; else $nonaktif_cnt++;
    $total_latihan += (int)$ek['jml_latihan'];
    $total_pertemuan += (int)$ek['jml_pertemuan'];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.eks-hero {
    background: linear-gradient(135deg, #059669 0%, #047857 55%, #065f46 100%);
    color: #fff; border-radius: 16px; padding: 1.4rem 1.6rem;
    box-shadow: 0 10px 30px rgba(5, 150, 105, 0.28);
    margin-bottom: 1.25rem; position: relative; overflow: hidden;
}
.eks-hero::after {
    content: ""; position: absolute; right: -40px; top: -40px;
    width: 160px; height: 160px; border-radius: 50%;
    background: rgba(255,255,255,0.08);
    pointer-events: none; /* jangan menutupi tombol */
    z-index: 0;
}
.eks-hero > * { position: relative; z-index: 1; }
.eks-hero h4 { margin: 0; font-weight: 700; }
.eks-hero .eks-sub { opacity: 0.9; font-size: 0.82rem; margin-top: 0.25rem; }
.eks-stat {
    background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22);
    border-radius: 12px; padding: 0.55rem 0.85rem; min-width: 4.5rem;
    text-align: center;
}
.eks-stat .n { font-size: 1.25rem; font-weight: 700; line-height: 1.15; }
.eks-stat .l { font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.06em; opacity: 0.85; }
.eks-empty-icon {
    width: 72px; height: 72px; border-radius: 20px; margin: 0 auto 0.75rem;
    background: linear-gradient(135deg, #f0fdf4, #d1fae5);
    border: 1px dashed #86efac; display: flex; align-items: center; justify-content: center;
    color: #059669; font-size: 1.8rem;
}
.btn-eks-add,
a.btn-eks-add {
    background: linear-gradient(135deg, #10b981, #059669) !important;
    border: none; color: #fff !important; font-weight: 600;
    border-radius: 10px; padding: 0.55rem 1.2rem;
    box-shadow: 0 6px 16px rgba(5,150,105,0.28);
    cursor: pointer; text-decoration: none !important;
    position: relative; z-index: 5; display: inline-flex; align-items: center;
    pointer-events: auto !important; opacity: 1 !important;
}
.btn-eks-add:hover,
a.btn-eks-add:hover,
a.btn-eks-add:focus {
    color: #fff !important; text-decoration: none !important;
    transform: translateY(-1px); filter: brightness(1.05);
}
.btn-eks-add:active { transform: translateY(0); }
.table-eks thead th {
    font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em;
    color: #475569; border-bottom-width: 1px; white-space: nowrap;
}
.table-eks tbody td { vertical-align: middle; font-size: 0.88rem; }
.table-eks tbody tr:hover td { background: #f0fdf4; }
.eks-badge-aktif {
    background: #d1fae5; color: #047857; border: 1px solid #86efac;
}
.eks-badge-non {
    background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0;
}
.eks-card-ta {
    background: linear-gradient(90deg, #f8fafc, #f0fdf4);
    border: 1px solid #e2e8f0; border-radius: 12px;
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/jadwal/index.php') ?>">Jadwal</a></li>
        <li class="breadcrumb-item active">Ekskul Pilihan</li>
    </ol>
</nav>

<div class="eks-hero">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h4><i class="bi bi-trophy-fill me-2"></i>Jadwal Ekskul Pilihan</h4>
            <div class="eks-sub">
                Kalender Latihan · Libur · Cadangan
                <?php if ($ta_nama): ?>
                    · <strong><?= e($ta_nama) ?></strong> (<?= e($ta_semester ?: '-') ?>)
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="eks-stat">
                <div class="n"><?= count($ekskuls) ?></div>
                <div class="l">Total</div>
            </div>
            <div class="eks-stat">
                <div class="n"><?= $aktif_cnt ?></div>
                <div class="l">Aktif</div>
            </div>
            <div class="eks-stat">
                <div class="n"><?= $total_latihan ?></div>
                <div class="l">Latihan</div>
            </div>
            <a href="<?= base_url('/pages/ekskul/tambah.php') ?>" class="btn btn-eks-add ms-1">
                <i class="bi bi-plus-circle me-1"></i> Tambah
            </a>
        </div>
    </div>
</div>

<?php if ($flash = get_flash()): ?>
    <div class="alert alert-<?= e($flash['type']) ?> d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-info-circle-fill"></i>
        <div><?= e($flash['message']) ?></div>
    </div>
<?php endif; ?>

<div class="mb-3">
    <a href="<?= base_url('/pages/ekskul/tambah.php') ?>" class="btn btn-eks-add">
        <i class="bi bi-plus-circle me-1"></i> Tambah Ekskul
    </a>
</div>

<div class="card eks-card-ta mb-3">
    <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <small class="text-muted">
            <i class="bi bi-calendar3 me-1"></i>
            Kalender per ekskul · nomor pertemuan otomatis untuk status <strong>Latihan</strong>
            · <?= $total_pertemuan ?> baris kalender tersimpan
        </small>
        <a href="<?= base_url('/pages/ekskul/kalender.php') . ($ta_id ? '?ta_id=' . $ta_id : '') ?>"
           class="btn btn-sm btn-outline-success">
            <i class="bi bi-calendar-week me-1"></i> Buka Kalender Bersama
        </a>
    </div>
</div>

<?php if (!$ekskuls): ?>
    <div class="card">
        <div class="card-body text-center py-5">
            <div class="eks-empty-icon"><i class="bi bi-trophy"></i></div>
            <h6 class="fw-semibold mb-1">Belum ada ekskul pilihan</h6>
            <p class="text-muted mb-3" style="max-width:28rem;margin-inline:auto;">
                Tambahkan ekskul (contoh: Panahan, Futsal, Tahfidz), lalu
                <strong>Generate Kalender</strong> per semester.
            </p>
            <a href="<?= base_url('/pages/ekskul/tambah.php') ?>" class="btn btn-eks-add">
                <i class="bi bi-plus-circle me-1"></i> Tambah Ekskul
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-eks">
                    <thead class="table-light">
                        <tr>
                            <th style="width:3rem;">#</th>
                            <th>Nama Ekskul</th>
                            <th>Hari</th>
                            <th>Jam</th>
                            <th>Pembina</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Kalender</th>
                            <th class="text-center">Latihan</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ekskuls as $i => $e): ?>
                        <tr>
                            <td class="text-muted"><?= $i + 1 ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width:32px;height:32px;border-radius:8px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">
                                        <i class="bi bi-trophy" style="font-size:0.85rem;"></i>
                                    </span>
                                    <strong><?= e($e['nama']) ?></strong>
                                </div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= e($e['hari']) ?></span></td>
                            <td>
                                <?php if (!empty($e['jam_mulai']) && !empty($e['jam_selesai'])): ?>
                                    <span class="text-nowrap"><i class="bi bi-clock me-1 text-muted"></i><?= e(substr($e['jam_mulai'], 0, 5)) ?>–<?= e(substr($e['jam_selesai'], 0, 5)) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($e['pembina'] ?: '-') ?></td>
                            <td class="text-center">
                                <?php if ((int)$e['is_aktif'] === 1): ?>
                                    <span class="badge eks-badge-aktif">Aktif</span>
                                <?php else: ?>
                                    <span class="badge eks-badge-non">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$e['jml_pertemuan'] ?></span></td>
                            <td class="text-center">
                                <span class="badge bg-primary"><?= (int)$e['jml_latihan'] ?></span>
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)$e['id'] . '&ta_id=' . $ta_id) ?>"
                                   class="btn btn-sm btn-outline-primary" title="Kalender">
                                    <i class="bi bi-calendar3"></i>
                                </a>
                                <a href="<?= base_url('/pages/ekskul/edit.php?id=' . (int)$e['id']) ?>"
                                   class="btn btn-sm btn-outline-warning" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="<?= base_url('/pages/ekskul/hapus.php') ?>" class="d-inline"
                                      data-confirm="Hapus ekskul <?= e($e['nama']) ?> beserta kalendernya?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
