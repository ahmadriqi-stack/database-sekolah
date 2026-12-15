<?php
$page_title = 'Cetak Rapor';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Semua guru (bukan hanya wali kelas) boleh buka cetak rapor.
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
if (!is_array($ta_aktif)) $ta_aktif = [];

$siswa_id = intval($_GET['id'] ?? 0);
if (!$siswa_id) redirect(base_url('/pages/rapor/index.php'));

$siswa = null;
$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
if ($stmt_s) {
    $stmt_s->bind_param("i", $siswa_id);
    $stmt_s->execute();
    $siswa = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();
}
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan!'); redirect(base_url('/pages/rapor/index.php')); }

// Scope: admin atau wali kelas rombel siswa (guru non-wali tidak boleh cetak rapor lain)
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id'] ?? 0))) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel siswa ini.');
    redirect(base_url('/pages/rapor/index.php'));
}

require __DIR__ . '/_rapor_data.php';

ob_start();
?>
<!DOCTYPE html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAPOR PSAT KURMER 7B — <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></title>
    <style>
        @page {
            size: 210mm 330mm;
            margin: 3mm 15mm 12mm 15mm; /* Atas dinaikkan ke 3mm */
        }
        html, body {
            margin: 0 !important;
            padding: 0 !important;
        }
        /* Hilangkan jarak atas bawaan pada tag judul rapor */
        h1, h2, h3, .judul-rapor {
            margin-top: 0 !important;
            padding-top: 0 !important;
        }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        html { height: 100%; }
body { font-family: Arial, sans-serif; font-size: 10pt; line-height: 1.25; color: #111; background: #fff; height: 100%; }
        .container { width: 100%; margin: 0 auto; min-height: 100%; }

        /* Kontainer halaman pertama — footer terkunci di bawah F4 */
        .halaman-1 { width: 100%; height: 305mm; display: flex; flex-direction: column; justify-content: space-between; box-sizing: border-box; }

        /* Tabel Intrakurikuler */
        .tabel-rapor { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8.5pt; line-height: 1.25; }
        .tabel-rapor th, .tabel-rapor td { border: 1px solid #000; padding: 3px 5px; vertical-align: middle; word-wrap: break-word; }
        .tabel-rapor thead th { background-color: #d9ead3 !important; font-weight: bold; text-align: center; padding: 4px; }
        .col-no { width: 5%; text-align: center; }
        .col-mapel { width: 26%; text-align: left; }
        .col-nilai { width: 9%; text-align: center; font-weight: bold; }
        .col-capaian { width: 60%; text-align: justify; font-size: 8pt; }

        /* Footer halaman */
        .footer-rapor { border-top: 1px solid #000; padding-top: 3px; font-size: 7.5pt; margin-top: auto; }
        .no-print { margin-bottom: 10px; text-align: right; }
        .btn-print { background: linear-gradient(135deg, #2563eb, #3b82f6); color: #fff; border: none; padding: 8px 18px; font-size: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; box-shadow: 0 2px 8px rgba(37,99,235,0.3); }
        .btn-back { background: #6b7280; color: #fff; border: none; padding: 8px 18px; font-size: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; text-decoration: none; display: inline-block; }
        .header, .header-rapor { text-align: center; margin-top: -5px !important; padding-top: 0 !important; margin-bottom: 10px; padding-bottom: 0; }
        .header-title, .header-school { font-family: "Arial Narrow", Arial, sans-serif; font-size: 16pt; font-weight: 800; text-transform: uppercase; letter-spacing: .2px; margin: 0; line-height: 1.25; }
        .id-table { width: 100%; margin-bottom: 8px; border-collapse: collapse; table-layout: fixed; font-size: 10pt; font-weight: 700; }
        .id-table td { padding: 2px 3px; vertical-align: top; font-size: 10pt; text-align: justify; }
        .id-table .lbl { white-space: nowrap; width: 1%; color: #111; text-align: left; }
        .id-table td:nth-child(1) { width: 22%; }
        .id-table td:nth-child(2) { width: 2%; padding-left: 0; padding-right: 1px; }
        .id-table td:nth-child(3) { width: 34%; }
        .id-table td:nth-child(4) { width: 17%; padding-left: 18px; }
        .id-table td:nth-child(5) { width: 2%; padding-left: 0; padding-right: 1px; }
        .id-table td:nth-child(6) { width: 23%; }
        .id-table .address-value { white-space: nowrap; text-align: left; }
        .sec { background: #d9e5bd; font-weight: 700; text-transform: uppercase; font-size: 10pt; padding: 3px 4px; border: 1px solid #111; margin-top: 7px; letter-spacing: 0; }
        table.dt { width: 100%; border-collapse: collapse; font-size: 9pt; }
        table.dt th, table.dt td { border: 1px solid #111; padding: 5px 6px; vertical-align: middle; line-height: 1.4; }
	table.dt td:last-child { vertical-align: top; }
        table.dt th { background: #fff; text-align: center; font-weight: 700; font-size: 9pt; }
        table.dt .subject-name { white-space: nowrap; }
        .box { border: 1px solid #111; padding: 7px 4px; min-height: 40px; font-size: 10pt; margin-bottom: 8px; line-height: 1.35; }
        .decision { width: 62%; border: 1px solid #111; padding: 5px 4px; margin-top: 8px; font-size: 10pt; line-height: 1.3; }
        .decision-title { font-weight: 700; margin-bottom: 3px; }
        .sig { width: 100%; margin-top: 13px; border-collapse: collapse; font-size: 10pt; }
        .sig td { text-align: center; vertical-align: top; padding: 2px; }
        .sig-space td { height: 80px; padding: 0; line-height: 80px; }
        .page-footer { text-align: left; font-size: 9pt; color: #111; border-top: 1px solid #111; padding-top: 3px; font-style: normal; width: 100%; }
        .page-break { display: block; height: 0; min-height: 0; clear: both; page-break-before: always; break-before: page; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: 700; }
        @media print {
            .no-print { display: none !important; }
            body { background: none; }
            .container { width: 100%; max-width: none; margin: 0; min-height: 100%; }
            .page-two { page-break-before: always; break-before: page; }
            .box, .sec { page-break-inside: avoid; break-inside: avoid; }
            table.dt tr { page-break-inside: auto; break-inside: auto; }
            table.dt td { page-break-inside: auto; break-inside: auto; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
    </div>
    <?php include __DIR__ . '/_rapor_htmlbody.php'; ?>
</div>
</body>
</html>
<?php
$html = ob_get_clean();
require_once __DIR__ . '/../../vendor/autoload.php';
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper([0, 0, 595.28, 935.43], 'portrait');
$dompdf->render();
$canvas = $dompdf->getCanvas();
$canvas->page_script(function ($pageNumber, ...$args) use ($siswa, $nama_sekolah) {
    $canvas = $args[1];
    $fontMetrics = $args[2];
    $font = $fontMetrics->getFont('Arial Narrow', 'normal');
    $label = str_pad((string)$pageNumber, 2, '0', STR_PAD_LEFT) . '|' . strtoupper($siswa['nama_lengkap']) . ' | ' . $siswa['nama_kelas'] . ' | ' . $nama_sekolah;
    $canvas->line(42.52, 914.17, 552.76, 914.17, [0, 0, 0], 0.5);
    $canvas->text(42.52, 918.5, $label, $font, 8);
});
$filename = 'Rapor_' . preg_replace('/[^A-Za-z0-9_-]/', '_', strtoupper($siswa['nama_lengkap'])) . '_' . $siswa['nama_kelas'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $dompdf->output();