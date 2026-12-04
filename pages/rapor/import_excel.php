<?php
$page_title = 'Import Excel e-Rapor';
require_once __DIR__ . '/../../includes/auth.php';
// Import massal dapat membuat/ubah tahun_ajaran aktif → admin only
require_admin();

$message = '';
$messageType = '';
$preview = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    // Handle file upload
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
        // Validasi ekstensi dan ukuran file
        $raporExt = strtolower(pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($raporExt, ['xlsx', 'xls'])) {
            $message = 'Format file tidak didukung! Gunakan .xlsx atau .xls';
            $messageType = 'danger';
        } elseif ($_FILES['excel_file']['size'] > 10485760) { // Max 10MB
            $message = 'File terlalu besar! Maksimal 10MB.';
            $messageType = 'danger';
        } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $raporMime = $finfo->file($_FILES['excel_file']['tmp_name']);
        $raporAllowedMime = ['application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/xml', 'text/xml', 'application/octet-stream'];
        if (!in_array($raporMime, $raporAllowedMime, true)) {
            $message = 'Tipe file tidak valid! Hanya file Excel yang diizinkan.';
            $messageType = 'danger';
        } else {
        $tmpFile = $_FILES['excel_file']['tmp_name'];

        // Try to read via COM (Windows)
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            try {
                $excel = new COM("Excel.Application");
                $excel->Visible = false;
                $excel->DisplayAlerts = false;
                $wb = $excel->Workbooks->Open($tmpFile);

                $imported = ['sekolah' => 0, 'siswa' => 0, 'nilai' => 0, 'absensi' => 0, 'mapel' => 0];

                // === 1. Update Sekolah ===
                $ws = $wb->Sheets->Item("Data_Sekolah");
                $nama_sek = trim($ws->Cells(6, 4)->Value2 ?? '');
                $kepsek = trim($ws->Cells(7, 4)->Value2 ?? '');
                $nip_kepsek = trim($ws->Cells(8, 4)->Value2 ?? '');
                $alamat = trim($ws->Cells(17, 4)->Value2 ?? '');

                if ($nama_sek) {
                    $cek = $conn->query("SELECT id FROM sekolah LIMIT 1")->fetch_assoc();
                    if ($cek) {
                        $stmt = $conn->prepare("UPDATE sekolah SET nama_sekolah=?, kepala_sekolah=?, nip_kepsek=?, alamat=? WHERE id=?");
                        $stmt->bind_param("ssssi", $nama_sek, $kepsek, $nip_kepsek, $alamat, $cek['id']);
                    } else {
                        $stmt = $conn->prepare("INSERT INTO sekolah (nama_sekolah, kepala_sekolah, nip_kepsek, alamat) VALUES (?,?,?,?)");
                        $stmt->bind_param("ssss", $nama_sek, $kepsek, $nip_kepsek, $alamat);
                    }
                    $stmt->execute();
                    $stmt->close();
                    $imported['sekolah'] = 1;
                }

                // === 2. Update Tahun Ajaran ===
                $ta_nama = trim($ws->Cells(16, 4)->Value2 ?? '2025/2026');
                $semester = trim($ws->Cells(15, 4)->Value2 ?? 'I ( Satu )');
                $semester_db = (strpos($semester, 'I') === 0 && strpos($semester, 'II') === false) ? 'Ganjil' : 'Genap';

                $stmt_cek = $conn->prepare("SELECT id FROM tahun_ajaran WHERE nama=? AND semester=?");
                $stmt_cek->bind_param("ss", $ta_nama, $semester_db);
                $stmt_cek->execute();
                $cek_ta = $stmt_cek->get_result()->fetch_assoc();
                $stmt_cek->close();
                if (!$cek_ta) {
                    $conn->query("UPDATE tahun_ajaran SET is_aktif=0");
                    $stmt_ins = $conn->prepare("INSERT INTO tahun_ajaran (nama, semester, is_aktif) VALUES (?, ?, 1)");
                    $stmt_ins->bind_param("ss", $ta_nama, $semester_db);
                    $stmt_ins->execute();
                    $stmt_ins->close();
                } else {
                    $conn->query("UPDATE tahun_ajaran SET is_aktif=0");
                    $stmt_upd = $conn->prepare("UPDATE tahun_ajaran SET is_aktif=1 WHERE id=?");
                    $stmt_upd->bind_param("i", $cek_ta['id']);
                    $stmt_upd->execute();
                    $stmt_upd->close();
                }

                // === 3. Update Mapel/Jabatan from KKM sheet ===
                $ws_kkm = $wb->Sheets->Item("KKM");
                $mapel_list = [];
                for ($r = 7; $r <= 27; $r++) {
                    $nama_mapel = trim($ws_kkm->Cells($r, 9)->Value2 ?? '');
                    $kode = trim($ws_kkm->Cells($r, 10)->Value2 ?? '');
                    if ($nama_mapel && $kode) {
                        $mapel_list[] = ['nama' => $nama_mapel, 'kode' => $kode];
                    }
                }
                foreach ($mapel_list as $mp) {
                    $stmt_cek = $conn->prepare("SELECT id FROM jabatan WHERE kode=?");
                    $stmt_cek->bind_param("s", $mp['kode']);
                    $stmt_cek->execute();
                    $cek = $stmt_cek->get_result()->fetch_assoc();
                    $stmt_cek->close();
                    if (!$cek) {
                        $stmt = $conn->prepare("INSERT INTO jabatan (kode, nama_jabatan) VALUES (?, ?)");
                        $stmt->bind_param("ss", $mp['kode'], $mp['nama']);
                        $stmt->execute();
                        $stmt->close();
                        $imported['mapel']++;
                    }
                }

                // === 4. Update Rombel (VIII B) ===
                $kelas_nama = trim($ws->Cells(11, 4)->Value2 ?? 'VIII B');
                $nama_wali = trim($ws->Cells(12, 4)->Value2 ?? '');
                $nik_wali = trim($ws->Cells(13, 4)->Value2 ?? '');

                // Ensure guru wali exists
                $guru_id = null;
                if ($nama_wali) {
                    $like_nama = '%' . $nama_wali . '%';
                    $stmt_cek = $conn->prepare("SELECT id FROM guru WHERE nama_lengkap LIKE ? OR nip=? LIMIT 1");
                    $stmt_cek->bind_param("ss", $like_nama, $nik_wali);
                    $stmt_cek->execute();
                    $cek_g = $stmt_cek->get_result()->fetch_assoc();
                    $stmt_cek->close();
                    if (!$cek_g) {
                        $stmt_ins = $conn->prepare("INSERT INTO guru (nip, nama_lengkap, jenis_kelamin, status) VALUES (?, ?, 'P', 'aktif')");
                        $stmt_ins->bind_param("ss", $nik_wali, $nama_wali);
                        $stmt_ins->execute();
                        $guru_id = intval($stmt_ins->insert_id);
                        $stmt_ins->close();
                    } else {
                        $guru_id = intval($cek_g['id']);
                    }
                }

                $ta_aktif = $conn->query("SELECT id FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
                $ta_id = $ta_aktif['id'] ?? null;

                $stmt_cek = $conn->prepare("SELECT id FROM rombel WHERE nama_kelas=? LIMIT 1");
                $stmt_cek->bind_param("s", $kelas_nama);
                $stmt_cek->execute();
                $cek_rombel = $stmt_cek->get_result()->fetch_assoc();
                $stmt_cek->close();
                if (!$cek_rombel) {
                    $stmt = $conn->prepare("INSERT INTO rombel (nama_kelas, tingkat, wali_kelas_id, tahun_ajaran_id) VALUES (?, 8, ?, ?)");
                    $stmt->bind_param("sii", $kelas_nama, $guru_id, $ta_id);
                    $stmt->execute();
                    $rombel_id = intval($conn->insert_id);
                    $stmt->close();
                } else {
                    $rombel_id = intval($cek_rombel['id']);
                    if ($guru_id) {
                        $stmt_upd = $conn->prepare("UPDATE rombel SET wali_kelas_id=? WHERE id=?");
                        $stmt_upd->bind_param("ii", $guru_id, $rombel_id);
                        $stmt_upd->execute();
                        $stmt_upd->close();
                    }
                }

                // === 5. Import Siswa ===
                $ws_siswa = $wb->Sheets->Item("Data_Siswa (EDIT)");
                for ($r = 6; $r <= 40; $r++) {
                    $nama = trim($ws_siswa->Cells($r, 4)->Value2 ?? '');
                    if (!$nama) continue;

                    $nis = trim($ws_siswa->Cells($r, 2)->Value2 ?? '');
                    $nisn = trim($ws_siswa->Cells($r, 3)->Value2 ?? '');
                    $tmp_lahir = trim($ws_siswa->Cells($r, 6)->Value2 ?? '');
                    $tgl_raw = $ws_siswa->Cells($r, 7)->Value2 ?? '';
                    $jk = trim($ws_siswa->Cells($r, 8)->Value2 ?? 'P');

                    // Convert Excel serial date
                    $tgl_lahir = null;
                    if ($tgl_raw && is_numeric($tgl_raw)) {
                        $tgl_lahir = date('Y-m-d', ($tgl_raw - 25569) * 86400);
                    } elseif ($tgl_raw && strtotime($tgl_raw)) {
                        $tgl_lahir = date('Y-m-d', strtotime($tgl_raw));
                    }

                    $jk_db = (strtoupper($jk) === 'L') ? 'L' : 'P';

                    $stmt_cek = $conn->prepare("SELECT id FROM siswa WHERE nama_lengkap=? AND rombel_id=?");
                    $stmt_cek->bind_param("si", $nama, $rombel_id);
                    $stmt_cek->execute();
                    $cek_s = $stmt_cek->get_result()->fetch_assoc();
                    $stmt_cek->close();
                    if (!$cek_s) {
                        $stmt = $conn->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, rombel_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'aktif')");
                        $stmt->bind_param("ssssssi", $nis, $nisn, $nama, $jk_db, $tmp_lahir, $tgl_lahir, $rombel_id);
                        $stmt->execute();
                        $siswa_id = intval($conn->insert_id);
                        $stmt->close();
                        $imported['siswa']++;
                    } else {
                        $siswa_id = intval($cek_s['id']);
                        // Update NIS/NISN
                        $stmt_upd = $conn->prepare("UPDATE siswa SET nis=?, nisn=? WHERE id=?");
                        $stmt_upd->bind_param("ssi", $nis, $nisn, $siswa_id);
                        $stmt_upd->execute();
                        $stmt_upd->close();
                    }
                }

                // === 6. Import Nilai ===
                $ws_nilai = $wb->Sheets->Item("Input Nilai (EDIT)");
                $ta_id_val = $ta_id;

                for ($r = 5; $r <= 30; $r++) {
                    $nama = trim($ws_nilai->Cells($r, 2)->Value2 ?? '');
                    if (!$nama) continue;

                    // Find siswa
                    $stmt_cek = $conn->prepare("SELECT id FROM siswa WHERE nama_lengkap=? AND rombel_id=? LIMIT 1");
                    $stmt_cek->bind_param("si", $nama, $rombel_id);
                    $stmt_cek->execute();
                    $siswa_row = $stmt_cek->get_result()->fetch_assoc();
                    $stmt_cek->close();
                    if (!$siswa_row) continue;
                    $siswa_id = intval($siswa_row['id']);

                    // Mapel columns: C=PAIBP, D=PP, E=B.Indo, F=MTK, G=IPA, H=IPS, I=B.Inggris, J=Seni Rupa, K=PJOK, L=Informatika, M=B.Sunda, N=B.Arab, O=Sirah
                    $col_map = [
                        3 => 'PAIBP', 4 => 'PP', 5 => 'B.Ing', 6 => 'MTK',
                        7 => 'IPA', 8 => 'IPS', 9 => 'B.Inggris', 10 => 'Seni',
                        11 => 'PJOK', 12 => 'Informatika', 13 => 'B.Sunda', 14 => 'B.Arab', 15 => 'Sirah'
                    ];

                    foreach ($col_map as $col => $kode) {
                        $nilai = $ws_nilai->Cells($r, $col)->Value2;
                        if ($nilai === null || $nilai === '') continue;
                        $nilai = floatval($nilai);

                        $stmt_cek = $conn->prepare("SELECT id FROM jabatan WHERE kode=? LIMIT 1");
                        $stmt_cek->bind_param("s", $kode);
                        $stmt_cek->execute();
                        $jabatan = $stmt_cek->get_result()->fetch_assoc();
                        $stmt_cek->close();
                        if (!$jabatan) continue;
                        $jabatan_id = intval($jabatan['id']);

                        // Predikat
                        if ($nilai >= 90) $pred = 'A';
                        elseif ($nilai >= 80) $pred = 'B';
                        elseif ($nilai >= 70) $pred = 'C';
                        elseif ($nilai >= 60) $pred = 'D';
                        else $pred = 'E';

                        $stmt_cek2 = $conn->prepare("SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=?");
                        $stmt_cek2->bind_param("iii", $siswa_id, $jabatan_id, $rombel_id);
                        $stmt_cek2->execute();
                        $cek_n = $stmt_cek2->get_result()->fetch_assoc();
                        $stmt_cek2->close();
                        if (!$cek_n) {
                            $stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir, predikat, tahun_ajaran_id) VALUES (?, ?, ?, 0, 0, ?, ?, ?, ?)");
                            $stmt->bind_param("iiiddsi", $siswa_id, $jabatan_id, $rombel_id, $nilai, $pred, $ta_id_val);
                        } else {
                            $stmt = $conn->prepare("UPDATE nilai SET tugas=0, uts=0, uas=?, nilai_akhir=?, predikat=?, tahun_ajaran_id=? WHERE id=?");
                            $stmt->bind_param("ddsii", $nilai, $pred, $ta_id_val, $cek_n['id']);
                        }
                        $stmt->execute();
                        $stmt->close();
                        $imported['nilai']++;
                    }

                    // === 7. Program Al-Quran (Qiroah & Tahfidz) ===
                    $qiroah_val = trim($ws_nilai->Cells($r, 16)->Value2 ?? '');
                    $tahfidz_val = trim($ws_nilai->Cells($r, 17)->Value2 ?? '');
                    $hafalan_terakhir = trim($ws_nilai->Cells($r, 18)->Value2 ?? '');

                    // Qiroah
                    $cek_q = $conn->query("SELECT id FROM jabatan WHERE kode='Qiroah' LIMIT 1")->fetch_assoc();
                    if (!$cek_q) {
                        $stmt_q = $conn->prepare("INSERT INTO jabatan (kode, nama_jabatan) VALUES ('Qiroah', 'Qiroah')");
                        $stmt_q->execute();
                        $q_id = $conn->insert_id;
                        $stmt_q->close();
                    } else { $q_id = $cek_q['id']; }

                    if ($qiroah_val) {
                        $cek_nq = fetch_one($conn, "SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=?", [$siswa_id, $q_id, $rombel_id], "iii");
                        if (!$cek_nq) {
                            $stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir, predikat, tahun_ajaran_id) VALUES (?, ?, ?, 0, 0, 0, 0, ?, ?)");
                            $stmt->bind_param("iiisi", $siswa_id, $q_id, $rombel_id, $qiroah_val, $ta_id_val);
                        } else {
                            $stmt = $conn->prepare("UPDATE nilai SET predikat=? WHERE id=?");
                            $stmt->bind_param("si", $qiroah_val, $cek_nq['id']);
                        }
                        $stmt->execute();
                        $stmt->close();
                        $imported['nilai']++;
                    }

                    // Tahfidz
                    $cek_t = $conn->query("SELECT id FROM jabatan WHERE kode='Tahfidz' LIMIT 1")->fetch_assoc();
                    if (!$cek_t) {
                        $stmt_t = $conn->prepare("INSERT INTO jabatan (kode, nama_jabatan) VALUES ('Tahfidz', 'Tahfidz')");
                        $stmt_t->execute();
                        $t_id = $conn->insert_id;
                        $stmt_t->close();
                    } else { $t_id = $cek_t['id']; }

                    if ($tahfidz_val) {
                        $cek_nt = fetch_one($conn, "SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=?", [$siswa_id, $t_id, $rombel_id], "iii");
                        if (!$cek_nt) {
                            $stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir, predikat, tahun_ajaran_id) VALUES (?, ?, ?, 0, 0, 0, 0, ?, ?)");
                            $stmt->bind_param("iiisi", $siswa_id, $t_id, $rombel_id, $tahfidz_val, $ta_id_val);
                        } else {
                            $stmt = $conn->prepare("UPDATE nilai SET predikat=? WHERE id=?");
                            $stmt->bind_param("si", $tahfidz_val, $cek_nt['id']);
                        }
                        $stmt->execute();
                        $stmt->close();
                        $imported['nilai']++;
                    }

                    // === 8. Absensi ===
                    $sakit = intval($ws_nilai->Cells($r, 28)->Value2 ?? 0);
                    $izin = intval($ws_nilai->Cells($r, 29)->Value2 ?? 0);
                    if ($sakit > 0 || $izin > 0) {
                        // Delete old absensi for this student in this rombel
                        $stmt_del = $conn->prepare("DELETE FROM absensi_siswa WHERE siswa_id=? AND rombel_id=?");
                        $stmt_del->bind_param("ii", $siswa_id, $rombel_id);
                        $stmt_del->execute();
                        $stmt_del->close();
                        // Insert sakit days
                        $stmt_abs = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status) VALUES (?, ?, ?, 'sakit')");
                        for ($d = 0; $d < $sakit; $d++) {
                            $date = date('Y-m-d', strtotime("-$d days"));
                            $stmt_abs->bind_param("iis", $siswa_id, $rombel_id, $date);
                            $stmt_abs->execute();
                        }
                        $stmt_abs->close();
                        // Insert izin days
                        $stmt_abs2 = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status) VALUES (?, ?, ?, 'izin')");
                        for ($d = 0; $d < $izin; $d++) {
                            $date = date('Y-m-d', strtotime("-$d days"));
                            $stmt_abs2->bind_param("iis", $siswa_id, $rombel_id, $date);
                            $stmt_abs2->execute();
                        }
                        $stmt_abs2->close();
                        $imported['absensi']++;
                    }

                    // === 8. Ekstrakurikuler ===
                    $pramuka = trim($ws_nilai->Cells($r, 20)->Value2 ?? '');
                    $pencak = trim($ws_nilai->Cells($r, 21)->Value2 ?? '');
                    $bpis = trim($ws_nilai->Cells($r, 22)->Value2 ?? '');

                    $ekskul_data = ['wajib' => [], 'pilihan' => []];
                    if ($pramuka) $ekskul_data['wajib'][] = ['nama' => 'Pramuka', 'predikat' => $pramuka, 'keterangan' => 'Aktif'];
                    if ($pencak) $ekskul_data['wajib'][] = ['nama' => 'Pencak Silat', 'predikat' => $pencak, 'keterangan' => 'Aktif'];
                    if ($bpis) $ekskul_data['pilihan'][] = ['nama' => 'BPIS', 'predikat' => $bpis, 'keterangan' => 'Aktif'];

                    $ekskul_json = json_encode($ekskul_data);

                    // Upsert rapor
                    $cek_r = fetch_one($conn, "SELECT id FROM rapor WHERE siswa_id=? AND rombel_id=?", [$siswa_id, $rombel_id], "ii");
                    if (!$cek_r) {
                        $stmt = $conn->prepare("INSERT INTO rapor (siswa_id, rombel_id, ekskul) VALUES (?, ?, ?)");
                        $stmt->bind_param("iis", $siswa_id, $rombel_id, $ekskul_json);
                    } else {
                        $stmt = $conn->prepare("UPDATE rapor SET ekskul=? WHERE id=?");
                        $stmt->bind_param("si", $ekskul_json, $cek_r['id']);
                    }
                    $stmt->execute();
                    $stmt->close();
                }

                $wb->Close(false);
                $excel->Quit();
                @unlink($tmpFile);

                $message = "Import berhasil! Sekolah: {$imported['sekolah']}, Mapel: {$imported['mapel']}, Siswa: {$imported['siswa']}, Nilai: {$imported['nilai']}, Absensi: {$imported['absensi']}";
                $messageType = 'success';

            } catch (Exception $ex) {
                $message = "Error COM: " . $ex->getMessage();
                $messageType = 'danger';
            }
        } else {
            $message = "Import Excel hanya support di Windows (COM Object)";
            $messageType = 'warning';
        }
        } // end validasi mime else
        } // end validasi else
    } else {
        $message = "File gagal diupload!";
        $messageType = 'danger';
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.page-hero {
    background: linear-gradient(135deg, #059669 0%, #10b981 50%, #34d399 100%);
    border-radius: 16px; padding: 1.2rem 1.5rem; color: #fff;
    margin-bottom: 1rem; box-shadow: 0 4px 20px rgba(16,185,129,0.3);
}
.page-hero h4 { font-size: 1.1rem; font-weight: 700; }
.page-hero p { font-size: 0.78rem; opacity: 0.85; margin-bottom: 0; }
.import-card {
    border: none; border-radius: 14px; overflow: hidden;
    box-shadow: 0 2px 16px rgba(0,0,0,0.06);
}
.import-zone {
    border: 2px dashed #d1d5db; border-radius: 12px;
    padding: 2rem; text-align: center; cursor: pointer;
    transition: all 0.3s ease; background: #f9fafb;
}
.import-zone:hover { border-color: #10b981; background: #f0fdf4; }
.import-zone.dragover { border-color: #059669; background: #d1fae5; }
.import-zone input[type="file"] { display: none; }
.import-zone .icon { font-size: 2.5rem; color: #9ca3af; margin-bottom: 0.5rem; }
.import-zone .label { font-size: 0.85rem; color: #6b7280; font-weight: 600; }
.import-zone .sublabel { font-size: 0.75rem; color: #9ca3af; }
</style>

<div class="page-hero">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h4><i class="bi bi-file-earmark-excel me-2"></i>Import Excel e-Rapor</h4>
            <p>Import data dari file Excel (.xlsx) ke database e-Rapor</p>
        </div>
        <a href="<?= base_url('/pages/rapor/index.php') ?>" class="btn btn-outline-light btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
        <i class="bi bi-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-1"></i>
        <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card import-card">
            <div class="card-header" style="background:linear-gradient(180deg,#f8fafc,#f1f5f9); font-weight:700;">
                <i class="bi bi-upload me-1" style="color:#059669;"></i> Upload File Excel
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" id="importForm">
                    <?= csrf_field() ?>
                    <div class="import-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                        <input type="file" name="excel_file" id="fileInput" accept=".xlsx,.xls" required onchange="handleFile(this)">
                        <div class="icon"><i class="bi bi-file-earmark-excel"></i></div>
                        <div class="label" id="fileLabel">Klik atau seret file Excel ke sini</div>
                        <div class="sublabel">Format: .xlsx (e-Rapor SMP Kurikulum Merdeka)</div>
                    </div>
                    <div class="mt-3 text-center">
                        <button type="submit" class="btn btn-success" id="btnImport" disabled>
                            <i class="bi bi-cloud-upload me-1"></i> Import Sekarang
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card import-card">
            <div class="card-header" style="background:linear-gradient(180deg,#f8fafc,#f1f5f9); font-weight:700;">
                <i class="bi bi-info-circle me-1" style="color:#059669;"></i> Format Excel
            </div>
            <div class="card-body" style="font-size:0.78rem;">
                <h6 class="fw-bold mb-2">Sheet yang di-import:</h6>
                <ol class="mb-3">
                    <li><strong>Data_Sekolah</strong> — Nama sekolah, kepsek, alamat, wali kelas</li>
                    <li><strong>Data_Siswa (EDIT)</strong> — NIS, NISN, nama siswa, JK, tempat/tanggal lahir</li>
                    <li><strong>Input Nilai (EDIT)</strong> — Nilai 15 mapel + ekstrakurikuler + absensi</li>
                    <li><strong>KKM</strong> — Daftar mata pelajaran & kode</li>
                </ol>
                <h6 class="fw-bold mb-2">Yang di-update:</h6>
                <ul class="mb-0">
                    <li>Data sekolah & tahun ajaran</li>
                    <li>Daftar mata pelajaran (jabatan)</li>
                    <li>Data siswa & rombel</li>
                    <li>Nilai per siswa per mapel</li>
                    <li>Data absensi (sakit/izin)</li>
                    <li>Data ekstrakurikuler</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script>
function handleFile(input) {
    var label = document.getElementById('fileLabel');
    var btn = document.getElementById('btnImport');
    if (input.files.length > 0) {
        label.textContent = input.files[0].name;
        label.style.color = '#059669';
        btn.disabled = false;
    }
}

var dropZone = document.getElementById('dropZone');
dropZone.addEventListener('dragover', function(e) { e.preventDefault(); dropZone.classList.add('dragover'); });
dropZone.addEventListener('dragleave', function() { dropZone.classList.remove('dragover'); });
dropZone.addEventListener('drop', function(e) {
    e.preventDefault();
    dropZone.classList.remove('dragover');
    var input = document.getElementById('fileInput');
    input.files = e.dataTransfer.files;
    handleFile(input);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
