<?php
/**
 * API: Simpan Nilai Bulk (AJAX)
 * Menerima JSON dan menyimpan semua nilai dalam satu transaksi.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_guru_or_admin();

// Rate limit — 10 req / 60 detik
if (!check_rate_limit('api_simpan_nilai', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Verify CSRF
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

$csrf_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
if (!verify_csrf($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
    exit;
}

$rombel_id = intval($input['rombel_id'] ?? 0);
$ta_id = intval($input['tahun_ajaran_id'] ?? 0);
$nilai_data = $input['nilai'] ?? [];
$capaian_data = $input['capaian'] ?? []; // capaian[siswa_id][jabatan_id]
$ket_belum_data = $input['keterangan_belum'] ?? [];

if (!$rombel_id || !$ta_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'rombel_id dan tahun_ajaran_id wajib']);
    exit;
}

// Validasi tahun_ajaran_id di sisi server: hanya TA aktif yang boleh diedit.
$ta_check = $conn->prepare("SELECT id, is_aktif FROM tahun_ajaran WHERE id=? LIMIT 1");
if (!$ta_check) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gagal memvalidasi tahun ajaran']);
    exit;
}
$ta_check->bind_param("i", $ta_id);
$ta_check->execute();
$ta_row = $ta_check->get_result()->fetch_assoc();
$ta_check->close();
if (!$ta_row || intval($ta_row['is_aktif']) !== 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Tahun ajaran tidak aktif atau tidak ditemukan']);
    exit;
}

// Guru mapel boleh menyimpan nilai mata pelajaran; data rapor tetap wali/admin.
$is_admin = (get_user_role() === 'admin');
if (!$is_admin && get_user_role() !== 'guru') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
    exit;
}
$can_edit_rapor = $is_admin || is_wali_kelas($conn, $rombel_id);
if (!$can_edit_rapor) {
    $capaian_data = [];
}

// Guru mapel hanya boleh menyimpan nilai untuk jabatan yang ditugaskan padanya di rombel ini.
if (!$is_admin && get_user_role() === 'guru') {
    $guru_id = get_current_guru_id();
    $allowed_stmt = $conn->prepare("SELECT jabatan_id FROM guru_jabatan WHERE guru_id=? AND rombel_id=?");
    if (!$allowed_stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Gagal validasi mapel guru']);
        exit;
    }
    $allowed_stmt->bind_param('ii', $guru_id, $rombel_id);
    $allowed_stmt->execute();
    $allowed_res = $allowed_stmt->get_result();
    $allowed_jabatan = [];
    while ($ar = $allowed_res->fetch_assoc()) {
        $allowed_jabatan[] = intval($ar['jabatan_id']);
    }
    $allowed_stmt->close();
    if (empty($allowed_jabatan)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Anda tidak ditugaskan mengajar di rombel ini']);
        exit;
    }
    foreach ($nilai_data as $siswa_id => $subjects) {
        if (!is_array($subjects)) continue;
        foreach (array_keys($subjects) as $jid) {
            if (!in_array(intval($jid), $allowed_jabatan, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Jabatan/mapel tidak ditugaskan kepada Anda']);
                exit;
            }
        }
    }
}

// Semua ID siswa dalam payload wajib aktif dan berada di rombel yang diminta.
$submitted_ids = array_unique(array_merge(
    array_keys(is_array($nilai_data) ? $nilai_data : []),
    array_keys(is_array($capaian_data) ? $capaian_data : []),
    array_keys(is_array($input['kokurikuler'] ?? null) ? $input['kokurikuler'] : []),
    array_keys(is_array($input['ekskul'] ?? null) ? $input['ekskul'] : []),
    array_keys(is_array($input['catatan'] ?? null) ? $input['catatan'] : []),
    array_keys(is_array($input['ketidakhadiran'] ?? null) ? $input['ketidakhadiran'] : [])
));
if ($submitted_ids) {
    $check_student = $conn->prepare("SELECT id FROM siswa WHERE rombel_id=? AND status='aktif' AND id=?");
    if (!$check_student) { http_response_code(500); echo json_encode(['success' => false, 'error' => 'Gagal validasi siswa']); exit; }
    foreach ($submitted_ids as $submitted_id) {
        $submitted_id = intval($submitted_id);
        if ($submitted_id <= 0) continue;
        $check_student->bind_param('ii', $rombel_id, $submitted_id);
        $check_student->execute();
        if ($check_student->get_result()->num_rows === 0) {
            $check_student->close();
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Siswa tidak termasuk rombel yang dipilih']);
            exit;
        }
    }
    $check_student->close();
}

$saved = 0;
$saved_capaian = 0;
$errors = 0;

$conn->begin_transaction();

try {
    // Siapkan prepared statements sekali saja
    $cek_stmt = $conn->prepare("SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
    $ins_stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir, predikat, tahun_ajaran_id) VALUES (?, ?, ?, 0, 0, ?, ?, ?, ?)");
    $upd_stmt = $conn->prepare("UPDATE nilai SET uas=?, nilai_akhir=?, predikat=?, tahun_ajaran_id=? WHERE id=?");
    if (!$cek_stmt || !$ins_stmt || !$upd_stmt) {
        throw new Exception('Prepare nilai gagal: ' . $conn->error);
    }

    foreach ($nilai_data as $siswa_id => $subjects) {
        $siswa_id = intval($siswa_id);
        if ($siswa_id <= 0) continue;

        foreach ($subjects as $jabatan_id => $val) {
            $jabatan_id = intval($jabatan_id);
            $val = floatval($val);
            if ($jabatan_id <= 0) continue;

            // Skip jika kosong atau 0 (biarkan yang sudah ada)
            if ($val <= 0) continue;

            // Hitung predikat
            if ($val >= 90) $pred = 'A';
            elseif ($val >= 80) $pred = 'B';
            elseif ($val >= 70) $pred = 'C';
            elseif ($val >= 60) $pred = 'D';
            else $pred = 'E';

            // Cek apakah sudah ada
            $cek_stmt->bind_param("iiii", $siswa_id, $jabatan_id, $rombel_id, $ta_id);
            $cek_stmt->execute();
            $cr = $cek_stmt->get_result();

            if ($cr->num_rows > 0) {
                $id = $cr->fetch_assoc()['id'];
                $upd_stmt->bind_param("ddsii", $val, $val, $pred, $ta_id, $id);
                $upd_stmt->execute();
            } else {
                $ins_stmt->bind_param("iiiddsi", $siswa_id, $jabatan_id, $rombel_id, $val, $val, $pred, $ta_id);
                $ins_stmt->execute();
            }
            $saved++;
        }
    }

    $cek_stmt->close();
    $ins_stmt->close();
    $upd_stmt->close();

    // ── Capaian Pembelajaran per siswa × mapel ──
    if ($can_edit_rapor && !empty($capaian_data) && is_array($capaian_data)) {
        $cp_cols = function_exists('capaian_existing_columns') ? capaian_existing_columns($conn) : [];
        $has_siswa_col = in_array('siswa_id', $cp_cols, true);
        $cp_per_siswa = $has_siswa_col
            && function_exists('capaian_per_siswa_ready')
            && capaian_per_siswa_ready($conn);

        // Query TANPA siswa_id jika kolom tidak ada (fallback per kelas)
        if ($cp_per_siswa) {
            $cek_cp = $conn->prepare("SELECT id FROM capaian_pembelajaran WHERE siswa_id=? AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
            $ins_cp = $conn->prepare("INSERT INTO capaian_pembelajaran (siswa_id, rombel_id, jabatan_id, tahun_ajaran_id, capaian_text, status_cp, keterangan_belum) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $cek_types = 'iiii';
        } elseif ($has_siswa_col) {
            $cek_cp = $conn->prepare("SELECT id FROM capaian_pembelajaran WHERE siswa_id IS NULL AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
            $ins_cp = $conn->prepare("INSERT INTO capaian_pembelajaran (siswa_id, rombel_id, jabatan_id, tahun_ajaran_id, capaian_text, status_cp, keterangan_belum) VALUES (NULL, ?, ?, ?, ?, ?, ?)");
            $cek_types = 'iii';
        } else {
            // Kolom siswa_id belum ada — jangan sentuh kolom itu sama sekali
            $cek_cp = $conn->prepare("SELECT id FROM capaian_pembelajaran WHERE jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
            $ins_cp = $conn->prepare("INSERT INTO capaian_pembelajaran (rombel_id, jabatan_id, tahun_ajaran_id, capaian_text, status_cp, keterangan_belum) VALUES (?, ?, ?, ?, ?, ?)");
            $cek_types = 'iii';
        }
        $upd_cp = $conn->prepare("UPDATE capaian_pembelajaran SET capaian_text=?, status_cp=?, keterangan_belum=? WHERE id=?");
        if (!$cek_cp || !$ins_cp || !$upd_cp) {
            throw new Exception('Prepare capaian gagal: ' . $conn->error);
        }

        if ($cp_per_siswa) {
            // ── Per siswa: 1 baris per siswa × mapel ──
            foreach ($capaian_data as $siswa_cp => $mapel_data) {
                $siswa_cp = intval($siswa_cp);
                if (!is_array($mapel_data) || $siswa_cp <= 0) continue;
                foreach ($mapel_data as $jab_cp => $text) {
                    $jab_cp = intval($jab_cp);
                    if ($jab_cp <= 0) continue;
                    $text = trim((string)$text);
                    $ket_belum = trim((string)($ket_belum_data[$siswa_cp][$jab_cp] ?? ''));
                    $status = empty($ket_belum) ? 'tercapai' : 'belum_tercapai';
                    $use_sw = $siswa_cp;
                    $cek_cp->bind_param("iiii", $use_sw, $jab_cp, $rombel_id, $ta_id);
                    $cek_cp->execute();
                    $cr = $cek_cp->get_result();
                    if ($cr->num_rows > 0) {
                        $id = $cr->fetch_assoc()['id'];
                        $upd_cp->bind_param("sssi", $text, $status, $ket_belum, $id);
                        $upd_cp->execute();
                    } else {
                        $ins_cp->bind_param("iiiisss", $use_sw, $rombel_id, $jab_cp, $ta_id, $text, $status, $ket_belum);
                        $ins_cp->execute();
                    }
                    $saved_capaian++;
                }
            }
        } else {
            // ── Mode kelas: 1 baris per mapel; ambil isi non-kosong
            //    agar siswa terakhir dengan kolom kosong tidak menimpa ──
            $agg = [];
            foreach ($capaian_data as $siswa_cp => $mapel_data) {
                if (!is_array($mapel_data)) continue;
                foreach ($mapel_data as $jab_cp => $text) {
                    $jab_cp = intval($jab_cp);
                    if ($jab_cp <= 0) continue;
                    $text = trim((string)$text);
                    $ket_belum = trim((string)($ket_belum_data[$siswa_cp][$jab_cp] ?? ''));
                    if ($text === '' && $ket_belum === '') continue;
                    if (!isset($agg[$jab_cp])) {
                        $agg[$jab_cp] = ['text' => $text, 'ket' => $ket_belum];
                    } else {
                        if ($agg[$jab_cp]['text'] === '' && $text !== '') $agg[$jab_cp]['text'] = $text;
                        if ($agg[$jab_cp]['ket'] === '' && $ket_belum !== '') $agg[$jab_cp]['ket'] = $ket_belum;
                    }
                }
            }
            foreach ($agg as $jab_cp => $vals) {
                $text = $vals['text'];
                $ket_belum = $vals['ket'];
                $status = empty($ket_belum) ? 'tercapai' : 'belum_tercapai';
                $cek_cp->bind_param("iii", $jab_cp, $rombel_id, $ta_id);
                $cek_cp->execute();
                $cr = $cek_cp->get_result();
                if ($cr->num_rows > 0) {
                    $id = $cr->fetch_assoc()['id'];
                    $upd_cp->bind_param("sssi", $text, $status, $ket_belum, $id);
                    $upd_cp->execute();
                } else {
                    if ($has_siswa_col) {
                        $use_sw = null;
                        $ins_cp->bind_param("iiiisss", $use_sw, $rombel_id, $jab_cp, $ta_id, $text, $status, $ket_belum);
                    } else {
                        $ins_cp->bind_param("iiisss", $rombel_id, $jab_cp, $ta_id, $text, $status, $ket_belum);
                    }
                    $ins_cp->execute();
                }
                $saved_capaian++;
            }
        }
        $cek_cp->close();
        $upd_cp->close();
        $ins_cp->close();
    }

    // ── Simpan Kokurikuler / Ekstrakurikuler / Catatan Wali Kelas (per siswa) ──
    $kokurikuler_data = is_array($input['kokurikuler'] ?? null) ? $input['kokurikuler'] : [];
    $ekskul_data = is_array($input['ekskul'] ?? null) ? $input['ekskul'] : [];
    $catatan_data = is_array($input['catatan'] ?? null) ? $input['catatan'] : [];
    $saved_rapor = 0;
    if ($can_edit_rapor && ($kokurikuler_data || $ekskul_data || $catatan_data)) {
        // Hanya siswa yang benar-benar dikirim di payload — jangan sentuh siswa lain
        // (payload parsial dulu menyapu kolom jadi '' untuk siswa yang tidak dikirim)
        $aktif = [];
        $sw_stmt = $conn->prepare("SELECT id FROM siswa WHERE rombel_id=? AND status='aktif'");
        if ($sw_stmt) {
            $sw_stmt->bind_param("i", $rombel_id);
            $sw_stmt->execute();
            $sw_res = $sw_stmt->get_result();
            while ($sw = $sw_res->fetch_assoc()) $aktif[intval($sw['id'])] = true;
            $sw_stmt->close();
        }
        $cek_r = $conn->prepare("SELECT id FROM rapor WHERE siswa_id=? AND rombel_id=? AND tahun_ajaran_id=?");
        if ($cek_r) {
            $payload_ids = array_unique(array_merge(
                array_map('intval', array_keys($kokurikuler_data)),
                array_map('intval', array_keys($ekskul_data)),
                array_map('intval', array_keys($catatan_data))
            ));
            foreach ($payload_ids as $sid) {
                if ($sid <= 0 || !isset($aktif[$sid])) continue;
                $has_cat = array_key_exists($sid, $catatan_data);
                $has_koku = array_key_exists($sid, $kokurikuler_data);
                $has_eks = array_key_exists($sid, $ekskul_data);
                $cat = $has_cat ? trim((string)$catatan_data[$sid]) : null;
                $koku = $has_koku ? trim((string)$kokurikuler_data[$sid]) : null;
                $eks = $has_eks ? trim((string)$ekskul_data[$sid]) : null;
                if ($has_eks && $eks !== '') {
                    $eks_parsed = ekskul_text_to_json($eks);
                    if ($eks_parsed !== null) $eks = json_encode($eks_parsed, JSON_UNESCAPED_UNICODE);
                }
                $sets = [];
                $types = '';
                $vals = [];
                if ($has_cat) { $sets[] = 'catatan_walas=?'; $types .= 's'; $vals[] = $cat; }
                if ($has_koku) { $sets[] = 'kokurikuler=?'; $types .= 's'; $vals[] = $koku; }
                if ($has_eks) { $sets[] = 'ekskul=?'; $types .= 's'; $vals[] = $eks; }
                if (!$sets) continue;

                $cek_r->bind_param("iii", $sid, $rombel_id, $ta_id);
                $cek_r->execute();
                $cr = $cek_r->get_result();
                if ($cr->num_rows > 0) {
                    $rid = intval($cr->fetch_assoc()['id']);
                    $upd_sql = 'UPDATE rapor SET ' . implode(',', $sets) . ' WHERE id=?';
                    $upd_r = $conn->prepare($upd_sql);
                    if (!$upd_r) throw new Exception('Prepare update rapor gagal: ' . $conn->error);
                    $types .= 'i';
                    $vals[] = $rid;
                    $upd_r->bind_param($types, ...$vals);
                    $upd_r->execute();
                    $upd_r->close();
                    $saved_rapor++;
                } else {
                    $c = $cat ?? '';
                    $k = $koku ?? '';
                    $e = $eks ?? '';
                    if ($c === '' && $k === '' && $e === '') continue;
                    $ins_r = $conn->prepare("INSERT INTO rapor (siswa_id, rombel_id, tahun_ajaran_id, catatan_walas, kokurikuler, ekskul) VALUES (?, ?, ?, ?, ?, ?)");
                    if (!$ins_r) throw new Exception('Prepare insert rapor gagal: ' . $conn->error);
                    $ins_r->bind_param("iiisss", $sid, $rombel_id, $ta_id, $c, $k, $e);
                    $ins_r->execute();
                    $ins_r->close();
                    $saved_rapor++;
                }
            }
            $cek_r->close();
        } else {
            error_log('simpan_nilai: prepare cek rapor gagal: ' . $conn->error);
        }
    }

    // ── Ketidakhadiran manual (total hari sakit/izin/alpha per siswa → absensi_siswa) ──
    $kh_data = is_array($input['ketidakhadiran'] ?? null) ? $input['ketidakhadiran'] : [];
    $saved_absensi = 0;
    if ($can_edit_rapor && $kh_data) {
        if (!function_exists('absensi_apply_totals')) {
            error_log('simpan_nilai: absensi_apply_totals tidak tersedia');
        } else {
            $abs_aktif = [];
            $sw_a = $conn->prepare("SELECT id FROM siswa WHERE rombel_id=? AND status='aktif'");
            if ($sw_a) {
                $sw_a->bind_param("i", $rombel_id);
                $sw_a->execute();
                $ar = $sw_a->get_result();
                while ($aw = $ar->fetch_assoc()) $abs_aktif[intval($aw['id'])] = true;
                $sw_a->close();
            }
            foreach ($kh_data as $sid_raw => $vals) {
                $sid = intval($sid_raw);
                if ($sid <= 0 || !isset($abs_aktif[$sid]) || !is_array($vals)) continue;
                absensi_apply_totals(
                    $conn, $sid, $rombel_id, $ta_id,
                    max(0, intval($vals['sakit'] ?? 0)),
                    max(0, intval($vals['izin'] ?? 0)),
                    max(0, intval($vals['alpha'] ?? 0))
                );
                $saved_absensi++;
            }
        }
    }

    $conn->commit();

    wa_notify('SIMPAN_NILAI', "$saved nilai, $saved_capaian capaian, $saved_rapor rapor, $saved_absensi absensi untuk rombel $rombel_id TA $ta_id");

    echo json_encode([
        'success' => true,
        'saved' => $saved,
        'saved_capaian' => $saved_capaian,
        'saved_rapor' => $saved_rapor,
        'saved_absensi' => $saved_absensi,
        'message' => "$saved data nilai"
            . ($saved_capaian ? " & $saved_capaian capaian" : "")
            . ($saved_rapor ? " & $saved_rapor rapor" : "")
            . ($saved_absensi ? " & ketidakhadiran $saved_absensi siswa" : "")
            . " berhasil disimpan",
        'timestamp' => date('H:i:s')
    ]);

} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    error_log("simpan_nilai: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    echo json_encode([
        'success' => false,
        'error' => 'Gagal menyimpan data nilai. Silakan coba lagi.'
    ]);
}
