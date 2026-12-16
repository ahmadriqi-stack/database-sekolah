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
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Rapor - <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></title>
  <style>
    @page {
      size: 210mm 330mm; /* F4/Folio portrait */
      margin: 10mm 13mm 11mm 13mm;
    }

    * {
      box-sizing: border-box;
      -webkit-print-color-adjust: exact !important;
      print-color-adjust: exact !important;
    }

    body {
      font-family: Arial, Helvetica, sans-serif;
      font-size: 9pt;
      color: #000;
      margin: 0;
      padding: 0;
      background: #eef1f5;
    }

    .no-print {
      position: fixed;
      top: 14px;
      right: 16px;
      z-index: 999;
    }

    .btn-print {
      background: #1f2937;
      color: #fff;
      border: none;
      padding: 9px 16px;
      border-radius: 6px;
      font-size: 12.5px;
      font-weight: bold;
      cursor: pointer;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
    }

    /* Container Halaman A4 */
    .page {
      padding: 10mm 13mm 11mm 13mm;
      background: #fff;
      box-shadow: 0 0 10px rgba(0, 0, 0, 0.12);
    }

    @media print {
      body {
        background: #fff;
      }
      .no-print {
        display: none !important;
      }
      .page {
        padding: 0;
        box-shadow: none;
      }
    }

    /* Header Judul */
    .header-title {
      text-align: center;
      margin-bottom: 14px;
    }

    .header-title h1 {
      font-size: 13pt;
      font-weight: bold;
      margin: 0 0 3px 0;
      letter-spacing: 0.2px;
    }

    .header-title h2 {
      font-size: 12.5pt;
      font-weight: bold;
      margin: 0;
    }

    /* Identitas Siswa */
    .identitas-grid {
      display: table;
      width: 100%;
      margin-bottom: 14px;
      font-size: 9pt;
    }

    .identitas-col-left {
      width: 58%;
      display: table-cell;
      vertical-align: top;
    }

    .identitas-col-right {
      width: 36%;
      display: table-cell;
      vertical-align: top;
      padding-left: 6%;
    }

    .identitas-table {
      width: 100%;
      border-collapse: collapse;
    }

    .identitas-table td {
      padding: 2.5px 0;
      vertical-align: top;
      font-weight: bold;
    }

    .identitas-table td.label {
      width: 132px;
    }

    .identitas-col-right .identitas-table td.label {
      width: 105px;
    }

    .identitas-table td.sep {
      width: 14px;
      text-align: center;
    }

    /* Label Seksi di Luar Tabel (INTRAKURIKULER) */
    .section-heading {
      font-size: 9pt;
      font-weight: bold;
      text-transform: uppercase;
      margin: 0 0 3px 0;
    }

    /* Tabel Utama */
    table.rapor-table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 8px;
      page-break-inside: avoid;
    }

    table.rapor-table th,
    table.rapor-table td {
      border: 1px solid #000;
    }

    .bg-green {
      background-color: #d2e0b6 !important;
      font-weight: bold;
    }

    table.rapor-table thead th {
      padding: 5px 6px;
      text-align: center;
      font-size: 8.5pt;
      font-weight: bold;
    }

    /* Tabel Intrakurikuler Ramping agar muat 13 mapel */
    table.intra-table td {
      padding: 2.5px 5px;
      vertical-align: middle;
      font-size: 7.5pt;
    }

    table.intra-table td.kompetensi-cell {
      font-size: 6.5pt;
      line-height: 1.15;
      text-align: left;
    }

    /* Tabel & Kotak Halaman 2 */
    .section-bar {
      text-align: left !important;
      font-size: 9pt;
      padding: 5px 8px;
      text-transform: uppercase;
    }

    .box-section {
      width: 100%;
      border: 1px solid #000;
      margin-bottom: 10px;
      page-break-inside: avoid;
    }

    .box-header {
      background-color: #d2e0b6;
      border-bottom: 1px solid #000;
      padding: 5px 8px;
      font-weight: bold;
      font-size: 9pt;
      text-transform: uppercase;
    }

    .box-body {
      padding: 7px 8px;
      min-height: 48px;
      font-size: 8.5pt;
    }

    table.ekskul-table td {
      padding: 4.5px 7px;
      font-size: 8.5pt;
    }

    .two-col-row {
      display: table;
      width: 100%;
      margin-bottom: 10px;
    }

    .col-catatan {
      width: 54%;
      display: table-cell;
      padding-right: 12px;
      vertical-align: top;
    }

    .col-absensi {
      width: 44%;
      display: table-cell;
      vertical-align: top;
    }

    .keputusan-box {
      width: 63%;
      border: 1px solid #000;
      padding: 7px 9px;
      font-size: 8.5pt;
      line-height: 1.45;
      margin-top: 2px;
      margin-bottom: 16px;
    }

    .ttd-grid {
      display: table;
      width: 100%;
      margin-top: 8px;
    }

    .ttd-col {
      width: 32%;
      display: table-cell;
      text-align: center;
      vertical-align: top;
    }

    .ttd-space {
      height: 58px;
    }

    .ttd-name {
      font-weight: bold;
      text-decoration: underline;
    }

    .text-center {
      text-align: center;
    }

    .font-bold {
      font-weight: bold;
    }

    /* Footer Halaman sesuai desain target */
    .page-footer {
      border-top: 1px solid #000;
      padding-top: 4px;
      text-align: right;
      font-size: 7.8pt;
      margin-top: auto;
    }
  </style>
</head>
<body>

  <div class="no-print">
    <button class="btn-print" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
  </div>

  <!-- ==================== HALAMAN 1 (13 MATA PELAJARAN LENGKAP) ==================== -->
  <div class="page">
    <div>
      <div class="header-title">
        <h1>LAPORAN HASIL BELAJAR (RAPOR)</h1>
        <h2><?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></h2>
      </div>

      <!-- Identitas Siswa -->
      <div class="identitas-grid">
        <div class="identitas-col-left">
          <table class="identitas-table">
            <tr>
              <td class="label">Nama Peserta Didik</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></td>
            </tr>
            <tr>
              <td class="label">NIS/NISN</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($siswa['nis'] ?? '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?? '-') ?></td>
            </tr>
            <tr>
              <td class="label">Sekolah</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') ?></td>
            </tr>
            <tr>
              <td class="label">Alamat</td>
              <td class="sep">:</td>
              <td>
                <?= htmlspecialchars(preg_replace('/\bKi\s+Mangunsarkoro\b/i', 'Kimangunsarkoro', preg_replace('/^Jln\.?\s*/i', 'Jl. ', (string)($sekolah['alamat'] ?? '')))) ?>
                <?= !empty($sekolah['kota']) ? ' - ' . htmlspecialchars($sekolah['kota']) : '' ?>
              </td>
            </tr>
          </table>
        </div>

        <div class="identitas-col-right">
          <table class="identitas-table">
            <tr>
              <td class="label">Kelas</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
            </tr>
            <tr>
              <td class="label">Fase</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($fase) ?></td>
            </tr>
            <tr>
              <td class="label">Semester</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($semester_romawi) ?></td>
            </tr>
            <tr>
              <td class="label">Tahun Ajaran</td>
              <td class="sep">:</td>
              <td><?= htmlspecialchars($tahun_nama) ?></td>
            </tr>
          </table>
        </div>
      </div>

      <!-- Tabel Intrakurikuler -->
      <div class="section-heading">INTRAKURIKULER</div>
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
            ?>
            <tr>
              <td class="text-center"><?= $no++ ?></td>
              <td><?= htmlspecialchars($item['mapel']) ?></td>
              <td class="text-center"><?= $has_nilai ? number_format($item['nilai'], 0, ',', '.') : '–' ?></td>
              <td class="kompetensi-cell"><?= $capaian_display !== '' ? nl2br(htmlspecialchars($capaian_display)) : '' ?></td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="4" class="text-center" style="padding:12px; color:#9ca3af;">Belum ada daftar mata pelajaran</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="page-footer">
      <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?> | <?= htmlspecialchars($siswa['nama_kelas']) ?> | <?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?> |01
    </div>
  </div>

  <!-- ==================== HALAMAN 2 (KOKURIKULER, EKSKUL, CATATAN, TTD) ==================== -->
  <div class="page">
    <div>
      <!-- Kokurikuler -->
      <div class="box-section">
        <div class="box-header">KOKURIKULER</div>
        <div class="box-body"><?= nl2br(htmlspecialchars($kokurikuler)) ?></div>
      </div>

      <!-- Ekstrakurikuler -->
      <table class="rapor-table ekskul-table">
        <thead>
          <tr>
            <th colspan="4" class="bg-green section-bar">EKSTRAKURIKULER</th>
          </tr>
          <tr>
            <th style="width: 32px;">No</th>
            <th style="width: 245px;">Jenis Kegiatan</th>
            <th style="width: 75px;">Predikat</th>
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
              <td><?= htmlspecialchars($ek['keterangan'] ?? '-') ?></td>
            </tr>
            <?php endforeach; endif; endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="padding: 20px; text-align: center;"><?= nl2br(htmlspecialchars($ekskul_raw ?: '-')) ?></td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Catatan Wali Kelas & Ketidakhadiran -->
      <div class="two-col-row">
        <div class="col-catatan">
          <div class="box-section" style="margin-bottom: 0;">
            <div class="box-header">CATATAN WALI KELAS</div>
            <div class="box-body"><?= nl2br(htmlspecialchars($catatan_walas)) ?></div>
          </div>
        </div>

        <div class="col-absensi">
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
        </div>
      </div>

      <!-- Tanggapan Orang Tua -->
      <div class="box-section">
        <div class="box-header">TANGGAPAN ORANG TUA/ WALI MURID</div>
        <div class="box-body" style="min-height: 46px;">&nbsp;</div>
      </div>

      <!-- Keputusan -->
      <div class="keputusan-box">
        <div class="font-bold">Keputusan :</div>
        <div>Berdasarkan pencapaian seluruh kompetensi, peserta didik dinyatakan :</div>
        <div>Naik ke- /Tinggal di*) kelas : <?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></div>
        <div style="font-style: italic;">*)Coret yang tidak perlu</div>
      </div>

      <!-- Tanda Tangan -->
      <div class="ttd-grid">
        <div class="ttd-col">
          <div>&nbsp;</div>
          <div>Orang Tua / Wali Murid</div>
          <div class="ttd-space"></div>
          <div class="font-bold">(...........................................)</div>
        </div>

        <div class="ttd-col">
          <div>&nbsp;</div>
          <div>Kepala <?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?></div>
          <div class="ttd-space"></div>
          <div class="ttd-name"><?= htmlspecialchars($sekolah['kepala_sekolah'] ?? '-') ?></div>
          <div>NIK.<?= htmlspecialchars($sekolah['nip_kepsek'] ?? '-') ?></div>
        </div>

        <div class="ttd-col">
          <div><?= htmlspecialchars($sekolah['kota'] ?? 'Bekasi') ?>, <?= htmlspecialchars($tanggal_rapor) ?></div>
          <div>Wali Kelas</div>
          <div class="ttd-space"></div>
          <div class="ttd-name"><?= htmlspecialchars($wali_nama) ?></div>
          <div>NIK. <?= htmlspecialchars($wali_nip) ?></div>
        </div>
      </div>
    </div>

    <div class="page-footer">
      <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?> | <?= htmlspecialchars($siswa['nama_kelas']) ?> | <?= htmlspecialchars($sekolah['nama_sekolah'] ?? 'SMPIT Salsabila') ?> |02
    </div>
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
$dompdf->setPaper('F4', 'portrait');
$dompdf->render();
$filename = 'Rapor_' . preg_replace('/[^A-Za-z0-9_-]/', '_', strtoupper($siswa['nama_lengkap'])) . '_' . $siswa['nama_kelas'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $dompdf->output();