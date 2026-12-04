<?php
$page_title = 'Jadwal Pelajaran';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/jadwal_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal. Cek config/database.php / .env / MySQL.');
}
ensure_jadwal_tables($conn);

// Tahun ajaran aktif
$ta_aktif = jadwal_safe_assoc($conn, "SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
$ta_id = (int)($ta_aktif['id'] ?? 0);
$is_admin = (function_exists('get_user_role') && get_user_role() === 'admin');
ensure_jumat_system($conn, $ta_id);

// Filter
$filter_kelas = $_GET['kelas'] ?? '';
$filter_guru = $_GET['guru'] ?? '';

// Rombel list
$rombel_list = [];
if ($conn && $ta_id > 0) {
    $rombel_stmt = $conn->prepare("SELECT id, nama_kelas, tingkat FROM rombel WHERE tahun_ajaran_id = ? ORDER BY tingkat, nama_kelas");
    if ($rombel_stmt) {
        $rombel_stmt->bind_param("i", $ta_id);
        $rombel_stmt->execute();
        $rombel_list = $rombel_stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        $rombel_stmt->close();
    }
}

// Guru list (sembunyikan akun sistem Istirahat & Apel)
$guru_list = jadwal_safe_query($conn, "SELECT id, nama_lengkap FROM guru WHERE status='aktif' AND (nip IS NULL OR nip NOT IN ('SYSTEM-IST','SYSTEM-APEL','SYSTEM-JUMAT','SYSTEM-IMLA','SYSTEM-PIKET')) ORDER BY nama_lengkap");

// Mapel list
$mapel_list = jadwal_safe_query($conn, "SELECT id, kode, nama_mapel FROM mapel ORDER BY nama_mapel");

// Mapel & guru sistem: Istirahat & Apel (Senin)
$ist_row = jadwal_safe_assoc($conn, "SELECT id FROM mapel WHERE kode='IST' LIMIT 1");
$ist_mapel_id = $ist_row ? (int)$ist_row['id'] : 0;
$ist_guru_row = jadwal_safe_assoc($conn, "SELECT id FROM guru WHERE nip='SYSTEM-IST' LIMIT 1");
$ist_guru_id = $ist_guru_row ? (int)$ist_guru_row['id'] : 0;
$apel_row = jadwal_safe_assoc($conn, "SELECT id FROM mapel WHERE kode='APEL' LIMIT 1");
$apel_mapel_id = $apel_row ? (int)$apel_row['id'] : 0;
$apel_guru_row = jadwal_safe_assoc($conn, "SELECT id FROM guru WHERE nip='SYSTEM-APEL' LIMIT 1");
$apel_guru_id = $apel_guru_row ? (int)$apel_guru_row['id'] : 0;

// Query jadwal
$jadwals = [];
$sql = "SELECT j.*, g.nama_lengkap AS nama_guru, m.nama_mapel, m.kode AS kode_mapel,
               r.nama_kelas, r.tingkat
        FROM jadwal_pelajaran j
        JOIN guru g ON j.guru_id = g.id
        JOIN mapel m ON j.mapel_id = m.id
        JOIN rombel r ON j.rombel_id = r.id
        WHERE j.tahun_ajaran_id = ?";
$params = [$ta_id];
$types = 'i';

if ($filter_kelas) {
    $sql .= " AND j.rombel_id = ?";
    $params[] = intval($filter_kelas);
    $types .= 'i';
}
if ($filter_guru) {
    $sql .= " AND j.guru_id = ?";
    $params[] = intval($filter_guru);
    $types .= 'i';
}

$sql .= " ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai";

if ($conn) {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            // Pusa Summah: Kamis kelas 7/8/9 tidak boleh PJOK — tampilkan sebagai kegiatan
            if (jd_is_pjok_kamis_forbidden($row['hari'] ?? '', $row['kode_mapel'] ?? '', $row['tingkat'] ?? 0)) {
                $row = jd_pusa_row($row);
            }
            $jadwals[] = $row;
        }
        $stmt->close();
    }
}

$total = count($jadwals);

// Rekap jumlah jam mengajar per guru (kegiatan sistem dikecualikan)
// 1 JP ≈ 35 menit; jam sekolah SMPIT ~07:00–15:05
$guru_teaching_hours = []; // guru_id => ['nama', 'inisial', 'jp', 'menit', 'mapel' => [], 'kelas' => []]
$sys_kode = ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET'];
$sys_guru_nip = ['SYSTEM-IST','SYSTEM-APEL','SYSTEM-JUMAT','SYSTEM-IMLA','SYSTEM-PIKET'];

function jd_is_teaching_row($row, $sys_kode, $sys_guru_nip) {
    $kode = strtoupper(trim((string)($row['kode_mapel'] ?? '')));
    if (in_array($kode, $sys_kode, true)) return false;
    $nip = trim((string)($row['nip'] ?? ''));
    if ($nip !== '' && in_array($nip, $sys_guru_nip, true)) return false;
    $gname = (string)($row['nama_guru'] ?? '');
    if (strpos($gname, 'Solat Jum') === 0 || $gname === 'IMLA' || strpos($gname, 'Piket') === 0 || $gname === 'Pusa Summah') return false;
    if (in_array($gname, ['Istirahat','Apel'], true)) return false;
    return true;
}

function jd_minutes_between($mulai, $selesai) {
    $m = strtotime((string)$mulai);
    $s = strtotime((string)$selesai);
    if (!$m || !$s) return 0;
    $diff = (int)round(($s - $m) / 60);
    return $diff > 0 ? $diff : 0;
}

// Query lengkap + nip untuk deteksi sistem
$sql_th = "SELECT j.guru_id, g.nama_lengkap AS nama_guru, g.nip, m.kode AS kode_mapel, m.nama_mapel,
                  j.rombel_id, r.nama_kelas, r.tingkat, j.jam_mulai, j.jam_selesai, j.hari
           FROM jadwal_pelajaran j
           JOIN guru g ON j.guru_id = g.id
           JOIN mapel m ON j.mapel_id = m.id
           JOIN rombel r ON j.rombel_id = r.id
           WHERE j.tahun_ajaran_id = ?";
$params_th = [$ta_id];
$types_th = 'i';
if ($filter_kelas) { $sql_th .= " AND j.rombel_id = ?"; $params_th[] = intval($filter_kelas); $types_th .= 'i'; }
if ($filter_guru) { $sql_th .= " AND j.guru_id = ?"; $params_th[] = intval($filter_guru); $types_th .= 'i'; }
$sql_th .= " ORDER BY g.nama_lengkap, FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai";
if ($conn) {
    $st = $conn->prepare($sql_th);
    if ($st) {
        $st->bind_param($types_th, ...$params_th);
        $st->execute();
        $rs = $st->get_result();
        while ($row = $rs->fetch_assoc()) {
            // Pusa Summah (Kamis kelas 7–9) bukan jam mengajar PJOK
            if (jd_is_pjok_kamis_forbidden($row['hari'] ?? '', $row['kode_mapel'] ?? '', $row['tingkat'] ?? 0)) continue;
            if (!jd_is_teaching_row($row, $sys_kode, $sys_guru_nip)) continue;
            $gid = (int)$row['guru_id'];
            if (!isset($guru_teaching_hours[$gid])) {
                $guru_teaching_hours[$gid] = [
                    'guru_id' => $gid,
                    'nama' => $row['nama_guru'],
                    'inisial' => wk_guru_inisial($row['nama_guru'], $row['kode_mapel']),
                    'jp' => 0,
                    'menit' => 0,
                    'mapel' => [],
                    'kelas' => [],
                ];
            }
            $menit = jd_minutes_between($row['jam_mulai'], $row['jam_selesai']);
            $guru_teaching_hours[$gid]['menit'] += $menit;
            // JP = menit / 35, dibulatkan ke atas per slot (minimal 1)
            $jp = max(1, (int)ceil($menit / 35));
            $guru_teaching_hours[$gid]['jp'] += $jp;
            $guru_teaching_hours[$gid]['mapel'][$row['nama_mapel'] ?? ''] = true;
            $guru_teaching_hours[$gid]['kelas'][$row['nama_kelas'] ?? ''] = true;
        }
        $st->close();
    }
}
// Urutkan: JP tertinggi dulu, lalu nama
uasort($guru_teaching_hours, function ($a, $b) {
    if ($a['jp'] !== $b['jp']) return $b['jp'] <=> $a['jp'];
    return strcmp($a['nama'], $b['nama']);
});
$total_jp_all = 0;
$total_menit_all = 0;
foreach ($guru_teaching_hours as $th) {
    $total_jp_all += $th['jp'];
    $total_menit_all += $th['menit'];
}
$guru_count_teaching = count($guru_teaching_hours);

// Deteksi bentrok guru (semua jadwal TA aktif, bukan hanya filter)
// Satu guru tidak boleh mengajar 2+ kelas di hari+jam yang sama / overlap
$guru_conflict_map = []; // id jadwal => detail bentrok
$guru_conflict_summary = [];
if ($ta_id > 0 && $conn) {
    $sql_c = "SELECT a.id AS id_a, b.id AS id_b,
                     a.guru_id,
                     ga.nama_lengkap AS nama_guru,
                     a.hari, a.jam_mulai AS mulai_a, a.jam_selesai AS selesai_a,
                     b.jam_mulai AS mulai_b, b.jam_selesai AS selesai_b,
                     ra.nama_kelas AS kelas_a, rb.nama_kelas AS kelas_b,
                     ma.nama_mapel AS mapel_a, mb.nama_mapel AS mapel_b
              FROM jadwal_pelajaran a
              JOIN jadwal_pelajaran b
                ON a.guru_id = b.guru_id
               AND a.hari = b.hari
               AND a.tahun_ajaran_id = b.tahun_ajaran_id
               AND a.id < b.id
               AND a.jam_mulai < b.jam_selesai
               AND a.jam_selesai > b.jam_mulai
              JOIN guru ga ON a.guru_id = ga.id
              JOIN rombel ra ON a.rombel_id = ra.id
              JOIN rombel rb ON b.rombel_id = rb.id
              JOIN mapel ma ON a.mapel_id = ma.id
              JOIN mapel mb ON b.mapel_id = mb.id
              WHERE a.tahun_ajaran_id = ?
                AND ma.kode NOT IN ('IST','APEL','JUMAT','IMLA','SHOLAT','PIKET') AND mb.kode NOT IN ('IST','APEL','JUMAT','IMLA','SHOLAT','PIKET')
                AND (ga.nip IS NULL OR ga.nip NOT IN ('SYSTEM-IST','SYSTEM-APEL','SYSTEM-JUMAT','SYSTEM-IMLA','SYSTEM-PIKET'))";
    $stmt_c = $conn->prepare($sql_c);
    if ($stmt_c) {
    $stmt_c->bind_param("i", $ta_id);
    $stmt_c->execute();
    $res_c = $stmt_c->get_result();
    while ($c = $res_c->fetch_assoc()) {
        $guru_conflict_map[$c['id_a']] = $c;
        $guru_conflict_map[$c['id_b']] = $c;
        $key = $c['guru_id'] . '|' . $c['hari'] . '|' . $c['mulai_a'];
        if (!isset($guru_conflict_summary[$key])) {
            $guru_conflict_summary[$key] = [
                'guru_id' => intval($c['guru_id']),
                'guru' => $c['nama_guru'],
                'hari' => $c['hari'],
                'jam' => substr($c['mulai_a'],0,5) . '-' . substr(max($c['selesai_a'],$c['selesai_b']),0,5),
                'kelas' => [],
            ];
        }
        $guru_conflict_summary[$key]['kelas'][$c['kelas_a']] = true;
        $guru_conflict_summary[$key]['kelas'][$c['kelas_b']] = true;
    }
    $stmt_c->close();
    }
}

// Filter bentrok yang relevan dengan filter aktif (kelas/guru)
$visible_conflicts = [];
foreach ($guru_conflict_summary as $cs) {
    if ($filter_guru && intval($filter_guru) > 0 && intval($cs['guru_id']) !== intval($filter_guru)) {
        continue;
    }
    if ($filter_kelas && intval($filter_kelas) > 0) {
        $kelas_name = '';
        foreach ($rombel_list as $r) {
            if (intval($r['id']) === intval($filter_kelas)) { $kelas_name = $r['nama_kelas']; break; }
        }
        if ($kelas_name !== '' && !isset($cs['kelas'][$kelas_name])) continue;
    }
    $cs['kelas'] = array_keys($cs['kelas']);
    $visible_conflicts[] = $cs;
}

// Stats per hari
$hari_count = [];
foreach ($jadwals as $j) {
    $hari_count[$j['hari']] = ($hari_count[$j['hari']] ?? 0) + 1;
}

// Jam pelajaran: input manual bebas (tanpa template slot JP)

// Mapel color palette
$mapel_palettes = [
    'MTK'    => ['bg'=>'#dbeafe','border'=>'#3b82f6','text'=>'#1e40af','gradient'=>'linear-gradient(135deg,#dbeafe,#93c5fd)'],
    'BIN'    => ['bg'=>'#fce7f3','border'=>'#ec4899','text'=>'#9d174d','gradient'=>'linear-gradient(135deg,#fce7f3,#f9a8d4)'],
    'BIG'    => ['bg'=>'#e0e7ff','border'=>'#6366f1','text'=>'#3730a3','gradient'=>'linear-gradient(135deg,#e0e7ff,#a5b4fc)'],
    'IPA'    => ['bg'=>'#dcfce7','border'=>'#22c55e','text'=>'#166534','gradient'=>'linear-gradient(135deg,#dcfce7,#86efac)'],
    'IPS'    => ['bg'=>'#fef3c7','border'=>'#f59e0b','text'=>'#92400e','gradient'=>'linear-gradient(135deg,#fef3c7,#fcd34d)'],
    'PKn'    => ['bg'=>'#d1fae5','border'=>'#10b981','text'=>'#065f46','gradient'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)'],
    'PAI'    => ['bg'=>'#ede9fe','border'=>'#8b5cf6','text'=>'#5b21b6','gradient'=>'linear-gradient(135deg,#ede9fe,#c4b5fd)'],
    'PJOK'   => ['bg'=>'#ccfbf1','border'=>'#14b8a6','text'=>'#0f766e','gradient'=>'linear-gradient(135deg,#ccfbf1,#99f6e4)'],
    'SBK'    => ['bg'=>'#fef9c3','border'=>'#eab308','text'=>'#854d0e','gradient'=>'linear-gradient(135deg,#fef9c3,#fde047)'],
    'TIK'    => ['bg'=>'#e0f2fe','border'=>'#0ea5e9','text'=>'#0c4a6e','gradient'=>'linear-gradient(135deg,#e0e7ff,#7dd3fc)'],
    'BT'     => ['bg'=>'#d1fae5','border'=>'#34d399','text'=>'#065f46','gradient'=>'linear-gradient(135deg,#d1fae5,#a7f3d0)'],
    'AKHLAK' => ['bg'=>'#fce7f3','border'=>'#f472b6','text'=>'#9d174d','gradient'=>'linear-gradient(135deg,#fce7f3,#fbcfe8)'],
    'IST'    => ['bg'=>'#f1f5f9','border'=>'#94a3b8','text'=>'#475569','gradient'=>'linear-gradient(135deg,#f1f5f9,#cbd5e1)'],
    'APEL'   => ['bg'=>'#ffedd5','border'=>'#f97316','text'=>'#9a3412','gradient'=>'linear-gradient(135deg,#ffedd5,#fdba74)'],
    'JUMAT'  => ['bg'=>'#d1fae5','border'=>'#10b981','text'=>'#065f46','gradient'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)'],
    'SHOLAT' => ['bg'=>'#d1fae5','border'=>'#10b981','text'=>'#065f46','gradient'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)'],
    'IMLA'   => ['bg'=>'#fef3c7','border'=>'#f59e0b','text'=>'#92400e','gradient'=>'linear-gradient(135deg,#fef3c7,#fcd34d)'],
    'PIKET'  => ['bg'=>'#e2e8f0','border'=>'#94a3b8','text'=>'#334155','gradient'=>'linear-gradient(135deg,#e2e8f0,#cbd5e1)'],
    'PUSA'   => ['bg'=>'#d1fae5','border'=>'#10b981','text'=>'#065f46','gradient'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)'],
];
$default_palette = ['bg'=>'#f1f5f9','border'=>'#94a3b8','text'=>'#475569','gradient'=>'linear-gradient(135deg,#f1f5f9,#cbd5e1)'];

function getMapelPalette($kode) {
    global $mapel_palettes, $default_palette;
    return $mapel_palettes[$kode] ?? $default_palette;
}

/** Label kelas pendek untuk header huruf: VII-A → A, VIII-B → B */
function wk_huruf_kelas($nama, $tingkat = null) {
    $nama = trim((string)$nama);
    if (preg_match('/-?\s*([A-Z])$/i', $nama, $m)) {
        return strtoupper($m[1]);
    }
    if ($tingkat !== null && $tingkat !== '') {
        return strtoupper(substr($nama, -1));
    }
    return $nama;
}

/** Angka tingkat dari nama atau field tingkat */
function wk_angka_tingkat($tingkat, $nama = '') {
    if ($tingkat !== null && $tingkat !== '' && is_numeric($tingkat)) {
        return (int)$tingkat;
    }
    $romawi = ['VII'=>7,'VIII'=>8,'IX'=>9,'X'=>10,'XI'=>11,'XII'=>12,'XIII'=>13];
    foreach ($romawi as $r => $n) {
        if (stripos($nama, $r) === 0) return $n;
    }
    if (preg_match('/(\d+)/', $nama, $m)) return (int)$m[1];
    return 0;
}

/** Label tingkat header: 7, 8, 9 */
function wk_label_tingkat($angka) {
    return (string)(int)$angka;
}

/** Nama guru untuk sel mingguan: buang gelar agar muat di sel */
function wk_guru_label($nama, $kode = '') {
    $nama = trim((string)$nama);
    $kode = strtoupper(trim((string)$kode));
    if ($nama === '' || in_array($nama, ['Istirahat','Apel','—','-'], true) || strpos($nama, 'Solat Jum') === 0 || strpos($nama, 'Sholat Jum') === 0 || $nama === 'IMLA' || strpos($nama, 'Piket') === 0) {
        if ($kode === 'IST') return 'Istirahat';
        if ($kode === 'APEL') return 'Apel/ Pembiasaan Pagi';
        if ($kode === 'JUMAT' || $kode === 'SHOLAT') return "Solat Jum'at";
        if ($kode === 'IMLA') return 'IMLA';
        if ($kode === 'PIKET') return 'Piket';
        return '';
    }
    if ($kode === 'IST') return 'Istirahat';
    if ($kode === 'APEL') return 'Apel/ Pembiasaan Pagi';
    if ($kode === 'JUMAT' || $kode === 'SHOLAT') return "Solat Jum'at";
    if ($kode === 'IMLA') return 'IMLA';
    if ($kode === 'PIKET') return 'Piket';
    if ($kode === 'PUSA') return 'Pusa Summah';
    // Potong setelah koma (gelar: S.Pd, S.Ag, dll.)
    $clean = trim(preg_split('/,/', $nama)[0]);
    return $clean !== '' ? $clean : $nama;
}

/** Inisial guru untuk sel merah ala poster: AF, RD, NA, dst. */
function wk_guru_inisial($nama, $kode = '') {
    $nama = trim((string)$nama);
    $kode = strtoupper(trim((string)$kode));
    $is_system = ($nama === '' || in_array($nama, ['—','-','Istirahat','Apel'], true) || strpos($nama, 'Solat Jum') === 0 || strpos($nama, 'Sholat Jum') === 0 || $nama === 'IMLA' || strpos($nama, 'Piket') === 0);
    if ($is_system) {
        if ($kode === 'IST') return 'IST';
        if ($kode === 'APEL') return 'AP';
        if ($kode === 'JUMAT' || $kode === 'SHOLAT') return 'SJ';
        if ($kode === 'IMLA') return 'IM';
        if ($kode === 'PIKET') return 'PK';
        if ($kode === 'PUSA') return 'PS';
        return $kode !== '' ? strtoupper($kode) : '';
    }
    // Nama guru nyata → inisial (termasuk baris APEL/IST yang punya guru)
    $clean = trim(preg_split('/,/', $nama)[0]);
    $parts = preg_split('/\s+/', $clean);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
    }
    return strtoupper(substr($clean, 0, 2));
}

/** Apakah baris jadwal berupa kegiatan sistem (bukan mengajar guru nyata) */
function wk_is_system_cell($cell) {
    $kode = strtoupper(trim((string)($cell['kode_mapel'] ?? '')));
    $gname = (string)($cell['nama_guru'] ?? '');
    return in_array($kode, ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET','PUSA'], true)
        || strpos($gname, 'Solat Jum') === 0
        || strpos($gname, 'Sholat Jum') === 0
        || $gname === 'IMLA'
        || $gname === 'Pusa Summah'
        || strpos($gname, 'Piket') === 0
        || in_array($gname, ['Istirahat','Apel'], true);
}

/** Palet warna khusus penanda kode guru (indeks 0–15) */
function wk_guru_palette() {
    return [
        // [grad_top, grad_bottom, border, chip_text]
        ['3b82f6', '1d4ed8', '1e3a8a', 'eff6ff'], // biru
        ['14b8a6', '0f766e', '115e59', 'ecfeff'], // teal
        ['f59e0b', 'd97706', '92400e', 'fffbeb'], // amber
        ['8b5cf6', '7c3aed', '5b21b6', 'f5f3ff'], // violet
        ['fb7185', 'e11d48', '9f1239', 'fff1f2'], // rose
        ['38bdf8', '0284c7', '075985', 'f0f9ff'], // sky
        ['4ade80', '16a34a', '166534', 'f0fdf4'], // hijau
        ['fb923c', 'ea580c', '9a3412', 'fff7ed'], // oranye
        ['a5b4fc', '6366f1', '4338ca', 'eef2ff'], // indigo
        ['2dd4bf', '0d9488', '115e59', 'f0fdfa'], // cyan
        ['facc15', 'ca8a04', '854d0e', 'fefce8'], // kuning
        ['d946ef', 'c026d3', '86198f', 'fdf4ff'], // fuchsia
        ['60a5fa', '2563eb', '1e40af', 'eff6ff'], // biru2
        ['f472b6', 'db2777', '9d174d', 'fdf2f8'], // pink
        ['94a3b8', '475569', '1e293b', 'f8fafc'], // abu sistem
        ['fde047', 'eab308', 'a16207', 'fefce8'], // emas IMLA
    ];
}

/**
 * Indeks warna penanda guru — stabil dari guru_id (fallback: crc32 nama).
 * Sistem (IST/APEL/JUMAT/IMLA/PIKET) memakai warna tetap.
 */
function wk_guru_color_idx($cell) {
    if (!$cell) return 14;
    $kode = strtoupper(trim((string)($cell['kode_mapel'] ?? '')));
    if (wk_is_system_cell($cell)) {
        if ($kode === 'IST') return 10;
        if ($kode === 'APEL') return 7;
        if ($kode === 'JUMAT' || $kode === 'SHOLAT') return 6;
        if ($kode === 'IMLA') return 15;
        if ($kode === 'PIKET') return 14;
        if ($kode === 'PUSA') return 6;
        return 14;
    }
    $gid = (int)($cell['guru_id'] ?? 0);
    $gname = (string)($cell['nama_guru'] ?? '');
    $seed = $gid > 0 ? $gid : crc32($gname !== '' ? $gname : ($cell['kode_mapel'] ?? 'x'));
    // Distribusi merata walau ID guru berurutan
    $mixed = abs((int)crc32((string)$seed)) % 16;
    return $mixed;
}

/** CSS class warna penanda: wk-guru-c0 … wk-guru-c15 */
function wk_guru_color_class($cell) {
    return 'wk-guru-c' . (int)wk_guru_color_idx($cell);
}

/** Teks baris khusus poster mingguan */
function wk_special_text($kode, $side = 'left') {
    $kode = strtoupper((string)$kode);
    $map = [
        'IST' => 'Istirahat',
        'APEL' => 'Apel/ Pembiasaan Pagi',
        'PEMBIASAAN' => 'Apel/ Pembiasaan Pagi',
        'SALAM' => 'Salam Sapa Bersama Walas',
        'SALAM_SAPA' => 'Salam Sapa Bersama Walas',
        'WALAS' => 'Salam Sapa Bersama Walas',
        'SHOLAT_SUBUH' => 'Sholat Subuh',
        'SUBUH' => 'Sholat Subuh',
        'SHOLAT_DHUHUR' => 'Sholat Dhuhur',
        'DHUHUR' => 'Sholat Dhuhur',
        'SHOLAT_JUMAT' => "Solat Jum'at dan Istirahat Ke-2",
        "SHOLAT_JUM'AT" => "Solat Jum'at dan Istirahat Ke-2",
        'JUMAT' => "Solat Jum'at dan Istirahat Ke-2",
        'SHOLAT' => "Solat Jum'at dan Istirahat Ke-2",
        'PIKET' => 'Piket Kelas, Solat Asar dan Kepulangan',
        'PRAMUKA' => 'PRAMUKA',
        'EKSKUL' => 'EKSKUL WAJIB PENCAK SILAT',
        'BPIS' => 'BPIS',
        'IMLA' => 'IMLA',
        'PUSA' => 'Pusa Summah',
    ];
    return $map[$kode] ?? (ucwords(strtolower($kode)) ?: '—');
}

/** Label mapel untuk sel poster — tampilan per kelas memakai nama mapel */
function wk_mapel_display($nama_mapel, $kode = '') {
    $kode = strtoupper(trim((string)$kode));
    $nama = trim((string)$nama_mapel);
    if (in_array($kode, ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET','PRAMUKA','EKSKUL','BPIS','PUSA'], true)) {
        $sp = wk_special_text($kode);
        if ($kode === 'IMLA') return 'IMLA';
        if ($kode === 'PIKET') return 'Piket / Asar / Pulang';
        if ($kode === 'JUMAT' || $kode === 'SHOLAT') return "Solat Jum'at";
        if ($kode === 'PUSA') return 'Pusa Summah';
        return $sp;
    }
    if ($nama === '') return $kode !== '' ? $kode : '—';
    // Potong nama panjang agar muat di sel poster
    if (mb_strlen($nama) > 28) {
        $parts = preg_split('/\s+/', $nama);
        $out = '';
        foreach ($parts as $p) {
            if ($out === '') { $out = $p; continue; }
            if (mb_strlen($out . ' ' . $p) > 28) break;
            $out .= ' ' . $p;
        }
        return $out !== '' ? $out : mb_substr($nama, 0, 27) . '…';
    }
    return $nama;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
:root {
    --jd-primary: #6366f1;
    --jd-primary-light: #818cf8;
    --jd-primary-dark: #4f46e5;
    --jd-bg: #f0f4ff;
    --jd-card: #ffffff;
    --jd-text: #1e293b;
    --jd-muted: #64748b;
    --jd-border: #e0e7ff;
    --jd-glow: rgba(99,102,241,0.12);
}
body { background: var(--jd-bg) !important; min-height: 100vh; }

/* ═══════ HERO ═══════ */
.jd-hero {
    position: relative;
    background: linear-gradient(135deg, #4f46e5 0%, #6366f1 25%, #818cf8 50%, #a78bfa 75%, #c084fc 100%);
    border-radius: 0 0 2rem 2rem;
    padding: 2rem 1.5rem 3rem;
    margin: -0.5rem -15px 0;
    overflow: hidden;
}
.jd-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image:
        radial-gradient(circle at 20% 50%, rgba(255,255,255,0.08) 0%, transparent 50%),
        radial-gradient(circle at 80% 20%, rgba(255,255,255,0.06) 0%, transparent 40%),
        linear-gradient(rgba(255,255,255,0.03) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,0.03) 1px, transparent 1px);
    background-size: 100% 100%, 100% 100%, 50px 50px, 50px 50px;
    z-index: 1;
}
.jd-hero .orb { position: absolute; border-radius: 50%; filter: blur(60px); opacity: 0.4; }
.jd-hero .orb-1 { width: 250px; height: 250px; background: rgba(165,180,252,0.6); top: -80px; right: -50px; animation: jdFloat 10s ease-in-out infinite; }
.jd-hero .orb-2 { width: 180px; height: 180px; background: rgba(196,181,253,0.5); bottom: -60px; left: 5%; animation: jdFloat 12s ease-in-out infinite reverse; }
.jd-hero .orb-3 { width: 120px; height: 120px; background: rgba(221,214,254,0.4); top: 30%; left: 45%; animation: jdFloat 14s ease-in-out infinite 2s; }
.jd-hero .orb-4 { width: 80px; height: 80px; background: rgba(192,132,252,0.3); top: 10%; left: 20%; animation: jdFloat 8s ease-in-out infinite 1s; }
@keyframes jdFloat { 0%,100%{transform:translate(0,0) scale(1)} 33%{transform:translate(20px,-25px) scale(1.08)} 66%{transform:translate(-15px,20px) scale(0.92)} }

.jd-hero-content { position: relative; z-index: 5; max-width: 1200px; margin: 0 auto; }

.jd-hero-brand {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.2rem;
}
.jd-hero-logo {
    width: 52px;
    height: 52px;
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(20px);
    border: 1.5px solid rgba(255,255,255,0.25);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 8px 32px rgba(0,0,0,0.15);
    flex-shrink: 0;
    transition: transform 0.4s cubic-bezier(.4,0,.2,1);
}
.jd-hero-logo:hover { transform: scale(1.08) rotate(-3deg); }
.jd-hero-logo img { width: 38px; height: 38px; object-fit: contain; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1)); }

.jd-hero h1 {
    color: #fff;
    font-weight: 900;
    font-size: 1.5rem;
    margin: 0;
    letter-spacing: -0.5px;
    text-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
.jd-hero h1 i { display: inline-block; margin-right: 0.3rem; animation: jdPulse 3s ease-in-out infinite; }
@keyframes jdPulse { 0%,100%{transform:scale(1)} 50%{transform:scale(1.1)} }
.jd-hero-sub {
    color: rgba(255,255,255,0.75);
    font-size: 0.78rem;
    margin: 0.2rem 0 0;
    font-weight: 400;
}

.jd-hero-stats {
    display: flex;
    gap: 0.5rem;
    margin-top: 1.2rem;
    flex-wrap: wrap;
}
.jd-hero-stat {
    background: rgba(255,255,255,0.12);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,0.18);
    border-radius: 12px;
    padding: 0.6rem 1rem;
    min-width: 100px;
    transition: all 0.3s;
}
.jd-hero-stat:hover {
    background: rgba(255,255,255,0.2);
    transform: translateY(-2px);
}
.jd-hero-stat-num {
    font-size: 1.3rem;
    font-weight: 900;
    color: #fff;
    line-height: 1;
    text-shadow: 0 1px 4px rgba(0,0,0,0.1);
}
.jd-hero-stat-label {
    font-size: 0.58rem;
    color: rgba(255,255,255,0.6);
    text-transform: uppercase;
    letter-spacing: 0.8px;
    font-weight: 700;
    margin-top: 0.15rem;
}

.jd-hero-actions {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 1.2rem;
}
.jd-btn-primary {
    background: #fff;
    color: var(--jd-primary-dark);
    border: none;
    border-radius: 12px;
    padding: 0.55rem 1.3rem;
    font-weight: 800;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 8px 30px rgba(0,0,0,0.2);
    text-decoration: none;
    cursor: pointer;
}
.jd-btn-primary:hover {
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 12px 40px rgba(0,0,0,0.25);
    color: var(--jd-primary-dark);
}
.jd-btn-primary i { font-size: 1rem; transition: transform 0.3s; }
.jd-btn-primary:hover i { transform: rotate(90deg); }

.jd-btn-print {
    background: rgba(255,255,255,0.12);
    backdrop-filter: blur(10px);
    color: #fff;
    border: 1.5px solid rgba(255,255,255,0.25);
    border-radius: 12px;
    padding: 0.55rem 1.3rem;
    font-weight: 800;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    cursor: pointer;
}
.jd-btn-print:hover {
    background: #fff;
    color: var(--jd-primary-dark);
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 8px 30px rgba(0,0,0,0.2);
}
.jd-btn-print i { font-size: 1rem; transition: transform 0.3s; }
.jd-btn-print:hover i { transform: rotate(-15deg) scale(1.1); }

.jd-btn-danger {
    background: rgba(239, 68, 68, 0.2);
    backdrop-filter: blur(10px);
    color: #fff;
    border: 1.5px solid rgba(255, 255, 255, 0.35);
    border-radius: 12px;
    padding: 0.55rem 1.3rem;
    font-weight: 800;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    cursor: pointer;
}
.jd-btn-danger:hover {
    background: #ef4444;
    color: #fff;
    border-color: #ef4444;
    transform: translateY(-3px) scale(1.03);
    box-shadow: 0 8px 30px rgba(239, 68, 68, 0.45);
}
.jd-btn-danger i { font-size: 1rem; transition: transform 0.3s; }
.jd-btn-danger:hover i { transform: rotate(8deg) scale(1.1); }

.jd-view-toggle {
    display: flex;
    background: rgba(255,255,255,0.14);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(255,255,255,0.22);
    border-radius: 14px;
    padding: 4px;
    gap: 2px;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.12);
}
.jd-view-btn {
    background: transparent;
    color: rgba(255,255,255,0.7);
    border: none;
    border-radius: 11px;
    padding: 0.42rem 0.95rem;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.2px;
    cursor: pointer;
    transition: all 0.25s cubic-bezier(.4,0,.2,1);
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}
.jd-view-btn.active {
    background: #fff;
    color: var(--jd-primary-dark);
    box-shadow: 0 4px 14px rgba(0,0,0,0.12);
    transform: translateY(-1px);
}
.jd-view-btn:hover:not(.active) { background: rgba(255,255,255,0.18); color: #fff; }
.jd-view-btn i { font-size: 0.82rem; }

/* ═══════ FLOATING STATS ═══════ */
.jd-stats-float {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 0.6rem;
    max-width: 1200px;
    margin: -1.8rem auto 0.8rem;
    padding: 0 1.5rem;
    position: relative;
    z-index: 10;
}
.jd-stat-pill {
    background: var(--jd-card);
    border-radius: 14px;
    padding: 0.7rem 0.8rem;
    box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    border: 1px solid rgba(0,0,0,0.04);
    display: flex;
    align-items: center;
    gap: 0.6rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    text-decoration: none;
    position: relative;
    overflow: hidden;
}
.jd-stat-pill::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 3px;
    border-radius: 0 0 14px 14px;
    transform: scaleX(0);
    transition: transform 0.3s;
    transform-origin: left;
}
.jd-stat-pill:hover { transform: translateY(-3px); box-shadow: 0 8px 30px rgba(0,0,0,0.1); text-decoration: none; }
.jd-stat-pill:hover::after { transform: scaleX(1); }

.jd-stat-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
    flex-shrink: 0;
    transition: transform 0.3s;
}
.jd-stat-pill:hover .jd-stat-icon { transform: scale(1.12) rotate(-5deg); }
.jd-stat-num { font-size: 1.15rem; font-weight: 900; color: var(--jd-text); line-height: 1; }
.jd-stat-lbl { font-size: 0.55rem; color: var(--jd-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }

/* ═══════ FILTER ═══════ */
.jd-filter-wrap {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 1.5rem;
}
.jd-filter {
    background: var(--jd-card);
    border-radius: 14px;
    padding: 0.6rem 0.8rem;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
    border: 1px solid rgba(0,0,0,0.04);
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}
.jd-filter-label {
    font-size: 0.65rem;
    font-weight: 800;
    color: var(--jd-muted);
    text-transform: uppercase;
    letter-spacing: 1px;
    display: flex;
    align-items: center;
    gap: 0.3rem;
    white-space: nowrap;
}
.jd-filter-label i { color: var(--jd-primary); font-size: 0.7rem; }
.jd-filter .form-select {
    border: 1.5px solid var(--jd-border);
    border-radius: 10px;
    font-size: 0.72rem;
    padding: 0.45rem 2rem 0.45rem 0.75rem;
    background: #f8fafc;
    color: var(--jd-text);
    transition: all 0.25s;
    min-width: 160px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: inset 0 1px 0 rgba(15,23,42,0.02);
}
.jd-filter .form-select:hover { border-color: #c7d2fe; background: #fff; }
.jd-filter .form-select:focus {
    border-color: var(--jd-primary);
    box-shadow: 0 0 0 3px var(--jd-glow);
    background-color: #fff;
}
.jd-filter-reset {
    background: #fef2f2;
    color: #ef4444;
    border: 1.5px solid #fecaca;
    border-radius: 10px;
    padding: 0.35rem 0.7rem;
    font-size: 0.65rem;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    transition: all 0.25s;
    white-space: nowrap;
}
.jd-filter-reset:hover { background: #ef4444; color: #fff; border-color: #ef4444; text-decoration: none; }

/* ═══════ TABLE ═══════ */
.jd-table-wrap {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 1.5rem;
}
.jd-card {
    background: var(--jd-card);
    border-radius: 16px;
    box-shadow: 0 4px 24px rgba(15,23,42,0.05);
    border: 1px solid rgba(99,102,241,0.08);
    overflow: hidden;
    position: relative;
}
.jd-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, #6366f1, #818cf8, #a78bfa, #c084fc, #e879f9, #6366f1);
    background-size: 200% 100%;
    animation: jdGrad 5s linear infinite;
}
@keyframes jdGrad { 0%{background-position:0% 50%} 100%{background-position:200% 50%} }

.jd-card-head {
    padding: 0.8rem 1rem 0.7rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #f1f5f9;
}
.jd-card-head h5 {
    font-size: 0.8rem;
    font-weight: 800;
    color: var(--jd-text);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}
.jd-card-head h5 i { color: var(--jd-primary); }
.jd-badge {
    background: linear-gradient(135deg, var(--jd-primary), #818cf8);
    color: #fff;
    font-size: 0.55rem;
    padding: 3px 8px;
    border-radius: 10px;
    font-weight: 800;
    letter-spacing: 0.3px;
    box-shadow: 0 2px 8px rgba(99,102,241,0.35);
}

.jd-table { margin: 0; font-size: 0.73rem; }
.jd-table thead th {
    background: linear-gradient(180deg, #f8faff, #eef2ff);
    color: var(--jd-muted);
    font-weight: 800;
    font-size: 0.58rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    padding: 0.65rem 0.8rem;
    border-bottom: 2px solid var(--jd-border);
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 2;
}
.jd-table-wrap .table-responsive {
    max-height: min(68vh, 720px);
    overflow: auto;
    overscroll-behavior: contain;
    border-radius: 0 0 16px 16px;
}
.jd-table-wrap .table-responsive.is-scrolled {
    box-shadow: inset 0 8px 12px -10px rgba(15,23,42,0.18);
}
.jd-table tbody td {
    padding: 0.55rem 0.8rem;
    vertical-align: middle;
    border-bottom: 1px solid #f8fafc;
    color: var(--jd-text);
    transition: background 0.2s, box-shadow 0.2s;
}
.jd-table tbody tr {
    transition: background 0.25s cubic-bezier(.4,0,.2,1), transform 0.25s;
    position: relative;
}
.jd-table tbody tr.jd-data-row:hover {
    background: linear-gradient(90deg, rgba(99,102,241,0.06), rgba(129,140,248,0.03), transparent);
}
.jd-table tbody tr.jd-data-row:hover td {
    background: transparent;
}
.jd-table tbody tr.jd-data-row:hover td:first-child {
    box-shadow: inset 3px 0 0 0 var(--jd-primary);
}
.jd-table tbody tr:last-child td { border-bottom: none; }
/* Baris sistem (Solat Jum'at / IMLA / Piket / Istirahat / Apel) */
.jd-table tbody tr.jd-row-system td {
    background: linear-gradient(90deg, rgba(241,245,249,0.9), rgba(248,250,252,0.5));
}
.jd-table tbody tr.jd-row-system:hover td {
    background: linear-gradient(90deg, rgba(226,232,240,0.95), rgba(241,245,249,0.6));
}
.jd-table tbody tr.jd-row-system .jd-mapel-chip {
    box-shadow: 0 1px 0 rgba(15,23,42,0.06), inset 0 0 0 1px rgba(15,23,42,0.04);
}
/* Grup hari di tabel daftar */
tr.jd-day-group td {
    background: linear-gradient(90deg, #eef2ff 0%, #f8fafc 55%, #fff 100%) !important;
    padding: 0.35rem 0.8rem !important;
    border-bottom: 1px solid #e0e7ff;
    border-top: 1px solid #eef2ff;
}
tr.jd-day-group .jd-day-group-label {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.62rem;
    font-weight: 900;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    color: var(--jd-primary-dark);
}
tr.jd-day-group .jd-day-group-label i { font-size: 0.7rem; color: var(--jd-primary); }
tr.jd-day-group .jd-day-group-meta {
    margin-left: auto;
    font-size: 0.58rem;
    font-weight: 700;
    color: var(--jd-muted);
}
tr.jd-day-group td > div {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}
/* Toolbar cari + chip hari */
.jd-card-head-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.65rem 1rem;
    padding: 0.85rem 1rem 0.75rem;
    border-bottom: 1px solid #f1f5f9;
    background:
        radial-gradient(ellipse at top left, rgba(99,102,241,0.05), transparent 45%),
        linear-gradient(180deg, #fbfcff, #fff);
}
.jd-card-head-tools h5 { margin: 0; }
.jd-hari-mini {
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem;
    margin-top: 0.45rem;
}
.jd-hari-mini-item {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    padding: 0.14rem 0.48rem;
    border-radius: 999px;
    font-size: 0.55rem;
    font-weight: 800;
    letter-spacing: 0.3px;
    border: 1px solid transparent;
}
.jd-hari-mini-item b { font-weight: 900; }
.jd-hari-mini-item.Senin  { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
.jd-hari-mini-item.Selasa { background: #f0fdf4; color: #166534; border-color: #bbf7d0; }
.jd-hari-mini-item.Rabu   { background: #fffbeb; color: #92400e; border-color: #fde68a; }
.jd-hari-mini-item.Kamis  { background: #fdf2f8; color: #9d174d; border-color: #fbcfe8; }
.jd-hari-mini-item.Jumat  { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.jd-hari-mini-item.Sabtu  { background: #eef2ff; color: #3730a3; border-color: #c7d2fe; }
.jd-table-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
    min-width: min(100%, 420px);
    justify-content: flex-end;
}
.jd-search {
    position: relative;
    flex: 1 1 180px;
    min-width: 170px;
    max-width: 260px;
}
.jd-search i {
    position: absolute;
    left: 0.65rem;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 0.72rem;
    pointer-events: none;
}
.jd-search input {
    width: 100%;
    border: 1.5px solid var(--jd-border);
    border-radius: 10px;
    background: #f8fafc;
    color: var(--jd-text);
    font-size: 0.7rem;
    font-weight: 600;
    padding: 0.42rem 1.8rem 0.42rem 1.7rem;
    transition: all 0.2s;
    outline: none;
}
.jd-search input:focus {
    border-color: var(--jd-primary);
    background: #fff;
    box-shadow: 0 0 0 3px var(--jd-glow);
}
.jd-search kbd {
    position: absolute;
    right: 0.45rem;
    top: 50%;
    transform: translateY(-50%);
    font-family: inherit;
    font-size: 0.55rem;
    font-weight: 800;
    color: #94a3b8;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 4px;
    padding: 0.05rem 0.28rem;
    pointer-events: none;
}
.jd-day-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
}
.jd-chip {
    border: 1.5px solid #e2e8f0;
    background: #fff;
    color: #64748b;
    border-radius: 999px;
    padding: 0.28rem 0.62rem;
    font-size: 0.6rem;
    font-weight: 800;
    letter-spacing: 0.2px;
    cursor: pointer;
    transition: all 0.2s cubic-bezier(.4,0,.2,1);
    white-space: nowrap;
}
.jd-chip:hover {
    border-color: #c7d2fe;
    color: var(--jd-primary-dark);
    background: #eef2ff;
    transform: translateY(-1px);
}
.jd-chip.active {
    background: linear-gradient(135deg, var(--jd-primary), #4f46e5);
    border-color: transparent;
    color: #fff;
    box-shadow: 0 4px 12px rgba(79,70,229,0.28);
}
.jd-result-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.28rem 0.65rem;
    border-radius: 999px;
    background: #eef2ff;
    color: var(--jd-primary-dark);
    font-size: 0.6rem;
    font-weight: 800;
    border: 1px solid #e0e7ff;
    white-space: nowrap;
}
.jd-result-pill i { font-size: 0.62rem; }
tr.jd-no-match td {
    text-align: center;
    padding: 1.5rem 1rem !important;
    color: var(--jd-muted);
    font-size: 0.75rem;
    font-weight: 600;
}
tr.jd-no-match i { display: block; font-size: 1.6rem; color: #c7d2fe; margin-bottom: 0.4rem; }
/* Avatar guru mengikuti palet warna */
.jd-guru-avatar.wk-av-c0 { background: linear-gradient(135deg,#dbeafe,#93c5fd); color: #1e3a8a; }
.jd-guru-avatar.wk-av-c1 { background: linear-gradient(135deg,#ccfbf1,#5eead4); color: #115e59; }
.jd-guru-avatar.wk-av-c2 { background: linear-gradient(135deg,#fef3c7,#fcd34d); color: #92400e; }
.jd-guru-avatar.wk-av-c3 { background: linear-gradient(135deg,#ede9fe,#c4b5fd); color: #5b21b6; }
.jd-guru-avatar.wk-av-c4 { background: linear-gradient(135deg,#ffe4e6,#fda4af); color: #9f1239; }
.jd-guru-avatar.wk-av-c5 { background: linear-gradient(135deg,#e0f2fe,#7dd3fc); color: #075985; }
.jd-guru-avatar.wk-av-c6 { background: linear-gradient(135deg,#dcfce7,#86efac); color: #166534; }
.jd-guru-avatar.wk-av-c7 { background: linear-gradient(135deg,#ffedd5,#fdba74); color: #9a3412; }
.jd-guru-avatar.wk-av-c8 { background: linear-gradient(135deg,#e0e7ff,#a5b4fc); color: #4338ca; }
.jd-guru-avatar.wk-av-c9 { background: linear-gradient(135deg,#ccfbf1,#2dd4bf); color: #115e59; }
.jd-guru-avatar.wk-av-c10 { background: linear-gradient(135deg,#fef9c3,#fde047); color: #854d0e; }
.jd-guru-avatar.wk-av-c11 { background: linear-gradient(135deg,#fae8ff,#e879f9); color: #86198f; }
.jd-guru-avatar.wk-av-c12 { background: linear-gradient(135deg,#dbeafe,#60a5fa); color: #1e40af; }
.jd-guru-avatar.wk-av-c13 { background: linear-gradient(135deg,#fdf2f8,#f9a8d4); color: #9d174d; }
.jd-guru-avatar.wk-av-c14 { background: linear-gradient(135deg,#f1f5f9,#cbd5e1); color: #334155; }
.jd-guru-avatar.wk-av-c15 { background: linear-gradient(135deg,#fefce8,#fde047); color: #a16207; }
/* Ruang / empty chip */
.jd-ruang-cell {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    font-size: 0.65rem;
    font-weight: 600;
    color: #475569;
    background: #f8fafc;
    border: 1px dashed #e2e8f0;
    border-radius: 8px;
    padding: 0.2rem 0.48rem;
    max-width: 110px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.jd-ruang-cell.has-ruang {
    border-style: solid;
    border-color: #c7d2fe;
    background: linear-gradient(135deg, #eef2ff, #e0e7ff);
    color: #3730a3;
    font-weight: 700;
}
.jd-ruang-cell i { font-size: 0.55rem; opacity: 0.8; flex-shrink: 0; }
.jd-row-num {
    width: 26px;
    height: 26px;
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.6rem;
    font-weight: 900;
    color: var(--jd-primary);
}

/* Hari pill */
.jd-hari-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.25rem 0.65rem;
    border-radius: 10px;
    font-size: 0.65rem;
    font-weight: 800;
    white-space: nowrap;
    letter-spacing: 0.3px;
}
.jd-hari-pill.Senin  { background: linear-gradient(135deg,#dbeafe,#bfdbfe); color: #1e40af; border: 1px solid rgba(59,130,246,0.15); }
.jd-hari-pill.Selasa { background: linear-gradient(135deg,#dcfce7,#bbf7d0); color: #166534; border: 1px solid rgba(34,197,94,0.15); }
.jd-hari-pill.Rabu   { background: linear-gradient(135deg,#fef3c7,#fde68a); color: #92400e; border: 1px solid rgba(245,158,11,0.15); }
.jd-hari-pill.Kamis  { background: linear-gradient(135deg,#fce7f3,#fbcfe8); color: #9d174d; border: 1px solid rgba(236,72,153,0.15); }
.jd-hari-pill.Jumat  { background: linear-gradient(135deg,#d1fae5,#a7f3d0); color: #065f46; border: 1px solid rgba(16,185,129,0.15); }
.jd-hari-pill.Sabtu  { background: linear-gradient(135deg,#e0e7ff,#c7d2fe); color: #3730a3; border: 1px solid rgba(99,102,241,0.15); }

/* Jam */
.jd-jam {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.65rem;
    font-weight: 700;
    color: #059669;
    background: linear-gradient(135deg, #ecfdf5, #d1fae5);
    padding: 0.25rem 0.6rem;
    border-radius: 8px;
    white-space: nowrap;
    border: 1px solid rgba(16,185,129,0.12);
}
.jd-jam i { font-size: 0.6rem; }

/* Mapel chip */
.jd-mapel-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.6rem;
    border-radius: 8px;
    font-size: 0.65rem;
    font-weight: 700;
    white-space: nowrap;
    border: 1px solid rgba(0,0,0,0.05);
    transition: all 0.2s;
    box-shadow: 0 1px 2px rgba(15,23,42,0.06);
}
.jd-mapel-chip:hover { transform: scale(1.04); }
.jd-sys-tag {
    display: inline-block;
    margin-left: 0.15rem;
    padding: 0.05rem 0.32rem;
    border-radius: 999px;
    background: rgba(15,23,42,0.08);
    color: inherit;
    font-size: 0.48rem;
    font-weight: 900;
    letter-spacing: 0.6px;
    opacity: 0.85;
}
.jd-mapel-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
    box-shadow: 0 0 4px rgba(0,0,0,0.15);
}

/* Kelas */
.jd-kelas-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    color: var(--jd-primary-dark);
    padding: 0.2rem 0.55rem;
    border-radius: 8px;
    font-size: 0.65rem;
    font-weight: 800;
    border: 1px solid rgba(99,102,241,0.1);
}
.jd-kelas-pill i { font-size: 0.55rem; color: var(--jd-primary-light); }

/* Guru */
.jd-guru {
    display: flex;
    align-items: center;
    gap: 0.4rem;
}
.jd-guru-avatar {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.5rem;
    font-weight: 900;
    color: var(--jd-primary);
    flex-shrink: 0;
}
.jd-guru-name { font-size: 0.68rem; font-weight: 600; color: var(--jd-text); text-decoration: none !important; display: inline-flex; align-items: center; gap: 0.35rem; flex-wrap: wrap; }
.jd-jp-inline {
    font-size: 0.55rem !important;
    min-width: auto !important;
    padding: 0.08rem 0.35rem !important;
    vertical-align: middle;
}

/* Actions */
.jd-actions { display: flex; gap: 0.25rem; justify-content: center; }
.jd-act {
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    font-size: 0.7rem;
    transition: all 0.3s cubic-bezier(.4,0,.2,1);
    border: none;
    cursor: pointer;
    text-decoration: none;
}
.jd-act:hover { transform: translateY(-2px) scale(1.12); }
.jd-act.edit { background: #eef2ff; color: #6366f1; }
.jd-act.edit:hover { background: #6366f1; color: #fff; box-shadow: 0 4px 15px rgba(99,102,241,0.4); }
.jd-act.del { background: #fef2f2; color: #dc2626; }
.jd-act.del:hover { background: #dc2626; color: #fff; box-shadow: 0 4px 15px rgba(220,38,38,0.4); }

/* Empty state */
.jd-empty { padding: 3rem 1.5rem; text-align: center; }
.jd-empty-icon {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1rem;
    font-size: 2rem;
    color: var(--jd-primary);
    animation: jdBounce 2s ease-in-out infinite;
}
@keyframes jdBounce { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-8px)} }
.jd-empty h5 { font-weight: 900; font-size: 0.95rem; color: var(--jd-text); margin-bottom: 0.3rem; }
.jd-empty p { color: var(--jd-muted); font-size: 0.75rem; margin-bottom: 1rem; max-width: 320px; margin-left: auto; margin-right: auto; }

/* ═══════ WEEKLY VIEW — poster jadwal klasik ═══════ */
.jd-weekly-wrap .jd-card-head { display: none; }
.jd-weekly-wrap { max-width: 1600px; margin: 0 auto; padding: 0 0.35rem; }
.jd-weekly-wrap .table-responsive,
.jd-weekly-poster { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.jd-weekly-card-body {
    padding: 0.75rem 0.55rem 0.95rem;
    overflow-x: auto;
    background:
        radial-gradient(ellipse at top left, rgba(99,102,241,0.06), transparent 45%),
        radial-gradient(ellipse at bottom right, rgba(236,72,153,0.05), transparent 40%),
        linear-gradient(180deg, #f4f6fb 0%, #ffffff 72px);
    border-radius: 14px;
}
/* Identitas layar */
.jd-weekly-identity {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.45rem 0.75rem;
    margin: 0 auto 0.7rem;
    padding: 0.45rem 0.75rem;
    max-width: 920px;
    border-radius: 999px;
    background: linear-gradient(135deg, rgba(15,23,42,0.96), rgba(30,41,59,0.96), rgba(15,23,42,0.96));
    color: #fff;
    box-shadow: 0 8px 22px rgba(15,23,42,0.18), inset 0 1px 0 rgba(255,255,255,0.08);
    border: 1px solid rgba(255,255,255,0.08);
}
.jd-weekly-identity .wk-id-school {
    font-weight: 900;
    font-size: 0.78rem;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}
.jd-weekly-identity .wk-id-ta {
    padding: 0.14rem 0.7rem;
    border-radius: 999px;
    background: rgba(255,255,255,0.12);
    border: 1px solid rgba(255,255,255,0.16);
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.5px;
}
.jd-weekly-identity .wk-id-tag {
    font-size: 0.64rem;
    font-weight: 700;
    color: #c7d2fe;
    letter-spacing: 0.4px;
}
.jd-weekly-poster-title {
    text-align: center;
    margin: 0 auto 0.75rem;
    padding: 0.85rem 1rem 0.75rem;
    max-width: 780px;
    border: 2.5px solid #0f172a;
    border-radius: 10px;
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 55%, #eef2ff 100%);
    box-shadow:
        0 3px 0 #0f172a,
        0 8px 20px rgba(15, 23, 42, 0.08),
        inset 0 1px 0 rgba(255,255,255,0.9);
}
.jd-weekly-poster-title .wk-title-main {
    display: block;
    font-weight: 900;
    font-size: 1.15rem;
    letter-spacing: 1.4px;
    color: #0f172a;
    text-transform: uppercase;
    line-height: 1.25;
}
.jd-weekly-poster-title .wk-title-school {
    display: block;
    font-weight: 800;
    font-size: 0.82rem;
    letter-spacing: 1.8px;
    color: #1e3a5f;
    text-transform: uppercase;
    margin-top: 0.12rem;
}
.jd-weekly-poster-title .wk-title-ta {
    display: inline-block;
    margin-top: 0.45rem;
    padding: 0.2rem 0.85rem;
    border-radius: 999px;
    background: #0f172a;
    color: #fff;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.8px;
}
.jd-weekly-poster-title .wk-title-filter {
    display: block;
    margin-top: 0.4rem;
    font-size: 0.64rem;
    font-weight: 700;
    color: #64748b;
}
/* Satu tabel poster: JAM KE | Waktu | SENIN..KAMIS | Waktu | JUMAT */
.jd-weekly-poster {
    background: #fff;
    border: 2.5px solid #0f172a;
    border-radius: 12px;
    overflow-x: auto;
    overflow-y: hidden;
    box-shadow:
        0 0 0 4px rgba(15,23,42,0.04),
        0 10px 28px rgba(15,23,42,0.1),
        0 2px 0 rgba(15,23,42,0.06);
}
.jd-weekly-poster .jd-weekly-table {
    min-width: 0 !important;
    width: 100%;
    border: none;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
}
/* TTD kepala sekolah & staff kurikulum */
.jd-ttd-row {
    display: flex;
    justify-content: space-between;
    gap: 1.25rem;
    margin-top: 1.35rem;
    padding: 0.35rem 0.35rem 0;
    max-width: 100%;
    overflow: visible;
}
.jd-ttd-block {
    text-align: center;
    min-width: 170px;
    flex: 0 1 240px;
    padding: 0.55rem 0.65rem 0.7rem;
    border-radius: 10px;
    background: linear-gradient(180deg, rgba(248,250,252,0.9), rgba(255,255,255,0.4));
    border: 1px dashed #cbd5e1;
}
.jd-ttd-jabatan {
    font-size: 0.74rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.jd-ttd-nama {
    font-size: 0.78rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0.15rem 0 0;
    min-height: 1.15em;
    /* Nama pejabat digarisbawahi (dokumen resmi) */
    text-decoration: underline;
    text-decoration-thickness: 1.5px;
    text-underline-offset: 5px;
    text-decoration-color: #0f172a;
}
.jd-ttd-space {
    height: 3.4rem;
    border-bottom: 1.5px dotted #94a3b8;
    margin: 0.35rem auto 0.4rem;
    width: 72%;
}
.jd-ttd-nip {
    font-size: 0.64rem;
    color: #475569;
    margin: 0;
    text-decoration: none !important;
    min-height: 1em;
    font-weight: 700;
    letter-spacing: 0.2px;
}
/* Legend warna (layar saja) */
.jd-weekly-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem 0.75rem;
    justify-content: center;
    margin-top: 0.85rem;
    padding: 0.55rem 0.85rem;
    border-radius: 12px;
    background: linear-gradient(180deg, rgba(255,255,255,0.95), rgba(248,250,252,0.9));
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 8px rgba(15,23,42,0.04);
}
.jd-weekly-legend span {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.62rem;
    font-weight: 700;
    color: #475569;
    letter-spacing: 0.2px;
}
.jd-weekly-legend i {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    display: inline-block;
    border: 1px solid rgba(0,0,0,0.08);
}
.jd-weekly-legend .lg-mapel { background: #b91c1c; }
.jd-weekly-legend .lg-apel { background: linear-gradient(90deg,#fed7aa,#fb923c); }
.jd-weekly-legend .lg-salam { background: linear-gradient(90deg,#bfdbfe,#60a5fa); }
.jd-weekly-legend .lg-ist { background: linear-gradient(90deg,#fef08a,#fde047); }
.jd-weekly-legend .lg-sholat { background: linear-gradient(90deg,#d1fae5,#34d399); }
.jd-weekly-legend .lg-aktivitas { background: linear-gradient(90deg,#fef3c7,#fbbf24); }
.jd-weekly-legend .lg-piket { background: linear-gradient(90deg,#e2e8f0,#cbd5e1); }
.jd-weekly-legend .lg-imla { background: linear-gradient(90deg,#fef3c7,#f59e0b); }
.jd-weekly-table {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
    table-layout: fixed;
}
.jd-weekly-table th,
.jd-weekly-table td {
    border: 1px solid #1f2937;
    text-align: center;
    vertical-align: middle;
    padding: 0;
}
/* Header ala poster */
.jd-weekly-table thead th {
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    background: #e5e7eb;
    color: #0f172a;
    white-space: nowrap;
    padding: 0.22rem 0.08rem;
    border-color: #1f2937;
}
.jd-weekly-table thead tr.wk-day-row th {
    background: #0f172a !important;
    color: #fff !important;
    font-size: 0.72rem;
    letter-spacing: 1.2px;
    padding: 0.42rem 0.15rem;
    box-shadow: inset 0 -2px 0 rgba(255,255,255,0.06);
}
.jd-weekly-table thead tr.wk-day-row th.day-senin { background: linear-gradient(180deg,#1d4ed8,#1e40af) !important; }
.jd-weekly-table thead tr.wk-day-row th.day-selasa { background: linear-gradient(180deg,#0f766e,#115e59) !important; }
.jd-weekly-table thead tr.wk-day-row th.day-rabu { background: linear-gradient(180deg,#b45309,#92400e) !important; }
.jd-weekly-table thead tr.wk-day-row th.day-kamis { background: linear-gradient(180deg,#6d28d9,#5b21b6) !important; }
.jd-weekly-table thead tr.wk-day-row th.day-jumat { background: linear-gradient(180deg,#047857,#065f46) !important; }
.jd-weekly-table thead tr.wk-tingkat-row th {
    background: linear-gradient(180deg, #1e293b, #0f172a) !important;
    color: #fff !important;
    font-size: 0.78rem;
    padding: 0.22rem 0.08rem;
    letter-spacing: 0.4px;
    text-shadow: 0 1px 0 rgba(0,0,0,0.2);
}
.jd-weekly-table thead tr.wk-huruf-row th {
    font-size: 0.72rem;
    font-weight: 900;
    padding: 0.24rem 0.06rem;
    color: #fff;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.jd-weekly-table thead tr.wk-huruf-row th.wk-tingkat-7 { background: linear-gradient(180deg, #34d399, #059669) !important; color: #022c22 !important; }
.jd-weekly-table thead tr.wk-huruf-row th.wk-tingkat-8 { background: linear-gradient(180deg, #f472b6, #db2777) !important; color: #fff !important; }
.jd-weekly-table thead tr.wk-huruf-row th.wk-tingkat-9 { background: linear-gradient(180deg, #60a5fa, #2563eb) !important; color: #fff !important; }
.jd-weekly-table thead th.wk-side,
.jd-weekly-table tbody th.wk-no,
.jd-weekly-table tbody th.wk-waktu {
    background: #f8fafc;
    color: #0f172a;
    font-weight: 900;
    border-color: #1f2937;
}
.jd-weekly-table thead th.wk-side {
    font-size: 0.58rem;
    letter-spacing: 0.6px;
    padding: 0.28rem 0.12rem;
    color: #fff !important;
    background: linear-gradient(180deg, #0f172a, #1e293b) !important;
}
.jd-weekly-table tbody th.wk-no {
    width: 28px;
    min-width: 28px;
    font-size: 0.72rem;
    padding: 0.22rem 0.06rem;
    vertical-align: middle;
    color: #0f172a;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
}
.jd-weekly-table tbody th.wk-waktu {
    width: 62px;
    min-width: 56px;
    font-size: 0.52rem;
    font-weight: 900;
    line-height: 1.15;
    padding: 0.22rem 0.05rem;
    vertical-align: middle;
    color: #0f172a;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
}
.jd-weekly-table tbody th.wk-waktu small {
    display: block;
    font-size: 0.48rem;
    font-weight: 800;
    color: #334155;
    margin-top: 0.04rem;
}
.jd-weekly-table tbody tr:nth-child(even) td {
    background: #fafcff;
}
.jd-weekly-table tbody td {
    background: #fff;
    height: 36px;
    padding: 0;
}
/* Pemisah visual sisi Jumat */
.jd-weekly-table .waktu-jumat-edge {
    box-shadow: -3px 0 0 #0f172a !important;
}
.jd-weekly-table thead tr.wk-day-row th.jumat-edge {
    box-shadow: -3px 0 0 rgba(255,255,255,0.35), inset 1px 0 0 rgba(255,255,255,0.08) !important;
}
/* Sel merah ala poster */
.wk-cell {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 36px;
    margin: 1.5px;
    border-radius: 6px;
    padding: 0.1rem 0.04rem;
    font-size: 0.68rem;
    font-weight: 900;
    line-height: 1.1;
    letter-spacing: 0.3px;
    cursor: pointer;
    transition: transform 0.14s ease, filter 0.14s ease, box-shadow 0.14s ease;
    text-align: center;
    color: #fff;
    background: linear-gradient(180deg, #dc2626 0%, #b91c1c 55%, #991b1b 100%);
    border: 1px solid #7f1d1d;
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,0.18),
        inset 0 -2px 0 rgba(0,0,0,0.16),
        0 1px 2px rgba(127,29,29,0.2);
    word-break: break-word;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.wk-cell .wk-mapel-kode {
    display: block;
    font-size: 0.68rem;
    font-weight: 900;
    line-height: 1.1;
    letter-spacing: 0.4px;
    text-shadow: 0 1px 0 rgba(0,0,0,0.15);
}
/* Sel mapel — mode filter per kelas (lebar, tampilkan nama mapel + guru) */
.wk-cell.is-mapel {
    height: auto;
    min-height: 40px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1px;
    padding: 0.22rem 0.28rem;
    white-space: normal;
    word-break: break-word;
    line-height: 1.15;
}
.wk-cell.is-mapel .wk-mapel-nama {
    display: block;
    font-size: 0.66rem;
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: 0.1px;
    text-shadow: 0 1px 0 rgba(0,0,0,0.15);
    max-width: 100%;
}
.wk-cell.is-mapel .wk-mapel-guru {
    display: block;
    font-size: 0.52rem;
    font-weight: 700;
    line-height: 1.1;
    opacity: 0.92;
    letter-spacing: 0.2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
    border-top: 1px solid rgba(255,255,255,0.22);
    padding-top: 2px;
    margin-top: 1px;
}
.wk-cell.is-mapel .wk-mapel-nama:only-child {
    font-size: 0.72rem;
    font-weight: 900;
}
/* Warna khusus per guru (kode inisial) — penanda visual */
.wk-cell.wk-guru-c0 { background: linear-gradient(180deg,#3b82f6,#1d4ed8); border-color:#1e3a8a; }
.wk-cell.wk-guru-c1 { background: linear-gradient(180deg,#14b8a6,#0f766e); border-color:#115e59; }
.wk-cell.wk-guru-c2 { background: linear-gradient(180deg,#f59e0b,#d97706); border-color:#92400e; }
.wk-cell.wk-guru-c3 { background: linear-gradient(180deg,#8b5cf6,#7c3aed); border-color:#5b21b6; }
.wk-cell.wk-guru-c4 { background: linear-gradient(180deg,#fb7185,#e11d48); border-color:#9f1239; }
.wk-cell.wk-guru-c5 { background: linear-gradient(180deg,#38bdf8,#0284c7); border-color:#075985; }
.wk-cell.wk-guru-c6 { background: linear-gradient(180deg,#4ade80,#16a34a); border-color:#166534; }
.wk-cell.wk-guru-c7 { background: linear-gradient(180deg,#fb923c,#ea580c); border-color:#9a3412; }
.wk-cell.wk-guru-c8 { background: linear-gradient(180deg,#a5b4fc,#6366f1); border-color:#4338ca; }
.wk-cell.wk-guru-c9 { background: linear-gradient(180deg,#2dd4bf,#0d9488); border-color:#115e59; }
.wk-cell.wk-guru-c10 { background: linear-gradient(180deg,#facc15,#ca8a04); border-color:#854d0e; }
.wk-cell.wk-guru-c11 { background: linear-gradient(180deg,#d946ef,#c026d3); border-color:#86198f; }
.wk-cell.wk-guru-c12 { background: linear-gradient(180deg,#60a5fa,#2563eb); border-color:#1e40af; }
.wk-cell.wk-guru-c13 { background: linear-gradient(180deg,#f472b6,#db2777); border-color:#9d174d; }
.wk-cell.wk-guru-c14 { background: linear-gradient(180deg,#94a3b8,#475569); border-color:#1e293b; }
.wk-cell.wk-guru-c15 { background: linear-gradient(180deg,#fde047,#eab308); border-color:#a16207; }
.wk-cell.wk-guru-c10 .wk-mapel-kode,
.wk-cell.wk-guru-c15 .wk-mapel-kode { color: #422006; text-shadow: 0 1px 0 rgba(255,255,255,0.25); }
.wk-cell.wk-guru-c0 .wk-mapel-kode,
.wk-cell.wk-guru-c1 .wk-mapel-kode,
.wk-cell.wk-guru-c2 .wk-mapel-kode,
.wk-cell.wk-guru-c3 .wk-mapel-kode,
.wk-cell.wk-guru-c4 .wk-mapel-kode,
.wk-cell.wk-guru-c5 .wk-mapel-kode,
.wk-cell.wk-guru-c6 .wk-mapel-kode,
.wk-cell.wk-guru-c7 .wk-mapel-kode,
.wk-cell.wk-guru-c8 .wk-mapel-kode,
.wk-cell.wk-guru-c9 .wk-mapel-kode,
.wk-cell.wk-guru-c11 .wk-mapel-kode,
.wk-cell.wk-guru-c12 .wk-mapel-kode,
.wk-cell.wk-guru-c13 .wk-mapel-kode,
.wk-cell.wk-guru-c14 .wk-mapel-kode { color: #fff; }
/* Mode per kelas: chip inisial + strip warna guru */
.wk-cell.is-mapel .wk-mapel-guru {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    max-width: 100%;
    text-decoration: none !important;
}
.wk-cell.is-mapel .wk-mapel-guru::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 0 2px rgba(255,255,255,0.35);
    flex-shrink: 0;
}
.wk-cell.wk-guru-c0.is-mapel .wk-mapel-guru { color: #dbeafe; }
.wk-cell.wk-guru-c1.is-mapel .wk-mapel-guru { color: #ccfbf1; }
.wk-cell.wk-guru-c2.is-mapel .wk-mapel-guru { color: #fef3c7; }
.wk-cell.wk-guru-c3.is-mapel .wk-mapel-guru { color: #ede9fe; }
.wk-cell.wk-guru-c4.is-mapel .wk-mapel-guru { color: #ffe4e6; }
.wk-cell.wk-guru-c5.is-mapel .wk-mapel-guru { color: #e0f2fe; }
.wk-cell.wk-guru-c6.is-mapel .wk-mapel-guru { color: #dcfce7; }
.wk-cell.wk-guru-c7.is-mapel .wk-mapel-guru { color: #ffedd5; }
.wk-cell.wk-guru-c8.is-mapel .wk-mapel-guru { color: #e0e7ff; }
.wk-cell.wk-guru-c9.is-mapel .wk-mapel-guru { color: #ccfbf1; }
.wk-cell.wk-guru-c10.is-mapel .wk-mapel-guru { color: #713f12; }
.wk-cell.wk-guru-c11.is-mapel .wk-mapel-guru { color: #fae8ff; }
.wk-cell.wk-guru-c12.is-mapel .wk-mapel-guru { color: #dbeafe; }
.wk-cell.wk-guru-c13.is-mapel .wk-mapel-guru { color: #fce7f3; }
.wk-cell.wk-guru-c14.is-mapel .wk-mapel-guru { color: #f1f5f9; }
.wk-cell.wk-guru-c15.is-mapel .wk-mapel-guru { color: #713f12; }
.wk-cell.is-mapel .wk-mapel-nama { color: #fff; text-decoration: none !important; }
/* Legenda kode guru — minimalis: chip warna + kode + jam */
.wk-guru-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.28rem 0.4rem;
    margin: 0.45rem 0 0.15rem;
    padding: 0.35rem 0.5rem;
    border-radius: 8px;
    background: rgba(255,255,255,0.85);
    border: 1px solid rgba(148,163,184,0.4);
}
.wk-guru-legend .wk-gl-title {
    width: 100%;
    font-size: 0.55rem;
    font-weight: 800;
    color: #475569;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    margin-bottom: 0;
}
.wk-guru-legend .wk-gl-item {
    display: inline-flex;
    align-items: center;
    gap: 0.22rem;
    font-size: 0.55rem;
    font-weight: 800;
    color: #1e293b;
    padding: 0.08rem 0.32rem 0.08rem 0.18rem;
    border-radius: 999px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    line-height: 1.1;
}
.wk-guru-legend .wk-gl-item em,
.wk-guru-legend .wk-gl-nama {
    display: none; /* nama guru disembunyikan — hanya kode */
}
.wk-guru-legend .wk-gl-jp {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.35rem;
    padding: 0.05rem 0.28rem;
    border-radius: 999px;
    background: #0f172a;
    color: #fff;
    font-size: 0.48rem;
    font-weight: 900;
    letter-spacing: 0.2px;
    line-height: 1.2;
}
.wk-guru-legend .wk-gl-dot {
    width: 9px;
    height: 9px;
    border-radius: 3px;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.25), 0 0 0 1px rgba(15,23,42,0.08);
    flex-shrink: 0;
}

/* Rekap jumlah jam mengajar per guru */
.jd-teach-recap {
    margin: 0.55rem 0 0.25rem;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: linear-gradient(180deg, #f8fafc, #fff);
    overflow: hidden;
}

/* Toggle tampilan (tabel / mingguan) — selalu terlihat di alur konten */
.jd-view-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    max-width: 1200px;
    margin: 0.65rem auto 0.35rem;
    padding: 0.45rem 1.25rem;
    border-radius: 14px;
    transition: background 0.25s, box-shadow 0.25s, backdrop-filter 0.25s;
}
.jd-view-bar.is-stuck {
    position: sticky;
    top: 0;
    z-index: 40;
    background: rgba(240, 244, 255, 0.88);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.08);
    border: 1px solid rgba(99, 102, 241, 0.1);
}
.jd-view-bar-label {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.7rem;
    font-weight: 800;
    color: var(--jd-muted);
    letter-spacing: 0.2px;
}
.jd-view-bar .jd-view-toggle {
    background: #fff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
}
.jd-view-bar .jd-view-btn {
    color: #64748b;
}
.jd-view-bar .jd-view-btn.active {
    background: linear-gradient(135deg, var(--jd-primary), #4f46e5);
    color: #fff;
    box-shadow: 0 4px 12px rgba(79, 70, 229, 0.28);
}
.jd-view-bar .jd-view-btn:hover:not(.active) {
    background: #f1f5f9;
    color: #0f172a;
}
/* Filter bar sticky */
.jd-filter-wrap.is-stuck {
    position: sticky;
    top: 0;
    z-index: 45;
    padding-top: 0.35rem;
    padding-bottom: 0.35rem;
}
.jd-filter-wrap.is-stuck .jd-filter {
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.1);
    border-color: rgba(99, 102, 241, 0.18);
    background: rgba(255, 255, 255, 0.96);
    backdrop-filter: blur(10px);
}

/* Pastikan isi view terlihat setelah animasi / pergantian tampilan */
#viewTable.jd-view-shown,
#viewWeekly.jd-view-shown {
    opacity: 1 !important;
    transform: none !important;
}
#viewTable.jd-view-shown .jd-table-anim,
#viewTable.jd-view-shown .jd-table tbody tr {
    opacity: 1 !important;
    animation: none !important;
    transform: none !important;
}

@media (prefers-reduced-motion: reduce) {
    .jd-anim,
    .jd-table-anim,
    .jd-table tbody tr {
        opacity: 1 !important;
        animation: none !important;
        transform: none !important;
    }
}

@media (max-width: 576px) {
    .jd-view-bar { padding: 0 0.75rem; }
    .jd-view-bar .jd-view-toggle { width: 100%; justify-content: center; }
}
.jd-teach-recap-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.35rem;
    padding: 0.45rem 0.7rem;
    background: linear-gradient(90deg, #0f172a, #1e293b);
    color: #fff;
}
.jd-teach-recap-head h6 {
    margin: 0;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.3px;
    display: flex;
    align-items: center;
    gap: 0.35rem;
}
.jd-teach-recap-head .jd-tr-sum {
    font-size: 0.62rem;
    font-weight: 700;
    opacity: 0.92;
    background: rgba(255,255,255,0.12);
    border: 1px solid rgba(255,255,255,0.2);
    border-radius: 999px;
    padding: 0.15rem 0.55rem;
}
.jd-teach-recap-body {
    max-height: 280px;
    overflow: auto;
    padding: 0.35rem 0.45rem 0.45rem;
}
.jd-tr-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.68rem;
}
.jd-tr-table thead th {
    position: sticky;
    top: 0;
    z-index: 1;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.58rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 0.35rem 0.45rem;
    border-bottom: 1.5px solid #cbd5e1;
    text-align: left;
    white-space: nowrap;
}
.jd-tr-table tbody td {
    padding: 0.3rem 0.45rem;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.jd-tr-table tbody tr:hover td { background: #f8fafc; }
.jd-tr-no {
    width: 28px;
    color: #94a3b8;
    font-weight: 700;
    font-size: 0.6rem;
}
.jd-tr-guru {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
}
.jd-tr-dot {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    flex-shrink: 0;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.25), 0 0 0 1px rgba(15,23,42,0.08);
}
.jd-tr-dot.c0 { background: linear-gradient(180deg,#3b82f6,#1d4ed8); }
.jd-tr-dot.c1 { background: linear-gradient(180deg,#14b8a6,#0f766e); }
.jd-tr-dot.c2 { background: linear-gradient(180deg,#f59e0b,#d97706); }
.jd-tr-dot.c3 { background: linear-gradient(180deg,#8b5cf6,#7c3aed); }
.jd-tr-dot.c4 { background: linear-gradient(180deg,#fb7185,#e11d48); }
.jd-tr-dot.c5 { background: linear-gradient(180deg,#38bdf8,#0284c7); }
.jd-tr-dot.c6 { background: linear-gradient(180deg,#4ade80,#16a34a); }
.jd-tr-dot.c7 { background: linear-gradient(180deg,#fb923c,#ea580c); }
.jd-tr-dot.c8 { background: linear-gradient(180deg,#a5b4fc,#6366f1); }
.jd-tr-dot.c9 { background: linear-gradient(180deg,#2dd4bf,#0d9488); }
.jd-tr-dot.c10 { background: linear-gradient(180deg,#facc15,#ca8a04); }
.jd-tr-dot.c11 { background: linear-gradient(180deg,#d946ef,#c026d3); }
.jd-tr-dot.c12 { background: linear-gradient(180deg,#60a5fa,#2563eb); }
.jd-tr-dot.c13 { background: linear-gradient(180deg,#f472b6,#db2777); }
.jd-tr-dot.c14 { background: linear-gradient(180deg,#94a3b8,#475569); }
.jd-tr-dot.c15 { background: linear-gradient(180deg,#fde047,#eab308); }
.jd-tr-nama {
    font-weight: 700;
    color: #0f172a;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.jd-tr-kode {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.7rem;
    padding: 0.1rem 0.35rem;
    border-radius: 999px;
    background: #eef2ff;
    color: #3730a3;
    font-size: 0.58rem;
    font-weight: 900;
    letter-spacing: 0.3px;
}
.jd-tr-jp {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.2rem;
    padding: 0.12rem 0.45rem;
    border-radius: 999px;
    background: linear-gradient(135deg, #0f766e, #14b8a6);
    color: #fff;
    font-size: 0.68rem;
    font-weight: 900;
    letter-spacing: 0.2px;
}
.jd-tr-jm {
    color: #475569;
    font-weight: 700;
    font-size: 0.65rem;
    white-space: nowrap;
}
.jd-tr-meta {
    color: #64748b;
    font-size: 0.58rem;
    line-height: 1.25;
    max-width: 280px;
}
.jd-tr-empty {
    text-align: center;
    padding: 0.85rem 0.5rem !important;
    color: #94a3b8;
    font-weight: 600;
}
.jd-teach-recap-print { display: none; }
.wk-guru-legend .wk-gl-item.c0 .wk-gl-dot { background: linear-gradient(180deg,#3b82f6,#1d4ed8); }
.wk-guru-legend .wk-gl-item.c1 .wk-gl-dot { background: linear-gradient(180deg,#14b8a6,#0f766e); }
.wk-guru-legend .wk-gl-item.c2 .wk-gl-dot { background: linear-gradient(180deg,#f59e0b,#d97706); }
.wk-guru-legend .wk-gl-item.c3 .wk-gl-dot { background: linear-gradient(180deg,#8b5cf6,#7c3aed); }
.wk-guru-legend .wk-gl-item.c4 .wk-gl-dot { background: linear-gradient(180deg,#fb7185,#e11d48); }
.wk-guru-legend .wk-gl-item.c5 .wk-gl-dot { background: linear-gradient(180deg,#38bdf8,#0284c7); }
.wk-guru-legend .wk-gl-item.c6 .wk-gl-dot { background: linear-gradient(180deg,#4ade80,#16a34a); }
.wk-guru-legend .wk-gl-item.c7 .wk-gl-dot { background: linear-gradient(180deg,#fb923c,#ea580c); }
.wk-guru-legend .wk-gl-item.c8 .wk-gl-dot { background: linear-gradient(180deg,#a5b4fc,#6366f1); }
.wk-guru-legend .wk-gl-item.c9 .wk-gl-dot { background: linear-gradient(180deg,#2dd4bf,#0d9488); }
.wk-guru-legend .wk-gl-item.c10 .wk-gl-dot { background: linear-gradient(180deg,#facc15,#ca8a04); }
.wk-guru-legend .wk-gl-item.c11 .wk-gl-dot { background: linear-gradient(180deg,#d946ef,#c026d3); }
.wk-guru-legend .wk-gl-item.c12 .wk-gl-dot { background: linear-gradient(180deg,#60a5fa,#2563eb); }
.wk-guru-legend .wk-gl-item.c13 .wk-gl-dot { background: linear-gradient(180deg,#f472b6,#db2777); }
.wk-guru-legend .wk-gl-item.c14 .wk-gl-dot { background: linear-gradient(180deg,#94a3b8,#475569); }
.wk-guru-legend .wk-gl-item.c15 .wk-gl-dot { background: linear-gradient(180deg,#fde047,#eab308); }
.wk-cell:hover {
    filter: brightness(1.1);
    transform: translateY(-1px) scale(1.02);
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,0.18),
        0 4px 10px rgba(15, 23, 42, 0.28);
    z-index: 1;
    position: relative;
}
/* Header huruf kelas saat filter 1 kelas: nama kelas penuh */
.jd-weekly-table thead tr.wk-huruf-row th.wk-col-full {
    font-size: 0.78rem;
    font-weight: 900;
    letter-spacing: 0.2px;
    padding: 0.35rem 0.2rem;
    white-space: normal;
}
.wk-cell:active { transform: translateY(0) scale(0.98); }
.wk-cell.is-bentrok {
    box-shadow:
        inset 0 0 0 2px #facc15,
        0 0 0 1px rgba(250,204,21,0.65),
        0 2px 6px rgba(0,0,0,0.15);
}
.wk-empty-cell {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #cbd5e1;
    font-weight: 700;
    font-size: 0.55rem;
    min-height: 36px;
    height: 36px;
    margin: 1.5px;
    border-radius: 6px;
    background:
        repeating-linear-gradient(
            -45deg,
            transparent,
            transparent 4px,
            rgba(226,232,240,0.35) 4px,
            rgba(226,232,240,0.35) 5px
        ),
        #fff;
    border: 1px dashed rgba(203,213,225,0.7);
}
/* Sel kosong → klik untuk tambah mapel di slot itu */
td > button.wk-empty-add {
    display: flex;
    align-items: center;
    justify-content: center;
    width: calc(100% - 3px);
    min-height: 36px;
    height: 36px;
    margin: 1.5px;
    border-radius: 6px;
    border: 1px dashed #c7d2fe;
    background: linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%);
    color: #6366f1;
    font-weight: 800;
    cursor: pointer;
    transition: transform 0.14s ease, border-color 0.14s ease, box-shadow 0.14s ease, background 0.14s ease;
}
td > button.wk-empty-add .wk-add-plus {
    font-size: 1.05rem;
    line-height: 1;
    opacity: 0.55;
    transition: opacity 0.14s ease, transform 0.14s ease;
}
td > button.wk-empty-add .wk-add-hint {
    display: none;
    font-size: 0.52rem;
    font-weight: 800;
    letter-spacing: 0.3px;
    text-transform: uppercase;
    color: #4338ca;
}
td > button.wk-empty-add:hover {
    border-color: #6366f1;
    background: linear-gradient(180deg, #eef2ff 0%, #c7d2fe 100%);
    color: #3730a3;
    transform: translateY(-1px) scale(1.02);
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.25);
}
td > button.wk-empty-add:hover .wk-add-plus {
    opacity: 1;
    transform: scale(1.08);
}
td > button.wk-empty-add:active {
    transform: translateY(0) scale(0.98);
}
/* Mode per kelas: tampilkan label "Tambah" */
td > button.wk-empty-add.is-mapel-add {
    height: auto;
    min-height: 40px;
    flex-direction: column;
    gap: 2px;
}
td > button.wk-empty-add.is-mapel-add .wk-add-hint {
    display: block;
}
/* Baris khusus: kuning/emas seperti poster */
.jd-weekly-table tbody tr.wk-special td,
.jd-weekly-table tbody tr.wk-special th {
    background: linear-gradient(90deg, #fde68a, #fbbf24, #fde68a) !important;
    color: #78350f !important;
    font-weight: 900 !important;
    font-size: 0.64rem !important;
    letter-spacing: 0.7px !important;
    text-transform: none !important;
    padding: 0.4rem 0.4rem !important;
    height: auto !important;
    min-height: 30px !important;
    border-color: #d97706 !important;
    text-shadow: 0 1px 0 rgba(255,255,255,0.25);
}
.jd-weekly-table tbody tr.wk-special.apel td,
.jd-weekly-table tbody tr.wk-special.apel th {
    background: linear-gradient(90deg, #fed7aa, #fb923c, #fed7aa) !important;
    color: #7c2d12 !important;
    border-color: #ea580c !important;
}
.jd-weekly-table tbody tr.wk-special.prayer td,
.jd-weekly-table tbody tr.wk-special.prayer th {
    background: linear-gradient(90deg, #d1fae5, #34d399, #d1fae5) !important;
    color: #064e3b !important;
    border-color: #059669 !important;
    text-shadow: 0 1px 0 rgba(255,255,255,0.35);
}
.jd-weekly-table tbody tr.wk-special.ist td,
.jd-weekly-table tbody tr.wk-special.ist th {
    background: linear-gradient(90deg, #fef08a, #fde047, #fef08a) !important;
    color: #713f12 !important;
    border-color: #eab308 !important;
}
.jd-weekly-table tbody tr.wk-special.piket td,
.jd-weekly-table tbody tr.wk-special.piket th {
    background: linear-gradient(90deg, #e2e8f0, #cbd5e1, #e2e8f0) !important;
    color: #0f172a !important;
    border-color: #94a3b8 !important;
}
.jd-weekly-table tbody tr.wk-special.aktivitas td,
.jd-weekly-table tbody tr.wk-special.aktivitas th {
    background: linear-gradient(90deg, #fef3c7, #fbbf24, #fef3c7) !important;
    color: #78350f !important;
    border-color: #f59e0b !important;
}
.jd-weekly-table tbody tr.wk-special.salam td,
.jd-weekly-table tbody tr.wk-special.salam th {
    background: linear-gradient(90deg, #dbeafe, #60a5fa, #dbeafe) !important;
    color: #1e3a5f !important;
    border-color: #3b82f6 !important;
}
.jd-weekly-table tbody tr.wk-special:hover td,
.jd-weekly-table tbody tr.wk-special:hover th { filter: brightness(0.98); }
/* Baris spesial per-sisi (Senin–Kamis vs Jumat) */
.wk-special-half {
    background: linear-gradient(90deg, #fde68a, #fbbf24, #fde68a) !important;
    color: #78350f !important;
    font-weight: 900 !important;
    font-size: 0.68rem !important;
    letter-spacing: 0.6px !important;
    text-align: center !important;
    vertical-align: middle !important;
    padding: 0.42rem 0.35rem !important;
    border-color: #d97706 !important;
    text-shadow: 0 1px 0 rgba(255,255,255,0.25);
}
.wk-special-half.apel {
    background: linear-gradient(90deg, #fed7aa, #fb923c, #fed7aa) !important;
    color: #7c2d12 !important;
    border-color: #ea580c !important;
}
.wk-special-half.salam {
    background: linear-gradient(90deg, #bfdbfe, #60a5fa, #bfdbfe) !important;
    color: #1e3a5f !important;
    border-color: #3b82f6 !important;
}
.wk-special-half.ist {
    background: linear-gradient(90deg, #fef08a, #fde047, #fef08a) !important;
    color: #713f12 !important;
    border-color: #eab308 !important;
}
.wk-special-half.aktivitas {
    background: linear-gradient(90deg, #fef3c7, #fbbf24, #fef3c7) !important;
    color: #78350f !important;
    border-color: #f59e0b !important;
}
.wk-special-half.prayer {
    background: linear-gradient(90deg, #d1fae5, #34d399, #d1fae5) !important;
    color: #064e3b !important;
    border-color: #059669 !important;
    text-shadow: 0 1px 0 rgba(255,255,255,0.35);
}
.wk-special-half.piket {
    background: linear-gradient(90deg, #e2e8f0, #cbd5e1, #e2e8f0) !important;
    color: #0f172a !important;
    border-color: #94a3b8 !important;
}
.wk-special-half.prayer,
.wk-special-half.apel,
.wk-special-half.ist,
.wk-special-half.aktivitas,
.wk-special-half.salam,
.wk-special-half.piket {
    font-size: 0.7rem !important;
    letter-spacing: 0.55px !important;
    text-transform: none !important;
    min-height: 36px;
    display: table-cell !important;
    vertical-align: middle !important;
    line-height: 1.25;
}
.wk-special-piket .wk-special-half,
.wk-special-pair .wk-special-half {
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.4), inset 0 -1px 0 rgba(0,0,0,0.04);
}
/* Garis pemisah Jumat lebih tegas */
.jd-weekly-table .waktu-jumat-edge {
    box-shadow: -3px 0 0 #0f172a !important;
}
.wk-info-banner {
    margin: 0 0 0.65rem;
    padding: 0.5rem 0.85rem;
    background: linear-gradient(90deg, #fffbeb, #fef3c7);
    border: 1px dashed #f59e0b;
    border-radius: 10px;
    color: #92400e;
    font-size: 0.72rem;
    font-weight: 600;
}
/* ═══════ MODAL ═══════ */
.jd-modal .modal-content {
    border: none;
    border-radius: 16px;
    box-shadow: 0 25px 60px rgba(0,0,0,0.15);
    overflow: hidden;
}
.jd-modal .modal-header {
    background: linear-gradient(135deg, #4f46e5, #6366f1, #818cf8);
    color: #fff;
    border: none;
    padding: 1rem 1.2rem;
}
.jd-modal .modal-header .modal-title { font-size: 0.85rem; }
.jd-modal .modal-header .btn-close { filter: brightness(0) invert(1); opacity: 0.8; }
.jd-modal .modal-header .btn-close:hover { opacity: 1; }
.jd-modal .modal-body { padding: 1.2rem; }
.jd-modal .modal-footer { border-top: 1px solid #f1f5f9; padding: 0.8rem 1.2rem; }

.jd-modal .form-label {
    font-size: 0.7rem;
    font-weight: 800;
    color: var(--jd-text);
    margin-bottom: 0.3rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.jd-modal .form-control,
.jd-modal .form-select {
    border: 1.5px solid var(--jd-border);
    border-radius: 10px;
    font-size: 0.75rem;
    padding: 0.5rem 0.7rem;
    transition: all 0.25s;
}
.jd-modal .form-control:focus,
.jd-modal .form-select:focus {
    border-color: var(--jd-primary);
    box-shadow: 0 0 0 3px var(--jd-glow);
}

.jd-modal .form-section {
    background: #f8faff;
    border: 1px solid #eef2ff;
    border-radius: 12px;
    padding: 0.8rem;
    margin-bottom: 0.8rem;
}
.jd-modal .form-section-title {
    font-size: 0.65rem;
    font-weight: 800;
    color: var(--jd-primary);
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-bottom: 0.6rem;
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.jd-btn-save {
    background: linear-gradient(135deg, #4f46e5, #6366f1);
    color: #fff;
    border: none;
    border-radius: 10px;
    padding: 0.5rem 1.5rem;
    font-weight: 800;
    font-size: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    transition: all 0.3s;
    box-shadow: 0 4px 15px rgba(99,102,241,0.3);
}
.jd-btn-save:hover {
    box-shadow: 0 6px 25px rgba(99,102,241,0.45);
    transform: translateY(-1px);
    color: #fff;
}
.jd-btn-save:disabled { opacity: 0.6; transform: none; }

/* Conflict */
.jd-conflict {
    background: linear-gradient(135deg, #fef2f2, #fee2e2);
    border: 1.5px solid #fecaca;
    border-radius: 12px;
    padding: 0.7rem 0.9rem;
    margin-top: 0.8rem;
    display: none;
}
.jd-conflict.show {
    display: block;
    animation: jdShake 0.5s cubic-bezier(.36,.07,.19,.97);
}
@keyframes jdShake { 10%,90%{transform:translateX(-1px)} 20%,80%{transform:translateX(2px)} 30%,50%,70%{transform:translateX(-3px)} 40%,60%{transform:translateX(3px)} }
.jd-conflict-title {
    font-size: 0.73rem;
    font-weight: 900;
    color: #dc2626;
    display: flex;
    align-items: center;
    gap: 0.35rem;
}
.jd-conflict-title i { font-size: 0.85rem; }
.jd-conflict-msg { font-size: 0.65rem; color: #991b1b; margin-top: 0.3rem; line-height: 1.5; }
.jd-conflict-msg div { padding: 0.15rem 0; }

/* Guru conflict banner + row badge */
.jd-guru-conflict-banner {
    max-width: 1200px;
    margin: 0.6rem auto 0;
    padding: 0 1.5rem;
}
.jd-guru-conflict-banner .jd-conflict { display: block; margin-top: 0; }
.jd-row-bentrok > td { background: #fef2f2 !important; }
.jd-badge-bentrok {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    background: #fee2e2;
    color: #b91c1c;
    border: 1px solid #fecaca;
    border-radius: 999px;
    font-size: 0.58rem;
    font-weight: 800;
    padding: 0.12rem 0.45rem;
    margin-left: 0.35rem;
    white-space: nowrap;
}

/* ═══════ FOOTER ═══════ */
.jd-footer {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0.35rem 1.5rem 1.5rem;
    text-align: center;
}
.jd-footer-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    background: linear-gradient(135deg, #ffffff, #f8fafc);
    border: 1px solid rgba(99,102,241,0.12);
    border-radius: 999px;
    padding: 0.45rem 1rem;
    font-size: 0.64rem;
    color: var(--jd-muted);
    box-shadow: 0 4px 16px rgba(99,102,241,0.06);
}
.jd-footer-pill strong { color: var(--jd-primary); font-weight: 900; }
.jd-footer-pill .jd-ok { color: #059669; display: inline-flex; align-items: center; gap: 0.2rem; font-weight: 700; }
.jd-footer-pill .jd-warn { color: #dc2626; display: inline-flex; align-items: center; gap: 0.2rem; font-weight: 800; }

/* ═══════ ANIMATIONS ═══════ */
.jd-anim { opacity: 0; transform: translateY(15px); animation: jdUp 0.5s cubic-bezier(.4,0,.2,1) forwards; }
.jd-anim:nth-child(1){animation-delay:.05s}
.jd-anim:nth-child(2){animation-delay:.1s}
.jd-anim:nth-child(3){animation-delay:.15s}
.jd-anim:nth-child(4){animation-delay:.2s}
.jd-anim:nth-child(5){animation-delay:.25s}
.jd-anim:nth-child(6){animation-delay:.3s}
.jd-anim:nth-child(7){animation-delay:.35s}
.jd-anim:nth-child(8){animation-delay:.4s}
.jd-anim:nth-child(9){animation-delay:.45s}
.jd-anim:nth-child(10){animation-delay:.5s}
.jd-anim:nth-child(11){animation-delay:.55s}
.jd-table-anim { opacity: 0; transform: translateY(15px); animation: jdUp 0.5s cubic-bezier(.4,0,.2,1) 0.3s forwards; }
@keyframes jdUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }

.jd-table tbody tr {
    opacity: 0;
    animation: jdRowIn 0.4s ease forwards;
}
.jd-table tbody tr:nth-child(1){animation-delay:.35s}
.jd-table tbody tr:nth-child(2){animation-delay:.4s}
.jd-table tbody tr:nth-child(3){animation-delay:.45s}
.jd-table tbody tr:nth-child(4){animation-delay:.5s}
.jd-table tbody tr:nth-child(5){animation-delay:.55s}
.jd-table tbody tr:nth-child(6){animation-delay:.6s}
.jd-table tbody tr:nth-child(7){animation-delay:.65s}
.jd-table tbody tr:nth-child(8){animation-delay:.7s}
.jd-table tbody tr:nth-child(9){animation-delay:.75s}
.jd-table tbody tr:nth-child(10){animation-delay:.8s}
.jd-table tbody tr:nth-child(n+11){animation-delay:.85s}
@keyframes jdRowIn { from{opacity:0;transform:translateX(-12px)} to{opacity:1;transform:translateX(0)} }

/* ═══════ RESPONSIVE ═══════ */
@media (max-width: 768px) {
    .jd-hero { padding: 1.5rem 1rem 2.5rem; border-radius: 0 0 1.5rem 1.5rem; }
    .jd-hero h1 { font-size: 1.2rem; }
    .jd-hero-brand { gap: 0.7rem; margin-bottom: 0.8rem; }
    .jd-hero-logo { width: 42px; height: 42px; border-radius: 12px; }
    .jd-hero-logo img { width: 30px; height: 30px; }
    .jd-hero-stats { gap: 0.4rem; }
    .jd-hero-stat { padding: 0.5rem 0.7rem; min-width: 80px; }
    .jd-hero-stat-num { font-size: 1rem; }
    .jd-stats-float { grid-template-columns: repeat(3, 1fr); margin-top: -1.2rem; padding: 0 1rem; gap: 0.4rem; }
    .jd-stat-pill { padding: 0.5rem 0.6rem; gap: 0.4rem; }
    .jd-stat-icon { width: 30px; height: 30px; font-size: 0.75rem; }
    .jd-stat-num { font-size: 0.95rem; }
    .jd-filter { flex-direction: column; align-items: stretch; }
    .jd-filter .form-select { min-width: 100%; }
    .jd-table-wrap, .jd-filter-wrap, .jd-weekly-wrap { padding: 0 0.75rem; }
    .jd-weekly-table { min-width: 1100px; }
    .jd-weekly-poster-title { max-width: 100%; }
}
@media (max-width: 480px) {
    .jd-stats-float { grid-template-columns: repeat(2, 1fr); }
    .jd-hero-actions { flex-direction: column; align-items: stretch; }
    .jd-view-toggle { justify-content: center; }
    .jd-btn-primary { justify-content: center; }
}

/* Print — semua data weekly/table; penanda guru diminimalis */
@media print {
    .jd-hero, .jd-stats-float, .jd-filter-wrap, .jd-actions, .jd-footer, .jd-view-toggle,
    .jd-view-bar, .jd-view-bar-label,
    .jd-btn-print, .jd-btn-danger, .jd-guru-conflict-banner,
    .navbar, .sidebar, .toast-container, .modal,
    .jd-weekly-poster-title, .jd-weekly-wrap .jd-card-head,
    .jd-weekly-legend,
    .jd-table-tools, .jd-hari-mini, .jd-search, .jd-day-chips,
    .jd-result-pill, .jd-card-head-tools,
    #printHeader, .wk-info-banner { display: none !important; }
    .jd-table-wrap .table-responsive { max-height: none !important; overflow: visible !important; }
    .jd-table thead th { position: static !important; }
    tr.jd-no-match { display: none !important; }

    html, body { background: #fff !important; }
    body { padding: 0 !important; margin: 0 !important; }
    .container-fluid, main, .jd-weekly-wrap, .jd-table-wrap { padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
    .jd-card { box-shadow: none !important; border: none !important; border-radius: 0 !important; margin: 0 !important; background: #fff !important; }
    .jd-card::before { display: none !important; }
    .jd-weekly-card-body { background: #fff !important; padding: 0 !important; overflow: visible !important; }
    .jd-table tbody tr { opacity: 1 !important; animation: none !important; }

    .jd-weekly-table thead th,
    .jd-weekly-table tbody td,
    .jd-weekly-table tbody th,
    .wk-cell, .wk-special-half, .wk-empty-cell, td > button.wk-empty-add {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* Tabel daftar (mode tabel) */
    .jd-table { font-size: 0.62rem !important; }
    .jd-table thead { display: table-header-group !important; }
    .jd-table tbody tr { page-break-inside: avoid !important; }
    .jd-table .jd-mapel-chip { font-size: 0.58rem !important; padding: 0.15rem 0.35rem !important; box-shadow: none !important; }
    .jd-table .jd-guru-avatar { width: 22px !important; height: 22px !important; font-size: 0.55rem !important; }

    /* Rekap: default sembunyi; hanya mode tabel (lembar 2) */
    .jd-teach-recap, #rekapJamMengajar { display: none !important; }

    /* ═══════ MINGGUAN — format sesuai kertas F4 8.5×13in landscape (13in × 8.5in) ═══════
       Area cetak ≈ 12.5in × 8.0in setelah margin 5mm.
       Layout: kop ringkas → tabel poster → TTD. 1 lembar, terbaca. */
    body.jd-print-weekly .jd-teach-recap,
    body.jd-print-weekly #rekapJamMengajar,
    body.jd-print-weekly .wk-info-banner,
    body.jd-print-weekly .jd-weekly-legend,
    body.jd-print-weekly .wk-guru-legend,
    body.jd-print-weekly .jd-weekly-poster-title,
    body.jd-print-weekly .jd-weekly-wrap .jd-card-head {
        display: none !important;
    }

    body.jd-print-weekly .jd-weekly-wrap,
    body.jd-print-weekly .jd-card,
    body.jd-print-weekly .jd-weekly-card-body {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
        page-break-inside: auto !important;
        break-inside: auto !important;
    }

    /* Kop print: sederhana seperti sebelumnya */
    body.jd-print-weekly .jd-weekly-identity {
        display: flex !important;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 0.15rem !important;
        margin: 0 0 0.35rem !important;
        padding: 0.25rem 0.4rem !important;
        max-width: 100% !important;
        background: none !important;
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
    }
    body.jd-print-weekly .jd-weekly-identity .wk-id-school {
        font-size: 0.95rem !important;
        font-weight: 900 !important;
        color: #0f172a !important;
        letter-spacing: 0.8px !important;
        text-transform: uppercase !important;
        margin: 0 !important;
    }
    body.jd-print-weekly .jd-weekly-identity .wk-id-ta,
    body.jd-print-weekly .jd-weekly-identity .wk-id-tag {
        font-size: 0.72rem !important;
        color: #334155 !important;
        background: none !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
        letter-spacing: 0.2px !important;
    }

    /* Poster tabel: full lebar kertas F4 landscape */
    body.jd-print-weekly .jd-weekly-poster {
        width: 100% !important;
        max-width: none !important;
        border: 1.5px solid #0f172a !important;
        border-radius: 2px !important;
        box-shadow: none !important;
        overflow: visible !important;
        page-break-inside: auto !important;
        break-inside: auto !important;
    }
    body.jd-print-weekly .jd-weekly-table {
        width: 100% !important;
        min-width: 0 !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
    }
    body.jd-print-weekly .jd-weekly-table tr { page-break-inside: auto !important; }

    /* Header tabel: legible di kertas */
    body.jd-print-weekly .jd-weekly-table thead th {
        font-size: 0.62rem !important;
        padding: 0.2rem 0.08rem !important;
        letter-spacing: 0.4px !important;
        border: 1px solid #0f172a !important;
    }
    body.jd-print-weekly .jd-weekly-table thead tr.wk-day-row th {
        font-size: 0.78rem !important;
        padding: 0.32rem 0.08rem !important;
        letter-spacing: 1px !important;
    }
    body.jd-print-weekly .jd-weekly-table thead tr.wk-tingkat-row th {
        font-size: 0.62rem !important;
        padding: 0.14rem 0.06rem !important;
    }
    body.jd-print-weekly .jd-weekly-table thead tr.wk-huruf-row th,
    body.jd-print-weekly .jd-weekly-table thead tr.wk-huruf-row th.wk-col-full {
        font-size: 0.55rem !important;
        padding: 0.08rem 0.04rem !important;
    }
    body.jd-print-weekly .jd-weekly-table tbody th.wk-waktu {
        width: 48px !important;
        min-width: 42px !important;
        font-size: 0.58rem !important;
        padding: 0.06rem 0.04rem !important;
    }
    body.jd-print-weekly .jd-weekly-table tbody th.wk-no {
        width: 18px !important;
        min-width: 16px !important;
        font-size: 0.58rem !important;
        padding: 0.06rem 0.04rem !important;
    }

    /* Sel mapel / kosong — tinggi nyaman, muat di tinggi kertas */
    body.jd-print-weekly .jd-weekly-table tbody td {
        height: 26px !important;
        min-height: 26px !important;
        max-height: 26px !important;
        padding: 0.05rem 0.06rem !important;
        overflow: hidden !important;
        border: 1px solid #94a3b8 !important;
    }
    body.jd-print-weekly .wk-cell,
    body.jd-print-weekly .wk-empty-cell,
    body.jd-print-weekly td > button.wk-empty-add {
        width: 100% !important;
        height: 24px !important;
        min-height: 24px !important;
        max-height: 24px !important;
        margin: 0 !important;
        padding: 0.08rem 0.12rem !important;
        font-size: 0.62rem !important;
        line-height: 1.15 !important;
        border-radius: 2px !important;
        overflow: hidden !important;
        display: flex !important;
        align-items: center;
        justify-content: center;
        box-shadow: none !important;
    }
    body.jd-print-weekly td > button.wk-empty-add {
        border: 1px dashed #cbd5e1 !important;
        background: #fff !important;
        color: transparent !important;
    }
    body.jd-print-weekly td > button.wk-empty-add .wk-add-plus,
    body.jd-print-weekly td > button.wk-empty-add .wk-add-hint { display: none !important; }
    body.jd-print-weekly .wk-cell .wk-mapel-kode { font-size: 0.68rem !important; font-weight: 800 !important; letter-spacing: 0 !important; color: #0f172a !important; text-shadow: none !important; }
    body.jd-print-weekly .wk-cell.is-mapel { min-height: 24px !important; height: auto !important; padding: 0.06rem 0.1rem !important; }
    body.jd-print-weekly .wk-cell.is-mapel .wk-mapel-nama {
        font-size: 0.58rem !important;
        color: #0f172a !important;
        text-shadow: none !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        display: block !important;
        width: 100% !important;
    }
    body.jd-print-weekly .wk-cell.is-mapel .wk-mapel-guru { display: none !important; }

    /* Strip warna guru tipis di kiri sel */
    body.jd-print-weekly .wk-cell.wk-guru-c0 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #1d4ed8 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c1 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #0f766e !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c2 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #d97706 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c3 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #7c3aed !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c4 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #e11d48 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c5 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #0284c7 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c6 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #16a34a !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c7 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #ea580c !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c8 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #6366f1 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c9 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #0d9488 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c10 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #ca8a04 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c11 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #c026d3 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c12 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #2563eb !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c13 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #db2777 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c14 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #475569 !important; }
    body.jd-print-weekly .wk-cell.wk-guru-c15 { background: #fff !important; border: 1px solid #cbd5e1 !important; box-shadow: inset 3px 0 0 0 #eab308 !important; }

    /* Baris special — override min-height layar, tinggi selaras sel mapel */
    body.jd-print-weekly .wk-special-half,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special td,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special th,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special-pair td,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special-pair th,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special-piket td,
    body.jd-print-weekly .jd-weekly-table tbody tr.wk-special-piket th {
        font-size: 0.62rem !important;
        font-weight: 800 !important;
        letter-spacing: 0.2px !important;
        padding: 0.1rem 0.15rem !important;
        height: 26px !important;
        min-height: 26px !important;
        max-height: 26px !important;
        line-height: 1.15 !important;
        overflow: hidden !important;
        border: 1px solid #94a3b8 !important;
    }

    /* TTD — muat di sisa bawah kertas */
    body.jd-print-weekly .jd-ttd-row {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        margin-top: 0.45rem !important;
        padding: 0 !important;
        gap: 1rem !important;
        width: 100% !important;
    }
    body.jd-print-weekly .jd-ttd-block {
        min-width: 0 !important;
        flex: 0 1 42% !important;
        border: none !important;
        background: none !important;
        padding: 0 !important;
        text-align: center !important;
    }
    body.jd-print-weekly .jd-ttd-space { height: 36px !important; border-bottom: 1px dotted #64748b !important; }
    body.jd-print-weekly .jd-ttd-jabatan,
    body.jd-print-weekly .jd-ttd-nama,
    body.jd-print-weekly .jd-ttd-nip { font-size: 0.68rem !important; color: #0f172a !important; margin: 0 !important; }
    body.jd-print-weekly .jd-ttd-nama {
        text-decoration: underline !important;
        text-decoration-thickness: 1px !important;
        text-underline-offset: 2px !important;
        text-decoration-color: #0f172a !important;
        font-weight: 700 !important;
    }

    /* Skala tipis hanya jika jumlah baris banyak (≤ ~0.92), jaga keterbacaan */
    body.jd-print-weekly { zoom: 0.92; }

    /* ═══ PRINT TABEL: rekap = lembar ke-2 ═══ */
    body.jd-print-table .jd-teach-recap,
    body.jd-print-table #rekapJamMengajar {
        display: block !important;
        max-height: none !important;
        margin: 0 !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 4px !important;
        page-break-before: always !important;
        break-before: page !important;
        page-break-inside: avoid;
    }
    .jd-teach-recap-body { max-height: none !important; overflow: visible !important; padding: 0.2rem 0.3rem 0.3rem !important; }
    .jd-teach-recap-head {
        background: #0f172a !important;
        color: #fff !important;
        padding: 0.25rem 0.45rem !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .jd-teach-recap-head h6 { font-size: 0.62rem !important; }
    .jd-teach-recap-head .jd-tr-sum { font-size: 0.55rem !important; }
    .jd-tr-table { font-size: 0.55rem !important; }
    .jd-tr-table thead th { font-size: 0.48rem !important; padding: 0.15rem 0.25rem !important; }
    .jd-tr-table tbody td { padding: 0.12rem 0.25rem !important; }
    .jd-tr-jp { font-size: 0.55rem !important; min-width: 1.6rem !important; padding: 0.05rem 0.25rem !important; }
    .jd-tr-jm { font-size: 0.52rem !important; }
    .jd-tr-meta { font-size: 0.48rem !important; max-width: none !important; }
    .jd-tr-nama { font-size: 0.55rem !important; }
    .jd-jp-inline { display: none !important; }

    @page { size: 13in 8.5in; margin: 5mm; }
}
.jd-print-header, .jd-print-head { display: none; }
</style>

<!-- Kertas cetak: F4 / Folio 8.5 × 13 in — landscape (lebar 13in × tinggi 8.5in) -->
<style id="jd-page-size">
@page { size: 13in 8.5in; margin: 5mm; }
</style>
<style id="jd-weekly-zoom-style"></style>

<!-- ═══════ HERO ═══════ -->
<div class="jd-hero">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="orb orb-4"></div>
    <div class="jd-hero-content">
        <div class="jd-hero-brand">
            <div class="jd-hero-logo">
                <img src="<?= base_url('/LOGO.png') ?>" alt="Logo">
            </div>
            <div>
                <h1><i class="bi bi-calendar-week"></i> Jadwal Pelajaran</h1>
                <p class="jd-hero-sub">Kelola jadwal per kelas & guru — deteksi bentrok otomatis</p>
            </div>
        </div>

        <div class="jd-hero-stats">
            <?php if ($ta_aktif): ?>
            <div class="jd-hero-stat">
                <div class="jd-hero-stat-num"><?= e($ta_aktif['nama']) ?></div>
                <div class="jd-hero-stat-label"><?= e($ta_aktif['semester']) ?></div>
            </div>
            <?php endif; ?>
            <div class="jd-hero-stat">
                <div class="jd-hero-stat-num"><?= $total ?></div>
                <div class="jd-hero-stat-label">Jadwal</div>
            </div>
            <div class="jd-hero-stat">
                <div class="jd-hero-stat-num"><?= count($rombel_list) ?></div>
                <div class="jd-hero-stat-label">Kelas</div>
            </div>
            <div class="jd-hero-stat">
                <div class="jd-hero-stat-num"><?= count($guru_list) ?></div>
                <div class="jd-hero-stat-label">Guru</div>
            </div>
            <div class="jd-hero-stat">
                <div class="jd-hero-stat-num"><?= $total_jp_all ?></div>
                <div class="jd-hero-stat-label">Total JP</div>
            </div>
        </div>

        <div class="jd-hero-actions">
            <button class="jd-btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambah" onclick="resetForm()">
                <i class="bi bi-plus-circle-fill"></i> Tambah Jadwal
            </button>
            <button class="jd-btn-print" onclick="printJadwal()" title="Cetak Jadwal Pelajaran">
                <i class="bi bi-printer-fill"></i> Print Jadwal
            </button>
            <?php if ($is_admin): ?>
            <button class="jd-btn-danger" onclick="hapusSemuaJadwal()" title="Hapus semua jadwal (admin)">
                <i class="bi bi-trash3-fill"></i> Hapus Semua
            </button>
            <?php endif; ?>
            <div class="jd-view-toggle">
                <button class="jd-view-btn <?= $filter_kelas ? '' : 'active' ?>" onclick="switchView('table')" id="btnTable"><i class="bi bi-list-ul"></i> Tabel</button>
                <button class="jd-view-btn <?= $filter_kelas ? 'active' : '' ?>" onclick="switchView('weekly')" id="btnWeekly"><i class="bi bi-calendar3"></i> Mingguan</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════ FLOATING STATS ═══════ -->
<div class="jd-stats-float">
    <?php
    $hariIcons = ['Senin'=>'bi-1-circle-fill','Selasa'=>'bi-2-circle-fill','Rabu'=>'bi-3-circle-fill','Kamis'=>'bi-4-circle-fill','Jumat'=>'bi-5-circle-fill','Sabtu'=>'bi-6-circle-fill'];
    $hariStyles = [
        'Senin' => ['icon_bg'=>'linear-gradient(135deg,#dbeafe,#93c5fd)','icon_color'=>'#1e40af','border'=>'#3b82f6'],
        'Selasa'=> ['icon_bg'=>'linear-gradient(135deg,#dcfce7,#86efac)','icon_color'=>'#166534','border'=>'#22c55e'],
        'Rabu'  => ['icon_bg'=>'linear-gradient(135deg,#fef3c7,#fcd34d)','icon_color'=>'#92400e','border'=>'#f59e0b'],
        'Kamis' => ['icon_bg'=>'linear-gradient(135deg,#fce7f3,#f9a8d4)','icon_color'=>'#9d174d','border'=>'#ec4899'],
        'Jumat' => ['icon_bg'=>'linear-gradient(135deg,#d1fae5,#6ee7b7)','icon_color'=>'#065f46','border'=>'#10b981'],
        'Sabtu' => ['icon_bg'=>'linear-gradient(135deg,#e0e7ff,#a5b4fc)','icon_color'=>'#3730a3','border'=>'#6366f1'],
    ];
    foreach ($hariIcons as $h => $icon):
        $cnt = $hari_count[$h] ?? 0;
        $hs = $hariStyles[$h];
    ?>
    <div class="jd-stat-pill jd-anim" style="--stat-border:<?= $hs['border'] ?>;">
        <div class="jd-stat-icon" style="background:<?= $hs['icon_bg'] ?>; color:<?= $hs['icon_color'] ?>;"><i class="bi <?= $icon ?>"></i></div>
        <div>
            <div class="jd-stat-num"><?= $cnt ?></div>
            <div class="jd-stat-lbl"><?= $h ?></div>
        </div>
        <style>.jd-stat-pill[style*="<?= $hs['border'] ?>"]::after{background:<?= $hs['border'] ?>;}</style>
    </div>
    <?php endforeach; ?>
</div>

<!-- ═══════ REKAP JAM MENGAJAR PER GURU ═══════ -->
<div class="jd-teach-recap jd-anim" id="rekapJamMengajar">
    <div class="jd-teach-recap-head">
        <h6><i class="bi bi-journal-bookmark-fill"></i> Rekap Jumlah Jam Mengajar per Guru</h6>
        <span class="jd-tr-sum">
            <?= $guru_count_teaching ?> guru · <?= $total_jp_all ?> JP
            <?php if ($total_menit_all > 0): ?>
                · <?= floor($total_menit_all / 60) ?>j <?= ($total_menit_all % 60) ?>m
            <?php endif; ?>
            <?php if ($filter_kelas || $filter_guru): ?>
                · filter aktif
            <?php endif; ?>
        </span>
    </div>
    <div class="jd-teach-recap-body">
        <table class="jd-tr-table">
            <thead>
                <tr>
                    <th class="jd-tr-no">No</th>
                    <th>Guru</th>
                    <th>Kode</th>
                    <th class="text-center">JP</th>
                    <th>Total Jam</th>
                    <th>Mapel / Kelas</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$guru_teaching_hours): ?>
                <tr><td colspan="6" class="jd-tr-empty">Belum ada jadwal mengajar (kegiatan sistem dikecualikan).</td></tr>
                <?php else: $tr_no = 1; foreach ($guru_teaching_hours as $th):
                    $th_color_n = wk_guru_color_idx(['guru_id' => $th['guru_id'], 'nama_guru' => $th['nama'], 'kode_mapel' => '']);
                    $th_mapel_names = array_keys(array_filter($th['mapel']));
                    $th_kelas_names = array_keys(array_filter($th['kelas']));
                    $jm = sprintf('%d:%02d', (int)floor($th['menit'] / 60), (int)($th['menit'] % 60));
                ?>
                <tr>
                    <td class="jd-tr-no"><?= $tr_no++ ?></td>
                    <td>
                        <div class="jd-tr-guru">
                            <span class="jd-tr-dot c<?= (int)$th_color_n ?>"></span>
                            <span class="jd-tr-nama" title="<?= e($th['nama']) ?>"><?= e($th['nama']) ?></span>
                        </div>
                    </td>
                    <td><span class="jd-tr-kode"><?= e($th['inisial']) ?></span></td>
                    <td class="text-center"><span class="jd-tr-jp"><?= (int)$th['jp'] ?></span></td>
                    <td><span class="jd-tr-jm"><?= e($jm) ?> (<?= (int)$th['menit'] ?> mnt)</span></td>
                    <td>
                        <div class="jd-tr-meta">
                            <?= e(implode(', ', $th_mapel_names)) ?>
                            <?php if ($th_kelas_names): ?>
                                <br>▸ <?= e(implode(', ', $th_kelas_names)) ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ═══════ FILTER ═══════ -->
<div class="jd-filter-wrap jd-anim">
    <div class="jd-filter">
        <span class="jd-filter-label"><i class="bi bi-funnel-fill"></i> Filter</span>
        <form method="GET" class="d-flex gap-2 flex-wrap align-items-center flex-grow-1">
            <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">🏫 Semua Kelas</option>
                <?php foreach ($rombel_list as $r): ?>
                    <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="guru" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">👨‍🏫 Semua Guru</option>
                <?php foreach ($guru_list as $g): ?>
                    <option value="<?= $g['id'] ?>" <?= $filter_guru == $g['id'] ? 'selected' : '' ?>><?= e($g['nama_lengkap']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($filter_kelas || $filter_guru): ?>
                <a href="<?= base_url('/pages/jadwal/index.php') ?>" class="jd-filter-reset"><i class="bi bi-x-lg"></i> Reset Filter</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ═══════ BENTROK GURU ═══════ -->
<?php if (!empty($visible_conflicts)): ?>
<div class="jd-guru-conflict-banner">
    <div class="jd-conflict show">
        <div class="jd-conflict-title"><i class="bi bi-person-exclamation-fill"></i> Bentrok Guru — nama guru tidak boleh dijadwalkan di 2 kelas sekaligus</div>
        <div class="jd-conflict-msg">
            <?php foreach ($visible_conflicts as $vc): ?>
                <div>
                    ⚠️ <strong><?= e($vc['guru']) ?></strong> — <?= e($vc['hari']) ?> <?= e($vc['jam']) ?>
                    → di <?= e(implode(', ', $vc['kelas'])) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══════ PRINT HEADER (dinonaktifkan — kop dihapus agar 1 lembar) ═══════ -->
<div class="jd-print-header" id="printHeader" style="display:none !important;">
    <h2>JADWAL PELAJARAN</h2>
    <p>
        <?php if ($ta_aktif): ?>
            <?= e($ta_aktif['nama'] . ' — Semester ' . $ta_aktif['semester']) ?>
        <?php endif; ?>
        <?php if ($filter_kelas): ?>
            <?php
            $filter_kelas_nama = '';
            foreach ($rombel_list as $r) {
                if ($r['id'] == $filter_kelas) { $filter_kelas_nama = $r['nama_kelas']; break; }
            }
            ?>
            · Kelas <?= e($filter_kelas_nama) ?>
        <?php endif; ?>
        <?php if ($filter_guru): ?>
            · Guru: <?= e($guru_list[array_search($filter_guru, array_column($guru_list, 'id'))]['nama_lengkap'] ?? '') ?>
        <?php endif; ?>
    </p>
</div>

<!-- ═══════ VIEW SWITCH (konten) ═══════ -->
<div class="jd-view-bar" id="viewBar">
    <span class="jd-view-bar-label"><i class="bi bi-layout-text-window-reverse"></i> Tampilan</span>
    <div class="jd-view-toggle">
        <button type="button" class="jd-view-btn <?= $filter_kelas ? '' : 'active' ?>"
                data-jd-view="table" onclick="switchView('table')" id="btnTable2"><i class="bi bi-list-ul"></i> Tabel</button>
        <button type="button" class="jd-view-btn <?= $filter_kelas ? 'active' : '' ?>"
                data-jd-view="weekly" onclick="switchView('weekly')" id="btnWeekly2"><i class="bi bi-calendar3"></i> Mingguan</button>
    </div>
</div>

<!-- ═══════ TABLE VIEW ═══════ -->
<div id="viewTable">
<div class="jd-table-wrap jd-table-anim">
    <div class="jd-card">
        <div class="jd-card-head jd-card-head-tools">
            <div>
                <h5><i class="bi bi-list-ul"></i> Daftar Jadwal <span class="jd-badge"><?= $total ?></span></h5>
                <div class="jd-hari-mini">
                    <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'] as $h):
                        $hc = (int)($hari_count[$h] ?? 0);
                        if ($hc <= 0) continue;
                    ?>
                        <span class="jd-hari-mini-item <?= e($h) ?>"><?= e($h) ?> <b><?= $hc ?></b></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="jd-table-tools">
                <div class="jd-search">
                    <i class="bi bi-search"></i>
                    <input type="search" id="jdTableSearch" placeholder="Cari mapel / guru / kelas…" autocomplete="off" aria-label="Cari jadwal">
                    <kbd>/</kbd>
                </div>
                <div class="jd-day-chips" id="jdDayChips">
                    <button type="button" class="jd-chip active" data-day="">Semua</button>
                    <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'] as $h):
                        $hc = (int)($hari_count[$h] ?? 0);
                        $short = ['Senin'=>'Sen','Selasa'=>'Sel','Rabu'=>'Rab','Kamis'=>'Kam','Jumat'=>'Jum','Sabtu'=>'Sab'][$h] ?? $h;
                    ?>
                        <button type="button" class="jd-chip" data-day="<?= e($h) ?>" <?= $hc <= 0 ? 'disabled title="Tidak ada jadwal"' : '' ?>><?= e($short) ?></button>
                    <?php endforeach; ?>
                </div>
                <span class="jd-result-pill" id="jdResultPill"><i class="bi bi-funnel-fill"></i> <span id="jdResultCount"><?= $total ?></span> jadwal</span>
            </div>
        </div>
        <div class="table-responsive" id="jdTableScroll">
            <table class="table jd-table" id="jdTable">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Hari</th>
                        <th>Jam Pelajaran</th>
                        <th>Mata Pelajaran</th>
                        <th>Kelas</th>
                        <th>Guru</th>
                        <th>Ruang</th>
                        <th class="text-center" style="width:80px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="jdTableBody">
                    <?php
                    $no = 1;
                    $last_hari = null;
                    $day_icons = [
                        'Senin' => 'bi-1-circle-fill',
                        'Selasa' => 'bi-2-circle-fill',
                        'Rabu' => 'bi-3-circle-fill',
                        'Kamis' => 'bi-4-circle-fill',
                        'Jumat' => 'bi-5-circle-fill',
                        'Sabtu' => 'bi-6-circle-fill',
                    ];
                    foreach ($jadwals as $j):
                        $mp = getMapelPalette($j['kode_mapel']);
                        $initials = array_map(function($w){ return $w[0]; }, explode(' ', $j['nama_guru']));
                        $avatar_text = implode('', array_slice($initials, 0, 2));
                        $is_bentrok = isset($guru_conflict_map[$j['id']]);
                        $bentrok_lain = '';
                        if ($is_bentrok) {
                            $c = $guru_conflict_map[$j['id']];
                            $other = (intval($c['id_a']) === intval($j['id'])) ? $c['kelas_b'] : $c['kelas_a'];
                            $other_mapel = (intval($c['id_a']) === intval($j['id'])) ? $c['mapel_b'] : $c['mapel_a'];
                            $bentrok_lain = $other . ' · ' . $other_mapel;
                        }
                        $kode_mapel_u = strtoupper((string)($j['kode_mapel'] ?? ''));
                        $is_system_row = in_array($kode_mapel_u, ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET','PUSA'], true)
                            || strpos((string)($j['nama_guru'] ?? ''), 'Solat Jum') === 0
                            || (string)($j['nama_guru'] ?? '') === 'IMLA'
                            || (string)($j['nama_guru'] ?? '') === 'Pusa Summah'
                            || strpos((string)($j['nama_guru'] ?? ''), 'Piket') === 0
                            || in_array((string)($j['nama_guru'] ?? ''), ['Istirahat','Apel'], true);
                        $row_cls = ['jd-data-row'];
                        if ($is_bentrok) $row_cls[] = 'jd-row-bentrok';
                        elseif ($is_system_row) $row_cls[] = 'jd-row-system';
                        $av_idx = (int)wk_guru_color_idx($j);
                        $ruang = (string)($j['ruang'] ?? '');
                        $has_ruang = trim($ruang) !== '';
                        $search_blob = strtolower(implode(' ', [
                            (string)($j['hari'] ?? ''),
                            (string)($j['nama_mapel'] ?? ''),
                            (string)($j['kode_mapel'] ?? ''),
                            (string)($j['nama_guru'] ?? ''),
                            (string)($j['nama_kelas'] ?? ''),
                            $ruang,
                            substr((string)($j['jam_mulai'] ?? ''), 0, 5) . '-' . substr((string)($j['jam_selesai'] ?? ''), 0, 5),
                        ]));
                    ?>
                    <?php if ($last_hari !== $j['hari']): $last_hari = $j['hari'];
                        $hcnt = (int)($hari_count[$j['hari']] ?? 0);
                    ?>
                    <tr class="jd-day-group" data-day-group="<?= e($j['hari']) ?>">
                        <td colspan="8">
                            <div>
                                <span class="jd-day-group-label">
                                    <i class="bi <?= e($day_icons[$j['hari']] ?? 'bi-calendar-day') ?>"></i>
                                    <?= e(strtoupper($j['hari'])) ?>
                                </span>
                                <span class="jd-day-group-meta"><?= $hcnt ?> jadwal</span>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr class="<?= e(implode(' ', $row_cls)) ?>"
                        data-hari="<?= e($j['hari']) ?>"
                        data-search="<?= e($search_blob) ?>">
                        <td><span class="jd-row-num"><?= $no++ ?></span></td>
                        <td><span class="jd-hari-pill <?= e($j['hari']) ?>"><?= e($j['hari']) ?></span></td>
                        <td><span class="jd-jam"><i class="bi bi-clock-fill"></i> <?= substr($j['jam_mulai'],0,5) ?> — <?= substr($j['jam_selesai'],0,5) ?></span></td>
                        <td>
                            <span class="jd-mapel-chip" style="background:<?= $mp['gradient'] ?>; color:<?= $mp['text'] ?>;">
                                <span class="jd-mapel-dot" style="background:<?= $mp['border'] ?>;"></span>
                                <?= e($j['nama_mapel']) ?>
                                <?php if ($is_system_row): ?>
                                    <span class="jd-sys-tag">SISTEM</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td><span class="jd-kelas-pill"><i class="bi bi-building"></i> <?= e($j['nama_kelas']) ?></span></td>
                        <td>
                            <div class="jd-guru">
                                <div class="jd-guru-avatar wk-av-c<?= $av_idx ?>"><?= e($avatar_text) ?></div>
                                <span class="jd-guru-name">
                                    <?php
                                    $gname = (string)($j['nama_guru'] ?? '');
                                    $hide_guru = in_array($j['kode_mapel'] ?? '', ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET','PUSA'], true)
                                        && (strpos($gname, 'Solat Jum') === 0 || $gname === 'IMLA' || $gname === 'Pusa Summah' || strpos($gname, 'Piket') === 0 || in_array($gname, ['Istirahat','Apel'], true));
                                    echo $hide_guru ? '—' : e($gname);
                                    $row_jp = 0;
                                    if (!$hide_guru && isset($guru_teaching_hours[(int)$j['guru_id']])) {
                                        $row_jp = (int)$guru_teaching_hours[(int)$j['guru_id']]['jp'];
                                    }
                                    if ($row_jp > 0): ?>
                                        <span class="jd-tr-jp jd-jp-inline" title="Total jam mengajar"><?= (int)$row_jp ?> JP</span>
                                    <?php endif; ?>
                                    <?php if ($is_bentrok): ?>
                                        <span class="jd-badge-bentrok" title="Bentrok dengan <?= e($bentrok_lain) ?>">
                                            <i class="bi bi-exclamation-triangle-fill"></i> Bentrok
                                        </span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($is_bentrok): ?>
                                <div style="font-size:0.58rem;color:#b91c1c;font-weight:700;margin-top:0.15rem;">
                                    Bentrok: <?= e($bentrok_lain) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="jd-ruang-cell <?= $has_ruang ? 'has-ruang' : '' ?>" title="<?= e($has_ruang ? $ruang : 'Belum ada ruang') ?>">
                                <i class="bi <?= $has_ruang ? 'bi-door-open-fill' : 'bi-dash-circle' ?>"></i>
                                <?= e($has_ruang ? $ruang : '—') ?>
                            </span>
                        </td>
                        <td>
                            <div class="jd-actions">
                                <button type="button" class="jd-act edit" title="Edit jadwal"
                                    data-jadwal="<?= e(json_encode($j, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"
                                    onclick="editJadwalFromBtn(this)"><i class="bi bi-pencil-fill"></i></button>
                                <button type="button" class="jd-act del" title="Hapus jadwal"
                                    data-id="<?= (int)$j['id'] ?>"
                                    data-label="<?= e($j['nama_mapel'] . ' — ' . $j['nama_kelas']) ?>"
                                    onclick="hapusJadwalFromBtn(this)"><i class="bi bi-trash-fill"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if ($total === 0): ?>
                    <tr class="jd-empty-row" style="opacity:1 !important; animation:none !important;">
                        <td colspan="8">
                            <div class="jd-empty">
                                <div class="jd-empty-icon"><i class="bi bi-calendar-x"></i></div>
                                <h5>Belum Ada Jadwal</h5>
                                <p>Belum ada jadwal pelajaran yang dibuat. Klik tombol di bawah untuk menambah jadwal baru.</p>
                                <button class="jd-btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambah" onclick="resetForm()" style="box-shadow:0 6px 20px rgba(99,102,241,0.35);">
                                    <i class="bi bi-plus-circle-fill"></i> Buat Jadwal Pertama
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr class="jd-no-match" id="jdNoMatch" style="display:none;">
                        <td colspan="8">
                            <i class="bi bi-search"></i>
                            Tidak ada jadwal yang cocok dengan pencarian / filter hari.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<!-- ═══════ WEEKLY VIEW — poster jadwal klasik ═══════ -->
<div id="viewWeekly" style="display:none;">
<div class="jd-weekly-wrap">
    <div class="jd-card">
        <div class="jd-card-head">
            <h5><i class="bi bi-calendar3"></i> Tabel Jadwal Pelajaran <span class="jd-badge"><?= $total ?></span></h5>
        </div>
        <?php
        // Kolom kelas: filter aktif → 1 kelas; tanpa filter → semua rombel TA
        $wk_kelas_cols = [];
        if ($filter_kelas) {
            foreach ($rombel_list as $r) {
                if (intval($r['id']) === intval($filter_kelas)) {
                    $wk_kelas_cols[] = $r;
                    break;
                }
            }
        } else {
            $wk_kelas_cols = $rombel_list;
        }
        // Urutkan: tingkat dulu, lalu nama kelas (A,B,C)
        usort($wk_kelas_cols, function ($a, $b) {
            $ta = wk_angka_tingkat($a['tingkat'] ?? null, $a['nama_kelas'] ?? '');
            $tb = wk_angka_tingkat($b['tingkat'] ?? null, $b['nama_kelas'] ?? '');
            if ($ta !== $tb) return $ta <=> $tb;
            return strcmp($a['nama_kelas'] ?? '', $b['nama_kelas'] ?? '');
        });

        // Meta per kolom: id, nama, angka tingkat, huruf (A/B/C)
        $wk_meta_cols = [];
        $wk_tingkat_order = []; // angka tingkat => urutan tampil
        foreach ($wk_kelas_cols as $rc) {
            $angka = wk_angka_tingkat($rc['tingkat'] ?? null, $rc['nama_kelas'] ?? '');
            $huruf = wk_huruf_kelas($rc['nama_kelas'] ?? '', $rc['tingkat'] ?? $angka);
            $wk_meta_cols[] = [
                'id' => (int)$rc['id'],
                'nama' => $rc['nama_kelas'] ?? '',
                'tingkat' => $angka,
                'huruf' => $huruf,
            ];
            if ($angka > 0 && !isset($wk_tingkat_order[$angka])) {
                $wk_tingkat_order[$angka] = true;
            }
        }
        $wk_tingkat_order = array_keys($wk_tingkat_order);
        sort($wk_tingkat_order);
        // Kolom header tingkat wajib mencakup semua kolom kelas
        $covered = 0;
        foreach ($wk_tingkat_order as $angka) {
            foreach ($wk_meta_cols as $mc) {
                if ($mc['tingkat'] === $angka) $covered++;
            }
        }
        if ($covered < count($wk_meta_cols)) {
            $wk_tingkat_order[] = 0;
            $wk_tingkat_order = array_unique($wk_tingkat_order);
            sort($wk_tingkat_order);
        }

        // Safety: filter kelas tidak valid / rombel kosong → tetap ada 1 kolom skeleton
        if (!$wk_meta_cols) {
            $wk_meta_cols[] = [
                'id' => 0,
                'nama' => $filter_kelas ? ('Kelas #' . $filter_kelas) : 'Kelas',
                'tingkat' => 7,
                'huruf' => 'A',
            ];
            $wk_tingkat_order = [7];
        }

        // Filter per kelas → sel cukup lebar: tampilkan nama mapel + guru
        $wk_single_class = (count($wk_meta_cols) <= 1);
        $wk_kelas_label = '';
        if ($filter_kelas) {
            foreach ($wk_meta_cols as $mc) {
                if ((int)$mc['id'] === (int)$filter_kelas || $wk_single_class) {
                    $wk_kelas_label = $mc['nama'] !== '' ? $mc['nama'] : ('Kelas #' . $filter_kelas);
                    break;
                }
            }
            if ($wk_kelas_label === '' && $filter_kelas) {
                $wk_kelas_label = 'Kelas #' . $filter_kelas;
            }
        }

        $hari_utama = ['Senin','Selasa','Rabu','Kamis'];
        $hari_jumat = ['Jumat'];
        $hari_order = array_merge($hari_utama, $hari_jumat);
        $wk_kode_special = ['IST','PRAMUKA','EKSKUL','IMLA','PIKET','SHOLAT','SUBUH','DHUHUR','JUMAT','BPIS','APEL','PUSA'];

        // Slot jam + matriks hari × jam × rombel — mengikuti inputan jadwal/mapel
        $wk_matrix = []; // hari => jam_mulai_exact => rombel_id => jadwal

        // Skeleton dasar (struktur poster); data inputan menang bila ada isinya
        $wk_default_utama = [
            '07:00' => '07:00|07:30',
            '07:30' => '07:30|08:05',
            '08:05' => '08:05|08:40',
            '08:40' => '08:40|09:15',
            '09:15' => '09:15|09:50',
            '09:50' => '09:50|10:15',
            '10:15' => '10:15|10:50',
            '11:15' => '11:15|11:55',
            '11:55' => '11:55|12:50',
            '12:50' => '12:50|13:25',
            '13:25' => '13:25|14:00',
            '14:00' => '14:00|14:35',
            '14:35' => '14:35|15:05',
        ];
        $wk_default_jumat = [
            '07:00' => '07:00|07:20',
            '07:20' => '07:20|07:55',
            '08:30' => '08:30|09:05',
            '09:05' => '09:05|09:40',
            '09:40' => '09:40|10:00',
            '10:30' => '10:30|10:55',
            '11:10' => '11:10|11:35',
            '11:35' => '11:35|13:00',
            '13:00' => '13:00|13:30',
            '13:35' => '13:35|14:00',
            '14:10' => '14:10|15:00',
            '15:00' => '15:00|15:05',
        ];
        $wk_slots_utama = $wk_default_utama;
        $wk_slots_jumat = $wk_default_jumat;

        $wk_map_to_slot = function ($jam, $skeleton) {
            $jam = substr((string)$jam, 0, 5);
            if ($jam === '' || !$skeleton) return null;
            if (isset($skeleton[$jam])) return $jam;
            foreach ($skeleton as $sk => $label) {
                $parts = explode('|', $label);
                $js = $parts[0];
                $je = $parts[1] ?? '';
                if ($je === '') continue;
                if ($jam >= $js && $jam < $je) return $sk;
            }
            return null;
        };

        // Isi matrix dari inputan (kunci = jam_mulai asli, plus fallback slot skeleton)
        foreach ($jadwals as $j) {
            if (!in_array($j['hari'], $hari_order, true)) continue;
            $start_raw = substr($j['jam_mulai'], 0, 5);
            if ($start_raw === '') continue;
            $is_jumat = ($j['hari'] === 'Jumat');
            $skeleton = $is_jumat ? $wk_slots_jumat : $wk_slots_utama;
            $slot = $wk_map_to_slot($start_raw, $skeleton);
            if ($slot === null) $slot = $start_raw; // jam di luar skeleton tetap tampil
            $rid = (int)$j['rombel_id'];
            if (isset($wk_matrix[$j['hari']][$slot][$rid])) {
                $prev = $wk_matrix[$j['hari']][$slot][$rid];
                $prev_dur = strtotime($prev['jam_selesai']) - strtotime($prev['jam_mulai']);
                $new_dur = strtotime($j['jam_selesai']) - strtotime($j['jam_mulai']);
                $sk_label = $skeleton[$slot] ?? ($start_raw . '|' . substr($j['jam_selesai'], 0, 5));
                list($sk_js, $sk_je) = array_pad(explode('|', $sk_label), 2, '');
                $sk_dur = ($sk_je !== '') ? (strtotime($sk_je) - strtotime($sk_js)) : 0;
                if (abs($new_dur - $sk_dur) < abs($prev_dur - $sk_dur)) {
                    $wk_matrix[$j['hari']][$slot][$rid] = $j;
                }
                continue;
            }
            $wk_matrix[$j['hari']][$slot][$rid] = $j;
            // Pastikan jam input ikut punya entri slot (untuk daftar baris)
            if (!$is_jumat && !isset($wk_slots_utama[$slot])) {
                $je = substr($j['jam_selesai'], 0, 5) ?: date('H:i', strtotime($start_raw . ' +35 minutes'));
                $wk_slots_utama[$slot] = $start_raw . '|' . $je;
            }
            if ($is_jumat && !isset($wk_slots_jumat[$slot])) {
                $je = substr($j['jam_selesai'], 0, 5) ?: date('H:i', strtotime($start_raw . ' +35 minutes'));
                $wk_slots_jumat[$slot] = $start_raw . '|' . $je;
            }
        }

        $wk_class_count = max(1, count($wk_meta_cols));
        $wk_has_data = ($total > 0 && count($wk_matrix) > 0);
        $school_name = 'SMPIT Salsabila';
        if (!empty($conn)) {
            $sek_row = $conn->query("SELECT nama_sekolah FROM sekolah LIMIT 1")->fetch_assoc();
            if (!empty($sek_row['nama_sekolah'])) {
                $school_name = $sek_row['nama_sekolah'];
            }
        }
        $ta_label = $ta_aktif['nama'] ?? '';
        $left_colspan = count($hari_utama) * $wk_class_count;
        $right_colspan = count($hari_jumat) * $wk_class_count;

        /** Kumpulkan baris matrix untuk hari @ slot (exact + rentang skeleton) */
        $wk_collect = function ($day, $js, $je, $exact_key) use ($wk_matrix) {
            $out = [];
            if (isset($wk_matrix[$day][$exact_key])) {
                foreach ($wk_matrix[$day][$exact_key] as $rid => $row) $out[$rid] = $row;
            }
            if ($js !== '' && $je !== '') {
                foreach ($wk_matrix[$day] ?? [] as $sk => $rows) {
                    if ($sk === $exact_key) continue;
                    if ($sk >= $js && $sk < $je) {
                        foreach ($rows as $rid => $row) {
                            if (!isset($out[$rid])) $out[$rid] = $row;
                        }
                    }
                }
            }
            return $out;
        };

        /**
         * Resolusi tampilan satu sisi (Senin–Kamis atau Jumat) @ slot.
         * Prioritas: inputan mapel → special data → fallback poster (hanya jam struktural).
         */
        $wk_resolve_side = function ($days, $slot, $js, $je, $fallback_map) use ($wk_collect, $wk_meta_cols, $wk_kode_special) {
            $expected = max(1, count($wk_meta_cols));
            $collected = [];
            $kodes_seen = [];
            $n_with = 0;
            foreach ($days as $h) {
                $rows = $wk_collect($h, $js, $je, $slot);
                $collected[$h] = $rows;
                foreach ($wk_meta_cols as $mc) {
                    if (!isset($rows[$mc['id']])) continue;
                    $n_with++;
                    $k = strtoupper(trim((string)($rows[$mc['id']]['kode_mapel'] ?? '')));
                    if ($k !== '') $kodes_seen[$k] = true;
                }
            }

            $unique = array_keys($kodes_seen);
            $is_full_special = ($n_with >= $expected && count($unique) === 1 && in_array($unique[0], $wk_kode_special, true));
            if ($is_full_special) {
                $k = $unique[0];
                $cls = ($k === 'APEL') ? 'apel'
                    : (in_array($k, ['SHOLAT','DHUHUR','SUBUH','JUMAT'], true) ? 'prayer'
                    : (in_array($k, ['PRAMUKA','EKSKUL','IMLA','BPIS','PUSA'], true) ? 'aktivitas' : 'ist'));
                return [
                    'mode' => 'special',
                    'text' => wk_special_text($k),
                    'class' => $cls,
                    'sp_per_day' => [],
                ];
            }

            // Per-day special untuk sel (hanya jika semua kelas visible di hari itu share kode)
            $sp_per_day = [];
            foreach ($days as $h) {
                $rows = $collected[$h] ?? [];
                $kodes = [];
                $n = 0;
                foreach ($wk_meta_cols as $mc) {
                    if (!isset($rows[$mc['id']])) continue;
                    $n++;
                    $k = strtoupper(trim((string)($rows[$mc['id']]['kode_mapel'] ?? '')));
                    if ($k !== '') $kodes[$k] = true;
                }
                if ($n >= $expected && count($kodes) === 1) {
                    $k = array_key_first($kodes);
                    if (in_array($k, $wk_kode_special, true)) $sp_per_day[$h] = $k;
                }
            }

            // Ada inputan → tampil sel merah (mapel/guru), bukan bar dipaksa
            if ($n_with > 0) {
                return ['mode' => 'cells', 'sp_per_day' => $sp_per_day, 'text' => '', 'class' => 'ist'];
            }

            // Kosong → fallback poster hanya untuk jam struktural
            if (isset($fallback_map[$slot])) {
                $fb = $fallback_map[$slot];
                return [
                    'mode' => 'special',
                    'text' => $fb['text'],
                    'class' => $fb['class'],
                    'sp_per_day' => [],
                ];
            }

            return ['mode' => 'cells', 'sp_per_day' => [], 'text' => '', 'class' => 'ist'];
        };

        // Fallback label poster bila TIDAK ada inputan di slot tersebut
        // 07.00–07.30 Senin–Kamis selalu Apel/ Pembiasaan Pagi (poster)
        $wk_fallback_left = [
            '07:00' => ['text' => 'Apel/ Pembiasaan Pagi', 'class' => 'apel'],
            '09:50' => ['text' => 'Istirahat Ke-1', 'class' => 'ist'],
            '11:55' => ['text' => 'Solat Dzuhur dan Istirahat Ke-2', 'class' => 'prayer'],
        ];
        $wk_fallback_right = [
            '07:00' => ['text' => 'Salam Sapa Bersama Walas', 'class' => 'salam'],
            '09:40' => ['text' => 'Istirahat Ke-1', 'class' => 'ist'],
            '11:35' => ['text' => "Solat Jum'at dan Istirahat Ke-2", 'class' => 'prayer'],
            '14:10' => ['text' => 'IMLA', 'class' => 'aktivitas'],
            '15:00' => ['text' => 'Piket Kelas, Solat Asar dan Kepulangan', 'class' => 'piket'],
        ];
        // Bar special sisi Jumat — menang atas data mapel (semua kelas)
        $wk_force_right_special = [
            '11:35' => ['text' => "Solat Jum'at dan Istirahat Ke-2", 'class' => 'prayer'],
            '14:10' => ['text' => 'IMLA', 'class' => 'aktivitas'],
            '15:00' => ['text' => 'Piket Kelas, Solat Asar dan Kepulangan', 'class' => 'piket'],
        ];
        // Slot yang selalu bar special di sisi kiri (Senin–Kamis), menang atas data
        $wk_force_left_special = [
            '07:00' => ['text' => 'Apel/ Pembiasaan Pagi', 'class' => 'apel'],
            '09:50' => ['text' => 'Istirahat Ke-1', 'class' => 'ist'],
            '11:55' => ['text' => 'Solat Dzuhur dan Istirahat Ke-2', 'class' => 'prayer'],
        ];
        // Bar special per-hari (hanya kolom hari itu) — menang atas data
        // Selasa 14.00–15.05 = PRAMUKA
        // Rabu 14.00–15.05 = EKSKUL WAJIB PENCAK SILAT
        // Kamis 14.35–15.05 = BPIS
        $wk_force_day_special = [
            'Selasa' => [
                '14:00' => ['text' => 'PRAMUKA', 'class' => 'aktivitas', 'kode' => 'PRAMUKA'],
                '14:35' => ['text' => 'PRAMUKA', 'class' => 'aktivitas', 'kode' => 'PRAMUKA'],
            ],
            'Rabu' => [
                '14:00' => ['text' => 'EKSKUL WAJIB PENCAK SILAT', 'class' => 'aktivitas', 'kode' => 'EKSKUL'],
                '14:35' => ['text' => 'EKSKUL WAJIB PENCAK SILAT', 'class' => 'aktivitas', 'kode' => 'EKSKUL'],
            ],
            'Kamis' => [
                '14:35' => ['text' => 'BPIS', 'class' => 'aktivitas', 'kode' => 'BPIS'],
            ],
        ];

        // Susun daftar slot per sisi: skeleton + slot dari inputan, urut waktu
        $wk_build_slots = function ($skeleton) {
            $slots = [];
            foreach ($skeleton as $start => $label) {
                list($js, $je) = array_pad(explode('|', $label), 2, '');
                $slots[$start] = ['start' => $start, 'js' => $js !== '' ? $js : $start, 'je' => $je];
            }
            ksort($slots);
            return array_values($slots);
        };
        $utama_list = $wk_build_slots($wk_slots_utama);
        $jumat_list = $wk_build_slots($wk_slots_jumat);

        $wk_periods = [];
        $max_idx = max(count($utama_list), count($jumat_list), 1);
        for ($i = 0; $i < $max_idx; $i++) {
            $u = $utama_list[$i] ?? null;
            $j = $jumat_list[$i] ?? null;

            $left_start = $u['start'] ?? '';
            $right_start = $j['start'] ?? '';
            $side_l = $u
                ? $wk_resolve_side($hari_utama, $left_start, $u['js'], $u['je'], $wk_fallback_left)
                : ['mode' => 'empty', 'sp_per_day' => [], 'text' => '', 'class' => 'ist'];
            $side_r = $j
                ? $wk_resolve_side($hari_jumat, $right_start, $j['js'], $j['je'], $wk_fallback_right)
                : ['mode' => 'empty', 'sp_per_day' => [], 'text' => '', 'class' => 'ist'];

            // Paksa bar special di sisi kiri (poster) — menang atas data mapel
            if ($u && isset($wk_force_left_special[$left_start])) {
                $side_l = [
                    'mode' => 'special',
                    'text' => $wk_force_left_special[$left_start]['text'],
                    'class' => $wk_force_left_special[$left_start]['class'],
                    'sp_per_day' => [],
                ];
            }

            // Paksa bar sisi Jumat (Solat Jum'at) — menang atas data mapel
            if ($j && isset($wk_force_right_special[$right_start])) {
                $side_r = [
                    'mode' => 'special',
                    'text' => $wk_force_right_special[$right_start]['text'],
                    'class' => $wk_force_right_special[$right_start]['class'],
                    'sp_per_day' => [],
                ];
            }

            // Paksa bar per-hari (mis. Selasa PRAMUKA) — hanya kolom hari itu
            if ($u && !empty($wk_force_day_special)) {
                $sp_day = $side_l['sp_per_day'] ?? [];
                foreach ($wk_force_day_special as $fh => $fmap) {
                    if (!isset($fmap[$left_start])) continue;
                    if (!in_array($fh, $hari_utama, true)) continue;
                    $sp_day[$fh] = $fmap[$left_start]['kode'];
                }
                if ($sp_day) {
                    $side_l['mode'] = 'cells';
                    $side_l['sp_per_day'] = $sp_day;
                    $side_l['text'] = '';
                }
            }

            // Kedua sisi special penuh → special_pair (bar kuning penuh)
            if ($side_l['mode'] === 'special' && $side_r['mode'] === 'special') {
                $wk_periods[] = [
                    'type' => 'special_pair',
                    'left' => ['js' => $u['js'] ?? '', 'je' => $u['je'] ?? '', 'start' => $left_start],
                    'right' => ['js' => $j['js'] ?? '', 'je' => $j['je'] ?? '', 'start' => $right_start],
                    'left_text' => $side_l['text'],
                    'right_text' => $side_r['text'],
                    'left_class' => $side_l['class'],
                    'right_class' => $side_r['class'],
                    'left_colspan' => $left_colspan,
                    'right_colspan' => $right_colspan,
                ];
                continue;
            }

            // Baris normal: sisi special → bar setengah; sisi cells → sel merah dari inputan
            $wk_periods[] = [
                'type' => 'normal',
                'left' => $u,
                'right' => $j,
                'side_l' => $side_l,
                'side_r' => $side_r,
                'sp_l' => $side_l['sp_per_day'] ?? [],
                'sp_r' => $side_r['sp_per_day'] ?? [],
                'left_colspan' => $left_colspan,
                'right_colspan' => $right_colspan,
            ];
        }

        // Piket penutup: bar poster 15.00-15.05 semua kelas
        // (bisa override dari inputan kode PIKET bila jamnya beda)
        $piket_text = 'Piket Kelas, Solat Asar dan Kepulangan';
        $piket_cls = 'piket';
        $piket_left_time = ['js' => '15:00', 'je' => '15:05'];
        $piket_right_time = ['js' => '15:00', 'je' => '15:05'];
        foreach ($utama_list as $us) {
            $rows = $wk_collect('Senin', $us['js'], $us['je'], $us['start']);
            foreach ($rows as $rid => $row) {
                if (strtoupper(trim((string)($row['kode_mapel'] ?? ''))) === 'PIKET') {
                    $piket_left_time = ['js' => substr($row['jam_mulai'], 0, 5), 'je' => substr($row['jam_selesai'], 0, 5)];
                }
            }
        }
        foreach (['Selasa','Rabu','Kamis'] as $dh) {
            foreach ($utama_list as $us) {
                $rows = $wk_collect($dh, $us['js'], $us['je'], $us['start']);
                foreach ($rows as $rid => $row) {
                    if (strtoupper(trim((string)($row['kode_mapel'] ?? ''))) === 'PIKET') {
                        $piket_left_time = ['js' => substr($row['jam_mulai'], 0, 5), 'je' => substr($row['jam_selesai'], 0, 5)];
                    }
                }
            }
        }
        foreach ($jumat_list as $jslot) {
            $rows = $wk_collect('Jumat', $jslot['js'], $jslot['je'], $jslot['start']);
            foreach ($rows as $rid => $row) {
                if (strtoupper(trim((string)($row['kode_mapel'] ?? ''))) === 'PIKET') {
                    $piket_right_time = ['js' => substr($row['jam_mulai'], 0, 5), 'je' => substr($row['jam_selesai'], 0, 5)];
                }
            }
        }
        $wk_periods[] = [
            'type' => 'special_piket',
            'left' => $piket_left_time,
            'right' => $piket_right_time,
            'left_text' => $piket_text,
            'right_text' => $piket_text,
            'left_class' => $piket_cls,
            'right_class' => $piket_cls,
        ];

        // TTD: kepala sekolah & staff kurikulum dari master guru
        $ttd_kepala = null;
        $ttd_kurikulum = null;
        if ($conn) {
            $res_ttd = $conn->query("SELECT nama_lengkap, nip FROM guru WHERE status='aktif' AND mata_kuliah LIKE 'Kepala Sekolah%' ORDER BY id LIMIT 1");
            if ($res_ttd) $ttd_kepala = $res_ttd->fetch_assoc();
            $res_ttd2 = $conn->query("SELECT nama_lengkap, nip FROM guru WHERE status='aktif' AND mata_kuliah LIKE '%Kurikulum%' ORDER BY id LIMIT 1");
            if ($res_ttd2) $ttd_kurikulum = $res_ttd2->fetch_assoc();
        }
        $ttd_kepala_nama = $ttd_kepala['nama_lengkap'] ?? '';
        $ttd_kepala_nip = $ttd_kepala['nip'] ?? '';
        $ttd_kurikulum_nama = $ttd_kurikulum['nama_lengkap'] ?? '';
        $ttd_kurikulum_nip = $ttd_kurikulum['nip'] ?? '';

/** Render header hari + tingkat + huruf untuk satu sisi hari */
        $wk_render_day_header = function ($days) use ($wk_class_count) {
            $day_slug = [
                'Senin' => 'senin',
                'Selasa' => 'selasa',
                'Rabu' => 'rabu',
                'Kamis' => 'kamis',
                'Jumat' => 'jumat',
                'Sabtu' => 'sabtu',
            ];
            foreach ($days as $h) {
                $slug = $day_slug[$h] ?? strtolower($h);
                $extra = ($slug === 'jumat') ? ' jumat-edge' : '';
                echo '<th colspan="' . $wk_class_count . '" class="day-' . e($slug) . e($extra) . '">' . e(strtoupper($h)) . '</th>';
            }
        };
        $wk_render_tingkat = function ($days) use ($wk_meta_cols, $wk_tingkat_order) {
            foreach ($days as $h) {
                foreach ($wk_tingkat_order as $angka) {
                    $nkol = 0;
                    foreach ($wk_meta_cols as $mc) {
                        if ($mc['tingkat'] === $angka) $nkol++;
                    }
                    $extra = ($h === 'Jumat') ? ' waktu-jumat-edge' : '';
                    echo '<th colspan="' . max(1, (int)$nkol) . '" class="' . trim(e($extra)) . '">' . e(wk_label_tingkat($angka)) . '</th>';
                }
            }
        };
        $wk_render_huruf = function ($days) use ($wk_meta_cols, $wk_single_class) {
            foreach ($days as $h) {
                foreach ($wk_meta_cols as $mc) {
                    $cls = 'wk-tingkat-' . ((int)$mc['tingkat'] > 0 ? (int)$mc['tingkat'] : 0);
                    if ($h === 'Jumat') $cls .= ' waktu-jumat-edge';
                    // Filter per kelas: tampilkan nama kelas lengkap, bukan hanya huruf
                    $label = $wk_single_class ? ($mc['nama'] !== '' ? $mc['nama'] : $mc['huruf']) : $mc['huruf'];
                    if ($wk_single_class) $cls .= ' wk-col-full';
                    echo '<th class="' . e($cls) . '" title="' . e($mc['nama']) . '">' . e($label) . '</th>';
                }
            }
        };
        // Kumpulan kode guru + warna untuk legenda (diisi saat render sel)
        $wk_guru_legend_map = [];
        $wk_render_cells = function ($days, $ts_start, $special_per_day) use ($wk_collect, $wk_meta_cols, $guru_conflict_map, $wk_slots_utama, $wk_slots_jumat, $wk_single_class, &$wk_guru_legend_map, &$guru_teaching_hours) {
            $day_colspan = max(1, count($wk_meta_cols));
            $js = $ts_start;
            $je = '';
            $sk = $wk_slots_utama[$ts_start] ?? $wk_slots_jumat[$ts_start] ?? '';
            if ($sk !== '') {
                $parts = explode('|', $sk);
                $js = $parts[0] ?? $ts_start;
                $je = $parts[1] ?? '';
            }
            foreach ($days as $h) {
                if ($special_per_day && isset($special_per_day[$h])) {
                    $k = strtoupper($special_per_day[$h]);
                    $cls = $k === 'APEL' ? 'apel' : (in_array($k, ['SHOLAT','DHUHUR','SUBUH','JUMAT'], true) ? 'prayer' : (in_array($k, ['PRAMUKA','EKSKUL','IMLA','BPIS','PUSA'], true) ? 'aktivitas' : 'ist'));
                    $txt = ($k === 'PRAMUKA') ? 'PRAMUKA' : (($k === 'EKSKUL') ? 'EKSKUL WAJIB PENCAK SILAT' : (($k === 'BPIS') ? 'BPIS' : (($k === 'IMLA') ? 'IMLA' : (($k === 'PUSA') ? 'Pusa Summah' : wk_special_text($k)))));
                    echo '<td colspan="' . $day_colspan . '" class="wk-special-half ' . e($cls) . '">' . e($txt) . '</td>';
                    continue;
                }
                $rows = $wk_collect($h, $js, $je, $ts_start);
                foreach ($wk_meta_cols as $mc) {
                    $cell = $rows[$mc['id']] ?? null;
                    if ($cell) {
                        $is_b = isset($guru_conflict_map[$cell['id']]);
                        $tip = $cell['nama_kelas'] . ' · ' . $cell['nama_mapel'] . ' · ' . $cell['nama_guru']
                            . (!empty($cell['ruang']) ? ' · ' . $cell['ruang'] : '')
                            . ' · ' . substr($cell['jam_mulai'], 0, 5) . '-' . substr($cell['jam_selesai'], 0, 5)
                            . ($is_b ? ' — BENTROK' : '');
                        $color_cls = wk_guru_color_class($cell);
                        $btn_cls = 'wk-cell ' . $color_cls . ' ' . ($is_b ? 'is-bentrok ' : '') . ($wk_single_class ? 'is-mapel' : '');
                        // Kumpulkan legenda kode guru
                        $inisial_leg = wk_guru_inisial($cell['nama_guru'] ?? '', $cell['kode_mapel'] ?? '');
                        if ($inisial_leg === '') $inisial_leg = strtoupper(substr($cell['kode_mapel'] ?? '—', 0, 3));
                        $leg_key = $color_cls . '|' . $inisial_leg;
                        $leg_jp = 0;
                        if (!wk_is_system_cell($cell) && isset($guru_teaching_hours[(int)($cell['guru_id'] ?? 0)])) {
                            $leg_jp = (int)$guru_teaching_hours[(int)$cell['guru_id']]['jp'];
                        }
                        if (!isset($wk_guru_legend_map[$leg_key])) {
                            $wk_guru_legend_map[$leg_key] = [
                                'kode' => $inisial_leg,
                                'color' => $color_cls,
                                'nama' => wk_guru_label($cell['nama_guru'] ?? '', $cell['kode_mapel'] ?? ''),
                                'jp' => $leg_jp,
                            ];
                        } elseif ($leg_jp > 0 && empty($wk_guru_legend_map[$leg_key]['jp'])) {
                            $wk_guru_legend_map[$leg_key]['jp'] = $leg_jp;
                        }
                        if ($wk_single_class) {
                            // Per kelas: nama mapel + guru pendek + titik warna
                            $kode_u = strtoupper(trim((string)($cell['kode_mapel'] ?? '')));
                            $mapel_txt = wk_mapel_display($cell['nama_mapel'] ?? '', $cell['kode_mapel'] ?? '');
                            $is_sys = wk_is_system_cell($cell);
                            $guru_txt = $is_sys ? '' : wk_guru_label($cell['nama_guru'] ?? '', $cell['kode_mapel'] ?? '');
                            $inisial_mini = $is_sys ? '' : wk_guru_inisial($cell['nama_guru'] ?? '', $cell['kode_mapel'] ?? '');
                            echo '<td><button type="button" class="' . e($btn_cls) . '"'
                                . ' data-jadwal="' . e(json_encode($cell, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) . '"'
                                . ' onclick="editJadwalFromBtn(this)"'
                                . ' title="' . e($tip) . '">'
                                . '<span class="wk-mapel-nama">' . e($mapel_txt) . '</span>'
                                . ($guru_txt !== ''
                                    ? '<span class="wk-mapel-guru">' . e($inisial_mini !== '' ? $inisial_mini . ' · ' . $guru_txt : $guru_txt) . '</span>'
                                    : '')
                                . '</button></td>';
                        } else {
                            // Semua kelas: inisial guru dengan warna khusus
                            $inisial = $inisial_leg;
                            echo '<td><button type="button" class="' . e($btn_cls) . '"'
                                . ' data-jadwal="' . e(json_encode($cell, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) . '"'
                                . ' onclick="editJadwalFromBtn(this)"'
                                . ' title="' . e($tip) . '">'
                                . '<span class="wk-mapel-kode">' . e($inisial) . '</span>'
                                . '</button></td>';
                        }
                    } else {
                        // Sel kosong → klik untuk tambah mapel di slot ini
                        $je_add = ($je !== '' && $je !== null) ? $je : '';
                        if ($je_add === '' && $js !== '') {
                            $je_add = date('H:i', strtotime($js . ' +35 minutes'));
                        }
                        $add_slot = [
                            'hari' => $h,
                            'jam_mulai' => ($js !== '' ? $js : $ts_start),
                            'jam_selesai' => $je_add,
                            'rombel_id' => (int)$mc['id'],
                            'rombel_nama' => (string)($mc['nama'] ?? ''),
                        ];
                        $add_title = 'Tambah jadwal — ' . $h . ' ' . $add_slot['jam_mulai']
                            . ($je_add !== '' ? '-' . $je_add : '')
                            . ' · ' . ($mc['nama'] ?? '');
                        echo '<td><button type="button" class="wk-empty-add' . ($wk_single_class ? ' is-mapel-add' : '') . '"'
                            . ' data-add="' . e(json_encode($add_slot, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) . '"'
                            . ' onclick="openAddFromCellBtn(this)"'
                            . ' title="' . e($add_title) . '">'
                            . '<span class="wk-add-plus">+</span>'
                            . ($wk_single_class ? '<span class="wk-add-hint">Tambah</span>' : '')
                            . '</button></td>';
                    }
                }
            }
        };
        ?>
        <div class="jd-weekly-card-body">
            <div class="jd-weekly-identity">
                <span class="wk-id-school">Jadwal Pelajaran · <?= e($school_name) ?></span>
                <span class="wk-id-ta">T.A <?= e($ta_label) ?></span>
                <span class="wk-id-tag">
                    Semester <?= e($ta_aktif['semester'] ?? '') ?>
                    <?php if ($wk_kelas_label !== ''): ?>
                        · Kelas <?= e($wk_kelas_label) ?>
                    <?php elseif ($filter_guru): ?>
                        · filter guru
                    <?php elseif ($filter_kelas || $filter_guru): ?>
                        · filter aktif
                    <?php endif; ?>
                </span>
            </div>
            <?php if (!$wk_has_data): ?>
            <div class="wk-info-banner">
                <i class="bi bi-info-circle me-1"></i>
                Belum ada jadwal terinput — tabel di bawah struktur poster. Setelah input mapel, sel & bar otomatis menyesuaikan.
            </div>
            <?php else: ?>
            <div class="wk-info-banner" style="background:#f0f9ff;border-color:#38bdf8;color:#075985;">
                <i class="bi bi-database me-1"></i>
                Tampilan mengikuti inputan jadwal/mapel. Klik sel merah untuk ubah; klik sel kosong (+) untuk tambah mapel di slot itu; kode special (IST/APEL/SHOLAT/PIKET) jadi bar kuning.
            </div>
            <?php endif; ?>

            <div class="jd-weekly-poster">
            <table class="jd-weekly-table">
            <thead>
                <tr class="wk-day-row">
                    <th class="wk-side" rowspan="3" style="vertical-align:middle;">JAM KE</th>
                    <th class="wk-side" rowspan="3" style="vertical-align:middle;">WAKTU</th>
                    <?php $wk_render_day_header($hari_utama); ?>
                    <th class="wk-side waktu-jumat-edge" rowspan="3" style="vertical-align:middle;">WAKTU</th>
                    <?php $wk_render_day_header($hari_jumat); ?>
                </tr>
                <tr class="wk-tingkat-row">
                    <?php $wk_render_tingkat($hari_utama); ?>
                    <?php $wk_render_tingkat($hari_jumat); ?>
                </tr>
                <tr class="wk-huruf-row">
                    <?php $wk_render_huruf($hari_utama); ?>
                    <?php $wk_render_huruf($hari_jumat); ?>
                </tr>
            </thead>
            <tbody>
                <?php $wk_no = 1; foreach ($wk_periods as $period):
                    $js_l = $period['left']['js'] ?? '';
                    $je_l = $period['left']['je'] ?? '';
                    $js_r = $period['right']['js'] ?? '';
                    $je_r = $period['right']['je'] ?? '';
                ?>
                <?php if ($period['type'] === 'special_pair'): ?>
                <tr class="wk-special-pair">
                    <th class="wk-no"><?= $wk_no++ ?></th>
                    <th class="wk-waktu"><?= e($js_l) ?><small><?= e($je_l) ?></small></th>
                    <td colspan="<?= $left_colspan ?>" class="wk-special-half <?= e($period['left_class'] ?? 'ist') ?>"><?= e($period['left_text']) ?></td>
                    <th class="wk-waktu waktu-jumat-edge"><?= e($js_r) ?><small><?= e($je_r) ?></small></th>
                    <td colspan="<?= $right_colspan ?>" class="wk-special-half <?= e($period['right_class'] ?? 'ist') ?>"><?= e($period['right_text']) ?></td>
                </tr>
                <?php elseif ($period['type'] === 'special_piket'): ?>
                <tr class="wk-special-piket">
                    <th class="wk-no"><?= $wk_no++ ?></th>
                    <th class="wk-waktu"><?= e($js_l) ?><small><?= e($je_l) ?></small></th>
                    <td colspan="<?= ($left_colspan) ?>" class="wk-special-half piket"><?= e($period['left_text']) ?></td>
                    <th class="wk-waktu waktu-jumat-edge"><?= e($js_r) ?><small><?= e($je_r) ?></small></th>
                    <td colspan="<?= ($right_colspan) ?>" class="wk-special-half piket"><?= e($period['right_text']) ?></td>
                </tr>
                <?php else: ?>
                <tr>
                    <th class="wk-no"><?= $wk_no++ ?></th>
                    <th class="wk-waktu"><?= e($js_l) ?><small><?= e($je_l) ?></small></th>
                    <?php
                    // Sisi kiri: ikuti inputan mapel; fallback poster hanya bila kosong
                    $side_l = $period['side_l'] ?? ['mode' => 'empty', 'sp_per_day' => [], 'text' => '', 'class' => 'ist'];
                    $left_start = $period['left']['start'] ?? '';
                    if (($side_l['mode'] ?? '') === 'special') {
                        echo '<td colspan="' . $left_colspan . '" class="wk-special-half ' . e($side_l['class'] ?? 'ist') . '">' . e($side_l['text'] ?? '') . '</td>';
                    } elseif (($side_l['mode'] ?? '') === 'empty' && $left_start === '') {
                        echo '<td colspan="' . $left_colspan . '"><div class="wk-empty-cell">·</div></td>';
                    } else {
                        $wk_render_cells($hari_utama, $left_start, $side_l['sp_per_day'] ?? []);
                    }
                    ?>
                    <th class="wk-waktu waktu-jumat-edge"><?= e($js_r) ?><small><?= e($je_r) ?></small></th>
                    <?php
                    // Sisi Jumat: ikuti inputan mapel; fallback poster hanya bila kosong
                    $side_r = $period['side_r'] ?? ['mode' => 'empty', 'sp_per_day' => [], 'text' => '', 'class' => 'ist'];
                    $right_start = $period['right']['start'] ?? '';
                    if (($side_r['mode'] ?? '') === 'special') {
                        echo '<td colspan="' . $right_colspan . '" class="wk-special-half ' . e($side_r['class'] ?? 'ist') . '">' . e($side_r['text'] ?? '') . '</td>';
                    } elseif (($side_r['mode'] ?? '') === 'empty' && $right_start === '') {
                        echo '<td colspan="' . $right_colspan . '"><div class="wk-empty-cell">·</div></td>';
                    } else {
                        $wk_render_cells($hari_jumat, $right_start, $side_r['sp_per_day'] ?? []);
                    }
                    ?>
                </tr>
                <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
            </table>
            </div>

            <div class="jd-weekly-legend" aria-hidden="true">
                <span><i class="lg-mapel"></i> Jam pelajaran</span>
                <span><i class="lg-apel"></i> Apel / Pembiasaan</span>
                <span><i class="lg-salam"></i> Salam Sapa (Jumat)</span>
                <span><i class="lg-ist"></i> Istirahat</span>
                <span><i class="lg-sholat"></i> Solat (Dzuhur / Jum'at)</span>
                <span><i class="lg-aktivitas"></i> Pramuka / Ekskul / BPIS / Pusa Summah</span>
                <span><i class="lg-imla"></i> IMLA</span>
                <span><i class="lg-piket"></i> Piket / Asar / Pulang</span>
            </div>

            <?php if (!empty($wk_guru_legend_map)):
                ksort($wk_guru_legend_map);
            ?>
            <div class="wk-guru-legend" aria-label="Kode warna guru">
                <span class="wk-gl-title">Penanda kode guru · JP = jam pelajaran</span>
                <?php foreach ($wk_guru_legend_map as $item):
                    $gl_jp = (int)($item['jp'] ?? 0);
                ?>
                    <span class="wk-gl-item <?= e($item['color']) ?>" title="<?= e(($item['nama'] !== '' ? $item['nama'] : $item['kode']) . ($gl_jp > 0 ? ' · ' . $gl_jp . ' JP' : '')) ?>">
                        <i class="wk-gl-dot"></i>
                        <?= e($item['kode']) ?>
                        <?php if ($gl_jp > 0): ?>
                            <span class="wk-gl-jp"><?= $gl_jp ?> JP</span>
                        <?php endif; ?>
                        <?php if ($item['nama'] !== '' && $item['nama'] !== $item['kode']): ?>
                            <span class="wk-gl-nama"><?= e($item['nama']) ?></span>
                        <?php endif; ?>
                    </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="jd-ttd-row">
                <div class="jd-ttd-block">
                    <p class="jd-ttd-jabatan">Kepala Sekolah</p>
                    <div class="jd-ttd-space"></div>
                    <p class="jd-ttd-nama"><?= e($ttd_kepala_nama !== '' ? $ttd_kepala_nama : '…………………………') ?></p>
                    <p class="jd-ttd-nip">NIK.: <?= $ttd_kepala_nip !== '' ? e($ttd_kepala_nip) : '…………………………' ?></p>
                </div>
                <div class="jd-ttd-block">
                    <p class="jd-ttd-jabatan">Staff Kurikulum</p>
                    <div class="jd-ttd-space"></div>
                    <p class="jd-ttd-nama"><?= e($ttd_kurikulum_nama !== '' ? $ttd_kurikulum_nama : '…………………………') ?></p>
                    <p class="jd-ttd-nip">NIK.: <?= $ttd_kurikulum_nip !== '' ? e($ttd_kurikulum_nip) : '…………………………' ?></p>
                </div>
            </div>
        </div>

    </div>
</div>
</div>
<!-- ═══════ MODAL TAMBAH/EDIT ═══════ -->
<div class="modal fade jd-modal" id="modalTambah" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-calendar-plus me-2"></i><span id="modalTitle">Tambah Jadwal</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="formJadwal" onsubmit="return saveJadwal(event)">
                    <input type="hidden" id="edit_id" value="0">
                    <input type="hidden" id="tahun_ajaran_id" value="<?= $ta_id ?>">

                    <!-- Section: Waktu -->
                    <div class="form-section">
                        <div class="form-section-title"><i class="bi bi-clock-fill"></i> Waktu & Hari</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Hari <span class="text-danger">*</span></label>
                                <select class="form-select" id="hari" required onchange="checkConflict()">
                                    <option value="">Pilih Hari</option>
                                    <?php foreach (['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'] as $h): ?>
                                        <option value="<?= $h ?>"><?= $h ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Jam Mulai <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" id="jam_mulai"
                                       step="300" required onchange="checkConflict()">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Jam Selesai <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" id="jam_selesai"
                                       step="300" required onchange="checkConflict()">
                            </div>
                        </div>
                    </div>

                    <!-- Section: Mapel & Guru -->
                    <div class="form-section">
                        <div class="form-section-title"><i class="bi bi-book-fill"></i> Mapel, Guru & Kelas</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Kelas / Rombel <span class="text-danger">*</span></label>
                                <select class="form-select" id="rombel_id" required onchange="checkConflict()">
                                    <option value="">Pilih Kelas</option>
                                    <?php foreach ($rombel_list as $r): ?>
                                        <option value="<?= $r['id'] ?>"><?= e($r['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Mata Pelajaran <span class="text-danger">*</span></label>
                                <select class="form-select" id="mapel_id" required onchange="onMapelChange()">
                                    <option value="">Pilih Mapel</option>
                                    <?php foreach ($mapel_list as $m): ?>
                                        <option value="<?= $m['id'] ?>"
                                            <?php if ((int)$m['id'] === $ist_mapel_id): ?>data-ist="1"<?php endif; ?>
                                            <?php if ((int)$m['id'] === $apel_mapel_id): ?>data-apel="1"<?php endif; ?>
                                        ><?= e($m['kode'] . ' — ' . $m['nama_mapel']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" id="guruLabel">Guru <span class="text-danger" id="guruReqMark">*</span></label>
                                <select class="form-select" id="guru_id" onchange="checkConflict()">
                                    <option value="">Pilih Guru</option>
                                    <?php foreach ($guru_list as $g): ?>
                                        <option value="<?= $g['id'] ?>"><?= e($g['nama_lengkap']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text" id="guruHelp" style="display:none;">Istirahat — guru tidak wajib</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Ruang</label>
                                <input type="text" class="form-control" id="ruang" placeholder="Contoh: R.101 / Lab IPA">
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Keterangan</label>
                            <input type="text" class="form-control" id="keterangan" placeholder="Catatan opsional...">
                        </div>
                    </div>

                    <!-- Conflict Alert -->
                    <div class="jd-conflict" id="conflictAlert">
                        <div class="jd-conflict-title"><i class="bi bi-exclamation-triangle-fill"></i> Jadwal Bentrok Terdeteksi!</div>
                        <div class="jd-conflict-msg" id="conflictMsg"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal" style="border-radius:10px; font-weight:700; font-size:0.72rem;">Batal</button>
                <button type="button" class="jd-btn-save" onclick="saveJadwal(event)" id="btnSave">
                    <i class="bi bi-check-circle-fill"></i> Simpan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════ FOOTER ═══════ -->
<div class="jd-footer">
    <div class="jd-footer-pill">
        <i class="bi bi-info-circle-fill" style="color:var(--jd-primary);"></i>
        Total <strong><?= $total ?></strong> jadwal pelajaran
        · <strong><?= $guru_count_teaching ?></strong> guru · <strong><?= $total_jp_all ?> JP</strong> mengajar
        <?php if (!empty($guru_conflict_map)): ?>
            · <span class="jd-warn"><i class="bi bi-exclamation-triangle-fill"></i> <?= count($guru_conflict_summary) ?> bentrok guru terdeteksi</span>
        <?php elseif ($total > 0): ?>
            · <span class="jd-ok"><i class="bi bi-check-circle-fill"></i> Tidak ada bentrok guru</span>
        <?php endif; ?>
    </div>
</div>

<script>
const BASE_URL = <?= json_encode(rtrim(base_url(''), '/')) ?>;
const CSRF_TOKEN = '<?= csrf_token() ?>';
const TA_ID = <?= (int)$ta_id ?>;
const TA_NAMA = <?= json_encode($ta_aktif['nama'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
const IS_ADMIN = <?= $is_admin ? 'true' : 'false' ?>;
const FILTER_KELAS = <?= (int)$filter_kelas ?>;
const FILTER_GURU = <?= (int)$filter_guru ?>;
const IST_MAPEL_ID = <?= (int)$ist_mapel_id ?>;
const IST_GURU_ID = <?= (int)$ist_guru_id ?>;
const APEL_MAPEL_ID = <?= (int)$apel_mapel_id ?>;
const APEL_GURU_ID = <?= (int)$apel_guru_id ?>;

// View switcher — tahan error, persist ?view=, pastikan isi terlihat
function switchView(view, opts) {
    opts = opts || {};
    if (view !== 'table' && view !== 'weekly') view = 'table';
    const showTable = (view === 'table');
    const vt = document.getElementById('viewTable');
    const vw = document.getElementById('viewWeekly');
    if (!vt || !vw) return;

    vt.style.display = showTable ? '' : 'none';
    vw.style.display = showTable ? 'none' : '';

    // Rekap jam mengajar di layar: hanya di view Tabel.
    // Saat print tetap tampil sebagai lembar ke-2 (CSS @media print).
    const recap = document.getElementById('rekapJamMengajar');
    if (recap) recap.style.display = showTable ? '' : 'none';

    const active = showTable ? vt : vw;
    active.classList.remove('jd-view-shown');
    void active.offsetWidth; // reflow
    active.classList.add('jd-view-shown');

    // Paksa baris tabel tampil (hindari opacity:0 macet setelah display switch)
    if (showTable) {
        vt.querySelectorAll('.jd-table-anim, .jd-table tbody tr').forEach(function (el) {
            el.style.opacity = '1';
            el.style.transform = 'none';
            el.style.animation = 'none';
        });
    }

    // Tombol hero + bar konten
    ['btnTable', 'btnWeekly', 'btnTable2', 'btnWeekly2'].forEach(function (id) {
        const b = document.getElementById(id);
        if (!b) return;
        const want = (id === 'btnTable' || id === 'btnTable2') ? showTable : !showTable;
        b.classList.toggle('active', want);
    });
    document.querySelectorAll('[data-jd-view]').forEach(function (el) {
        el.classList.toggle('active', el.getAttribute('data-jd-view') === view);
    });

    try {
        const url = new URL(window.location.href);
        url.searchParams.set('view', view);
        history.replaceState(null, '', url.toString());
        sessionStorage.setItem('jdView', view);
    } catch (err) { /* ignore */ }

    if (!opts.silent && !showTable && vw) {
        try { vw.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (err2) { /* ignore */ }
    } else if (!opts.silent && showTable) {
        const bar = document.getElementById('viewBar');
        if (bar) {
            try { bar.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (err3) { /* ignore */ }
        }
    }
}

// Default view: URL ?view= > filter kelas > tabel
// (tanpa sessionStorage agar ?kelas=&guru= selalu buka Tabel)
(function initJadwalView() {
    let initView = null;
    try {
        const p = new URLSearchParams(window.location.search).get('view');
        if (p === 'table' || p === 'weekly') initView = p;
    } catch (e) { /* ignore */ }
    if (!initView) initView = (FILTER_KELAS > 0) ? 'weekly' : 'table';
    switchView(initView, { silent: true });
})();

// ═══ Table UX: cari + filter hari + scroll shadow + shortcut ═══
(function initTableTools() {
    const search = document.getElementById('jdTableSearch');
    const chips = document.getElementById('jdDayChips');
    const body = document.getElementById('jdTableBody');
    const scrollBox = document.getElementById('jdTableScroll');
    const countEl = document.getElementById('jdResultCount');
    const noMatch = document.getElementById('jdNoMatch');
    if (!body) return;

    let activeDay = '';

    function applyTableFilter() {
        const q = ((search && search.value) || '').toLowerCase().trim();
        const rows = body.querySelectorAll('tr.jd-data-row');
        let shown = 0;
        const dayTotals = {};
        rows.forEach(function (row) {
            const day = row.getAttribute('data-hari') || '';
            const hay = (row.getAttribute('data-search') || '').toLowerCase();
            const okDay = !activeDay || day === activeDay;
            const okQ = !q || hay.indexOf(q) !== -1;
            const show = okDay && okQ;
            row.style.display = show ? '' : 'none';
            if (show) {
                shown++;
                dayTotals[day] = (dayTotals[day] || 0) + 1;
            }
        });
        body.querySelectorAll('tr.jd-day-group').forEach(function (gr) {
            const day = gr.getAttribute('data-day-group') || '';
            const n = dayTotals[day] || 0;
            gr.style.display = n > 0 ? '' : 'none';
            const meta = gr.querySelector('.jd-day-group-meta');
            if (meta) meta.textContent = n + ' jadwal';
        });
        if (countEl) countEl.textContent = String(shown);
        if (noMatch) {
            const emptyRow = body.querySelector('tr.jd-empty-row');
            const hasEmptyState = !!(emptyRow && emptyRow.style.display !== 'none');
            noMatch.style.display = (shown === 0 && !hasEmptyState) ? '' : 'none';
        }
        // Update chip active
        if (chips) {
            chips.querySelectorAll('.jd-chip').forEach(function (c) {
                const d = c.getAttribute('data-day') || '';
                c.classList.toggle('active', d === activeDay);
            });
        }
    }

    if (search) {
        let t = null;
        search.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(applyTableFilter, 120);
        });
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                search.value = '';
                applyTableFilter();
                search.blur();
            }
        });
    }

    if (chips) {
        chips.addEventListener('click', function (e) {
            const btn = e.target.closest('.jd-chip');
            if (!btn || btn.disabled) return;
            activeDay = btn.getAttribute('data-day') || '';
            applyTableFilter();
        });
    }

    // Shortcut: "/" fokus ke pencarian
    document.addEventListener('keydown', function (e) {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
        const tag = (e.target && e.target.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) return;
        const vt = document.getElementById('viewTable');
        if (!vt || vt.style.display === 'none') return;
        if (!search) return;
        e.preventDefault();
        search.focus();
        search.select();
    });

    // Shadow saat scroll tabel
    if (scrollBox) {
        const onScroll = function () {
            scrollBox.classList.toggle('is-scrolled', scrollBox.scrollTop > 4);
        };
        scrollBox.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    applyTableFilter();
})();

// Filter bar sticky + shadow saat scroll
(function initStickyChrome() {
    const filt = document.querySelector('.jd-filter-wrap');
    const bar = document.getElementById('viewBar');
    if (!filt && !bar) return;
    const onScroll = function () {
        const y = window.scrollY || window.pageYOffset || 0;
        if (filt) filt.classList.toggle('is-stuck', y > 120);
        if (bar) bar.classList.toggle('is-stuck', y > 180);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
})();

// Reset form
function resetForm() {
    document.getElementById('edit_id').value = 0;
    document.getElementById('modalTitle').textContent = 'Tambah Jadwal';
    document.getElementById('formJadwal').reset();
    document.getElementById('jam_mulai').value = '';
    document.getElementById('jam_selesai').value = '';
    document.getElementById('conflictAlert').classList.remove('show');
    document.getElementById('btnSave').innerHTML = '<i class="bi bi-check-circle-fill"></i> Simpan';
    const guruSel = document.getElementById('guru_id');
    const guruReqMark = document.getElementById('guruReqMark');
    const guruHelp = document.getElementById('guruHelp');
    guruSel.setAttribute('required', 'required');
    if (guruReqMark) guruReqMark.style.display = '';
    if (guruHelp) guruHelp.style.display = 'none';
    const hariSel = document.getElementById('hari');
    for (let i = 0; i < hariSel.options.length; i++) {
        hariSel.options[i].disabled = false;
    }
}

// Edit jadwal
function editJadwal(data) {
    if (!data || data.id === undefined || data.id === null) {
        showToast('Data jadwal tidak valid', 'danger');
        return;
    }

    document.getElementById('edit_id').value = data.id;
    document.getElementById('modalTitle').textContent = 'Edit Jadwal';
    document.getElementById('hari').value = data.hari || '';
    document.getElementById('rombel_id').value = String(data.rombel_id ?? '');
    document.getElementById('mapel_id').value = String(data.mapel_id ?? '');

    const jm = String(data.jam_mulai || '').substring(0, 5);
    const js = String(data.jam_selesai || '').substring(0, 5);
    document.getElementById('jam_mulai').value = jm;
    document.getElementById('jam_selesai').value = js;

    document.getElementById('ruang').value = data.ruang || '';
    document.getElementById('keterangan').value = data.keterangan || '';
    document.getElementById('conflictAlert').classList.remove('show');
    document.getElementById('btnSave').innerHTML = '<i class="bi bi-check-circle-fill"></i> Update';

    // Setelah mapel dipilih — atur required guru & auto guru sistem
    const mapelId = parseInt(data.mapel_id ?? 0, 10);
    if (mapelId && mapelId === IST_MAPEL_ID) {
        document.getElementById('guru_id').value = IST_GURU_ID ? String(IST_GURU_ID) : '';
        onMapelChange();
    } else if (mapelId && mapelId === APEL_MAPEL_ID) {
        document.getElementById('guru_id').value = APEL_GURU_ID ? String(APEL_GURU_ID) : '';
        if (document.getElementById('hari').value !== 'Senin') {
            document.getElementById('hari').value = 'Senin';
        }
        onMapelChange();
    } else {
        document.getElementById('guru_id').value = String(data.guru_id ?? '');
        onMapelChange();
    }

    const modalEl = document.getElementById('modalTambah');
    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
        modalEl.classList.add('show');
        modalEl.style.display = 'block';
        modalEl.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
    }
}

// Tombol Edit (aman untuk kutip/apostrophe pada nama mapel)
function editJadwalFromBtn(el) {
    try {
        const raw = el.getAttribute('data-jadwal') || '';
        const data = JSON.parse(raw);
        editJadwal(data);
    } catch (err) {
        console.error('Edit jadwal error:', err);
        showToast('Gagal memuat data jadwal untuk diedit', 'danger');
    }
}

// Buka modal Tambah dari sel kosong mingguan (prefill hari + jam + kelas)
function openAddFromCell(payload) {
    resetForm();
    document.getElementById('edit_id').value = 0;
    document.getElementById('modalTitle').textContent = 'Tambah Jadwal';
    document.getElementById('btnSave').innerHTML = '<i class="bi bi-check-circle-fill"></i> Simpan';

    const hari = String(payload.hari || '');
    const jamMulai = String(payload.jam_mulai || '').substring(0, 5);
    const jamSelesai = String(payload.jam_selesai || '').substring(0, 5);
    const rombelId = String(payload.rombel_id || '');

    if (hari) {
        const hariSel = document.getElementById('hari');
        for (let i = 0; i < hariSel.options.length; i++) {
            const o = hariSel.options[i];
            if (!o.value) continue;
            o.disabled = false;
        }
        hariSel.value = hari;
    }
    if (rombelId && rombelId !== '0') {
        document.getElementById('rombel_id').value = rombelId;
    }
    if (jamMulai) document.getElementById('jam_mulai').value = jamMulai;
    if (jamSelesai) document.getElementById('jam_selesai').value = jamSelesai;

    document.getElementById('conflictAlert').classList.remove('show');

    if (hari && jamMulai && jamSelesai && rombelId && rombelId !== '0') {
        checkConflict();
    }

    openJadwalModal();
}

// Klik sel kosong weekly → menu tambah mapel
function openAddFromCellBtn(el) {
    try {
        const raw = el.getAttribute('data-add') || '';
        const data = JSON.parse(raw);
        openAddFromCell(data);
    } catch (err) {
        console.error('Tambah dari sel error:', err);
        resetForm();
        openJadwalModal();
    }
}

function openJadwalModal() {
    const modalEl = document.getElementById('modalTambah');
    if (!modalEl) return;
    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
        modalEl.classList.add('show');
        modalEl.style.display = 'block';
        modalEl.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
    }
}

// Tombol Hapus
function hapusJadwalFromBtn(el) {
    const id = parseInt(el.getAttribute('data-id') || '0', 10);
    const label = el.getAttribute('data-label') || 'jadwal ini';
    hapusJadwal(id, label);
}

// Check conflict (AJAX)
let conflictTimeout;
function onMapelChange() {
    const mapelSel = document.getElementById('mapel_id');
    const guruSel = document.getElementById('guru_id');
    const guruReqMark = document.getElementById('guruReqMark');
    const guruHelp = document.getElementById('guruHelp');
    const hariSel = document.getElementById('hari');
    const opt = mapelSel.options[mapelSel.selectedIndex];
    const isIst = !!(opt && opt.getAttribute('data-ist') === '1');
    const isApel = !!(opt && opt.getAttribute('data-ap') === '1' || opt && opt.getAttribute('data-apel') === '1');
    const special = isIst || isApel;

    if (special) {
        guruSel.removeAttribute('required');
        if (guruReqMark) guruReqMark.style.display = 'none';
        if (guruHelp) {
            guruHelp.style.display = '';
            guruHelp.textContent = isApel
                ? 'Apel/ Pembiasaan Pagi — hanya hari Senin, guru tidak wajib'
                : 'Istirahat — guru tidak wajib';
        }
        if (isIst && IST_GURU_ID) guruSel.value = String(IST_GURU_ID);
        if (isApel && APEL_GURU_ID) guruSel.value = String(APEL_GURU_ID);
        if (isApel) {
            // Apel hanya Senin
            for (let i = 0; i < hariSel.options.length; i++) {
                const o = hariSel.options[i];
                if (!o.value) continue;
                o.disabled = (o.value !== 'Senin');
            }
            if (hariSel.value && hariSel.value !== 'Senin') hariSel.value = 'Senin';
            if (!hariSel.value) hariSel.value = 'Senin';
        } else {
            for (let i = 0; i < hariSel.options.length; i++) {
                hariSel.options[i].disabled = false;
            }
        }
    } else {
        guruSel.setAttribute('required', 'required');
        if (guruReqMark) guruReqMark.style.display = '';
        if (guruHelp) guruHelp.style.display = 'none';
        if (parseInt(guruSel.value, 10) === IST_GURU_ID || parseInt(guruSel.value, 10) === APEL_GURU_ID) {
            guruSel.value = '';
        }
        for (let i = 0; i < hariSel.options.length; i++) {
            hariSel.options[i].disabled = false;
        }
    }
    checkConflict();
}

function getSpecialMapel() {
    // returns 'ist' | 'apel' | null
    const mapelSel = document.getElementById('mapel_id');
    if (!mapelSel) return null;
    const id = parseInt(mapelSel.value, 10);
    if (id && id === IST_MAPEL_ID) return 'ist';
    if (id && id === APEL_MAPEL_ID) return 'apel';
    const opt = mapelSel.options[mapelSel.selectedIndex];
    if (!opt) return null;
    if (opt.getAttribute('data-ist') === '1') return 'ist';
    if (opt.getAttribute('data-apel') === '1' || opt.getAttribute('data-ap') === '1') return 'apel';
    return null;
}

function isIstirahatSelected() {
    return getSpecialMapel() === 'ist';
}

function checkConflict() {
    clearTimeout(conflictTimeout);
    conflictTimeout = setTimeout(_doCheckConflict, 350);
}

function _doCheckConflict() {
    const hari = document.getElementById('hari').value;
    const rombel_id = document.getElementById('rombel_id').value;
    let guru_id = document.getElementById('guru_id').value;
    const mapel_id = document.getElementById('mapel_id').value;
    const jam_mulai = document.getElementById('jam_mulai').value;
    const jam_selesai = document.getElementById('jam_selesai').value;
    const tahun_ajaran_id = document.getElementById('tahun_ajaran_id').value;
    const exclude_id = document.getElementById('edit_id').value;

    const special = getSpecialMapel();
    if (special === 'ist' && IST_GURU_ID) guru_id = String(IST_GURU_ID);
    if (special === 'apel' && APEL_GURU_ID) guru_id = String(APEL_GURU_ID);
    if (!hari || !rombel_id || !guru_id || !jam_mulai || !jam_selesai) return;

    const fd = new FormData();
    fd.append('action', 'check_conflict');
    fd.append('csrf_token', CSRF_TOKEN);
    fd.append('hari', hari);
    fd.append('rombel_id', rombel_id);
    fd.append('guru_id', guru_id);
    fd.append('mapel_id', mapel_id);
    fd.append('jam_mulai', jam_mulai);
    fd.append('jam_selesai', jam_selesai);
    fd.append('tahun_ajaran_id', tahun_ajaran_id);
    fd.append('exclude_id', exclude_id);

    fetch(BASE_URL + '/api/jadwal.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF_TOKEN } })
        .then(r => r.json())
        .then(data => {
            const el = document.getElementById('conflictAlert');
            const msg = document.getElementById('conflictMsg');
            if (data.success && data.has_conflict) {
                msg.innerHTML = data.conflicts.map(c => {
                    const d = document.createElement('div');
                    d.textContent = '⚠️ ' + c.message;
                    return d.outerHTML;
                }).join('');
                el.classList.add('show');
            } else {
                el.classList.remove('show');
            }
        })
        .catch(err => console.error('Conflict check error:', err));
}

// Save jadwal
function saveJadwal(e) {
    if (e) e.preventDefault();
    document.getElementById('conflictAlert').classList.remove('show');

    const hari = document.getElementById('hari').value;
    const rombel_id = document.getElementById('rombel_id').value;
    let guru_id = document.getElementById('guru_id').value;
    const mapel_id = document.getElementById('mapel_id').value;
    const jam_mulai = document.getElementById('jam_mulai').value;
    const jam_selesai = document.getElementById('jam_selesai').value;
    const tahun_ajaran_id = document.getElementById('tahun_ajaran_id').value;
    const ruang = document.getElementById('ruang').value;
    const keterangan = document.getElementById('keterangan').value;
    const edit_id = document.getElementById('edit_id').value;

    const special = getSpecialMapel();
    if (special === 'ist' && IST_GURU_ID) guru_id = String(IST_GURU_ID);
    if (special === 'apel' && APEL_GURU_ID) guru_id = String(APEL_GURU_ID);

    if (special === 'apel' && hari !== 'Senin') {
        showToast('Apel hanya dijadwalkan pada hari Senin', 'warning');
        return false;
    }

    if (!hari || !rombel_id || !mapel_id || !jam_mulai || !jam_selesai || (!special && !guru_id)) {
        showToast(special
            ? 'Harap isi hari, jam mulai/selesai, kelas, dan mapel'
            : 'Harap isi hari, jam mulai/selesai, kelas, mapel, dan guru', 'warning');
        return false;
    }
    if (jam_mulai >= jam_selesai) {
        showToast('Jam selesai harus setelah jam mulai', 'warning');
        return false;
    }

    const btn = document.getElementById('btnSave');
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Menyimpan...';

    const fd = new FormData();
    fd.append('action', 'save');
    fd.append('csrf_token', CSRF_TOKEN);
    fd.append('hari', hari);
    fd.append('rombel_id', rombel_id);
    fd.append('guru_id', guru_id);
    fd.append('mapel_id', mapel_id);
    fd.append('jam_mulai', jam_mulai);
    fd.append('jam_selesai', jam_selesai);
    fd.append('tahun_ajaran_id', tahun_ajaran_id);
    fd.append('ruang', ruang);
    fd.append('keterangan', keterangan);
    fd.append('edit_id', edit_id);

    fetch(BASE_URL + '/api/jadwal.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF_TOKEN } })
        .then(async r => {
            let data = null;
            try {
                data = await r.json();
            } catch (parseErr) {
                const txt = await r.text().catch(() => '');
                console.error('Jadwal save non-JSON:', r.status, txt);
                throw new Error('Server error HTTP ' + r.status);
            }
            return data;
        })
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + (edit_id > 0 ? 'Update' : 'Simpan');

            if (data && data.success) {
                showToast(data.message || 'Jadwal tersimpan', 'success');
                setTimeout(() => location.reload(), 800);
            } else {
                showToast((data && data.error) ? data.error : 'Gagal menyimpan jadwal', 'danger');
            }
        })
        .catch(err => {
            console.error('Save jadwal error:', err);
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + (edit_id > 0 ? 'Update' : 'Simpan');
            showToast(err && err.message ? err.message : 'Terjadi kesalahan jaringan', 'danger');
        });

    return false;
}

// Mode print: weekly = 1 lembar F4 8.5×13in; tabel = jadwal + rekap lembar 2
// Dipakai tombol Cetak DAN Ctrl+P / menu browser
function applyPrintMode() {
    const vt = document.getElementById('viewTable');
    const vw = document.getElementById('viewWeekly');
    const weeklyVisible = !!(vw && vw.style.display !== 'none');
    if (vt && vw) {
        if (weeklyVisible) {
            vt.style.display = 'none';
            vw.style.display = '';
            vw.classList.add('jd-view-shown');
        } else {
            vt.style.display = '';
            vt.classList.add('jd-view-shown');
            vw.style.display = 'none';
            vt.querySelectorAll('.jd-table tbody tr').forEach(function (el) {
                el.style.opacity = '1';
                el.style.animation = 'none';
            });
        }
    }
    const idn = document.querySelector('.jd-weekly-identity');
    if (idn) idn.style.display = weeklyVisible ? 'flex' : 'none';

    document.body.classList.toggle('jd-print-weekly', weeklyVisible);
    document.body.classList.toggle('jd-print-table', !weeklyVisible);

    const recapEl = document.getElementById('rekapJamMengajar');
    if (recapEl) recapEl.style.display = weeklyVisible ? 'none' : '';

    // Skala cetak: jaga 1 lembar F4 landscape tanpa mengecilkan berlebihan
    if (weeklyVisible) {
        const bodyRows = document.querySelectorAll('#viewWeekly .jd-weekly-table tbody tr').length;
        // Kop+thead+TTD ≈ 7 baris setara; sisa tinggi kertas ≈ 18–20 baris @26px
        // zoom 1.0 bila ≤16 baris; 0.92 bila 17–20; 0.84 bila >20
        let zoom = 1;
        if (bodyRows > 20) zoom = 0.84;
        else if (bodyRows > 16) zoom = 0.92;
        document.body.style.setProperty('--jd-print-zoom', String(zoom));
        const zEl = document.getElementById('jd-weekly-zoom-style');
        if (zEl) {
            zEl.textContent = 'body.jd-print-weekly { zoom: ' + zoom + ' !important; }';
        }
    }

    return weeklyVisible;
}

function clearPrintMode() {
    document.body.classList.remove('jd-print-weekly', 'jd-print-table');
    document.body.style.removeProperty('--jd-print-zoom');
    const zEl = document.getElementById('jd-weekly-zoom-style');
    if (zEl) zEl.textContent = '';
    const hero = document.querySelector('.jd-hero');
    const stats = document.querySelector('.jd-stats-float');
    const filt = document.querySelector('.jd-filter-wrap');
    const ph = document.getElementById('printHeader');
    const idn = document.querySelector('.jd-weekly-identity');
    if (hero) hero.style.display = '';
    if (stats) stats.style.display = '';
    if (filt) filt.style.display = '';
    if (ph) ph.style.display = 'none';
    if (idn) idn.style.display = '';
    const vw = document.getElementById('viewWeekly');
    const cur = (vw && vw.style.display !== 'none') ? 'weekly' : 'table';
    switchView(cur, { silent: true });
}

// Ctrl+P / menu cetak browser tetap pakai mode weekly 1 lembar
window.addEventListener('beforeprint', function () { applyPrintMode(); });
window.addEventListener('afterprint', function () { clearPrintMode(); });

// Print jadwal — weekly = 1 lembar; tabel = jadwal + rekap di lembar 2
function printJadwal() {
    const hero = document.querySelector('.jd-hero');
    const stats = document.querySelector('.jd-stats-float');
    const filt = document.querySelector('.jd-filter-wrap');
    if (hero) hero.style.display = 'none';
    if (stats) stats.style.display = 'none';
    if (filt) filt.style.display = 'none';
    const ph = document.getElementById('printHeader');
    if (ph) ph.style.display = 'none';

    applyPrintMode();
    window.print();

    setTimeout(() => { clearPrintMode(); }, 500);
}

// Hapus jadwal
function hapusJadwal(id, nama) {
    if (!confirm('Yakin hapus jadwal "' + nama + '"?')) return;

    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('csrf_token', CSRF_TOKEN);

    fetch(BASE_URL + '/api/jadwal.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF_TOKEN } })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                setTimeout(() => location.reload(), 800);
            } else {
                showToast(data.error, 'danger');
            }
        })
        .catch(err => showToast('Gagal menghapus jadwal', 'danger'));
}

// Hapus semua jadwal (admin) — hormati filter kelas/guru jika aktif
function hapusSemuaJadwal() {
    if (!IS_ADMIN) return;
    let scope = 'SELURUH jadwal TA ' + TA_NAMA;
    if (FILTER_KELAS > 0 || FILTER_GURU > 0) {
        const parts = [];
        if (FILTER_KELAS > 0) {
            const sel = document.querySelector('select[name="kelas"], #filterKelas, select.filter-kelas');
            const label = sel && sel.selectedOptions[0] ? sel.selectedOptions[0].textContent.trim() : 'kelas #' + FILTER_KELAS;
            parts.push('kelas ' + label);
        }
        if (FILTER_GURU > 0) {
            const sel = document.querySelector('select[name="guru"], #filterGuru, select.filter-guru');
            const label = sel && sel.selectedOptions[0] ? sel.selectedOptions[0].textContent.trim() : 'guru #' + FILTER_GURU;
            parts.push('guru ' + label);
        }
        scope = parts.join(' / ') + ' (filter aktif)';
    }
    const msg = 'Yakin HAPUS SEMUA jadwal?\n\n' + scope +
        '\n\nBackup otomatis disimpan di folder _private.' +
        '\nAksi ini hanya untuk admin.';
    if (!confirm(msg)) return;

    if (!confirm('Konfirmasi TERAKHIR: hapus jadwal pada ' + scope + '?')) return;

    const fd = new FormData();
    fd.append('action', 'delete_all');
    fd.append('tahun_ajaran_id', TA_ID);
    if (FILTER_KELAS > 0) fd.append('rombel_id', FILTER_KELAS);
    if (FILTER_GURU > 0) fd.append('guru_id', FILTER_GURU);
    fd.append('csrf_token', CSRF_TOKEN);

    showToast('Menghapus jadwal...', 'info');
    fetch(BASE_URL + '/api/jadwal.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF_TOKEN } })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast(data.message + (data.backup ? ' (backup: ' + data.backup + ')' : ''), 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(data.error, 'danger');
            }
        })
        .catch(err => showToast('Gagal menghapus semua jadwal', 'danger'));
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
