<?php
$page_title = 'Kartu Login Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$user_id = intval($_GET['id'] ?? 0);
if (!$user_id) redirect(base_url('/pages/guru/akun.php'));

// Ambil data akun + guru
$stmt = $conn->prepare("
    SELECT u.*, g.nip, g.mata_kuliah, g.jenis_kelamin, g.nama_lengkap AS guru_nama
    FROM users u
    LEFT JOIN guru g ON u.referensi_id = g.id
    WHERE u.id = ? AND u.role = 'guru'
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$akun = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$akun) {
    set_flash('danger', 'Akun tidak ditemukan!');
    redirect(base_url('/pages/guru/akun.php'));
}

// Data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$alamat_sekolah = $sekolah['alamat'] ?? '';
$kota = $sekolah['kota'] ?? 'Bekasi';

// Logo
$logoPath = __DIR__ . '/../../' . ($sekolah['logo'] ?? 'LOGO.png');
if (!file_exists($logoPath)) $logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));

$avatarColors = [
    '#8b5cf6', '#6366f1', '#ec4899', '#f59e0b', '#10b981', '#ef4444', '#06b6d4', '#84cc16',
];
$colorIndex = $user_id % count($avatarColors);
$avatarColor = $avatarColors[$colorIndex];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kartu Login — <?= htmlspecialchars($akun['nama_lengkap'] ?? $akun['guru_nama'] ?? '') ?></title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body {
            font-family: 'Segoe UI', 'Calibri', Arial, sans-serif;
            font-size: 11pt; color: #1a1a1a;
            background: #f1f5f9; margin: 0; padding: 20px;
            display: flex; flex-direction: column; align-items: center;
        }

        /* ── No Print Controls ── */
        .no-print {
            width: 100%; max-width: 800px; margin-bottom: 20px; padding: 14px 20px;
            background: #fff; border-radius: 12px;
            border: 1px solid #e2e8f0;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .no-print .info { font-size: 13px; color: #475569; }
        .no-print .info strong { color: #1e293b; }
        .no-print .actions { display: flex; gap: 8px; }
        .no-print .btn {
            padding: 8px 18px; font-size: 12px; font-weight: 600;
            border-radius: 8px; border: none; cursor: pointer;
            display: inline-flex; align-items: center; gap: 5px;
            transition: all 0.2s ease;
        }
        .btn-print { background: linear-gradient(135deg, #7c3aed, #8b5cf6); color: #fff; box-shadow: 0 2px 8px rgba(124,58,237,0.3); }
        .btn-print:hover { transform: translateY(-1px); }
        .btn-back { background: #64748b; color: #fff; text-decoration: none; }
        .btn-back:hover { background: #475569; }

        /* ═══ KARTU LOGIN ═══ */
        .kartu-container {
            width: 100%; max-width: 800px;
            display: flex; justify-content: center;
        }
        .kartu {
            width: 700px; min-height: 280px;
            background: #fff; border-radius: 16px;
            overflow: hidden; position: relative;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            border: 1px solid #e2e8f0;
        }

        /* ── Kartu Header ── */
        .kartu-header {
            background: linear-gradient(135deg, #1e293b 0%, #334155 50%, #475569 100%);
            color: #fff; padding: 20px 30px;
            display: flex; align-items: center; justify-content: space-between;
            position: relative; overflow: hidden;
        }
        .kartu-header::before {
            content: ''; position: absolute; top: -40px; right: -30px;
            width: 120px; height: 120px;
            background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
            border-radius: 50%;
        }
        .kartu-header::after {
            content: ''; position: absolute; bottom: -30px; left: 20%;
            width: 80px; height: 80px;
            background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%);
            border-radius: 50%;
        }
        .kartu-header .header-left {
            display: flex; align-items: center; gap: 14px;
            position: relative; z-index: 1;
        }
        .kartu-header .header-logo {
            width: 50px; height: 50px; border-radius: 12px;
            overflow: hidden; background: rgba(255,255,255,0.1);
            display: flex; align-items: center; justify-content: center;
            border: 2px solid rgba(255,255,255,0.2);
        }
        .kartu-header .header-logo img { width: 100%; height: 100%; object-fit: contain; }
        .kartu-header .header-text h2 {
            font-size: 13pt; font-weight: 800; margin: 0; letter-spacing: 0.5px;
        }
        .kartu-header .header-text p {
            font-size: 8pt; opacity: 0.7; margin: 2px 0 0; letter-spacing: 0.3px;
        }
        .kartu-header .header-right {
            position: relative; z-index: 1; text-align: right;
        }
        .kartu-header .header-badge {
            background: rgba(255,255,255,0.15); padding: 4px 12px;
            border-radius: 8px; font-size: 8pt; font-weight: 600;
            backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.15);
        }

        /* ── Kartu Body ── */
        .kartu-body {
            padding: 25px 30px;
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px;
        }

        /* ── Avatar Section ── */
        .kartu-avatar-section {
            display: flex; flex-direction: column; align-items: center;
            padding: 15px; background: #f8fafc; border-radius: 12px;
            border: 1px solid #f1f5f9;
        }
        .kartu-avatar {
            width: 80px; height: 80px; border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 2rem; font-weight: 800; color: #fff;
            margin-bottom: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
        }
        .kartu-nama {
            font-size: 12pt; font-weight: 800; color: #0f172a;
            text-align: center; margin-bottom: 2px;
        }
        .kartu-mapel {
            font-size: 8pt; color: #8b5cf6; font-weight: 600;
            background: #f5f3ff; padding: 2px 10px; border-radius: 6px;
        }
        .kartu-nik {
            font-size: 8pt; color: #94a3b8; margin-top: 6px;
            font-family: 'SF Mono', 'Consolas', monospace;
        }

        /* ── Credential Section ── */
        .kartu-cred-section {
            display: flex; flex-direction: column; gap: 12px;
        }
        .cred-box {
            background: #f8fafc; border-radius: 10px; padding: 12px 16px;
            border: 1px solid #f1f5f9;
        }
        .cred-box .cred-label {
            font-size: 7.5pt; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.8px; color: #94a3b8; margin-bottom: 4px;
        }
        .cred-box .cred-value {
            font-size: 14pt; font-weight: 800; color: #1e293b;
            letter-spacing: 1px;
            word-break: break-all;
        }
        .cred-box.username .cred-value { color: #7c3aed; }
        .cred-box.password .cred-value {
            font-family: 'SF Mono', 'Consolas', monospace;
            background: linear-gradient(135deg, #7c3aed, #8b5cf6);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: 2px;
        }

        /* ── URL Box ── */
        .kartu-url {
            padding: 10px 30px 15px;
            display: flex; align-items: center; gap: 10px;
        }
        .kartu-url .url-label {
            font-size: 8pt; font-weight: 700; color: #94a3b8;
            white-space: nowrap;
        }
        .kartu-url .url-box {
            flex: 1; background: #f8fafc; border: 1px solid #e2e8f0;
            border-radius: 8px; padding: 8px 14px;
            font-family: 'SF Mono', 'Consolas', monospace;
            font-size: 9pt; color: #475569; font-weight: 600;
        }

        /* ── Kartu Footer ── */
        .kartu-footer {
            background: #f8fafc; border-top: 1px solid #f1f5f9;
            padding: 12px 30px; display: flex; align-items: center; justify-content: space-between;
        }
        .kartu-footer .footer-note {
            font-size: 7.5pt; color: #94a3b8; font-style: italic;
        }
        .kartu-footer .footer-date {
            font-size: 8pt; color: #64748b; font-weight: 600;
        }

        @media print {
            body { background: none; padding: 0; }
            .no-print { display: none !important; }
            .kartu { box-shadow: none; border: 2px solid #e2e8f0; }
            .kartu-container { page-break-inside: avoid; }
        }
    </style>
</head>
<body>

<!-- ═══ NO-PRINT CONTROLS ═══ -->
<div class="no-print">
    <div class="info">
        <strong>🎫 Kartu Login</strong> — <?= htmlspecialchars($akun['nama_lengkap'] ?? $akun['guru_nama'] ?? '') ?>
    </div>
    <div class="actions">
        <a href="<?= base_url('/pages/guru/akun.php') ?>" class="btn btn-back">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <button class="btn btn-print" onclick="window.print()">
            🖨️ Cetak / Download PDF
        </button>
    </div>
</div>

<!-- ═══ KARTU LOGIN ═══ -->
<div class="kartu-container">
    <div class="kartu">
        <!-- Header -->
        <div class="kartu-header">
            <div class="header-left">
                <?php if ($logoBase64): ?>
                    <div class="header-logo"><img src="<?= $logoBase64 ?>" alt="Logo"></div>
                <?php else: ?>
                    <div class="header-logo" style="display:flex; align-items:center; justify-content:center; font-size:1.5rem;">🏫</div>
                <?php endif; ?>
                <div class="header-text">
                    <h2>KARTU LOGIN</h2>
                    <p>Sistem e-Rapor <?= htmlspecialchars($nama_sekolah) ?></p>
                </div>
            </div>
            <div class="header-right">
                <div class="header-badge">
                    <i class="bi bi-person-badge me-1"></i> Guru
                </div>
            </div>
        </div>

        <!-- Body -->
        <div class="kartu-body">
            <!-- Avatar & Info -->
            <div class="kartu-avatar-section">
                <div class="kartu-avatar" style="background:linear-gradient(135deg, <?= $avatarColor ?>, <?= $avatarColor ?>dd);">
                    <?= e(strtoupper(mb_substr($akun['nama_lengkap'] ?? $akun['guru_nama'] ?? 'G', 0, 1, 'UTF-8'))) ?>
                </div>
                <div class="kartu-nama"><?= htmlspecialchars($akun['nama_lengkap'] ?? $akun['guru_nama'] ?? '-') ?></div>
                <?php if (!empty($akun['mata_kuliah'])): ?>
                    <div class="kartu-mapel"><?= htmlspecialchars($akun['mata_kuliah']) ?></div>
                <?php endif; ?>
                <div class="kartu-nik">NIK: <?= htmlspecialchars($akun['nip'] ?? '-') ?></div>
            </div>

            <!-- Credentials -->
            <div class="kartu-cred-section">
                <div class="cred-box username">
                    <div class="cred-label"><i class="bi bi-person me-1"></i> Username</div>
                    <div class="cred-value"><?= htmlspecialchars($akun['username']) ?></div>
                </div>
                <div class="cred-box password">
                    <div class="cred-label"><i class="bi bi-key me-1"></i> Password</div>
                    <div class="cred-value">••••••••</div>
                </div>
            </div>
        </div>

        <!-- URL -->
        <div class="kartu-url">
            <span class="url-label"><i class="bi bi-link-45deg me-1"></i>URL Login:</span>
            <div class="url-box"><?= base_url('/login.php') ?></div>
        </div>

        <!-- Footer -->
        <div class="kartu-footer">
            <div class="footer-note">Simpan kartu ini dengan baik · Jangan bagikan ke orang lain</div>
            <div class="footer-date"><?= date('d/m/Y') ?></div>
        </div>
    </div>
</div>

</body>
</html>
