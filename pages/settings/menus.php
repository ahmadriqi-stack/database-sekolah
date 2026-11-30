<?php
$page_title = 'Manajemen Menu';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$message = '';
$error = '';

// Validasi link menu — hanya path internal (#, /pages/..., /index.php)
function is_valid_menu_link($link) {
    if ($link === '#' || $link === '') return true;
    return (bool)preg_match('#^/(pages/|index\.php)#', $link) && strpos($link, '..') === false;
}

// Proses simpan urutan & status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    check_csrf();
    $action = $_POST['action'];

    if ($action === 'update') {
        $ids = $_POST['menu_id'] ?? [];
        $names = $_POST['nama_menu'] ?? [];
        $icons = $_POST['icon'] ?? [];
        $links = $_POST['link'] ?? [];
        $parents = $_POST['parent_id'] ?? [];
        $orders = $_POST['urutan'] ?? [];
        $actives = $_POST['is_active'] ?? [];
        $headers = $_POST['is_header'] ?? [];

        $updated = 0;
        $stmt_upd = $conn->prepare("UPDATE menus SET nama_menu=?, icon=?, link=?, parent_id=?, urutan=?, is_active=?, is_header=? WHERE id=?");
        for ($i = 0; $i < count($ids); $i++) {
            $id = intval($ids[$i]);
            $name = mb_substr($names[$i] ?? '', 0, 100);
            $icon = mb_substr($icons[$i] ?? '', 0, 50);
            $link = mb_substr($links[$i] ?? '', 0, 255);
            if (!is_valid_menu_link($link)) {
                $error = 'Link menu harus path internal (contoh: /pages/siswa/index.php atau #)';
                break;
            }
            $parent = $parents[$i] === '' ? null : intval($parents[$i]);
            $order = intval($orders[$i]);
            $active = isset($actives[$i]) ? 1 : 0;
            $header = isset($headers[$i]) ? 1 : 0;

            $stmt_upd->bind_param("sssiiiii", $name, $icon, $link, $parent, $order, $active, $header, $id);
            $stmt_upd->execute();
            $updated++;
        }
        $stmt_upd->close();
        $message = "Berhasil update $updated menu!";
    }

    if ($action === 'add') {
        $name = mb_substr(trim($_POST['nama_menu'] ?? ''), 0, 100);
        $icon = mb_substr(trim($_POST['icon'] ?? 'bi-circle'), 0, 50);
        $link = mb_substr(trim($_POST['link'] ?? '#'), 0, 255);
        $parent = empty($_POST['parent_id']) ? null : intval($_POST['parent_id']);
        $order = intval($_POST['urutan'] ?? 0);
        $header = isset($_POST['is_header']) ? 1 : 0;

        if (!is_valid_menu_link($link)) {
            $error = 'Link menu harus path internal (contoh: /pages/siswa/index.php atau #)';
        } elseif (empty($name)) {
            $error = 'Nama menu wajib diisi!';
        } else {
            $stmt_add = $conn->prepare("INSERT INTO menus (parent_id, nama_menu, icon, link, urutan, is_header, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
            $stmt_add->bind_param("isssii", $parent, $name, $icon, $link, $order, $header);
            $stmt_add->execute();
            $stmt_add->close();
            $message = "Menu berhasil ditambahkan!";
        }
    }

    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        // Hapus juga sub-menu
        $del_stmt = $conn->prepare("DELETE FROM menus WHERE id=? OR parent_id=?");
        $del_stmt->bind_param("ii", $id, $id);
        $del_stmt->execute();
        $del_stmt->close();
        $message = "Menu berhasil dihapus!";
    }

    if ($action === 'toggle') {
        $id = intval($_POST['id'] ?? 0);
        $tog_stmt = $conn->prepare("UPDATE menus SET is_active = NOT is_active WHERE id=?");
        $tog_stmt->bind_param("i", $id);
        $tog_stmt->execute();
        $tog_stmt->close();
        $message = "Status menu diubah!";
    }
}

// Ambil semua menu
$menus = $conn->query("SELECT * FROM menus ORDER BY urutan ASC, id ASC");
$allMenus = [];
while ($m = $menus->fetch_assoc()) {
    $allMenus[] = $m;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/settings/sekolah.php') ?>">Pengaturan</a></li>
        <li class="breadcrumb-item active">Manajemen Menu</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-menu-button-wide-fill me-2"></i>Manajemen Menu Navigasi</h4>
    <p class="text-muted mb-0">Kelola menu sidebar. Ubah nama, ikon, link, urutan, dan status tampil/sembunyi.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-1"></i> <?= e($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Tambah Menu Baru -->
<div class="card mb-4">
    <div class="card-header fw-bold">
        <i class="bi bi-plus-circle me-2"></i>Tambah Menu Baru
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small">Nama Menu <span class="text-danger">*</span></label>
                    <input type="text" name="nama_menu" class="form-control" placeholder="Contoh: Absensi" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Ikon Bootstrap</label>
                    <input type="text" name="icon" class="form-control" placeholder="bi-calendar-check" value="bi-circle">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Link</label>
                    <input type="text" name="link" class="form-control" placeholder="/pages/absensi/index.php" value="#">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Parent Menu</label>
                    <select name="parent_id" class="form-select">
                        <option value="">-- Root (Utama) --</option>
                        <?php foreach ($allMenus as $m): ?>
                            <?php if ($m['is_header'] == 1 || $m['parent_id'] == null): ?>
                                <option value="<?= $m['id'] ?>"><?= e($m['nama_menu']) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small">Urutan</label>
                    <input type="number" name="urutan" class="form-control" value="0">
                </div>
                <div class="col-md-1">
                    <label class="form-label small">&nbsp;</label>
                    <div class="form-check">
                        <input type="checkbox" name="is_header" class="form-check-input" id="add_header">
                        <label class="form-check-label small" for="add_header">Judul</label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100 mt-1">
                        <i class="bi bi-plus"></i> Tambah
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Daftar Menu -->
<div class="card">
    <div class="card-header fw-bold">
        <i class="bi bi-list-ul me-2"></i>Daftar Menu (Drag untuk urutkan)
    </div>
    <div class="card-body p-0">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="50">#</th>
                            <th width="30">ID</th>
                            <th>Nama Menu</th>
                            <th width="180">Ikon</th>
                            <th width="220">Link</th>
                            <th width="150">Parent</th>
                            <th width="70">Urutan</th>
                            <th width="60">Header</th>
                            <th width="60">Aktif</th>
                            <th width="80">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($allMenus as $m): ?>
                        <tr style="<?= $m['is_header'] ? 'background:#f8f9fa; font-weight:600;' : '' ?> <?= $m['is_active'] == 0 ? 'opacity:0.5;' : '' ?>">
                            <td><?= $no++ ?></td>
                            <td><code><?= $m['id'] ?></code></td>
                            <td>
                                <input type="hidden" name="menu_id[]" value="<?= $m['id'] ?>">
                                <input type="text" name="nama_menu[]" class="form-control form-control-sm"
                                       value="<?= e($m['nama_menu']) ?>" style="min-width:150px;">
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text"><i class="bi <?= e($m['icon']) ?>"></i></span>
                                    <input type="text" name="icon[]" class="form-control" value="<?= e($m['icon']) ?>">
                                </div>
                            </td>
                            <td>
                                <input type="text" name="link[]" class="form-control form-control-sm"
                                       value="<?= e($m['link']) ?>">
                            </td>
                            <td>
                                <select name="parent_id[]" class="form-select form-select-sm">
                                    <option value="">-- Root --</option>
                                    <?php foreach ($allMenus as $pm): ?>
                                        <?php if ($pm['id'] != $m['id'] && ($pm['is_header'] == 1 || $pm['parent_id'] == null)): ?>
                                            <option value="<?= $pm['id'] ?>" <?= $m['parent_id'] == $pm['id'] ? 'selected' : '' ?>>
                                                <?= e($pm['nama_menu']) ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="number" name="urutan[]" class="form-control form-control-sm"
                                       value="<?= $m['urutan'] ?>" style="width:60px;">
                            </td>
                            <td class="text-center">
                                <input type="checkbox" name="is_header[]" class="form-check-input"
                                       value="1" <?= $m['is_header'] ? 'checked' : '' ?>>
                            </td>
                            <td class="text-center">
                                <input type="checkbox" name="is_active[]" class="form-check-input"
                                       value="1" <?= $m['is_active'] ? 'checked' : '' ?>>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <form method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= $m['id'] ?>">
                                        <button type="submit" class="btn btn-outline-<?= $m['is_active'] ? 'warning' : 'success' ?> btn-sm" title="Toggle Status">
                                            <i class="bi bi-<?= $m['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Hapus menu ini dan semua sub-menu?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $m['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-circle me-1"></i> Simpan Semua Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Info -->
<div class="mt-4 p-3 rounded" style="background: #eff6ff; border: 1px solid #bfdbfe;">
    <p class="mb-2 small fw-semibold" style="color: #1e40af;">
        <i class="bi bi-info-circle me-1"></i> Panduan Ikon Bootstrap:
    </p>
    <div class="small" style="color: #1e40af;">
        <code>bi-people-fill</code> · <code>bi-person-badge-fill</code> · <code>bi-book-half</code> ·
        <code>bi-grid-3x3-gap-fill</code> · <code>bi-pencil-square</code> · <code>bi-file-earmark-pdf-fill</code> ·
        <code>bi-gear-fill</code> · <code>bi-calendar-check</code> · <code>bi-upc-scan</code> ·
        <code>bi-box-arrow-left</code> · <code>bi-menu-button-wide-fill</code> · <code>bi-speedometer2</code>
    </div>
    <p class="small mt-2 mb-0" style="color: #1e40af;">
        Lihat semua ikon di: <a href="https://icons.getbootstrap.com/" target="_blank">icons.getbootstrap.com</a>
    </p>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
