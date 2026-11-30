<?php
$page_title = 'Input Catatan Wali Kelas';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$siswa_id = intval($_GET['siswa_id'] ?? $_POST['siswa_id'] ?? 0);
$kelas_id = intval($_GET['kelas'] ?? $_POST['kelas'] ?? 0);

if (!$siswa_id || !$kelas_id) redirect(base_url('/pages/rapor/index.php'));

$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
$stmt_s->bind_param("i", $siswa_id);
$stmt_s->execute();
$siswa = $stmt_s->get_result()->fetch_assoc();
$stmt_s->close();
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan!'); redirect(base_url('/pages/rapor/index.php')); }

// Privilege: hanya admin atau wali kelas siswa yang boleh menulis catatan wali
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/rapor/index.php'));
    exit;
}
// Pastikan kelas_id pada form cocok dengan rombel siswa (cegah IDOR)
if (intval($kelas_id) !== intval($siswa['rombel_id'])) {
    set_flash('danger', 'Kelas tidak sesuai dengan siswa tersebut.');
    redirect(base_url('/pages/rapor/index.php'));
    exit;
}

// Ambil atau buat record rapor
$stmt_rc = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=?");
$stmt_rc->bind_param("ii", $siswa_id, $kelas_id);
$stmt_rc->execute();
$rapor = $stmt_rc->get_result()->fetch_assoc();
$stmt_rc->close();
if (!$rapor) {
    $stmt_ins = $conn->prepare("INSERT INTO rapor (siswa_id, rombel_id) VALUES (?, ?)");
    $stmt_ins->bind_param("ii", $siswa_id, $kelas_id);
    $stmt_ins->execute();
    $stmt_ins->close();
    $stmt_rc2 = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=?");
    $stmt_rc2->bind_param("ii", $siswa_id, $kelas_id);
    $stmt_rc2->execute();
    $rapor = $stmt_rc2->get_result()->fetch_assoc();
    $stmt_rc2->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $catatan = mb_substr(trim($_POST['catatan_walas'] ?? ''), 0, 5000);
    $sikap_spiritual = mb_substr(trim($_POST['sikap_spiritual'] ?? ''), 0, 100);
    $sikap_sosial = mb_substr(trim($_POST['sikap_sosial'] ?? ''), 0, 100);
    $dtype_spiritual = mb_substr(trim($_POST['dtype_spiritual'] ?? ''), 0, 5000);
    $dtype_sosial = mb_substr(trim($_POST['dtype_sosial'] ?? ''), 0, 5000);
    $dstk_spiritual = mb_substr(trim($_POST['dstk_spiritual'] ?? ''), 0, 5000);
    $dstk_sosial = mb_substr(trim($_POST['dstk_sosial'] ?? ''), 0, 5000);

    $stmt = $conn->prepare("UPDATE rapor SET catatan_walas=?, sikap_spiritual=?, sikap_sosial=?, dtype_spiritual=?, dtype_sosial=?, dstk_spiritual=?, dstk_sosial=? WHERE id=?");
    $stmt->bind_param("sssssssi", $catatan, $sikap_spiritual, $sikap_sosial, $dtype_spiritual, $dtype_sosial, $dstk_spiritual, $dstk_sosial, $rapor['id']);

    if ($stmt->execute()) {
        set_flash('success', 'Catatan wali kelas berhasil disimpan!');
    } else {
        set_flash('danger', 'Gagal menyimpan!');
    }
    $stmt->close();
    redirect(base_url("/pages/rapor/input_catatan.php?siswa_id=$siswa_id&kelas=$kelas_id"));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/rapor/index.php') ?>">Data Rapor</a></li>
        <li class="breadcrumb-item active">Input Catatan</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-pencil me-2"></i>Catatan Wali Kelas</h4>
    <p class="text-muted mb-0"><?= e($siswa['nama_lengkap']) ?> - <?= e($siswa['nama_kelas']) ?></p>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" id="catatanForm">
            <?= csrf_field() ?>
            <input type="hidden" name="siswa_id" value="<?= $siswa_id ?>">
            <input type="hidden" name="kelas" value="<?= $kelas_id ?>">
            <input type="hidden" id="CSRF_TOKEN" value="<?= generate_csrf() ?>">

            <!-- Generate Semua Button -->
            <div class="alert alert-info d-flex align-items-center justify-content-between mb-3">
                <div><i class="bi bi-info-circle me-1"></i> Klik tombol <strong>Generate</strong> untuk membuat deskripsi otomatis menggunakan AI.</div>
                <button type="button" class="btn btn-sm btn-primary" id="btnGenerateAll" onclick="generateAll()">
                    <i class="bi bi-stars me-1"></i> Generate Semua (AI)
                </button>
            </div>

            <div class="row g-3">
                <div class="col-12">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Sikap Spiritual</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('sikap_spiritual', 'Sikap Spiritual')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i> Generate
                        </button>
                    </div>
                    <textarea name="sikap_spiritual" id="sikap_spiritual" class="form-control mt-1" rows="2" maxlength="100" placeholder="Deskripsi sikap spiritual..."><?= e($rapor['sikap_spiritual'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Sikap Sosial</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('sikap_sosial', 'Sikap Sosial')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i> Generate
                        </button>
                    </div>
                    <textarea name="sikap_sosial" id="sikap_sosial" class="form-control mt-1" rows="2" maxlength="100" placeholder="Deskripsi sikap sosial..."><?= e($rapor['sikap_sosial'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Deskripsi Ketuntasan Spiritual</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('dtype_spiritual', 'Ketuntasan Spiritual')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i>
                        </button>
                    </div>
                    <textarea name="dtype_spiritual" id="dtype_spiritual" class="form-control mt-1" rows="3" maxlength="5000"><?= e($rapor['dtype_spiritual'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Deskripsi Ketuntasan Sosial</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('dtype_sosial', 'Ketuntasan Sosial')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i>
                        </button>
                    </div>
                    <textarea name="dtype_sosial" id="dtype_sosial" class="form-control mt-1" rows="3" maxlength="5000"><?= e($rapor['dtype_sosial'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Deskripsi Sikap Spiritual</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('dstk_spiritual', 'Deskripsi Sikap Spiritual')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i>
                        </button>
                    </div>
                    <textarea name="dstk_spiritual" id="dstk_spiritual" class="form-control mt-1" rows="3" maxlength="5000"><?= e($rapor['dstk_spiritual'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Deskripsi Sikap Sosial</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="generateField('dstk_sosial', 'Deskripsi Sikap Sosial')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i>
                        </button>
                    </div>
                    <textarea name="dstk_sosial" id="dstk_sosial" class="form-control mt-1" rows="3" maxlength="5000"><?= e($rapor['dstk_sosial'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <div class="d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold text-primary mb-0">Catatan Wali Kelas</h6>
                        <button type="button" class="btn btn-sm btn-primary" onclick="generateField('catatan_walas', 'Catatan Wali Kelas')" title="Generate dengan AI">
                            <i class="bi bi-stars me-1"></i> Generate
                        </button>
                    </div>
                    <textarea name="catatan_walas" id="catatan_walas" class="form-control mt-1" rows="4" maxlength="5000" placeholder="Catatan untuk siswa..."><?= e($rapor['catatan_walas'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <hr>
                    <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
const CSRF_TOKEN = document.getElementById('CSRF_TOKEN').value;
const SISWA_ID = <?= $siswa_id ?>;
const KELAS_ID = <?= $kelas_id ?>;

const fieldLabels = {
    'sikap_spiritual': 'Sikap Spiritual',
    'sikap_sosial': 'Sikap Sosial',
    'dtype_spiritual': 'Ketuntasan Spiritual',
    'dtype_sosial': 'Ketuntasan Sosial',
    'dstk_spiritual': 'Deskripsi Sikap Spiritual',
    'dstk_sosial': 'Deskripsi Sikap Sosial',
    'catatan_walas': 'Catatan Wali Kelas'
};

async function generateField(fieldId, fieldLabel) {
    const textarea = document.getElementById(fieldId);
    const origValue = textarea.value;

    // Tambahkan loading state
    textarea.value = '⏳ Sedang generate ' + fieldLabel + '...';
    textarea.disabled = true;

    try {
        const res = await fetch('<?= base_url('/api/ai.php') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({
                action: 'generate_catatan_walas',
                siswa_id: SISWA_ID,
                bersihkan_id: SISWA_ID,
                kelas_id: KELAS_ID,
                target_field: fieldId
            })
        });

        const data = await res.json();
        if (data.success) {
            textarea.value = data.result.trim();
        } else {
            textarea.value = origValue;
            alert('Gagal generate: ' + (data.error || 'Error tidak diketahui'));
        }
    } catch (err) {
        textarea.value = origValue;
        alert('Error: ' + err.message);
    } finally {
        textarea.disabled = false;
    }
}

async function generateAll() {
    const btn = document.getElementById('btnGenerateAll');
    const origText = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generate Semua...';
    btn.disabled = true;

    for (const [fieldId, fieldLabel] of Object.entries(fieldLabels)) {
        await generateField(fieldId, fieldLabel);
    }

    btn.innerHTML = origText;
    btn.disabled = false;
}

// Auto-capitalize first letter
document.querySelectorAll('textarea').forEach(ta => {
    ta.addEventListener('blur', function() {
        let val = this.value.trim();
        if (val && val[0] === val[0].toLowerCase() && val[0] !== val[0].toUpperCase()) {
            this.value = val.charAt(0).toUpperCase() + val.slice(1);
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
