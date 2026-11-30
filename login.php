<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/includes/helpers.php';

// Jika sudah login, redirect ke dashboard
if (is_logged_in()) {
    redirect(base_url('/index.php'));
}

$error = '';
$maxAttempts = 5;
$lockoutTime = 900; // 15 menit dalam detik

// ── Rate limiting via database (anti brute force) ──
function get_login_attempts($conn, $ip, $usernameHash) {
    $stmt = $conn->prepare("SELECT attempts, last_attempt, locked_until FROM login_attempts WHERE ip_address = ? AND username_hash = ?");
    $stmt->bind_param("ss", $ip, $usernameHash);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row;
}

function increment_login_attempts($conn, $ip, $usernameHash) {
    $stmt = $conn->prepare("INSERT INTO login_attempts (ip_address, username_hash, attempts, last_attempt, locked_until) VALUES (?, ?, 1, NOW(), NULL) ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()");
    $stmt->bind_param("ss", $ip, $usernameHash);
    $stmt->execute();
    $stmt->close();
}

function reset_login_attempts($conn, $ip, $usernameHash) {
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE ip_address = ? AND username_hash = ?");
    $stmt->bind_param("ss", $ip, $usernameHash);
    $stmt->execute();
    $stmt->close();
}

function lock_account($conn, $ip, $usernameHash, $lockoutTime) {
    $lockedUntil = date('Y-m-d H:i:s', time() + $lockoutTime);
    $stmt = $conn->prepare("UPDATE login_attempts SET locked_until = ? WHERE ip_address = ? AND username_hash = ?");
    $stmt->bind_param("sss", $lockedUntil, $ip, $usernameHash);
    $stmt->execute();
    $stmt->close();
}

// Proses login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $ip = get_client_ip();
    $usernameHash = hash('sha256', strtolower($username));

    // Coba ambil data rate limit dari DB
    $attemptData = null;
    try {
        $attemptData = get_login_attempts($conn, $ip, $usernameHash);
    } catch (Throwable $e) {
        // Tabel belum ada — fallback ke session-based
        error_log("login_attempts table missing, falling back to session: " . $e->getMessage());
    }

    if ($attemptData) {
        // Cek apakah terkunci
        if ($attemptData['locked_until'] && strtotime($attemptData['locked_until']) > time()) {
            $remainingTime = strtotime($attemptData['locked_until']) - time();
            $error = "Terlalu banyak percobaan gagal. Silakan coba lagi dalam " . ceil($remainingTime / 60) . " menit.";
        } elseif ($attemptData['attempts'] >= $maxAttempts && (time() - strtotime($attemptData['last_attempt'])) < $lockoutTime) {
            // Counter sudah capai max tapi locked_until belum di-set
            lock_account($conn, $ip, $usernameHash, $lockoutTime);
            $error = "Terlalu banyak percobaan gagal. Silakan coba lagi dalam " . ceil($lockoutTime / 60) . " menit.";
        } elseif (empty($username) || empty($password)) {
            $error = 'Username dan password harus diisi!';
        } else {
            $stmt = $conn->prepare("SELECT id, username, password, role, nama_lengkap, status FROM users WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                if ($user['status'] !== 'aktif') {
                    // Pesan generik sama dengan salah password — cegah user enumeration
                    $error = 'Username atau password salah!';
                } elseif (password_verify($password, $user['password'])) {
                    // Login berhasil - reset percobaan
                    reset_login_attempts($conn, $ip, $usernameHash);

                    // Regenerate session ID untuk mencegah session fixation
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_username'] = $user['username'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_nama'] = $user['nama_lengkap'];

                    // Update last login
                    $stmt2 = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $stmt2->bind_param("i", $user['id']);
                    $stmt2->execute();
                    $stmt2->close();

                    // Audit log login
                    audit_log($conn, 'LOGIN', 'User: ' . $username . ' (ID: ' . $user['id'] . ')');
                    wa_notify('LOGIN', "User: $username (ID: {$user['id']})");

                    // Sinkronkan logo sekolah sekali saat login sukses (bukan di GET)
                    try {
                        if (file_exists(__DIR__ . '/LOGO.png')) {
                            $ls = $conn->query("SELECT id, logo FROM sekolah LIMIT 1")->fetch_assoc();
                            if ($ls && ($ls['logo'] ?? '') !== 'LOGO.png') {
                                $conn->query("UPDATE sekolah SET logo = 'LOGO.png' WHERE id = " . intval($ls['id']));
                            }
                        }
                    } catch (Throwable $e) {}

                    redirect(base_url('/index.php'));
                } else {
                    increment_login_attempts($conn, $ip, $usernameHash);
                    $error = 'Username atau password salah!';
                }
            } else {
                increment_login_attempts($conn, $ip, $usernameHash);
                $error = 'Username atau password salah!'; // Pesan umum untuk mencegah user enumeration
            }
            $stmt->close();
        }
    } else {
        // Fallback: session-based rate limiting (jika tabel login_attempts belum ada)
        $sessionKey = 'login_attempts_' . md5($username . $ip);
        if (!isset($_SESSION[$sessionKey])) {
            $_SESSION[$sessionKey] = ['count' => 0, 'last_attempt' => 0];
        }
        $attempts = &$_SESSION[$sessionKey];

        if ($attempts['count'] >= $maxAttempts && (time() - $attempts['last_attempt']) < $lockoutTime) {
            $remainingTime = $lockoutTime - (time() - $attempts['last_attempt']);
            $error = "Terlalu banyak percobaan gagal. Silakan coba lagi dalam " . ceil($remainingTime / 60) . " menit.";
        } elseif (empty($username) || empty($password)) {
            $error = 'Username dan password harus diisi!';
        } else {
            $stmt = $conn->prepare("SELECT id, username, password, role, nama_lengkap, status FROM users WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                if ($user['status'] !== 'aktif') {
                    // Pesan generik sama dengan salah password — cegah user enumeration
                    $error = 'Username atau password salah!';
                } elseif (password_verify($password, $user['password'])) {
                    unset($_SESSION[$sessionKey]);
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_username'] = $user['username'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_nama'] = $user['nama_lengkap'];

                    // Sinkronkan logo ke DB sekali saat login sukses (bukan di GET)
                    try {
                        if (file_exists(__DIR__ . '/LOGO.png')) {
                            $ls = $conn->query("SELECT id, logo FROM sekolah LIMIT 1")->fetch_assoc();
                            if ($ls && ($ls['logo'] ?? '') !== 'LOGO.png') {
                                $conn->query("UPDATE sekolah SET logo = 'LOGO.png' WHERE id = " . intval($ls['id']));
                            }
                        }
                    } catch (Throwable $e) {}

                    $stmt2 = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $stmt2->bind_param("i", $user['id']);
                    $stmt2->execute();
                    $stmt2->close();

                    audit_log($conn, 'LOGIN', 'User: ' . $username . ' (ID: ' . $user['id'] . ')');
                    wa_notify('LOGIN', "User: $username (ID: {$user['id']})");
                    redirect(base_url('/index.php'));
                } else {
                    $attempts['count']++;
                    $attempts['last_attempt'] = time();
                    $error = 'Username atau password salah!';
                }
            } else {
                $attempts['count']++;
                $attempts['last_attempt'] = time();
                $error = 'Username atau password salah!';
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | SMPIT SALSABILA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= base_url('/assets/css/app.css') ?>" rel="stylesheet">
    <style>
        .login-page {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        .login-page::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(ellipse at 20% 20%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
                radial-gradient(ellipse at 80% 80%, rgba(14, 165, 233, 0.12) 0%, transparent 50%),
                radial-gradient(circle at center, rgba(15, 23, 42, 0.3) 0%, rgba(15, 23, 42, 0.6) 100%);
            pointer-events: none;
        }
        .login-page::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 30%, rgba(255,255,255,0.03) 0%, transparent 40%),
                        radial-gradient(circle at 70% 70%, rgba(255,255,255,0.02) 0%, transparent 40%);
            animation: shimmer 20s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes shimmer {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            25% { transform: translate(2%, 2%) rotate(1deg); }
            50% { transform: translate(-1%, 1%) rotate(-0.5deg); }
            75% { transform: translate(1%, -2%) rotate(0.5deg); }
        }
        .login-card {
            position: relative;
            background: linear-gradient(145deg, rgba(30, 64, 175, 0.65) 0%, rgba(15, 43, 106, 0.75) 100%) !important;
            backdrop-filter: blur(24px) saturate(1.4);
            -webkit-backdrop-filter: blur(24px) saturate(1.4);
            border: 1px solid rgba(147, 197, 253, 0.25) !important;
            border-radius: 28px !important;
            box-shadow:
                0 30px 80px rgba(10, 25, 47, 0.5),
                0 0 0 1px rgba(255, 255, 255, 0.05) inset,
                0 1px 0 rgba(255, 255, 255, 0.15) inset,
                0 -1px 0 rgba(0, 0, 0, 0.1) inset !important;
            color: #fff;
            overflow: hidden;
        }
        .login-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
        }
        .login-card::after {
            content: '';
            position: absolute;
            top: -100%;
            left: -100%;
            width: 300%;
            height: 300%;
            background: radial-gradient(circle at 30% 20%, rgba(255,255,255,0.08) 0%, transparent 50%);
            pointer-events: none;
        }
        .login-card .card-body {
            position: relative;
            z-index: 1;
        }
        .login-card .form-label {
            color: #e0f2fe;
            font-weight: 600;
            font-size: 0.86rem;
            margin-bottom: 0.35rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
        }
        .login-card .input-group {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .login-card .input-group-text {
            background: rgba(255, 255, 255, 0.95);
            border: none;
            color: #0284c7;
            padding: 0.6rem 1rem;
        }
        .login-card .form-control {
            background: rgba(255, 255, 255, 0.98);
            border: none;
            color: #0f172a;
            font-weight: 500;
            padding: 0.6rem 1rem;
        }
        .login-card .form-control::placeholder {
            color: #94a3b8;
        }
        .login-card .form-control:focus {
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.25);
        }
        .login-card #togglePassword {
            background: rgba(255, 255, 255, 0.95);
            border: none;
            color: #64748b;
            padding: 0.6rem 1rem;
        }
        .login-card #togglePassword:hover {
            background: #ffffff;
            color: #0284c7;
        }
        .login-card .btn-login {
            background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 50%, #1d4ed8 100%);
            border: none;
            color: #fff;
            font-weight: 600;
            letter-spacing: 0.3px;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            box-shadow:
                0 8px 24px rgba(14, 165, 233, 0.4),
                0 2px 4px rgba(0,0,0,0.1),
                inset 0 1px 0 rgba(255,255,255,0.2);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .login-card .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }
        .login-card .btn-login:hover {
            transform: translateY(-2px);
            box-shadow:
                0 12px 32px rgba(14, 165, 233, 0.5),
                0 4px 8px rgba(0,0,0,0.15),
                inset 0 1px 0 rgba(255,255,255,0.25);
            color: #fff;
        }
        .login-card .btn-login:hover::before {
            left: 100%;
        }
        .login-card .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
        }
        .login-card .login-back-link {
            color: #bae6fd;
            transition: all 0.2s;
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
        }
        .login-card .login-back-link:hover {
            color: #ffffff;
            text-decoration: underline !important;
            text-shadow: 0 0 8px rgba(255,255,255,0.3);
        }
        .login-card .alert {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #fecaca;
            backdrop-filter: blur(8px);
            border-radius: 12px;
        }
        .login-card .alert .btn-close {
            filter: invert(1);
        }
        /* Glossy floating orbs */
        .glossy-orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(60px);
            opacity: 0.4;
            pointer-events: none;
            animation: float 8s ease-in-out infinite;
        }
        .glossy-orb-1 {
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.4), transparent);
            top: -100px;
            left: -100px;
            animation-delay: 0s;
        }
        .glossy-orb-2 {
            width: 250px;
            height: 250px;
            background: radial-gradient(circle, rgba(14, 165, 233, 0.3), transparent);
            bottom: -80px;
            right: -80px;
            animation-delay: -3s;
        }
        .glossy-orb-3 {
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(139, 92, 246, 0.25), transparent);
            top: 50%;
            right: -50px;
            animation-delay: -5s;
        }
        @keyframes float {
            0%, 100% { transform: translate(0, 0) scale(1); }
            33% { transform: translate(30px, -30px) scale(1.05); }
            66% { transform: translate(-20px, 20px) scale(0.95); }
        }
    </style>
</head>
<body>
    <div class="login-page" style="background-image: url('SD2.png'); background-size: cover; background-position: center; background-repeat: no-repeat;">
        <div class="glossy-orb glossy-orb-1"></div>
        <div class="glossy-orb glossy-orb-2"></div>
        <div class="glossy-orb glossy-orb-3"></div>
        <div class="card login-card">
            <div class="card-body">
                <div class="text-center mb-4">
                    <?php
                    $loginLogo = '';
                    $loginName = 'S M P I T  S A L S A B I L A';
                    $ls = (isset($conn) && $conn) ? $conn->query("SELECT id, logo, nama_sekolah FROM sekolah LIMIT 1")->fetch_assoc() : null;

                    // Logo utama: LOGO.png (Amanah • Cerdas • Mandiri)
                    if (file_exists(__DIR__ . '/LOGO.png')) {
                        $loginLogo = base_url('/LOGO.png');
                    } elseif ($ls && !empty($ls['logo']) && strpos($ls['logo'], '..') === false && !preg_match('/[\0\r\n]/', $ls['logo']) && file_exists(__DIR__ . '/' . $ls['logo'])) {
                        $loginLogo = base_url('/' . $ls['logo']);
                    } else {
                        $fallbacks = [
                            'logo.png',
                            'LOGO -.png',
                            'uploads/logo/logo_b64d1f4d6fe455fe3bebd4137cd8513f.png',
                            'assets/img/logo.png',
                        ];
                        foreach ($fallbacks as $fb) {
                            if (file_exists(__DIR__ . '/' . $fb)) {
                                $loginLogo = base_url('/' . $fb);
                                break;
                            }
                        }
                    }

                    // Catatan: sinkronisasi logo ke DB dilakukan saat login sukses (bukan di GET)

                    if ($ls && !empty($ls['nama_sekolah'])) {
                        $loginName = strtoupper(implode(' ', str_split($ls['nama_sekolah'])));
                    }
                    ?>
                    <?php if ($loginLogo): ?>
                        <div class="mb-3 d-inline-block p-2 bg-white rounded-3 shadow border" style="width: 86px; height: 86px;">
                            <img src="<?= $loginLogo ?>" alt="Logo Sekolah"
                                 style="width: 100%; height: 100%; object-fit: contain;">
                        </div>
                    <?php else: ?>
                        <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3"
                             style="width: 80px; height: 80px; background: linear-gradient(135deg, #2563eb, #1d4ed8); box-shadow: 0 8px 24px rgba(37,99,235,0.3);">
                            <i class="bi bi-mortarboard-fill text-white" style="font-size: 2rem;"></i>
                        </div>
                    <?php endif; ?>
                    <h4 class="fw-bold mb-1" style="color: #ffffff; letter-spacing: 0.5px; text-shadow: 0 2px 8px rgba(0,0,0,0.35);"><?= e($loginName) ?></h4>
                    <p class="small mb-0" style="color: #bae6fd;">Silakan masuk ke akun Anda</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-circle me-1"></i> <?= e($error) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control" id="username" name="username"
                                   value="<?= e($_POST['username'] ?? '') ?>" required autofocus placeholder="Masukkan username">
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   required placeholder="Masukkan password">
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-login w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                    </button>
                </form>

                <div class="text-center mt-4">
                    <a href="<?= base_url('/splash.php') ?>" class="login-back-link text-decoration-none small">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.getElementById('togglePassword').addEventListener('click', function() {
        var pw = document.getElementById('password');
        var icon = this.querySelector('i');
        if (pw.type === 'password') {
            pw.type = 'text';
            icon.classList.replace('bi-eye', 'bi-eye-slash');
        } else {
            pw.type = 'password';
            icon.classList.replace('bi-eye-slash', 'bi-eye');
        }
    });
    </script>
</body>
</html>
