<?php
$page_title = 'Cetak Akun Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

// Ambil tahun ajaran aktif
$ta_aktif = $conn->query("SELECT nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();

// Ambil semua akun guru dengan data guru
$sql_akun = "
    SELECT u.*, g.nip, g.mata_kuliah, g.nama_lengkap AS guru_nama
    FROM users u
    LEFT JOIN guru g ON u.referensi_id = g.id
    WHERE u.role = 'guru' AND u.status = 'aktif'
    ORDER BY u.nama_lengkap ASC
";
$akun_guru = $conn->query($sql_akun);

// Data sekolah
$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';

// Logo
$logoPath = __DIR__ . '/../../' . ($sekolah['logo'] ?? 'LOGO.png');
if (!file_exists($logoPath)) $logoPath = __DIR__ . '/../../LOGO.png';
$logoBase64 = '';
if (file_exists($logoPath)) $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));

$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tanggal_cetak = date('d') . ' ' . $bulanIndo[(int)date('m')] . ' ' . date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Akun Guru — <?= htmlspecialchars($nama_sekolah) ?></title>
    <style>
        @page { size: A4 landscape; margin: 12mm 15mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body {
            font-family: 'Segoe UI', 'Calibri', Arial, sans-serif;
            font-size: 10pt; line-height: 1.4; color: #1a1a1a;
            background: #fff; margin: 0; padding: 20px;
        }

        /* ── No Print ── */
        .no-print {
            margin-bottom: 20px; padding: 12px 16px;
            background: #f8fafc; border-radius: 10px;
            border: 1px solid #e2e8f0;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;
        }
        .no-print .info { font-size: 12px; color: #64748b; }
        .no-print .actions { display: flex; gap: 8px; }
        .no-print .btn {
            padding: 8px 18px; font-size: 12px; font-weight: 600;
            border-radius: 8px; border: none; cursor: pointer;
            display: inline-flex; align-items: center; gap: 5px;
            transition: all 0.2s ease;
        }
        .btn-print {
            background: linear-gradient(135deg, #7c3aed, #8b5cf6);
            color: #fff; box-shadow: 0 2px 8px rgba(124,58,237,0.3);
        }
        .btn-print:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(124,58,237,0.4); }
        .btn-back {
            background: #64748b; color: #fff;
            text-decoration: none;
        }
        .btn-back:hover { background: #475569; }

        /* ── Header ── */
        .header {
            text-align: center; margin-bottom: 20px; padding-bottom: 15px;
            border-bottom: 3px double #000;
        }
        .header-logo img { width: 60px; height: 60px; object-fit: contain; }
        .header-title {
            font-size: 14pt; font-weight: 800; text-transform: uppercase;
            letter-spacing: 1px; margin: 5px 0 2px; color: #1e293b;
        }
        .header-school {
            font-size: 11pt; font-weight: 700; text-transform: uppercase;
            color: #475569; margin: 0;
        }
        .header-sub {
            font-size: 9pt; color: #94a3b8; margin-top: 4px;
        }

        /* ── Info Bar ── */
        .info-bar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 15px; padding: 10px 14px;
            background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;
            font-size: 9pt;
        }
        .info-bar .label { color: #64748b; font-weight: 600; }
        .info-bar .value { color: #1e293b; font-weight: 700; }

        /* ── Table ── */
        table.dt {
            width: 100%; border-collapse: collapse; font-size: 9pt;
            margin-bottom: 15px;
        }
        table.dt thead th {
            background: #f1f5f9; border: 1px solid #cbd5e1;
            padding: 6px 8px; text-align: center; font-weight: 700;
            font-size: 8.5pt; text-transform: uppercase; letter-spacing: 0.3px;
            color: #475569;
        }
        table.dt tbody td {
            border: 1px solid #e2e8f0; padding: 5px 8px;
            vertical-align: middle;
        }
        table.dt tbody tr:nth-child(even) { background: #fafafa; }
        table.dt tbody tr:hover { background: #f5f3ff; }

        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .fw-bold { font-weight: 700; }
        .no-col { width: 30px; }
        .status-aktif {
            display: inline-block; padding: 1px 8px; border-radius: 4px;
            font-size: 8pt; font-weight: 700;
            background: #dcfce7; color: #166534;
        }

        /* ── Password Box ── */
        .pw-box {
            background: #fffbeb; border: 1px dashed #fbbf24;
            border-radius: 6px; padding: 6px 10px; margin-top: 12px;
            font-size: 9pt;
        }
        .pw-box .pw-title {
            font-weight: 700; color: #92400e; margin-bottom: 4px;
        }
        .pw-box table { width: 100%; border-collapse: collapse; }
        .pw-box td { padding: 2px 6px; font-size: 8.5pt; border: none; }
        .pw-box .pw-user { font-weight: 600; color: #1e293b; }
        .pw-box .pw-pass {
            font-family: 'SF Mono', 'Consolas', monospace;
            background: #fff; padding: 1px 5px; border-radius: 3px;
            border: 1px solid #e5e7eb; color: #7c3aed; font-weight: 600;
        }

        /* ── Footer ── */
        .footer-sig {
            width: 100%; margin-top: 30px; font-size: 9.5pt;
        }
        .footer-sig td { text-align: center; vertical-align: top; padding: 2px; }
        .sig-space { height: 50px; }
        .footer-note {
            text-align: center; font-size: 8pt; color: #94a3b8;
            border-top: 1px solid #e2e8f0; padding-top: 8px; margin-top: 20px;
            font-style: italic;
        }

        @media print {
            .no-print { display: none !important; }
            body { padding: 0; background: none; }
            .header { border-bottom-color: #000; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <div class="info">
        <strong>📄 Cetak Akun Login Guru</strong><br>
        Total: <strong><?= $akun_guru->num_rows ?></strong> akun aktif
    </div>
    <div class="actions">
        <a href="<?= base_url('/pages/guru/akun.php') ?>" class="btn btn-back">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
        <button class="btn btn-print" onclick="window.print()">
            🖨️ Cetak / Simpan PDF
        </button>
    </div>
</div>

<!-- ═══ HEADER ═══ -->
<div class="header">
    <?php if ($logoBase64): ?>
        <div class="header-logo"><img src="<?= $logoBase64 ?>" alt="Logo"></div>
    <?php endif; ?>
    <div class="header-title">Daftar Akun Login Guru</div>
    <div class="header-school"><?= htmlspecialchars($nama_sekolah) ?></div>
    <div class="header-sub">Informasi username dan password untuk login ke sistem e-Rapor</div>
</div>

<!-- ═══ INFO BAR ═══ -->
<div class="info-bar">
    <div>
        <span class="label">Tahun Ajaran:</span>
        <span class="value"><?= htmlspecialchars($ta_aktif['nama'] ?? '-') ?> · <?= htmlspecialchars($ta_aktif['semester'] ?? '-') ?></span>
    </div>
    <div>
        <span class="label">Total Akun:</span>
        <span class="value"><?= $akun_guru->num_rows ?> Akun Aktif</span>
    </div>
    <div>
        <span class="label">Dicetak:</span>
        <span class="value"><?= $tanggal_cetak ?></span>
    </div>
</div>

<!-- ═══ TABEL AKUN ═══ -->
<table class="dt">
    <thead>
        <tr>
            <th class="no-col">No</th>
            <th style="width:18%;">Nama Lengkap</th>
            <th style="width:12%;">NIK</th>
            <th style="width:14%;">Username</th>
            <th style="width:14%;">Mata Pelajaran</th>
            <th style="width:10%;">Status</th>
            <th style="width:14%;">Terakhir Login</th>
            <th style="width:14%;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        <?php $no = 1; while ($row = $akun_guru->fetch_assoc()): ?>
        <tr>
            <td class="text-center fw-bold" style="color:#94a3b8;"><?= $no++ ?></td>
            <td class="fw-bold"><?= htmlspecialchars($row['nama_lengkap'] ?? $row['guru_nama'] ?? '-') ?></td>
            <td style="font-family:monospace; font-size:8.5pt;"><?= htmlspecialchars($row['niy'] ?? $row['nip'] ?? '-') ?></td>
            <td>
                <code style="background:#f5f3ff; color:#7c3aed; padding:1px 5px; border-radius:3px; font-size:8.5pt; font-weight:600;">
                    <?= htmlspecialchars($row['username']) ?>
                </code>
            </td>
            <td style="font-size:8.5pt;"><?= htmlspecialchars($row['mata_kuliah'] ?? '-') ?></td>
            <td class="text-center">
                <span class="status-aktif">Aktif</span>
            </td>
            <td style="font-size:8.5pt; color:#64748b;">
                <?= $row['last_login'] ? date('d M Y H:i', strtotime($row['last_login'])) : 'Belum login' ?>
            </td>
            <td style="font-size:8.5pt; color:#64748b;">Akun Guru</td>
        </tr>
        <?php endwhile; ?>
        <?php if ($akun_guru->num_rows === 0): ?>
        <tr>
            <td colspan="8" class="text-center" style="padding:20px; color:#94a3b8;">
                Belum ada akun guru yang dibuat
            </td>
        </tr>
        <?php endif; ?>
    </tbody>
</table>

<!-- ═══ CATATAN ═══ -->
<div class="pw-box">
    <div class="pw-title">📋 Catatan Penting:</div>
    <ul style="margin:4px 0 0; padding-left:18px; font-size:8.5pt; color:#78716c;">
        <li>Username dan password di atas bersifat <strong>rahasia</strong> — hanya untuk guru yang bersangkutan.</li>
        <li>Guru dapat <strong>reset password</strong> sendiri melalui menu profil setelah login.</li>
        <li>Username default berformat: <code>namalengkap</code> (tanpa spasi, huruf kecil).</li>
        <li>Jika lupa password, hubungi <strong>Administrator</strong> untuk mereset.</li>
        <li>Akses guru terbatas pada menu <strong>Data Guru</strong>, <strong>Rombel</strong>, dan <strong>Input Nilai</strong>.</li>
    </ul>
</div>

<!-- ═══ TANDA TANGAN ═══ -->
<table class="footer-sig">
    <tr>
        <td style="width:50%;"></td>
        <td style="width:50%; text-align:right;">
            <?= htmlspecialchars($nama_sekolah) ?>, <?= htmlspecialchars($tanggal_cetak) ?>
        </td>
    </tr>
    <tr>
        <td></td>
        <td style="text-align:right;">Administrator</td>
    </tr>
    <tr class="sig-space"><td></td><td></td></tr>
    <tr>
        <td></td>
        <td class="fw-bold" style="text-align:right;">
            <u>(...........................................)</u>
        </td>
    </tr>
</table>

<div class="footer-note">
    Dokumen ini dicetak pada <?= htmlspecialchars($tanggal_cetak) ?> — <?= htmlspecialchars($nama_sekolah) ?> · Sistem e-Rapor
</div>

</body>
</html>
