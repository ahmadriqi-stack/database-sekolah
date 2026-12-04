<?php
$page_title = 'Input Absensi Guru';
require_once __DIR__ . '/../../includes/auth.php';
// Absensi guru hanya admin — guru biasa tidak boleh menghapus/menulis ulang absensi seluruh guru
require_admin();

$tanggal = $_GET['tanggal'] ?? null;
if (!$tanggal) {
    // Toleransi jika ada query param ter-encode (seperti ?%3Ftanggal%3D=... atau ?tanggal)
    foreach ($_GET as $k => $v) {
        if (strpos($k, 'tanggal') !== false && is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $tanggal = $v;
            break;
        }
    }
}
// Validasi format tanggal
if (!$tanggal || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
} else {
    $parts = explode('-', $tanggal);
    if (!checkdate(intval($parts[1]), intval($parts[2]), intval($parts[0]))) {
        $tanggal = date('Y-m-d');
    }
}

// Proses simpan — HANDLE POST DULU sebelum query apapun
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $tanggal_post = $_POST['tanggal'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_post)) {
        $tanggal_post = date('Y-m-d');
    } else {
        $parts = explode('-', $tanggal_post);
        if (!checkdate(intval($parts[1]), intval($parts[2]), intval($parts[0]))) {
            $tanggal_post = date('Y-m-d');
        }
    }
    $absensi = $_POST['absensi'] ?? [];

    try {
        // Hapus data lama untuk tanggal ini
        $stmt_del = $conn->prepare("DELETE FROM absensi_guru WHERE tanggal=?");
        $stmt_del->bind_param("s", $tanggal_post);
        $stmt_del->execute();
        $stmt_del->close();

        // Insert data baru
        $stmt = $conn->prepare("INSERT INTO absensi_guru (guru_id, tanggal, status, keterangan) VALUES (?, ?, ?, ?)");
        $saved = 0;
        foreach ($absensi as $guru_id => $data) {
            $status = $data['status'] ?? 'hadir';
            $allowed_statuses = ['hadir','sakit','izin','alpha','alpha_ta','terlambat'];
            if (!in_array($status, $allowed_statuses)) {
                $status = 'hadir';
            }
            if ($status === 'terlambat') {
                $status = 'hadir';
            }
            $ket = trim($data['keterangan'] ?? '');
            $gid = intval($guru_id);
            if ($gid > 0) {
                $stmt->bind_param("isss", $gid, $tanggal_post, $status, $ket);
                $stmt->execute();
                $saved++;
            }
        }
        $stmt->close();

        set_flash('success', 'Berhasil menyimpan ' . $saved . ' data absensi guru tanggal ' . format_tanggal($tanggal_post, 'd M Y') . '!');
    } catch (Exception $e) {
        error_log("Input absensi guru error: " . $e->getMessage());
        set_flash('danger', 'Gagal menyimpan data: ' . $e->getMessage());
    }
    // Redirect ke halaman rekap
    redirect(base_url('/pages/absensi_guru/input.php?tanggal=' . $tanggal_post));
}

// Ambil data guru aktif
$guru_list = $conn->prepare("SELECT id, nama_lengkap, nip FROM guru WHERE status='aktif' ORDER BY nama_lengkap");
$guru_list->execute();
$guru_result = $guru_list->get_result();
$total_guru = $guru_result->num_rows;

// Ambil data absensi yang sudah ada untuk tanggal ini
$existing = [];
$stmt_ex = $conn->prepare("SELECT * FROM absensi_guru WHERE tanggal=?");
$stmt_ex->bind_param("s", $tanggal);
$stmt_ex->execute();
$ex = $stmt_ex->get_result();
while ($row = $ex->fetch_assoc()) {
    $existing[$row['guru_id']] = $row;
}
$stmt_ex->close();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.absen-hero {
    background: linear-gradient(135deg, #166534 0%, #16a34a 50%, #4ade80 100%);
    border-radius: 16px; padding: 1.3rem 1.8rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.2rem;
}
.absen-hero::before {
    content: ''; position: absolute; top: -40px; right: -30px;
    width: 150px; height: 150px; background: rgba(255,255,255,0.1);
    border-radius: 50%;
}
.absen-hero h4 { font-size: 1.1rem; font-weight: 700; margin: 0; position: relative; z-index: 1; }
.absen-hero p { font-size: 0.8rem; opacity: 0.85; margin: 0.2rem 0 0; position: relative; z-index: 1; }

/* Status button group */
.status-group {
    display: flex; gap: 4px; flex-wrap: wrap;
}
.status-btn {
    position: relative; cursor: pointer;
}
.status-btn input[type="radio"] {
    position: absolute; opacity: 0; width: 0; height: 0;
}
.status-btn .status-label {
    display: inline-flex; align-items: center; gap: 3px;
    padding: 4px 10px; border-radius: 8px; font-size: 0.7rem; font-weight: 600;
    border: 1.5px solid #e2e8f0; background: #fff; color: #64748b;
    transition: all 0.2s; cursor: pointer; white-space: nowrap;
}
.status-btn .status-label:hover { transform: translateY(-1px); }
.status-btn input[type="radio"]:checked + .status-label {
    color: #fff; border-color: transparent; transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}
.status-btn input[type="radio"]:checked + .status-label.hadir { background: #16a34a; }
.status-btn input[type="radio"]:checked + .status-label.sakit { background: #eab308; color: #713f12; }
.status-btn input[type="radio"]:checked + .status-label.izin { background: #0ea5e9; }
.status-btn input[type="radio"]:checked + .status-label.alpha { background: #ef4444; }
.status-btn input[type="radio"]:checked + .status-label.alpha_ta { background: #6b7280; }

/* Table */
.absen-table { font-size: 0.78rem; margin-bottom: 0; }
.absen-table thead th {
    font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.5px; color: #64748b; background: #f0fdf4;
    padding: 0.65rem 0.7rem; border-bottom: 2px solid #e2e8f0;
}
.absen-table tbody td { padding: 0.5rem 0.7rem; vertical-align: middle; }
.absen-table tbody tr { transition: background 0.2s; }
.absen-table tbody tr:hover { background: #f0fdf4; }
.absen-table tbody tr:nth-child(even) { background: #f8fafc; }
.absen-table tbody tr:nth-child(even):hover { background: #f0fdf4; }

.guru-name { font-weight: 600; font-size: 0.8rem; }
.guru-nip { font-size: 0.7rem; color: #94a3b8; font-family: monospace; }

/* Saved badge */
.saved-badge {
    display: inline-flex; align-items: center; gap: 4px;
    background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0;
    border-radius: 8px; padding: 2px 8px; font-size: 0.65rem; font-weight: 600;
    margin-top: 4px;
}

/* Save button */
.btn-save {
    background: linear-gradient(135deg, #16a34a, #22c55e);
    border: none; border-radius: 12px; padding: 0.6rem 2rem;
    font-weight: 700; font-size: 0.85rem; color: #fff;
    transition: all 0.3s; box-shadow: 0 4px 15px rgba(22,163,74,0.3);
}
.btn-save:hover {
    transform: translateY(-2px); box-shadow: 0 8px 25px rgba(22,163,74,0.4);
    color: #fff;
}
.btn-save:active { transform: translateY(0); }
</style>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/absensi_guru/index.php') ?>">Absensi Guru</a></li>
        <li class="breadcrumb-item active">Input Absensi</li>
    </ol>
</nav>

<div class="absen-hero">
    <h4><i class="bi bi-pencil-square me-2"></i>Input Absensi Guru</h4>
    <p>Pilih tanggal, tentukan status kehadiran setiap guru, lalu klik Simpan</p>
</div>

<form method="POST" id="absensiForm">
    <?= csrf_field() ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <div class="row align-items-center g-2">
                <div class="col-auto">
                    <label for="filterTanggal" class="form-label fw-semibold mb-0" style="font-size:0.8rem;">
                        <i class="bi bi-calendar-event me-1" style="color:#16a34a;"></i>Tanggal:
                    </label>
                </div>
                <div class="col-auto d-flex align-items-center gap-1">
                    <input type="text" id="filterTanggal" name="tanggal" class="form-control form-control-sm" value="<?= e($tanggal) ?>" required
                           placeholder="YYYY-MM-DD" maxlength="10"
                           style="border-radius:10px; font-size:0.82rem; font-weight:600; border:1.5px solid #d1d5db; width:140px;">
                    <button type="button" class="btn btn-sm btn-outline-success" id="btnPilihTanggal"
                            style="border-radius:8px; font-size:0.75rem; padding:4px 10px; font-weight:600;">
                        <i class="bi bi-arrow-right-short"></i> Pilih
                    </button>
                </div>
                <div class="col-auto">
                    <span class="badge" style="background:#f0fdf4; color:#16a34a; font-size:0.72rem; padding:6px 12px; border-radius:10px; border:1px solid #bbf7d0;">
                        <i class="bi bi-people-fill me-1"></i><?= $total_guru ?> Guru Aktif
                    </span>
                </div>
                <?php if (!empty($existing)): ?>
                <div class="col-auto">
                    <span class="badge" style="background:#eff6ff; color:#2563eb; font-size:0.72rem; padding:6px 12px; border-radius:10px; border:1px solid #bfdbfe;">
                        <i class="bi bi-check2-all me-1"></i>Sudah diisi
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center" style="background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:0.6rem 1rem;">
            <span style="font-size:0.82rem; font-weight:700;">
                <i class="bi bi-list-check me-1" style="color:#16a34a;"></i>
                Daftar Guru — <?= date('d M Y', strtotime($tanggal)) ?>
            </span>
            <small style="color:#94a3b8;">Klik status kehadiran lalu Simpan</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table absen-table">
                    <thead>
                        <tr>
                            <th style="width:40px;">No</th>
                            <th>Nama Guru</th>
                            <th>NIY</th>
                            <th>Status Kehadiran</th>
                            <th style="min-width:150px;">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        $guru_result ? $guru_result->data_seek(0) : null;
                        while ($g = $guru_result->fetch_assoc()):
                            $current = $existing[$g['id']]['status'] ?? 'hadir';
                            $saved_ket = $existing[$g['id']]['keterangan'] ?? '';
                        ?>
                        <tr>
                            <td style="color:#94a3b8; font-weight:600;"><?= $no++ ?></td>
                            <td>
                                <div class="guru-name"><?= e($g['nama_lengkap']) ?></div>
                            </td>
                            <td><span class="guru-nip"><?= e($g['nip'] ?? '—') ?></span></td>
                            <td>
                                <div class="status-group">
                                    <?php
                                    $opts = [
                                        'hadir'   => ['hadir',   'bi-check-circle-fill', 'Hadir'],
                                        'sakit'   => ['sakit',   'bi-thermometer-half',  'Sakit'],
                                        'izin'    => ['izin',    'bi-envelope-paper',    'Izin'],
                                        'alpha'   => ['alpha',   'bi-x-circle-fill',     'Alpha'],
                                        'alpha_ta'=> ['alpha_ta','bi-dash-circle-fill',  'Alpha TA'],
                                    ];
                                    foreach ($opts as $val => $cfg):
                                    ?>
                                    <div class="status-btn">
                                        <input type="radio"
                                               id="status_<?= $g['id'] ?>_<?= $val ?>"
                                               name="absensi[<?= $g['id'] ?>][status]"
                                               value="<?= $val ?>"
                                               <?= ($current === $val) ? 'checked' : '' ?>>
                                        <label class="status-label <?= $cfg[0] ?>" for="status_<?= $g['id'] ?>_<?= $val ?>">
                                            <i class="bi <?= $cfg[1] ?>"></i><?= $cfg[2] ?>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($saved_ket || $current !== 'hadir'): ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="text"
                                       name="absensi[<?= $g['id'] ?>][keterangan]"
                                       class="form-control form-control-sm"
                                       placeholder="Keterangan..."
                                       value="<?= e($saved_ket) ?>"
                                       style="font-size:0.75rem; border-radius:8px;">
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3 d-flex gap-2 justify-content-between">
        <a href="<?= base_url('/pages/absensi_guru/index.php') ?>" class="btn btn-secondary" style="border-radius:10px;">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
        <button type="submit" class="btn btn-save">
            <i class="bi bi-check-circle me-1"></i> Simpan Absensi
        </button>
    </div>
</form>

<script>
function gantiTanggalAbsensi(inputEl) {
    var el = inputEl || document.getElementById('filterTanggal');
    if (el && el.value) {
        window.location.href = '<?= base_url('/pages/absensi_guru/input.php') ?>?tanggal=' + encodeURIComponent(el.value);
    }
}
document.addEventListener('DOMContentLoaded', function() {
    var ft = document.getElementById('filterTanggal');
    var btn = document.getElementById('btnPilihTanggal');
    if (ft) {
        ft.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                gantiTanggalAbsensi(ft);
            }
        });
    }
    if (btn) {
        btn.addEventListener('click', function() {
            gantiTanggalAbsensi(ft);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
