<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once dirname(__DIR__) . '/config/database.php';
mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    fwrite(STDERR, "Database connection failed\n");
    exit(1);
}

// erapor_user intentionally has no ALTER. Retry with local root only if configured
// in environment variables or .env (MYSQL_ROOT_PASSWORD etc). Never brute-force credentials.
$rootPasswords = [];
foreach (['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'] as $key) {
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        $rootPasswords[] = $value;
    }
}
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    // Parse manual per baris — parse_ini_file gagal pada komentar '#' dengan '(' di .env ini.
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
        $eq = strpos($line, '=');
        if ($eq === false) continue;
        $key = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));
        if (in_array($key, ['MYSQL_ROOT_PASSWORD', 'DB_ROOT_PASS', 'MYSQL_PASS'], true)
            && !in_array($value, $rootPasswords, true)) {
            // Nilai kosong di .env = root password kosong eksplisit (XAMPP lokal).
            $rootPasswords[] = $value;
        }
    }
}
foreach ($rootPasswords as $rootPassword) {
    $rootConn = @new mysqli(DB_HOST, 'root', $rootPassword, DB_NAME, DB_PORT);
    if (!$rootConn->connect_error) {
        $conn->close();
        $conn = $rootConn;
        break;
    }
}

$columns = [
    'status_keluarga' => 'VARCHAR(30) NULL AFTER agama',
    'anak_ke' => 'TINYINT UNSIGNED NULL AFTER status_keluarga',
    'sekolah_asal' => 'VARCHAR(150) NULL AFTER anak_ke',
    'tanggal_diterima' => 'DATE NULL AFTER sekolah_asal',
    'diterima_kelas' => 'VARCHAR(30) NULL AFTER tanggal_diterima',
    'nama_ayah' => 'VARCHAR(100) NULL AFTER nama_ortu',
    'nama_ibu' => 'VARCHAR(100) NULL AFTER nama_ayah',
    'pekerjaan_ayah' => 'VARCHAR(100) NULL AFTER nama_ibu',
    'pekerjaan_ibu' => 'VARCHAR(100) NULL AFTER pekerjaan_ayah',
    'alamat_ortu' => 'TEXT NULL AFTER alamat',
    'nik' => 'VARCHAR(20) NULL AFTER nisn',
    'nama_panggilan' => 'VARCHAR(100) NULL AFTER nama_lengkap',
    'nipd' => 'VARCHAR(30) NULL AFTER nis',
    'nomor_kk' => 'VARCHAR(20) NULL AFTER nik',
    'nik_ayah' => 'VARCHAR(20) NULL AFTER nama_ayah',
    'nik_ibu' => 'VARCHAR(20) NULL AFTER nama_ibu',
    'nama_wali' => 'VARCHAR(100) NULL AFTER pekerjaan_ibu',
    'nik_wali' => 'VARCHAR(20) NULL AFTER nama_wali',
    'pekerjaan_wali' => 'VARCHAR(100) NULL AFTER nik_wali',
    'no_hp_wali' => 'VARCHAR(20) NULL AFTER pekerjaan_wali',
    'rt' => 'VARCHAR(5) NULL AFTER alamat',
    'rw' => 'VARCHAR(5) NULL AFTER rt',
    'desa_kelurahan' => 'VARCHAR(100) NULL AFTER rw',
    'kecamatan' => 'VARCHAR(100) NULL AFTER desa_kelurahan',
    'kabupaten_kota' => 'VARCHAR(100) NULL AFTER kecamatan',
    'provinsi' => 'VARCHAR(100) NULL AFTER kabupaten_kota',
    'kode_pos' => 'VARCHAR(10) NULL AFTER provinsi',
    'foto' => 'VARCHAR(255) NULL AFTER kode_pos',
];

foreach ($columns as $name => $definition) {
    $nameSql = $conn->real_escape_string($name);
    $check = $conn->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'siswa' AND column_name = '$nameSql' LIMIT 1");
    if (!$check || !$check->fetch_row()) {
        if (!$conn->query("ALTER TABLE siswa ADD COLUMN `$name` $definition")) {
            fwrite(STDERR, "Failed adding $name: {$conn->error}\n");
            exit(1);
        }
        echo "Added $name\n";
    } else {
        echo "Exists $name\n";
    }
}

$conn->close();
echo "Migration complete\n";
