<?php
$page_title = 'Import Nilai dari Excel';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    check_csrf();
    $file = $_FILES['file_excel'];
    $rombel_id = $_POST['rombel_id'] ?? 0;
    $jabatan_id = $_POST['jabatan_id'] ?? 0;

    if (!$rombel_id || !$jabatan_id) {
        $error = 'Pilih kelas dan jabatan!';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal upload file!';
    } else {
        // Guru hanya boleh import untuk rombel+jabatan yang ditugaskan padanya
        if (get_user_role() !== 'admin') {
            $guru_id = get_current_guru_id();
            $stmt_own = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND rombel_id=? AND jabatan_id=? LIMIT 1");
            if ($stmt_own) {
                $stmt_own->bind_param("iii", $guru_id, $rombel_id, $jabatan_id);
                $stmt_own->execute();
                $owned = (bool)$stmt_own->get_result()->fetch_row();
                $stmt_own->close();
                if (!$owned) {
                    $error = 'Anda tidak ditugaskan mengajar jabatan ini di kelas ini.';
                }
            }
        }

        if (empty($error)) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'csv'])) {
            $error = 'Format file tidak didukung! Gunakan .xlsx atau .csv';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowedMime = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/xml', 'text/xml', 'application/octet-stream'];
            if (!in_array($mime, $allowedMime, true)) {
                $error = 'Tipe file tidak valid! Hanya file Excel/CSV yang diizinkan.';
            } else {
            $rows = [];

            if ($ext === 'csv') {
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle) {
                    while (($row = fgetcsv($handle, 0, ';')) !== false) {
                        $rows[] = $row;
                    }
                    fclose($handle);
                }
            } else {
                $reader = new SimpleExcelReader();
                $rows = $reader->read($file['tmp_name']);
            }
            }

            if (!empty($rows)) {
                $imported = 0;
                $skipped = 0;
                $startRow = 1; // Skip header

                for ($i = $startRow; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    if (count($row) < 4) { $skipped++; continue; }

                    $nis = trim($row[0] ?? '');
                    $tugas = floatval($row[1] ?? 0);
                    $uts = floatval($row[2] ?? 0);
                    $uas = floatval($row[3] ?? 0);
                    foreach (['tugas' => $tugas, 'uts' => $uts, 'uas' => $uas] as $nm => $val) {
                        if ($val < 0 || $val > 100) {
                            $error = "Nilai $nm untuk NIS $nis di luar rentang 0–100: $val";
                            break 2;
                        }
                    }
                    $akhir = round(($tugas * 0.3) + ($uts * 0.3) + ($uas * 0.4), 2);

                    // Cari siswa berdasarkan NIS (menggunakan prepared statement)
                    $stmt_siswa = $conn->prepare("SELECT id FROM siswa WHERE nis=? AND rombel_id=? LIMIT 1");
                    $stmt_siswa->bind_param("si", $nis, $rombel_id);
                    $stmt_siswa->execute();
                    $siswa = $stmt_siswa->get_result()->fetch_assoc();
                    $stmt_siswa->close();

                    if (!$siswa) { $skipped++; continue; }

                    $siswa_id = $siswa['id'];

                    // Cek apakah sudah ada nilai (menggunakan prepared statement)
                    $cek = $conn->prepare("SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=?");
                    $cek->bind_param("iii", $siswa_id, $jabatan_id, $rombel_id);
                    $cek->execute();
                    $cek_result = $cek->get_result();

                    if ($cek_result->num_rows > 0) {
                        $id = $cek_result->fetch_assoc()['id'];
                        $cek->close();
                        $stmt = $conn->prepare("UPDATE nilai SET tugas=?, uts=?, uas=?, nilai_akhir=? WHERE id=?");
                        $stmt->bind_param("ddddi", $tugas, $uts, $uas, $akhir, $id);
                    } else {
                        $cek->close();
                        $stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("iiidddd", $siswa_id, $jabatan_id, $rombel_id, $tugas, $uts, $uas, $akhir);
                    }

                    if ($stmt->execute()) $imported++;
                    else $skipped++;
                    $stmt->close();
                }

                if (empty($error)) {
                    $message = "Import selesai! Berhasil: $imported, Gagal/Skip: $skipped";
                }
            } else {
                $error = 'Gagal membaca file atau file kosong!';
            }
        }
    }
}
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
$jabatans = $conn->query("SELECT id, nama_jabatan FROM jabatan ORDER BY nama_jabatan");
require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/nilai/index.php') ?>">Data Nilai</a></li>
        <li class="breadcrumb-item active">Import Nilai</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-upload me-2"></i>Import Nilai dari Excel</h4>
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
            <table class="table table-sm table-bordered mb-0" style="max-width: 500px;">
                <thead class="table-light">
                    <tr>
                        <th>Kolom A</th>
                        <th>Kolom B</th>
                        <th>Kolom C</th>
                        <th>Kolom D</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>NIS Siswa</code></td>
                        <td><code>Nilai Tugas</code></td>
                        <td><code>Nilai UTS</code></td>
                        <td><code>Nilai UAS</code></td>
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
                <li>Nilai akhir dihitung otomatis: Tugas 30% + UTS 30% + UAS 40%</li>
                <li>Contoh: <code>2025001, 85, 90, 88</code></li>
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
                <div class="col-md-4">
                    <label class="form-label">Kelas <span class="text-danger">*</span></label>
                    <select name="rombel_id" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <?php while ($r = $rombels->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>"><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jabatan <span class="text-danger">*</span></label>
                    <select name="jabatan_id" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <?php while ($j = $jabatans->fetch_assoc()): ?>
                            <option value="<?= $j['id'] ?>"><?= e($j['nama_jabatan']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">File Excel / CSV <span class="text-danger">*</span></label>
                    <input type="file" name="file_excel" class="form-control" accept=".xlsx,.csv" required>
                </div>
                <div class="col-12">
                    <a href="<?= base_url('/pages/nilai/index.php') ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-upload me-1"></i> Import
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
