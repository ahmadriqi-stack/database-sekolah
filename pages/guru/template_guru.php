<?php
/**
 * Download Template Excel Import Guru
 */
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../includes/excel_reader.php';

// Sample data guru
$sampleData = [
    ['198501152010011001', 'Ahmad Fadillah, S.Pd', 'L', 'Matematika', '081234567890', 'ahmad@email.com', 'Jakarta', '1985-01-15', 'Islam', 'Jl. Mawar No. 10', 'S1', 'Matematika'],
    ['199003202015022002', 'Siti Nurhaliza, S.Pd.I', 'P', 'Bahasa Indonesia', '081298765432', 'siti@email.com', 'Bandung', '1990-03-20', 'Islam', 'Jl. Melati No. 25', 'S1', 'Bahasa Indonesia'],
    ['198807012012031003', 'Budi Santoso, M.Pd', 'L', 'IPA', '081345678901', 'budi@email.com', 'Surabaya', '1988-07-01', 'Islam', 'Jl. Kenanga No. 5', 'S2', 'Biologi'],
];

$writer = new SimpleExcelWriter();
$writer->setHeaders(['NIP', 'Nama Lengkap', 'JK (L/P)', 'Mata Pelajaran', 'No. HP', 'Email', 'Tempat Lahir', 'Tanggal Lahir', 'Agama', 'Alamat', 'Pendidikan', 'Bidang Studi']);
$writer->setColWidths([20, 30, 8, 25, 15, 25, 15, 15, 10, 30, 10, 15]);

foreach ($sampleData as $row) {
    $writer->addRow($row);
}

$tmpFile = sys_get_temp_dir() . '/template_guru_' . uniqid() . '.xlsx';
$writer->save($tmpFile);

// Download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Template_Import_Guru.xlsx"');
header('Content-Length: ' . filesize($tmpFile));
header('Cache-Control: no-cache, must-revalidate');

readfile($tmpFile);
unlink($tmpFile);
exit;
?>
