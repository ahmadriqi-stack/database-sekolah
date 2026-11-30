<?php
// Splash Page - Halaman pembuka sebelum login
$sp_nonce = bin2hex(random_bytes(16));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$sp_nonce}' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMPIT Salsabila - e-Rapor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #2563eb 100%);
            color: #fff;
            text-align: center;
            overflow: hidden;
            position: relative;
        }

        /* Animated background circles */
        body::before {
            content: '';
            position: absolute;
            width: 600px;
            height: 600px;
            background: rgba(37,99,235,0.12);
            border-radius: 50%;
            top: -200px;
            right: -200px;
            animation: float 8s ease-in-out infinite;
        }

        body::after {
            content: '';
            position: absolute;
            width: 400px;
            height: 400px;
            background: rgba(255,255,255,0.04);
            border-radius: 50%;
            bottom: -150px;
            left: -150px;
            animation: float 10s ease-in-out infinite reverse;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(5deg); }
        }

        .splash-container {
            max-width: 480px;
            padding: 40px;
            position: relative;
            z-index: 1;
        }

        /* Logo */
        .logo-wrapper {
            width: 110px;
            height: 110px;
            margin: 0 auto 24px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid rgba(255,255,255,0.15);
            box-shadow: 0 8px 32px rgba(0,0,0,0.3);
            animation: fadeInDown 0.8s ease-out;
        }

        .logo-wrapper i {
            font-size: 3rem;
            opacity: 0.9;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Text */
        h1 {
            font-size: 2rem;
            font-weight: 800;
            letter-spacing: 5px;
            margin-bottom: 8px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.2);
            animation: fadeIn 1s ease-out 0.2s both;
        }

        h2 {
            font-size: 0.95rem;
            font-weight: 400;
            opacity: 0.85;
            margin-bottom: 0;
            letter-spacing: 1.5px;
            animation: fadeIn 1s ease-out 0.4s both;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        hr.divider {
            border: none;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            margin: 28px 0;
        }

        /* Loading */
        .loading-section {
            animation: fadeIn 1s ease-out 0.6s both;
        }

        .loading-dots {
            display: inline-flex;
            gap: 6px;
            margin-bottom: 12px;
        }

        .loading-dots span {
            width: 8px;
            height: 8px;
            background: rgba(255,255,255,0.6);
            border-radius: 50%;
            animation: dotPulse 1.4s infinite ease-in-out both;
        }

        .loading-dots span:nth-child(1) { animation-delay: 0s; }
        .loading-dots span:nth-child(2) { animation-delay: 0.2s; }
        .loading-dots span:nth-child(3) { animation-delay: 0.4s; }

        @keyframes dotPulse {
            0%, 80%, 100% { transform: scale(0.6); opacity: 0.4; }
            40% { transform: scale(1); opacity: 1; }
        }

        .loading-text {
            font-size: 0.85rem;
            opacity: 0.7;
            line-height: 1.6;
        }

        /* Footer */
        .splash-footer {
            margin-top: 48px;
            font-size: 0.75rem;
            opacity: 0.5;
            letter-spacing: 1px;
            animation: fadeIn 1s ease-out 0.8s both;
        }

        /* Login button */
        .btn-login {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 32px;
            padding: 12px 32px;
            background: rgba(255,255,255,0.15);
            color: #fff;
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            animation: fadeIn 1s ease-out 1s both;
            backdrop-filter: blur(10px);
        }

        .btn-login:hover {
            background: rgba(255,255,255,0.25);
            border-color: rgba(255,255,255,0.4);
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.2);
            color: #fff;
        }
    </style>
</head>
<body>
    <div class="splash-container">
        <!-- Logo -->
        <div class="logo-wrapper">
            <i class="bi bi-mortarboard-fill text-white"></i>
        </div>

        <hr class="divider">

        <!-- Greeting -->
        <h1>SELAMAT DATANG</h1>
        <h2>Para Guru, Siswa dan Staff</h2>

        <hr class="divider">

        <!-- Loading -->
        <div class="loading-section">
            <div class="loading-dots">
                <span></span>
                <span></span>
                <span></span>
            </div>
            <p class="loading-text">
                Sistem sedang menyiapkan data Anda
            </p>
        </div>

        <!-- Login Button -->
        <a href="login.php" class="btn-login">
            <i class="bi bi-box-arrow-in-right"></i>
            Masuk ke Sistem
        </a>

        <!-- Footer -->
        <div class="splash-footer">
            SMPIT SALSABILA &copy; <?= date('Y') ?>
        </div>
    </div>

    <script nonce="<?= e($sp_nonce) ?>">
    // Auto redirect ke login setelah 5 detik
    setTimeout(function() {
        window.location.href = 'login.php';
    }, 5000);
    </script>
</body>
</html>
