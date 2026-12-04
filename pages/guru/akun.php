<?php
$page_title = 'Akun Login Guru';
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$search = $_GET['search'] ?? '';
$error = '';
$success = '';

// Proses buat akun guru
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'buat_akun') {
        $guru_id = intval($_POST['guru_id'] ?? 0);
        $username = mb_substr(trim($_POST['username'] ?? ''), 0, 50);
        $password = $_POST['password'] ?? '';

        if (empty($guru_id) || empty($username) || empty($password)) {
            $error = 'Semua field wajib diisi!';
        } elseif (strlen($password) < 8) {
            $error = 'Password minimal 8 karakter!';
        } else {
            // Cek username sudah dipakai
            $cek = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $cek->bind_param("s", $username);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                $error = 'Username sudah digunakan!';
            } else {
                // Ambil data guru
                $stmt_guru = $conn->prepare("SELECT nama_lengkap FROM guru WHERE id = ?");
                $stmt_guru->bind_param("i", $guru_id);
                $stmt_guru->execute();
                $guru = $stmt_guru->get_result()->fetch_assoc();
                $stmt_guru->close();
                if (!$guru) {
                    $error = 'Data guru tidak ditemukan!';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (username, password, role, referensi_id, nama_lengkap, status) VALUES (?, ?, 'guru', ?, ?, 'aktif')");
                    $stmt->bind_param("ssis", $username, $hash, $guru_id, $guru['nama_lengkap']);
                    if ($stmt->execute()) {
                        $success = "Akun login untuk {$guru['nama_lengkap']} berhasil dibuat!";
                    } else {
                        error_log("Guru akun error: " . $conn->error);
                        $error = 'Gagal membuat akun. Silakan coba lagi.';
                    }
                    $stmt->close();
                }
            }
            $cek->close();
        }
    } elseif ($action === 'reset_password') {
        $user_id = intval($_POST['user_id'] ?? 0);

        if (empty($user_id)) {
            $error = 'User tidak valid!';
        } else {
            // Generate random password yang kuat (12 char, alphanumeric + symbol)
            $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789!@#$%';
            $new_password = '';
            for ($i = 0; $i < 12; $i++) {
                $new_password .= $chars[random_int(0, strlen($chars) - 1)];
            }

            // Verifikasi user exists dan ambil nama
            $cek = $conn->prepare("SELECT nama_lengkap FROM users WHERE id = ?");
            $cek->bind_param("i", $user_id);
            $cek->execute();
            $targetUser = $cek->get_result()->fetch_assoc();
            $cek->close();

            if (!$targetUser) {
                $error = 'User tidak ditemukan!';
            } else {
                $hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $hash, $user_id);
                if ($stmt->execute()) {
                    // Audit log
                    audit_log($conn, 'RESET_PASSWORD', 'Reset password untuk: ' . $targetUser['nama_lengkap'] . ' (ID: ' . $user_id . ')');
                    // Simpan password baru di session untuk ditampilkan sekali saja
                    $_SESSION['_reset_password_flash'] = [
                        'user' => $targetUser['nama_lengkap'],
                        'password' => $new_password,
                    ];
                    redirect(base_url('/pages/guru/akun.php'));
                } else {
                    $error = 'Gagal mereset password.';
                }
                $stmt->close();
            }
        }
    } elseif ($action === 'toggle_status') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $new_status = $_POST['new_status'] ?? 'nonaktif';
        $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $user_id);
        $stmt->execute();
        $stmt->close();
        $success = 'Status akun berhasil diubah!';
    } elseif ($action === 'hapus_akun') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'guru'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        $success = 'Akun berhasil dihapus!';
    } elseif ($action === 'buat_semua') {
        $default_password = $_POST['default_password'] ?? '';
        if (empty($default_password) || strlen($default_password) < 8) {
            $error = 'Password default minimal 8 karakter!';
        } else {
            $hash = password_hash($default_password, PASSWORD_DEFAULT);

            // Ambil semua guru aktif yang belum punya akun
            $guru_list = $conn->query("
                SELECT g.id, g.nama_lengkap, g.nip AS niy
                FROM guru g
                LEFT JOIN users u ON u.referensi_id = g.id AND u.role = 'guru'
                WHERE u.id IS NULL AND g.status = 'aktif'
            ");

            $created = 0;
            while ($g = $guru_list->fetch_assoc()) {
                // Generate username dari nama
                $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $g['nama_lengkap']));
                if (strlen($username) > 20) $username = substr($username, 0, 20);

                // Cek username unik
                $cek = $conn->prepare("SELECT id FROM users WHERE username = ?");
                $cek->bind_param("s", $username);
                $cek->execute();
                if ($cek->get_result()->num_rows > 0) {
                    $username = $username . $g['id'];
                }
                $cek->close();

                $stmt = $conn->prepare("INSERT INTO users (username, password, role, referensi_id, nama_lengkap, status) VALUES (?, ?, 'guru', ?, ?, 'aktif')");
                $stmt->bind_param("ssis", $username, $hash, $g['id'], $g['nama_lengkap']);
                if ($stmt->execute()) $created++;
                $stmt->close();
            }

            $success = "$created akun guru berhasil dibuat! Silakan catat password masing-masing.";
        }
    }
}

// Ambil guru yang belum punya akun
$guru_belum_akun = $conn->query("
    SELECT g.id, g.nama_lengkap, g.nip AS niy
    FROM guru g
    LEFT JOIN users u ON u.referensi_id = g.id AND u.role = 'guru'
    WHERE u.id IS NULL AND g.status = 'aktif'
    ORDER BY g.nama_lengkap ASC
");

// Ambil semua akun guru
$sql_akun = "
    SELECT u.*, g.nip AS niy, g.mata_kuliah
    FROM users u
    LEFT JOIN guru g ON u.referensi_id = g.id
    WHERE u.role = 'guru'
";
if ($search) {
    $sw = "%$search%";
    $sql_akun .= " AND (u.nama_lengkap LIKE ? OR u.username LIKE ? OR g.nip LIKE ? OR g.niy LIKE ?)";
    $stmt = $conn->prepare($sql_akun);
    $stmt->bind_param("ssss", $sw, $sw, $sw, $sw);
    $stmt->execute();
    $akun_guru = $stmt->get_result();
} else {
    $akun_guru = $conn->query($sql_akun . " ORDER BY u.nama_lengkap ASC");
}

require_once __DIR__ . '/../../includes/header.php';

// Hitung statistik
$total_akun = $akun_guru->num_rows;
$akun_aktif = 0;
$akun_nonaktif = 0;
$temp_akun = $akun_guru;
while ($a = $temp_akun->fetch_assoc()) {
    if ($a['status'] == 'aktif') $akun_aktif++; else $akun_nonaktif++;
}
$akun_guru ? $akun_guru->data_seek(0) : null;
$belum_akun = $guru_belum_akun->num_rows;
?>

<style>
/* ═══════════════════════════════════════
   PAGE: Akun Login Guru — Premium Design
   ═══════════════════════════════════════ */

/* ── Hero ── */
.akun-hero {
    background: linear-gradient(135deg, #4c1d95 0%, #6d28d9 30%, #8b5cf6 60%, #a78bfa 100%);
    border-radius: 22px; padding: 1.8rem 2.2rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.4rem;
    box-shadow: 0 12px 40px rgba(109,40,217,0.35);
}
.akun-hero::before {
    content: ''; position: absolute; top: -90px; right: -70px;
    width: 300px; height: 300px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 65%);
    border-radius: 50%;
}
.akun-hero::after {
    content: ''; position: absolute; bottom: -50px; left: 20%;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 65%);
    border-radius: 50%;
}
.akun-hero h4 { font-size: 1.3rem; font-weight: 800; margin-bottom: 0.15rem; position: relative; z-index: 1; letter-spacing: -0.3px; }
.akun-hero p { font-size: 0.82rem; opacity: 0.85; margin-bottom: 0; position: relative; z-index: 1; }
.akun-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.15); padding: 0.35em 0.9em;
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    backdrop-filter: blur(8px); border: 1px solid rgba(255,255,255,0.18);
}
.akun-hero .hero-actions .btn {
    border-radius: 10px; font-size: 0.75rem; font-weight: 600;
    padding: 0.45rem 1rem; border: 1.5px solid rgba(255,255,255,0.35);
    transition: all 0.25s ease; backdrop-filter: blur(6px);
}
.akun-hero .hero-actions .btn:hover {
    background: #fff; color: #4c1d95; border-color: #fff;
    transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

/* ── Stat Cards ── */
.akun-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.8rem; margin-bottom: 1.2rem; }
.akun-stat {
    background: #fff; border-radius: 14px; padding: 1rem 1.1rem;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 0.8rem;
    transition: all 0.25s ease; position: relative; overflow: hidden;
}
.akun-stat:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
.akun-stat .stat-icon {
    width: 44px; height: 44px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; flex-shrink: 0;
}
.akun-stat .stat-value { font-size: 1.5rem; font-weight: 800; line-height: 1; color: #0f172a; }
.akun-stat .stat-label { font-size: 0.68rem; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.3px; }

/* ── Cards ── */
.akun-card {
    background: #fff; border-radius: 16px; overflow: hidden;
    box-shadow: 0 1px 8px rgba(0,0,0,0.04); border: 1px solid #f1f5f9;
    transition: all 0.25s ease;
}
.akun-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.07); }
.akun-card-header {
    padding: 1rem 1.3rem; font-weight: 700; font-size: 0.88rem;
    color: #1e293b; border-bottom: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 0.6rem;
}
.akun-card-header .hdr-icon {
    width: 32px; height: 32px; border-radius: 9px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.85rem; color: #fff;
}
.akun-card-body { padding: 1.3rem; }

/* ── Form ── */
.akun-form .form-label { font-size: 0.78rem; font-weight: 600; color: #475569; margin-bottom: 0.3rem; }
.akun-form .form-control, .akun-form .form-select {
    border-radius: 10px; border: 1.5px solid #e2e8f0; font-size: 0.82rem;
    padding: 0.55rem 0.85rem; background: #f8fafc;
    transition: all 0.25s ease;
}
.akun-form .form-control:focus, .akun-form .form-select:focus {
    border-color: #8b5cf6; box-shadow: 0 0 0 3px rgba(139,92,246,0.1); background: #fff;
}
.akun-form .btn-submit {
    border-radius: 10px; font-size: 0.82rem; font-weight: 700;
    padding: 0.6rem 1.2rem; border: none;
    transition: all 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.akun-form .btn-submit:hover { transform: translateY(-2px); }

/* ── Table ── */
.akun-table { width: 100%; font-size: 0.78rem; margin-bottom: 0; border-collapse: collapse; }
.akun-table thead th {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b; background: #f8fafc;
    padding: 0.7rem 0.7rem; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}
.akun-table tbody td {
    padding: 0.6rem 0.7rem; border-bottom: 1px solid #f1f5f9;
    vertical-align: middle; transition: background 0.15s ease;
}
.akun-table tbody tr:hover td { background: #faf5ff; }
.akun-table tbody tr:last-child td { border-bottom: none; }

/* ── Avatar ── */
.akun-avatar {
    width: 36px; height: 36px; border-radius: 10px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.75rem; font-weight: 700; color: #fff;
    flex-shrink: 0; box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

/* ── Badges ── */
.badge-akun-aktif { background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #065f46; font-size: 0.68rem; font-weight: 700; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-akun-nonaktif { background: #f1f5f9; color: #64748b; font-size: 0.68rem; font-weight: 600; padding: 0.3em 0.6em; border-radius: 6px; }
.badge-nip { font-size: 0.68rem; font-family: 'SF Mono','Consolas',monospace; background: #f1f5f9; color: #475569; padding: 0.2em 0.5em; border-radius: 5px; }
.badge-mapel-akun { background: linear-gradient(135deg, #ede9fe, #ddd6fe); color: #6d28d9; font-size: 0.68rem; font-weight: 600; padding: 0.3em 0.6em; border-radius: 6px; }

/* ── Action btns ── */
.akun-aksi { display: flex; gap: 4px; justify-content: center; }
.akun-aksi .btn {
    width: 32px; height: 32px; padding: 0; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem; border: 1.5px solid; transition: all 0.2s ease;
}
.akun-aksi .btn:hover { transform: translateY(-2px); }

/* ── Info card ── */
.akun-info {
    background: linear-gradient(135deg, #faf5ff, #f5f3ff);
    border-radius: 12px; padding: 1rem 1.1rem;
    border: 1px solid #ede9fe;
}
.akun-info h6 { font-size: 0.82rem; font-weight: 700; color: #6d28d9; margin-bottom: 0.5rem; }
.akun-info ul { padding-left: 1.1rem; margin-bottom: 0; }
.akun-info li { font-size: 0.75rem; color: #64748b; margin-bottom: 0.3rem; line-height: 1.5; }

/* ── Row stagger ── */
.akun-table tbody tr { opacity: 0; animation: akunRowIn 0.35s ease forwards; }
@keyframes akunRowIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }

/* ── Empty state ── */
.akun-empty { padding: 3rem 1rem; text-align: center; }
.akun-empty i { font-size: 3rem; color: #ddd6fe; margin-bottom: 0.7rem; display: block; }
.akun-empty p { color: #94a3b8; font-size: 0.85rem; margin-bottom: 0; }

/* ── Responsive ── */
@media (max-width: 991.98px) {
    .akun-stats { grid-template-columns: repeat(2, 1fr); }
    .akun-hero .d-flex { flex-direction: column; gap: 0.8rem; }
    .akun-hero .hero-actions { width: 100%; display: flex; flex-wrap: wrap; gap: 0.4rem; }
    .akun-hero .hero-actions .btn { flex: 1; min-width: 100px; }
}
@media (max-width: 767.98px) {
    .akun-stats { grid-template-columns: 1fr 1fr; gap: 0.5rem; }
    .akun-hero { padding: 1.3rem; border-radius: 16px; }
    .akun-hero h4 { font-size: 1.1rem; }
    .akun-table { font-size: 0.72rem; }
    .akun-table thead th, .akun-table tbody td { padding: 0.45rem 0.5rem; }
}
</style>

<!-- ═══ Hero ═══ -->
<div class="akun-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-key-fill me-2"></i>Akun Login Guru</h1>
            <p>Kelola akun login untuk semua guru — buat, reset, aktifkan/nonaktifkan</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="hero-badge"><i class="bi bi-people me-1"></i><?= $total_akun ?> Akun</span>
            <span class="hero-badge"><i class="bi bi-person-plus me-1"></i><?= $belum_akun ?> Belum Punya</span>
            <div class="hero-actions d-flex gap-2 flex-wrap">
                <a href="<?= base_url('/pages/guru/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <a href="<?= base_url('/pages/guru/cetak_akun.php') ?>" class="btn btn-light" target="_blank">
                    <i class="bi bi-printer me-1"></i> Cetak Akun
                </a>
            </div>
        </div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius:12px; border:none; font-size:0.85rem;">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $error ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius:12px; border:none; font-size:0.85rem;">
        <i class="bi bi-check-circle-fill me-2"></i><?= $success ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php
// Flash message untuk password reset (ditampilkan sekali saja)
if (isset($_SESSION['_reset_password_flash'])) {
    $resetFlash = $_SESSION['_reset_password_flash'];
    unset($_SESSION['_reset_password_flash']);
?>
    <div class="alert alert-warning alert-dismissible fade show" role="alert" style="border-radius:12px; border:2px solid #f59e0b; font-size:0.85rem;">
        <div class="d-flex align-items-start gap-2">
            <i class="bi bi-key-fill" style="font-size:1.3rem; color:#d97706;"></i>
            <div>
                <strong>Password baru untuk <?= e($resetFlash['user']) ?>:</strong><br>
                <code style="font-size:1rem; background:#fff; padding:0.3em 0.6em; border-radius:6px; border:1px solid #fbbf24; display:inline-block; margin:0.3em 0; letter-spacing:1px;"><?= e($resetFlash['password']) ?></code>
                <br><small class="text-muted"><i class="bi bi-exclamation-triangle me-1"></i>Simpan password ini sekarang! Tidak akan ditampilkan lagi.</small>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php } ?>

<!-- ═══ Stat Cards ═══ -->
<div class="akun-stats">
    <div class="akun-stat">
        <div class="stat-icon" style="background:#f5f3ff; color:#8b5cf6;"><i class="bi bi-key-fill"></i></div>
        <div>
            <div class="stat-value"><?= $total_akun ?></div>
            <div class="stat-label">Total Akun</div>
        </div>
    </div>
    <div class="akun-stat">
        <div class="stat-icon" style="background:#ecfdf5; color:#10b981;"><i class="bi bi-check-circle-fill"></i></div>
        <div>
            <div class="stat-value"><?= $akun_aktif ?></div>
            <div class="stat-label">Aktif</div>
        </div>
    </div>
    <div class="akun-stat">
        <div class="stat-icon" style="background:#fef2f2; color:#ef4444;"><i class="bi bi-pause-circle-fill"></i></div>
        <div>
            <div class="stat-value"><?= $akun_nonaktif ?></div>
            <div class="stat-label">Nonaktif</div>
        </div>
    </div>
    <div class="akun-stat">
        <div class="stat-icon" style="background:#fef3c7; color:#d97706;"><i class="bi bi-person-plus-fill"></i></div>
        <div>
            <div class="stat-value"><?= $belum_akun ?></div>
            <div class="stat-label">Belum Punya Akun</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- ═══ Form Buat Akun ═══ -->
    <div class="col-lg-4">
        <div class="akun-card">
            <div class="akun-card-header">
                <span class="hdr-icon" style="background:linear-gradient(135deg, #8b5cf6, #a78bfa);"><i class="bi bi-person-plus"></i></span>
                Buat Akun Baru
            </div>
            <div class="akun-card-body akun-form">
                <?php if ($guru_belum_akun->num_rows > 0): ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="buat_akun">
                    <div class="mb-3">
                        <label class="form-label">Pilih Guru</label>
                        <select name="guru_id" class="form-select" required>
                            <option value="">-- Pilih Guru --</option>
                            <?php
                            $guru_belum_akun ? $guru_belum_akun->data_seek(0) : null;
                            while ($g = $guru_belum_akun->fetch_assoc()): ?>
                                <option value="<?= $g['id'] ?>"><?= e($g['nama_lengkap']) ?> (<?= e($g['nip'] ?? '-') ?>)</option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required placeholder="Masukkan username">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required minlength="8" placeholder="Minimal 8 karakter">
                    </div>
                    <button type="submit" class="btn btn-submit btn-primary w-100" style="background:linear-gradient(135deg, #8b5cf6, #a78bfa); box-shadow: 0 4px 14px rgba(139,92,246,0.35);">
                        <i class="bi bi-check-circle me-1"></i> Buat Akun
                    </button>
                </form>

                <div class="my-3" style="border-top:2px dashed #e9d5ff;"></div>

                <!-- Buat Semua Akun -->
                <form method="POST" onsubmit="return confirm('Buat akun untuk semua guru yang belum punya akun?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="buat_semua">
                    <div class="mb-3">
                        <label class="form-label">Default Password (Semua Guru)</label>
                        <input type="password" name="default_password" class="form-control" placeholder="Minimal 8 karakter" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-submit w-100" style="background:linear-gradient(135deg, #059669, #10b981); color:#fff; box-shadow: 0 4px 14px rgba(16,185,129,0.35);">
                        <i class="bi bi-people me-1"></i> Buat Semua Akun (<?= $belum_akun ?> guru)
                    </button>
                </form>
                <?php else: ?>
                <div class="text-center py-3">
                    <div style="width:64px; height:64px; border-radius:50%; background:linear-gradient(135deg, #d1fae5, #a7f3d0); display:inline-flex; align-items:center; justify-content:center; margin-bottom:0.8rem;">
                        <i class="bi bi-check-circle" style="font-size:1.8rem; color:#059669;"></i>
                    </div>
                    <p class="fw-bold mb-1" style="color:#065f46;">Semua Sudah Terdaftar!</p>
                    <small style="color:#94a3b8;">Semua guru aktif sudah memiliki akun login</small>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Info Card -->
        <div class="akun-card mt-3">
            <div class="akun-card-body">
                <div class="akun-info">
                    <h6><i class="bi bi-shield-check me-1"></i> Hak Akses Guru</h6>
                    <ul>
                        <li>Akses <strong>Manajemen Data</strong></li>
                        <li>Akses <strong>Kurikulum</strong></li>
                        <li>Akses <strong>Rombel</strong></li>
                        <li>Tidak bisa akses <strong>Tata Usaha</strong> & <strong>Sistem</strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ Daftar Akun ═══ -->
    <div class="col-lg-8">
        <div class="akun-card">
            <div class="akun-card-header">
                <span class="hdr-icon" style="background:linear-gradient(135deg, #6366f1, #818cf8);"><i class="bi bi-list-ul"></i></span>
                Daftar Akun Guru
                <span style="margin-left:auto; font-size:0.72rem; font-weight:600; color:#8b5cf6; background:#f5f3ff; padding:0.3em 0.7em; border-radius:8px;"><?= $total_akun ?> akun</span>
            </div>
            <div class="akun-card-body" style="padding-top:0.8rem;">
                <!-- Search -->
                <form method="GET" class="mb-3">
                    <div class="input-group" style="max-width:320px;">
                        <span class="input-group-text" style="background:#f8fafc; border:1.5px solid #e2e8f0; border-right:none; border-radius:10px 0 0 10px; font-size:0.8rem; color:#94a3b8;">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" name="search" class="form-control" placeholder="Cari nama, username, atau NIP..." value="<?= e($search) ?>" style="border-radius:0 10px 10px 0; font-size:0.82rem; padding:0.5rem 0.8rem;">
                        <?php if ($search): ?>
                            <a href="<?= base_url('/pages/guru/akun.php') ?>" class="btn btn-outline-secondary" style="border-radius:0 10px 10px 0; font-size:0.78rem;">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="akun-table">
                        <thead>
                            <tr>
                                <th width="35">#</th>
                                <th width="40"></th>
                                <th>Nama / NIP</th>
                                <th>Username</th>
                                <th>Mata Pelajaran</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th class="text-center" width="100">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $avatarColors = [
                                ['#8b5cf6','#7c3aed'], ['#6366f1','#4f46e5'], ['#ec4899','#db2777'],
                                ['#f59e0b','#d97706'], ['#10b981','#059669'], ['#ef4444','#dc2626'],
                            ];
                            $no = 1;
                            while ($row = $akun_guru->fetch_assoc()):
                                $colorIdx = ($no - 1) % count($avatarColors);
                            ?>
                            <tr style="animation-delay: <?= min($no * 0.03, 0.6) ?>s;">
                                <td style="color:#94a3b8; font-weight:600;"><?= $no++ ?></td>
                                <td>
                                    <div class="akun-avatar" style="background:linear-gradient(135deg, <?= $avatarColors[$colorIdx][0] ?>, <?= $avatarColors[$colorIdx][1] ?>);">
                                        <?= e(strtoupper(mb_substr($row['nama_lengkap'], 0, 1, 'UTF-8'))) ?>
                                    </div>
                                </td>
                                <td>
                                    <strong style="color:#0f172a; font-size:0.82rem;"><?= e($row['nama_lengkap']) ?></strong><br>
                                    <span class="badge-nip"><?= e($row['niy'] ?? $row['nip'] ?? '-') ?></span>
                                </td>
                                <td><code style="font-size:0.72rem; color:#6d28d9; background:#f5f3ff; padding:0.15em 0.45em; border-radius:4px;"><?= e($row['username']) ?></code></td>
                                <td>
                                    <?php if (!empty($row['mata_kuliah'])): ?>
                                        <span class="badge-mapel-akun"><?= e($row['mata_kuliah']) ?></span>
                                    <?php else: ?>
                                        <span style="color:#cbd5e1;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['status'] == 'aktif'): ?>
                                        <span class="badge-akun-aktif"><i class="bi bi-check-circle-fill me-1"></i>Aktif</span>
                                    <?php else: ?>
                                        <span class="badge-akun-nonaktif"><i class="bi bi-x-circle-fill me-1"></i>Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td><small style="color:#94a3b8;"><?= $row['last_login'] ? date('d M Y H:i', strtotime($row['last_login'])) : '<span style="color:#cbd5e1;">Belum login</span>' ?></small></td>
                                <td>
                                    <div class="akun-aksi">
                                        <!-- Kartu Login -->
                                        <a href="kartu_login.php?id=<?= $row['id'] ?>" class="btn" target="_blank" title="Lihat Kartu Login" style="border-color:#c4b5fd; color:#7c3aed;">
                                            <i class="bi bi-credit-card"></i>
                                        </a>
                                        <!-- Reset Password -->
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Reset password akun ini? Password baru akan ditampilkan SETELAH reset.')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reset_password">
                                            <input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                            <button type="submit" class="btn btn-outline-warning" title="Reset Password (12 char random)" style="border-color:#fbbf24; color:#d97706;">
                                                <i class="bi bi-key"></i>
                                            </button>
                                        </form>
                                        <!-- Toggle Status -->
                                        <form method="POST" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                            <input type="hidden" name="new_status" value="<?= $row['status'] == 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                            <button type="submit" class="btn" title="<?= $row['status'] == 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                                    style="<?= $row['status'] == 'aktif' ? 'border-color:#e2e8f0; color:#94a3b8;' : 'border-color:#86efac; color:#059669;' ?>">
                                                <i class="bi bi-<?= $row['status'] == 'aktif' ? 'pause-circle' : 'play-circle' ?>"></i>
                                            </button>
                                        </form>
                                        <!-- Hapus -->
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus akun ini?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="hapus_akun">
                                            <input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger" title="Hapus Akun">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if ($total_akun === 0): ?>
                            <tr>
                                <td colspan="8">
                                    <div class="akun-empty">
                                        <i class="bi bi-key"></i>
                                        <p>Belum ada akun guru dibuat</p>
                                        <small style="color:#cbd5e1;">Gunakan form di sebelah kiri untuk membuat akun baru</small>
                                    </div>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
