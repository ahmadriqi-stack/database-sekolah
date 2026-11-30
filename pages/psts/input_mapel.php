<?php
$page_title = 'Input Nilai PSTS per Mapel';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/psts_schema.php';

$jabatan_id = intval($_GET['jabatan_id'] ?? 0);
if (!$jabatan_id) { set_flash('danger', 'Mata pelajaran tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

ensure_psts_tables($conn);

// Data mapel
$mapel = fetch_one($conn, "SELECT * FROM jabatan WHERE id=?", [$jabatan_id], "i");
if (!$mapel) { set_flash('danger', 'Mata pelajaran tidak ditemukan'); redirect(base_url('/pages/psts/index.php')); }

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? 0;

// Filter kelas
$filter_kelas = intval($_GET['kelas'] ?? 0);
$is_admin = (get_user_role() === 'admin');

// Privilege GET: non-admin hanya boleh buka rombel miliknya
if (!$is_admin && $filter_kelas > 0 && !is_wali_kelas($conn, $filter_kelas)) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
    redirect(base_url('/pages/psts/index.php'));
    exit;
}

// Query siswa
// Filter siswa berdasarkan tingkat mata pelajaran
$mapel_tingkat = intval($mapel['tingkat'] ?? 0);

$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
$params = []; $types = '';
if ($filter_kelas) { $sql .= " AND s.rombel_id=?"; $params[] = $filter_kelas; $types .= 'i'; }
// Non-admin: hanya siswa di rombel yang diwalikan
if (!$is_admin) {
    $sql .= " AND r.wali_kelas_id=?";
    $params[] = get_current_guru_id();
    $types .= 'i';
}
// Filter by mapel tingkat: tingkat 0 = semua, 89 = kelas 8 & 9, lainnya = spesifik
if ($mapel_tingkat === 89) {
    $sql .= " AND r.tingkat IN (8,9)";
} elseif ($mapel_tingkat > 0) {
    $sql .= " AND r.tingkat=?";
    $params[] = $mapel_tingkat;
    $types .= 'i';
}
$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql); $stmt->bind_param($types, ...$params); $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

// Existing data
$existing = [];
$ex_rows = fetch_all($conn, "SELECT * FROM psts WHERE jabatan_id=? AND tahun_ajaran_id=?", [$jabatan_id, $ta_id], "ii");
foreach ($ex_rows as $r) { $existing[$r['siswa_id']] = $r; }

if ($is_admin) {
    $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $stmt_rb = $conn->prepare("SELECT id, nama_kelas FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $stmt_rb->bind_param("i", get_current_guru_id());
    $stmt_rb->execute();
    $rombels = $stmt_rb->get_result();
}

// PROSES SIMPAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $ta_id = $ta_aktif['id'] ?? null;

    $skipped = 0;
    foreach (($_POST['nilai'] ?? []) as $siswa_id => $v) {
        $siswa_id = intval($siswa_id);
        $sh1  = floatval($v['sh1'] ?? 0);
        $sh2  = floatval($v['sh2'] ?? 0);
        $pst  = floatval($v['psts'] ?? 0);
        $rata = floatval($v['rata'] ?? 0);
        $kktp = floatval($v['kktp'] ?? 75);

        // Get rombel_id from siswa
        $siswa_data = fetch_one($conn, "SELECT rombel_id FROM siswa WHERE id=?", [$siswa_id], "i");
        if (!$siswa_data) { $skipped++; continue; }
        $rombel_id = intval($siswa_data['rombel_id'] ?? 0);

        // Privilege: guru hanya boleh tulis untuk siswa di rombel yang diwalikan
        if (!$is_admin && !is_wali_kelas($conn, $rombel_id)) {
            $skipped++;
            continue;
        }

        $chk = fetch_one($conn, "SELECT id FROM psts WHERE siswa_id=? AND jabatan_id=? AND tahun_ajaran_id=?", [$siswa_id, $jabatan_id, intval($ta_id)], "iii");
        if ($chk) {
            $stmt = $conn->prepare("UPDATE psts SET sumatif_harian_1=?,sumatif_harian_2=?,psts=?,rata_rata_kelas=?,kktp=?,tahun_ajaran_id=?,rombel_id=? WHERE siswa_id=? AND jabatan_id=? AND tahun_ajaran_id=?");
            $stmt->bind_param("dddddiiiii", $sh1,$sh2,$pst,$rata,$kktp,$ta_id,$rombel_id,$siswa_id,$jabatan_id,$ta_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO psts (siswa_id,jabatan_id,rombel_id,tahun_ajaran_id,sumatif_harian_1,sumatif_harian_2,psts,rata_rata_kelas,kktp) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("iiiiddddd", $siswa_id,$jabatan_id,$rombel_id,$ta_id,$sh1,$sh2,$pst,$rata,$kktp);
        }
        $stmt->execute(); $stmt->close();
    }

    if ($skipped > 0 && $skipped === count($_POST['nilai'] ?? [])) {
        set_flash('danger', 'Akses ditolak — Anda bukan wali kelas siswa yang dipilih.');
    } else {
        set_flash('success', 'Nilai PSTS ' . e($mapel['nama_jabatan']) . ' berhasil disimpan!'
            . ($skipped ? " ($skipped siswa dilewati — bukan wali kelas)" : ''));
    }
    redirect(base_url("/pages/psts/input_mapel.php?jabatan_id=$jabatan_id" . ($filter_kelas ? "&kelas=$filter_kelas" : '')));
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.psts-inp { max-width:1100px; margin:0 auto; }
.hdr-psts {
    background:linear-gradient(135deg,#7c3aed,#a855f7); border-radius:16px;
    padding:1.2rem 1.5rem; color:#fff; margin-bottom:1rem;
    box-shadow:0 8px 30px rgba(124,58,237,0.3);
}
.inp-tbl-wrap {
    background:#fff; border-radius:14px; overflow:hidden; margin-bottom:1rem;
    box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1px solid #f1f5f9;
}
.inp-tbl { width:100%; font-size:0.82rem; border-collapse:collapse; }
.inp-tbl th {
    font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:0.3px;
    color:#64748b; background:#faf5ff; padding:0.7rem 0.5rem;
    border-bottom:2px solid #e9d5ff; text-align:center; white-space:nowrap;
}
.inp-tbl td { padding:0.5rem 0.4rem; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
.inp-num {
    width:75px; text-align:center; border:1.5px solid #e2e8f0; border-radius:8px;
    padding:0.35rem 0.4rem; font-size:0.82rem; font-weight:600;
}
.inp-num:focus { border-color:#7c3aed; box-shadow:0 0 0 3px rgba(124,58,237,0.1); outline:none; }
.inp-num.auto { background:#f5f3ff; color:#6d28d9; font-weight:700; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.inp-tbl tbody tr').forEach(function(tr){
        var sh1  = tr.querySelector('input[name*="[sh1]"]');
        var sh2  = tr.querySelector('input[name*="[sh2]"]');
        var psts = tr.querySelector('input[name*="[psts]"]');
        var rata = tr.querySelector('input[name*="[rata]"]');
        if (!sh1 || !sh2 || !psts || !rata) return;

        function hitung(){
            var a = parseFloat(sh1.value)||0, b = parseFloat(sh2.value)||0, c = parseFloat(psts.value)||0;
            if (a > 0 || b > 0 || c > 0) {
                var avg = (a + b + c) / 3;
                rata.value = avg % 1 === 0 ? avg : avg.toFixed(2);
            } else {
                rata.value = '';
            }
        }
        sh1.addEventListener('input', hitung);
        sh2.addEventListener('input', hitung);
        psts.addEventListener('input', hitung);
        rata.classList.add('auto');
        rata.readOnly = true;
        hitung();
    });
});
</script>

<div class="psts-inp">
    <!-- HEADER -->
    <div class="hdr-psts">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="bi bi-pencil-square me-2"></i>Input Nilai: <?= e($mapel['nama_jabatan']) ?></h4>
                <p class="mb-0 opacity-75" style="font-size:0.82rem;">Penilaian Sumatif Tengah Semester — <?= $ta_aktif ? e($ta_aktif['nama']) : '-' ?></p>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <a href="<?= base_url('/pages/psts/download_psts.php?jabatan_id=' . $jabatan_id . '&kelas=' . $filter_kelas) ?>" class="btn btn-success btn-sm" target="_blank">
                    <i class="bi bi-download me-1"></i>Download
                </a>
                <a href="<?= base_url('/pages/psts/cetak_psts.php?jabatan_id=' . $jabatan_id . '&kelas=' . $filter_kelas) ?>" class="btn btn-primary btn-sm" target="_blank">
                    <i class="bi bi-printer me-1"></i>Cetak
                </a>
            </div>
        </div>
    </div>

    <!-- FILTER -->
    <div class="card mb-3" style="border-radius:12px; border:1px solid #f1f5f9;">
        <div class="card-body py-2">
            <form method="GET" class="d-flex align-items-center gap-2">
                <input type="hidden" name="jabatan_id" value="<?= $jabatan_id ?>">
                <label class="form-label mb-0 fw-semibold" style="font-size:0.8rem; color:#64748b;">Filter Kelas:</label>
                <select name="kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="">Semua Kelas</option>
                    <?php while ($r = $rombels->fetch_assoc()): ?>
                        <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                    <?php endwhile; ?>
                </select>
            </form>
        </div>
    </div>

    <form method="POST">
        <?= csrf_field() ?>

        <!-- TABEL INPUT NILAI -->
        <div class="inp-tbl-wrap">
            <div class="table-responsive">
                <table class="inp-tbl">
                    <thead>
                        <tr>
                            <th width="30">No</th>
                            <th style="text-align:left; padding-left:8px;">Nama Siswa</th>
                            <th width="85">Sumatif<br>Harian 1</th>
                            <th width="85">Sumatif<br>Harian 2</th>
                            <th width="75">PSTS</th>
                            <th width="85">Rata-rata<br>Kelas</th>
                            <th width="80">KKTP</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; while ($s = $result->fetch_assoc()):
                        $ex = $existing[$s['id']] ?? null;
                    ?>
                        <tr>
                            <td class="text-center"><?= $no++ ?></td>
                            <td style="text-align:left; padding-left:8px;">
                                <strong><?= e($s['nama_lengkap']) ?></strong>
                                <div style="font-size:0.7rem; color:#94a3b8;"><?= e($s['nama_kelas']) ?></div>
                            </td>
                            <td class="text-center"><input type="number" name="nilai[<?= $s['id'] ?>][sh1]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['sumatif_harian_1'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $s['id'] ?>][sh2]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['sumatif_harian_2'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $s['id'] ?>][psts]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['psts'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $s['id'] ?>][rata]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['rata_rata_kelas'] : '' ?>"></td>
                            <td class="text-center"><input type="number" name="nilai[<?= $s['id'] ?>][kktp]" class="inp-num" min="0" max="100" step="0.01" value="<?= $ex ? $ex['kktp'] : '75' ?>"></td>
                        </tr>
                    <?php endwhile; ?>
                    <?php if ($no === 1): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data siswa</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SUBMIT -->
        <div class="text-end mb-4">
            <a href="<?= base_url('/pages/psts/index.php') ?>" class="btn btn-secondary me-2">
                <i class="bi bi-x-circle me-1"></i>Batal
            </a>
            <button type="submit" class="btn btn-primary btn-lg px-5">
                <i class="bi bi-save me-2"></i>Simpan Nilai <?= e($mapel['nama_jabatan']) ?>
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
