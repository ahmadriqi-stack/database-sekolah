<?php
/**
 * Buat akun login untuk semua guru
 * CLI ONLY — jangan diekspos via web (menampilkan password di terminal).
 * Jalankan: php database/buat_akun_guru.php
 *
 * Setiap guru mendapat password random unik.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

echo "<h2>Pembuatan Akun Login Guru</h2>";

// Ambil semua guru aktif yang belum punya akun
$guru_list = $conn->query("
    SELECT g.id, g.nama_lengkap, g.nip
    FROM guru g
    LEFT JOIN users u ON u.referensi_id = g.id AND u.role = 'guru'
    WHERE u.id IS NULL AND g.status = 'aktif'
    ORDER BY g.nama_lengkap
");

$count = 0;

echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse:collapse;'>";
echo "<tr style='background:#22c55e; color:#fff;'><th>No</th><th>Nama</th><th>NIP</th><th>Username</th><th>Password</th><th>Status</th></tr>";

while ($g = $guru_list->fetch_assoc()) {
    // Generate username dari nama
    $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $g['nama_lengkap']));
    if (strlen($username) > 20) $username = substr($username, 0, 20);

    // Cek username unik
    $cek_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $cek_stmt->bind_param("s", $username);
    $cek_stmt->execute();
    $cek = $cek_stmt->get_result();
    $cek_stmt->close();
    if ($cek->num_rows > 0) {
        $username = $username . $g['id'];
    }

    // Generate random password per akun (16 char hex)
    $random_password = strtoupper(bin2hex(random_bytes(8)));
    $hash = password_hash($random_password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare("INSERT INTO users (username, password, role, referensi_id, nama_lengkap, status) VALUES (?, ?, 'guru', ?, ?, 'aktif')");
    $stmt->bind_param("ssis", $username, $hash, $g['id'], $g['nama_lengkap']);

    if ($stmt->execute()) {
        $count++;
        $bg = $count % 2 == 0 ? '#f9f9f9' : '#fff';
        echo "<tr style='background:$bg;'>";
        echo "<td>$count</td>";
        echo "<td><strong>" . htmlspecialchars($g['nama_lengkap']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($g['nip'] ?? '-') . "</td>";
        echo "<td><code>$username</code></td>";
        echo "<td><code>$random_password</code></td>";
        echo "<td style='color:green;'>✓ Berhasil</td>";
        echo "</tr>";
    } else {
        echo "<tr style='background:#fee2e2;'>";
        echo "<td>-</td>";
        echo "<td>" . htmlspecialchars($g['nama_lengkap']) . "</td>";
        echo "<td colspan='3'>Gagal: " . $conn->error . "</td>";
        echo "<td style='color:red;'>✗ Gagal</td>";
        echo "</tr>";
    }
    $stmt->close();
}

echo "</table>";

// Tampilkan juga guru yang sudah punya akun
$ada_akun = $conn->query("
    SELECT u.nama_lengkap, u.username, g.nip
    FROM users u
    LEFT JOIN guru g ON u.referensi_id = g.id
    WHERE u.role = 'guru'
    ORDER BY u.nama_lengkap
");

if ($ada_akun->num_rows > 0) {
    echo "<h3>Akun Guru yang Sudah Ada:</h3>";
    echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse:collapse;'>";
    echo "<tr style='background:#60a5fa; color:#fff;'><th>No</th><th>Nama</th><th>NIP</th><th>Username</th></tr>";
    $no = 1;
    while ($row = $ada_akun->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $no . "</td>";
        $no++;
        echo "<td>" . htmlspecialchars($row['nama_lengkap']) . "</td>";
        echo "<td>" . htmlspecialchars($row['nip'] ?? '-') . "</td>";
        echo "<td><code>" . htmlspecialchars($row['username']) . "</code></td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<hr>";
echo "<p style='color:green; font-weight:bold;'>✓ Selesai! $count akun baru dibuat.</p>";
echo "<p style='font-size:0.9em; color:#666;'>⚠️ Password unik per akun ditampilkan di tabel. Catat sebelum menutup halaman.</p>";
echo "<p><a href='" . base_url('/login.php') . "'>← Login Sekarang</a></p>";
