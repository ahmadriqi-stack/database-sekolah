<?php
/**
 * Skema PSTS — dipanggil dari halaman psts.
 * Cek information_schema dulu; CREATE hanya jika tabel belum ada.
 * Skema kanonik: database/create_psts_table.sql
 */
function ensure_psts_tables($conn) {
    static $done = false;
    if ($done || !$conn) return;
    $done = true;

    $exists = function ($conn, $table) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($row['c'] ?? 0) > 0;
    };

    if (!$exists($conn, 'psts')) {
        $conn->query("CREATE TABLE IF NOT EXISTS psts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            jabatan_id INT NOT NULL,
            rombel_id INT NOT NULL,
            tahun_ajaran_id INT DEFAULT NULL,
            sumatif_harian_1 DECIMAL(5,2) DEFAULT 0,
            sumatif_harian_2 DECIMAL(5,2) DEFAULT 0,
            psts DECIMAL(5,2) DEFAULT 0,
            rata_rata_kelas DECIMAL(5,2) DEFAULT 0,
            kktp DECIMAL(5,2) DEFAULT 75,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE,
            FOREIGN KEY (jabatan_id) REFERENCES jabatan(id) ON DELETE CASCADE,
            FOREIGN KEY (rombel_id) REFERENCES rombel(id) ON DELETE CASCADE,
            UNIQUE KEY unique_psts (siswa_id, jabatan_id, tahun_ajaran_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    if (!$exists($conn, 'psts_detail')) {
        $conn->query("CREATE TABLE IF NOT EXISTS psts_detail (
            id INT AUTO_INCREMENT PRIMARY KEY,
            siswa_id INT NOT NULL,
            tahun_ajaran_id INT DEFAULT NULL,
            capaian_materi VARCHAR(255) DEFAULT NULL,
            hafalan_terakhir VARCHAR(255) DEFAULT NULL,
            sakit INT DEFAULT 0,
            izin INT DEFAULT 0,
            tanpa_keterangan INT DEFAULT 0,
            catatan_walas TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE,
            UNIQUE KEY unique_psts_detail (siswa_id, tahun_ajaran_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}
