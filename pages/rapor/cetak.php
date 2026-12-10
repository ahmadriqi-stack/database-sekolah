<?php
$page_title = 'Cetak Rapor';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$siswa_id = intval($_GET['id'] ?? 0);
if (!$siswa_id) redirect(base_url('/pages/rapor/index.php'));

$stmt_s = $conn->prepare("SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
if ($stmt_s) {
    $stmt_s->bind_param("i", $siswa_id);
    $stmt_s->execute();
    $siswa = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();
}
if (!$siswa) { set_flash('danger', 'Siswa tidak ditemukan!'); redirect(base_url('/pages/rapor/index.php')); }

// Wali kelas hanya boleh cetak rapor siswa rombel yang diampunya
if (get_user_role() !== 'admin' && !is_wali_kelas($conn, intval($siswa['rombel_id'] ?? 0))) {
    http_response_code(403);
    echo 'Akses ditolak — hanya wali kelas rombel tersebut';
    exit;
}

$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
if (!is_array($ta_aktif)) $ta_aktif = [];

require __DIR__ . '/_rapor_data.php';

ob_start();
?>
<!DOCTYPE html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAPOR PSAT KURMER 7B — <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></title>
    <style>
        @page { size: 210mm 330mm; margin: 4mm 15mm 18mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { font-family: Arial, sans-serif; font-size: 10pt; line-height: 1.25; color: #111; background: #fff; margin: 0; padding: 0; }
        .container { width: 100%; margin: 0 auto; min-height: 305mm; }
        .no-print { margin-bottom: 10px; text-align: right; }
        .btn-print { background: linear-gradient(135deg, #2563eb, #3b82f6); color: #fff; border: none; padding: 8px 18px; font-size: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; box-shadow: 0 2px 8px rgba(37,99,235,0.3); }
        .btn-back { background: #6b7280; color: #fff; border: none; padding: 8px 18px; font-size: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; text-decoration: none; display: inline-block; }
        .header { text-align: center; margin-top: -2mm; margin-bottom: 12px; padding-bottom: 0; }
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
        table.dt th, table.dt td { border: 1px solid #111; padding: 3px 3px; vertical-align: middle; }
        table.dt th { background: #d9e5bd; text-align: center; font-weight: 700; font-size: 9pt; }
        table.dt .subject-name { white-space: nowrap; }
        .box { border: 1px solid #111; padding: 7px 4px; min-height: 40px; font-size: 10pt; margin-bottom: 8px; line-height: 1.35; }
        .decision { width: 62%; border: 1px solid #111; padding: 5px 4px; margin-top: 8px; font-size: 10pt; line-height: 1.3; }
        .decision-title { font-weight: 700; margin-bottom: 3px; }
        .sig { width: 100%; margin-top: 13px; border-collapse: collapse; font-size: 10pt; }
        .sig td { text-align: center; vertical-align: top; padding: 2px; }
        .sig-space td { height: 80px; padding: 0; line-height: 80px; }
        .page-footer { position: fixed; bottom: 0; left: 0; right: 0; text-align: left; font-size: 9pt; color: #111; border-top: 1px solid #111; padding-top: 3px; font-style: normal; z-index: 999; width: 100%; }
        .page-break { display: block; height: 0; min-height: 0; clear: both; page-break-before: always; break-before: page; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: 700; }
        @media print {
            .no-print { display: none !important; }
            body { background: none; }
            .container { width: 100%; max-width: none; margin: 0; min-height: 305mm; }
            .page-two { page-break-before: always; break-before: page; }
            tr, .box, .sec { page-break-inside: avoid; break-inside: avoid; }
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
    $font = $fontMetrics->getFont('Arial', 'normal');
    $label = str_pad((string)$pageNumber, 2, '0', STR_PAD_LEFT) . '|' . strtoupper($siswa['nama_lengkap']) . ' | ' . $siswa['nama_kelas'] . ' | ' . $nama_sekolah;
    $canvas->line(42.52, 914.17, 552.76, 914.17, [0, 0, 0], 0.5);
    $canvas->text(42.52, 918.5, $label, $font, 8);
});
$filename = 'Rapor_' . preg_replace('/[^A-Za-z0-9_-]/', '_', strtoupper($siswa['nama_lengkap'])) . '_' . $siswa['nama_kelas'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $dompdf->output();