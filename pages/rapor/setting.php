<?php
$page_title = 'Setting Rapor';
require_once __DIR__ . '/../../includes/auth.php';
// Data sekolah + tahun ajaran aktif = konfigurasi global → admin only
require_admin();

// Ambil data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $nama = mb_substr(trim($_POST['nama_sekolah'] ?? ''), 0, 100);
    $npsn = mb_substr(trim($_POST['npsn'] ?? ''), 0, 20);
    $alamat = mb_substr(trim($_POST['alamat'] ?? ''), 0, 255);
    $kota = mb_substr(trim($_POST['kota'] ?? ''), 0, 50);
    $provinsi = mb_substr(trim($_POST['provinsi'] ?? ''), 0, 50);
    $kode_pos = mb_substr(trim($_POST['kode_pos'] ?? ''), 0, 10);
    $telepon = mb_substr(trim($_POST['telepon'] ?? ''), 0, 20);
    $email = mb_substr(trim($_POST['email'] ?? ''), 0, 100);
    $kepsek = mb_substr(trim($_POST['kepala_sekolah'] ?? ''), 0, 100);
    $nip_kepsek = mb_substr(trim($_POST['nip_kepsek'] ?? ''), 0, 30);

    // Validasi email
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Format email tidak valid!');
        redirect(base_url('/pages/rapor/setting.php'));
    }

    $sekolah_id = intval($sekolah['id'] ?? 0);
    if ($sekolah_id) {
        $stmt = $conn->prepare("UPDATE sekolah SET nama_sekolah=?, npsn=?, alamat=?, kota=?, provinsi=?, kode_pos=?, telepon=?, email=?, kepala_sekolah=?, nip_kepsek=? WHERE id=?");
        $stmt->bind_param("sssssssssssi", $nama, $npsn, $alamat, $kota, $provinsi, $kode_pos, $telepon, $email, $kepsek, $nip_kepsek, $sekolah_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO sekolah (nama_sekolah, npsn, alamat, kota, provinsi, kode_pos, telepon, email, kepala_sekolah, nip_kepsek) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssssss", $nama, $npsn, $alamat, $kota, $provinsi, $kode_pos, $telepon, $email, $kepsek, $nip_kepsek);
    }

    if ($stmt->execute()) {
        set_flash('success', 'Data sekolah berhasil disimpan!');
    } else {
        error_log("Rapor setting error: " . $conn->error);
            set_flash('danger', 'Gagal menyimpan data. Silakan coba lagi.');
    }
    $stmt->close();
    redirect(base_url('/pages/rapor/setting.php'));
}

// Ambil tahun ajaran
$tas = $conn->query("SELECT * FROM tahun_ajaran ORDER BY is_aktif DESC, nama DESC");

// Proses set tahun ajaran aktif (POST dengan CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_ta'])) {
    check_csrf();
    $ta_id = intval($_POST['set_ta']);
    $conn->query("UPDATE tahun_ajaran SET is_aktif=0");
    $stmt_ta = $conn->prepare("UPDATE tahun_ajaran SET is_aktif=1 WHERE id=?");
    $stmt_ta->bind_param("i", $ta_id);
    $stmt_ta->execute();
    $stmt_ta->close();
    set_flash('success', 'Tahun ajaran aktif diubah!');
    redirect(base_url('/pages/rapor/setting.php'));
}

// Proses tambah tahun ajaran
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_ta'])) {
    check_csrf();
    $ta_nama = mb_substr(trim($_POST['ta_nama'] ?? ''), 0, 20);
    $ta_semester = $_POST['ta_semester'] ?? 'Ganjil';
    $ta_aktif = isset($_POST['ta_aktif']) ? 1 : 0;

    if ($ta_nama) {
        // Cek duplikat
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
    } else {
        set_flash('danger', 'Nama tahun ajaran harus diisi!');
    }
    redirect(base_url('/pages/rapor/setting.php'));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item active">Setting Rapor</li>
    </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h4><i class="bi bi-gear me-2"></i>Setting Rapor & Data Sekolah</h4>
    <a href="<?= base_url('/pages/rapor/tahun_ajaran.php') ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-calendar3 me-1"></i> Kelola Tahun Ajaran
    </a>
</div>

<div class="row g-4">
    <!-- Data Sekolah -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-building me-2"></i>Data Sekolah</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Sekolah</label>
                            <input type="text" name="nama_sekolah" class="form-control" value="<?= e($sekolah['nama_sekolah'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">NPSN</label>
                            <input type="text" name="npsn" class="form-control" value="<?= e($sekolah['npsn'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Alamat</label>
                            <textarea name="alamat" class="form-control" rows="2"><?= e($sekolah['alamat'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Kota</label>
                            <input type="text" name="kota" class="form-control" value="<?= e($sekolah['kota'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Provinsi</label>
                            <input type="text" name="provinsi" class="form-control" value="<?= e($sekolah['provinsi'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Kode Pos</label>
                            <input type="text" name="kode_pos" class="form-control" value="<?= e($sekolah['kode_pos'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Telepon</label>
                            <input type="text" name="telepon" class="form-control" value="<?= e($sekolah['telepon'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= e($sekolah['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Kepala Sekolah</label>
                            <input type="text" name="kepala_sekolah" class="form-control" value="<?= e($sekolah['kepala_sekolah'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">NIP Kepsek</label>
                            <input type="text" name="nip_kepsek" class="form-control" value="<?= e($sekolah['nip_kepsek'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i> Simpan</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Tahun Ajaran -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-plus-circle me-2"></i>Tambah Tahun Ajaran</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label" style="font-size:0.78rem;">Contoh: 2026/2027</label>
                            <input type="text" name="ta_nama" class="form-control form-control-sm" placeholder="2026/2027" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="font-size:0.78rem;">Semester</label>
                            <select name="ta_semester" class="form-select form-select-sm">
                                <option value="Ganjil">Ganjil</option>
                                <option value="Genap">Genap</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <div class="form-check mt-4">
                                <input type="checkbox" name="ta_aktif" class="form-check-input" id="taAktif">
                                <label class="form-check-label" style="font-size:0.75rem;" for="taAktif">Aktif</label>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="add_ta" value="1" class="btn btn-primary btn-sm w-100">
                                <i class="bi bi-plus"></i> Tambah
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-calendar me-2"></i>Daftar Tahun Ajaran</div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Nama</th><th>Semester</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php while ($ta = $tas->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($ta['nama']) ?></td>
                            <td><?= e($ta['semester']) ?></td>
                            <td>
                                <?php if ($ta['is_aktif']): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Non-aktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!$ta['is_aktif']): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Set tahun ajaran ini sebagai aktif?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="set_ta" value="<?= $ta['id'] ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm">
                                            <i class="bi bi-check-circle"></i> Aktifkan
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
