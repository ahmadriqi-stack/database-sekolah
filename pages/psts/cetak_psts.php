<?php
$page_title = 'Cetak Nilai PSTS';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$jabatan_id = intval($_GET['jabatan_id'] ?? 0);
$filter_kelas = intval($_GET['kelas'] ?? 0);
if (get_user_role() !== 'admin' && $filter_kelas && !is_wali_kelas($conn, $filter_kelas)) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}

if (!$jabatan_id) {
    set_flash('danger', 'Mata pelajaran tidak ditemukan');
    redirect(base_url('/pages/psts/index.php'));
}

// Guru hanya boleh akses mata pelajaran yang diampunya
if (get_user_role() !== 'admin') {
    $guru_id = get_current_guru_id();
    $stmt_own = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND jabatan_id=? LIMIT 1");
    if ($stmt_own) {
        $stmt_own->bind_param("ii", $guru_id, $jabatan_id);
        $stmt_own->execute();
        $owned = (bool)$stmt_own->get_result()->fetch_row();
        $stmt_own->close();
        if (!$owned) {
            set_flash('danger', 'Anda tidak mengajar mata pelajaran ini.');
            redirect(base_url('/pages/psts/index.php'));
            exit;
        }
    }
}

// Data mapel
$mapel = fetch_one($conn, "SELECT * FROM jabatan WHERE id=?", [$jabatan_id], "i");
if (!$mapel) {
    set_flash('danger', 'Mata pelajaran tidak ditemukan');
    redirect(base_url('/pages/psts/index.php'));
}

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? 0;

// Query siswa — filter by mapel tingkat
$mapel_tingkat = intval($mapel['tingkat'] ?? 0);
$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
if (get_user_role() !== 'admin') { $sql .= " AND r.wali_kelas_id=" . intval(get_current_guru_id()); }
$params = []; $types = '';
if ($filter_kelas) { $sql .= " AND s.rombel_id=?"; $params[] = $filter_kelas; $types .= 'i'; }
if ($mapel_tingkat === 89) {
    $sql .= " AND r.tingkat IN (8,9)";
} elseif ($mapel_tingkat > 0) {
    $sql .= " AND r.tingkat=?";
    $params[] = $mapel_tingkat;
    $types .= 'i';
}
$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql); $stmt->bind_param($types, ...$params); $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

// Existing data
$existing = [];
$ex_rows = fetch_all($conn, "SELECT * FROM psts WHERE jabatan_id=? AND tahun_ajaran_id=?", [$jabatan_id, $ta_id], "ii");
foreach ($ex_rows as $r) { $existing[$r['siswa_id']] = $r; }

// Data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$nama_kepsek = $sekolah['kepala_sekolah'] ?? '...................';
$nip_kepsek = $sekolah['nip_kepsek'] ?? '';
$kota_sekolah = $sekolah['kota'] ?? 'Bekasi';
$sekolah_logo = '';
if (!empty($sekolah['logo']) && file_exists(dirname(__DIR__, 2) . '/' . $sekolah['logo'])) {
    $sekolah_logo = base_url('/' . $sekolah['logo']);
}

// Collect data
$headers = ['No', 'Nama Siswa', 'Kelas', 'Tingkat', 'SH 1', 'SH 2', 'PSTS', 'Rata-rata', 'KKTP'];
$dataRows = [];
$no = 1;
while ($s = $result->fetch_assoc()) {
    $ex = $existing[$s['id']] ?? null;
    $dataRows[] = [
        $no++,
        $s['nama_lengkap'],
        $s['nama_kelas'],
        $s['tingkat'],
        $ex ? $ex['sumatif_harian_1'] : '-',
        $ex ? $ex['sumatif_harian_2'] : '-',
        $ex ? $ex['psts'] : '-',
        $ex ? $ex['rata_rata_kelas'] : '-',
        $ex ? $ex['kktp'] : '75',
    ];
}

// Generate HTML for printing
$html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">';
$html .= '<title>Cetak Nilai PSTS</title>';
$html .= '<style>';
$html .= '@page { size: A4 portrait; margin: 15mm 15mm 20mm 15mm; }';
$html .= '* { box-sizing: border-box; margin: 0; padding: 0; }';
$html .= 'body { font-family: Arial, sans-serif; font-size: 11pt; color: #000; margin: 0; }';
$html .= '.container { max-width: 100%; }';
$html .= '.logo-sekolah { text-align: center; margin-bottom: 5px; }';
$html .= '.logo-sekolah img { height: 65px; }';
$html .= '.sekolah-nama { font-size: 14pt; font-weight: bold; color: #2563eb; margin-top: 3px; }';
$html .= '.nama-sekolah { font-size: 12pt; color: #333; margin-bottom: 10px; }';
$html .= 'h2 { text-align: center; color: #2563eb; border-bottom: 2px solid #2563eb; padding-bottom: 6px; font-size: 13pt; margin-bottom: 5px; }';
$html .= '.sub-title { text-align: center; font-size: 11pt; color: #555; margin-bottom: 15px; }';
$html .= '.info-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }';
$html .= '.info-table td { border: none; padding: 2px 5px; font-size: 10pt; }';
$html .= '.info-table td.label { font-weight: bold; width: 130px; color: #333; }';
$html .= 'table.data { width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 10pt; }';
$html .= 'table.data, table.data th, table.data td { border: 1px solid #000; }';
$html .= 'table.data th { background-color: #2563eb; color: #fff; padding: 6px 4px; text-align: center; font-size: 9pt; font-weight: bold; }';
$html .= 'table.data td { padding: 5px 4px; text-align: center; }';
$html .= 'table.data td.left { text-align: left; }';
$html .= '.ttd-area { margin-top: 50px; display: flex; justify-content: flex-end; }';
$html .= '.ttd-block { text-align: center; width: 200px; }';
$html .= '.ttd-kota-tgl { font-size: 10pt; margin-bottom: 3px; }';
$html .= '.ttd-jabatan { font-size: 10pt; margin-bottom: 3px; font-weight: bold; }';
$html .= '.ttd-space { height: 50px; border-bottom: 1px solid #000; margin-bottom: 3px; }';
$html .= '.ttd-nama { font-size: 11pt; font-weight: bold; }';
$html .= '.ttd-nip { font-size: 9pt; color: #555; }';
$html .= '.footer-note { text-align: center; font-size: 8pt; color: #999; margin-top: 30px; }';
$html .= '@media print { body { margin: 0; font-size: 10pt; } .no-print { display: none !important; } }';
$html .= '</style></head>';
$html .= '<body>';
$html .= '<div class="no-print" style="max-width:100%; margin-bottom:15px; display:flex; gap:8px; align-items:center;">';
$html .= '<a href="' . e(base_url('/pages/psts/index.php')) . '" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; background:#2563eb; color:#fff; text-decoration:none; border-radius:8px; font-size:10pt; font-weight:600;"><span aria-hidden="true">&larr;</span> Kembali</a>';
$html .= '<button data-print="1" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; background:#16a34a; color:#fff; border:none; border-radius:8px; font-size:10pt; font-weight:600; cursor:pointer;">Cetak</button>';
$html .= '</div>';
$html .= '<script src="' . e(base_url('/assets/js/csp-bootstrap.js')) . '"></script>';
$html .= '<div class="container">';

// Logo sekolah
if ($sekolah_logo) {
    $html .= '<div class="logo-sekolah"><img src="' . $sekolah_logo . '"></div>';
} else {
    $html .= '<div class="logo-sekolah"><i class="bi bi-mortarboard-fill" style="font-size: 48pt; color: #2563eb;"></i></div>';
}
$html .= '<div class="nama-sekolah">' . e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') . '</div>';

// Title
$html .= '<h2>NILAI PSTS</h2>';
$html .= '<p class="sub-title">' . e($mapel['nama_jabatan']) . ' — ' . ($ta_aktif ? e($ta_aktif['nama']) . ' ' . e($ta_aktif['semester']) : '') . '</p>';

// Info table
$html .= '<table class="info-table">';
$html .= '<tr><td class="label">Mata Pelajaran</td><td>: ' . e($mapel['nama_jabatan']) . '</td></tr>';
$html .= '<tr><td class="label">Tahun Ajaran</td><td>: ' . ($ta_aktif ? e($ta_aktif['nama']) . ' ' . e($ta_aktif['semester']) : '-') . '</td></tr>';
$html .= '</table>';

// Data table
$html .= '<table class="data">';
$html .= '<thead><tr>';
foreach ($headers as $h) { $html .= '<th>' . $h . '</th>'; }
$html .= '</tr></thead>';
$html .= '<tbody>';
foreach ($dataRows as $row) {
    $html .= '<tr>';
    foreach ($row as $i => $val) {
        if ($i == 1) {
            $html .= '<td class="left">' . e($val) . '</td>';
        } else {
            $html .= '<td>' . e($val) . '</td>';
        }
    }
    $html .= '</tr>';
}
$html .= '</tbody></table>';

// TTD Kepala Sekolah
$html .= '<div class="ttd-area">';
$html .= '<div class="ttd-block">';
$html .= '<p class="ttd-kota-tgl">' . e($kota_sekolah) . ', ' . date('d') . ' ' . date('F') . ' ' . date('Y') . '</p>';
$html .= '<p class="ttd-jabatan">Kepala Sekolah,</p>';
$html .= '<div class="ttd-space"></div>';
$html .= '<p class="ttd-nama">' . e(strtoupper($nama_kepsek)) . '</p>';
if (!empty($nip_kepsek)) {
    $html .= '<p class="ttd-nip">NIP.: ' . e($nip_kepsek) . '</p>';
}
$html .= '</div>';
$html .= '</div>';

// Footer
$html .= '<p class="footer-note">Dokumen ini dicetak dari Sistem e-Rapor SMPIT SALSABILA</p>';
$html .= '</div>';
$html .= '</body></html>';

// Output as printable HTML
echo $html;
exit;
