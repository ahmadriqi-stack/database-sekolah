<?php
$page_title = 'Download Nilai PSTS';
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

// Generate Word (.doc) document
$filename = 'PSTS_' . preg_replace('/[^a-zA-Z0-9]/', '_', $mapel['nama_jabatan']) . '_' . date('Y-m-d') . '.doc';

$html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">';
$html .= '<head><meta charset="UTF-8"><meta name="ProgId" content="Word.Document"><meta name="Generator" content="Microsoft Word 15">';
$html .= '<!--[if gte mso 9]><xml><o:DocumentProperties><o:Author>SMPIT SALSABILA</o:Author><o:LastAuthor>SMPIT SALSABILA</o:LastAuthor><o:Created>' . date('Y-m-d') . 'T' . date('H:i:s') . 'Z</o:Created></o:DocumentProperties></xml><![endif]-->';
$html .= '<style>';
$html .= 'body { font-family: Arial, sans-serif; font-size: 12pt; margin: 2cm; }';
$html .= 'table { border-collapse: collapse; width: 100%; margin: 15px 0; }';
$html .= 'table, th, td { border: 1px solid #000000; }';
$html .= 'th { background-color: #2563eb; color: #ffffff; padding: 8px 12px; text-align: center; font-size: 10pt; font-weight: bold; }';
$html .= 'td { padding: 6px 10px; text-align: center; font-size: 10pt; }';
$html .= 'td.left { text-align: left; }';
$html .= 'h2 { color: #2563eb; border-bottom: 2px solid #2563eb; padding-bottom: 8px; text-align: center; }';
$html .= 'p.sub { text-align: center; font-size: 11pt; color: #555; margin-bottom: 20px; }';
$html .= '.header-info table { border: none; margin-bottom: 20px; }';
$html .= '.header-info td { border: none; padding: 2px 0; font-size: 10pt; }';
$html .= '.header-info td.label { font-weight: bold; width: 120px; color: #333; }';
$html .= '.ttd-area { margin-top: 40px; }';
$html .= '.ttd-block { text-align: center; margin-bottom: 30px; }';
$html .= '.ttd-kota-tgl { font-size: 10pt; margin-bottom: 5px; }';
$html .= '.ttd-jabatan { font-size: 10pt; margin-bottom: 5px; font-weight: bold; }';
$html .= '.ttd-space { height: 50px; border-bottom: 1px solid #000; margin-bottom: 5px; }';
$html .= '.ttd-nama { font-size: 11pt; font-weight: bold; }';
$html .= '.ttd-nip { font-size: 9pt; color: #555; }';
$html .= '.logo-sekolah { text-align: center; margin-bottom: 10px; }';
$html .= '.logo-sekolah img { height: 60px; }';
$html .= '.logo-sekolah .sekolah-nama { font-size: 14pt; font-weight: bold; color: #2563eb; margin-top: 5px; }';
$html .= '</style></head>';
$html .= '<body>';

// Logo sekolah
if ($sekolah_logo) {
    $html .= '<div class="logo-sekolah"><img src="' . $sekolah_logo . '"></div>';
} else {
    $html .= '<div class="logo-sekolah"><i class="bi bi-mortarboard-fill" style="font-size: 48pt; color: #2563eb;"></i></div>';
}
$html .= '<div class="logo-sekolah"><strong class="sekolah-nama">' . e($sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA') . '</strong></div>';

// Title
$html .= '<h2>NILAI PSTS (Penilaian Sumatif Tengah Semester)</h2>';
$html .= '<p class="sub">' . e($mapel['nama_jabatan']) . '</p>';

// Header info
$html .= '<div class="header-info"><table>';
$html .= '<tr><td class="label">Mata Pelajaran</td><td>' . e($mapel['nama_jabatan']) . '</td></tr>';
$html .= '<tr><td class="label">Tahun Ajaran</td><td>' . ($ta_aktif ? e($ta_aktif['nama']) . ' — ' . e($ta_aktif['semester']) : '-') . '</td></tr>';
$html .= '<tr><td class="label">Tanggal Cetak</td><td>' . date('d M Y') . '</td></tr>';
$html .= '</table></div>';

// Data table
$html .= '<table>';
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

// Footer
$html .= '<p style="text-align:center; font-size:9pt; color:#999; margin-top:20px;">Dokumen ini dicetak dari Sistem e-Rapor SMPIT SALSABILA</p>';

// Tanda Tangan Kepala Sekolah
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

$html .= '</body></html>';

// Output as Word document
header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($html));
echo $html;
exit;
