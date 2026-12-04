<?php
$page_title = 'Import Siswa dari Format 8355';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

$message = '';
$error = '';
$imported = 0;
$skipped = 0;
$details = [];

// Proses import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    check_csrf();
    $file = $_FILES['file_excel'];
    $rombel_id = $_POST['rombel_id'] ?? null;

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal mengupload file!';
    } elseif ($file['size'] > 5242880) { // Max 5MB
        $error = 'Ukuran file terlalu besar! Maksimal 5MB.';
    } elseif (!$rombel_id) {
        $error = 'Pilih kelas tujuan!';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'csv'])) {
            $error = 'Format file tidak didukung! Gunakan .xlsx';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowedMime = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/xml', 'text/xml', 'application/octet-stream'];
            if (!in_array($mime, $allowedMime, true)) {
                $error = 'Tipe file tidak valid! Hanya file Excel/CSV yang diizinkan.';
            } else {
            $reader = new SimpleExcelReader();
            $rows = $reader->read($file['tmp_name']);

            if (!empty($rows)) {
                // Cari baris header kolom (Nomor, NIS, NISN, Nama Siswa, L/P)
                $startRow = -1;
                for ($i = 0; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $first = strtolower(trim($row[0] ?? ''));
                    if (strpos($first, 'nomor') !== false || strpos($first, 'urut') !== false) {
                        // Cek apakah baris berikutnya juga header atau langsung data
                        $startRow = $i + 1; // data mulai setelah header
                        // Cek apakah ada sub-header (VII, VIII, IX)
                        if ($startRow < count($rows)) {
                            $next = $rows[$startRow];
                            if (strtolower(trim($next[0] ?? '')) === '' && isset($next[11])) {
                                // Sub-header, skip juga
                                $startRow++;
                            }
                        }
                        break;
                    }
                }

                if ($startRow === -1) {
                    // Fallback: cari baris yang ada angka 1 di kolom pertama
                    for ($i = 0; $i < count($rows); $i++) {
                        $row = $rows[$i];
                        if (trim($row[0] ?? '') === '1' || trim($row[0] ?? '') === 1) {
                            $startRow = $i;
                            break;
                        }
                    }
                }

                if ($startRow === -1) {
                    $error = 'Format file tidak sesuai! Pastikan file adalah format 8355 (Dapodik).';
                } else {
                    // Ambil info sekolah dari header (opsional)
                    $sekolah_nama = '';
                    $sekolah_npsn = '';
                    for ($i = 0; $i < min(6, $startRow); $i++) {
                        $row = $rows[$i];
                        $label = strtolower(trim($row[0] ?? ''));
                        if (strpos($label, 'nama sekolah') !== false) {
                            $sekolah_nama = trim($row[2] ?? '');
                            $sekolah_nama = ltrim($sekolah_nama, ': ');
                        }
                        if (strpos($label, 'npsn') !== false) {
                            $sekolah_npsn = trim($row[2] ?? '');
                            $sekolah_npsn = ltrim($sekolah_npsn, ': ');
                        }
                    }

                    for ($i = $startRow; $i < count($rows); $i++) {
                        $row = $rows[$i];

                        // Skip baris kosong
                        if (empty($row) || count($row) < 5) { $skipped++; continue; }

                        $nomor = trim($row[0] ?? '');
                        // Skip baris header/sub-header
                        if (strtolower($nomor) === 'nomor' || strtolower($nomor) === 'urut' || $nomor === '') {
                            // Cek apakah ini baris data (ada NIS/NISN)
                            $nis_check = trim($row[1] ?? '');
                            if ($nis_check === '' && trim($row[2] ?? '') === '' && trim($row[3] ?? '') === '') {
                                $skipped++;
                                continue;
                            }
                        }

                        $nis = trim($row[1] ?? '');
                        $nisn = trim($row[2] ?? '');
                        $nama = trim($row[3] ?? '');
                        $jk = strtoupper(trim($row[4] ?? ''));
                        $tempat_lahir = trim($row[5] ?? '');
                        $tgl_lahir_raw = trim($row[6] ?? '');
                        $agama = trim($row[7] ?? '');
                        $nama_ayah = trim($row[8] ?? '');
                        $nama_ibu = trim($row[9] ?? '');
                        $alamat = trim($row[10] ?? '');

                        // Validasi
                        if (empty($nama)) { $skipped++; continue; }
                        if (!in_array($jk, ['L', 'P'])) { $skipped++; continue; }

                        // Konversi tanggal lahir
                        $tanggal_lahir = '';
                        if (!empty($tgl_lahir_raw)) {
                            // Coba format Excel serial number
                            if (is_numeric($tgl_lahir_raw) && $tgl_lahir_raw > 40000) {
                                // Excel serial date
                                $tanggal_lahir = date('Y-m-d', ($tgl_lahir_raw - 25569) * 86400);
                            } else {
                                // Coba parse text date
                                $tgl = parse_indonesian_date($tgl_lahir_raw);
                                if ($tgl) {
                                    $tanggal_lahir = $tgl;
                                } else {
                                    $tanggal_lahir = $tgl_lahir_raw;
                                }
                            }
                        }

                        // Map agama
                        $agama_map = [
                            'islam' => 'Islam',
                            'kristen' => 'Kristen',
                            'katolik' => 'Katolik',
                            'hindu' => 'Hindu',
                            'buddha' => 'Buddha',
                            'konghucu' => 'Konghucu',
                        ];
                        $agama_db = $agama_map[strtolower($agama)] ?? $agama;

                        // Cek duplikat NIS
                        if ($nis) {
                            $cek = $conn->prepare("SELECT id FROM siswa WHERE nis=? LIMIT 1");
                            $cek->bind_param("s", $nis);
                            $cek->execute();
                            $cek_result = $cek->get_result();
                            if ($cek_result && $cek_result->num_rows > 0) {
                                $cek->close();
                                $details[] = "<span class='text-warning'>SKIP: " . e($nama) . " (NIS " . e($nis) . " sudah ada)</span>";
                                $skipped++;
                                continue;
                            }
                            $cek->close();
                        }

                        $jk_db = $jk === 'L' ? 'L' : 'P';
                        $nama_ortu = trim($nama_ayah . ' / ' . $nama_ibu, ' /');

                        $stmt = $conn->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, alamat, nama_ortu, rombel_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')");
                        $stmt->bind_param("sssssssssi", $nis, $nisn, $nama, $jk_db, $tempat_lahir, $tanggal_lahir, $agama_db, $alamat, $nama_ortu, $rombel_id);

                        if ($stmt->execute()) {
                            $imported++;
                            $details[] = "<span class='text-success'>OK: " . e($nama) . "</span>";
                        } else {
                            $skipped++;
                            error_log("Import siswa error: " . $stmt->error);
                            $details[] = "<span class='text-danger'>GAGAL: " . e($nama) . "</span>";
                        }
                        $stmt->close();
                    }

                    $message = "Import selesai! Berhasil: $imported, Gagal/Skip: $skipped";
                }
            } else {
                $error = 'Gagal membaca file atau file kosong!';
            }
            }
        }
    }
}

// Fungsi parse tanggal Indonesia
function parse_indonesian_date(string $dateStr) {
    $months = [
        'januari' => '01', 'februari' => '02', 'maret' => '03', 'april' => '04',
        'mei' => '05', 'juni' => '06', 'juli' => '07', 'agustus' => '08',
        'september' => '09', 'oktober' => '10', 'november' => '11', 'desember' => '12',
    ];

    $dateStr = strtolower(trim($dateStr));

    // Format: "14 Oktober 2013" atau "09 Agustus 2013"
    if (preg_match('/(\d{1,2})\s+(\w+)\s+(\d{4})/', $dateStr, $m)) {
        $day = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $month = $months[$m[2]] ?? null;
        $year = $m[3];
        if ($month) {
            return "$year-$month-$day";
        }
    }

    // Format: "2013-10-14" or "2013/10/14"
    if (preg_match('/(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $dateStr, $m)) {
        return $m[1] . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[3], 2, '0', STR_PAD_LEFT);
    }

    return false;
}

$rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/siswa/index.php') ?>">Data Siswa</a></li>
        <li class="breadcrumb-item active">Import Format 8355</li>
    </ol>
</nav>

<div class="page-header">
    <h4><i class="bi bi-upload me-2"></i>Import Siswa dari Format 8355 (Dapodik)</h4>
</div>

<?php if ($message): ?>
    <div class="alert alert-success">
        <i class="bi bi-check-circle me-1"></i> <?= e($message) ?>
        <?php if (!empty($details)): ?>
            <div class="mt-2" style="max-height:200px; overflow-y:auto; font-size:0.85rem;">
                <?= implode('<br>', $details) ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?></div>
<?php endif; ?>

<!-- Panduan Format -->
<div class="card mb-4">
    <div class="card-header">
        <i class="bi bi-info-circle me-2"></i>Panduan Format 8355 (Dapodik)
    </div>
    <div class="card-body">
        <p class="mb-3 fw-semibold">File harus sesuai format Dapodik 8355:</p>

        <div class="row">
            <div class="col-md-6">
                <p class="small fw-bold">Header (6 baris pertama - info sekolah):</p>
                <table class="table table-sm table-bordered mb-3" style="font-size:0.8rem;">
                    <tr><td><strong>Baris 1</strong></td><td>Judul: "DAFTAR SISWA - SISWI"</td></tr>
                    <tr><td><strong>Baris 2</strong></td><td>Nama Sekolah</td></tr>
                    <tr><td><strong>Baris 3</strong></td><td>NSS / NPSN</td></tr>
                    <tr><td><strong>Baris 4</strong></td><td>Alamat Sekolah</td></tr>
                    <tr><td><strong>Baris 5</strong></td><td>No. Telpon</td></tr>
                    <tr><td><strong>Baris 6</strong></td><td>Status Akreditasi</td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <p class="small fw-bold">Kolom data siswa (baris 7+):</p>
                <table class="table table-sm table-bordered mb-3" style="font-size:0.8rem;">
                    <thead class="table-light">
                        <tr><th>Kolom</th><th>Isi</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>A</td><td>Nomor Urut</td></tr>
                        <tr><td>B</td><td>NIS</td></tr>
                        <tr><td>C</td><td>NISN</td></tr>
                        <tr><td>D</td><td>Nama Siswa</td></tr>
                        <tr><td>E</td><td>L / P</td></tr>
                        <tr><td>F</td><td>Tempat Lahir</td></tr>
                        <tr><td>G</td><td>Tanggal Lahir</td></tr>
                        <tr><td>H</td><td>Agama</td></tr>
                        <tr><td>I</td><td>Nama Ayah</td></tr>
                        <tr><td>J</td><td>Nama Ibu</td></tr>
                        <tr><td>K</td><td>Alamat Rumah</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="p-3 rounded" style="background: #fff7ed; border: 1px solid #fed7aa;">
            <p class="mb-2 small fw-semibold" style="color: #9a3412;">
                <i class="bi bi-lightbulb me-1"></i> Tips:
            </p>
            <ul class="small mb-0" style="color: #9a3412;">
                <li>File harus format <strong>.xlsx</strong> (export dari Aplikasi Dapodik)</li>
                <li>Header sekolah (6 baris pertama) akan otomatis di-skip</li>
                <li>Kolom <strong>Nama Siswa</strong> dan <strong>Jenis Kelamin (L/P)</strong> wajib diisi</li>
                <li>Tanggal lahir bisa dalam format: <code>14 Oktober 2013</code> atau serial Excel</li>
                <li>NIS yang sudah ada akan di-skip (tidak diduplikat)</li>
                <li>File download dari Dapodik: <strong>Berkas > Format 8355</strong></li>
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
                    <label class="form-label">File Format 8355 (.xlsx) <span class="text-danger">*</span></label>
                    <input type="file" name="file_excel" class="form-control" accept=".xlsx" required>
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
