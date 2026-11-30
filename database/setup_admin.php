<?php
/**
 * Setup admin account
 * Akses: admin login — reset/buat akun hanya via POST + CSRF
 * (Jalur web juga terblokir database/.htaccess; file ini defense-in-depth.)
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

echo "<h2>Setup Admin Account</h2>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cek = $conn->query("SELECT id FROM users WHERE username = 'admin'");
    $new_password = bin2hex(random_bytes(12));
    $hash = password_hash($new_password, PASSWORD_DEFAULT);
    if ($cek->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE users SET password = ?, role = 'admin', status = 'aktif' WHERE username = 'admin'");
        $action = 'reset';
    } else {
        $stmt = $conn->prepare("INSERT INTO users (username, password, role, nama_lengkap, status) VALUES ('admin', ?, 'admin', 'Administrator', 'aktif')");
        $action = 'create';
    }
    $stmt->bind_param("s", $hash);
    $stmt->execute();
    $stmt->close();
    audit_log($conn, 'ADMIN_SETUP', $action === 'reset' ? 'Password admin direset' : 'Akun admin dibuat');
    echo "<p style='color:green;'>" . ($action === 'reset' ? 'Password admin berhasil direset!' : 'Akun admin berhasil dibuat!') . "</p>";
    echo "<p><strong>Password baru:</strong> <code>" . htmlspecialchars($new_password) . "</code></p>";
    echo "<p style='color:red;'><strong>Penting:</strong> Simpan password ini dan login segera. Password tidak akan ditampilkan lagi.</p>";
} else {
    $cek = $conn->query("SELECT id FROM users WHERE username = 'admin'");
    $isReset = $cek->num_rows > 0;
    echo "<form method='post' style='max-width:480px;'>";
    echo csrf_field();
    echo "<p>Anda akan <strong>" . ($isReset ? 'mereset password' : 'membuat akun') . " admin</strong> dengan password random baru.</p>";
    echo "<button type='submit' class='btn btn-danger'>" . ($isReset ? 'Reset Password Admin' : 'Buat Akun Admin') . "</button>";
    echo "</form>";
}

$user_count = $conn->query("SELECT COUNT(*) as total FROM users")->fetch_assoc()['total'];
echo "<p><strong>Total Users:</strong> " . (int)$user_count . "</p>";
echo "<p><a href='" . base_url('/index.php') . "'>&#8592; Kembali ke Dashboard</a></p>";
