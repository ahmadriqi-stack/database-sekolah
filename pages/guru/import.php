<?php
$page_title = 'Import Guru dari Excel';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

$message = '';
$error = '';

// Proses import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    check_csrf();
    $file = $_FILES['file_excel'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal mengupload file!';
    } elseif ($file['size'] > 5242880) { // Max 5MB
        $error = 'Ukuran file terlalu besar! Maksimal 5MB.';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
            $error = 'Format file tidak didukung! Gunakan .xlsx, .xls, atau .csv';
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
            } elseif ($ext === 'xls') {
                // Use PhpSpreadsheet for both XML and binary BIFF .xls
                if (class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory') || file_exists(__DIR__ . '/../../vendor/autoload.php')) {
                    try {
                        if (!class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
                            require_once __DIR__ . '/../../vendor/autoload.php';
                        }
                        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
                        $spreadsheet = $reader->load($file['tmp_name']);
                        $sheet = $spreadsheet->getActiveSheet();
                        $rows = [];
                        foreach ($sheet->getRowIterator() as $row) {
                            $cellIterator = $row->getCellIterator();
                            $cellIterator->setIterateOnlyExistingCells(false);
                            $rowData = [];
                            foreach ($cellIterator as $cell) {
                                $val = $cell->getValue();
                                $rowData[] = $val !== null ? trim((string)$val) : '';
                            }
                            while (!empty($rowData) && end($rowData) === '') array_pop($rowData);
                            if (!empty($rowData)) $rows[] = $rowData;
                        }
                        $spreadsheet->disconnectWorksheets();
                    } catch (\Exception $e) {
                        // Fallback to SimpleExcelReader for XML Spreadsheet 2003
                        $reader = new SimpleExcelReader();
                        $rows = $reader->read($file['tmp_name']);
                    }
                } else {
                    // Check if XML Spreadsheet 2003
                    $handle = fopen($file['tmp_name'], 'r');
                    $header = fread($handle, 200);
                    fclose($handle);
                    if (strpos($header, '<?xml') !== false || strpos($header, '<Workbook') !== false) {
                        $reader = new SimpleExcelReader();
                        $rows = $reader->read($file['tmp_name']);
                    } else {
                        $error = 'Format .xls binary belum didukung. Install PhpSpreadsheet atau konversi ke .xlsx.';
                        $rows = [];
                    }
                }
            } else {
                $reader = new SimpleExcelReader();
                $rows = $reader->read($file['tmp_name']);
            }
            }

            // Check for format error
            if ($error !== '') {
                // Don't process, keep error message
            } elseif (!empty($rows)) {
                $imported = 0;
                $skipped = 0;

                // Auto-detect: cari baris yang punya data (nama + JK)
                $startRow = 0;
                for ($i = 0; $i < min(20, count($rows)); $i++) {
                    $row = $rows[$i];
                    // Cek apakah baris ini punya "Nama" di kolom manapun
                    $found = false;
                    foreach ($row as $cell) {
                        $lower = strtolower(trim($cell ?? ''));
                        if (strpos($lower, 'nama') !== false || strpos($lower, 'no.') !== false) {
                            $found = true;
                            break;
                        }
                    }
                    if ($found) {
                        $startRow = $i + 1;
                        break;
                    }
                }

                // Mapping kolom otomatis
                $colMap = [
                    'nip' => 0,
                    'nama' => 1,
                    'jk' => 2,
                    'jabatan' => 3,
                    'no_hp' => 4,
                    'email' => 5,
                ];

                // Coba deteksi kolom dari header
                if ($startRow > 0) {
                    $header = $rows[$startRow - 1];
                    foreach ($header as $ci => $cell) {
                        $lower = strtolower(trim($cell ?? ''));
                        if (strpos($lower, 'nip') !== false || strpos($lower, 'niy') !== false || strpos($lower, 'nuptk') !== false) {
                            $colMap['nip'] = $ci;
                        } elseif (strpos($lower, 'nama') !== false && strpos($lower, 'ayah') === false && strpos($lower, 'ibu') === false) {
                            $colMap['nama'] = $ci;
                        } elseif ($lower === 'jk' || strpos($lower, 'jenis kelamin') !== false || $lower === 'l/p') {
                            $colMap['jk'] = $ci;
                        } elseif (strpos($lower, 'mata') !== false || strpos($lower, 'jabatan') !== false || strpos($lower, 'pelajaran') !== false || strpos($lower, 'bidang') !== false) {
                            $colMap['jabatan'] = $ci;
                        } elseif (strpos($lower, 'hp') !== false || strpos($lower, 'telp') !== false || strpos($lower, 'telepon') !== false) {
                            $colMap['no_hp'] = $ci;
                        } elseif (strpos($lower, 'email') !== false) {
                            $colMap['email'] = $ci;
                        } elseif (strpos($lower, 'tempat') !== false) {
                            $colMap['tempat_lahir'] = $ci;
                        } elseif (strpos($lower, 'tanggal') !== false || strpos($lower, 'lahir') !== false) {
                            $colMap['tgl_lahir'] = $ci;
                        } elseif (strpos($lower, 'agama') !== false) {
                            $colMap['agama'] = $ci;
                        } elseif (strpos($lower, 'alamat') !== false) {
                            $colMap['alamat'] = $ci;
                        } elseif (strpos($lower, 'pendidikan') !== false) {
                            $colMap['pendidikan'] = $ci;
                        } elseif (strpos($lower, 'bidang') !== false) {
                            $colMap['bidang_studi'] = $ci;
                        }
                    }
                }

                for ($i = $startRow; $i < count($rows); $i++) {
                    $row = $rows[$i];

                    // Skip baris kosong
                    $nonEmpty = array_filter($row, function($v) { return trim($v ?? '') !== ''; });
                    if (count($nonEmpty) < 2) { $skipped++; continue; }

                    $nip = trim($row[$colMap['nip']] ?? '');
                    $nama = trim($row[$colMap['nama']] ?? '');
                    $jk = strtoupper(trim($row[$colMap['jk']] ?? ''));
                    $mata_kuliah = trim($row[$colMap['jabatan']] ?? '');
                    $no_hp = trim($row[$colMap['no_hp']] ?? '');
                    $email = trim($row[$colMap['email']] ?? '');
                    $tempat_lahir = trim($row[$colMap['tempat_lahir'] ?? ''] ?? '');
                    $tgl_lahir = trim($row[$colMap['tgl_lahir'] ?? ''] ?? '');
                    $agama = trim($row[$colMap['agama'] ?? ''] ?? '');
                    $alamat = trim($row[$colMap['alamat'] ?? ''] ?? '');
                    $pendidikan = trim($row[$colMap['pendidikan'] ?? ''] ?? '');
                    $bidang_studi = trim($row[$colMap['bidang_studi'] ?? ''] ?? '');

                    // Validasi: nama wajib, JK harus L/P
                    if (empty($nama)) { $skipped++; continue; }

                    // Normalisasi JK
                    $unknown_jk = false;
                    if (strpos($jk, 'LAKI') !== false || $jk === 'L' || $jk === 'LK') {
                        $jk = 'L';
                    } elseif (strpos($jk, 'PEREMPUAN') !== false || $jk === 'P' || $jk === 'PR') {
                        $jk = 'P';
                    } else {
                        $unknown_jk = ($jk !== '');
                        $jk = '';
                    }

                    // Cek duplikat
                    $is_duplicate = false;
                    if ($nip) {
                        $cek = $conn->prepare("SELECT id FROM guru WHERE nip=? LIMIT 1");
                        $cek->bind_param("s", $nip);
                        $cek->execute();
                        $cek_result = $cek->get_result();
                        if ($cek_result && $cek_result->num_rows > 0) {
                            $is_duplicate = true;
                        }
                        $cek->close();
                    }
                    if (!$is_duplicate && !$nip && !empty($nama)) {
                        $cek = $conn->prepare("SELECT id FROM guru WHERE nama_lengkap=? AND (nip IS NULL OR nip='') LIMIT 1");
                        $cek->bind_param("s", $nama);
                        $cek->execute();
                        $cek_result = $cek->get_result();
                        if ($cek_result && $cek_result->num_rows > 0) {
                            $is_duplicate = true;
                        }
                        $cek->close();
                    }
                    if ($is_duplicate) {
                        $skipped++;
                        continue;
                    }

                    $stmt = $conn->prepare("INSERT INTO guru (nip, nama_lengkap, jenis_kelamin, mata_kuliah, no_hp, email, tempat_lahir, tanggal_lahir, agama, alamat, pendidikan, bidang_studi, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')");
                    $stmt->bind_param("ssssssssssss", $nip, $nama, $jk, $mata_kuliah, $no_hp, $email, $tempat_lahir, $tgl_lahir, $agama, $alamat, $pendidikan, $bidang_studi);

                    if ($stmt->execute()) $imported++;
                    else $skipped++;
                    $stmt->close();
                }

                $message = "Import selesai! Berhasil: $imported, Gagal/Skip: $skipped";
            } elseif ($error === '') {
                $error = 'Gagal membaca file atau file kosong!';
            }
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.import-hero {
    background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 50%, #60a5fa 100%);
    border-radius: 20px; padding: 1.5rem 2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
    box-shadow: 0 8px 32px rgba(37,99,235,0.35);
}
.import-hero::before {
    content: ''; position: absolute; top: -80px; right: -60px;
    width: 260px; height: 260px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    border-radius: 50%;
}
.import-hero h4 { font-size: 1.25rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; }
.import-hero p { font-size: 0.8rem; opacity: 0.8; margin-bottom: 0; position: relative; z-index: 1; }
.import-hero .hero-badge {
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.18);
    position: relative; z-index: 1;
}
.import-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.78rem; font-weight: 600;
    padding: 0.5rem 1rem; transition: all 0.25s ease;
}
.import-hero .hero-actions .btn:hover {
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* Steps */
.import-steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.8rem; margin-bottom: 1rem; }
.import-step {
    background: #fff; border-radius: 14px; padding: 1rem 1.1rem;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    display: flex; align-items: flex-start; gap: 0.8rem;
    transition: all 0.25s ease; position: relative; overflow: hidden;
}
.import-step:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
.import-step .step-num {
    width: 36px; height: 36px; border-radius: 10px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem; font-weight: 800; color: #fff;
}
.import-step .step-title { font-size: 0.82rem; font-weight: 700; color: #1e293b; margin-bottom: 0.15rem; }
.import-step .step-desc { font-size: 0.72rem; color: #94a3b8; line-height: 1.4; }

/* Upload zone */
.upload-zone {
    background: #fff; border-radius: 16px; padding: 2rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.05); border: 1px solid #f1f5f9;
    text-align: center; transition: all 0.3s ease;
}
.upload-zone.dragover {
    border-color: #2563eb; background: #eff6ff;
    box-shadow: 0 0 0 4px rgba(37,99,235,0.1);
}
.upload-zone .upload-icon {
    width: 72px; height: 72px; border-radius: 18px; margin: 0 auto 1rem;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem; background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #2563eb;
}
.upload-zone h5 { font-size: 1rem; font-weight: 700; color: #1e293b; margin-bottom: 0.3rem; }
.upload-zone p { font-size: 0.78rem; color: #94a3b8; margin-bottom: 0.8rem; }
.upload-zone .file-types {
    display: flex; gap: 0.4rem; justify-content: center; flex-wrap: wrap; margin-top: 0.8rem;
}
.upload-zone .file-type {
    background: #f1f5f9; border-radius: 8px; padding: 0.3em 0.7em;
    font-size: 0.68rem; font-weight: 600; color: #64748b;
    display: flex; align-items: center; gap: 4px;
}
.upload-zone .file-type i { font-size: 0.8rem; }
#fileInput { display: none; }
.fileName {
    background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px;
    padding: 0.6rem 1rem; margin-top: 0.8rem; display: none;
    font-size: 0.82rem; color: #065f46; font-weight: 600;
    align-items: center; gap: 0.5rem;
}
.fileName.show { display: flex; }
.fileName .remove-file {
    margin-left: auto; background: #ef4444; color: #fff; border: none;
    border-radius: 6px; padding: 0.15em 0.5em; font-size: 0.7rem; cursor: pointer;
}

/* Mapping table */
.mapping-card {
    background: #fff; border-radius: 14px; overflow: hidden;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    margin-bottom: 1rem;
}
.mapping-card .card-header {
    background: #f8fafc; border-bottom: 1px solid #f1f5f9;
    padding: 0.8rem 1rem; font-size: 0.82rem; font-weight: 700; color: #475569;
}
.mapping-table { width: 100%; font-size: 0.78rem; border-collapse: collapse; }
.mapping-table th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.3px; color: #64748b; background: #fafbfc;
    padding: 0.6rem 0.8rem; border-bottom: 2px solid #e2e8f0;
}
.mapping-table td { padding: 0.55rem 0.8rem; border-bottom: 1px solid #f1f5f9; }
.mapping-table tr:hover td { background: #f8fafc; }
.mapping-table .col-arrow { color: #2563eb; font-size: 1rem; text-align: center; }
.mapping-table code {
    background: #eff6ff; color: #1e40af; padding: 0.15em 0.5em;
    border-radius: 4px; font-size: 0.72rem; font-weight: 600;
}

@media (max-width: 767.98px) {
    .import-steps { grid-template-columns: 1fr; }
    .import-hero { padding: 1.2rem 1rem; }
}
</style>

<!-- HERO -->
<div class="import-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-file-earmark-excel me-2"></i>Import Guru dari Excel</h4>
            <p>Upload file Excel untuk menambah data guru secara massal</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap hero-actions">
            <a href="<?= base_url('/pages/guru/template_guru.php') ?>" class="btn btn-light">
                <i class="bi bi-download me-1"></i>Download Template
            </a>
            <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i>Kembali
            </a>
        </div>
    </div>
</div>

<!-- LANGKAH -->
<div class="import-steps">
    <div class="import-step">
        <div class="step-num" style="background:linear-gradient(135deg,#2563eb,#3b82f6);">1</div>
        <div>
            <div class="step-title">Download Template</div>
            <div class="step-desc">Unduh file template Excel, isi data guru sesuai format yang tersedia.</div>
        </div>
    </div>
    <div class="import-step">
        <div class="step-num" style="background:linear-gradient(135deg,#f59e0b,#fbbf24);">2</div>
        <div>
            <div class="step-title">Upload File</div>
            <div class="step-desc">Upload file Excel (.xlsx/.xls) atau CSV yang sudah terisi data guru.</div>
        </div>
    </div>
    <div class="import-step">
        <div class="step-num" style="background:linear-gradient(135deg,#10b981,#34d399);">3</div>
        <div>
            <div class="step-title">Import Selesai</div>
            <div class="step-desc">Sistem otomatis mendeteksi kolom & mengimport data guru.</div>
        </div>
    </div>
</div>

<!-- ALERTS -->
<?php if ($message): ?>
    <div class="alert alert-success" style="border-radius:12px; border:none; box-shadow:0 2px 12px rgba(16,185,129,0.15);">
        <i class="bi bi-check-circle-fill me-1"></i> <?= e($message) ?>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger" style="border-radius:12px; border:none; box-shadow:0 2px 12px rgba(239,68,68,0.15);">
        <i class="bi bi-exclamation-circle-fill me-1"></i> <?= e($error) ?>
    </div>
<?php endif; ?>

<!-- UPLOAD ZONE -->
<div class="upload-zone" id="dropZone">
    <div class="upload-icon"><i class="bi bi-cloud-arrow-up"></i></div>
    <h5>Seret & lepas file di sini</h5>
    <p>atau klik tombol di bawah untuk memilih file</p>
    <button type="button" class="btn btn-primary btn-sm px-4 py-2" onclick="document.getElementById('fileInput').click()" style="border-radius:10px; font-weight:600;">
        <i class="bi bi-folder2-open me-1"></i>Pilih File
    </button>
    <input type="file" id="fileInput" accept=".xlsx,.xls,.csv" onchange="handleFile(this)">
    <div class="fileName" id="fileName">
        <i class="bi bi-file-earmark-excel"></i>
        <span id="fileNameText"></span>
        <button type="button" class="remove-file" onclick="removeFile()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="file-types">
        <span class="file-type"><i class="bi bi-file-earmark-excel" style="color:#10b981;"></i>.xlsx</span>
        <span class="file-type"><i class="bi bi-file-earmark-excel" style="color:#2563eb;"></i>.xls</span>
        <span class="file-type"><i class="bi bi-filetype-csv" style="color:#f59e0b;"></i>.csv</span>
        <span class="file-type"><i class="bi bi-hdd"></i>Maks 5MB</span>
    </div>
</div>

<!-- FORM ACTUAL (hidden until file selected) -->
<form method="POST" enctype="multipart/form-data" id="importForm" style="display:none;">
    <?= csrf_field() ?>
    <input type="file" name="file_excel" id="realFileInput">
    <div class="text-center mt-3">
        <button type="submit" class="btn btn-success btn-lg px-5 py-2" style="border-radius:12px; font-weight:700; box-shadow:0 4px 16px rgba(16,185,129,0.3);">
            <i class="bi bi-upload me-2"></i>Import Sekarang
        </button>
    </div>
</form>

<!-- MAPPING TABLE -->
<div class="mapping-card" style="margin-top:1rem;">
    <div class="card-header">
        <i class="bi bi-diagram-3 me-2"></i>Auto-Deteksi Kolom Excel
        <span class="float-end" style="font-weight:500; font-size:0.72rem; color:#94a3b8;">Header Excel dipetakan otomatis</span>
    </div>
    <div class="table-responsive">
        <table class="mapping-table">
            <thead>
                <tr>
                    <th width="40">#</th>
                    <th>Header di Excel</th>
                    <th width="50"></th>
                    <th>Kolom Database</th>
                    <th width="120">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td><code>NIY / NIP / NUPTK</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">NIP</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>2</td>
                    <td><code>Nama</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Nama Lengkap</td>
                    <td style="color:#ef4444; font-size:0.72rem;">*Wajib</td>
                </tr>
                <tr>
                    <td>3</td>
                    <td><code>JK / Jenis Kelamin / L/P</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Jenis Kelamin</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">L atau P</td>
                </tr>
                <tr>
                    <td>4</td>
                    <td><code>Jabatan / Bidang / Mata Pelajaran</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Mata Pelajaran</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>5</td>
                    <td><code>HP / Telp / Telepon</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">No. HP</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>6</td>
                    <td><code>Email</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Email</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>7</td>
                    <td><code>Tempat Lahir</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Tempat Lahir</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>8</td>
                    <td><code>Tanggal Lahir</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Tanggal Lahir</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Format: YYYY-MM-DD</td>
                </tr>
                <tr>
                    <td>9</td>
                    <td><code>Agama</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Agama</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>10</td>
                    <td><code>Alamat</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Alamat</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
                <tr>
                    <td>11</td>
                    <td><code>Pendidikan</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Pendidikan</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">S1, S2, dll</td>
                </tr>
                <tr>
                    <td>12</td>
                    <td><code>Bidang Studi</code></td>
                    <td class="col-arrow"><i class="bi bi-arrow-right"></i></td>
                    <td style="font-weight:600;">Bidang Studi</td>
                    <td style="color:#94a3b8; font-size:0.72rem;">Opsional</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');
const realFileInput = document.getElementById('realFileInput');
const importForm = document.getElementById('importForm');
const fileName = document.getElementById('fileName');
const fileNameText = document.getElementById('fileNameText');

// Drag & drop
dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('dragover'); });
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('dragover'));
dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('dragover');
    if (e.dataTransfer.files.length > 0) {
        fileInput.files = e.dataTransfer.files;
        handleFile(fileInput);
    }
});

function handleFile(input) {
    const file = input.files[0];
    if (!file) return;

    const ext = file.name.split('.').pop().toLowerCase();
    if (!['xlsx','xls','csv'].includes(ext)) {
        alert('Format tidak didukung! Gunakan .xlsx, .xls, atau .csv');
        input.value = '';
        return;
    }
    if (file.size > 5242880) {
        alert('Ukuran file terlalu besar! Maksimal 5MB.');
        input.value = '';
        return;
    }

    fileNameText.textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
    fileName.classList.add('show');
    dropZone.style.display = 'none';

    // Transfer file ke real input & show form
    const dt = new DataTransfer();
    dt.items.add(file);
    realFileInput.files = dt.files;
    importForm.style.display = 'block';
}

function removeFile() {
    fileInput.value = '';
    realFileInput.value = '';
    importForm.style.display = 'none';
    fileName.classList.remove('show');
    dropZone.style.display = 'block';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
