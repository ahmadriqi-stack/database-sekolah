<?php
$page_title = 'Cetak Rapor Massal';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$kelas_id = intval($_GET['kelas'] ?? 0);

// Data sekolah & tahun ajaran
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
if (!is_array($ta_aktif)) $ta_aktif = [];

$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$semester_romawi = ($semester === 'Ganjil') ? 'I ( Satu )' : 'II ( Dua )';

$rombels = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");

$siswa_list = [];
if ($kelas_id) {
    $rows = fetch_all($conn, "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.rombel_id=? AND s.status='aktif' ORDER BY s.nama_lengkap", [$kelas_id], "i");
    $siswa_list = $rows;
}


$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$kota = $sekolah['kota'] ?? 'Bekasi';
$faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* Cetak: 1 halaman F4 (215×330mm) per siswa — margin 12mm atas/bawah, 15mm kiri/kanan */
@page { size: 215mm 330mm; margin: 12mm 15mm; }
@media print {
    .no-print { display: none !important; }
    /* Netralkan chrome aplikasi (navbar/sidebar/footer dari header.php) */
    body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
    body > div { padding-top: 0 !important; min-height: 0 !important; }
    body > div > div { min-height: 0 !important; }
    main { margin: 0 !important; padding: 0 !important; overflow: visible !important; }
    /* Lembar rapor menempati lebar area cetak F4 */
    .rapor-page {
        page-break-after: always;
        page-break-inside: avoid;
        break-after: page;
        break-inside: avoid;
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        max-width: none !important;
        width: 100% !important;
        background: #fff !important;
    }
    .rapor-page:last-child { page-break-after: avoid; break-after: auto; }
    tr, .box-container, .section-header { page-break-inside: avoid; }
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
}
.no-print .btn-group { display: inline-flex; gap: 6px; }
.rapor-page {
    max-width: 215mm; margin: 0 auto 30px; background: #fff;
    padding: 30px; border: 1px solid #e5e7eb;
    border-radius: 8px; box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    font-family: 'Times New Roman', Times, serif;
    font-size: 10pt; line-height: 1.35; color: #1a1a1a;
}
.rapor-header { text-align: center; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 12px; }
.rapor-header h3 { margin: 0; font-size: 13pt; font-weight: 800; text-transform: uppercase; }
.rapor-header h4 { margin: 2px 0 0; font-size: 11pt; font-weight: 700; text-transform: uppercase; }
.identity-table { width: 100%; margin-bottom: 10px; font-size: 10pt; border-collapse: collapse; }
.identity-table td { padding: 1.5px 4px; vertical-align: top; }
.section-header {
    background: linear-gradient(180deg, #e5e7eb, #d1d5db);
    font-weight: 700; text-transform: uppercase; font-size: 9.5pt;
    padding: 4px 8px; border: 1px solid #9ca3af; border-bottom: none;
    margin-top: 10px; letter-spacing: 0.5px;
}
table.data-table { width: 100%; border-collapse: collapse; font-size: 9.5pt; margin-bottom: 8px; }
table.data-table th, table.data-table td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: top; }
table.data-table th { background: linear-gradient(180deg, #f3f4f6, #e5e7eb); text-align: center; font-weight: 700; font-size: 9pt; }
.box-container { border: 1px solid #9ca3af; padding: 8px; min-height: 40px; font-size: 9.5pt; margin-bottom: 8px; }
.signature-table { width: 100%; margin-top: 12px; font-size: 10pt; border-collapse: collapse; }
.signature-table td { text-align: center; vertical-align: top; padding: 2px; }
.space-signature { height: 45px; }
.text-center { text-align: center; }
.font-bold { font-weight: 700; }
.rapor-footer { text-align: center; font-size: 8.5pt; color: #555; border-top: 1px solid #ccc; padding-top: 4px; margin-top: 8px; font-style: italic; }
.catatan-section { display: flex; gap: 12px; margin-bottom: 8px; }
.catatan-section .catatan-left { flex: 1; }
.catatan-section .catatan-right { width: 45%; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0"><i class="bi bi-printer me-2"></i>Cetak Rapor Massal — Kurikulum Merdeka</h5>
    <div class="btn-group">
        <?php if ($kelas_id): ?>
            <button onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i> Cetak Semua</button>
        <?php endif; ?>
        <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
    </div>
</div>

<!-- Filter -->
<div class="no-print card mb-4" style="border:none; border-radius:14px; box-shadow:0 2px 12px rgba(0,0,0,0.06);">
    <div class="card-body py-2 px-3">
        <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
            <div style="flex:1; min-width:200px;">
                <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Pilih Kelas</label>
                <select name="kelas" class="form-select form-select-sm">
                    <option value="">-- Pilih Kelas --</option>
                    <?php while ($r = $rombels->fetch_assoc()): ?>
                        <option value="<?= $r['id'] ?>" <?= $kelas_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Tampilkan</button>
        </form>
    </div>
</div>

<?php $ta_id_aktif = $ta_aktif['id'] ?? 0;

// Apakah mapel berlaku untuk tingkat kelas?
// jabatan.tingkat: 0=semua, 7=khusus kelas 7, 8=khusus 8, 9=khusus 9, 89=kelas 8 & 9
if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match($jab_tingkat, $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

// Daftar mapel mengikuti Input Nilai: semua jabatan kecuali kode 001 (Al-Qur'an),
// termasuk muatan lokal. Disaring per tingkat kelas (Seni Rupa kelas 7, Prakarya kelas 8–9).
$all_mapel = [];
$rs_mapel = $conn->query("SELECT id, kode, nama_jabatan, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");
if ($rs_mapel) {
    while ($m = $rs_mapel->fetch_assoc()) $all_mapel[] = $m;
}

foreach ($siswa_list as $idx => $s):
    $fase = $faseMap[$s['tingkat']] ?? 'D';
    $no_urut = $idx + 1;
    $tingkat_siswa = intval($s['tingkat'] ?? 0);

    // Nilai per siswa (map by jabatan_id)
    $nilai_by_jab = [];
    $stmt_n = $conn->prepare(
        "SELECT n.jabatan_id, n.nilai_akhir, n.predikat, j.nama_jabatan, j.kode
         FROM nilai n
         LEFT JOIN jabatan j ON n.jabatan_id=j.id
         WHERE n.siswa_id=? AND n.rombel_id=?
         ORDER BY j.urutan ASC, j.id ASC"
    );
    if (!$stmt_n) {
        $stmt_n = $conn->prepare(
            "SELECT n.siswa_id, n.jabatan_id, n.nilai_akhir, n.predikat, j.nama_jabatan, j.kode
             FROM nilai n
             LEFT JOIN jabatan j ON n.jabatan_id=j.id
             WHERE n.siswa_id=? AND n.rombel_id=?"
        );
    }
    if ($stmt_n) {
        $stmt_n->bind_param("ii", $s['id'], $s['rombel_id']);
        if ($stmt_n->execute()) {
            $nilai_result = $stmt_n->get_result();
            while ($n = $nilai_result->fetch_assoc()) {
                $nilai_by_jab[intval($n['jabatan_id'] ?? 0)] = $n;
            }
        }
        $stmt_n->close();
    }

    // Baris rapor = mapel yang berlaku untuk tingkat kelas ini
    // (Seni Rupa hanya kelas 7; Prakarya kelas 8 & 9; sisanya semua kelas).
    $semua_nilai = [];
    foreach ($all_mapel as $m) {
        if (!jabatan_tingkat_match($m['tingkat'] ?? 0, $tingkat_siswa)) continue;
        $jid = intval($m['id']);
        $n = $nilai_by_jab[$jid] ?? null;
        $na = $n ? floatval($n['nilai_akhir'] ?? 0) : null;
        $semua_nilai[] = [
            'jabatan_id' => $jid,
            'mapel' => ($m['nama_jabatan'] ?? '') !== '' ? $m['nama_jabatan'] : ('Mapel #' . $jid),
            'kode' => $m['kode'] ?? '',
            'nilai' => $na,
            'predikat' => $n['predikat'] ?? ($na !== null && $na > 0 && function_exists('hitung_predikat') ? hitung_predikat($na) : ''),
            'keterangan' => '',
        ];
    }

    // Capaian Pembelajaran (prioritas per siswa; fallback data kelas)
    $capaian_map_cp = [];
    $cp_per_siswa = function_exists('capaian_has_siswa_id') ? capaian_has_siswa_id($conn) : false;
    $cp_cols_ok = function_exists('capaian_per_siswa_ready') ? capaian_per_siswa_ready($conn) : $cp_per_siswa;
    $extra = '';
    if (function_exists('capaian_existing_columns')) {
        $have = capaian_existing_columns($conn);
        if (in_array('status_cp', $have, true)) $extra .= ", status_cp";
        if (in_array('keterangan_belum', $have, true)) $extra .= ", keterangan_belum";
    } else {
        $extra = ', status_cp, keterangan_belum';
    }

    $stmt_cp = false;
    if ($cp_per_siswa && $cp_cols_ok) {
        $stmt_cp = $conn->prepare(
            "SELECT siswa_id, jabatan_id, capaian_text{$extra}
             FROM capaian_pembelajaran
             WHERE rombel_id=? AND tahun_ajaran_id=?
               AND (siswa_id=? OR siswa_id IS NULL)"
        );
        if ($stmt_cp) {
            $stmt_cp->bind_param("iii", $s['rombel_id'], $ta_id_aktif, $s['id']);
        }
    }
    if (!$stmt_cp) {
        $stmt_cp = $conn->prepare(
            "SELECT NULL AS siswa_id, jabatan_id, capaian_text{$extra}
             FROM capaian_pembelajaran
             WHERE rombel_id=? AND tahun_ajaran_id=?"
        );
        if ($stmt_cp) {
            $stmt_cp->bind_param("ii", $s['rombel_id'], $ta_id_aktif);
        }
    }
    if ($stmt_cp && $stmt_cp->execute()) {
        $cp_r = $stmt_cp->get_result();
        while ($cp = $cp_r->fetch_assoc()) {
            $entry = [
                'text' => $cp['capaian_text'] ?? '',
                'status' => $cp['status_cp'] ?? 'belum_tercapai',
                'keterangan_belum' => $cp['keterangan_belum'] ?? '',
            ];
            if (!empty($cp['siswa_id'])) {
                $capaian_map_cp[$cp['jabatan_id']] = $entry;
            } elseif (!isset($capaian_map_cp[$cp['jabatan_id']])) {
                $capaian_map_cp[$cp['jabatan_id']] = $entry;
            }
        }
    }
    if ($stmt_cp) {
        $stmt_cp->close();
    }

    // Ambil rapor (prioritas tahun ajaran aktif)
    $ta_id_rapor = $ta_aktif['id'] ?? 0;
    $rapor_data = null;
    $stmt_r = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=? AND tahun_ajaran_id=?");
    if ($stmt_r) {
        $stmt_r->bind_param("iii", $s['id'], $s['rombel_id'], $ta_id_rapor);
        if ($stmt_r->execute()) {
            $rapor_data = $stmt_r->get_result()->fetch_assoc();
        }
        $stmt_r->close();
    }
    // Fallback: jika tidak ada data rapor tahun ini, ambil yang terbaru
    if (!$rapor_data) {
        $stmt_r2 = $conn->prepare("SELECT * FROM rapor WHERE siswa_id=? AND rombel_id=? ORDER BY id DESC LIMIT 1");
        if ($stmt_r2) {
            $stmt_r2->bind_param("ii", $s['id'], $s['rombel_id']);
            if ($stmt_r2->execute()) {
                $rapor_data = $stmt_r2->get_result()->fetch_assoc();
            }
            $stmt_r2->close();
        }
    }
    if (!is_array($rapor_data)) $rapor_data = [];

    $catatan = $rapor_data['catatan_walas'] ?? '-';
    $kokurikuler = $rapor_data['kokurikuler'] ?? '';
    // Gabungkan deskripsi kokurikuler dari sikap spiritual + sosial jika ada
    $sikap_spiritual = $rapor_data['sikap_spiritual'] ?? '';
    $sikap_sosial = $rapor_data['sikap_sosial'] ?? '';
    if (empty($kokurikuler) || $kokurikuler === '-') {
        $parts = [];
        if (!empty($sikap_spiritual) && $sikap_spiritual !== '-') $parts[] = $sikap_spiritual;
        if (!empty($sikap_sosial) && $sikap_sosial !== '-') $parts[] = $sikap_sosial;
        $kokurikuler = !empty($parts) ? implode(' ', $parts) : '-';
    }

    $ekskul_raw = $rapor_data['ekskul'] ?? '';
    $ekskul_data = ['wajib' => [], 'pilihan' => []];
    if (!empty($ekskul_raw)) {
        $decoded = json_decode($ekskul_raw, true);
        if (is_array($decoded) && (isset($decoded['wajib']) || isset($decoded['pilihan']))) {
            // Buang baris kosong / #N/A
            foreach (['wajib', 'pilihan'] as $tipe) {
                if (empty($decoded[$tipe]) || !is_array($decoded[$tipe])) continue;
                foreach ($decoded[$tipe] as $ek) {
                    $nama = trim($ek['nama'] ?? '');
                    if ($nama === '' || $nama === '-' || strcasecmp($nama, '#N/A') === 0) continue;
                    $ekskul_data[$tipe][] = $ek;
                }
            }
        } elseif (function_exists('ekskul_json_to_text')) {
            // teks WAJIB:/PILIHAN: — biarkan kosong dulu, tampilkan teks di box
        } else {
            // teks biasa lama
            $ekskul_data['wajib'][] = ['nama' => '-', 'predikat' => '-', 'keterangan' => $ekskul_raw];
        }
    }

    // Absensi
    $tahun_awal = intval(substr($tahun_nama, 0, 4));
    if ($semester === 'Ganjil') { $b_awal = "$tahun_awal-07-01"; $b_akhir = "$tahun_awal-12-31"; }
    else { $b_awal = ($tahun_awal + 1) . "-01-01"; $b_akhir = ($tahun_awal + 1) . "-06-30"; }
    $absensi = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
    $stmt_abs = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ? GROUP BY status");
    if ($stmt_abs) {
        $stmt_abs->bind_param("iss", $s['id'], $b_awal, $b_akhir);
        if ($stmt_abs->execute()) {
            $abs_r = $stmt_abs->get_result();
            while ($a = $abs_r->fetch_assoc()) {
                $st = $a['status'] ?? '';
                if (isset($absensi[$st])) $absensi[$st] = intval($a['jumlah']);
            }
        }
        $stmt_abs->close();
    }

    // Wali kelas
    $wali_nama = '-'; $wali_nip = '-';
    $stmt_wk = $conn->prepare("SELECT g.nama_lengkap, g.nip FROM guru g JOIN rombel r ON r.wali_kelas_id=g.id WHERE r.id=?");
    if ($stmt_wk) {
        $stmt_wk->bind_param("i", $s['rombel_id']);
        if ($stmt_wk->execute()) {
            $wk = $stmt_wk->get_result()->fetch_assoc();
            if ($wk) {
                $wali_nama = $wk['nama_lengkap'] ?? '-';
                $wali_nip = $wk['nip'] ?? '-';
            }
        }
        $stmt_wk->close();
    }

    $tanggal_rapor = date('d ') . $bulanIndo[(int)date('m')] . ' ' . date('Y');
?>

<div class="rapor-page">
    <!-- Header -->
    <div class="rapor-header">
        <h3>LAPORAN HASIL BELAJAR (RAPOR)</h3>
        <h4><?= e($nama_sekolah) ?></h4>
    </div>

    <!-- Identitas -->
    <table class="identity-table">
        <tr>
            <td style="width:140px; color:#555;">Nama Peserta Didik</td>
            <td style="width:2%;">:</td>
            <td style="width:42%; font-weight:700;"><?= e($s['nama_lengkap']) ?></td>
            <td style="width:14%; color:#555;">Kelas</td>
            <td style="width:2%;">:</td>
            <td style="width:23%;"><?= e($s['nama_kelas']) ?></td>
        </tr>
        <tr>
            <td style="color:#555;">NIS/NISN</td>
            <td>:</td>
            <td><?= e($s['nis'] ?? '-') ?> / <?= e($s['nisn'] ?? '-') ?></td>
            <td style="color:#555;">Fase</td>
            <td>:</td>
            <td><strong><?= e($fase) ?></strong></td>
        </tr>
        <tr>
            <td style="color:#555;">Sekolah</td>
            <td>:</td>
            <td><?= e($nama_sekolah) ?></td>
            <td style="color:#555;">Semester</td>
            <td>:</td>
            <td><?= e($semester_romawi) ?></td>
        </tr>
        <tr>
            <td style="color:#555;">Alamat</td>
            <td>:</td>
            <td><?= e($sekolah['alamat'] ?? '') ?><?= !empty($kota) ? ' - ' . e($kota) : '' ?></td>
            <td style="color:#555;">Tahun Ajaran</td>
            <td>:</td>
            <td><strong><?= e($tahun_nama) ?></strong></td>
        </tr>
    </table>

    <!-- Intrakurikuler — format sesuai rapor: tanpa Predikat -->
    <div class="section-header">INTRAKURIKULER</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:30%;">Mata Pelajaran</th>
                <th style="width:10%;">Nilai Akhir</th>
                <th style="width:56%;">Capaian Kompetensi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; foreach ($semua_nilai as $item):
                $cp_entry = $capaian_map_cp[$item['jabatan_id']] ?? null;
                $cp_text = $cp_entry['text'] ?? '';
                $cp_ket_belum = $cp_entry['keterangan_belum'] ?? '';
                $has_nilai = $item['nilai'] !== null && $item['nilai'] > 0;

                // Gabungkan capaian_text + keterangan_belum (tanpa label status di cetak)
                $capaian_display = '';
                if (!empty($cp_text)) {
                    $capaian_display .= $cp_text;
                }
                if (!empty($cp_ket_belum)) {
                    if (!empty($capaian_display)) $capaian_display .= ' ';
                    $capaian_display .= $cp_ket_belum;
                }

                // Fallback hanya bila ada nilai tapi capaian kosong
                if (empty($capaian_display) && $has_nilai) {
                    $capaian_display = 'Peserta didik menunjukkan kemampuan yang ' . ($item['nilai'] >= 80 ? 'baik' : 'cukup') . ' dalam mata pelajaran ' . $item['mapel'] . '.';
                }
            ?>
            <tr>
                <td class="text-center" style="vertical-align: middle;"><?= $no++ ?></td>
                <td style="vertical-align: middle;"><?= e($item['mapel']) ?></td>
                <td class="text-center font-bold" style="vertical-align: middle;"><?= $has_nilai ? number_format($item['nilai'], 0, ',', '.') : '–' ?></td>
                <td style="font-size:9pt; text-align: justify; text-align-last: left;">
                    <?= $capaian_display !== '' ? nl2br(e($capaian_display)) : '' ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($semua_nilai)): ?>
            <tr><td colspan="4" class="text-center" style="padding:12px; color:#9ca3af;">Belum ada daftar mata pelajaran</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Footer nama siswa -->
    <div class="rapor-footer">
        <?= e($s['nama_lengkap']) ?> | <?= e($s['nama_kelas']) ?> | <?= e($nama_sekolah) ?> | <?= str_pad($no_urut, 2, '0', STR_PAD_LEFT) ?>
    </div>

    <!-- Kokurikuler — deskripsi gabungan -->
    <div class="section-header">KOKURIKULER</div>
    <div class="box-container" style="min-height:50px;"><?= nl2br(e($kokurikuler)) ?></div>

    <!-- Ekstrakurikuler -->
    <div class="section-header">EKSTRAKURIKULER</div>
    <?php
    $is_ekskul_json = !empty($ekskul_raw) && is_array(json_decode($ekskul_raw, true)) && (json_last_error() === JSON_ERROR_NONE);
    $has_ekskul_rows = !empty($ekskul_data['wajib']) || !empty($ekskul_data['pilihan']);
    if ($is_ekskul_json && $has_ekskul_rows):
    ?>
    <table class="data-table" style="margin-bottom:8px;">
        <thead>
            <tr><th style="width:5%;">No</th><th style="width:30%;">Jenis Kegiatan</th><th style="width:10%;">Predikat</th><th style="width:55%;">Keterangan</th></tr>
        </thead>
        <tbody>
            <?php $no_ek = 1; foreach (['wajib', 'pilihan'] as $tipe):
                if (!empty($ekskul_data[$tipe])):
                    if ($tipe === 'wajib'): ?>
                        <tr style="background:#f3f4f6;"><td colspan="4" class="font-bold" style="font-size:9pt;">EKSKUL WAJIB</td></tr>
                    <?php else: ?>
                        <tr style="background:#f3f4f6;"><td colspan="4" class="font-bold" style="font-size:9pt;">EKSKUL PILIHAN</td></tr>
                    <?php endif;
                    foreach ($ekskul_data[$tipe] as $ek): ?>
                        <tr>
                            <td class="text-center"><?= $no_ek++ ?></td>
                            <td><?= e($ek['nama'] ?? '-') ?></td>
                            <td class="text-center"><?= e($ek['predikat'] ?? '-') ?></td>
                            <td style="font-size:9pt;"><?= e($ek['keterangan'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach;
                endif;
            endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="box-container" style="min-height:50px; margin-bottom:8px;"><?= nl2br(e($ekskul_raw ?: '-')) ?></div>
    <?php endif; ?>

    <!-- Catatan Wali Kelas & Ketidakhadiran -->
    <table style="width:100%; border-collapse:collapse; margin-bottom:8px;">
        <tr>
            <td style="width:55%; vertical-align:top; padding-right:10px;">
                <div class="section-header">CATATAN WALI KELAS</div>
                <div class="box-container" style="min-height:60px; margin-bottom:0;"><?= nl2br(e($catatan)) ?></div>
            </td>
            <td style="width:45%; vertical-align:top;">
                <div class="section-header">KETIDAKHADIRAN</div>
                <table class="data-table" style="margin-bottom:0;">
                    <tr><td style="width:60%;">Sakit</td><td class="text-center font-bold"><?= $absensi['sakit'] ?> Hari</td></tr>
                    <tr><td>Izin</td><td class="text-center font-bold"><?= $absensi['izin'] ?> Hari</td></tr>
                    <tr><td>Tanpa Keterangan</td><td class="text-center font-bold"><?= $absensi['alpha'] ?> Hari</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Tanggapan Orang Tua -->
    <div class="section-header">TANGGAPAN ORANG TUA/ WALI MURID</div>
    <div class="box-container" style="min-height:40px; margin-bottom:8px;">&nbsp;</div>

    <!-- Tanda Tangan -->
    <table class="signature-table">
        <tr>
            <td style="width:33%;"></td>
            <td style="width:34%;"></td>
            <td style="width:33%; text-align:left; padding-left:20px;"><?= e($kota) ?>, <?= e($tanggal_rapor) ?></td>
        </tr>
        <tr>
            <td>Orang Tua / Wali Murid</td>
            <td>Kepala <?= e($nama_sekolah) ?></td>
            <td style="padding-left:20px;">Wali Kelas</td>
        </tr>
        <tr class="space-signature"><td></td><td></td><td></td></tr>
        <tr>
            <td class="font-bold">(...........................................)</td>
            <td class="font-bold"><u><?= e($sekolah['kepala_sekolah'] ?? '-') ?></u></td>
            <td class="font-bold" style="padding-left:20px;"><u><?= e($wali_nama) ?></u></td>
        </tr>
        <tr>
            <td></td>
            <td style="font-size:9pt;">NIK.<?= e($sekolah['nip_kepsek'] ?? '-') ?></td>
            <td style="font-size:9pt; padding-left:20px;">NIK. <?= e($wali_nip) ?></td>
        </tr>
    </table>
</div>

<?php endforeach; ?>

<?php if (empty($siswa_list) && $kelas_id): ?>
    <div class="text-center text-muted py-5">
        <i class="bi bi-people" style="font-size:2.5rem; display:block; margin-bottom:0.5rem;"></i>
        Tidak ada siswa aktif di kelas ini
    </div>
<?php elseif (!$kelas_id): ?>
    <div class="text-center text-muted py-5">
        <i class="bi bi-arrow-up-circle" style="font-size:2.5rem; display:block; margin-bottom:0.5rem;"></i>
        Pilih <strong>Kelas</strong> terlebih dahulu untuk mencetak rapor
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
