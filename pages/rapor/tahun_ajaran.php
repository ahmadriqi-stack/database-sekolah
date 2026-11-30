<?php
$page_title = 'Kelola Tahun Ajaran';
require_once __DIR__ . '/../../includes/auth.php';
// Tambah/ubah TA aktif = konfigurasi global → admin only
require_admin();

// === PROSES POST ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    // === TAMBAH ===
    if (isset($_POST['add_ta'])) {
        $ta_nama = mb_substr(trim($_POST['ta_nama'] ?? ''), 0, 20);
        $ta_semester = $_POST['ta_semester'] ?? 'Ganjil';
        $ta_aktif = isset($_POST['ta_aktif']) ? 1 : 0;

        if (empty($ta_nama)) {
            set_flash('danger', 'Nama tahun ajaran harus diisi!');
        } else {
            $stmt_cek = $conn->prepare("SELECT id FROM tahun_ajaran WHERE nama=? AND semester=?");
            $stmt_cek->bind_param("ss", $ta_nama, $ta_semester);
            $stmt_cek->execute();
            $cek = $stmt_cek->get_result();
            $stmt_cek->close();
            if ($cek->num_rows > 0) {
                set_flash('warning', 'Tahun ajaran sudah ada!');
            } else {
                if ($ta_aktif) {
                    $conn->query("UPDATE tahun_ajaran SET is_aktif=0");
                }
                $stmt = $conn->prepare("INSERT INTO tahun_ajaran (nama, semester, is_aktif) VALUES (?, ?, ?)");
                $stmt->bind_param("ssi", $ta_nama, $ta_semester, $ta_aktif);
                $stmt->execute();
                $stmt->close();
                set_flash('success', 'Tahun ajaran berhasil ditambahkan!');
            }
        }
        redirect(base_url('/pages/rapor/tahun_ajaran.php'));
    }

    // === EDIT ===
    if (isset($_POST['edit_ta'])) {
        $id = intval($_POST['ta_id'] ?? 0);
        $ta_nama = mb_substr(trim($_POST['ta_nama'] ?? ''), 0, 20);
        $ta_semester = $_POST['ta_semester'] ?? 'Ganjil';

        if ($id && $ta_nama) {
            // Cek duplikat (kecuali diri sendiri)
            $stmt_cek = $conn->prepare("SELECT id FROM tahun_ajaran WHERE nama=? AND semester=? AND id!=?");
            $stmt_cek->bind_param("ssi", $ta_nama, $ta_semester, $id);
            $stmt_cek->execute();
            $cek = $stmt_cek->get_result();
            $stmt_cek->close();
            if ($cek->num_rows > 0) {
                set_flash('warning', 'Tahun ajaran sudah ada!');
            } else {
                $stmt = $conn->prepare("UPDATE tahun_ajaran SET nama=?, semester=? WHERE id=?");
                $stmt->bind_param("ssi", $ta_nama, $ta_semester, $id);
                $stmt->execute();
                $stmt->close();
                set_flash('success', 'Tahun ajaran berhasil diperbarui!');
            }
        } else {
            set_flash('danger', 'Data tidak valid!');
        }
        redirect(base_url('/pages/rapor/tahun_ajaran.php'));
    }

    // === AKTIFKAN ===
    if (isset($_POST['activate_ta'])) {
        $id = intval($_POST['ta_id'] ?? 0);
        if ($id) {
            $conn->query("UPDATE tahun_ajaran SET is_aktif=0");
            $stmt = $conn->prepare("UPDATE tahun_ajaran SET is_aktif=1 WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'Tahun ajaran aktif diubah!');
        }
        redirect(base_url('/pages/rapor/tahun_ajaran.php'));
    }

    // === HAPUS ===
    if (isset($_POST['delete_ta'])) {
        $id = intval($_POST['ta_id'] ?? 0);
        if ($id) {
            // Cek apakah masih digunakan di rombel/nilai
            $stmt_cr = $conn->prepare("SELECT COUNT(*) as total FROM rombel WHERE tahun_ajaran_id = ?");
            $stmt_cr->bind_param("i", $id);
            $stmt_cr->execute();
            $cek_rombel = $stmt_cr->get_result()->fetch_assoc()['total'];
            $stmt_cr->close();

            $stmt_cn = $conn->prepare("SELECT COUNT(*) as total FROM nilai WHERE tahun_ajaran_id = ?");
            $stmt_cn->bind_param("i", $id);
            $stmt_cn->execute();
            $cek_nilai = $stmt_cn->get_result()->fetch_assoc()['total'];
            $stmt_cn->close();

            if ($cek_rombel > 0 || $cek_nilai > 0) {
                set_flash('danger', 'Tahun ajaran masih digunakan oleh ' . $cek_rombel . ' rombel dan ' . $cek_nilai . ' data nilai! Tidak dapat dihapus.');
            } else {
                $stmt = $conn->prepare("DELETE FROM tahun_ajaran WHERE id=?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
                set_flash('success', 'Tahun ajaran berhasil dihapus!');
            }
        }
        redirect(base_url('/pages/rapor/tahun_ajaran.php'));
    }
}

// Ambil data
$tas = $conn->query("SELECT * FROM tahun_ajaran ORDER BY is_aktif DESC, nama DESC, semester ASC");

// Hitung penggunaan
$usage = [];
$temp = $conn->query("SELECT tahun_ajaran_id, COUNT(*) as total FROM rombel GROUP BY tahun_ajaran_id");
while ($row = $temp->fetch_assoc()) {
    $usage[$row['tahun_ajaran_id']]['rombel'] = $row['total'];
}
$temp2 = $conn->query("SELECT tahun_ajaran_id, COUNT(*) as total FROM nilai GROUP BY tahun_ajaran_id");
while ($row = $temp2->fetch_assoc()) {
    $usage[$row['tahun_ajaran_id']]['nilai'] = $row['total'];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Tahun Ajaran — Premium Redesign
   ═══════════════════════════════════════ */

/* ── Hero ── */
.ta-hero {
    background: linear-gradient(135deg, #0c4a6e 0%, #0369a1 30%, #0ea5e9 65%, #38bdf8 100%);
    border-radius: 20px; padding: 1.6rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(14,165,233,0.35);
}
.ta-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    border-radius: 50%;
}
.ta-hero::after {
    content: ''; position: absolute; bottom: -60px; left: 15%;
    width: 180px; height: 180px;
    background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 70%);
    border-radius: 50%;
}
.ta-hero h4 { font-size: 1.25rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; }
.ta-hero p { font-size: 0.8rem; opacity: 0.8; margin-bottom: 0; position: relative; z-index: 1; }
.ta-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.18);
}
.ta-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    padding: 0.45rem 1rem; border: 1.5px solid rgba(255,255,255,0.35);
    transition: all 0.25s ease; backdrop-filter: blur(6px);
}
.ta-hero .hero-actions .btn:hover {
    background: #fff; color: #0c4a6e; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* ── Form Card ── */
.ta-form-card {
    background: #fff; border-radius: 16px;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    overflow: hidden; margin-bottom: 1rem;
}
.ta-form-card .card-header-custom {
    padding: 0.9rem 1.3rem; font-size: 0.82rem; font-weight: 700;
    color: #334155; border-bottom: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 8px;
}
.ta-form-card .card-body { padding: 1.2rem 1.3rem; }
.ta-form-card .form-control, .ta-form-card .form-select {
    border-radius: 10px; border: 1.5px solid #e2e8f0;
    font-size: 0.8rem; padding: 0.5rem 0.8rem; background: #f8fafc;
    transition: all 0.2s ease;
}
.ta-form-card .form-control:focus, .ta-form-card .form-select:focus {
    border-color: #0ea5e9; box-shadow: 0 0 0 3px rgba(14,165,233,0.1); background: #fff;
}
.ta-form-card .form-label { font-size: 0.75rem; font-weight: 600; color: #475569; margin-bottom: 0.3rem; }
.ta-form-card .btn-primary-custom {
    background: linear-gradient(135deg, #0ea5e9, #0284c7); color: #fff;
    border: none; border-radius: 10px; font-size: 0.78rem; font-weight: 600;
    padding: 0.5rem 1.2rem; transition: all 0.25s ease;
}
.ta-form-card .btn-primary-custom:hover {
    transform: translateY(-2px); box-shadow: 0 4px 12px rgba(14,165,233,0.3);
}

/* ── Table Card ── */
.ta-table-wrap {
    background: #fff; border-radius: 16px; overflow: hidden;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
}
.ta-table-wrap .card-header-custom {
    padding: 0.9rem 1.3rem; font-size: 0.82rem; font-weight: 700;
    color: #334155; border-bottom: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 8px;
}
.ta-table { width: 100%; font-size: 0.78rem; margin-bottom: 0; border-collapse: collapse; }
.ta-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b; background: #f8fafc;
    padding: 0.65rem 0.8rem; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}
.ta-table tbody td {
    padding: 0.6rem 0.8rem; border-bottom: 1px solid #f1f5f9;
    vertical-align: middle; transition: background 0.15s ease;
}
.ta-table tbody tr:hover td { background: #f0f9ff; }
.ta-table tbody tr:last-child td { border-bottom: none; }

/* ── Badges ── */
.ta-badge-active {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46;
    font-size: 0.7rem; font-weight: 700; padding: 0.3em 0.7em;
    border-radius: 6px; display: inline-flex; align-items: center; gap: 4px;
}
.ta-badge-inactive {
    background: #f1f5f9; color: #64748b;
    font-size: 0.7rem; font-weight: 600; padding: 0.3em 0.7em;
    border-radius: 6px;
}
.ta-badge-semester {
    background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #1e40af;
    font-size: 0.7rem; font-weight: 600; padding: 0.25em 0.6em; border-radius: 5px;
}
.ta-badge-usage {
    background: #f8fafc; color: #475569; font-size: 0.68rem; font-weight: 500;
    padding: 0.2em 0.5em; border-radius: 4px; border: 1px solid #e2e8f0;
}

/* ── Action btns ── */
.ta-aksi { display: flex; gap: 4px; justify-content: center; flex-wrap: wrap; }
.ta-aksi .btn {
    width: 30px; height: 30px; padding: 0; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem; border: 1.5px solid; transition: all 0.2s ease;
}
.ta-aksi .btn:hover { transform: translateY(-2px); }

/* ── Row stagger ── */
.ta-table tbody tr { opacity: 0; animation: taRowIn 0.35s ease forwards; }
.ta-table tbody tr:nth-child(1) { animation-delay: 0.05s; }
.ta-table tbody tr:nth-child(2) { animation-delay: 0.1s; }
.ta-table tbody tr:nth-child(3) { animation-delay: 0.15s; }
.ta-table tbody tr:nth-child(4) { animation-delay: 0.2s; }
.ta-table tbody tr:nth-child(5) { animation-delay: 0.25s; }
.ta-table tbody tr:nth-child(n+6) { animation-delay: 0.3s; }
@keyframes taRowIn { from { opacity:0; transform:translateX(-8px); } to { opacity:1; transform:translateX(0); } }

/* ── Empty ── */
.ta-empty { padding: 3rem 1rem; text-align: center; }
.ta-empty i { font-size: 3rem; color: #bae6fd; margin-bottom: 0.6rem; display: block; }
.ta-empty p { color: #94a3b8; font-size: 0.85rem; margin-bottom: 0; }

/* ── Edit Modal ── */
.ta-modal .modal-content { border-radius: 16px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15); }
.ta-modal .modal-header { border-bottom: 1px solid #f1f5f9; padding: 1rem 1.3rem; }
.ta-modal .modal-title { font-size: 0.9rem; font-weight: 700; }
.ta-modal .modal-body { padding: 1.2rem 1.3rem; }
.ta-modal .modal-footer { border-top: 1px solid #f1f5f9; padding: 0.8rem 1.3rem; }

/* ── Responsive ── */
@media (max-width: 767.98px) {
    .ta-hero { padding: 1.2rem; }
    .ta-hero h4 { font-size: 1.05rem; }
    .ta-hero .d-flex { flex-direction: column; gap: 0.8rem; }
    .ta-hero .hero-actions { display: flex !important; flex-wrap: wrap; gap: 0.4rem; }
    .ta-hero .hero-actions .btn { flex: 1; font-size: 0.7rem; }
    .ta-table { font-size: 0.72rem; }
    .ta-aksi .btn { width: 28px; height: 28px; font-size: 0.68rem; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="ta-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-calendar3 me-2"></i>Kelola Tahun Ajaran</h4>
            <p>Tambah, edit, dan atur tahun ajaran yang terintegrasi ke seluruh menu</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="hero-badge"><i class="bi bi-calendar-check me-1"></i><?= $tas->num_rows ?> Tahun Ajaran</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/pages/rapor/setting.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- ═══ Form Tambah ═══ -->
    <div class="col-lg-4">
        <div class="ta-form-card">
            <div class="card-header-custom">
                <i class="bi bi-plus-circle" style="color:#0ea5e9;"></i> Tambah Tahun Ajaran
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Nama Tahun Ajaran <span class="text-danger">*</span></label>
                        <input type="text" name="ta_nama" class="form-control" placeholder="Contoh: 2026/2027" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Semester <span class="text-danger">*</span></label>
                        <select name="ta_semester" class="form-select">
                            <option value="Ganjil">Ganjil</option>
                            <option value="Genap">Genap</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" name="ta_aktif" class="form-check-input" id="taAktif">
                            <label class="form-check-label" style="font-size:0.78rem;" for="taAktif">Jadikan Aktif</label>
                        </div>
                    </div>
                    <button type="submit" name="add_ta" value="1" class="btn btn-primary-custom w-100">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Tahun Ajaran
                    </button>
                </form>
            </div>
        </div>

        <!-- Info Box -->
        <div class="ta-form-card">
            <div class="card-header-custom">
                <i class="bi bi-info-circle" style="color:#0ea5e9;"></i> Informasi
            </div>
            <div class="card-body" style="font-size:0.78rem; color:#64748b; line-height:1.6;">
                <p class="mb-2"><i class="bi bi-check-circle text-success me-1"></i> Tahun ajaran aktif otomatis digunakan saat input nilai dan cetak rapor</p>
                <p class="mb-2"><i class="bi bi-check-circle text-success me-1"></i> Data tahun ajaran terintegrasi ke rombel, nilai, dan rapor</p>
                <p class="mb-0"><i class="bi bi-exclamation-triangle text-warning me-1"></i> Tahun ajaran yang sudah digunakan tidak dapat dihapus</p>
            </div>
        </div>
    </div>

    <!-- ═══ Tabel Tahun Ajaran ═══ -->
    <div class="col-lg-8">
        <div class="ta-table-wrap">
            <div class="card-header-custom">
                <i class="bi bi-calendar3" style="color:#0ea5e9;"></i> Daftar Tahun Ajaran
            </div>
            <div class="table-responsive">
                <table class="ta-table">
                    <thead>
                        <tr>
                            <th width="35">#</th>
                            <th>Nama</th>
                            <th>Semester</th>
                            <th class="text-center">Status</th>
                            <th>Penggunaan</th>
                            <th class="text-center" width="130">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; while ($ta = $tas->fetch_assoc()):
                            $rombel_count = $usage[$ta['id']]['rombel'] ?? 0;
                            $nilai_count = $usage[$ta['id']]['nilai'] ?? 0;
                        ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong style="color:#0f172a;"><?= e($ta['nama']) ?></strong></td>
                            <td><span class="ta-badge-semester"><?= e($ta['semester']) ?></span></td>
                            <td class="text-center">
                                <?php if ($ta['is_aktif']): ?>
                                    <span class="ta-badge-active"><i class="bi bi-check-circle-fill"></i> Aktif</span>
                                <?php else: ?>
                                    <span class="ta-badge-inactive"><i class="bi bi-dash-circle"></i> Non-aktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ta-badge-usage" title="Rombel"><i class="bi bi-grid-3x3-gap me-1"></i><?= $rombel_count ?> rombel</span>
                                <span class="ta-badge-usage" title="Nilai"><i class="bi bi-journal-text me-1"></i><?= $nilai_count ?> nilai</span>
                            </td>
                            <td>
                                <div class="ta-aksi">
                                    <!-- Aktifkan -->
                                    <?php if (!$ta['is_aktif']): ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Aktifkan tahun ajaran ini?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="activate_ta" value="1">
                                            <input type="hidden" name="ta_id" value="<?= $ta['id'] ?>">
                                            <button type="submit" class="btn btn-outline-success" title="Aktifkan"><i class="bi bi-check-lg"></i></button>
                                        </form>
                                    <?php endif; ?>
                                    <!-- Edit -->
                                    <button type="button" class="btn btn-outline-warning" title="Edit"
                                        data-id="<?= $ta['id'] ?>"
                                        data-nama="<?= e($ta['nama']) ?>"
                                        data-sem="<?= e($ta['semester']) ?>"
                                        onclick="openEditModal(this)">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <!-- Hapus -->
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Yakin ingin menghapus <?= e($ta['nama']) ?> <?= e($ta['semester']) ?>?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="delete_ta" value="1">
                                        <input type="hidden" name="ta_id" value="<?= $ta['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if ($tas->num_rows === 0): ?>
                        <tr>
                            <td colspan="6">
                                <div class="ta-empty">
                                    <i class="bi bi-calendar-x"></i>
                                    <p>Belum ada tahun ajaran</p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Modal Edit ═══ -->
<div class="modal fade ta-modal" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="edit_ta" value="1">
                <input type="hidden" name="ta_id" id="editTaId">
                <div class="modal-header">
                    <h6 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Tahun Ajaran</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nama Tahun Ajaran <span class="text-danger">*</span></label>
                        <input type="text" name="ta_nama" id="editTaNama" class="form-control" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Semester <span class="text-danger">*</span></label>
                        <select name="ta_semester" id="editTaSemester" class="form-select">
                            <option value="Ganjil">Ganjil</option>
                            <option value="Genap">Genap</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-circle me-1"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditModal(btn) {
    document.getElementById('editTaId').value = btn.dataset.id;
    document.getElementById('editTaNama').value = btn.dataset.nama;
    document.getElementById('editTaSemester').value = btn.dataset.sem;
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
