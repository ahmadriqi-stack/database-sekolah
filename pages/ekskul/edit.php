<?php
$page_title = 'Edit Ekskul Pilihan';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal.');
}
eskkul_bootstrap_schema($conn);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$e = null;
if ($id > 0) {
    $stmt = $conn->prepare("SELECT * FROM ekskul WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $e = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}
if (!$e || !is_array($e)) {
    set_flash('danger', 'Ekskul tidak ditemukan.');
    redirect(base_url('/pages/ekskul/index.php'));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? $id);
    $nama = mb_substr(trim($_POST['nama'] ?? ''), 0, 100);
    $hari = eskkul_normalize_hari($_POST['hari'] ?? 'Sabtu');
    $jam_mulai = trim($_POST['jam_mulai'] ?? '');
    $jam_selesai = trim($_POST['jam_selesai'] ?? '');
    $pembina = mb_substr(trim($_POST['pembina'] ?? ''), 0, 100);
    $is_aktif = isset($_POST['is_aktif']) ? 1 : 0;

    if ($nama === '') {
        $error = 'Nama ekskul wajib diisi.';
    } else {
        $check = $conn->prepare("SELECT id FROM ekskul WHERE nama = ? AND id <> ? LIMIT 1");
        $dup = false;
        if ($check) {
            $check->bind_param('si', $nama, $id);
            $check->execute();
            $res = $check->get_result();
            $dup = $res ? ($res->num_rows > 0) : false;
            $check->close();
        }
        if ($dup) {
            $error = 'Nama ekskul sudah dipakai ekskul lain.';
        } else {
            $jam_mulai = $jam_mulai !== '' ? $jam_mulai : null;
            $jam_selesai = $jam_selesai !== '' ? $jam_selesai : null;
            $pembina = $pembina !== '' ? $pembina : null;
            $stmt = $conn->prepare(
                "UPDATE ekskul SET nama=?, hari=?, jam_mulai=?, jam_selesai=?, pembina=?, is_aktif=? WHERE id=?"
            );
            if ($stmt) {
                $stmt->bind_param('ssssiii', $nama, $hari, $jam_mulai, $jam_selesai, $pembina, $is_aktif, $id);
                if ($stmt->execute()) {
                    set_flash('success', 'Ekskul "' . $nama . '" berhasil diperbarui.');
                    redirect(base_url('/pages/ekskul/index.php'));
                }
                $error = 'Gagal memperbarui ekskul.';
                $stmt->close();
            } else {
                $error = 'Gagal menyiapkan query database.';
            }
        }
    }
    $e = array_merge($e, [
        'nama' => $nama,
        'hari' => $hari,
        'jam_mulai' => $jam_mulai,
        'jam_selesai' => $jam_selesai,
        'pembina' => $pembina,
        'is_aktif' => $is_aktif,
    ]);
}

$val_nama = $e['nama'] ?? '';
$val_hari = $e['hari'] ?? 'Sabtu';
$val_mulai = ($e['jam_mulai'] ?? '') !== '' ? substr($e['jam_mulai'], 0, 5) : '';
$val_selesai = ($e['jam_selesai'] ?? '') !== '' ? substr($e['jam_selesai'], 0, 5) : '';
$val_pembina = $e['pembina'] ?? '';
$val_aktif = (int)($e['is_aktif'] ?? 1) === 1;

$ta_aktif = eskkul_safe_assoc($conn, "SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
if (!is_array($ta_aktif)) $ta_aktif = null;
$jml_row = eskkul_row($conn, "SELECT COUNT(*) AS c FROM ekskul_jadwal WHERE ekskul_id=" . (int)$e['id']);
$jml = (int)($jml_row['c'] ?? 0);
$jml_latihan_row = eskkul_row($conn, "SELECT COUNT(*) AS c FROM ekskul_jadwal WHERE ekskul_id=" . (int)$e['id'] . " AND status='latihan'");
$jml_latihan = (int)($jml_latihan_row['c'] ?? 0);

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
}
.eks-hero h4 { margin: 0; font-weight: 700; }
.eks-hero .eks-sub { opacity: 0.9; font-size: 0.82rem; margin-top: 0.25rem; }

.eks-section-title {
    display: flex; align-items: center; gap: 0.45rem;
    font-size: 0.78rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.06em; color: #047857; margin: 0 0 0.85rem;
}
.eks-section-title .bar {
    width: 4px; height: 14px; border-radius: 2px;
    background: linear-gradient(180deg, #10b981, #059669);
}
.eks-field .form-label { font-size: 0.78rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem; }
.eks-field .form-control,
.eks-field .form-select {
    border-radius: 10px; border-color: #e2e8f0; font-size: 0.9rem;
    padding: 0.55rem 0.75rem;
}
.eks-field .form-control:focus,
.eks-field .form-select:focus {
    border-color: #10b981; box-shadow: 0 0 0 0.2rem rgba(16, 185, 129, 0.15);
}
.eks-input-wrap { position: relative; }
.eks-input-wrap .bi {
    position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: 0.95rem; pointer-events: none;
}
.eks-input-wrap .form-control,
.eks-input-wrap .form-select { padding-left: 2.2rem; }
.eks-hint { font-size: 0.72rem; color: #64748b; margin-top: 0.3rem; }
.eks-actif-box {
    border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 0.75rem 0.9rem;
    background: #fff; cursor: pointer; transition: all .15s ease;
}
.eks-actif-box:hover { border-color: #86efac; }
.eks-actif-box.on { border-color: #10b981; background: #f0fdf4; }
.eks-actif-box .form-check-input:checked { background-color: #059669; border-color: #059669; }
.eks-preview {
    background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1px dashed #cbd5e1; border-radius: 14px; padding: 1.1rem 1.15rem; height: 100%;
}
.eks-preview .pv-icon {
    width: 48px; height: 48px; border-radius: 12px;
    background: linear-gradient(135deg, #10b981, #059669);
    color: #fff; display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem;
}
.eks-preview .pv-name {
    font-size: 1.15rem; font-weight: 700; color: #0f172a; margin: 0.65rem 0 0.15rem;
}
.eks-preview .pv-meta { font-size: 0.8rem; color: #475569; line-height: 1.55; }
.eks-preview .pv-badge {
    display: inline-flex; align-items: center; gap: 0.25rem;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;
    padding: 0.25rem 0.55rem; font-size: 0.72rem; font-weight: 600; color: #334155;
    margin-top: 0.55rem;
}
.btn-eks-save {
    background: linear-gradient(135deg, #10b981, #059669);
    border: none; color: #fff; font-weight: 600; border-radius: 10px;
    padding: 0.55rem 1.3rem; box-shadow: 0 6px 16px rgba(5,150,105,0.28);
}
.btn-eks-save:hover { color: #fff; transform: translateY(-1px); }
.btn-eks-back {
    border-radius: 10px; border: 1.5px solid #e2e8f0; color: #475569;
    background: #fff; font-weight: 600; padding: 0.55rem 1.1rem;
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/ekskul/index.php') ?>">Ekskul Pilihan</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
</nav>

<div class="eks-hero">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h4><i class="bi bi-pencil-square me-2"></i>Edit Ekskul</h4>
            <div class="eks-sub"><?= e($val_nama) ?> · <?= e($val_hari) ?><?= $jml ? ' · ' . $jml . ' tanggal kalender (' . $jml_latihan . ' latihan)' : '' ?></div>
        </div>
        <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)$e['id']) ?>" class="btn btn-light btn-sm">
            <i class="bi bi-calendar3 me-1"></i> Buka Kalender
        </a>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">

                    <div class="eks-section-title"><span class="bar"></span> Identitas Ekskul</div>
                    <div class="eks-field mb-3">
                        <label class="form-label">Nama Ekskul <span class="text-danger">*</span></label>
                        <div class="eks-input-wrap">
                            <i class="bi bi-trophy"></i>
                            <input type="text" name="nama" class="form-control" required maxlength="100"
                                   value="<?= e($val_nama) ?>" data-fn="eksPreviewSync" data-arg-this="1">
                        </div>
                    </div>

                    <div class="eks-section-title mt-4"><span class="bar"></span> Jadwal Latihan</div>
                    <div class="row g-3">
                        <div class="col-md-4 eks-field">
                            <label class="form-label">Hari <span class="text-danger">*</span></label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-calendar-week"></i>
                                <select name="hari" class="form-select" required data-fn="eksPreviewSync" data-arg-this="1">
                                    <?php foreach (eskkul_hari_list() as $h): ?>
                                        <option value="<?= e($h) ?>" <?= ($val_hari === $h) ? 'selected' : '' ?>><?= e($h) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4 eks-field">
                            <label class="form-label">Jam Mulai</label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-clock"></i>
                                <input type="time" name="jam_mulai" class="form-control" value="<?= e($val_mulai) ?>"
                                       data-fn="eksPreviewSync" data-arg-this="1">
                            </div>
                        </div>
                        <div class="col-md-4 eks-field">
                            <label class="form-label">Jam Selesai</label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-clock-history"></i>
                                <input type="time" name="jam_selesai" class="form-control" value="<?= e($val_selesai) ?>"
                                       data-fn="eksPreviewSync" data-arg-this="1">
                            </div>
                        </div>
                    </div>

                    <div class="eks-section-title mt-4"><span class="bar"></span> Pembina &amp; Status</div>
                    <div class="eks-field mb-3">
                        <label class="form-label">Pembina / Pelatih</label>
                        <div class="eks-input-wrap">
                            <i class="bi bi-person-badge"></i>
                            <input type="text" name="pembina" class="form-control" maxlength="100"
                                   value="<?= e($val_pembina) ?>" data-fn="eksPreviewSync" data-arg-this="1">
                        </div>
                    </div>
                    <div class="eks-field mb-4">
                        <label class="eks-actif-box <?= $val_aktif ? 'on' : '' ?> d-flex align-items-center gap-2 w-100" id="aktifBox">
                            <input type="checkbox" name="is_aktif" id="is_aktif" class="form-check-input mt-0" value="1"
                                   <?= $val_aktif ? 'checked' : '' ?> data-fn="eksToggleAktif" data-arg-this="1">
                            <span>
                                <strong style="font-size:0.88rem;">Aktif</strong>
                                <span class="eks-hint d-block mb-0">Ekskul tampil di daftar & bisa generate kalender</span>
                            </span>
                        </label>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= base_url('/pages/ekskul/index.php') ?>" class="btn btn-eks-back">
                            <i class="bi bi-arrow-left me-1"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-eks-save">
                            <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="eks-preview">
            <div class="d-flex align-items-start gap-3">
                <div class="pv-icon"><i class="bi bi-trophy"></i></div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:0.68rem;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#64748b;">
                        Preview
                    </div>
                    <div class="pv-name" id="pvNama"><?= e($val_nama) ?></div>
                    <div class="pv-meta" id="pvMeta">
                        <div><i class="bi bi-calendar-week me-1"></i>Setiap <strong><?= e($val_hari) ?></strong></div>
                        <?php if ($val_mulai && $val_selesai): ?>
                            <div><i class="bi bi-clock me-1"></i><?= e($val_mulai) ?>–<?= e($val_selesai) ?></div>
                        <?php else: ?>
                            <div><i class="bi bi-clock me-1"></i><span style="color:#94a3b8;font-style:italic;">Jam belum diisi</span></div>
                        <?php endif; ?>
                        <div><i class="bi bi-person-badge me-1"></i><span id="pvPembina"><?= $val_pembina !== '' ? e($val_pembina) : '<span style="color:#94a3b8;font-style:italic;">Pembina belum diisi</span>' ?></span></div>
                    </div>
                    <div class="pv-badge" id="pvStatus">
                        <?php if ($val_aktif): ?>
                            <i class="bi bi-check-circle-fill" style="color:#059669;"></i> Aktif
                        <?php else: ?>
                            <i class="bi bi-pause-circle-fill" style="color:#94a3b8;"></i> Nonaktif
                        <?php endif; ?>
                    </div>
                    <?php if ($ta_aktif): ?>
                        <div class="pv-badge" style="margin-left:0.35rem;">
                            <i class="bi bi-calendar3"></i> <?= e($ta_aktif['nama']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function eksEsc(s) {
    if (s === null || s === undefined) return '';
    return String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
function eksPreviewSync(el) {
    if (!el) return;
    var id = el.id || el.getAttribute('name');
    var namaEl = document.getElementById('pvNama');
    var pembinaEl = document.getElementById('pvPembina');
    if (el.name === 'nama' && namaEl) {
        var v = (el.value || '').trim();
        namaEl.textContent = v || '—';
    }
    if (el.name === 'pembina' && pembinaEl) {
        var p = (el.value || '').trim();
        pembinaEl.textContent = p || 'Pembina belum diisi';
        if (!p) pembinaEl.style.cssText = 'color:#94a3b8;font-style:italic;';
        else pembinaEl.style.cssText = '';
    }
    if (el.name === 'hari' || el.name === 'jam_mulai' || el.name === 'jam_selesai') {
        var f = el.form;
        if (!f) return;
        var meta = document.getElementById('pvMeta');
        if (!meta) return;
        var hari = f.hari ? f.hari.value : '';
        var jm = f.jam_mulai ? f.jam_mulai.value : '';
        var js = f.jam_selesai ? f.jam_selesai.value : '';
        var jamTxt = '';
        if (jm && js) jamTxt = jm + '–' + js;
        else if (jm) jamTxt = 'mulai ' + jm;
        meta.innerHTML =
            '<div><i class="bi bi-calendar-week me-1"></i>Setiap <strong>' + eksEsc(hari) + '</strong></div>' +
            (jamTxt
                ? '<div><i class="bi bi-clock me-1"></i>' + jamTxt + '</div>'
                : '<div><i class="bi bi-clock me-1"></i><span style="color:#94a3b8;font-style:italic;">Jam belum diisi</span></div>') +
            '<div><i class="bi bi-person-badge me-1"></i><span id="pvPembina">' +
            (f.pembina && f.pembina.value ? eksEsc(f.pembina.value) : '<span style="color:#94a3b8;font-style:italic;">Pembina belum diisi</span>') +
            '</span></div>';
    }
}
function eksToggleAktif(cb) {
    var box = document.getElementById('aktifBox');
    var st = document.getElementById('pvStatus');
    if (box) box.classList.toggle('on', !!(cb && cb.checked));
    if (st) {
        st.innerHTML = (cb && cb.checked)
            ? '<i class="bi bi-check-circle-fill" style="color:#059669;"></i> Aktif'
            : '<i class="bi bi-pause-circle-fill" style="color:#94a3b8;"></i> Nonaktif';
    }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
