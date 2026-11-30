<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
/**
 * Update jam ekskul (sekali pakai).
 * Contoh: php D:\htdocs\siswa\tools\update_ekskul_jam.php 1 09:45 10:45
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$root = dirname(__DIR__);
require_once $root . '/config/database.php';

$id = (int)($argv[1] ?? 1);
$mulai = trim($argv[2] ?? '09:45');
$selesai = trim($argv[3] ?? '10:45');

// Normalisasi 09.45 → 09:45
$norm = function ($t) {
    $t = str_replace('.', ':', trim($t));
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $t, $m)) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    return $t;
};
$mulai = $norm($mulai);
$selesai = $norm($selesai);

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

$cek = $conn->prepare("SELECT id, nama, jam_mulai, jam_selesai FROM ekskul WHERE id=? LIMIT 1");
if (!$cek) {
    fwrite(STDERR, "Prepare SELECT gagal: " . $conn->error . "\n");
    fwrite(STDERR, "Tabel ekskul belum ada. Install skema dulu.\n");
    exit(1);
}
$cek->bind_param('i', $id);
$cek->execute();
$res = $cek->get_result();
$row = $res ? $res->fetch_assoc() : null;
$cek->close();
if (!$row) {
    fwrite(STDERR, "Ekskul id=$id tidak ditemukan.\n");
    exit(1);
}

echo "Sebelum: {$row['nama']} | {$row['jam_mulai']} - {$row['jam_selesai']}\n";

$stmt = $conn->prepare("UPDATE ekskul SET jam_mulai=?, jam_selesai=? WHERE id=?");
if (!$stmt) {
    fwrite(STDERR, "Prepare UPDATE gagal: " . $conn->error . "\n");
    exit(1);
}
$stmt->bind_param('ssi', $mulai, $selesai, $id);
if (!$stmt->execute()) {
    fwrite(STDERR, "UPDATE gagal: " . $stmt->error . "\n");
    exit(1);
}
$stmt->close();

$cek2 = $conn->prepare("SELECT nama, jam_mulai, jam_selesai FROM ekskul WHERE id=? LIMIT 1");
$cek2->bind_param('i', $id);
$cek2->execute();
$row2 = $cek2->get_result()->fetch_assoc();
$cek2->close();

echo "Sesudah: {$row2['nama']} | {$row2['jam_mulai']} - {$row2['jam_selesai']}\n";
echo "Selesai. Refresh halaman kalender.\n";
$conn->close();
