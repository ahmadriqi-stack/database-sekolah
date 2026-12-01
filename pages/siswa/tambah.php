<?php
$page_title = 'Tambah Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Ambil data rombel
$error = '';
$rombel_preselect = intval($_GET['rombel_id'] ?? 0);

// Privilege: admin boleh semua; wali kelas hanya rombel yang diwalikan
$is_admin = (get_user_role() === 'admin');
if ($is_admin) {
    $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $my_guru_id = intval(get_current_guru_id() ?: 0);
    $rombels = $conn->prepare("SELECT id, nama_kelas FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $rombels->bind_param("i", $my_guru_id);
    $rombels->execute();
    $rombels = $rombels->get_result();
}

// Proses form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nis = trim($_POST['nis'] ?? '');
    $nisn = trim($_POST['nisn'] ?? '');
    $nama = trim($_POST['nama_lengkap'] ?? '');
    $jk = $_POST['jenis_kelamin'] ?? '';
    $tempat_lahir = trim($_POST['tempat_lahir'] ?? '');
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $agama = $_POST['agama'] ?? 'Islam';
    $status_keluarga = trim($_POST['status_keluarga'] ?? '');
    $anak_ke = ($_POST['anak_ke'] ?? '') !== '' ? max(1, min(99, (int)$_POST['anak_ke'])) : null;
    $sekolah_asal = trim($_POST['sekolah_asal'] ?? '');
    $tanggal_diterima = trim($_POST['tanggal_diterima'] ?? '');
    $diterima_kelas = trim($_POST['diterima_kelas'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $alamat_ortu = trim($_POST['alamat_ortu'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $nama_ortu = trim($_POST['nama_ortu'] ?? '');
    $nama_ayah = trim($_POST['nama_ayah'] ?? '');
    $nama_ibu = trim($_POST['nama_ibu'] ?? '');
    $pekerjaan_ayah = trim($_POST['pekerjaan_ayah'] ?? '');
    $pekerjaan_ibu = trim($_POST['pekerjaan_ibu'] ?? '');
    $no_hp_ortu = trim($_POST['no_hp_ortu'] ?? '');
    $rombel_id = intval($_POST['rombel_id'] ?? 0) ?: null;
    $status = $_POST['status'] ?? 'aktif';

    // Validasi input
    $nis = mb_substr(preg_replace('/[^0-9a-zA-Z]/', '', $nis), 0, 30);
    $nisn = mb_substr(preg_replace('/[^0-9]/', '', $nisn), 0, 30);
    $nama = mb_substr($nama, 0, 100);
    $tempat_lahir = mb_substr($tempat_lahir, 0, 50);
    $status_keluarga = mb_substr($status_keluarga, 0, 30);
    $sekolah_asal = mb_substr($sekolah_asal, 0, 150);
    $diterima_kelas = mb_substr($diterima_kelas, 0, 30);
    $alamat = mb_substr($alamat, 0, 255);
    $alamat_ortu = mb_substr($alamat_ortu, 0, 500);
    $no_hp = mb_substr(preg_replace('/[^0-9+\\-\\s]/', '', $no_hp), 0, 20);
    $nama_ortu = mb_substr($nama_ortu, 0, 100);
    $nama_ayah = mb_substr($nama_ayah, 0, 100);
    $nama_ibu = mb_substr($nama_ibu, 0, 100);
    $pekerjaan_ayah = mb_substr($pekerjaan_ayah, 0, 100);
    $pekerjaan_ibu = mb_substr($pekerjaan_ibu, 0, 100);
    $no_hp_ortu = mb_substr(preg_replace('/[^0-9+\\-\\s]/', '', $no_hp_ortu), 0, 20);

    if (empty($nama) || empty($jk)) {
        $error = 'Nama lengkap dan jenis kelamin harus diisi!';
    } elseif (!$is_admin && !is_wali_kelas($conn, $rombel_id)) {
        $error = 'Akses ditolak — Anda bukan wali kelas rombel ini.';
    } else {
        $stmt = $conn->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, status_keluarga, anak_ke, sekolah_asal, tanggal_diterima, diterima_kelas, alamat, alamat_ortu, no_hp, nama_ortu, nama_ayah, nama_ibu, pekerjaan_ayah, pekerjaan_ibu, no_hp_ortu, rombel_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssssisssssssssssssi", $nis, $nisn, $nama, $jk, $tempat_lahir, $tanggal_lahir, $agama, $status_keluarga, $anak_ke, $sekolah_asal, $tanggal_diterima, $diterima_kelas, $alamat, $alamat_ortu, $no_hp, $nama_ortu, $nama_ayah, $nama_ibu, $pekerjaan_ayah, $pekerjaan_ibu, $no_hp_ortu, $rombel_id, $status);

        if ($stmt->execute()) {
            wa_notify('TAMBAH_SISWA', "Siswa '$nama' ditambahkan ke rombel $rombel_id");
            set_flash('success', 'Data siswa berhasil ditambahkan!');
            redirect(base_url('/pages/siswa/index.php'));
        } else {
            error_log("Gagal menyimpan data siswa: " . $conn->error);
            $error = 'Gagal menyimpan data. Silakan coba lagi.';
        }
        $stmt->close();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Tambah Siswa</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-person-plus me-2"></i>Tambah Siswa</h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="row g-3">
                <!-- Data Diri -->
                <div class="col-12">
                    <h6 class="fw-bold text-primary"><i class="bi bi-person me-1"></i> Data Diri</h6>
                    <hr>
                </div>

                <div class="col-md-3">
                    <label class="form-label">NIS</label>
                    <input type="text" name="nis" class="form-control" maxlength="30" value="<?= e($_POST['nis'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">NISN</label>
                    <input type="text" name="nisn" class="form-control" maxlength="30" value="<?= e($_POST['nisn'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="nama_lengkap" class="form-control" maxlength="100" required value="<?= e($_POST['nama_lengkap'] ?? '') ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                    <select name="jenis_kelamin" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <option value="L" <?= ($_POST['jenis_kelamin'] ?? '') == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                        <option value="P" <?= ($_POST['jenis_kelamin'] ?? '') == 'P' ? 'selected' : '' ?>>Perempuan</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tempat Lahir</label>
                    <input type="text" name="tempat_lahir" class="form-control" maxlength="50" value="<?= e($_POST['tempat_lahir'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Lahir</label>
                    <input type="date" name="tanggal_lahir" class="form-control" value="<?= e($_POST['tanggal_lahir'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Agama</label>
                    <select name="agama" class="form-select">
                        <option value="Islam" <?= ($_POST['agama'] ?? 'Islam') == 'Islam' ? 'selected' : '' ?>>Islam</option>
                        <option value="Kristen" <?= ($_POST['agama'] ?? '') == 'Kristen' ? 'selected' : '' ?>>Kristen</option>
                        <option value="Katolik" <?= ($_POST['agama'] ?? '') == 'Katolik' ? 'selected' : '' ?>>Katolik</option>
                        <option value="Hindu" <?= ($_POST['agama'] ?? '') == 'Hindu' ? 'selected' : '' ?>>Hindu</option>
                        <option value="Buddha" <?= ($_POST['agama'] ?? '') == 'Buddha' ? 'selected' : '' ?>>Buddha</option>
                        <option value="Konghucu" <?= ($_POST['agama'] ?? '') == 'Konghucu' ? 'selected' : '' ?>>Konghucu</option>
                    </select>
                </div>

                <!-- Biodata Rapor -->
                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-journal-text me-1"></i> Biodata Rapor</h6>
                    <hr>
                </div>
                <div class="col-md-4"><label class="form-label">Status dalam Keluarga</label><input type="text" name="status_keluarga" class="form-control" maxlength="30" value="<?= e($_POST['status_keluarga'] ?? '') ?>" placeholder="Anak Kandung"></div>
                <div class="col-md-2"><label class="form-label">Anak ke-</label><input type="number" min="1" max="99" name="anak_ke" class="form-control" value="<?= e($_POST['anak_ke'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label">Sekolah Asal</label><input type="text" name="sekolah_asal" class="form-control" maxlength="150" value="<?= e($_POST['sekolah_asal'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Diterima di Kelas</label><input type="text" name="diterima_kelas" class="form-control" maxlength="30" value="<?= e($_POST['diterima_kelas'] ?? '') ?>" placeholder="VII (Tujuh)"></div>
                <div class="col-md-4"><label class="form-label">Tanggal Diterima</label><input type="date" name="tanggal_diterima" class="form-control" value="<?= e($_POST['tanggal_diterima'] ?? '') ?>"></div>

                <!-- Alamat & Kontak -->
                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-geo-alt me-1"></i> Alamat & Kontak</h6>
                    <hr>
                </div>

                <div class="col-12">
                    <label class="form-label">Alamat</label>
                    <textarea name="alamat" class="form-control" rows="2"><?= e($_POST['alamat'] ?? '') ?></textarea>
                </div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Siswa</label>
                    <input type="text" name="no_hp" class="form-control" maxlength="20" value="<?= e($_POST['no_hp'] ?? '') ?>">
                </div>
                <div class="col-12"><label class="form-label">Alamat Orang Tua</label><textarea name="alamat_ortu" class="form-control" rows="2"><?= e($_POST['alamat_ortu'] ?? '') ?></textarea></div>
                <div class="col-md-4"><label class="form-label">Nama Orang Tua (lama)</label><input type="text" name="nama_ortu" class="form-control" maxlength="100" value="<?= e($_POST['nama_ortu'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Nama Ayah</label><input type="text" name="nama_ayah" class="form-control" maxlength="100" value="<?= e($_POST['nama_ayah'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Nama Ibu</label><input type="text" name="nama_ibu" class="form-control" maxlength="100" value="<?= e($_POST['nama_ibu'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Pekerjaan Ayah</label><input type="text" name="pekerjaan_ayah" class="form-control" maxlength="100" value="<?= e($_POST['pekerjaan_ayah'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Pekerjaan Ibu</label><input type="text" name="pekerjaan_ibu" class="form-control" maxlength="100" value="<?= e($_POST['pekerjaan_ibu'] ?? '') ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Orang Tua</label>
                    <input type="text" name="no_hp_ortu" class="form-control" maxlength="20" value="<?= e($_POST['no_hp_ortu'] ?? '') ?>">
                </div>

                <!-- Kelas & Status -->
                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-grid me-1"></i> Kelas & Status</h6>
                    <hr>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Rombel / Kelas</label>
                    <select name="rombel_id" class="form-select">
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>" <?= ($_POST['rombel_id'] ?? '') == $r['id'] ? 'selected' : '' ?>>
                                <?= e($r['nama_kelas']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="aktif" <?= ($_POST['status'] ?? 'aktif') == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="lulus" <?= ($_POST['status'] ?? '') == 'lulus' ? 'selected' : '' ?>>Lulus</option>
                        <option value="keluar" <?= ($_POST['status'] ?? '') == 'keluar' ? 'selected' : '' ?>>Keluar</option>
                    </select>
                </div>

                <!-- Buttons -->
                <div class="col-12 mt-4">
                    <hr>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary">
                            <i class="bi bi-arrow-left me-1"></i> Kembali
                        </a>
                        <div class="d-flex gap-2 align-items-center">
                            <kbd style="font-size:0.65rem; padding:2px 6px; border-radius:4px; background:#f1f5f9; border:1px solid #e2e8f0; color:#64748b;">Ctrl+S</kbd>
                            <button type="button" class="btn btn-primary" id="btnSave" onclick="saveSiswa(false)">
                                <i class="bi bi-check-circle me-1"></i> Simpan
                            </button>
                            <button type="button" class="btn btn-success" id="btnSaveAgain" onclick="saveSiswa(true)">
                                <i class="bi bi-plus-circle me-1"></i> Simpan & Tambah Lagi
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
const CSRF_TOKEN_SISWA = '<?= generate_csrf() ?>';
const API_SISWA = '<?= base_url("/api/tambah_siswa.php") ?>';

async function saveSiswa(addAnother) {
    const btn = addAnother ? document.getElementById('btnSaveAgain') : document.getElementById('btnSave');
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Menyimpan...';
    btn.style.cursor = 'wait';

    // Collect form data
    const form = document.querySelector('form');
    const formData = new FormData(form);
    const data = {};
    formData.forEach((val, key) => { data[key] = val; });

    try {
        const resp = await fetch(API_SISWA, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN_SISWA
            },
            body: JSON.stringify(data)
        });

        const result = await resp.json();

        if (result.success) {
            showToast('✓ ' + result.message, 'success', 3000);

            if (addAnother) {
                // Reset form, keep rombel & status
                const rombel = form.querySelector('select[name="rombel_id"]').value;
                const status = form.querySelector('select[name="status"]').value;
                form.reset();
                form.querySelector('select[name="rombel_id"]').value = rombel;
                form.querySelector('select[name="status"]').value = status;
                // Focus ke NIS untuk input cepat
                form.querySelector('input[name="nis"]').focus();
            } else {
                // Redirect ke list
                window.location.href = '<?= base_url("/pages/siswa/index.php") ?>';
            }
        } else {
            showToast('✗ ' + (result.error || 'Gagal menyimpan'), 'danger', 4000);
        }
    } catch (err) {
        showToast('✗ Kesalahan jaringan: ' + err.message, 'danger', 4000);
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        btn.style.cursor = 'pointer';
    }
}

// Ctrl+S shortcut
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        saveSiswa(false);
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
