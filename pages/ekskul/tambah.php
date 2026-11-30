<?php
$page_title = 'Tambah Ekskul Pilihan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal.');
}
$is_admin = (function_exists('get_user_role') && get_user_role() === 'admin');
$bootstrap_msg = '';
$ensure_err = '';

// Action terpisah: instalasi skema (admin) tanpa merusak form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install_schema') {
    check_csrf();
    if (!$is_admin) {
        set_flash('danger', 'Instalasi skema hanya untuk admin.');
        redirect(base_url('/pages/ekskul/tambah.php'));
    }
    eskkul_force_ensure($conn);
    if (!eskkul_ready($conn)) {
        $bootstrap_msg = eskkul_install_via_root($conn);
        unset($_SESSION['eks_install_last_try'], $_SESSION['eks_install_last_ok'], $_SESSION['eks_install_last_msg']);
        $_SESSION['eks_install_last_try'] = time();
        $_SESSION['eks_install_last_ok'] = eskkul_ready($conn);
        $_SESSION['eks_install_last_msg'] = $bootstrap_msg;
    }
    if (eskkul_ready($conn)) {
        set_flash('success', $bootstrap_msg !== '' ? $bootstrap_msg : 'Skema ekskul berhasil diinstal.');
        unset($_SESSION['eks_install_last_try'], $_SESSION['eks_install_last_ok'], $_SESSION['eks_install_last_msg']);
        redirect(base_url('/pages/ekskul/tambah.php'));
    }
    set_flash('danger', $bootstrap_msg !== '' ? $bootstrap_msg : 'Instalasi skema gagal.');
    redirect(base_url('/pages/ekskul/tambah.php'));
}

$bootstrap_msg = eskkul_bootstrap_schema($conn);
$ensure_err = eskkul_force_ensure($conn);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'install_schema') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama'] ?? ''), 0, 100);
    $hari = eskkul_normalize_hari($_POST['hari'] ?? 'Sabtu');
    $jam_mulai = trim($_POST['jam_mulai'] ?? '');
    $jam_selesai = trim($_POST['jam_selesai'] ?? '');
    $pembina = mb_substr(trim($_POST['pembina'] ?? ''), 0, 100);
    $is_aktif = isset($_POST['is_aktif']) ? 1 : 0;

    if ($nama === '') {
        $error = 'Nama ekskul wajib diisi.';
    } else {
        if (!eskkul_ready($conn)) {
            // Pastikan tabel (CREATE via user app bila memungkinkan) — tanpa brute root
            eskkul_force_ensure($conn);
        }
        $check = $conn->prepare("SELECT id FROM ekskul WHERE nama = ? LIMIT 1");
        $dup = false;
        $prepErr = '';
        if ($check) {
            $check->bind_param('s', $nama);
            $check->execute();
            $res = $check->get_result();
            $dup = $res ? ($res->num_rows > 0) : false;
            $check->close();
        } else {
            $prepErr = $conn->error ?: 'prepare SELECT ekskul gagal';
        }
        if ($dup) {
            $error = 'Nama ekskul sudah ada. Silakan gunakan nama lain atau edit ekskul tersebut.';
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO ekskul (nama, hari, jam_mulai, jam_selesai, pembina, is_aktif)
                 VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''), ?)"
            );
            // Root install tidak lagi otomatis di sini — gunakan POST install_schema
            // atau halaman Install Skema (password dari env).
            $jam_mulai = $jam_mulai !== '' ? $jam_mulai : null;
            $jam_selesai = $jam_selesai !== '' ? $jam_selesai : null;
            $pembina = $pembina !== '' ? $pembina : null;
            if ($stmt) {
                $stmt->bind_param('sssssi', $nama, $hari, $jam_mulai, $jam_selesai, $pembina, $is_aktif);
                if ($stmt->execute()) {
                    $insertId = (int)$stmt->insert_id;
                    $stmt->close();
                    set_flash('success', 'Ekskul "' . $nama . '" berhasil ditambahkan. Silakan generate kalender.');
                    redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $insertId));
                }
                $error = 'Gagal menyimpan ekskul ke database. Detail: ' . ($stmt->error ?: $conn->error ?: 'execute gagal');
                $stmt->close();
            } else {
                $detail = $prepErr ?: ($conn->error ?: 'prepare INSERT ekskul gagal');
                $ensure = eskkul_force_ensure($conn);
                $error = 'Gagal menyiapkan query database (tabel ekskul).';
                if ($ensure !== '') $error .= ' Ensure: ' . $ensure;
                if ($detail !== '') $error .= ' MySQL: ' . $detail;
                $error .= ' Login admin lalu klik "Instal Skema" di halaman ini, atau impor database/ekskul_pilihan.sql.';
            }
        }
    }
}

$val_nama = $_POST['nama'] ?? '';
$val_hari = $_POST['hari'] ?? 'Sabtu';
$val_mulai = $_POST['jam_mulai'] ?? '';
$val_selesai = $_POST['jam_selesai'] ?? '';
$val_pembina = $_POST['pembina'] ?? '';
$val_aktif = isset($_POST['is_aktif']) ? 1 : 1; // default checked

$sampel = ['Panahan', 'Basket', 'Futsal', 'Tahfidz', 'Sepak Bola', 'Badminton', 'Seni Islami', 'Prakarya', 'English Club'];
$ta_aktif = eskkul_safe_assoc($conn, "SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
if (!is_array($ta_aktif)) $ta_aktif = null;
$eks_row = eskkul_row($conn, "SELECT COUNT(*) AS c FROM ekskul");
$eks_count = (int)($eks_row['c'] ?? 0);
$db_name = defined('DB_NAME') ? DB_NAME : '';
$table_ok = eskkul_ready($conn);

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
.eks-hero h4 { margin: 0; font-weight: 700; letter-spacing: 0.02em; }
.eks-hero .eks-sub { opacity: 0.9; font-size: 0.82rem; margin-top: 0.25rem; }
.eks-hero .eks-steps { display: flex; flex-wrap: wrap; gap: 0.45rem; margin-top: 0.9rem; }
.eks-step {
    background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22);
    color: #fff; font-size: 0.7rem; font-weight: 600;
    padding: 0.28rem 0.65rem; border-radius: 999px;
}
.eks-step strong { margin-right: 0.25rem; opacity: 0.85; }

.eks-section-title {
    display: flex; align-items: center; gap: 0.45rem;
    font-size: 0.78rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.06em; color: #047857; margin: 0 0 0.85rem;
}
.eks-section-title .bar {
    width: 4px; height: 14px; border-radius: 2px;
    background: linear-gradient(180deg, #10b981, #059669);
}

.eks-field .form-label {
    font-size: 0.78rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem;
}
.eks-field .form-control,
.eks-field .form-select {
    border-radius: 10px; border-color: #e2e8f0; font-size: 0.9rem;
    padding: 0.55rem 0.75rem; transition: border-color .15s, box-shadow .15s;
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
.eks-input-wrap .form-control { padding-left: 2.2rem; }
.eks-hint { font-size: 0.72rem; color: #64748b; margin-top: 0.3rem; }

.eks-chip {
    display: inline-flex; align-items: center; gap: 0.3rem;
    background: #f0fdf4; color: #047857; border: 1px solid #bbf7d0;
    font-size: 0.72rem; font-weight: 600; padding: 0.3rem 0.65rem;
    border-radius: 999px; cursor: pointer; transition: all .15s ease;
    margin: 0 0.25rem 0.35rem 0;
}
.eks-chip:hover { background: #dcfce7; border-color: #86efac; transform: translateY(-1px); }

.eks-preview {
    background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1px dashed #cbd5e1; border-radius: 14px; padding: 1.1rem 1.15rem;
    height: 100%;
}
.eks-preview .pv-icon {
    width: 48px; height: 48px; border-radius: 12px;
    background: linear-gradient(135deg, #10b981, #059669);
    color: #fff; display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem; box-shadow: 0 6px 16px rgba(5,150,105,0.25);
}
.eks-preview .pv-name {
    font-size: 1.15rem; font-weight: 700; color: #0f172a; margin: 0.65rem 0 0.15rem;
    word-break: break-word; min-height: 1.4em;
}
.eks-preview .pv-meta { font-size: 0.8rem; color: #475569; line-height: 1.55; }
.eks-preview .pv-badge {
    display: inline-flex; align-items: center; gap: 0.25rem;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;
    padding: 0.25rem 0.55rem; font-size: 0.72rem; font-weight: 600; color: #334155;
    margin-top: 0.55rem;
}
.eks-preview .pv-empty { color: #94a3b8; font-style: italic; }

.eks-actif-box {
    border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 0.75rem 0.9rem;
    background: #fff; cursor: pointer; transition: all .15s ease;
}
.eks-actif-box:hover { border-color: #86efac; }
.eks-actif-box.on { border-color: #10b981; background: #f0fdf4; }
.eks-actif-box .form-check-input:checked { background-color: #059669; border-color: #059669; }

.btn-eks-save {
    background: linear-gradient(135deg, #10b981, #059669);
    border: none; color: #fff; font-weight: 600;
    border-radius: 10px; padding: 0.55rem 1.3rem;
    box-shadow: 0 6px 16px rgba(5,150,105,0.28);
    transition: transform .15s, box-shadow .15s;
}
.btn-eks-save:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(5,150,105,0.35); color: #fff; }
.btn-eks-back {
    border-radius: 10px; border: 1.5px solid #e2e8f0; color: #475569;
    background: #fff; font-weight: 600; padding: 0.55rem 1.1rem;
}
.btn-eks-back:hover { background: #f8fafc; color: #0f172a; }

@media (max-width: 767.98px) {
    .eks-hero { padding: 1.1rem; }
    .eks-preview { margin-top: 0.5rem; }
}
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/ekskul/index.php') ?>">Ekskul Pilihan</a></li>
        <li class="breadcrumb-item active">Tambah</li>
    </ol>
</nav>

<div class="eks-hero">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h4><i class="bi bi-trophy-fill me-2"></i>Tambah Ekskul Pilihan</h4>
            <div class="eks-sub">Kalender Latihan · Libur · Cadangan per ekskul (seperti contoh Panahan)</div>
            <div class="eks-steps">
                <span class="eks-step"><strong>1</strong> Isi data ekskul</span>
                <span class="eks-step"><strong>2</strong> Generate kalender</span>
                <span class="eks-step"><strong>3</strong> Update status tiap tanggal</span>
            </div>
        </div>
        <div class="text-end">
            <div style="font-size:0.7rem;opacity:0.85;text-transform:uppercase;letter-spacing:0.08em;">Total ekskul</div>
            <div style="font-size:1.6rem;font-weight:700;line-height:1.1;"><?= $eks_count ?></div>
            <?php if ($ta_aktif): ?>
                <div style="font-size:0.72rem;opacity:0.9;">TA <?= e($ta_aktif['nama']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($flash = get_flash()): ?>
    <div class="alert alert-<?= e($flash['type']) ?> d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-info-circle-fill"></i>
        <div><?= e($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($bootstrap_msg !== '' && !$table_ok): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-tools"></i>
        <div><strong>Instalasi skema:</strong> <?= e($bootstrap_msg) ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>
<?php if (!$table_ok): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle"></i>
        <div>
            Tabel <strong>ekskul</strong> belum ada di database <strong><?= e($db_name) ?></strong>.
            User aplikasi <code>erapor_user</code> <strong>tidak punya hak CREATE</strong> (by design) —
            skema harus diinstal admin.
            <?php if ($is_admin): ?>
                <div class="mt-2">
                    <form method="POST" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="install_schema">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="bi bi-rocket-takeoff me-1"></i> Instal Skema Sekarang (Admin)
                        </button>
                    </form>
                    <a href="<?= base_url('/pages/ekskul/install.php') ?>" class="btn btn-outline-success btn-sm ms-1">
                        <i class="bi bi-database-add me-1"></i> Halaman Install Detail
                    </a>
                </div>
            <?php else: ?>
                <div class="mt-2 small">
                    Login sebagai <strong>admin</strong> lalu buka halaman ini / klik tombol instalasi.
                </div>
            <?php endif; ?>
            <div class="mt-2">
                <strong>Cara install alternatif:</strong>
                <ol class="mb-2 mt-1">
                    <li>Terminal: <code>php D:\htdocs\siswa\tools\install_ekskul_schema.php</code></li>
                    <li>phpMyAdmin → database <code><?= e($db_name) ?></code> → Import →
                        <code>database/ekskul_pilihan.sql</code>, lalu beri hak
                        SELECT/INSERT/UPDATE/DELETE ke <code>erapor_user</code> di tabel
                        <code>ekskul</code> &amp; <code>ekskul_jadwal</code></li>
                </ol>
            </div>
            <?php if ($ensure_err !== ''): ?>
                <div class="mt-1 small">Detail: <?= e($ensure_err) ?></div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <!-- Form -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <form method="POST" id="formEkskul">
                    <?= csrf_field() ?>

                    <div class="eks-section-title"><span class="bar"></span> Identitas Ekskul</div>

                    <div class="eks-field mb-3">
                        <label class="form-label" for="nama">Nama Ekskul <span class="text-danger">*</span></label>
                        <div class="eks-input-wrap">
                            <i class="bi bi-trophy"></i>
                            <input type="text" name="nama" id="nama" class="form-control" required maxlength="100"
                                   placeholder="Contoh: Panahan" value="<?= e($val_nama) ?>"
                                   data-fn="eksPreviewSync" data-arg-this="1" autocomplete="off">
                        </div>
                        <div class="eks-hint">Nama unik — tampil di kalender & daftar ekskul.</div>
                        <div class="mt-2" id="chipSampel">
                            <span class="text-muted" style="font-size:0.72rem;">Contoh cepat:</span><br>
                            <?php foreach ($sampel as $s): ?>
                                <button type="button" class="eks-chip" data-fn="eksFillNama" data-arg1="<?= e($s) ?>">
                                    <i class="bi bi-plus-lg" style="font-size:0.65rem;"></i><?= e($s) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="eks-section-title mt-4"><span class="bar"></span> Jadwal Latihan</div>

                    <div class="row g-3">
                        <div class="col-md-4 eks-field">
                            <label class="form-label" for="hari">Hari <span class="text-danger">*</span></label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-calendar-week"></i>
                                <select name="hari" id="hari" class="form-select" required
                                        data-fn="eksPreviewSync" data-arg-this="1">
                                    <?php foreach (eskkul_hari_list() as $h): ?>
                                        <option value="<?= e($h) ?>" <?= ($val_hari === $h) ? 'selected' : '' ?>><?= e($h) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="eks-hint">Tanggal kalender mengikuti hari ini.</div>
                        </div>
                        <div class="col-md-4 eks-field">
                            <label class="form-label" for="jam_mulai">Jam Mulai</label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-clock"></i>
                                <input type="time" name="jam_mulai" id="jam_mulai" class="form-control"
                                       value="<?= e($val_mulai) ?>" data-fn="eksPreviewSync" data-arg-this="1">
                            </div>
                        </div>
                        <div class="col-md-4 eks-field">
                            <label class="form-label" for="jam_selesai">Jam Selesai</label>
                            <div class="eks-input-wrap">
                                <i class="bi bi-clock-history"></i>
                                <input type="time" name="jam_selesai" id="jam_selesai" class="form-control"
                                       value="<?= e($val_selesai) ?>" data-fn="eksPreviewSync" data-arg-this="1">
                            </div>
                        </div>
                    </div>

                    <div class="eks-section-title mt-4"><span class="bar"></span> Pembina &amp; Status</div>

                    <div class="eks-field mb-3">
                        <label class="form-label" for="pembina">Pembina / Pelatih</label>
                        <div class="eks-input-wrap">
                            <i class="bi bi-person-badge"></i>
                            <input type="text" name="pembina" id="pembina" class="form-control" maxlength="100"
                                   placeholder="Contoh: Ustadz Ahmad" value="<?= e($val_pembina) ?>"
                                   data-fn="eksPreviewSync" data-arg-this="1" autocomplete="off">
                        </div>
                    </div>

                    <div class="eks-field mb-4">
                        <label class="form-label d-block">Status Ekskul</label>
                        <label class="eks-actif-box on d-flex align-items-center gap-2 w-100" id="aktifBox">
                            <input type="checkbox" name="is_aktif" id="is_aktif" class="form-check-input mt-0" value="1" checked
                                   data-fn="eksToggleAktif" data-arg-this="1">
                            <span>
                                <strong style="font-size:0.88rem;">Aktif</strong>
                                <span class="eks-hint d-block mb-0">Tampil di daftar & siap generate kalender</span>
                            </span>
                        </label>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= base_url('/pages/ekskul/index.php') ?>" class="btn btn-eks-back">
                            <i class="bi bi-arrow-left me-1"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-eks-save">
                            <i class="bi bi-check2-circle me-1"></i> Simpan &amp; Buka Kalender
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Preview -->
    <div class="col-lg-5">
        <div class="eks-preview">
            <div class="d-flex align-items-start gap-3">
                <div class="pv-icon"><i class="bi bi-trophy"></i></div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:0.68rem;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#64748b;">
                        Preview Kalender
                    </div>
                    <div class="pv-name" id="pvNama"><?= $val_nama !== '' ? e($val_nama) : '<span class="pv-empty">Nama ekskul…</span>' ?></div>
                    <div class="pv-meta" id="pvMeta">
                        <?php
                        $jamTxt = '';
                        if ($val_mulai !== '' && $val_selesai !== '') {
                            $jamTxt = e($val_mulai) . '–' . e($val_selesai);
                        } elseif ($val_mulai !== '') {
                            $jamTxt = 'mulai ' . e($val_mulai);
                        }
                        ?>
                        <div><i class="bi bi-calendar-week me-1"></i>Setiap <strong><?= e($val_hari) ?></strong></div>
                        <?php if ($jamTxt): ?>
                            <div><i class="bi bi-clock me-1"></i><?= $jamTxt ?></div>
                        <?php else: ?>
                            <div class="pv-empty"><i class="bi bi-clock me-1"></i>Jam belum diisi</div>
                        <?php endif; ?>
                        <div><i class="bi bi-person-badge me-1"></i><span id="pvPembina"><?= $val_pembina !== '' ? e($val_pembina) : '<span class="pv-empty">Pembina belum diisi</span>' ?></span></div>
                    </div>
                    <div class="pv-badge" id="pvStatus">
                        <i class="bi bi-check-circle-fill" style="color:#059669;"></i> Aktif
                    </div>
                    <?php if ($ta_aktif): ?>
                        <div class="pv-badge" style="margin-left:0.35rem;">
                            <i class="bi bi-calendar3"></i> <?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester'] ?: 'Ganjil') ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <hr style="border-color:#e2e8f0;opacity:0.8;" class="my-3">

            <div style="font-size:0.72rem;font-weight:700;color:#475569;margin-bottom:0.45rem;">
                <i class="bi bi-info-circle me-1"></i> Setelah disimpan
            </div>
            <ol style="font-size:0.78rem;color:#475569;padding-left:1.1rem;margin:0;line-height:1.7;">
                <li>Buka <strong>Kalender</strong> untuk ekskul ini</li>
                <li>Pilih semester (Ganjil / Genap)</li>
                <li>Klik <strong>Generate Kalender</strong></li>
                <li>Update tiap tanggal: Latihan / Libur / Cadangan</li>
            </ol>
        </div>
    </div>
</div>

<script>
function eksPreviewSync(el) {
    if (!el) return;
    var id = el.id;
    var namaEl = document.getElementById('pvNama');
    var pembinaEl = document.getElementById('pvPembina');
    if (id === 'nama' && namaEl) {
        var v = (el.value || '').trim();
        namaEl.innerHTML = v ? eksEsc(v) : '<span class="pv-empty">Nama ekskul…</span>';
    }
    if (id === 'pembina' && pembinaEl) {
        var p = (el.value || '').trim();
        pembinaEl.innerHTML = p ? eksEsc(p) : '<span class="pv-empty">Pembina belum diisi</span>';
    }
    if (id === 'hari' || id === 'jam_mulai' || id === 'jam_selesai') {
        var hari = document.getElementById('hari');
        var jm = document.getElementById('jam_mulai');
        var js = document.getElementById('jam_selesai');
        var meta = document.getElementById('pvMeta');
        if (!meta || !hari) return;
        var jamTxt = '';
        if (jm && js && jm.value && js.value) jamTxt = eksEsc(jm.value) + '–' + eksEsc(js.value);
        else if (jm && jm.value) jamTxt = 'mulai ' + eksEsc(jm.value);
        meta.innerHTML =
            '<div><i class="bi bi-calendar-week me-1"></i>Setiap <strong>' + eksEsc(hari.value) + '</strong></div>' +
            (jamTxt
                ? '<div><i class="bi bi-clock me-1"></i>' + jamTxt + '</div>'
                : '<div class="pv-empty"><i class="bi bi-clock me-1"></i>Jam belum diisi</div>') +
            '<div><i class="bi bi-person-badge me-1"></i><span id="pvPembina">' +
            (document.getElementById('pembina') && document.getElementById('pembina').value
                ? eksEsc(document.getElementById('pembina').value)
                : '<span class="pv-empty">Pembina belum diisi</span>') +
            '</span></div>';
    }
}
function eksFillNama(nama) {
    var el = document.getElementById('nama');
    if (!el) return;
    el.value = nama || '';
    el.focus();
    eksPreviewSync(el);
}
function eksToggleAktif(cb) {
    var box = document.getElementById('aktifBox');
    var st = document.getElementById('pvStatus');
    if (box) box.classList.toggle('on', !!(cb && cb.checked));
    if (st) {
        if (cb && cb.checked) {
            st.innerHTML = '<i class="bi bi-check-circle-fill" style="color:#059669;"></i> Aktif';
        } else {
            st.innerHTML = '<i class="bi bi-pause-circle-fill" style="color:#94a3b8;"></i> Nonaktif';
        }
    }
}
function eksEsc(s) {
    return String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
