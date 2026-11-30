<?php
$page_title = 'Atur Urutan Mata Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Proses pergeseran urutan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $id = intval($_POST['id'] ?? 0);

    if ($id && in_array($action, ['up', 'down', 'first', 'last', 'set_pos'])) {
        // Get current urutan — prepared statement
        $stmt_cur = $conn->prepare("SELECT id, urutan, jenis FROM jabatan WHERE id = ?");
        $stmt_cur->bind_param("i", $id);
        $stmt_cur->execute();
        $cur = $stmt_cur->get_result()->fetch_assoc();
        $stmt_cur->close();

        if ($cur) {
            $jenis = $cur['jenis'];

            if ($action === 'up') {
                // Find item above with same jenis — prepared statement
                $stmt_above = $conn->prepare("SELECT id, urutan FROM jabatan WHERE jenis = ? AND urutan < ? ORDER BY urutan DESC LIMIT 1");
                $stmt_above->bind_param("si", $jenis, $cur['urutan']);
                $stmt_above->execute();
                $above = $stmt_above->get_result()->fetch_assoc();
                $stmt_above->close();

                if ($above) {
                    // Swap using prepared statements
                    $stmt_swap1 = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_swap1->bind_param("ii", $above['urutan'], $id);
                    $stmt_swap1->execute();
                    $stmt_swap1->close();

                    $stmt_swap2 = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_swap2->bind_param("ii", $cur['urutan'], $above['id']);
                    $stmt_swap2->execute();
                    $stmt_swap2->close();
                }
            } elseif ($action === 'down') {
                // Find item below with same jenis — prepared statement
                $stmt_below = $conn->prepare("SELECT id, urutan FROM jabatan WHERE jenis = ? AND urutan > ? ORDER BY urutan ASC LIMIT 1");
                $stmt_below->bind_param("si", $jenis, $cur['urutan']);
                $stmt_below->execute();
                $below = $stmt_below->get_result()->fetch_assoc();
                $stmt_below->close();

                if ($below) {
                    $stmt_swap1 = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_swap1->bind_param("ii", $below['urutan'], $id);
                    $stmt_swap1->execute();
                    $stmt_swap1->close();

                    $stmt_swap2 = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_swap2->bind_param("ii", $cur['urutan'], $below['id']);
                    $stmt_swap2->execute();
                    $stmt_swap2->close();
                }
            } elseif ($action === 'first') {
                // Move to first in same jenis — prepared statement
                $stmt_min = $conn->prepare("SELECT MIN(urutan) as mn FROM jabatan WHERE jenis = ?");
                $stmt_min->bind_param("s", $jenis);
                $stmt_min->execute();
                $min = $stmt_min->get_result()->fetch_assoc()['mn'];
                $stmt_min->close();

                if ($min !== null && $min < $cur['urutan']) {
                    $stmt_shift = $conn->prepare("UPDATE jabatan SET urutan = urutan + 1 WHERE jenis = ? AND urutan >= ? AND urutan < ?");
                    $stmt_shift->bind_param("sii", $jenis, $min, $cur['urutan']);
                    $stmt_shift->execute();
                    $stmt_shift->close();

                    $stmt_set = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_set->bind_param("ii", $min, $id);
                    $stmt_set->execute();
                    $stmt_set->close();
                }
            } elseif ($action === 'last') {
                // Move to last in same jenis — prepared statement
                $stmt_max = $conn->prepare("SELECT MAX(urutan) as mx FROM jabatan WHERE jenis = ?");
                $stmt_max->bind_param("s", $jenis);
                $stmt_max->execute();
                $max = $stmt_max->get_result()->fetch_assoc()['mx'];
                $stmt_max->close();

                if ($max !== null && $max > $cur['urutan']) {
                    $stmt_shift = $conn->prepare("UPDATE jabatan SET urutan = urutan - 1 WHERE jenis = ? AND urutan > ? AND urutan <= ?");
                    $stmt_shift->bind_param("sii", $jenis, $cur['urutan'], $max);
                    $stmt_shift->execute();
                    $stmt_shift->close();

                    $stmt_set = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_set->bind_param("ii", $max, $id);
                    $stmt_set->execute();
                    $stmt_set->close();
                }
            } elseif ($action === 'set_pos') {
                // Direct position set (drag-and-drop)
                $newPos = intval($_POST['new_pos'] ?? 0);
                if ($newPos > 0 && $newPos !== $cur['urutan']) {
                    if ($newPos < $cur['urutan']) {
                        // Moving up: shift items between new and current down
                        $stmt_shift = $conn->prepare("UPDATE jabatan SET urutan = urutan + 1 WHERE jenis = ? AND urutan >= ? AND urutan < ?");
                        $stmt_shift->bind_param("sii", $jenis, $newPos, $cur['urutan']);
                        $stmt_shift->execute();
                        $stmt_shift->close();
                    } else {
                        // Moving down: shift items between current and new up
                        $stmt_shift = $conn->prepare("UPDATE jabatan SET urutan = urutan - 1 WHERE jenis = ? AND urutan > ? AND urutan <= ?");
                        $stmt_shift->bind_param("sii", $jenis, $cur['urutan'], $newPos);
                        $stmt_shift->execute();
                        $stmt_shift->close();
                    }
                    $stmt_set = $conn->prepare("UPDATE jabatan SET urutan = ? WHERE id = ?");
                    $stmt_set->bind_param("ii", $newPos, $id);
                    $stmt_set->execute();
                    $stmt_set->close();
                }
            }
        }
        set_flash('success', 'Urutan mata pelajaran berhasil diperbarui!');
        redirect(base_url('/pages/psts/atur_urutan.php'));
    }
}

// Get all subjects sorted by urutan
$all_mapel = $conn->query("SELECT * FROM jabatan ORDER BY urutan ASC, kode ASC")->fetch_all(MYSQLI_ASSOC);

// Separate by jenis
$bidang_studi = array_filter($all_mapel, fn($m) => $m['jenis'] === 'bidang_studi');
$mulok = array_filter($all_mapel, fn($m) => $m['jenis'] === 'mulok');

require_once __DIR__ . '/../../includes/header.php';
$csrf = csrf_token();
?>

<style>
.page-hero {
    background: linear-gradient(135deg, #7c3aed 0%, #a855f7 40%, #c084fc 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(124,58,237,0.35);
}
.page-hero::before { content:''; position:absolute; top:-60px; right:-40px; width:200px; height:200px; background:radial-gradient(circle,rgba(255,255,255,0.15) 0%,transparent 70%); border-radius:50%; }
.page-hero h4 { font-size:1.2rem; font-weight:700; margin-bottom:0.2rem; position:relative; z-index:1; }
.page-hero p { font-size:0.8rem; opacity:0.85; margin-bottom:0; position:relative; z-index:1; }
.page-hero .hero-actions { position:relative; z-index:1; }
.page-hero .hero-actions .btn { border-radius:10px; font-size:0.75rem; font-weight:500; padding:0.45rem 1rem; border:1.5px solid rgba(255,255,255,0.4); transition:all 0.3s ease; }
.page-hero .hero-actions .btn:hover { background:#fff; color:#7c3aed; border-color:#fff; transform:translateY(-2px); }

.urutan-section { margin-bottom:1.5rem; }
.urutan-section h6 { font-size:0.85rem; font-weight:700; color:#64748b; margin-bottom:0.8rem; text-transform:uppercase; letter-spacing:0.5px; }

.urutan-list { list-style:none; padding:0; margin:0; }
.urutan-item {
    display:flex; align-items:center; gap:0.8rem; padding:0.7rem 1rem;
    background:#fff; border:1.5px solid #f1f5f9; border-radius:12px;
    margin-bottom:0.5rem; transition:all 0.15s ease;
    box-shadow:0 1px 4px rgba(0,0,0,0.03); cursor:grab;
    position:relative;
}
.urutan-item:hover { border-color:#e9d5ff; box-shadow:0 2px 8px rgba(124,58,237,0.1); }
.urutan-item.dragging { opacity:0.4; border-color:#7c3aed; background:#faf5ff; cursor:grabbing; }
.urutan-item.drag-over { border-color:#7c3aed; border-style:dashed; background:#f5f3ff; }
.drag-handle {
    width:24px; height:24px; display:flex; align-items:center; justify-content:center;
    color:#c4b5fd; font-size:0.9rem; cursor:grab; flex-shrink:0; user-select:none;
}
.drag-handle:active { cursor:grabbing; color:#7c3aed; }
.urutan-num {
    width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center;
    font-size:0.82rem; font-weight:800; color:#fff; flex-shrink:0;
}
.urutan-num.bidang { background:linear-gradient(135deg,#7c3aed,#a855f7); }
.urutan-num.mulok { background:linear-gradient(135deg,#f59e0b,#fbbf24); }
.urutan-info { flex:1; }
.urutan-info .name { font-size:0.85rem; font-weight:700; color:#1e293b; }
.urutan-info .meta { font-size:0.7rem; color:#94a3b8; }
.urutan-pos {
    width:52px; text-align:center; padding:0.3rem 0.4rem; font-size:0.78rem; font-weight:700;
    border:1.5px solid #e2e8f0; border-radius:8px; background:#f8fafc;
    transition:all 0.2s ease; color:#475569;
}
.urutan-pos:focus { border-color:#7c3aed; box-shadow:0 0 0 3px rgba(124,58,237,0.15); outline:none; background:#fff; }
.urutan-actions { display:flex; gap:0.3rem; align-items:center; }
.urutan-actions form { display:inline; }
.urutan-actions button, .urutan-actions .btn-pos {
    width:30px; height:30px; padding:0; display:inline-flex; align-items:center; justify-content:center;
    border-radius:6px; font-size:0.75rem; border:1.5px solid #e2e8f0; background:#fff;
    color:#64748b; cursor:pointer; transition:all 0.2s ease;
}
.urutan-actions button:hover, .urutan-actions .btn-pos:hover { border-color:#7c3aed; color:#7c3aed; background:#faf5ff; transform:scale(1.1); }
.urutan-actions button:disabled { opacity:0.3; cursor:not-allowed; transform:none; }
.btn-pos { font-size:0.68rem !important; width:auto !important; padding:0 0.5rem !important; font-weight:600; }
.btn-pos.btn-apply { color:#16a34a; border-color:#bbf7d0; }
.btn-pos.btn-apply:hover { background:#dcfce7; border-color:#16a34a; }
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/psts/index.php') ?>">PSTS</a></li>
        <li class="breadcrumb-item active">Atur Urutan</li>
    </ol>
</nav>

<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-sort-numeric-down me-2"></i>Atur Urutan Mata Pelajaran</h4>
            <p>Geser urutan tampilan mata pelajaran. <strong>Drag & drop</strong> atau ketik nomor posisi lalu klik <strong>✓</strong>.</p>
        </div>
        <div class="hero-actions d-flex gap-2">
            <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>
</div>

<!-- BIDANG STUDI -->
<div class="urutan-section">
    <h6><i class="bi bi-journal-bookmark me-1"></i> Bidang Studi <small style="font-weight:400; text-transform:none; letter-spacing:0; color:#94a3b8;">(<?= count($bidang_studi) ?> mata pelajaran)</small></h6>
    <div class="urutan-list" id="list-bidang" data-jenis="bidang_studi">
    <?php $no = 1; foreach ($bidang_studi as $m): ?>
        <div class="urutan-item" draggable="true" data-id="<?= $m['id'] ?>" data-pos="<?= $m['urutan'] ?>">
            <div class="drag-handle" title="Drag untuk geser"><i class="bi bi-grip-vertical"></i></div>
            <div class="urutan-num bidang"><?= $m['urutan'] ?></div>
            <div class="urutan-info">
                <div class="name"><?= e($m['nama_jabatan']) ?></div>
                <div class="meta">Kode: <?= e($m['kode']) ?> · Kelas: <?= $m['tingkat'] == 0 ? 'Semua' : ($m['tingkat'] == 89 ? 'Kelas 8 & 9' : 'Kelas '.$m['tingkat']) ?></div>
            </div>
            <input type="number" class="urutan-pos" min="1" max="<?= count($bidang_studi) ?>" value="<?= $m['urutan'] ?>" title="Masukkan nomor posisi">
            <button class="btn-pos btn-apply" title="Terapkan posisi" onclick="setPos(this)"><i class="bi bi-check-lg"></i></button>
            <div class="urutan-actions">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="first">
                    <button type="submit" title="Ke paling atas" <?= $m['urutan'] == 1 ? 'disabled' : '' ?>><i class="bi bi-arrow-up-double"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="up">
                    <button type="submit" title="Naik 1" <?= $m['urutan'] == 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-up"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="down">
                    <button type="submit" title="Turun 1"><i class="bi bi-chevron-down"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="last">
                    <button type="submit" title="Ke paling bawah"><i class="bi bi-arrow-down-double"></i></button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (empty($bidang_studi)): ?>
        <div class="text-center text-muted py-3" style="font-size:0.85rem;">
            <i class="bi bi-inbox d-block mb-1" style="font-size:1.5rem; opacity:0.3;"></i>Belum ada mata pelajaran bidang studi
        </div>
    <?php endif; ?>
    </div>
</div>

<!-- MUATAN LOKAL -->
<?php if (!empty($mulok)): ?>
<div class="urutan-section">
    <h6><i class="bi bi-star me-1"></i> Muatan Lokal <small style="font-weight:400; text-transform:none; letter-spacing:0; color:#94a3b8;">(<?= count($mulok) ?> mata pelajaran)</small></h6>
    <div class="urutan-list" id="list-mulok" data-jenis="mulok">
    <?php $no = 1; foreach ($mulok as $m): ?>
        <div class="urutan-item" draggable="true" data-id="<?= $m['id'] ?>" data-pos="<?= $m['urutan'] ?>">
            <div class="drag-handle" title="Drag untuk geser"><i class="bi bi-grip-vertical"></i></div>
            <div class="urutan-num mulok"><?= $m['urutan'] ?></div>
            <div class="urutan-info">
                <div class="name"><?= e($m['nama_jabatan']) ?></div>
                <div class="meta">Kode: <?= e($m['kode']) ?> · Kelas: <?= $m['tingkat'] == 0 ? 'Semua' : ($m['tingkat'] == 89 ? 'Kelas 8 & 9' : 'Kelas '.$m['tingkat']) ?></div>
            </div>
            <input type="number" class="urutan-pos" min="1" max="<?= count($mulok) ?>" value="<?= $m['urutan'] ?>" title="Masukkan nomor posisi">
            <button class="btn-pos btn-apply" title="Terapkan posisi" onclick="setPos(this)"><i class="bi bi-check-lg"></i></button>
            <div class="urutan-actions">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="first">
                    <button type="submit" title="Ke paling atas"><i class="bi bi-arrow-up-double"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="up">
                    <button type="submit" title="Naik 1"><i class="bi bi-chevron-up"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="down">
                    <button type="submit" title="Turun 1"><i class="bi bi-chevron-down"></i></button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <input type="hidden" name="action" value="last">
                    <button type="submit" title="Ke paling bawah"><i class="bi bi-arrow-down-double"></i></button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- CSRF token for AJAX -->
<meta name="csrf-token" content="<?= $csrf ?>">

<script>
// ── Drag & Drop ──
document.querySelectorAll('.urutan-list').forEach(list => {
    let draggedItem = null;

    list.addEventListener('dragstart', function(e) {
        draggedItem = e.target.closest('.urutan-item');
        if (!draggedItem) return;
        draggedItem.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', draggedItem.dataset.id);
    });

    list.addEventListener('dragend', function(e) {
        if (draggedItem) draggedItem.classList.remove('dragging');
        list.querySelectorAll('.urutan-item').forEach(item => item.classList.remove('drag-over'));
        draggedItem = null;
    });

    list.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        const target = e.target.closest('.urutan-item');
        if (target && target !== draggedItem) {
            list.querySelectorAll('.urutan-item').forEach(i => i.classList.remove('drag-over'));
            target.classList.add('drag-over');
        }
    });

    list.addEventListener('drop', function(e) {
        e.preventDefault();
        const target = e.target.closest('.urutan-item');
        if (!target || target === draggedItem || !draggedItem) return;

        // Find all items and determine new order
        const items = [...list.querySelectorAll('.urutan-item')];
        const draggedId = parseInt(draggedItem.dataset.id);
        const targetId = parseInt(target.dataset.id);

        // Determine direction
        const draggedIdx = items.indexOf(draggedItem);
        const targetIdx = items.indexOf(target);

        if (draggedIdx < targetIdx) {
            target.after(draggedItem);
        } else {
            target.before(draggedItem);
        }

        // Get new position from DOM order
        const newItems = [...list.querySelectorAll('.urutan-item')];
        const newPos = newItems.indexOf(draggedItem) + 1;

        // Submit via AJAX
        submitNewPos(draggedId, newPos);
    });
});

// ── Direct Position Input ──
function setPos(btn) {
    const item = btn.closest('.urutan-item');
    const id = parseInt(item.dataset.id);
    const newPos = parseInt(item.previousElementSibling.value);
    if (!newPos || newPos < 1) return;
    submitNewPos(id, newPos);
}

// ── Submit Position via AJAX ──
function submitNewPos(id, newPos) {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `csrf_token=${encodeURIComponent(csrf)}&action=set_pos&id=${id}&new_pos=${newPos}`
    }).then(r => r.text()).then(() => {
        window.location.reload();
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
