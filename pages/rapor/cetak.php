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

// Helper untuk memperbaiki tanda tanya (?) akibat karakter en-dash/hyphen non-UTF8 di tengah kata
function clean_rapor_text($text) {
    $text = (string)$text;
    $text = preg_replace('/([a-zA-Z])\?([a-zA-Z])/', '$1-$2', $text);
    return $text;
}

// Helper format nama kapital namun gelar setelah koma tetap terjaga (misal: BUDI SANTOSO, S.Pd., Gr)
// Hapus newline/whitespace ganda agar nama tetap 1 baris
function format_nama_gelar($nama_lengkap) {
    $nama_lengkap = trim((string)$nama_lengkap);
    if ($nama_lengkap === '' || $nama_lengkap === '-') return '-';
    $nama_lengkap = preg_replace('/\s+/', ' ', $nama_lengkap);
    $parts = explode(',', $nama_lengkap, 2);
    $nama_utama = strtoupper(trim($parts[0]));
    return isset($parts[1]) ? $nama_utama . ', ' . trim($parts[1]) : $nama_utama;
}

ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Rapor - <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></title>
  <style>
    @page {
      size: 215mm 330mm; /* F4 / Folio Portrait (8.5in x 13in) */
      margin: 10mm 10mm 14mm 10mm;
    }

    @font-face {
      font-family: 'Arial Narrow';
      src: url('file:///C:/Windows/Fonts/ARIALN.TTF') format('truetype');
      font-weight: normal;
      font-style: normal;
    }

    @font-face {
      font-family: 'Arial Narrow';
      src: url('file:///C:/Windows/Fonts/ARIALNB.TTF') format('truetype');
      font-weight: bold;
      font-style: normal;
    }

    @font-face {
      font-family: 'Arial Narrow';
      src: url('file:///C:/Windows/Fonts/ARIALNI.TTF') format('truetype');
      font-weight: normal;
      font-style: italic;
    }

    @font-face {
      font-family: 'Arial Narrow';
      src: url('file:///C:/Windows/Fonts/ARIALNBI.TTF') format('truetype');
      font-weight: bold;
      font-style: italic;
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: 'Arial Narrow', Arial, Helvetica, sans-serif;
      font-size: 9.5pt;
      color: #000;
      margin: 0;
      padding: 0;
      background: #fff;
    }

    /* Header Judul */
    .header-title {
      text-align: center;
      margin-bottom: 11px;
    }

    .header-title h1 {
      font-size: 12.5pt;
      font-weight: bold;
      margin: 0 0 2px 0;
      letter-spacing: 0.2px;
    }

    .header-title h2 {
      font-size: 13pt;
      font-weight: bold;
      margin: 0;
    }

    /* Identitas Siswa */
    .identitas-wrapper {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 9px;
      font-size: 9.5pt;
    }

    .identitas-wrapper > tbody > tr > td {
      vertical-align: top;
      padding: 0;
    }

    .identitas-table {
      width: 100%;
      border-collapse: collapse;
    }

    .identitas-table td {
      padding: 2px 0;
      vertical-align: top;
      font-weight: bold;
    }

    .identitas-table td.label-left {
      width: 125px;
    }

    .identitas-table td.label-right {
      width: 95px;
    }

    .identitas-table td.sep {
      width: 12px;
      text-align: center;
    }

    /* Tabel Utama */
    table.rapor-table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 9px;
    }

    table.rapor-table th,
    table.rapor-table td {
      border: 1px solid #000;
    }

    .bg-green {
      background-color: #d2e0b6;
      font-weight: bold;
    }

    table.rapor-table thead th {
      padding: 4px 5px;
      text-align: center;
      font-size: 9.5pt;
      font-weight: bold;
    }

    /* Header Kolom Tabel Intrakurikuler Diperbesar */
    table.intra-table thead th {
      font-size: 9.8pt;
      padding: 4.5px 5px;
    }

    /* Isi Tabel Intrakurikuler Diperbesar */
    table.intra-table td {
      padding: 3px 5px;
      vertical-align: middle;
      font-size: 9.5pt;
    }

    table.intra-table td.kompetensi-cell {
      font-size: 9.2pt;
      line-height: 1.22;
      text-align: justify;
    }

    /* Tabel & Kotak Seksi */
    .section-bar {
      text-align: left !important;
      font-size: 9.5pt;
      padding: 4px 7px;
      text-transform: uppercase;
    }

    .box-section {
      width: 100%;
      border: 1px solid #000;
      margin-bottom: 9px;
      page-break-inside: avoid;
    }

    .box-header {
      background-color: #d2e0b6;
      border-bottom: 1px solid #000;
      padding: 4px 7px;
      font-weight: bold;
      font-size: 9.5pt;
      text-transform: uppercase;
    }

    /* Kotak Judul INTRAKURIKULER Diperbesar */
    .intra-header-box {
      background-color: #d2e0b6;
      border: 1px solid #000;
      border-bottom: none;
      padding: 4.5px 7px;
      font-weight: bold;
      font-size: 10pt;
      text-transform: uppercase;
    }

    .box-body {
      padding: 6px 8px;
      min-height: 44px;
      font-size: 9.5pt;
      line-height: 1.3;
    }

    table.ekskul-table td {
      padding: 4px 6px;
      font-size: 9.5pt;
    }

    /* Dua Kolom Sejajar (Catatan Wali Kelas & Ketidakhadiran) */
    .two-col-table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 9px;
      page-break-inside: avoid;
    }

    .two-col-table > tbody > tr > td {
      vertical-align: top;
      padding: 0;
    }

    .keputusan-box {
      width: 100%;
      border: 1px solid #000;
      padding: 6px 8px;
      font-size: 9.5pt;
      line-height: 1.4;
      margin-bottom: 14px;
      page-break-inside: avoid;
    }

    /* Tanda Tangan 3 Kolom sesuai Contoh Gambar */
    .ttd-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 16px;
      font-size: 9.5pt;
      page-break-inside: avoid;
    }

    .ttd-table td {
      vertical-align: top;
      padding: 0;
    }

    .ttd-inner {
      display: inline-block;
      text-align: left;
    }

    .ttd-space {
      height: 58px;
    }

    .ttd-name {
      font-weight: bold;
      text-decoration: underline;
      white-space: nowrap;
    }

    .ttd-nik {
      font-weight: bold;
      white-space: nowrap;
    }

    .text-center {
      text-align: center;
    }

    .font-bold {
      font-weight: bold;
    }
  </style>
</head>
<body>

  <!-- ==================== INTRAKURIKULER ==================== -->
  <div class="header-title">
    <h1>LAPORAN HASIL BELAJAR (RAPOR)</h1>
    <h2><?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMP ISLAM TERPADU SALSABILA') ?></h2>
  </div>

  <!-- Identitas Siswa -->
  <table class="identitas-wrapper">
    <tr>
      <td style="width: 60%; padding-right: 12px;">
        <table class="identitas-table">
          <tr>
            <td class="label-left">Nama Peserta Didik</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></td>
          </tr>
          <tr>
            <td class="label-left">NIS/NISN</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($siswa['nis'] ?? '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?? '-') ?></td>
          </tr>
          <tr>
            <td class="label-left">Sekolah</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMP ISLAM TERPADU SALSABILA') ?></td>
          </tr>
          <tr>
            <td class="label-left">Alamat</td>
            <td class="sep">:</td>
            <td>
              <?= htmlspecialchars(preg_replace('/\bKi\s+Mangunsarkoro\b/i', 'Kimangunsarkoro', preg_replace('/^Jln\.?\s*/i', 'Jl. ', (string)($sekolah['alamat'] ?? '')))) ?>
              <?= !empty($sekolah['kota']) ? ' - ' . htmlspecialchars($sekolah['kota']) : '' ?>
            </td>
          </tr>
        </table>
      </td>
      <td style="width: 40%; padding-left: 10px;">
        <table class="identitas-table">
          <tr>
            <td class="label-right">Kelas</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
          </tr>
          <tr>
            <td class="label-right">Fase</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($fase) ?></td>
          </tr>
          <tr>
            <td class="label-right">Semester</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($semester_romawi) ?></td>
          </tr>
          <tr>
            <td class="label-right">Tahun Ajaran</td>
            <td class="sep">:</td>
            <td><?= htmlspecialchars($tahun_nama) ?></td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <!-- Kotak Judul INTRAKURIKULER -->
  <div class="intra-header-box">INTRAKURIKULER</div>
  <table class="rapor-table intra-table">
    <thead>
      <tr class="bg-green">
        <th style="width: 28px;">No</th>
        <th style="width: 155px;">Mata Pelajaran</th>
        <th style="width: 62px;">Nilai Akhir</th>
        <th>Capaian Kompetensi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!empty($semua_nilai)): ?>
        <?php $no = 1; foreach ($semua_nilai as $item):
          $cp_entry = $capaian_map[$item['jabatan_id']] ?? null;
          $cp_text = $cp_entry['text'] ?? '';
          $cp_ket_belum = $cp_entry['keterangan_belum'] ?? '';
          $has_nilai = $item['nilai'] !== null && $item['nilai'] > 0;

          $capaian_display = '';
          if (!empty($cp_text)) {
              $capaian_display .= $cp_text;
          }
          if (!empty($cp_ket_belum)) {
              if (!empty($capaian_display)) $capaian_display .= ' ';
              $capaian_display .= $cp_ket_belum;
          }

          if (empty($capaian_display) && $has_nilai) {
              $capaian_display = 'Peserta didik menunjukkan kemampuan yang ' . ($item['nilai'] >= 80 ? 'baik' : 'cukup') . ' dalam mata pelajaran ' . $item['mapel'] . '.';
          }
          $capaian_display = clean_rapor_text($capaian_display);
        ?>
        <tr>
          <td class="text-center"><?= $no++ ?></td>
          <td><?= htmlspecialchars($item['mapel']) ?></td>
          <td class="text-center font-bold"><?= $has_nilai ? number_format($item['nilai'], 0, ',', '.') : '-' ?></td>
          <td class="kompetensi-cell"><?= $capaian_display !== '' ? nl2br(htmlspecialchars($capaian_display)) : '' ?></td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr><td colspan="4" class="text-center" style="padding:12px; color:#666;">Belum ada daftar mata pelajaran</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <!-- ==================== KOKURIKULER, EKSKUL, CATATAN, TTD ==================== -->
  <div class="box-section">
    <div class="box-header">KOKURIKULER</div>
    <div class="box-body"><?= nl2br(htmlspecialchars(clean_rapor_text($kokurikuler ?: '-'))) ?></div>
  </div>

  <!-- Ekstrakurikuler -->
  <table class="rapor-table ekskul-table">
    <thead>
      <tr>
        <th colspan="4" class="bg-green section-bar">EKSTRAKURIKULER</th>
      </tr>
      <tr>
        <th style="width: 30px;">No</th>
        <th style="width: 235px;">Jenis Kegiatan</th>
        <th style="width: 72px;">Predikat</th>
        <th>Keterangan</th>
      </tr>
    </thead>
    <tbody>
      <?php
      $is_ekskul_json = !empty($ekskul_raw) && is_array(json_decode($ekskul_raw, true)) && (json_last_error() === JSON_ERROR_NONE);
      if ($is_ekskul_json && (!empty($ekskul_data['wajib']) || !empty($ekskul_data['pilihan']))):
      ?>
        <?php $no_ek = 1; foreach (['wajib','pilihan'] as $tipe):
          if (!empty($ekskul_data[$tipe])):
        ?>
        <tr>
          <td colspan="4" class="font-bold">EKSKUL <?= strtoupper($tipe) ?></td>
        </tr>
        <?php foreach ($ekskul_data[$tipe] as $ek): ?>
        <tr>
          <td class="text-center"><?= $no_ek++ ?></td>
          <td><?= htmlspecialchars($ek['nama'] ?? '-') ?></td>
          <td class="text-center font-bold"><?= htmlspecialchars($ek['predikat'] ?? '-') ?></td>
          <td><?= htmlspecialchars(clean_rapor_text($ek['keterangan'] ?? '-')) ?></td>
        </tr>
        <?php endforeach; endif; endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="4" style="padding: 16px; text-align: center;"><?= nl2br(htmlspecialchars(clean_rapor_text($ekskul_raw ?: '-'))) ?></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>

  <!-- Catatan Wali Kelas & Ketidakhadiran -->
  <table class="two-col-table">
    <tr>
      <td style="width: 56%; padding-right: 12px;">
        <div class="box-section" style="margin-bottom: 0;">
          <div class="box-header">CATATAN WALI KELAS</div>
          <div class="box-body" style="min-height: 62px;"><?= nl2br(htmlspecialchars(clean_rapor_text($catatan_walas ?: '-'))) ?></div>
        </div>
      </td>
      <td style="width: 44%;">
        <table class="rapor-table ekskul-table" style="margin-bottom: 0;">
          <thead>
            <tr>
              <th colspan="2" class="bg-green section-bar">KETIDAKHADIRAN</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td style="width: 65%;">Sakit</td>
              <td class="text-center font-bold"><?= $absensi['sakit'] ?> Hari</td>
            </tr>
            <tr>
              <td>Izin</td>
              <td class="text-center font-bold"><?= $absensi['izin'] ?> Hari</td>
            </tr>
            <tr>
              <td>Tanpa Keterangan</td>
              <td class="text-center font-bold"><?= $absensi['alpha'] ?> Hari</td>
            </tr>
          </tbody>
        </table>
      </td>
    </tr>
  </table>

  <!-- Tanggapan Orang Tua -->
  <div class="box-section">
    <div class="box-header">TANGGAPAN ORANG TUA/ WALI MURID</div>
    <div class="box-body" style="min-height: 48px;">&nbsp;</div>
  </div>

  <!-- Keputusan Kenaikan Kelas (Otomatis muncul pada Semester Genap / II) -->
  <?php if (in_array(strtoupper(trim($semester_romawi)), ['II', '2', 'GENAP'])):
    $tingkat_num = intval(preg_replace('/[^0-9]/', '', (string)($siswa['tingkat'] ?? '')));
    $naik_ke = ($tingkat_num === 7) ? 'VIII (Delapan)' : (($tingkat_num === 8) ? 'IX (Sembilan)' : 'berikutnya');
  ?>
  <div class="keputusan-box">
    <div class="font-bold">Keputusan :</div>
    <div>Berdasarkan pencapaian seluruh kompetensi, peserta didik dinyatakan :</div>
    <div class="font-bold" style="margin-top: 2px;">
      <?= ($tingkat_num >= 9) ? 'LULUS dari satuan pendidikan.' : 'Naik ke kelas ' . htmlspecialchars($naik_ke) ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Tanda Tangan (Susunan Persis Seperti Contoh Gambar) -->
  <table class="ttd-table">
    <tr>
      <td style="width: 36%; text-align: left; padding-left: 8px;">
        <div class="ttd-inner">
          <div>&nbsp;</div>
          <div>Orang Tua / Wali Murid</div>
          <div class="ttd-space"></div>
          <div class="font-bold">(...........................................)</div>
        </div>
      </td>
      <td style="width: 34%; text-align: center;">
        <div class="ttd-inner">
          <div>&nbsp;</div>
          <div>Kepala <?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?></div>
          <div class="ttd-space"></div>
          <div class="ttd-name"><?= htmlspecialchars(format_nama_gelar($sekolah['kepala_sekolah'] ?? '-')) ?></div>
          <div class="ttd-nik">NIK. <?= htmlspecialchars($sekolah['nip_kepsek'] ?? '-') ?></div>
        </div>
      </td>
      <td style="width: 30%; text-align: right; padding-right: 14px;">
        <div class="ttd-inner">
          <div><?= htmlspecialchars($sekolah['kota'] ?? 'Bekasi') ?>, <?= htmlspecialchars($tanggal_rapor) ?></div>
          <div>Wali Kelas</div>
          <div class="ttd-space"></div>
          <div class="ttd-name"><?= htmlspecialchars(format_nama_gelar($wali_nama)) ?></div>
          <div class="ttd-nik">NIK. <?= htmlspecialchars($wali_nip) ?></div>
        </div>
      </td>
    </tr>
  </table>

</body>
</html>
<?php
$html = ob_get_clean();
require_once __DIR__ . '/../../vendor/autoload.php';
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('chroot', ['C:/Windows/Fonts', realpath(__DIR__ . '/../../')]);
$options->set('defaultFont', 'Arial Narrow');
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');

// Ukuran tepat F4/Folio Indonesia: 215mm x 330mm dalam satuan point (1mm = 2.83465pt)
$dompdf->setPaper([0, 0, 609.45, 935.43], 'portrait');
$dompdf->render();

// Render footer otomatis: Halaman 1 rata kanan (|01), Halaman 2 rata kiri (02|)
$canvas = $dompdf->getCanvas();
$font = $dompdf->getFontMetrics()->getFont('Arial Narrow', 'normal');
$pageWidth = $canvas->get_width();   // 609.45 pt
$pageHeight = $canvas->get_height(); // 935.43 pt
$marginX = 28.35; // 10mm
$lineY = $pageHeight - 36;
$textY = $pageHeight - 31;

// Garis hitam tipis di atas footer (sepanjang margin kiri ke kanan)
$canvas->page_line($marginX, $lineY, $pageWidth - $marginX, $lineY, [0, 0, 0], 0.75);

$footer_nama = strtoupper($siswa['nama_lengkap']) . ' | ' . $siswa['nama_kelas'] . ' | ' . ($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila');

// Teks footer: Halaman ganjil (1) rata kanan, Halaman genap (2) rata kiri
$canvas->page_script('
    $nama = ' . var_export($footer_nama, true) . ';
    $hal = sprintf("%02d", $PAGE_NUM);
    if ($PAGE_NUM % 2 == 0) {
        // Halaman 2 (Genap): Rata kiri dengan format "02| NAMA | KELAS | SEKOLAH"
        $text = $hal . "| " . $nama;
        $x = 28.35;
    } else {
        // Halaman 1 (Ganjil): Rata kanan dengan format "NAMA | KELAS | SEKOLAH |01"
        $text = $nama . " |" . $hal;
        $width = $fontMetrics->getTextWidth($text, $font, 8.2);
        $x = $pdf->get_width() - 28.35 - $width;
    }
    $pdf->text($x, ' . $textY . ', $text, $font, 8.2, [0, 0, 0]);
');

$filename = 'Rapor_' . preg_replace('/[^A-Za-z0-9_-]/', '_', strtoupper($siswa['nama_lengkap'])) . '_' . $siswa['nama_kelas'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $dompdf->output();