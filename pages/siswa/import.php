<?php
$page_title = 'Import Siswa dari Excel';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

$message = '';
$error = '';

// Proses import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    check_csrf();
    $file = $_FILES['file_excel'];
    $rombel_id = $_POST['rombel_id'] ?? null;

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal mengupload file!';
    } elseif ($file['size'] > 5242880) { // Max 5MB
        $error = 'Ukuran file terlalu besar! Maksimal 5MB.';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'csv'])) {
            $error = 'Format file tidak didukung! Gunakan .xlsx atau .csv';
        } else {
            $rows = [];

            if ($ext === 'csv') {
                // Baca CSV
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle) {
                    while (($row = fgetcsv($handle, 0, ';')) !== false) {
                        $rows[] = $row;
                    }
                    fclose($handle);
                }
            } else {
                // Baca Excel .xlsx
                $reader = new SimpleExcelReader();
                $rows = $reader->read($file['tmp_name']);
            }

            if (!empty($rows)) {
                $imported = 0;
                $skipped = 0;
                $startRow = 1; // Skip header (baris pertama)

                for ($i = $startRow; $i < count($rows); $i++) {
                    $row = $rows[$i];

                    // Skip baris kosong
                    if (empty($row) || count($row) < 4) { $skipped++; continue; }

                    $nis = trim($row[0] ?? '');
                    $nisn = trim($row[1] ?? '');
                    $nama = trim($row[2] ?? '');
                    $jk = strtoupper(trim($row[3] ?? ''));

                    // Validasi
                    if (empty($nama) || !in_array($jk, ['L', 'P'])) {
                        $skipped++;
                        continue;
                    }

                    $jk_db = $jk === 'L' ? 'L' : 'P';

                    // Cek duplikat berdasarkan NIS
                    $check = $conn->prepare("SELECT id FROM siswa WHERE nis = ?");
                    $check->bind_param("s", $nis);
                    $check->execute();
                    if ($check->get_result()->num_rows > 0) {
                        // Skip duplicate
                        $check->close();
                        $skipped++;
                        continue;
                    }
                    $check->close();

                    $stmt = $conn->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, rombel_id, status) VALUES (?, ?, ?, ?, ?, 'aktif')");
                    $stmt->bind_param("ssssi", $nis, $nisn, $nama, $jk_db, $rombel_id);
                    if ($stmt->execute()) $imported++;
                    else $skipped++;
                    $stmt->close();
                }

                $message = "Import selesai! Berhasil: $imported, Gagal/Skip: $skipped";
            } else {
                $error = 'Gagal membaca file atau file kosong!';
            }
        }
    }
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Import Siswa</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-upload me-2"></i>Import Siswa dari Excel</h4>
</div>

<?php if ($message): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle me-1"></i> <?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Panduan Format -->
<div class="card mb-4">
    <div class="card-header">
        <i class="bi bi-info-circle me-2"></i>Panduan Format File
    </div>
    <div class="card-body">
        <p class="mb-3 fw-semibold">Format kolom Excel/CSV (baris pertama adalah header):</p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0" style="max-width: 650px;">
                <thead class="table-light">
                    <tr>
                        <th>Kolom A</th>
                        <th>Kolom B</th>
                        <th>Kolom C</th>
                        <th>Kolom D</th>
                        <th>Kolom E</th>
                        <th>Kolom F</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>NIS</code></td>
                        <td><code>NISN</code></td>
                        <td><code>Nama Lengkap</code></td>
                        <td><code>Jenis Kelamin (L/P)</code></td>
                        <td><code>Tempat Lahir</code></td>
                        <td><code>Tanggal Lahir</code></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-3 p-3 rounded" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
            <p class="mb-2 small fw-semibold" style="color: #166534;">
                <i class="bi bi-lightbulb me-1"></i> Tips:
            </p>
            <ul class="small mb-0" style="color: #166534;">
                <li>Format file: <strong>.xlsx</strong> (Excel) atau <strong>.csv</strong></li>
                <li>Baris pertama adalah header (akan di-skip)</li>
                <li>Kolom <strong>Nama Lengkap</strong> dan <strong>Jenis Kelamin</strong> wajib diisi</li>
                <li>Jenis Kelamin: <strong>L</strong> (Laki-laki) atau <strong>P</strong> (Perempuan)</li>
                <li>Download template: <a href="<?= base_url('/pages/siswa/download_template.php') ?>" class="fw-bold">Download Template</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- Form Import -->
<div class="card">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label">Pilih Kelas Tujuan <span class="text-danger">*</span></label>
                    <select name="rombel_id" class="form-select" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>"><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label">File Excel / CSV <span class="text-danger">*</span></label>
                    <input type="file" name="file_excel" class="form-control" accept=".xlsx,.csv" required>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-upload me-1"></i> Import
                    </button>
                </div>
                <div class="col-12">
                    <a href="<?= base_url('/pages/siswa/index.php') ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
