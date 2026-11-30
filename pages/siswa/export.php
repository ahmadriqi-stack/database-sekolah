<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

// Query data siswa
$result = $conn->query("SELECT s.*, r.nama_kelas FROM siswa s LEFT JOIN rombel r ON s.rombel_id=r.id ORDER BY s.nama_lengkap ASC");

// Buat Excel
$writer = new SimpleExcelWriter();
$writer->setHeaders(['No', 'NIS', 'NISN', 'Nama Lengkap', 'Jenis Kelamin', 'Tempat Lahir', 'Tanggal Lahir', 'Agama', 'Alamat', 'No HP', 'Nama Orang Tua', 'No HP Orang Tua', 'Kelas', 'Status']);
$writer->setColWidths([5, 15, 15, 25, 15, 15, 15, 12, 30, 15, 20, 15, 12, 10]);

$no = 1;
while ($row = $result->fetch_assoc()) {
    $writer->addRow([
        $no++,
        $row['nis'] ?? '',
        $row['nisn'] ?? '',
        $row['nama_lengkap'] ?? '',
        $row['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan',
        $row['tempat_lahir'] ?? '',
        $row['tanggal_lahir'] ?? '',
        $row['agama'] ?? '',
        $row['alamat'] ?? '',
        $row['no_hp'] ?? '',
        $row['nama_ortu'] ?? '',
        $row['no_hp_ortu'] ?? '',
        $row['nama_kelas'] ?? '',
        $row['status'] ?? ''
    ]);
}

$filename = 'data_siswa_' . date('Y-m-d') . '.xlsx';
$tmpFile = sys_get_temp_dir() . '/' . $filename;
$writer->save($tmpFile);

// Download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmpFile));
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($tmpFile);
unlink($tmpFile);
exit;
