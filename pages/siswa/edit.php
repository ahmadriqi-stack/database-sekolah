<?php
$page_title = 'Ubah Siswa';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
$is_admin = get_user_role() === 'admin';

$id = intval($_GET['id'] ?? 0);
if (!$id) redirect(base_url('/pages/siswa/index.php'));

// Ambil data siswa
$stmt_s = $conn->prepare("SELECT * FROM siswa WHERE id=?");
$stmt_s->bind_param("i", $id);
$stmt_s->execute();
$siswa = $stmt_s->get_result()->fetch_assoc();
$stmt_s->close();
if (!$siswa) {
    set_flash('danger', 'Data siswa tidak ditemukan!');
    redirect(base_url('/pages/siswa/index.php'));
}
if (!$is_admin && !is_wali_kelas($conn, intval($siswa['rombel_id']))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa ini.');
    redirect(base_url('/pages/siswa/index.php'));
    exit;
}

if ($is_admin) {
    $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $rombels = $conn->prepare("SELECT id, nama_kelas FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $guru_id = intval(get_current_guru_id());
    $rombels->bind_param('i', $guru_id);
    $rombels->execute();
    $rombels = $rombels->get_result();
}
$error = '';

// Proses form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nis = mb_substr(preg_replace('/[^0-9a-zA-Z]/', '', trim($_POST['nis'] ?? '')), 0, 30);
    $nipd = mb_substr(preg_replace('/[^0-9a-zA-Z]/', '', trim($_POST['nipd'] ?? '')), 0, 30);
    $nisn = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nisn'] ?? '')), 0, 30);
    $nik = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nik'] ?? '')), 0, 20);
    $nomor_kk = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nomor_kk'] ?? '')), 0, 20);
    $nama = mb_substr(trim($_POST['nama_lengkap'] ?? ''), 0, 100);
    $nama_panggilan = mb_substr(trim($_POST['nama_panggilan'] ?? ''), 0, 100);
    $jk = $_POST['jenis_kelamin'] ?? '';
    $tempat_lahir = mb_substr(trim($_POST['tempat_lahir'] ?? ''), 0, 50);
    $tanggal_lahir = $_POST['tanggal_lahir'] ?? '';
    $agama = $_POST['agama'] ?? 'Islam';
    $status_keluarga = mb_substr(trim($_POST['status_keluarga'] ?? ''), 0, 30);
    $anak_ke = ($_POST['anak_ke'] ?? '') !== '' ? max(1, min(99, (int)$_POST['anak_ke'])) : null;
    $sekolah_asal = mb_substr(trim($_POST['sekolah_asal'] ?? ''), 0, 150);
    $tanggal_diterima = trim($_POST['tanggal_diterima'] ?? '');
    $diterima_kelas = mb_substr(trim($_POST['diterima_kelas'] ?? ''), 0, 30);
    $alamat = mb_substr(trim($_POST['alamat'] ?? ''), 0, 255);
    $rt = mb_substr(trim($_POST['rt'] ?? ''), 0, 5);
    $rw = mb_substr(trim($_POST['rw'] ?? ''), 0, 5);
    $desa_kelurahan = mb_substr(trim($_POST['desa_kelurahan'] ?? ''), 0, 100);
    $kecamatan = mb_substr(trim($_POST['kecamatan'] ?? ''), 0, 100);
    $kabupaten_kota = mb_substr(trim($_POST['kabupaten_kota'] ?? ''), 0, 100);
    $provinsi = mb_substr(trim($_POST['provinsi'] ?? ''), 0, 100);
    $kode_pos = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['kode_pos'] ?? '')), 0, 10);
    $alamat_ortu = mb_substr(trim($_POST['alamat_ortu'] ?? ''), 0, 500);
    $no_hp = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp'] ?? '')), 0, 20);
    $nama_ortu = mb_substr(trim($_POST['nama_ortu'] ?? ''), 0, 100);
    $no_hp_ortu = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp_ortu'] ?? '')), 0, 20);
    $rombel_id = intval($_POST['rombel_id'] ?? 0) ?: null;
    $status = $_POST['status'] ?? 'aktif';

    if (empty($nama) || empty($jk)) {
        $error = 'Nama lengkap dan jenis kelamin harus diisi!';
    } elseif (!$is_admin && (!$rombel_id || !is_wali_kelas($conn, $rombel_id))) {
        $error = 'Akses ditolak — rombel bukan wilayah wali kelas Anda.';
    } else {
        $nama_ayah = mb_substr(trim($_POST['nama_ayah'] ?? ''), 0, 100);
        $nama_ibu = mb_substr(trim($_POST['nama_ibu'] ?? ''), 0, 100);
        $pekerjaan_ayah = mb_substr(trim($_POST['pekerjaan_ayah'] ?? ''), 0, 100);
        $pekerjaan_ibu = mb_substr(trim($_POST['pekerjaan_ibu'] ?? ''), 0, 100);
        $nik_ayah = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nik_ayah'] ?? '')), 0, 20);
        $nik_ibu = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nik_ibu'] ?? '')), 0, 20);
        $nama_wali = mb_substr(trim($_POST['nama_wali'] ?? ''), 0, 100);
        $nik_wali = mb_substr(preg_replace('/[^0-9]/', '', trim($_POST['nik_wali'] ?? '')), 0, 20);
        $pekerjaan_wali = mb_substr(trim($_POST['pekerjaan_wali'] ?? ''), 0, 100);
        $no_hp_wali = mb_substr(preg_replace('/[^0-9+\-\s]/', '', trim($_POST['no_hp_wali'] ?? '')), 0, 20);
        $stmt = $conn->prepare("UPDATE siswa SET nis=?, nipd=?, nisn=?, nik=?, nomor_kk=?, nama_lengkap=?, nama_panggilan=?, jenis_kelamin=?, tempat_lahir=?, tanggal_lahir=?, agama=?, status_keluarga=?, anak_ke=?, sekolah_asal=?, tanggal_diterima=?, diterima_kelas=?, alamat=?, rt=?, rw=?, desa_kelurahan=?, kecamatan=?, kabupaten_kota=?, provinsi=?, kode_pos=?, alamat_ortu=?, no_hp=?, nama_ortu=?, nama_ayah=?, nik_ayah=?, nama_ibu=?, nik_ibu=?, pekerjaan_ayah=?, pekerjaan_ibu=?, nama_wali=?, nik_wali=?, pekerjaan_wali=?, no_hp_wali=?, no_hp_ortu=?, rombel_id=?, status=? WHERE id=?");
        if (!$stmt) {
            error_log("Gagal prepare UPDATE siswa: " . $conn->error);
            $error = 'Gagal mengupdate data. Silakan coba lagi.';
        } else {
            $stmt->bind_param("ssssssssssssisssssssssssssssssssssssssisi", $nis, $nipd, $nisn, $nik, $nomor_kk, $nama, $nama_panggilan, $jk, $tempat_lahir, $tanggal_lahir, $agama, $status_keluarga, $anak_ke, $sekolah_asal, $tanggal_diterima, $diterima_kelas, $alamat, $rt, $rw, $desa_kelurahan, $kecamatan, $kabupaten_kota, $provinsi, $kode_pos, $alamat_ortu, $no_hp, $nama_ortu, $nama_ayah, $nik_ayah, $nama_ibu, $nik_ibu, $pekerjaan_ayah, $pekerjaan_ibu, $nama_wali, $nik_wali, $pekerjaan_wali, $no_hp_wali, $no_hp_ortu, $rombel_id, $status, $id);

            if ($stmt->execute()) {
                wa_notify('EDIT_SISWA', "Siswa ID $id ('$nama') diupdate");
                set_flash('success', 'Data siswa berhasil diupdate!');
                redirect(base_url('/pages/siswa/index.php'));
            } else {
                error_log("Gagal mengupdate data siswa: " . $conn->error);
                $error = 'Gagal mengupdate data. Silakan coba lagi.';
            }
            $stmt->close();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Ubah Siswa</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-pencil me-2"></i>Ubah Siswa: <?= e($siswa['nama_lengkap']) ?></h4>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <h6 class="fw-bold text-primary"><i class="bi bi-person me-1"></i> Data Diri</h6>
                    <hr>
                </div>

                <div class="col-md-3">
                    <label class="form-label">NIS</label>
                    <input type="text" name="nis" class="form-control" value="<?= e($siswa['nis']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">NISN</label>
                    <input type="text" name="nisn" class="form-control" value="<?= e($siswa['nisn']) ?>">
                </div>
                <div class="col-md-3"><label class="form-label">NIPD</label><input type="text" name="nipd" class="form-control" value="<?= e($siswa['nipd'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">NIK</label><input type="text" name="nik" class="form-control" maxlength="16" value="<?= e($siswa['nik'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">Nomor KK</label><input type="text" name="nomor_kk" class="form-control" maxlength="16" value="<?= e($siswa['nomor_kk'] ?? '') ?>"></div>
                <div class="col-md-6">
                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="nama_lengkap" class="form-control" required value="<?= e($siswa['nama_lengkap']) ?>">
                </div>
                <div class="col-md-4"><label class="form-label">Nama Panggilan</label><input type="text" name="nama_panggilan" class="form-control" value="<?= e($siswa['nama_panggilan'] ?? '') ?>"></div>

                <div class="col-md-3">
                    <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                    <select name="jenis_kelamin" class="form-select" required>
                        <option value="L" <?= $siswa['jenis_kelamin'] == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                        <option value="P" <?= $siswa['jenis_kelamin'] == 'P' ? 'selected' : '' ?>>Perempuan</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tempat Lahir</label>
                    <input type="text" name="tempat_lahir" class="form-control" value="<?= e($siswa['tempat_lahir']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Lahir</label>
                    <input type="date" name="tanggal_lahir" class="form-control" value="<?= e($siswa['tanggal_lahir']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Agama</label>
                    <select name="agama" class="form-select">
                        <?php foreach (['Islam','Kristen','Katolik','Hindu','Buddha','Konghucu'] as $ag): ?>
                            <option value="<?= $ag ?>" <?= $siswa['agama'] == $ag ? 'selected' : '' ?>><?= $ag ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-journal-text me-1"></i> Biodata Rapor</h6>
                    <hr>
                </div>
                <div class="col-md-4"><label class="form-label">Status dalam Keluarga</label><input type="text" name="status_keluarga" class="form-control" value="<?= e($siswa['status_keluarga'] ?? '') ?>" placeholder="Anak Kandung"></div>
                <div class="col-md-2"><label class="form-label">Anak ke-</label><input type="number" min="1" max="99" name="anak_ke" class="form-control" value="<?= e($siswa['anak_ke'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label">Sekolah Asal</label><input type="text" name="sekolah_asal" class="form-control" value="<?= e($siswa['sekolah_asal'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Diterima di Kelas</label><input type="text" name="diterima_kelas" class="form-control" value="<?= e($siswa['diterima_kelas'] ?? '') ?>" placeholder="VII (Tujuh)"></div>
                <div class="col-md-4"><label class="form-label">Tanggal Diterima</label><input type="date" name="tanggal_diterima" class="form-control" value="<?= e($siswa['tanggal_diterima'] ?? '') ?>"></div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-geo-alt me-1"></i> Alamat & Kontak</h6>
                    <hr>
                </div>

                <div class="col-12">
                    <label class="form-label">Alamat</label>
                    <textarea name="alamat" class="form-control" rows="2"><?= e($siswa['alamat']) ?></textarea>
                </div>
                <div class="col-md-2"><label class="form-label">RT</label><input name="rt" class="form-control" value="<?= e($siswa['rt'] ?? '') ?>"></div>
                <div class="col-md-2"><label class="form-label">RW</label><input name="rw" class="form-control" value="<?= e($siswa['rw'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Desa/Kelurahan</label><input name="desa_kelurahan" class="form-control" value="<?= e($siswa['desa_kelurahan'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Kecamatan</label><input name="kecamatan" class="form-control" value="<?= e($siswa['kecamatan'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Kabupaten/Kota</label><input name="kabupaten_kota" class="form-control" value="<?= e($siswa['kabupaten_kota'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Provinsi</label><input name="provinsi" class="form-control" value="<?= e($siswa['provinsi'] ?? '') ?>"></div>
                <div class="col-md-2"><label class="form-label">Kode Pos</label><input name="kode_pos" class="form-control" value="<?= e($siswa['kode_pos'] ?? '') ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Siswa</label>
                    <input type="text" name="no_hp" class="form-control" value="<?= e($siswa['no_hp']) ?>">
                </div>
                <div class="col-12"><label class="form-label">Alamat Orang Tua</label><textarea name="alamat_ortu" class="form-control" rows="2"><?= e($siswa['alamat_ortu'] ?? '') ?></textarea></div>
                <div class="col-md-4"><label class="form-label">Nama Orang Tua (lama)</label><input type="text" name="nama_ortu" class="form-control" value="<?= e($siswa['nama_ortu']) ?>"></div>
                <div class="col-md-4"><label class="form-label">Nama Ayah</label><input type="text" name="nama_ayah" class="form-control" value="<?= e($siswa['nama_ayah'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Nama Ibu</label><input type="text" name="nama_ibu" class="form-control" value="<?= e($siswa['nama_ibu'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">NIK Ayah</label><input type="text" name="nik_ayah" class="form-control" value="<?= e($siswa['nik_ayah'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">NIK Ibu</label><input type="text" name="nik_ibu" class="form-control" value="<?= e($siswa['nik_ibu'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Pekerjaan Ayah</label><input type="text" name="pekerjaan_ayah" class="form-control" value="<?= e($siswa['pekerjaan_ayah'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Pekerjaan Ibu</label><input type="text" name="pekerjaan_ibu" class="form-control" value="<?= e($siswa['pekerjaan_ibu'] ?? '') ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">No. HP Orang Tua</label>
                    <input type="text" name="no_hp_ortu" class="form-control" value="<?= e($siswa['no_hp_ortu']) ?>">
                </div>
                <div class="col-12 mt-3"><h6 class="fw-bold text-primary">Data Wali</h6><hr></div>
                <div class="col-md-4"><label class="form-label">Nama Wali</label><input name="nama_wali" class="form-control" value="<?= e($siswa['nama_wali'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">NIK Wali</label><input name="nik_wali" class="form-control" value="<?= e($siswa['nik_wali'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Pekerjaan Wali</label><input name="pekerjaan_wali" class="form-control" value="<?= e($siswa['pekerjaan_wali'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">No. HP Wali</label><input name="no_hp_wali" class="form-control" value="<?= e($siswa['no_hp_wali'] ?? '') ?>"></div>

                <div class="col-12 mt-4">
                    <h6 class="fw-bold text-primary"><i class="bi bi-grid me-1"></i> Kelas & Status</h6>
                    <hr>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Rombel / Kelas</label>
                    <select name="rombel_id" class="form-select">
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>" <?= $siswa['rombel_id'] == $r['id'] ? 'selected' : '' ?>>
                                <?= e($r['nama_kelas']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="aktif" <?= $siswa['status'] == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="lulus" <?= $siswa['status'] == 'lulus' ? 'selected' : '' ?>>Lulus</option>
                        <option value="keluar" <?= $siswa['status'] == 'keluar' ? 'selected' : '' ?>>Keluar</option>
                    </select>
                </div>

                <div class="col-12 mt-4">
                    <hr>
                    <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i> Perbarui
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
