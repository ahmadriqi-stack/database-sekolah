<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * List / hapus mapel (jabatan) berdasarkan kode — CLI saja.
 *
 * Jalankan:
 *   php tools/list_jabatan_kode.php
 *   php tools/list_jabatan_kode.php --kode 001
 *   php tools/list_jabatan_kode.php --hapus 001
 *
 * Catatan: --hapus butuh konfirmasi eksplisit; cek dulu nilai & capaian terkait.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
require_once $root . '/config/database.php';

$args = array_slice($argv ?? [], 1);
$aksi = 'list';
$targetKode = '';
foreach ($args as $a) {
    if ($a === '--hapus') $aksi = 'hapus';
    elseif ($a === '--kode') $aksi = 'kode';
    elseif (strpos($a, '--kode=') === 0) { $aksi = 'kode'; $targetKode = substr($a, 7); }
    elseif (strpos($a, '--hapus=') === 0) { $aksi = 'hapus'; $targetKode = substr($a, 8); }
    elseif ($aksi === 'kode' && $targetKode === '' && $a !== '--hapus') $targetKode = $a;
    elseif ($aksi === 'hapus' && $targetKode === '' && strpos($a, '--') !== 0) $targetKode = $a;
}

echo "DB: " . DB_NAME . "@" . DB_HOST . ":" . DB_PORT . " user=" . DB_USER . "\n";
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    echo "CONNECT FAIL: " . $conn->connect_error . "\n";
    exit(1);
}
$conn->set_charset('utf8mb4');

echo "\n--- semua jabatan (kode numerik ditandai *) ---\n";
$all = $conn->query("SELECT id, kode, nama_jabatan, jenis, urutan FROM jabatan ORDER BY urutan ASC, id ASC");
$numeric = [];
while ($r = $all->fetch_assoc()) {
    $isNum = (bool)preg_match('/^\d+$/', (string)$r['kode']);
    if ($isNum) $numeric[] = $r;
    echo sprintf(
        "%s id=%s kode=%-12s jenis=%-10s %s\n",
        $isNum ? '*' : ' ',
        $r['id'],
        $r['kode'],
        $r['jenis'] ?? '',
        $r['nama_jabatan']
    );
}

if ($aksi === 'list') {
    echo "\nKode numerik: " . (count($numeric) ? count($numeric) : 0) . "\n";
    if ($numeric) {
        echo "Hapus salah satu: php tools/list_jabatan_kode.php --hapus <kode>\n";
    }
    echo "Selesai.\n";
    exit(0);
}

if ($targetKode === '') {
    echo "Butuh --kode <kode> atau --hapus <kode>\n";
    exit(1);
}

$targetKode = trim($targetKode);
$st = $conn->prepare("SELECT id, kode, nama_jabatan FROM jabatan WHERE kode=?");
$st->bind_param("s", $targetKode);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();
if (!$row) {
    echo "Jabatan dengan kode '$targetKode' tidak ditemukan.\n";
    exit(1);
}
$jid = (int)$row['id'];
echo "\nTarget: id=$jid kode={$row['kode']} nama={$row['nama_jabatan']}\n";

// Cek pemakaian
$guna = [];
foreach ([
    'nilai' => "SELECT COUNT(*) c FROM nilai WHERE jabatan_id=$jid",
    'guru_mapel' => "SELECT COUNT(*) c FROM guru_mapel WHERE jabatan_id=$jid",
    'capaian_pembelajaran' => "SELECT COUNT(*) c FROM capaian_pembelajaran WHERE jabatan_id=$jid",
] as $t => $sql) {
    $q = $conn->query($sql);
    $c = $q ? (int)$q->fetch_assoc()['c'] : -1;
    if ($c > 0) $guna[$t] = $c;
    echo "  $t: $c\n";
}

if ($aksi === 'kode') {
    echo "\nGunakan --hapus $targetKode untuk menghapus (jika yakin).\n";
    exit(0);
}

// --hapus
if (!empty($guna)) {
    echo "\nMasih ada data terkait (nilai/guru_mapel/capaian). Tidak dihapus otomatis.\n";
    echo "Hapus manual di UI: pages/jabatan/ atau setelah data dibersihkan.\n";
    echo "Jika yakin paksa via root/phpMyAdmin (ops):\n";
    echo "  DELETE FROM capaian_pembelajaran WHERE jabatan_id=$jid;\n";
    echo "  DELETE FROM nilai WHERE jabatan_id=$jid;\n";
    echo "  DELETE FROM guru_mapel WHERE jabatan_id=$jid;\n";
    echo "  DELETE FROM jabatan WHERE id=$jid;\n";
    exit(2);
}

if (in_array('--force', $args, true)) {
    $st = $conn->prepare("DELETE FROM jabatan WHERE id=?");
    $st->bind_param("i", $jid);
    if ($st->execute()) {
        echo "✓ Jabatan id=$jid (kode $targetKode) dihapus.\n";
    } else {
        echo "✗ Gagal hapus: " . $conn->error . "\n";
        echo "Mungkin butuh hak DELETE — jalankan via phpMyAdmin / root.\n";
        exit(1);
    }
    $st->close();
} else {
    echo "\nTidak ada data terkait. Jalankan lagi dengan --force untuk menghapus:\n";
    echo "  php tools/list_jabatan_kode.php --hapus $targetKode --force\n";
}

echo "Selesai.\n";
exit(0);
