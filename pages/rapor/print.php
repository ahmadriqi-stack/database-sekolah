<?php
/**
 * Print Rekap Nilai — tabel ringkas, cocok untuk cetak langsung ke kertas
 */
$page_title = 'Print Rekap Nilai';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

$filter_kelas = intval($_GET['kelas'] ?? 0);
$filter_nama = trim($_GET['nama'] ?? '');

// Wali kelas hanya boleh cetak rekap rombel yang diampunya
if (get_user_role() !== 'admin' && $filter_kelas > 0 && !is_wali_kelas($conn, $filter_kelas)) {
    http_response_code(403);
    echo 'Akses ditolak — hanya wali kelas rombel tersebut';
    exit;
}

$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$semester = $ta_aktif['semester'] ?? 'Ganjil';
$tahun_nama = $ta_aktif['nama'] ?? date('Y') . '/' . (date('Y') + 1);
$semester_romawi = ($semester === 'Ganjil') ? 'I ( Satu )' : 'II ( Dua )';

if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match($jab_tingkat, $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($kt <= 0) return true;
        if ($jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

$all_mapel = [];
$rs_mapel = $conn->query("SELECT id, kode, nama_jabatan, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");
if ($rs_mapel) {
    while ($m = $rs_mapel->fetch_assoc()) $all_mapel[] = $m;
}

$sql = "SELECT s.*, r.nama_kelas, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.status='aktif'";
$params = []; $types = '';
if ($filter_kelas) {
    $sql .= " AND s.rombel_id = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($filter_nama) {
    $sql .= " AND s.nama_lengkap LIKE ?";
    $params[] = "%$filter_nama%";
    $types .= 's';
}
$sql .= " ORDER BY r.tingkat, r.nama_kelas, s.nama_lengkap";

if ($types) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}
$total_showing = $result->num_rows;

// Nilai per siswa
$nilai_stats = [];
while ($s = $result->fetch_assoc()) {
    $sid = intval($s['id']);
    $stmt_n = $conn->prepare("SELECT COUNT(*) AS jml FROM nilai WHERE siswa_id=? AND rombel_id=?");
    $stmt_n->bind_param("ii", $sid, $s['rombel_id']);
    if ($stmt_n->execute()) {
        $r = $stmt_n->get_result()->fetch_assoc();
        $nilai_stats[$sid] = intval($r['jml']);
    }
    $stmt_n->close();
}
$result ? $result->data_seek(0) : null;

$sekolah = $conn->query("SELECT * FROM sekolah LIMIT 1")->fetch_assoc();
if (!is_array($sekolah)) $sekolah = [];
$nama_sekolah = $sekolah['nama_sekolah'] ?? 'SMPIT SALSABILA';
$kota = $sekolah['kota'] ?? 'Bekasi';

require_once __DIR__ . '/../../includes/header.php';
?>
<link href="<?= base_url('/assets/css/rapor.css') ?>" rel="stylesheet">
<style>
    .rp-print-header { text-align:center; border-bottom: 3px double #000; padding-bottom: 8px; margin-bottom: 12px; }
    .rp-print-title { font-size: 14pt; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin: 0; }
    .rp-print-sub { font-size: 10.5pt; font-weight: 700; text-transform: uppercase; margin: 1px 0; }
    .rp-print-meta { font-size: 9pt; margin-top: 3px; color: #475569; }
    .rp-print-table { width: 100%; border-collapse: collapse; font-size: 8pt; margin-bottom: 14px; }
    .rp-print-table th, .rp-print-table td { border: 1px solid #9ca3af; padding: 3px 5px; vertical-align: top; text-align: center; }
    .rp-print-table th { background: #e5e7eb; font-weight: 700; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.3px; }
    .rp-print-table td.name { text-align: left; font-weight: 700; }
    .rp-print-table td.empty { background: #fff; }
    .rp-print-summary { display: flex; gap: 14px; justify-content: space-between; margin-top: 8px; font-size: 8.5pt; color: #475569; }
    .rp-no-print { display: block; margin-bottom: 10px; text-align: right; }
    .rp-page-break { page-break-after: always; break-after: page; }
    @media print {
        body { background: none !important; margin: 0 !important; }
        .no-print { display: none !important; }
        .container { width: 100%; max-width: none; margin: 0; }
        tr, .rp-print-table { page-break-inside: avoid; }
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    }
</style>

<div class="container">
    <div class="no-print d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0"><i class="bi bi-printer me-2"></i>Print Rekap Nilai</h5>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i> Cetak / Simpan PDF</button>
            <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
        </div>
    </div>

    <div class="rp-print-header">
        <div class="rp-print-title">REKAP NILAI PESERTA DIDIK</div>
        <div class="rp-print-sub"><?= htmlspecialchars($nama_sekolah) ?></div>
        <div class="rp-print-meta">
            <?= htmlspecialchars($tahun_nama) ?> · Semester <?= htmlspecialchars($semester_romawi) ?>
            <span style="float:right;">Dicetak: <?= date('d M Y H:i') ?></span>
        </div>
    </div>

    <div class="no-print card mb-3" style="border:none; border-radius:14px; box-shadow:0 2px 12px rgba(0,0,0,0.06);">
        <div class="card-body py-2 px-3">
            <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
                <div style="flex:1; min-width:200px;">
                    <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Pilih Kelas</label>
                    <select name="kelas" class="form-select form-select-sm">
                        <option value="">-- Semua Kelas --</option>
                        <?php
                        $rombels = $conn->query("SELECT id, nama_kelas FROM rombel ORDER BY tingkat, nama_kelas");
                        while ($r = $rombels->fetch_assoc()):
                        ?>
                            <option value="<?= $r['id'] ?>" <?= $filter_kelas == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div style="flex:1; min-width:180px;">
                    <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#475569;">Cari Nama</label>
                    <input type="text" name="nama" class="form-control form-control-sm" style="width:100%;" placeholder="Masukkan nama siswa..." value="<?= e($filter_nama) ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Terapkan</button>
                <?php if ($filter_kelas || $filter_nama): ?>
                    <a href="<?= base_url('/pages/rapor/print.php') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-circle me-1"></i> Reset</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($total_showing === 0): ?>
        <div class="text-center text-muted py-5">
            <i class="bi bi-inbox" style="font-size:2.5rem; display:block; margin-bottom:0.5rem;"></i>
            <p>Tidak ada data siswa ditemukan</p>
        </div>
    <?php else: ?>
    <table class="rp-print-table">
        <thead>
            <tr>
                <th style="width:5%;">No</th>
                <th style="width:20%;">Nama Siswa</th>
                <th style="width:10%;">Kelas</th>
                <th style="width:10%;">Nilai</th>
                <th style="width:12%;">S</th>
                <th style="width:10%;">I</th>
                <th style="width:10%;">T</th>
                <th style="width:10%;">Rapor</th>
                <th style="width:13%;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $no = 1;
            $faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
            while ($row = $result->fetch_assoc()):
                $sid = $row['id'];
                $jml = $nilai_stats[$sid] ?? 0;
                $stmt_cek = $conn->prepare("SELECT COUNT(*) AS jml FROM rapor WHERE siswa_id=? AND rombel_id=?");
                $stmt_cek->bind_param("ii", $sid, $row['rombel_id']);
                $stmt_cek->execute();
                $ada_rapor = $stmt_cek->get_result()->fetch_assoc()['jml'] > 0;
                $stmt_cek->close();

                $abs = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
                $tahun_awal = intval(substr($tahun_nama, 0, 4));
                if ($semester === 'Ganjil') { $b_awal = "$tahun_awal-07-01"; $b_akhir = "$tahun_awal-12-31"; }
                else { $b_awal = ($tahun_awal + 1) . "-01-01"; $b_akhir = ($tahun_awal + 1) . "-06-30"; }
                $stmt_abs = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ? GROUP BY status");
                if ($stmt_abs) {
                    $stmt_abs->bind_param("iss", $sid, $b_awal, $b_akhir);
                    if ($stmt_abs->execute()) {
                        $ar = $stmt_abs->get_result();
                        while ($a = $ar->fetch_assoc()) {
                            if (isset($abs[$a['status']])) $abs[$a['status']] = intval($a['jumlah']);
                        }
                        $ar->free();
                    }
                    $stmt_abs->close();
                }
            ?>
            <tr<?= ($no % 2 === 0) ? ' class="empty"' : '' ?>>
                <td><?= $no++ ?></td>
                <td class="name"><?= e($row['nama_lengkap']) ?></td>
                <td><?= e($row['nama_kelas']) ?></td>
                <td class="fw-bold"><?= $jml ?></td>
                <td class="text-danger fw-bold"><?= $abs['sakit'] ?></td>
                <td class="text-primary fw-bold"><?= $abs['izin'] ?></td>
                <td class="text-danger fw-bold"><?= $abs['alpha'] ?></td>
                <td><span class="badge <?= $ada_rapor ? 'bg-success' : 'bg-secondary' ?>"><?= $ada_rapor ? 'Ada' : 'Belum' ?></span></td>
                <td>
                    <a href="cetak.php?id=<?= $sid ?>" class="btn btn-sm btn-outline-primary" title="Cetak Raport" target="_blank"><i class="bi bi-journal-text"></i></a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="fw-bold">Total Siswa Ditampilkan</td>
                <td class="fw-bold" colspan="6"><?= $total_showing ?></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
