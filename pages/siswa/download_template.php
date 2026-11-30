<?php
/**
 * Generate template Excel format 8355 (Dapodik) secara on-the-fly
 */
require_once __DIR__ . '/../../includes/excel_reader.php';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$tmpFile = sys_get_temp_dir() . '/template_8355_' . uniqid() . '.xlsx';

$writer = new SimpleExcelWriter();

// Header sekolah (format 8355)
$writer->setRawData([
    // Baris 1: Judul
    ['DAFTAR SISWA - SISWI', '', '', '', '', '', '', '', '', '', '', 'Model 8355'],
    // Baris 2: Nama Sekolah
    ['Nama Sekolah', '', ': SMPIT SALSABILA', '', '', '', '', '', '', '', '', ''],
    // Baris 3: NPSN
    ['NSS / NPSN', '', ': 70016015', '', '', '', '', '', '', '', '', ''],
    // Baris 4: Alamat
    ['Alamat Sekolah', '', ': Jl. Ki Mangun Sarkoro No. 30 Bekasi Timur', '', '', '', '', '', '', '', '', ''],
    // Baris 5: Telpon
    ['No. Telpon', '', ': 021-82781573', '', '', '', '', '', '', '', '', ''],
    // Baris 6: Akreditasi
    ['Status Akreditasi', '', ': A', '', '', '', '', '', '', '', '', ''],
    // Baris 7: Header kolom
    ['Nomor', 'N I S', 'N I S N', 'Nama Siswa', 'L/P', 'Tempat Lahir', 'Tgl/Bln/Thn Lahir', 'Agama', 'Nama Ayah', 'Nama Ibu', 'Alamat Rumah', ''],
    // Baris 8: Sub-header tingkat
    ['Urut', '', '', '', '', '', '', '', '', '', '', ''],
    // Baris 9-11: Contoh data
    ['1', '2025001', '0081234001', 'Ahmad Rizki Pratama', 'L', 'Jakarta', '15 Mei 2010', 'Islam', 'Budi Pratama', 'Siti Aminah', 'Jl. Merdeka No. 10, Bekasi'],
    ['2', '2025002', '0081234002', 'Siti Nurhaliza', 'P', 'Bandung', '20 Agustus 2010', 'Islam', 'Ahmad Hidayat', 'Rina Wati', 'Jl. Sudirman No. 25, Bekasi'],
    ['3', '2025003', '0081234003', 'Muhammad Fadil', 'L', 'Bekasi', '14 Oktober 2010', 'Islam', 'Hasan Fadilah', 'Fatimah Azzahra', 'Jl. Ahmad Yani No. 8, Bekasi'],
]);

$writer->setColWidths([8, 15, 15, 28, 6, 15, 20, 10, 22, 22, 35, 15]);
$writer->save($tmpFile);

$filename = 'template_import_8355.xlsx';
$size = filesize($tmpFile);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $size);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

if (function_exists('ob_end_clean')) {
    ob_end_clean();
}

readfile($tmpFile);
unlink($tmpFile);
exit;
