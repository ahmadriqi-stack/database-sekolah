<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Salin kalender (tanggal + status + keterangan + pertemuan) dari ekskul sumber
 * ke ekskul tujuan pada tahun ajaran yang sama.
 *
 * Contoh:
 *   php D:\htdocs\siswa\tools\sync_ekskul_jadwal.php 1 2 6
 *   php D:\htdocs\siswa\tools\sync_ekskul_jadwal.php 1 2 6 --replace
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
require_once $root . '/config/database.php';
require_once $root . '/includes/ekskul_schema.php';

$srcId = (int)($argv[1] ?? 1);
$tgtId = (int)($argv[2] ?? 2);
$taId = (int)($argv[3] ?? 0);
$replace = in_array('--replace', $argv, true) || in_array('-r', $argv, true);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (Throwable $e) {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    } catch (Throwable $e2) {
        fwrite(STDERR, "Koneksi DB gagal: " . $e2->getMessage() . "\n");
        exit(1);
    }
}
if ($conn->connect_error) {
    fwrite(STDERR, "Koneksi DB gagal: " . $conn->connect_error . "\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

if ($taId <= 0) {
    $res = $conn->query("SELECT id FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    $taId = (int)($row['id'] ?? 0);
}
if ($taId <= 0) {
    fwrite(STDERR, "ta_id tidak valid.\n");
    exit(1);
}

$nama = function ($id) use ($conn) {
    $st = $conn->prepare("SELECT nama FROM ekskul WHERE id=? LIMIT 1");
    $st->bind_param('i', $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r['nama'] ?? ('id=' . $id);
};

$srcNama = $nama($srcId);
$tgtNama = $nama($tgtId);
echo "Sumber : [$srcId] $srcNama\n";
echo "Tujuan : [$tgtId] $tgtNama\n";
echo "TA     : $taId\n";
echo "Mode   : " . ($replace ? 'replace (timpa baris tujuan)' : 'merge (isi yang kurang, update yang sama tanggal)') . "\n";

// Pastikan tabel jadwal ada
eskkul_force_ensure($conn);
if (!eskkul_ready($conn)) {
    fwrite(STDERR, "Tabel ekskul belum siap.\n");
    exit(1);
}

// Ambil jadwal sumber
$srcRows = [];
$stmt = $conn->prepare(
    "SELECT tanggal, status, keterangan, pertemuan, semester
     FROM ekskul_jadwal
     WHERE ekskul_id=? AND tahun_ajaran_id=?
     ORDER BY tanggal ASC"
);
$stmt->bind_param('ii', $srcId, $taId);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $srcRows[$r['tanggal']] = $r;
}
$stmt->close();
echo "Baris sumber: " . count($srcRows) . "\n";
if (!$srcRows) {
    fwrite(STDERR, "Tidak ada jadwal di ekskul sumber untuk TA ini. Generate dulu di Panahan.\n");
    exit(1);
}

// Baris tujuan
$tgtRows = [];
$stmt = $conn->prepare(
    "SELECT id, tanggal, status, keterangan, pertemuan
     FROM ekskul_jadwal
     WHERE ekskul_id=? AND tahun_ajaran_id=?"
);
$stmt->bind_param('ii', $tgtId, $taId);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $tgtRows[$r['tanggal']] = $r;
}
$stmt->close();
echo "Baris tujuan (sebelum): " . count($tgtRows) . "\n";

if ($replace && $tgtRows) {
    $del = $conn->prepare("DELETE FROM ekskul_jadwal WHERE ekskul_id=? AND tahun_ajaran_id=?");
    $del->bind_param('ii', $tgtId, $taId);
    $del->execute();
    $del->close();
    echo "Baris tujuan dihapus (replace).\n";
    $tgtRows = [];
}

$ins = $conn->prepare(
    "INSERT INTO ekskul_jadwal (ekskul_id, tanggal, status, keterangan, pertemuan, tahun_ajaran_id, semester)
     VALUES (?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
       status=VALUES(status),
       keterangan=VALUES(keterangan),
       pertemuan=VALUES(pertemuan),
       semester=VALUES(semester)"
);
$upd = $conn->prepare(
    "UPDATE ekskul_jadwal SET status=?, keterangan=?, pertemuan=?
     WHERE ekskul_id=? AND tahun_ajaran_id=? AND tanggal=?"
);

$added = 0;
$updated = 0;
foreach ($srcRows as $tgl => $s) {
    $status = $s['status'] ?? 'belum_mulai';
    $ket = $s['keterangan'] ?? '';
    $pert = (int)($s['pertemuan'] ?? 0);
    $sem = $s['semester'] ?? null;
    if ($sem === null || $sem === '') {
        $bulan = (int)date('n', strtotime($tgl));
        // TA sekolah: Ganjil Ags–Des, Genap Jan–Jun
        $sem = ($bulan >= 8 || $bulan === 7) ? 'Ganjil' : 'Genap';
    }
    if (isset($tgtRows[$tgl])) {
        $upd->bind_param('ssiiis', $status, $ket, $pert, $tgtId, $taId, $tgl);
        if ($upd->execute()) $updated++;
    } else {
        $ok = false;
        if ($ins->bind_param('isssiss', $tgtId, $tgl, $status, $ket, $pert, $taId, $sem)
            && $ins->execute()) {
            $added++;
            $ok = true;
        }
        if (!$ok) {
            $ins2 = $conn->prepare(
                "INSERT INTO ekskul_jadwal (ekskul_id, tanggal, status, keterangan, pertemuan, tahun_ajaran_id)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $ins2->bind_param('isssii', $tgtId, $tgl, $status, $ket, $pert, $taId);
            if ($ins2->execute()) $added++;
            else echo "  gagal insert $tgl: " . $conn->error . "\n";
            $ins2->close();
        }
    }
}
$ins->close();
$upd->close();

echo "Insert baru: $added\n";
echo "Update: $updated\n";

// Ringkasan tujuan
$res = $conn->query(
    "SELECT status, COUNT(*) c FROM ekskul_jadwal
     WHERE ekskul_id=" . (int)$tgtId . " AND tahun_ajaran_id=" . (int)$taId .
     " GROUP BY status"
);
echo "Rekap tujuan:\n";
while ($r = $res->fetch_assoc()) {
    echo "  {$r['status']}: {$r['c']}\n";
}

// Contoh 3 baris pertama
$res = $conn->query(
    "SELECT tanggal, status, keterangan, pertemuan FROM ekskul_jadwal
     WHERE ekskul_id=" . (int)$tgtId . " AND tahun_ajaran_id=" . (int)$taId .
     " ORDER BY tanggal ASC LIMIT 3"
);
echo "Contoh:\n";
while ($r = $res->fetch_assoc()) {
    echo "  {$r['tanggal']} | {$r['status']} | {$r['keterangan']} | pert {$r['pertemuan']}\n";
}

$conn->close();
echo "Selesai. Buka kalender ekskul $tgtNama.\n";
