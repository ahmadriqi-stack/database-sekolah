<?php
/**
 * Download Modul Ajar sebagai DOC
 * Supports: POST (from generator) and GET (from index with id)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// POST wajib CSRF (html_content = konten mentah dari browser)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
}

// $conn dari auth.php → koneksi.php

// â”€â”€ Field tambahan â”€â”€
$kompetensi_dasar = $indikator = $model_pembelajaran = $metode_pembelajaran = '';
$moda_pembelajaran = $lingkungan_belajar = $media_sarana = $target_peserta = $konteks = '';

// Get data from POST or database
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['html_content'])) {
    $fullHtml = sanitize_html($_POST['html_content']);
    $mata_pelajaran = $_POST['mata_pelajaran'] ?? '';
    $kelas = intval($_POST['kelas'] ?? 7);
    $fase = $_POST['fase'] ?? 'F';
    $tema = $_POST['tema'] ?? '';
    $sub_tema = $_POST['sub_tema'] ?? '';
    $alokasi_waktu = intval($_POST['alokasi_waktu'] ?? 2);
    $jumlah_pertemuan = intval($_POST['jumlah_pertemuan'] ?? 1);
} else {
    $id = intval($_GET['id'] ?? 0);
    if (!$id) die('ID tidak valid');

    $stmt = $conn->prepare("SELECT * FROM perangkat_pembelajaran WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    if (!$data) die('Data tidak ditemukan');

    $kontenRaw = $data['konten'];
    $decoded = json_decode($kontenRaw, true);
    $fullHtml = sanitize_html((is_array($decoded) && isset($decoded['full_html'])) ? $decoded['full_html'] : $kontenRaw);

    $mata_pelajaran = $data['mata_pelajaran'];
    $kelas = $data['kelas'];
    $fase = $data['fase'];
    $tema = $data['tema'];
    $sub_tema = $data['sub_tema'] ?? '';
    $alokasi_waktu = $data['alokasi_waktu'];
    $jumlah_pertemuan = $data['jumlah_pertemuan'];

    // Ambil field tambahan dari form_data JSON
    if (is_array($decoded) && isset($decoded['form_data'])) {
        $fd = $decoded['form_data'];
        $kompetensi_dasar = $fd['kompetensi_dasar'] ?? '';
        $indikator = $fd['indikator'] ?? '';
        $model_pembelajaran = $fd['model_pembelajaran'] ?? '';
        $metode_pembelajaran = $fd['metode_pembelajaran'] ?? '';
        $moda_pembelajaran = $fd['moda_pembelajaran'] ?? '';
        $lingkungan_belajar = $fd['lingkungan_belajar'] ?? '';
        $media_sarana = $fd['media_sarana'] ?? '';
        $target_peserta = $fd['target_peserta'] ?? '';
        $konteks = $fd['konteks'] ?? '';
    }
}

// School info
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$npsn = $sekolah['npsn'] ?? '';
$alamat = $sekolah['alamat'] ?? '';
$telp = $sekolah['telepon'] ?? '';
$email_sekolah = $sekolah['email'] ?? '';

// Logo
$logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) {
    $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
} elseif (!empty($sekolah['logo'])) {
    $logoFile = dirname(__DIR__, 2) . '/' . $sekolah['logo'];
    if (file_exists($logoFile)) {
        $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile));
    }
}

$conn->close();

// Build info line
$infoParts = [];
if ($npsn) $infoParts[] = "NPSN: $npsn";
if ($alamat) $infoParts[] = $alamat;
if ($telp) $infoParts[] = "Telp: $telp";
if ($email_sekolah) $infoParts[] = "Email: $email_sekolah";
$infoLine = implode(' | ', $infoParts);

$tahunAjaran = date('Y') . '/' . (date('Y') + 1);
$tanggalCetak = date('d M Y H:i');
$temaHtml = htmlspecialchars($tema);
$subTemaHtml = htmlspecialchars($sub_tema ?: '-');
$filename = "Modul_Ajar_" . str_replace(' ', '_', $mata_pelajaran) . "_Kelas{$kelas}_" . str_replace(' ', '_', $tema) . ".doc";

// Build DOC HTML
$html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">';
$html .= '<title>Modul Ajar - ' . $mata_pelajaran . '</title>';
$html .= '<style>';
$html .= '@page { size: A4; margin: 2cm 2.5cm; }';
$html .= 'body { font-family: "Times New Roman", serif; font-size: 12pt; line-height: 1.6; color: #000; margin: 0; padding: 20px; }';
$html .= '.header { text-align: center; border-bottom: 3px double #1e3a5f; padding-bottom: 15px; margin-bottom: 20px; }';
$html .= '.header .logo { width: 80px; height: 80px; object-fit: contain; margin-bottom: 5px; }';
$html .= '.header h1 { font-size: 14pt; font-weight: bold; text-transform: uppercase; margin: 5px 0; color: #1e3a5f; }';
$html .= '.header h2 { font-size: 12pt; font-weight: normal; margin: 3px 0; color: #334155; }';
$html .= '.header .info { font-size: 9pt; color: #64748b; margin-top: 5px; }';
$html .= '.title-section { text-align: center; margin: 20px 0; }';
$html .= '.title-section h2 { font-size: 14pt; font-weight: bold; text-transform: uppercase; color: #1e3a5f; }';
$html .= '.title-section .subtitle { font-size: 11pt; color: #334155; }';
$html .= '.meta-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 11pt; }';
$html .= '.meta-table td { padding: 5px 10px; border: 1px solid #e2e8f0; }';
$html .= '.meta-table td:first-child { width: 150px; font-weight: bold; background: #f8fafc; }';
$html .= 'h3 { font-size: 12pt; color: #1e3a5f; border-bottom: 2px solid #3b82f6; padding-bottom: 5px; margin-top: 20px; }';
$html .= 'ol, ul { margin-left: 20px; margin-bottom: 10px; } li { margin-bottom: 5px; }';
$html .= '.footer { margin-top: 40px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 9pt; color: #64748b; text-align: center; }';
$html .= '.tanda-tangan { text-align: right; margin-top: 40px; font-size: 11pt; }';
$html .= '.tanda-tangan .nama { font-weight: bold; text-decoration: underline; }';
$html .= '</style></head><body>';

// KOP
$html .= '<div class="header">';
if ($logoBase64) $html .= '<img src="' . $logoBase64 . '" alt="Logo" class="logo">';
$html .= '<h1>' . $nama_sekolah . '</h1>';
$html .= '<h2>Sekolah Menengah Pertama Islam Terpadu</h2>';
$html .= '<div class="info">' . $infoLine . '</div></div>';

// JUDUL
$html .= '<div class="title-section">';
$html .= '<h2>MODUL AJAR</h2>';
$html .= '<div class="subtitle">Kurikulum Merdeka &mdash; Tahun Ajaran ' . $tahunAjaran . '</div></div>';

// INFO
$html .= '<table class="meta-table">';
$html .= '<tr><td>Mata Pelajaran</td><td>' . $mata_pelajaran . '</td></tr>';
$html .= '<tr><td>Kelas / Fase</td><td>Kelas ' . $kelas . ' / Fase ' . $fase . '</td></tr>';
$html .= '<tr><td>Tema</td><td>' . $temaHtml . '</td></tr>';
$html .= '<tr><td>Sub Tema</td><td>' . $subTemaHtml . '</td></tr>';
$html .= '<tr><td>Alokasi Waktu</td><td>' . $alokasi_waktu . ' JP Ã— ' . $jumlah_pertemuan . ' Pertemuan (' . ($alokasi_waktu * $jumlah_pertemuan) . ' JP)</td></tr>';
if ($model_pembelajaran) $html .= '<tr><td>Model Pembelajaran</td><td>' . htmlspecialchars($model_pembelajaran) . '</td></tr>';
if ($metode_pembelajaran) $html .= '<tr><td>Metode</td><td>' . htmlspecialchars($metode_pembelajaran) . '</td></tr>';
if ($moda_pembelajaran) $html .= '<tr><td>Moda Pembelajaran</td><td>' . htmlspecialchars($moda_pembelajaran) . '</td></tr>';
if ($lingkungan_belajar) $html .= '<tr><td>Lingkungan Belajar</td><td>' . htmlspecialchars($lingkungan_belajar) . '</td></tr>';
if ($media_sarana) $html .= '<tr><td>Media & Sarana</td><td>' . htmlspecialchars($media_sarana) . '</td></tr>';
if ($target_peserta) $html .= '<tr><td>Target Peserta Didik</td><td>' . htmlspecialchars($target_peserta) . '</td></tr>';
$html .= '</table>';

// KONTEN
$html .= '<div style="font-size:11pt; line-height:1.6;">' . $fullHtml . '</div>';

// TANDA TANGAN
$html .= '<div class="tanda-tangan"><p>Diketahui oleh,<br>Kepala Sekolah</p>';
$html .= '<br><br><br><p class="nama">________________________</p>';
$html .= '<p>NIP. _______________</p></div>';

// FOOTER
$html .= '<div class="footer"><p>Dokumen ini dihasilkan oleh Sistem e-Rapor SMPIT Salsabila â€” Modul Ajar Kurikulum Merdeka</p>';
$html .= '<p>Dicetak pada: ' . $tanggalCetak . '</p></div>';

$html .= '</body></html>';

// Output as DOC
header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo $html;
exit();
?>
