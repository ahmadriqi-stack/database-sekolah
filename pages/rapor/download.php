<?php
/**
 * Download Rekap Nilai — Excel (CSV with BOM)
 * Format: 1 baris per siswa, kolom = semua mapel aktif + ekskul + absensi
 */
$page_title = 'Download Rekap Nilai';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$filter_kelas = intval($_GET['kelas'] ?? 0);
$filter_nama = trim($_GET['nama'] ?? '');

// Wali kelas hanya boleh download rekap rombel yang diampunya
if (get_user_role() !== 'admin' && $filter_kelas > 0 && !is_wali_kelas($conn, $filter_kelas)) {
    http_response_code(403);
    echo 'Akses ditolak — hanya wali kelas rombel tersebut';
    exit;
}

$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];

if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match($jab_tingkat, $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($kt <= 0) return true;
        if ($jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

// Daftar mapel per tingkat (urutan sama dengan input nilai / cetak rapor)
$mapel_by_tingkat = [];
$rs_mapel = $conn->query("SELECT id, kode, nama_jabatan, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");
if ($rs_mapel) {
    while ($m = $rs_mapel->fetch_assoc()) {
        $mapel_by_tingkat[intval($m['tingkat'] ?? 0)][] = $m;
    }
}

// Siswa yang ditampilkan
$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
$params = [];
$types = '';
if ($filter_kelas) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($filter_nama) {
    $sql .= " AND s.nama_lengkap LIKE ?";
    $params[] = "%$filter_nama%";
    $types .= 's';
}
$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

// Rentang semester (sama dengan cetak rapor)
$tahun_awal = intval(substr($tahun_nama, 0, 4));
if ($semester === 'Ganjil') { $b_awal = "$tahun_awal-07-01"; $b_akhir = "$tahun_awal-12-31"; }
else { $b_awal = ($tahun_awal + 1) . "-01-01"; $b_akhir = ($tahun_awal + 1) . "-06-30"; }

// ─── Susun header kolom ───
$tingkat_list = [7, 8, 9];
$mapel_cols = []; // [tingkat][mapel_id] = nama
foreach ($tingkat_list as $t) {
    $mapel_cols[$t] = [];
    if (!empty($mapel_by_tingkat[0])) {
        foreach ($mapel_by_tingkat[0] as $m) $mapel_cols[$t][] = $m;
    }
    if (!empty($mapel_by_tingkat[$t])) {
        foreach ($mapel_by_tingkat[$t] as $m) $mapel_cols[$t][] = $m;
    }
}

// ─── Build rows ───
$rows = [];
$headers = [
    'No', 'Nama Siswa', 'NIS', 'NISN', 'Kelas', 'Fase',
];
// Kolom mapel per tingkat (hanya tingkat yang ada di data)
$active_tingkat = [];
while ($s = $result->fetch_assoc()) {
    $t = intval($s['tingkat'] ?? 0);
    if (!in_array($t, $active_tingkat, true)) $active_tingkat[] = $t;
}
$result ? $result->data_seek(0) : null;

sort($active_tingkat);
foreach ($active_tingkat as $t) {
    foreach ($mapel_cols[$t] as $m) {
        $headers[] = 'Kelas ' . $t . ' — ' . ($m['nama_jabatan'] ?: ('Mapel #' . $m['id']));
    }
}
$headers[] = 'Rata-rata';
$headers[] = 'Ekskul Wajib';
$headers[] = 'Ekskul Pilihan';
$headers[] = 'Sakit';
$headers[] = 'Izin';
$headers[] = 'Alpha';
$headers[] = 'Catatan Wali Kelas';

// ─── Ambil nilai per siswa ───
$no = 1;
while ($s = $result->fetch_assoc()) {
    $sid = intval($s['id']);
    $rombel_id = intval($s['rombel_id']);
    $tingkat = intval($s['tingkat'] ?? 0);

    // Nilai mapel
    $nilai_by_jab = [];
    $stmt_n = $conn->prepare(
        "SELECT n.jabatan_id, n.nilai_akhir FROM nilai n WHERE n.siswa_id=? AND n.rombel_id=?"
    );
    if ($stmt_n) {
        $stmt_n->bind_param("ii", $sid, $rombel_id);
        if ($stmt_n->execute()) {
            $nr = $stmt_n->get_result();
            while ($n = $nr->fetch_assoc()) {
                $nilai_by_jab[intval($n['jabatan_id'])] = floatval($n['nilai_akhir'] ?? 0);
            }
            $nr->free();
        }
        $stmt_n->close();
    }

    $row = [
        $no++,
        $s['nama_lengkap'] ?? '',
        $s['nis'] ?? '',
        $s['nisn'] ?? '',
        $s['nama_kelas'] ?? '',
        ($faseMap = [7 => 'D', 8 => 'E', 9 => 'F'])[$tingkat] ?? 'E',
    ];

    $sum = 0; $count = 0;
    foreach ($active_tingkat as $t) {
        if ($t !== $tingkat) {
            // Kosongkan kolom mapel dari tingkat lain
            foreach ($mapel_cols[$t] as $m) $row[] = '';
            continue;
        }
        foreach ($mapel_cols[$t] as $m) {
            $jid = intval($m['id']);
            $na = $nilai_by_jab[$jid] ?? null;
            if ($na !== null && $na > 0) {
                $row[] = number_format($na, 0, ',', '.');
                $sum += $na;
                $count++;
            } else {
                $row[] = '';
            }
        }
    }
    $row[] = $count > 0 ? number_format($sum / $count, 1, ',', '.') : '';

    // Ekskul
    $ekskul_wajib = []; $ekskul_pilihan = [];
    $stmt_r = $conn->prepare("SELECT ekskul FROM rapor WHERE siswa_id=? AND rombel_id=? ORDER BY id DESC LIMIT 1");
    if ($stmt_r) {
        $stmt_r->bind_param("ii", $sid, $rombel_id);
        if ($stmt_r->execute()) {
            $rr = $stmt_r->get_result();
            if ($rr && $rapor_row = $rr->fetch_assoc()) {
                $ekskul_raw = $rapor_row['ekskul'] ?? '';
                if (!empty($ekskul_raw)) {
                    $decoded = json_decode($ekskul_raw, true);
                    if (is_array($decoded) && (isset($decoded['wajib']) || isset($decoded['pilihan']))) {
                        foreach (['wajib', 'pilihan'] as $tipe) {
                            if (empty($decoded[$tipe]) || !is_array($decoded[$tipe])) continue;
                            foreach ($decoded[$tipe] as $ek) {
                                $nm = trim($ek['nama'] ?? '');
                                if ($nm === '' || $nm === '-' || strcasecmp($nm, '#N/A') === 0) continue;
                                if ($tipe === 'wajib') $ekskul_wajib[] = $nm;
                                else $ekskul_pilihan[] = $nm;
                            }
                        }
                    } elseif (!empty($ekskul_raw) && $ekskul_raw !== '-') {
                        $ekskul_wajib[] = $ekskul_raw;
                    }
                }
            }
            if ($rr) $rr->free();
        }
        $stmt_r->close();
    }
    $row[] = implode(', ', $ekskul_wajib);
    $row[] = implode(', ', $ekskul_pilihan);

    // Absensi
    $abs = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
    $stmt_abs = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ? GROUP BY status");
    if ($stmt_abs) {
        $stmt_abs->bind_param("iss", $sid, $b_awal, $b_akhir);
        if ($stmt_abs->execute()) {
            $ar = $stmt_abs->get_result();
            while ($a = $ar->fetch_assoc()) {
                if (isset($abs[$a['status']])) $abs[$a['status']] = intval($a['jumlah']);
            }
            $ar->free();
        }
        $stmt_abs->close();
    }
    $row[] = $abs['sakit'];
    $row[] = $abs['izin'];
    $row[] = $abs['alpha'];

    // Catatan wali kelas
    $catatan = '-';
    $stmt_c = $conn->prepare("SELECT catatan_walas FROM rapor WHERE siswa_id=? AND rombel_id=? ORDER BY id DESC LIMIT 1");
    if ($stmt_c) {
        $stmt_c->bind_param("ii", $sid, $rombel_id);
        if ($stmt_c->execute()) {
            $cr = $stmt_c->get_result();
            if ($cr && $c_row = $cr->fetch_assoc()) {
                $catatan = trim($c_row['catatan_walas'] ?? '') ?: '-';
            }
            if ($cr) $cr->free();
        }
        $stmt_c->close();
    }
    $row[] = $catatan;

    $rows[] = $row;
}

// ─── Output CSV (BOM untuk Excel UTF-8) ───
$filename = 'rekap-nilai-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM

fputcsv($out, ['REKAP NILAI — ' . ($ta_aktif['nama'] ?? '') . ' · Semester ' . ($semester ?? '-')]);
fputcsv($out, ['Sekolah: ' . ($sekolah['nama_sekolah'] ?? '')]);
fputcsv($out, $headers);
function csv_sanitize_cell($v) {
    if (!is_string($v)) return $v;
    // Formulasi injection: kolom yang dimulai dengan =, +, -, @, tab
    if (strlen($v) > 0 && in_array($v[0], ['=', '+', '-', '@', "\t"])) {
        return "'" . $v;
    }
    return $v;
}

foreach ($rows as $r) {
    fputcsv($out, array_map('csv_sanitize_cell', $r));
}
fclose($out);
exit;
