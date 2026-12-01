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
