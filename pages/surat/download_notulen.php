<?php
/**
 * Download Notulen Rapat sebagai file DOC
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();
require_once __DIR__ . '/../../config/database.php';

$id = intval($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . base_url('/pages/surat/notulen_rapat.php')); exit(); }

$stmt = $conn->prepare("SELECT * FROM surat WHERE id = ? AND jenis = 'notulen_rapat'");
$stmt->bind_param("i", $id);
$stmt->execute();
$notulen = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$notulen) { header('Location: ' . base_url('/pages/surat/notulen_rapat.php')); exit(); }

$filename = 'Notulen_Rapat_' . ($notulen['nomor_surat'] ?? 'draft');
$filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);

$rawKet = trim($notulen['keterangan'] ?? '');

$statusLabel = match($notulen['status']) {
    'diterima' => 'Tercatat',
    'diproses' => 'Tindak Lanjut',
    'selesai' => 'Selesai',
    default => ucfirst($notulen['status'] ?? '')
};

$tanggal = !empty($notulen['tanggal_surat']) ? format_tanggal($notulen['tanggal_surat'], 'l, d F Y') : '-';

// Format isi notulen: ubah plain text menjadi HTML sederhana
function formatContent($raw) {
    $lines = explode("\n", $raw);
    $html = '';
    foreach ($lines as $line) {
        $t = htmlspecialchars(trim($line), ENT_QUOTES, 'UTF-8');
        if ($t === '') { $html .= '<br>'; continue; }
        // Bold: **text** atau *text*
        $t = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $t);
        $t = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $t);
        // Numbered list
        if (preg_match('/^\d+[\.\)]\s/', $t)) {
            $html .= '<p style="margin:2px 0 2px 24px;">' . $t . '</p>';
            continue;
        }
        // Bullet list
        if (preg_match('/^[\-\x{2022}\x{2013}]\s/u', $t)) {
            $html .= '<p style="margin:2px 0 2px 24px;">&#8226; ' . substr($t, 2) . '</p>';
            continue;
        }
        // ALL CAPS = sub-judul
        if (preg_match('/^[A-Z\s]{4,}$/', $t)) {
            $html .= '<p style="font-weight:bold;margin:14px 0 4px 0;">' . $t . '</p>';
            continue;
        }
        // Normal
        $html .= '<p style="margin:3px 0;text-align:justify;">' . $t . '</p>';
    }
    return $html;
}

$keteranganHtml = formatContent($rawKet);

// Get school name
$schoolName = 'SMPIT Salsabila';
$schoolStmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = 'nama_sekolah'");
$schoolStmt->execute();
$schoolResult = $schoolStmt->get_result();
if ($schoolRow = $schoolResult->fetch_assoc()) {
    $schoolName = $schoolRow['setting_value'] ?: $schoolName;
}
$schoolStmt->close();

// Load logo
$logoPath = __DIR__ . '/../../LOGO -.png';
$logoBase64 = '';
if (file_exists($logoPath)) {
    $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}

ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Notulen Rapat</title>
<style>
    @page { size: A4; margin: 2cm 2.5cm; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 12pt; line-height: 1.6; color: #000; margin: 0; padding: 20px; }
    .header { text-align: center; margin-bottom: 10px; }
    .header h1 { font-size: 14pt; font-weight: bold; text-transform: uppercase; margin: 0 0 2px 0; }
    .header p { font-size: 11pt; margin: 0; }
    .garis { border: none; border-top: 2px solid #000; margin: 12px 0; }
    .info-table { width: 100%; margin: 10px 0; }
    .info-table td { padding: 2px 8px 2px 0; font-size: 12pt; vertical-align: top; }
    .info-table td:first-child { font-weight: bold; width: 160px; }
    .section-title { font-weight: bold; font-size: 12pt; margin: 18px 0 8px 0; padding-bottom: 3px; border-bottom: 1px solid #000; text-transform: uppercase; }
    .content p { margin: 3px 0; text-align: justify; }
    .ttd { margin-top: 40px; width: 100%; }
    .ttd td { width: 50%; vertical-align: top; }
    .ttd-kiri { text-align: left; }
    .ttd-kanan { text-align: center; }
    .footer { margin-top: 20px; font-size: 9pt; color: #888; text-align: center; border-top: 1px solid #ddd; padding-top: 6px; }
</style>
</head>
<body>

<div class="header">
    <?php if (!empty($logoBase64)): ?>
    <img src="<?= $logoBase64 ?>" alt="Logo" style="width:70px; height:70px; object-fit:contain; margin-bottom:8px;">
    <?php endif; ?>
    <h1>Notulen Rapat</h1>
    <p><?= htmlspecialchars($schoolName) ?></p>
</div>

<hr class="garis">

<table class="info-table">
    <?php if (!empty($notulen['nomor_surat'])): ?>
    <tr><td>Nomor</td><td>: <?= e($notulen['nomor_surat']) ?></td></tr>
    <?php endif; ?>
    <tr><td>Hari / Tanggal</td><td>: <?= $tanggal ?></td></tr>
    <?php if (!empty($notulen['pengirim'])): ?>
    <tr><td>Pimpinan Rapat</td><td>: <?= e($notulen['pengirim']) ?></td></tr>
    <?php endif; ?>
    <?php if (!empty($notulen['penerima'])): ?>
    <tr><td>Notulis</td><td>: <?= e($notulen['penerima']) ?></td></tr>
    <?php endif; ?>
    <?php if (!empty($notulen['perihal'])): ?>
    <tr><td>Agenda</td><td>: <?= e($notulen['perihal']) ?></td></tr>
    <?php endif; ?>
    <tr><td>Status</td><td>: <?= $statusLabel ?></td></tr>
</table>

<hr class="garis">

<div class="section-title">Isi Notulen</div>
<div class="content">
    <?= $keteranganHtml ?>
</div>

<table class="ttd">
    <tr>
        <td class="ttd-kiri">
            Mengetahui,<br>Kepala <?= htmlspecialchars($schoolName) ?>
            <br><br><br><br>
            <u>( <?= e($notulen['pengirim'] ?? '________________') ?> )</u>
        </td>
        <td class="ttd-kanan">
            <?= date('d F Y') ?><br>
            Notulis,
            <br><br><br><br>
            <u>( <?= e($notulen['penerima'] ?? '________________') ?> )</u>
        </td>
    </tr>
</table>

<div class="footer">
    Dicetak: <?= date('d/m/Y H:i') ?> &mdash; Sistem Tata Usaha <?= htmlspecialchars($schoolName) ?>
</div>

</body>
</html>
<?php
$html = ob_get_clean();

header('Content-Type: application/vnd.ms-word; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '.doc"');
header('Cache-Control: no-cache, must-revalidate');

echo $html;
exit();
