<?php
$page_title = 'Jadikan Alumni';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$filter_kelas = intval($_GET['kelas'] ?? 0);

// Handle bulk action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $selected = $_POST['siswa_ids'] ?? [];

    if ($action === 'bulk_lulus' && !empty($selected)) {
        $count = 0;
        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $types = str_repeat('i', count($selected));
        $stmt = $conn->prepare("UPDATE siswa SET status='lulus' WHERE id IN ($placeholders) AND status='aktif'");
        $stmt->bind_param($types, ...$selected);
        $stmt->execute();
        $count = $stmt->affected_rows;
        $stmt->close();
        set_flash('success', "$count siswa berhasil dijadikan alumni!");
    } else {
        set_flash('warning', 'Pilih minimal satu siswa!');
    }
    redirect(base_url('/pages/alumni/atur.php') . ($filter_kelas ? "?kelas=$filter_kelas" : ''));
}

// Query siswa aktif
$sql = "SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
$params = [];
$types = '';

if ($filter_kelas) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}

$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

$rombels = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");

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
.page-search {
    border: none; border-radius: 14px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06); margin-bottom: 1rem;
}
.page-search .form-select { border-radius: 8px; border: 1.5px solid #e2e8f0; font-size: 0.78rem; padding: 0.4rem 0.6rem; }
.badge-kelas {
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1e40af; font-size: 0.72rem; font-weight: 700;
    padding: 0.3em 0.6em; border-radius: 6px;
}
</style>

<!-- Hero -->
<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-person-check me-2"></i>Jadikan Alumni</h4>
            <p>Pilih siswa aktif yang telah lulus untuk dipindahkan ke Data Alumni</p>
        </div>
        <a href="<?= base_url('/pages/alumni/index.php') ?>" class="btn btn-outline-light btn-sm" style="border-radius:10px;">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<!-- Filter -->
<div class="card page-search mb-3">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
            <div style="flex:1; min-width:200px;">
                <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Pilih Kelas</label>
                <select name="kelas" class="form-select">
                    <option value="">-- Semua Kelas --</option>
                    <?php while ($r = $rombels->fetch_assoc()): ?>
                        <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i> Filter</button>
        </form>
    </div>
</div>

<!-- Form Bulk Action -->
<form method="POST" id="bulkForm">
    <?php csrf_field() ?>
    <input type="hidden" name="action" value="bulk_lulus">

    <div class="card table-card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center" style="background:linear-gradient(180deg,#f8fafc,#f1f5f9); font-weight:700; font-size:0.8rem;">
            <span><i class="bi bi-people-fill me-1" style="color:#7c3aed;"></i> Siswa Aktif (<?= $result->num_rows ?> siswa)</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleAll(this)">
                    <i class="bi bi-check-all me-1"></i> Pilih Semua
                </button>
                <button type="submit" class="btn btn-sm btn-warning" onclick="return confirm('Yakin menjadikan siswa terpilih sebagai alumni?')">
                    <i class="bi bi-mortarboard me-1"></i> Jadikan Alumni
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:4%;"><input type="checkbox" id="checkAll" onchange="toggleAll(this)"></th>
                        <th style="width:4%;">No</th>
                        <th style="width:10%;">NIS</th>
                        <th style="width:10%;">NISN</th>
                        <th style="width:28%;">Nama Lengkap</th>
                        <th style="width:8%;">JK</th>
                        <th style="width:18%;">Kelas</th>
                        <th style="width:18%;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; while ($s = $result->fetch_assoc()): ?>
                    <tr>
                        <td class="text-center"><input type="checkbox" name="siswa_ids[]" value="<?= $s['id'] ?>" class="siswa-check"></td>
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
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Jadikan <?= e($s['nama_lengkap']) ?> sebagai alumni?')">
                                <?php csrf_field() ?>
                                <input type="hidden" name="action" value="bulk_lulus">
                                <input type="hidden" name="siswa_ids[]" value="<?= $s['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-warning" title="Jadikan Alumni">
                                    <i class="bi bi-mortarboard"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($result->num_rows == 0): ?>
                    <tr>
                        <td colspan="8" class="text-center" style="padding:2rem; color:#9ca3af;">
                            <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:0.5rem;"></i>
                            Tidak ada siswa aktif
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>

<script>
function toggleAll(source) {
    const checkboxes = document.querySelectorAll('.siswa-check');
    checkboxes.forEach(cb => cb.checked = source.checked);
    document.getElementById('checkAll').checked = source.checked;
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
