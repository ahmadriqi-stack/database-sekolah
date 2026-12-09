<?php
$page_title = $page_title ?? 'SMPIT SALSABILA';
require_once __DIR__ . '/helpers.php';
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> | SMPIT SALSABILA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= base_url('/assets/css/app.css') ?>" rel="stylesheet">
    <link href="<?= base_url('/assets/css/responsive.css') ?>" rel="stylesheet">
    <link href="<?= base_url('/assets/css/skeleton.css') ?>" rel="stylesheet">
<link href="<?= base_url('/assets/css/dashboard.css') ?>" rel="stylesheet">
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="<?= base_url('/index.php') ?>">
                <?php
                $navLogo = '';
                $navName = 'S M P I T  SALSABILA';

                // Try to get logo from database first (cached in session)
                if (isset($conn) && $conn) {
                    if (!isset($_SESSION['_nav_logo_cache'])) {
                        $dbLogo = '';
                        try {
                            $nsRes = $conn->query("SELECT logo FROM sekolah LIMIT 1");
                            $ns = $nsRes ? $nsRes->fetch_assoc() : null;
                            $dbLogo = is_array($ns) ? ($ns['logo'] ?? '') : '';
                        } catch (Throwable $e) {
                            $dbLogo = '';
                        }
                        // Validasi path logo — tolak traversal
                        if (!empty($dbLogo) && strpos($dbLogo, '..') === false && !preg_match('/[\0\r\n]/', $dbLogo)) {
                            $logoPath = dirname(__DIR__) . '/' . $dbLogo;
                            $_SESSION['_nav_logo_cache'] = file_exists($logoPath) ? base_url('/' . $dbLogo) : '';
                        } else {
                            $_SESSION['_nav_logo_cache'] = '';
                        }
                    }
                    $navLogo = $_SESSION['_nav_logo_cache'];
                }

                // Fallback: check common logo locations
                if (empty($navLogo)) {
                    $rootDir = dirname(__DIR__);
                    $possibleLogos = [
                        'LOGO.png',
                        'uploads/logo/logo_b64d1f4d6fe455fe3bebd4137cd8513f.png',
                        'logo.png',
                        'LOGO -.png',
                        'logo.jpg'
                    ];
                    foreach ($possibleLogos as $fname) {
                        if (file_exists($rootDir . '/' . $fname)) {
                            $navLogo = base_url('/' . $fname);
                            break;
                        }
                    }
                }
                ?>
                <?php if ($navLogo): ?>
                    <img src="<?= e($navLogo) ?>" alt="Logo" class="me-2" height="32" width="32" style="object-fit:contain; border-radius:6px;">
                <?php else: ?>
                    <i class="bi bi-mortarboard-fill me-2"></i>
                <?php endif; ?>
                <strong><?= e($navName) ?></strong>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <!-- Jam & Sholat di Navbar -->
                    <li class="nav-item me-3 d-none d-md-flex align-items-center gap-2" id="navClockArea">
                        <span id="navClock" style="font-size:0.9rem; font-weight:700; font-family:'Courier New',monospace; color:#e0f2fe;">--:--:--</span>
                        <span style="color:rgba(255,255,255,0.3);">|</span>
                        <span style="font-size:0.75rem; color:#c4b5fd;"><i class="bi bi-mosque-fill me-1"></i><span id="navNextPrayer">--</span> <span id="navNextTime" style="font-family:monospace; font-weight:600;">--:--</span></span>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle me-1"></i>
                            <?= e($_SESSION['user_nama'] ?? 'Admin') ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item-text text-muted small">Role: <?= e(ucfirst($_SESSION['user_role'] ?? '')) ?></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= base_url('/pages/settings/akun.php') ?>"><i class="bi bi-gear me-2"></i>Pengaturan</a></li>
                            <li><a class="dropdown-item text-danger" href="<?= base_url('/logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" id="darkModeToggle" title="Dark Mode">
                            <i class="bi bi-moon-fill" id="darkModeIcon"></i>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-bell me-1"></i>
                            <span id="notifBadge" class="badge bg-danger rounded-pill" style="font-size:0.6rem; display:none;">0</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" style="min-width:300px; max-height:350px; overflow-y:auto;" id="notifDropdown">
                            <li class="dropdown-header fw-bold">Notifikasi</li>
                            <li><hr class="dropdown-divider"></li>
                            <li id="notifList"><a class="dropdown-item-text text-muted" href="#">Loading...</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center small" href="<?= base_url('/pages/notifications/index.php') ?>">Lihat Semua</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div style="padding-top: 52px; min-height: 100%;">
        <div class="d-flex" style="min-height: calc(100vh - 52px);">
            <!-- Sidebar -->
            <?php require_once __DIR__ . '/sidebar.php'; ?>

            <!-- Main Content -->
            <main class="flex-grow-1" style="overflow-y: auto; min-height: 0;">
                <?php
                // Flash message
                $flash = get_flash();
                if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show" role="alert">
                        <?= e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
