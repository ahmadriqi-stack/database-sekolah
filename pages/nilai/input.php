<?php
$page_title = 'Input Nilai';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();

// Tahun ajaran aktif
$ta_aktif = $conn->query("SELECT * FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1")->fetch_assoc();
$ta_id = $ta_aktif['id'] ?? null;

$is_admin = (get_user_role() === 'admin');
$rombel_id = $_GET['kelas'] ?? '';
$group_filter = $_GET['group'] ?? 'all'; // A, B, or all — default all agar muatan lokal ikut tampil
$active_tab = $_GET['tab'] ?? 'siswa';
$allowed_tabs = ['siswa', 'nilai', 'rapor', 'catatan', 'capaian'];
if (!in_array($active_tab, $allowed_tabs, true)) $active_tab = 'siswa';

// ekskul_text_to_json() & ekskul_json_to_text() ada di includes/helpers.php (dipakai juga
// oleh api/simpan_nilai.php untuk menyimpan kokurikuler/ekskul/catatan).

// Ambil rombel & jabatan list — non-admin hanya melihat rombel yang diwalikan
$ekskul_master = [];
$eks_rs = $conn->query("SELECT id, nama FROM ekskul WHERE is_aktif=1 ORDER BY nama ASC");
if ($eks_rs) {
    while ($ek = $eks_rs->fetch_assoc()) $ekskul_master[] = $ek['nama'];
}
if ($is_admin) {
    $rombels = $conn->query("SELECT id, nama_kelas, tingkat FROM rombel ORDER BY tingkat, nama_kelas");
} else {
    $my_guru_id = get_current_guru_id();
    $stmt_rb = $conn->prepare("SELECT id, nama_kelas, tingkat FROM rombel WHERE wali_kelas_id=? ORDER BY tingkat, nama_kelas");
    $stmt_rb->bind_param("i", $my_guru_id);
    $stmt_rb->execute();
    $rombels = $stmt_rb->get_result();
}
$jabatans_a = $conn->query("SELECT id, kode, nama_jabatan, jenis FROM jabatan WHERE jenis != 'mulok' AND kode != '001' ORDER BY urutan ASC, id ASC");
$jabatans_b = $conn->query("SELECT id, kode, nama_jabatan, jenis FROM jabatan WHERE jenis = 'mulok' ORDER BY urutan ASC, id ASC");
$all_jabatans = $conn->query("SELECT id, kode, nama_jabatan, jenis, tingkat FROM jabatan WHERE kode != '001' ORDER BY urutan ASC, id ASC");

// Privilege GET: non-admin hanya boleh buka rombel miliknya
$rombel_sel = intval($rombel_id);
if (!$is_admin && $rombel_sel > 0 && !is_wali_kelas($conn, $rombel_sel)) {
    set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
    redirect(base_url('/pages/nilai/input.php'));
    exit;
}

// ─── Simpan Semua Data ───
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $rombel_post = intval($_POST['rombel_id'] ?? 0);

    // Privilege: hanya admin atau wali kelas rombel yang boleh menulis nilai/rapor
    if (!$is_admin && !is_wali_kelas($conn, $rombel_post)) {
        set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
        redirect(base_url('/pages/nilai/input.php'));
        exit;
    }

    $saved = 0;

    // 1) Simpan Nilai per siswa
    $nilai_data = $_POST['nilai'] ?? [];
    foreach ($nilai_data as $siswa_id => $subjects) {
        $siswa_id = intval($siswa_id);
        foreach ($subjects as $jabatan_id => $val) {
            $jabatan_id = intval($jabatan_id);
            $val = floatval($val);

            // Cek apakah nilai sudah ada (boleh diupdate dengan nilai apa pun valid)
            $cek = $conn->prepare("SELECT id FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
            $cek->bind_param("iiii", $siswa_id, $jabatan_id, $rombel_post, $ta_id);
            $cek->execute();
            $cr = $cek->get_result();
            $existing_id = ($cr->num_rows > 0) ? $cr->fetch_assoc()['id'] : null;
            $cek->close();

            if ($existing_id !== null) {
                // Update nilai yang sudah ada — terima nilai valid (1–100)
                if ($val < 1 || $val > 100) continue;
                if ($val >= 90) $pred = 'A';
                elseif ($val >= 80) $pred = 'B';
                elseif ($val >= 70) $pred = 'C';
                elseif ($val >= 60) $pred = 'D';
                else $pred = 'E';
                $stmt = $conn->prepare("UPDATE nilai SET tugas=0, uts=0, uas=?, nilai_akhir=?, predikat=?, tahun_ajaran_id=? WHERE id=?");
                $stmt->bind_param("ddsii", $val, $val, $pred, $ta_id, $existing_id);
                $stmt->execute();
                $stmt->close();
                $saved++;
            } else {
                // Insert nilai baru — wajib 1–100
                if ($val < 1 || $val > 100) continue;
                if ($val >= 90) $pred = 'A';
                elseif ($val >= 80) $pred = 'B';
                elseif ($val >= 70) $pred = 'C';
                elseif ($val >= 60) $pred = 'D';
                else $pred = 'E';
                $stmt = $conn->prepare("INSERT INTO nilai (siswa_id, jabatan_id, rombel_id, tugas, uts, uas, nilai_akhir, predikat, tahun_ajaran_id) VALUES (?, ?, ?, 0, 0, ?, ?, ?, ?)");
                $stmt->bind_param("iiiddsi", $siswa_id, $jabatan_id, $rombel_post, $val, $val, $pred, $ta_id);
                $stmt->execute();
                $stmt->close();
                $saved++;
            }
        }
    }

    // 2) Simpan Rapor: Kokurikuler, Ekstrakurikuler, Catatan Wali Kelas (per siswa)
    $kokurikuler_data = $_POST['kokurikuler'] ?? [];
    $ekskul_data = $_POST['ekskul'] ?? [];
    $catatan_data = $_POST['catatan'] ?? [];

    // Hanya siswa yang dikirim di payload — jangan sentuh siswa lain (wipe vector)
    $aktif = [];
    $sa = $conn->prepare("SELECT id FROM siswa WHERE rombel_id=? AND status='aktif'");
    $sa->bind_param("i", $rombel_post);
    $sa->execute();
    $sa_res = $sa->get_result();
    while ($x = $sa_res->fetch_assoc()) $aktif[intval($x['id'])] = true;
    $sa->close();
    $payload_ids = array_unique(array_merge(
        array_keys($kokurikuler_data),
        array_keys($ekskul_data),
        array_keys($catatan_data)
    ));
    $saved_rapor = 0;
    foreach ($payload_ids as $sw_id_raw) {
        $sw_id = intval($sw_id_raw);
        if ($sw_id <= 0 || !isset($aktif[$sw_id])) continue;
        $has_cat = array_key_exists($sw_id, $catatan_data);
        $has_koku = array_key_exists($sw_id, $kokurikuler_data);
        $has_eks = array_key_exists($sw_id, $ekskul_data);
        $cat_walas = $has_cat ? trim((string)$catatan_data[$sw_id]) : null;
        $koku = $has_koku ? trim((string)$kokurikuler_data[$sw_id]) : null;
        $eks = $has_eks ? trim((string)$ekskul_data[$sw_id]) : null;
        // Konversi teks ekskul → JSON rapor (WAJIB:/PILIHAN:)
        if ($has_eks && $eks !== '') {
            $eks_json = ekskul_text_to_json($eks);
            if ($eks_json !== null) $eks = json_encode($eks_json, JSON_UNESCAPED_UNICODE);
        }
        $sets = [];
        $types = '';
        $vals = [];
        if ($has_cat) { $sets[] = 'catatan_walas=?'; $types .= 's'; $vals[] = $cat_walas; }
        if ($has_koku) { $sets[] = 'kokurikuler=?'; $types .= 's'; $vals[] = $koku; }
        if ($has_eks) { $sets[] = 'ekskul=?'; $types .= 's'; $vals[] = $eks; }
        if (!$sets) continue;

        $cek_r = $conn->prepare("SELECT id FROM rapor WHERE siswa_id=? AND rombel_id=? AND tahun_ajaran_id=?");
        $cek_r->bind_param("iii", $sw_id, $rombel_post, $ta_id);
        $cek_r->execute();
        $rr = $cek_r->get_result();
        if ($rr->num_rows > 0) {
            $rid = $rr->fetch_assoc()['id'];
            $cek_r->close();
            $upd_sql = 'UPDATE rapor SET ' . implode(',', $sets) . ' WHERE id=?';
            $up = $conn->prepare($upd_sql);
            $types .= 'i';
            $vals[] = $rid;
            $up->bind_param($types, ...$vals);
        } else {
            $cek_r->close();
            $c = $cat_walas ?? '';
            $k = $koku ?? '';
            $e = $eks ?? '';
            if ($c === '' && $k === '' && $e === '') continue;
            $up = $conn->prepare("INSERT INTO rapor (siswa_id, rombel_id, tahun_ajaran_id, catatan_walas, kokurikuler, ekskul) VALUES (?, ?, ?, ?, ?, ?)");
            $up->bind_param("iiisss", $sw_id, $rombel_post, $ta_id, $c, $k, $e);
        }
        $up->execute();
        $up->close();
        $saved_rapor++;
    }

    // 2b) Ketidakhadiran manual (total hari per siswa → baris absensi_siswa)
    $kh_data = $_POST['ketidakhadiran'] ?? [];
    $saved_absensi = 0;
    if ($kh_data && function_exists('absensi_apply_totals')) {
        foreach ($kh_data as $sid_raw => $vals) {
            $sid = intval($sid_raw);
            if ($sid <= 0 || !isset($aktif[$sid]) || !is_array($vals)) continue;
            absensi_apply_totals(
                $conn, $sid, $rombel_post, $ta_id,
                max(0, intval($vals['sakit'] ?? 0)),
                max(0, intval($vals['izin'] ?? 0)),
                max(0, intval($vals['alpha'] ?? 0))
            );
            $saved_absensi++;
        }
    }

    // 5) Simpan Capaian Pembelajaran (per siswa × per mapel)
    $capaian_data = $_POST['capaian'] ?? []; // capaian[siswa_id][jabatan_id]
    $capaian_ket_belum = $_POST['keterangan_belum'] ?? [];
    $saved_cp = 0;
    try {
        $cp_per_siswa = function_exists('capaian_has_siswa_id') ? capaian_has_siswa_id($conn) : false;
    } catch (Throwable $e) {
        error_log("capaian_has_siswa_id(save): " . $e->getMessage());
        $cp_per_siswa = false;
    }
    if (!empty($capaian_data)) {
        if ($cp_per_siswa) {
            // ── Mode per-siswa: simpan baris terpisah per siswa × mapel ──
            foreach ($capaian_data as $sw_cp => $mapel_data) {
                $sw_cp = intval($sw_cp);
                if (!is_array($mapel_data) || $sw_cp <= 0) continue;
                foreach ($mapel_data as $jab_id => $text) {
                    $jab_id = intval($jab_id);
                    $text = trim((string)$text);
                    $ket_belum = trim((string)($capaian_ket_belum[$sw_cp][$jab_id] ?? ''));
                    if ($jab_id <= 0) continue;
                    $status = empty($ket_belum) ? 'tercapai' : 'belum_tercapai';
                    try {
                        $cek_cp = $conn->prepare("SELECT id FROM capaian_pembelajaran WHERE siswa_id=? AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
                        $cek_cp->bind_param("iiii", $sw_cp, $jab_id, $rombel_post, $ta_id);
                        $cek_cp->execute();
                        $cp_r = $cek_cp->get_result();
                        if ($cp_r->num_rows > 0) {
                            $cp_id = $cp_r->fetch_assoc()['id'];
                            $cek_cp->close();
                            $up_cp = $conn->prepare("UPDATE capaian_pembelajaran SET capaian_text=?, status_cp=?, keterangan_belum=? WHERE id=?");
                            $up_cp->bind_param("sssi", $text, $status, $ket_belum, $cp_id);
                        } else {
                            $cek_cp->close();
                            $up_cp = $conn->prepare("INSERT INTO capaian_pembelajaran (siswa_id, rombel_id, jabatan_id, tahun_ajaran_id, capaian_text, status_cp, keterangan_belum) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $up_cp->bind_param("iiiisss", $sw_cp, $rombel_post, $jab_id, $ta_id, $text, $status, $ket_belum);
                        }
                        $up_cp->execute();
                        $up_cp->close();
                        $saved_cp++;
                    } catch (Throwable $eCp) {
                        error_log("save_capaian: " . $eCp->getMessage());
                    }
                }
            }
        } else {
            // ── Mode kelas (kolom siswa_id belum ada): 1 baris per mapel ──
            // Kumpulkan teks non-kosong pertama dari semua siswa agar
            // siswa terakhir dengan kolom kosong tidak menimpa isi sebelumnya.
            $agg = []; // jab_id => ['text'=>, 'ket'=>]
            foreach ($capaian_data as $sw_cp => $mapel_data) {
                if (!is_array($mapel_data)) continue;
                foreach ($mapel_data as $jab_id => $text) {
                    $jab_id = intval($jab_id);
                    if ($jab_id <= 0) continue;
                    $text = trim((string)$text);
                    $ket_belum = trim((string)($capaian_ket_belum[$sw_cp][$jab_id] ?? ''));
                    // Prioritas: baris yang punya isi (text atau ket) — jangan overwrite dengan kosong
                    if ($text === '' && $ket_belum === '') continue;
                    if (!isset($agg[$jab_id])) {
                        $agg[$jab_id] = ['text' => $text, 'ket' => $ket_belum];
                    } else {
                        // Jika yang sebelumnya kosong text-nya, ganti; kalau sudah ada text, biarkan
                        if ($agg[$jab_id]['text'] === '' && $text !== '') {
                            $agg[$jab_id]['text'] = $text;
                        }
                        if ($agg[$jab_id]['ket'] === '' && $ket_belum !== '') {
                            $agg[$jab_id]['ket'] = $ket_belum;
                        }
                    }
                }
            }
            foreach ($agg as $jab_id => $vals) {
                $text = $vals['text'];
                $ket_belum = $vals['ket'];
                $status = empty($ket_belum) ? 'tercapai' : 'belum_tercapai';
                try {
                    $cek_cp = $conn->prepare("SELECT id FROM capaian_pembelajaran WHERE siswa_id IS NULL AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
                    $cek_cp->bind_param("iii", $jab_id, $rombel_post, $ta_id);
                    $cek_cp->execute();
                    $cp_r = $cek_cp->get_result();
                    if ($cp_r->num_rows > 0) {
                        $cp_id = $cp_r->fetch_assoc()['id'];
                        $cek_cp->close();
                        $up_cp = $conn->prepare("UPDATE capaian_pembelajaran SET capaian_text=?, status_cp=?, keterangan_belum=? WHERE id=?");
                        $up_cp->bind_param("sssi", $text, $status, $ket_belum, $cp_id);
                    } else {
                        $cek_cp->close();
                        $up_cp = $conn->prepare("INSERT INTO capaian_pembelajaran (siswa_id, rombel_id, jabatan_id, tahun_ajaran_id, capaian_text, status_cp, keterangan_belum) VALUES (NULL, ?, ?, ?, ?, ?, ?)");
                        $up_cp->bind_param("iiisss", $rombel_post, $jab_id, $ta_id, $text, $status, $ket_belum);
                    }
                    $up_cp->execute();
                    $up_cp->close();
                    $saved_cp++;
                } catch (Throwable $eCp) {
                    error_log("save_capaian: " . $eCp->getMessage());
                }
            }
        }
    }

    set_flash('success', "Berhasil menyimpan $saved data nilai, $saved_cp capaian, $saved_rapor data rapor"
        . ($saved_absensi ? ", & ketidakhadiran $saved_absensi siswa" : '') . "!");
    redirect(base_url("/pages/nilai/input.php?kelas=$rombel_post&group=$group_filter&tab=" . ($active_tab ?: 'nilai')));
}

// ─── Hapus Nilai per Siswa + Mapel ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hapus_nilai_siswa'] ?? '') === '1') {
    check_csrf();
    if (!check_rate_limit('hapus_nilai_siswa', 20, 60)) {
        set_flash('danger', 'Terlalu banyak permintaan. Coba lagi sebentar.');
        redirect(base_url("/pages/nilai/input.php?kelas=" . intval($_POST['rombel_id'] ?? 0)));
        exit;
    }
    $rombel_post = intval($_POST['rombel_id'] ?? 0);
    $siswa_post = intval($_POST['siswa_id'] ?? 0);
    $jabatan_post = intval($_POST['jabatan_id'] ?? 0);
    if ($rombel_post <= 0 || $siswa_post <= 0 || $jabatan_post <= 0) {
        set_flash('danger', 'Data tidak valid.');
        redirect(base_url('/pages/nilai/input.php'));
        exit;
    }
    // Privilege: hanya admin atau wali kelas rombel ini
    if (!$is_admin && !is_wali_kelas($conn, $rombel_post)) {
        set_flash('danger', 'Akses ditolak — Anda bukan wali kelas rombel ini.');
        redirect(base_url('/pages/nilai/input.php'));
        exit;
    }
    if (!$ta_id) {
        error_log("hapus_nilai_siswa: ta_id NULL — tahun ajaran aktif tidak ada");
        set_flash('danger', 'Tahun ajaran aktif tidak ditemukan.');
        redirect(base_url("/pages/nilai/input.php?kelas=$rombel_post"));
        exit;
    }
    // Pastikan siswa memang anggota rombel ini
    $chk = $conn->prepare("SELECT id FROM siswa WHERE id=? AND rombel_id=? AND status='aktif'");
    $chk->bind_param("ii", $siswa_post, $rombel_post);
    $chk->execute();
    $chk->store_result();
    $ok_siswa = $chk->num_rows > 0;
    $chk->close();
    if (!$ok_siswa) {
        set_flash('danger', 'Siswa tidak ditemukan di kelas ini.');
        redirect(base_url("/pages/nilai/input.php?kelas=$rombel_post"));
        exit;
    }

    $del = $conn->prepare("DELETE FROM nilai WHERE siswa_id=? AND jabatan_id=? AND rombel_id=? AND tahun_ajaran_id=?");
    $del->bind_param("iiii", $siswa_post, $jabatan_post, $rombel_post, $ta_id);
    $del->execute();
    $deleted = $del->affected_rows;
    $del->close();
    error_log("hapus_nilai_siswa: siswa=$siswa_post mapel=$jabatan_post rombel=$rombel_post ta=$ta_id deleted=$deleted");

    if ($deleted > 0) {
        wa_notify('HAPUS_NILAI_SISWA', "Hapus nilai siswa $siswa_post mapel $jabatan_post rombel $rombel_post TA $ta_id");
        set_flash('success', "Nilai berhasil dihapus untuk siswa ini pada mapel terpilih.");
    } else {
        set_flash('info', 'Tidak ada nilai yang dihapus (mungkin belum ada nilai untuk mapel tersebut).');
    }
    redirect(base_url("/pages/nilai/input.php?kelas=$rombel_post&group=$group_filter&tab=" . ($active_tab ?: 'nilai')));
    exit;
}

// ─── Load Data ───
$siswa_list = [];
$siswa_ids_kelas = [];
$nilai_map = [];
$rapor_map = []; // siswa_id => rapor data
if ($rombel_id) {
    $rombel_id = intval($rombel_id);

    // Siswa aktif
    $rs = $conn->prepare("SELECT s.id, s.nama_lengkap, s.nis, r.tingkat FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.rombel_id=? AND s.status='aktif' ORDER BY s.nis+0, s.nama_lengkap");
    $rs->bind_param("i", $rombel_id);
    $rs->execute();
    $sr = $rs->get_result();
    while ($s = $sr->fetch_assoc()) {
        $siswa_list[] = $s;
        $siswa_ids_kelas[(int)$s['id']] = true;
    }
    $rs->close();

    // Load all existing nilai
    $ne = $conn->prepare("SELECT siswa_id, jabatan_id, nilai_akhir, predikat FROM nilai WHERE rombel_id=? AND tahun_ajaran_id=?");
    $ne->bind_param("ii", $rombel_id, $ta_id);
    $ne->execute();
    $ner = $ne->get_result();
    while ($row = $ner->fetch_assoc()) {
        $nilai_map[$row['siswa_id']][$row['jabatan_id']] = $row;
    }
    $ne->close();

    // Load existing rapor per siswa (ambil dari siswa pertama untuk field kelas)
    $rr = $conn->prepare("SELECT * FROM rapor WHERE rombel_id=? AND tahun_ajaran_id=?");
    $rr->bind_param("ii", $rombel_id, $ta_id);
    $rr->execute();
    $rrr = $rr->get_result();
    while ($row = $rrr->fetch_assoc()) {
        $rapor_map[$row['siswa_id']] = $row;
    }
    $rr->close();

    // Ketidakhadiran per siswa (total hari dalam rentang TA aktif)
    $absensi_map = [];
    $abs_ids = array_map('intval', array_column($siswa_list, 'id'));
    if ($abs_ids && function_exists('absensi_ta_range')) {
        $abs_range = absensi_ta_range($conn, $ta_id);
        if ($abs_range) {
            $in_ph = implode(',', array_fill(0, count($abs_ids), '?'));
            $aq = $conn->prepare("SELECT siswa_id, SUM(status='sakit') AS sakit, SUM(status='izin') AS izin, SUM(status='alpha') AS alpha FROM absensi_siswa WHERE siswa_id IN ($in_ph) AND tanggal BETWEEN ? AND ? GROUP BY siswa_id");
            if ($aq) {
                $a_types = str_repeat('i', count($abs_ids)) . 'ss';
                $a_params = array_merge($abs_ids, $abs_range);
                $aq->bind_param($a_types, ...$a_params);
                $aq->execute();
                $ar = $aq->get_result();
                while ($a = $ar->fetch_assoc()) {
                    $absensi_map[intval($a['siswa_id'])] = [
                        'sakit' => intval($a['sakit']),
                        'izin'  => intval($a['izin']),
                        'alpha' => intval($a['alpha']),
                    ];
                }
                $aq->close();
            }
        }
    }
}

// Kelas info
$kelas_nama = '';
$fase = 'E';
$tingkat_kelas = 0;
if ($rombel_id) {
    $rk_stmt = $conn->prepare("SELECT nama_kelas, tingkat FROM rombel WHERE id=?");
    $rk_stmt->bind_param("i", $rombel_id);
    $rk_stmt->execute();
    $rk = $rk_stmt->get_result()->fetch_assoc();
    $rk_stmt->close();
    $kelas_nama = $rk['nama_kelas'] ?? '';
    $faseMap = [7 => 'D', 8 => 'E', 9 => 'F'];
    $tingkat_kelas = intval($rk['tingkat'] ?? 0);
    $fase = $faseMap[$tingkat_kelas ?: 8] ?? 'E';
}

// jabatan.tingkat: 0=semua kelas, 7=khusus kelas 7, 8=khusus 8, 9=khusus 9, 89=kelas 8 & 9
// Contoh: Seni Rupa tingkat=7 (hanya kelas 7), Prakarya tingkat=89 (kelas 8 & 9)
if (!function_exists('jabatan_tingkat_match')) {
    function jabatan_tingkat_match($jab_tingkat, $kelas_tingkat) {
        $jt = intval($jab_tingkat);
        $kt = intval($kelas_tingkat);
        if ($kt <= 0) return true; // belum pilih kelas / tanpa tingkat — tampilkan semua
        if ($jt === 0) return true;
        if ($jt === 89) return $kt === 8 || $kt === 9;
        return $jt === $kt;
    }
}

// Ambil data rapor dari siswa pertama untuk pre-fill form kelas
$first_rapor = null;
if (!empty($siswa_list)) {
    $first_id = $siswa_list[0]['id'];
    $first_rapor = $rapor_map[$first_id] ?? null;
}

// ─── Load Capaian Pembelajaran (per siswa; fallback data kelas lama) ───
$capaian_map = []; // siswa_id => jabatan_id => [...]
$capaian_class_map = []; // jabatan_id => [...] untuk fallback siswa tanpa CP perorangan
$cp_per_siswa = false;
try {
    $cp_per_siswa = function_exists('capaian_has_siswa_id') ? capaian_has_siswa_id($conn) : false;
} catch (Throwable $e) {
    error_log("capaian_has_siswa_id: " . $e->getMessage());
    $cp_per_siswa = false;
}
if ($rombel_id && $ta_id) {
    try {
        if ($cp_per_siswa) {
            $cp_stmt = $conn->prepare("SELECT siswa_id, jabatan_id, capaian_text, status_cp, keterangan_belum FROM capaian_pembelajaran WHERE rombel_id=? AND tahun_ajaran_id=?");
        } else {
            $cp_stmt = $conn->prepare("SELECT NULL AS siswa_id, jabatan_id, capaian_text, status_cp, keterangan_belum FROM capaian_pembelajaran WHERE rombel_id=? AND tahun_ajaran_id=?");
        }
        if ($cp_stmt) {
            $cp_stmt->bind_param("ii", $rombel_id, $ta_id);
            $cp_stmt->execute();
            $cp_result = $cp_stmt->get_result();
            while ($cp = $cp_result->fetch_assoc()) {
                $entry = [
                    'text' => $cp['capaian_text'],
                    'status' => $cp['status_cp'] ?? 'belum_tercapai',
                    'keterangan_belum' => $cp['keterangan_belum'] ?? '',
                ];
                if (!empty($cp['siswa_id'])) {
                    $capaian_map[$cp['siswa_id']][$cp['jabatan_id']] = $entry;
                } else {
                    $capaian_class_map[$cp['jabatan_id']] = $entry;
                }
            }
            $cp_stmt->close();
        }
    } catch (Throwable $e) {
        error_log("load_capaian: " . $e->getMessage());
        $capaian_map = [];
        $capaian_class_map = [];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════
   INPUT NILAI — Premium Elegant Style
   ═══════════════════════════════════════ */
body {
    background: linear-gradient(135deg, #fef9f3 0%, #fff9f0 50%, #fefbf7 100%);
    min-height: 100vh;
}
body::before {
    content: ''; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    background:
        radial-gradient(circle at 15% 25%, rgba(251, 146, 60, 0.08) 0%, transparent 40%),
        radial-gradient(circle at 85% 75%, rgba(245, 158, 11, 0.06) 0%, transparent 45%),
        radial-gradient(circle at 50% 50%, rgba(217, 119, 6, 0.03) 0%, transparent 60%);
    pointer-events: none; z-index: -1;
    animation: floatingBg 20s ease-in-out infinite;
}
@keyframes floatingBg {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.8; transform: scale(1.05); }
}

.input-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 35%, #60a5fa 65%, #93c5fd 100%);
    border-radius: 24px; padding: 2rem 2.5rem; color: #fff;
    position: relative; overflow: hidden; margin-bottom: 1.5rem;
    box-shadow: 0 20px 60px rgba(59, 130, 246, 0.35), 0 0 0 1px rgba(255,255,255,0.15) inset;
    animation: heroSlideIn 0.8s cubic-bezier(0.22, 1, 0.36, 1);
}
@keyframes heroSlideIn {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}
.input-hero::before {
    content: ''; position: absolute; top: -120px; right: -100px;
    width: 350px; height: 350px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 65%);
    border-radius: 50%; animation: pulse 8s ease-in-out infinite;
}
@keyframes pulse {
    0%, 100% { transform: scale(1) translateY(0); opacity: 0.15; }
    50% { transform: scale(1.1) translateY(-10px); opacity: 0.25; }
}
.input-hero::after {
    content: ''; position: absolute; bottom: -60px; left: 10%;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
    border-radius: 50%;
}
.input-hero h4 {
    font-size: 1.5rem; font-weight: 900; position: relative; z-index: 1;
    text-shadow: 0 2px 12px rgba(0,0,0,0.15); margin-bottom: 0.3rem;
    letter-spacing: -0.02em;
}
.input-hero p {
    font-size: 0.88rem; opacity: 0.92; margin-bottom: 0; position: relative; z-index: 1;
    font-weight: 500; letter-spacing: 0.01em;
}
.input-hero .hero-badge {
    position: relative; z-index: 1;
    background: rgba(255,255,255,0.2); padding: 0.4em 1em;
    border-radius: 12px; font-size: 0.78rem; font-weight: 700;
    backdrop-filter: blur(12px); border: 1.5px solid rgba(255,255,255,0.25);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
}
.input-hero .hero-badge:hover {
    background: rgba(255,255,255,0.28); transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0,0,0,0.15);
}
.input-hero .hero-actions .btn {
    border-radius: 12px; font-size: 0.8rem; font-weight: 700;
    padding: 0.55rem 1.3rem; border: 2px solid rgba(255,255,255,0.4);
    backdrop-filter: blur(8px);
    transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}
.input-hero .hero-actions .btn:hover {
    background: #fff; color: #3b82f6; transform: translateY(-4px) scale(1.05);
    box-shadow: 0 12px 30px rgba(0,0,0,0.2);
    border-color: #fff;
}

/* Filter bar */
.input-filter {
    background: rgba(255,255,255,0.9); backdrop-filter: blur(24px);
    border-radius: 18px; padding: 1.1rem 1.5rem;
    box-shadow:
        0 4px 16px rgba(0,0,0,0.06),
        0 2px 8px rgba(0,0,0,0.04),
        0 0 0 1px rgba(255,255,255,0.8) inset;
    border: 1px solid rgba(0,0,0,0.08);
    margin-bottom: 1.5rem;
    display: flex; align-items: center; gap: 0.8rem; flex-wrap: wrap;
    transition: all 0.3s ease;
    animation: cardFadeIn 0.6s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    animation-delay: 0.1s;
}
.input-filter:hover {
    box-shadow:
        0 6px 20px rgba(0,0,0,0.08),
        0 3px 12px rgba(0,0,0,0.05),
        0 0 0 1px rgba(255,255,255,0.9) inset;
}
.input-filter .form-label {
    font-weight: 800; color: #1e40af;
    display: flex; align-items: center; gap: 0.3rem;
}
.input-filter .form-select {
    border-radius: 12px; border: 2px solid #e2e8f0; font-size: 0.8rem;
    padding: 0.55rem 1rem; background: #fff; font-weight: 600;
    transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.input-filter .form-select:hover {
    border-color: #cbd5e1;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.input-filter .form-select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15), 0 2px 8px rgba(59, 130, 246, 0.1);
    transform: translateY(-1px);
}
.input-filter .btn {
    border-radius: 12px; font-size: 0.78rem; font-weight: 800;
    padding: 0.55rem 1.3rem;
    background: linear-gradient(135deg, #f59e0b, #fbbf24);
    color: #fff; border: none;
    box-shadow:
        0 3px 12px rgba(245, 158, 11, 0.35),
        0 1px 4px rgba(245, 158, 11, 0.25);
    transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.input-filter .btn:hover {
    transform: translateY(-2px) scale(1.03);
    box-shadow:
        0 6px 20px rgba(245, 158, 11, 0.45),
        0 3px 8px rgba(245, 158, 11, 0.3);
}
.input-filter .hero-badge {
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1e40af; border: 1.5px solid #93c5fd;
    padding: 0.45em 1em; border-radius: 12px;
    font-size: 0.76rem; font-weight: 700;
    box-shadow: 0 2px 8px rgba(59, 130, 246, 0.15);
}

/* Main tabs */
.main-tabs {
    display: flex; gap: 6px; background: linear-gradient(135deg, #f8fafc, #f1f5f9);
    border-radius: 16px;
    padding: 6px; width: fit-content; margin-bottom: 1.5rem;
    box-shadow:
        0 2px 8px rgba(0,0,0,0.04),
        0 0 0 1px rgba(255,255,255,0.8) inset;
    border: 1px solid rgba(0,0,0,0.05);
}
.main-tab {
    padding: 0.65rem 1.5rem; border-radius: 12px; font-size: 0.8rem;
    font-weight: 700; color: #64748b; text-decoration: none;
    transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
    border: none; background: transparent;
    cursor: pointer; position: relative;
    letter-spacing: -0.01em;
}
.main-tab:hover:not(.active) {
    color: #3b82f6; background: rgba(59, 130, 246, 0.05);
    transform: translateY(-1px);
}
.main-tab.active {
    background: linear-gradient(135deg, #3b82f6, #60a5fa);
    color: #fff;
    box-shadow:
        0 4px 16px rgba(59, 130, 246, 0.4),
        0 2px 8px rgba(59, 130, 246, 0.3);
    transform: translateY(-2px);
}
.main-tab.active::before {
    content: '';
    position: absolute;
    top: -1px; left: -1px; right: -1px; bottom: -1px;
    border-radius: 12px;
    padding: 1px;
    background: linear-gradient(135deg, rgba(255,255,255,0.4), transparent);
    -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
    -webkit-mask-composite: xor;
    mask-composite: exclude;
    pointer-events: none;
}

/* Group tabs (inside tab Nilai) */
.group-tabs {
    display: flex; gap: 5px; background: linear-gradient(135deg, #fef9f3, #fefbf7);
    border-radius: 14px;
    padding: 5px; width: fit-content; margin-bottom: 1.2rem;
    box-shadow:
        0 2px 6px rgba(217, 119, 6, 0.08),
        0 0 0 1px rgba(255,255,255,0.6) inset;
    border: 1px solid rgba(217, 119, 6, 0.1);
}
.group-tab {
    padding: 0.5rem 1.3rem; border-radius: 10px; font-size: 0.78rem;
    font-weight: 700; color: #78716c; text-decoration: none;
    transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
    border: none; background: transparent; cursor: pointer;
    position: relative; letter-spacing: -0.01em;
}
.group-tab:hover:not(.active) {
    color: #d97706; background: rgba(217, 119, 6, 0.06);
    transform: translateY(-1px);
}
.group-tab.active {
    background: linear-gradient(135deg, #d97706, #f59e0b);
    color: #fff;
    box-shadow:
        0 3px 12px rgba(217, 119, 6, 0.35),
        0 1px 4px rgba(217, 119, 6, 0.25);
    transform: translateY(-1px);
}
.group-tab.active::after {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    border-radius: 10px;
    background: linear-gradient(135deg, rgba(255,255,255,0.25), transparent);
    pointer-events: none;
}

/* Spreadsheet card */
.spreadsheet-card {
    background: rgba(255,255,255,0.95); backdrop-filter: blur(24px);
    border-radius: 20px; overflow: hidden;
    box-shadow:
        0 1px 2px rgba(0,0,0,0.02),
        0 4px 12px rgba(0,0,0,0.04),
        0 12px 36px rgba(0,0,0,0.06),
        0 0 0 1px rgba(255,255,255,0.8) inset;
    border: 1px solid rgba(0,0,0,0.06);
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}
.spreadsheet-card:hover {
    box-shadow:
        0 1px 2px rgba(0,0,0,0.03),
        0 6px 16px rgba(0,0,0,0.06),
        0 16px 48px rgba(0,0,0,0.08),
        0 0 0 1px rgba(255,255,255,0.9) inset;
}
.spreadsheet-header {
    padding: 1rem 1.4rem; font-size: 0.85rem; font-weight: 800; color: #0f172a;
    border-bottom: 1px solid rgba(0,0,0,0.06);
    display: flex; align-items: center; justify-content: space-between;
    background: linear-gradient(135deg, rgba(248,250,252,0.8), rgba(255,255,255,0.9));
    position: relative;
}
.spreadsheet-header::after {
    content: '';
    position: absolute;
    bottom: 0; left: 1.4rem; right: 1.4rem;
    height: 2px;
    background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.2), transparent);
}
.spreadsheet-header .hdr-icon {
    width: 34px; height: 34px; border-radius: 10px;
    background: linear-gradient(135deg, #3b82f6, #60a5fa);
    color: #fff;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.85rem; margin-right: 10px;
    box-shadow: 0 4px 14px rgba(59, 130, 246, 0.35);
    position: relative;
}
.spreadsheet-header .hdr-icon::after {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    border-radius: 10px;
    background: linear-gradient(135deg, rgba(255,255,255,0.3), transparent);
}
.spreadsheet-header .hdr-badge {
    font-size: 0.72rem; font-weight: 700; color: #1e40af;
    background: linear-gradient(135deg, #dbeafe, #eff6ff);
    padding: 0.4em 0.9em;
    border-radius: 10px;
    border: 1.5px solid rgba(59, 130, 246, 0.2);
    box-shadow: 0 2px 6px rgba(59, 130, 246, 0.1);
}

/* Table */
.input-table {
    width: 100%; font-size: 0.74rem; margin-bottom: 0;
    border-collapse: separate; border-spacing: 0;
}
.input-table thead th {
    font-size: 0.64rem; font-weight: 800; text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #475569; background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.65rem 0.5rem; border-bottom: 2px solid #cbd5e1;
    text-align: center; white-space: nowrap;
    position: sticky; top: 0; z-index: 3;
    transition: all 0.2s ease;
}
.input-table thead th:hover {
    background: linear-gradient(180deg, #f1f5f9, #e2e8f0);
}
.input-table thead th:nth-child(1) {
    position: sticky; left: 0; z-index: 4;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    width: 35px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.04);
}
.input-table thead th:nth-child(2) {
    position: sticky; left: 35px; z-index: 4;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    text-align: left; width: 60px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.04);
}
.input-table thead th:nth-child(3) {
    position: sticky; left: 95px; z-index: 4;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    text-align: left; min-width: 120px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.04);
}

.input-table tbody td {
    padding: 0.4rem 0.4rem; border-bottom: 1px solid rgba(0,0,0,0.04);
    vertical-align: middle; text-align: center;
    transition: all 0.2s ease;
}
.input-table tbody td:nth-child(1) {
    position: sticky; left: 0; z-index: 2; background: #fff;
    font-weight: 700; color: #94a3b8; text-align: center; width: 35px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.02);
}
.input-table tbody td:nth-child(2) {
    position: sticky; left: 35px; z-index: 2; background: #fff;
    font-size: 0.7rem; font-family: 'SF Mono','Consolas',monospace;
    color: #64748b; width: 60px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.02);
}
.input-table tbody td:nth-child(3) {
    position: sticky; left: 95px; z-index: 2; background: #fff;
    font-weight: 700; color: #0f172a; text-align: left;
    white-space: nowrap; min-width: 120px;
    box-shadow: 2px 0 4px rgba(0,0,0,0.02);
}
.input-table tbody tr:hover td {
    background: linear-gradient(90deg, #f0f9ff, #e0f2fe);
}
.input-table tbody tr:hover td:nth-child(1),
.input-table tbody tr:hover td:nth-child(2),
.input-table tbody tr:hover td:nth-child(3) {
    background: linear-gradient(90deg, #dbeafe, #bfdbfe);
}

/* Grade input */
.grade-cell {
    width: 58px; min-width: 58px;
}
.grade-cell input {
    width: 100%; border: 2px solid #e2e8f0; border-radius: 8px;
    text-align: center; font-size: 0.76rem; font-weight: 700;
    padding: 0.35rem 0.2rem; background: #fff;
    transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    font-variant-numeric: tabular-nums;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.grade-cell input:hover {
    border-color: #cbd5e1;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.grade-cell input:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15), 0 2px 8px rgba(59, 130, 246, 0.1);
    outline: none;
    transform: scale(1.05);
}
.grade-cell input.filled {
    background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
    border-color: #93c5fd;
    color: #1e40af;
    font-weight: 800;
}
.grade-cell input.error {
    border-color: #ef4444;
    background: linear-gradient(135deg, #fef2f2, #fee2e2);
    animation: shakeError 0.4s ease;
}
@keyframes shakeError {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}

/* Predikat pill */
.pred-pill {
    display: inline-block; min-width: 24px; height: 24px; line-height: 24px;
    border-radius: 7px; font-size: 0.65rem; font-weight: 900; text-align: center;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    transition: all 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
    border: 1.5px solid transparent;
}
.pred-pill:hover {
    transform: scale(1.15) translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
.pred-A {
    background: linear-gradient(135deg, #dcfce7, #bbf7d0);
    color: #166534;
    border-color: #86efac;
}
.pred-B {
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1e40af;
    border-color: #93c5fd;
}
.pred-C {
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    color: #92400e;
    border-color: #fbbf24;
}
.pred-D {
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #991b1b;
    border-color: #fca5a5;
}
.pred-E {
    background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
    color: #475569;
    border-color: #cbd5e1;
}

/* Footer */
.spreadsheet-footer {
    padding: 1rem 1.4rem;
    background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    border-top: 1px solid rgba(0,0,0,0.06);
    display: flex; align-items: center; justify-content: space-between;
    gap: 0.7rem; flex-wrap: wrap;
    position: relative;
}
.spreadsheet-footer::before {
    content: '';
    position: absolute;
    top: 0; left: 1.4rem; right: 1.4rem;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.15), transparent);
}
.spreadsheet-footer .footer-info {
    font-size: 0.75rem; color: #64748b; font-weight: 600;
    display: flex; align-items: center; gap: 0.4rem;
}
.spreadsheet-footer .footer-info i {
    color: #3b82f6;
}
.spreadsheet-footer .btn {
    border-radius: 12px; font-size: 0.8rem; font-weight: 800;
    padding: 0.65rem 1.6rem;
    background: linear-gradient(135deg, #3b82f6, #60a5fa);
    color: #fff;
    border: none;
    box-shadow:
        0 4px 16px rgba(59, 130, 246, 0.4),
        0 2px 8px rgba(59, 130, 246, 0.25);
    transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
    position: relative;
    overflow: hidden;
}
.spreadsheet-footer .btn::before {
    content: '';
    position: absolute;
    top: 0; left: -100%; width: 100%; height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}
.spreadsheet-footer .btn:hover::before {
    left: 100%;
}
.spreadsheet-footer .btn:hover {
    transform: translateY(-3px) scale(1.03);
    box-shadow:
        0 8px 24px rgba(59, 130, 246, 0.5),
        0 4px 12px rgba(59, 130, 246, 0.35);
}
.spreadsheet-footer .btn:active {
    transform: translateY(-1px) scale(1.01);
}

/* Empty state */
.input-empty {
    padding: 4rem 1.5rem; text-align: center;
}
.input-empty .empty-icon {
    width: 96px; height: 96px; border-radius: 50%;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1.5rem; font-size: 2.5rem; color: #3b82f6;
    box-shadow:
        0 8px 32px rgba(59, 130, 246, 0.25),
        0 0 0 1px rgba(59, 130, 246, 0.1) inset;
    position: relative;
    animation: floatIcon 3s ease-in-out infinite;
}
@keyframes floatIcon {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-8px); }
}
.input-empty .empty-icon::after {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    border-radius: 50%;
    background: linear-gradient(135deg, rgba(255,255,255,0.4), transparent);
}
.input-empty h5 {
    color: #0f172a; font-weight: 800; margin-bottom: 0.5rem;
    font-size: 1.1rem; letter-spacing: -0.02em;
}
.input-empty p {
    color: #64748b; font-size: 0.88rem; max-width: 400px;
    margin: 0 auto; line-height: 1.6;
}

/* Row stagger */
.input-table tbody tr {
    opacity: 0; animation: rowSlideIn 0.35s ease forwards;
}
@keyframes rowSlideIn {
    from { opacity: 0; transform: translateX(-8px); }
    to { opacity: 1; transform: translateX(0); }
}

/* ═══ Rapor Input Card ═══ */
.rapor-card {
    background: rgba(255,255,255,0.95); backdrop-filter: blur(24px);
    border-radius: 20px; overflow: hidden;
    box-shadow:
        0 1px 2px rgba(0,0,0,0.02),
        0 4px 12px rgba(0,0,0,0.04),
        0 12px 36px rgba(0,0,0,0.06),
        0 0 0 1px rgba(255,255,255,0.8) inset;
    border: 1px solid rgba(0,0,0,0.06);
    margin-top: 1.5rem;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}
.rapor-card:hover {
    box-shadow:
        0 1px 2px rgba(0,0,0,0.03),
        0 6px 16px rgba(0,0,0,0.06),
        0 16px 48px rgba(0,0,0,0.08),
        0 0 0 1px rgba(255,255,255,0.9) inset;
}
.rapor-section {
    padding: 1.3rem 1.5rem;
    border-bottom: 1px solid rgba(0,0,0,0.05);
    position: relative;
}
.rapor-section::after {
    content: '';
    position: absolute;
    bottom: 0; left: 1.5rem; right: 1.5rem;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(0,0,0,0.08), transparent);
}
.rapor-section:last-child { border-bottom: none; }
.rapor-section:last-child::after { display: none; }
.rapor-section-title {
    font-size: 0.88rem; font-weight: 800; color: #0f172a;
    margin-bottom: 0.9rem; display: flex; align-items: center; gap: 0.6rem;
    letter-spacing: -0.01em;
}
.rapor-section-title .sec-icon {
    width: 32px; height: 32px; border-radius: 9px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.8rem; color: #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    position: relative;
}
.rapor-section-title .sec-icon::after {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    border-radius: 9px;
    background: linear-gradient(135deg, rgba(255,255,255,0.25), transparent);
}
.rapor-section-title .sec-icon.green {
    background: linear-gradient(135deg, #059669, #10b981);
}
.rapor-section-title .sec-icon.blue {
    background: linear-gradient(135deg, #2563eb, #3b82f6);
}
.rapor-section-title .sec-icon.purple {
    background: linear-gradient(135deg, #7c3aed, #8b5cf6);
}
.rapor-section-title .sec-icon.orange {
    background: linear-gradient(135deg, #d97706, #f59e0b);
}
.rapor-section .form-control, .rapor-section .form-select {
    border-radius: 12px; border: 2px solid #e2e8f0; font-size: 0.82rem;
    transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    padding: 0.6rem 0.9rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.rapor-section .form-control:hover, .rapor-section .form-select:hover {
    border-color: #cbd5e1;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.rapor-section .form-control:focus, .rapor-section .form-select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15), 0 2px 8px rgba(59, 130, 246, 0.1);
    transform: translateY(-1px);
}
.rapor-section .form-label {
    font-size: 0.75rem; font-weight: 700; color: #475569;
    margin-bottom: 0.4rem; letter-spacing: 0.01em;
}

/* Ekskul editor — format kolom sama dengan cetak rapor (No | Jenis Kegiatan | Predikat | Keterangan) */
.ekskul-editor { min-width: 320px; }

/* Ketidakhadiran manual — S/I/T hari (total per TA) */
.abs-manual {
    display: flex;
    gap: 0.3rem;
    align-items: center;
    flex-wrap: wrap;
}
.abs-manual label {
    display: inline-flex;
    align-items: center;
    gap: 0.18rem;
    font-size: 0.68rem;
    font-weight: 800;
    margin: 0;
}
.abs-manual input {
    width: 46px;
    text-align: center;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.25rem 0.15rem;
    font-size: 0.75rem;
    font-weight: 700;
    background: #f8fafc;
}
.abs-manual input:focus {
    background: #fff;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    outline: none;
}
.abs-manual .am-s { color: #d97706; }
.abs-manual .am-i { color: #2563eb; }
.abs-manual .am-t { color: #dc2626; }
.abs-manual .am-unit { font-size: 0.6rem; font-weight: 600; color: #94a3b8; }
.ek-mini { width: 100%; border-collapse: collapse; font-size: 0.72rem; table-layout: fixed; }
.ek-mini thead th {
    font-size: 0.6rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px;
    color: #64748b; background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.35rem 0.4rem; border-bottom: 1.5px solid #e2e8f0; text-align: left;
}
.ek-mini thead .c-no { width: 26px; text-align: center; }
.ek-mini thead .c-pred { width: 54px; text-align: center; }
.ek-mini thead .c-del { width: 24px; }
.ek-mini tbody td {
    padding: 0.28rem 0.3rem; border-bottom: 1px solid #f1f5f9; vertical-align: middle;
}
.ek-group td {
    background: #f3f4f6; font-weight: 800; font-size: 0.64rem; letter-spacing: 0.4px;
    color: #334155; padding: 0.32rem 0.45rem;
}
.ek-row:hover td { background: #f8fafc; }
.ek-no { text-align: center; color: #94a3b8; font-weight: 700; font-size: 0.7rem; }
.ek-mini .ek-nama, .ek-mini .ek-ket {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 7px;
    font-size: 0.72rem; padding: 0.28rem 0.4rem; background: #fff; color: #0f172a;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.ek-mini .ek-nama:focus, .ek-mini .ek-ket:focus, .ek-mini .ek-pred:focus {
    outline: none; border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.12);
}
.ek-mini .ek-pred {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 7px;
    font-size: 0.72rem; font-weight: 800; padding: 0.25rem 0.15rem;
    background: #fff; text-align: center; color: #0f172a; cursor: pointer;
}
.ek-del {
    width: 22px; height: 22px; border: none; border-radius: 6px; padding: 0;
    background: #fee2e2; color: #dc2626; font-size: 0.9rem; line-height: 1;
    cursor: pointer; display: flex; align-items: center; justify-content: center;
    transition: all 0.15s ease;
}
.ek-del:hover { background: #fecaca; transform: scale(1.08); }
.ek-actions { display: flex; gap: 0.4rem; margin-top: 0.45rem; flex-wrap: wrap; align-items: center; }

.btn-add-ekskul {
    border-radius: 8px; font-size: 0.68rem; font-weight: 700;
    padding: 0.3rem 0.7rem; border: 1.5px dashed #3b82f6; color: #3b82f6;
    background: transparent; cursor: pointer;
    transition: all 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.btn-add-ekskul:hover {
    background: #eff6ff; border-style: solid;
    transform: translateY(-1px); box-shadow: 0 3px 8px rgba(59, 130, 246, 0.18);
}
.ek-ai-btn {
    border-radius: 8px; font-size: 0.68rem; font-weight: 700; padding: 0.3rem 0.65rem;
    border: 1.5px solid #2563eb; color: #2563eb; background: #eff6ff; cursor: pointer;
    transition: all 0.2s ease;
}
.ek-ai-btn:hover { background: #dbeafe; }
.ek-ai-btn:disabled { opacity: 0.6; cursor: wait; transform: none; }

/* Catatan table */
.catatan-table {
    width: 100%; font-size: 0.78rem; border-collapse: separate; border-spacing: 0;
}
.catatan-table thead th {
    font-size: 0.68rem; font-weight: 800; text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #475569; background: linear-gradient(180deg, #f8fafc, #f1f5f9);
    padding: 0.65rem 0.8rem; border-bottom: 2px solid #cbd5e1;
    text-align: left; position: sticky; top: 0; z-index: 2;
}
.catatan-table tbody td {
    padding: 0.5rem 0.7rem; border-bottom: 1px solid rgba(0,0,0,0.05);
    vertical-align: middle;
    transition: all 0.2s ease;
}
.catatan-table tbody tr {
    transition: all 0.2s ease;
}
.catatan-table tbody tr:hover {
    background: linear-gradient(90deg, #f0f9ff, #e0f2fe);
}
.catatan-table tbody tr:hover td {
    background: transparent;
}
.catatan-table .form-control {
    border-radius: 10px; border: 2px solid #e2e8f0; font-size: 0.76rem;
    padding: 0.45rem 0.7rem; width: 100%;
    transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.catatan-table .form-control:hover {
    border-color: #cbd5e1;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.catatan-table .form-control:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15), 0 2px 8px rgba(59, 130, 246, 0.1);
    transform: translateY(-1px);
}

/* Responsive */
@media (max-width: 767.98px) {
    .input-hero {
        padding: 1.5rem; border-radius: 18px;
        box-shadow: 0 12px 40px rgba(59, 130, 246, 0.3);
    }
    .input-hero h4 { font-size: 1.2rem; }
    .input-hero p { font-size: 0.82rem; }

    .main-tabs, .group-tabs {
        flex-wrap: wrap; width: 100%;
        gap: 4px; padding: 5px;
    }
    .main-tab, .group-tab {
        font-size: 0.74rem; padding: 0.5rem 1rem;
        flex: 1; min-width: 100px; text-align: center;
    }

    .input-filter {
        padding: 1rem;
        flex-direction: column;
        align-items: stretch;
    }
    .input-filter .form-select,
    .input-filter .btn {
        width: 100%;
    }

    .input-table { font-size: 0.7rem; }
    .input-table thead th,
    .input-table tbody td { padding: 0.3rem 0.3rem; }
    .grade-cell { width: 50px; min-width: 50px; }
    .grade-cell input { font-size: 0.7rem; padding: 0.25rem 0.15rem; }

    .ekskul-editor { min-width: 260px; }
    .ek-mini thead th { font-size: 0.55rem; padding: 0.3rem 0.25rem; }
    .ek-mini thead .c-no { width: 20px; }
    .ek-mini thead .c-pred { width: 46px; }
    .ek-mini .ek-nama, .ek-mini .ek-ket, .ek-mini .ek-pred { font-size: 0.68rem; }

    .spreadsheet-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.7rem;
    }

    .spreadsheet-footer {
        flex-direction: column;
        gap: 0.8rem;
    }
    .spreadsheet-footer .btn {
        width: 100%;
    }

    .rapor-section {
        padding: 1rem 1.2rem;
    }
}

/* Loading animation for inputs */
@keyframes shimmer {
    0% { background-position: -1000px 0; }
    100% { background-position: 1000px 0; }
}

.form-control.loading,
.form-select.loading {
    background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
    background-size: 1000px 100%;
    animation: shimmer 2s infinite;
}

/* Success feedback */
@keyframes successPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7); }
    50% { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
}

.form-control.success,
.grade-cell input.success {
    border-color: #22c55e;
    animation: successPulse 0.6s ease;
}
</style>

<!-- ═══ Hero ═══ -->
<div class="input-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4><i class="bi bi-pencil-square me-2"></i>Input Nilai & Rapor</h4>
            <p>Format Penilaian Sumatif Akhir Semester — Kurikulum Merdeka</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($ta_aktif): ?>
                <span class="hero-badge"><i class="bi bi-calendar-event me-1"></i><?= e($ta_aktif['nama']) ?> · <?= e($ta_aktif['semester']) ?></span>
            <?php endif; ?>
            <div class="hero-actions d-flex gap-2">
                <a href="<?= base_url('/pages/rapor/cetak_massal.php' . ($rombel_id ? '?kelas='.$rombel_id : '')) ?>" class="btn btn-light shadow-sm" style="color:#1e40af; font-weight:700;" target="_blank">
                    <i class="bi bi-printer-fill me-1"></i> Cetak Rapor <?= $rombel_id ? 'Kelas' : 'Massal' ?>
                </a>
                <a href="<?= base_url('/pages/nilai/index.php') ?>" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Filter ═══ -->
<div class="input-filter">
    <form method="GET" class="d-flex gap-2 align-items-center flex-wrap flex-grow-1">
        <input type="hidden" name="tab" value="<?= e($active_tab) ?>">
        <label class="form-label mb-0 fw-semibold" style="font-size:0.75rem; color:#92400e;">
            <i class="bi bi-funnel me-1"></i>Pilih:
        </label>
        <select name="kelas" class="form-select" style="width:auto;" required>
            <option value="">-- Pilih Kelas --</option>
            <?php $rombels->data_seek(0); while ($r = $rombels->fetch_assoc()): ?>
                <option value="<?= $r['id'] ?>" <?= $rombel_id == $r['id'] ? 'selected' : '' ?>><?= e($r['nama_kelas']) ?></option>
            <?php endwhile; ?>
        </select>
        <button type="submit" class="btn btn-warning">
            <i class="bi bi-display me-1"></i> Tampilkan
        </button>
        <?php if ($rombel_id): ?>
            <span class="hero-badge" style="background: linear-gradient(135deg, #fef3c7, #fffbeb); color: #92400e; border-color: #fde68a; position: relative; z-index: auto;">
                <i class="bi bi-people me-1"></i><?= count($siswa_list) ?> Siswa
            </span>
            <a href="<?= base_url('/pages/rapor/cetak_massal.php?kelas=' . $rombel_id) ?>" class="btn btn-success btn-sm ms-auto fw-bold px-3" style="border-radius:12px;" target="_blank">
                <i class="bi bi-printer-fill me-1"></i> Cetak Rapor Kelas (<?= e($kelas_nama) ?>)
            </a>
        <?php endif; ?>
    </form>
</div>

<?php if ($rombel_id && count($siswa_list) > 0): ?>

<!-- Main Tabs -->
<div class="main-tabs" id="mainTabs">
    <a href="#" class="main-tab <?= $active_tab === 'siswa' ? 'active' : '' ?>" data-tab="siswa" onclick="switchTab('siswa', this); return false;">
        <i class="bi bi-people me-1"></i>Daftar Siswa
    </a>
    <a href="#" class="main-tab" data-tab="nilai" onclick="switchTab('nilai', this); return false;">
        <i class="bi bi-table me-1"></i>Nilai
    </a>
    <a href="#" class="main-tab" data-tab="rapor" onclick="switchTab('rapor', this); return false;">
        <i class="bi bi-journal-text me-1"></i>Rapor &amp; Ketidakhadiran
    </a>
    <a href="#" class="main-tab" data-tab="catatan" onclick="switchTab('catatan', this); return false;">
        <i class="bi bi-chat-left-text me-1"></i>Catatan Wali Kelas
    </a>
    <a href="#" class="main-tab" data-tab="capaian" onclick="switchTab('capaian', this); return false;">
        <i class="bi bi-bullseye me-1"></i>Capaian Pembelajaran
    </a>
    <a href="<?= base_url('/pages/rapor/cetak_massal.php' . ($rombel_id ? '?kelas='.$rombel_id : '')) ?>" class="main-tab text-decoration-none" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff;" target="_blank">
        <i class="bi bi-printer-fill me-1"></i>Cetak Rapor
    </a>
</div>

<form method="POST" id="formNilai">
    <?= csrf_field() ?>
    <input type="hidden" name="rombel_id" value="<?= $rombel_id ?>">

    <!-- ═══ TAB: DAFTAR SISWA ═══ -->
    <div class="tab-panel" id="tab-siswa">
        <div class="spreadsheet-card">
            <div class="spreadsheet-header">
                <div class="d-flex align-items-center">
                    <span class="hdr-icon"><i class="bi bi-people"></i></span>
                    Daftar Siswa — <strong class="ms-1"><?= e($kelas_nama) ?></strong>
                    <span class="hdr-badge ms-2"><?= count($siswa_list) ?> Siswa</span>
                </div>
                <small style="color:#94a3b8; font-size:0.68rem;">
                    <i class="bi bi-info-circle me-1"></i>Daftar siswa aktif di kelas ini
                </small>
            </div>
            <div class="table-responsive" style="max-height: 70vh; overflow-y: auto;">
                <table class="input-table">
                    <thead>
                        <tr>
                            <th style="width:50px;">No</th>
                            <th style="width:100px;">NIS</th>
                            <th style="width:120px;">NISN</th>
                            <th style="min-width:200px; text-align:left;">Nama Lengkap</th>
                            <th style="width:100px;">Kelas</th>
                            <th style="width:130px; text-align:center;">Cetak Rapor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $i => $s): ?>
                        <tr style="animation-delay: <?= min($i * 0.03, 0.6) ?>s;">
                            <td style="text-align:center;"><?= $i + 1 ?></td>
                            <td style="text-align:center;"><?= e($s['nis'] ?? '-') ?></td>
                            <td style="text-align:center;"><?= e($s['nisn'] ?? '-') ?></td>
                            <td><?= e($s['nama_lengkap']) ?></td>
                            <td style="text-align:center;"><?= e($kelas_nama) ?></td>
                            <td style="text-align:center;">
                                <a href="<?= base_url('/pages/rapor/cetak.php?id=' . $s['id']) ?>" class="btn btn-sm btn-success py-1 px-2 fw-semibold" style="font-size:0.75rem; border-radius:8px;" target="_blank" title="Cetak Rapor Siswa">
                                    <i class="bi bi-printer me-1"></i>Cetak Rapor
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="spreadsheet-footer">
                <span class="footer-info">
                    <i class="bi bi-info-circle"></i> Total <?= count($siswa_list) ?> siswa aktif di kelas <?= e($kelas_nama) ?>
                </span>
            </div>
        </div>
    </div>

    <!-- ═══ TAB: NILAI ═══ -->
    <div class="tab-panel" id="tab-nilai" style="display:none;">
        <!-- Group Tabs -->
        <div class="group-tabs">
            <a href="#" class="group-tab <?= $group_filter === 'all' ? 'active' : '' ?>" onclick="switchGroup('all'); return false;">
                <i class="bi bi-grid me-1"></i>Semua Mapel
            </a>
            <a href="#" class="group-tab <?= $group_filter === 'A' ? 'active' : '' ?>" onclick="switchGroup('A'); return false;">
                <i class="bi bi-book me-1"></i>Kelompok A (Akademik)
            </a>
            <a href="#" class="group-tab <?= $group_filter === 'B' ? 'active' : '' ?>" onclick="switchGroup('B'); return false;">
                <i class="bi bi-mortarboard me-1"></i>Muatan Lokal
            </a>
        </div>

        <div class="spreadsheet-card">
            <div class="spreadsheet-header">
                <div class="d-flex align-items-center">
                    <span class="hdr-icon"><i class="bi bi-table"></i></span>
                    Input Nilai — <strong class="ms-1"><?= e($kelas_nama) ?></strong>
                    <span class="hdr-badge ms-2"><?= $group_filter === 'all' ? 'Semua Mapel' : ($group_filter === 'A' ? 'Kelompok A' : 'Muatan Lokal') ?></span>
                </div>
                <small style="color:#94a3b8; font-size:0.68rem;">
                    <i class="bi bi-info-circle me-1"></i>Isi nilai 0–100, predikat otomatis
                </small>
            </div>

            <div class="table-responsive" style="max-height: 70vh; overflow-y: auto;">
                <table class="input-table" id="spreadsheetTable">
                    <thead>
                        <tr>
                            <th style="width:30px;">No</th>
                            <th style="width:55px;">NIS</th>
                            <th style="min-width:140px; text-align:left;">Nama Siswa</th>
                            <?php
                            $all_jabatans->data_seek(0);
                            $subjects_to_show = [];
                            while ($j = $all_jabatans->fetch_assoc()) {
                                // Saring mapel per tingkat kelas (Seni Rupa k7, Prakarya k8–9)
                                if (!jabatan_tingkat_match($j['tingkat'] ?? 0, $tingkat_kelas)) continue;
                                if ($group_filter === 'all') {
                                    $subjects_to_show[] = $j;
                                } elseif ($group_filter === 'A' && ($j['jenis'] ?? '') !== 'mulok') {
                                    $subjects_to_show[] = $j;
                                } elseif ($group_filter === 'B' && ($j['jenis'] ?? '') === 'mulok') {
                                    $subjects_to_show[] = $j;
                                }
                            }
                            foreach ($subjects_to_show as $j):
                                // Header: kode huruf (PAI, MTK…); kode numerik (001, 002…) jangan tampil
                                $kodeHdr = (string)($j['kode'] ?? '');
                                $labelHdr = preg_match('/^\d+$/', trim($kodeHdr))
                                    ? (string)($j['nama_jabatan'] ?? $kodeHdr)
                                    : $kodeHdr;
                                if ($labelHdr === '' || preg_match('/^\d+$/', trim($labelHdr))) {
                                    $labelHdr = (string)($j['nama_jabatan'] ?? $kodeHdr);
                                }
                            ?>
                                <th class="grade-cell" title="<?= e($j['nama_jabatan']) ?>"><?= e($labelHdr) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $i => $s): ?>
                        <tr style="animation-delay: <?= min($i * 0.03, 0.6) ?>s;">
                            <td><?= $i + 1 ?></td>
                            <td><?= e($s['nis'] ?? '-') ?></td>
                            <td><?= e($s['nama_lengkap']) ?></td>
                            <?php foreach ($subjects_to_show as $j):
                                $existing = $nilai_map[$s['id']][$j['id'] ?? null] ?? null;
                                $val = $existing ? $existing['nilai_akhir'] : '';
                            ?>
                                <td class="grade-cell">
                                    <input type="number"
                                           name="nilai[<?= $s['id'] ?>][<?= $j['id'] ?>]"
                                           min="0" max="100" step="1"
                                           value="<?= $val !== '' ? intval($val) : '' ?>"
                                           placeholder="–"
                                           class="<?= $val !== '' ? 'filled' : '' ?>"
                                           oninput="onGradeInput(this)">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-hapus-satu"
                                            style="font-size:0.62rem; padding:1px 6px; margin-left:4px; border-radius:6px; <?= $val === '' ? 'display:none;' : '' ?>"
                                            title="Hapus nilai ini"
                                            onclick="hapusNilaiSatu(<?= (int)$s['id'] ?>, <?= (int)$j['id'] ?>, this)">
                                        ✕
                                    </button>
                                </td>
                            <?php endforeach; ?>
                            <td class="grade-cell" style="text-align:center;">
                                <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 fw-semibold"
                                        style="font-size:0.7rem; border-radius:8px;"
                                        title="Hapus nilai siswa ini"
                                        onclick="openHapusNilaiSiswa(<?= (int)$s['id'] ?>, this)">
                                    <i class="bi bi-trash me-1"></i>Hapus
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="spreadsheet-footer">
                <span class="footer-info">
                    <i class="bi bi-lightbulb"></i> Tab/Enter untuk pindah kolom · Predikat: A≥90 B≥80 C≥70 D≥60 E&lt;60
                </span>
            </div>
        </div>
    </div>

    <!-- ═══ TAB: RAPOR (Kokurikuler + Ekskul) ═══ -->
    <div class="tab-panel" id="tab-rapor" style="display:none;">
        <div class="rapor-card">
            <div class="rapor-section">
                <div class="rapor-section-title">
                    <span class="sec-icon green"><i class="bi bi-bookmark-heart"></i></span>
                    Ketidakhadiran, Kokurikuler &amp; Ekstrakurikuler — Per Siswa
                    <small style="font-weight:400; color:#94a3b8; font-size:0.7rem;">— S/I/T = total hari sakit/izin/tanpa keterangan · Ekstrakurikuler mengikuti cetak rapor</small>
                </div>
                <datalist id="dl-ekskul">
                    <?php foreach ($ekskul_master as $nm_ek): ?>
                    <option value="<?= e($nm_ek) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <div class="table-responsive" style="max-height:60vh; overflow-y:auto; border-radius:10px; border:1px solid #e2e8f0;">
                    <table class="catatan-table">
                        <thead>
                            <tr>
                                <th style="width:35px;">No</th>
                                <th style="width:110px;">NIS</th>
                                <th style="min-width:140px;">Nama Siswa</th>
                                <th style="width:165px;">Ketidakhadiran</th>
                                <th style="width:18%;">Kokurikuler</th>
                                <th style="width:38%;">Ekstrakurikuler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($siswa_list as $i => $s):
                                $koku_existing = $rapor_map[$s['id']]['kokurikuler'] ?? '';
                                $eks_raw = $rapor_map[$s['id']]['ekskul'] ?? '';
                                $ekskul_text = ekskul_json_to_text($eks_raw);
                                $eks_parsed = trim($eks_raw) !== '' ? ekskul_text_to_json($eks_raw) : null;
                                $eks_groups = [
                                    'wajib' => $eks_parsed['wajib'] ?? [],
                                    'pilihan' => $eks_parsed['pilihan'] ?? [],
                                ];
                                $eks_no = 1;
                                $ab = $absensi_map[$s['id']] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
                            ?>
                            <tr>
                                <td style="text-align:center; font-weight:600; color:#94a3b8;"><?= $i + 1 ?></td>
                                <td style="font-family:'SF Mono',Consolas,monospace; font-size:0.68rem; color:#64748b;"><?= e($s['nis'] ?? '-') ?></td>
                                <td style="font-weight:600; color:#0f172a; white-space:nowrap;"><?= e($s['nama_lengkap']) ?></td>
                                <td>
                                    <div class="abs-manual" title="Total hari dalam tahun ajaran aktif — S=Sakit, I=Izin, T=Tanpa Keterangan">
                                        <label class="am-s">S<input type="number" min="0" max="200" name="ketidakhadiran[<?= $s['id'] ?>][sakit]" value="<?= e($ab['sakit']) ?>"><span class="am-unit">hr</span></label>
                                        <label class="am-i">I<input type="number" min="0" max="200" name="ketidakhadiran[<?= $s['id'] ?>][izin]" value="<?= e($ab['izin']) ?>"><span class="am-unit">hr</span></label>
                                        <label class="am-t">T<input type="number" min="0" max="200" name="ketidakhadiran[<?= $s['id'] ?>][alpha]" value="<?= e($ab['alpha']) ?>"><span class="am-unit">hr</span></label>
                                    </div>
                                </td>
                                <td>
                                    <textarea name="kokurikuler[<?= $s['id'] ?>]" class="form-control" rows="2"
                                              placeholder="Kokurikuler untuk <?= e($s['nama_lengkap']) ?>..."
                                              style="font-size:0.75rem; resize:vertical;"><?= e($koku_existing) ?></textarea>
                                </td>
                                <td>
                                    <div class="ekskul-editor" data-siswa="<?= (int)$s['id'] ?>">
                                        <input type="hidden" name="ekskul[<?= $s['id'] ?>]" id="ekskul_<?= $s['id'] ?>"
                                               value="<?= e($ekskul_text) ?>">
                                        <table class="ek-mini">
                                            <thead>
                                                <tr>
                                                    <th class="c-no">No</th>
                                                    <th class="c-nama">Jenis Kegiatan</th>
                                                    <th class="c-pred">Predikat</th>
                                                    <th class="c-ket">Keterangan</th>
                                                    <th class="c-del" title="Hapus baris"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach (['wajib' => 'EKSKUL WAJIB', 'pilihan' => 'EKSKUL PILIHAN'] as $g_tipe => $g_label): ?>
                                                <tr class="ek-group" data-tipe="<?= $g_tipe ?>"><td colspan="5"><?= $g_label ?></td></tr>
                                                <?php foreach ($eks_groups[$g_tipe] as $ek):
                                                    $e_nama = trim($ek['nama'] ?? '');
                                                    $e_pred = trim($ek['predikat'] ?? '');
                                                    if ($e_pred === '-') $e_pred = '';
                                                    $e_ket = trim($ek['keterangan'] ?? '');
                                                    if ($e_nama === '') continue;
                                                ?>
                                                <tr class="ek-row" data-tipe="<?= $g_tipe ?>">
                                                    <td class="ek-no"><?= $eks_no++ ?></td>
                                                    <td><input type="text" class="ek-nama" list="dl-ekskul" value="<?= e($e_nama) ?>" placeholder="Nama kegiatan"></td>
                                                    <td>
                                                        <select class="ek-pred">
                                                            <option value="" <?= $e_pred === '' ? 'selected' : '' ?>>-</option>
                                                            <?php foreach (['A', 'B', 'C', 'D', 'E'] as $op): ?>
                                                            <option value="<?= $op ?>" <?= $e_pred === $op ? 'selected' : '' ?>><?= $op ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </td>
                                                    <td><input type="text" class="ek-ket" value="<?= e($e_ket) ?>" placeholder="Keterangan"></td>
                                                    <td><button type="button" class="ek-del" title="Hapus baris">&times;</button></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <div class="ek-actions">
                                            <button type="button" class="btn-add-ekskul ek-add" data-tipe="wajib">+ Wajib</button>
                                            <button type="button" class="btn-add-ekskul ek-add" data-tipe="pilihan">+ Pilihan</button>
                                            <button type="button" class="ek-ai-btn" onclick="generateEkskul(<?= $s['id'] ?>)"
                                                    title="Generate keterangan ekskul dengan AI">
                                                <i class="bi bi-magic"></i> AI Keterangan
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ TAB: CATATAN WALI KELAS (per siswa) ═══ -->
    <div class="tab-panel" id="tab-catatan" style="display:none;">
        <div class="rapor-card">
            <div class="rapor-section">
                <div class="rapor-section-title">
                    <span class="sec-icon purple"><i class="bi bi-chat-left-text"></i></span>
                    Catatan Wali Kelas — Per Siswa
                    <small style="font-weight:400; color:#94a3b8; font-size:0.7rem;">— Ditampilkan di rapor masing-masing siswa</small>
                </div>
                <div class="table-responsive" style="max-height:60vh; overflow-y:auto; border-radius:10px; border:1px solid #e2e8f0;">
                    <table class="catatan-table">
                        <thead>
                            <tr>
                                <th style="width:35px;">No</th>
                                <th style="width:130px;">NIS</th>
                                <th style="min-width:150px;">Nama Siswa</th>
                                <th>Catatan Wali Kelas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($siswa_list as $i => $s):
                                $cat_existing = $rapor_map[$s['id']]['catatan_walas'] ?? '';
                            ?>
                            <tr>
                                <td style="text-align:center; font-weight:600; color:#94a3b8;"><?= $i + 1 ?></td>
                                <td style="font-family:'SF Mono',Consolas,monospace; font-size:0.68rem; color:#64748b;"><?= e($s['nis'] ?? '-') ?></td>
                                <td style="font-weight:600; color:#0f172a; white-space:nowrap;"><?= e($s['nama_lengkap']) ?></td>
                                <td>
                                    <input type="text" name="catatan[<?= $s['id'] ?>]" class="form-control"
                                           placeholder="Catatan untuk <?= e($s['nama_lengkap']) ?>..."
                                           value="<?= e($cat_existing) ?>">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ TAB: CAPAIAN PEMBELAJARAN (per siswa) ═══ -->
    <div class="tab-panel" id="tab-capaian" style="display:none;">
        <div class="rapor-card">
            <div class="rapor-section">
                <div class="rapor-section-title">
                    <span class="sec-icon orange"><i class="bi bi-bullseye"></i></span>
                    Capaian Pembelajaran — Per Siswa
                    <small style="font-weight:400; color:#94a3b8; font-size:0.7rem;">— Tiap siswa punya capaian sendiri per mapel</small>
                </div>

                <?php
                $all_jabatans->data_seek(0);
                $subjects_all = [];
                while ($j = $all_jabatans->fetch_assoc()) {
                    if (!jabatan_tingkat_match($j['tingkat'] ?? 0, $tingkat_kelas)) continue;
                    $subjects_all[] = $j;
                }
                ?>
                <div class="d-flex gap-2 mb-3 flex-wrap align-items-center" id="cpFilterBar" style="background:linear-gradient(135deg,#fff7ed,#fffbeb); border:1.5px solid #fde68a; border-radius:14px; padding:0.8rem 1.1rem;">
                    <label class="form-label mb-0 fw-bold" style="font-size:0.74rem; color:#92400e;">
                        <i class="bi bi-funnel me-1"></i>Filter:
                    </label>
                    <select id="cpMapelFilter" class="form-select" style="width:auto; min-width:200px; font-size:0.78rem; font-weight:600; border-radius:10px; border:2px solid #fde68a;">
                        <option value="">-- Semua Mapel --</option>
                        <?php foreach ($subjects_all as $j): ?>
                        <option value="<?= $j['id'] ?>"><?= e($j['nama_jabatan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="cpSiswaFilter" class="form-select" style="width:auto; min-width:200px; font-size:0.78rem; font-weight:600; border-radius:10px; border:2px solid #fde68a;">
                        <option value="">-- Semua Siswa --</option>
                        <?php foreach ($siswa_list as $s): ?>
                        <option value="<?= (int)$s['id'] ?>"><?= e($s['nama_lengkap']) ?> (<?= e($s['nis'] ?? '') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-sm" id="cpResetFilter"
                            style="border-radius:10px; font-size:0.72rem; font-weight:600; padding:0.4rem 0.9rem; background:#fff; color:#92400e; border:1.5px solid #fde68a;">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                    </button>
                    <span id="cpFilterInfo" style="font-size:0.7rem; color:#a16207; font-weight:600;"></span>
                </div>
                <div class="d-flex gap-2 mb-3 flex-wrap">
                    <button type="button" class="btn btn-sm" onclick="generateCapaianForSiswa(null)" id="btnGenerateAll"
                            style="border-radius:10px; font-size:0.76rem; font-weight:600; padding:0.4rem 1rem;
                                   background:linear-gradient(135deg, #2563eb, #3b82f6); color:#fff; border:none;
                                   box-shadow:0 4px 14px rgba(37,99,235,0.35);">
                        <i class="bi bi-magic me-1"></i> Generate Semua (AI)
                    </button>
                    <button type="button" class="btn btn-sm" onclick="copyCapaianFromFirst()"
                            style="border-radius:10px; font-size:0.76rem; font-weight:600; padding:0.4rem 1rem;
                                   background:linear-gradient(135deg, #059669, #10b981); color:#fff; border:none;
                                   box-shadow:0 4px 14px rgba(5,150,105,0.3);">
                        <i class="bi bi-clipboard-check me-1"></i> Salin dari Siswa Pertama
                    </button>
                    <span id="cpStatus" style="font-size:0.72rem; color:#94a3b8; display:none;">
                        <i class="bi bi-hourglass-split me-1"></i> Generating...
                    </span>
                </div>

                <div class="table-responsive" style="max-height:70vh; overflow-y:auto; border-radius:10px; border:1px solid #e2e8f0;">
                    <table class="catatan-table">
                        <thead>
                            <tr>
                                <th style="width:35px;">No</th>
                                <th style="width:200px;">Nama Siswa</th>
                                <th style="width:220px;">Mata Pelajaran</th>
                                <th>Tercapai</th>
                                <th>Belum Tercapai</th>
                                <th style="width:60px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $cp_no = 1;
                            foreach ($siswa_list as $s):
                                $sw_id = intval($s['id']);
                                if (!isset($siswa_ids_kelas[$sw_id])) continue;
                            ?>
                            <?php foreach ($subjects_all as $j):
                                $cp_entry = $capaian_map[$sw_id][$j['id']]
                                    ?? $capaian_class_map[$j['id']]
                                    ?? null;
                                $cp_text = $cp_entry['text'] ?? '';
                                $cp_status = $cp_entry['status'] ?? 'belum_tercapai';
                                $cp_ket_belum = $cp_entry['keterangan_belum'] ?? '';
                                $cellId = $sw_id . '_' . $j['id'];
                            ?>
                            <tr id="cp_row_<?= $cellId ?>" class="cp-row" data-mapel="<?= $j['id'] ?>" data-siswa="<?= $sw_id ?>">
                                <td style="text-align:center; font-weight:600; color:#94a3b8;"><?= $cp_no++ ?></td>
                                <td style="font-weight:600; color:#0f172a; white-space:nowrap;">
                                    <?= e($s['nama_lengkap']) ?>
                                    <div style="font-size:0.62rem; color:#94a3b8; font-family:'SF Mono',Consolas,monospace;"><?= e($s['nis'] ?? '') ?></div>
                                </td>
                                <td style="font-weight:600; color:#334155; white-space:nowrap;">
                                    <?= e($j['nama_jabatan']) ?>
                                </td>
                                <td>
                                    <textarea name="capaian[<?= $sw_id ?>][<?= $j['id'] ?>]" class="form-control"
                                              rows="2" id="capaian_<?= $cellId ?>"
                                              data-siswa="<?= $sw_id ?>"
                                              data-jabatan="<?= $j['id'] ?>"
                                              placeholder="Menunjukkan kemampuan tercapai..."
                                              style="font-size:0.76rem; resize:vertical;"><?= e($cp_text) ?></textarea>
                                </td>
                                <td>
                                    <textarea name="keterangan_belum[<?= $sw_id ?>][<?= $j['id'] ?>]" class="form-control"
                                              rows="2" id="ket_belum_<?= $cellId ?>"
                                              data-siswa="<?= $sw_id ?>"
                                              data-jabatan="<?= $j['id'] ?>"
                                              placeholder="Perlu bimbingan dalam materi..."
                                              style="font-size:0.76rem; resize:vertical;"><?= e($cp_ket_belum) ?></textarea>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm"
                                            onclick="generateCapaian(<?= $sw_id ?>, <?= $j['id'] ?>, '<?= e(addslashes($j['nama_jabatan'])) ?>')"
                                            title="Generate dengan AI untuk siswa ini"
                                            style="border-radius:8px; font-size:0.7rem; padding:0.3rem 0.6rem;
                                                   border:1.5px solid #2563eb; color:#2563eb; background:#eff6ff;">
                                        <i class="bi bi-magic"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <small style="font-size:0.68rem; color:#94a3b8; display:block; margin-top:0.5rem;">
                    <i class="bi bi-info-circle me-1"></i>Capaian diisi per siswa (bukan per kelas). "Generate Semua" membuat draft untuk seluruh siswa × mapel; "Salin dari Siswa Pertama" mengisi siswa lain memakai isi siswa pertama. Anda bisa mengedit hasilnya setelah generate.
                </small>
            </div>
        </div>
    </div>

    <!-- ═══ Submit ═══ -->
    <div style="position:sticky; bottom:0; z-index:10; padding:0.8rem 0;">
        <div class="spreadsheet-card" style="box-shadow: 0 -4px 20px rgba(0,0,0,0.08);">
            <div class="spreadsheet-footer" style="border:none; margin:0; padding:0.7rem 1.3rem;">
                <span class="footer-info" id="saveStatus">
                    <i class="bi bi-lightbulb"></i> <span id="saveStatusText">Menyimpan semua data: Nilai, Kokurikuler, Ekstrakurikuler, Capaian Pembelajaran, dan Catatan Wali Kelas</span>
                </span>
                <div class="d-flex align-items-center gap-2">
                    <kbd style="font-size:0.65rem; padding:2px 6px; border-radius:4px; background:#f1f5f9; border:1px solid #e2e8f0; color:#64748b;">Ctrl+S</kbd>
                    <button type="button" class="btn" id="btnSaveAll" onclick="saveAllAjax()">
                        <i class="bi bi-check-circle me-1"></i> Simpan Semua
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- ═══ Modal Hapus Nilai per Siswa + Mapel ═══ -->
<div class="modal fade" id="modalHapusNilaiSiswa" tabindex="-1" aria-labelledby="modalHapusNilaiLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; border:none; overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,#dc2626,#ef4444); color:#fff; border:none;">
                <h5 class="modal-title fw-bold" id="modalHapusNilaiLabel">
                    <i class="bi bi-trash3-fill me-2"></i>Hapus Nilai Siswa
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= base_url('/pages/nilai/input.php') ?>" id="formHapusNilaiSiswa">
                <?= csrf_field() ?>
                <input type="hidden" name="hapus_nilai_siswa" value="1">
                <input type="hidden" name="rombel_id" value="<?= (int)$rombel_id ?>">
                <input type="hidden" name="siswa_id" id="hapusSiswaId" value="">
                <div class="modal-body" style="padding:1.2rem 1.4rem;">
                    <p style="font-size:0.82rem; color:#475569; margin-bottom:0.9rem;">
                        Pilih mata pelajaran yang nilainya akan dihapus untuk siswa:
                        <strong style="color:#0f172a;" id="hapusSiswaNama">—</strong>.
                    </p>
                    <label class="form-label fw-bold" style="font-size:0.75rem; color:#92400e;">Mata Pelajaran</label>
                    <select name="jabatan_id" id="hapusJabatanSelect" class="form-select" required
                            style="border-radius:10px; border:2px solid #fecaca; font-size:0.82rem;">
                        <option value="">-- Pilih Mapel --</option>
                        <?php
                        $all_jabatans->data_seek(0);
                        $subjects_hapus = [];
                        while ($j = $all_jabatans->fetch_assoc()) {
                            if (!jabatan_tingkat_match($j['tingkat'] ?? 0, $tingkat_kelas)) continue;
                            $subjects_hapus[] = $j;
                        }
                        foreach ($subjects_hapus as $j): ?>
                        <option value="<?= (int)$j['id'] ?>"><?= e($j['nama_jabatan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p style="font-size:0.7rem; color:#991b1b; margin-top:0.8rem; margin-bottom:0;">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Tindakan ini permanen — hanya menghapus nilai pada mapel terpilih, data rapor/capaian/absensi tidak tersentuh.
                    </p>
                </div>
                <div class="modal-footer" style="border:none; padding:0.8rem 1.4rem 1.2rem;">
                    <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold" data-bs-dismiss="modal" style="border-radius:10px;">Batal</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-semibold" style="border-radius:10px;">
                        <i class="bi bi-trash me-1"></i>Hapus Nilai
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function hapusNilaiSatu(siswaId, jabatanId, btn) {
    if (!confirm('Hapus nilai siswa ini pada mapel ini?')) return;
    btn.disabled = true;
    var formData = new FormData();
    formData.append('hapus_nilai_siswa', '1');
    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]')?.value || '');
    formData.append('rombel_id', <?= (int)$rombel_id ?>);
    formData.append('siswa_id', siswaId);
    formData.append('jabatan_id', jabatanId);
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = window.location.href;
    for (var k in formData) {
        if (!formData.hasOwnProperty(k)) continue;
        var i = document.createElement('input');
        i.type = 'hidden';
        i.name = k;
        i.value = formData.get(k);
        form.appendChild(i);
    }
    document.body.appendChild(form);
    form.submit();
}

function openHapusNilaiSiswa(siswaId, btn) {
    var sel = document.getElementById('hapusJabatanSelect');
    if (sel) sel.value = '';
    var idEl = document.getElementById('hapusSiswaId');
    if (idEl) idEl.value = siswaId;
    var nama = '—';
    if (btn) {
        var tr = btn.closest('tr');
        if (tr) {
            // Tab Nilai: kolom ke-3 = Nama Siswa
            var cells = tr.querySelectorAll('td');
            if (cells.length >= 3) nama = cells[2].textContent.trim();
        }
    }
    var namaEl = document.getElementById('hapusSiswaNama');
    if (namaEl) namaEl.textContent = nama;
    var modalEl = document.getElementById('modalHapusNilaiSiswa');
    if (modalEl && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}
</script>

<?php elseif ($rombel_id): ?>
<div class="spreadsheet-card">
    <div class="input-empty">
        <div class="empty-icon"><i class="bi bi-people"></i></div>
        <h5>Tidak Ada Siswa Aktif</h5>
        <p>Kelas ini belum memiliki siswa aktif</p>
    </div>
</div>
<?php else: ?>
<div class="spreadsheet-card">
    <div class="input-empty">
        <div class="empty-icon"><i class="bi bi-arrow-up-circle"></i></div>
        <h5>Pilih Kelas Terlebih Dahulu</h5>
        <p>Gunakan filter di atas untuk memilih kelas yang akan diinput nilainya</p>
    </div>
</div>
<?php endif; ?>

<script>
// ═══════════════════════════════════════════════════════
// INPUT NILAI — AJAX + Keyboard Shortcuts
// ═══════════════════════════════════════════════════════

const CSRF_TOKEN = '<?= generate_csrf() ?>';
const ROMBEL_ID = <?= intval($rombel_id) ?>;
const TA_ID = <?= intval($ta_id) ?>;
const API_SIMPAN = '<?= base_url("/api/simpan_nilai.php") ?>';
const CP_FASE = '<?= e($fase ?? "E") ?>';
const CP_KELAS = '<?= intval($siswa_list[0]["tingkat"] ?? 8) ?>';

let currentTab = 'siswa';
let currentGroup = '<?= e($group_filter) ?>';
let isSaving = false;
let autoSaveTimer = null;

// ─── Tab switching ───
function switchTab(tab, btn) {
    currentTab = tab;
    const panels = document.querySelectorAll('.tab-panel');
    const targetPanel = document.getElementById('tab-' + tab);
    if (!targetPanel) return;

    panels.forEach(p => {
        if (p === targetPanel) return;
        p.style.opacity = '0';
        p.style.transform = 'translateY(10px)';
        setTimeout(() => { if (p !== targetPanel) p.style.display = 'none'; }, 200);
    });

    targetPanel.style.display = '';
    requestAnimationFrame(() => {
        targetPanel.style.opacity = '1';
        targetPanel.style.transform = 'translateY(0)';
    });

    document.querySelectorAll('#mainTabs .main-tab').forEach(t => t.classList.remove('active'));
    const activeBtn = btn || document.querySelector('#mainTabs .main-tab[data-tab="' + tab + '"]');
    if (activeBtn) activeBtn.classList.add('active');
    try {
        const u = new URL(window.location);
        u.searchParams.set('tab', tab);
        history.replaceState(null, '', u);
    } catch (e) {}
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function switchGroup(group) {
    currentGroup = group;
    const url = new URL(window.location);
    url.searchParams.set('group', group);
    document.body.style.cursor = 'wait';
    window.location.href = url.toString();
}

// ─── Grade input validation ───
function onGradeInput(el) {
    const v = parseFloat(el.value);
    el.classList.remove('filled', 'error', 'success');
    if (el.value === '') return;

    if (isNaN(v) || v < 0 || v > 100) {
        el.classList.add('error');
        setTimeout(() => el.classList.remove('error'), 2000);
    } else {
        el.classList.add('filled');
        el.classList.add('success');
        setTimeout(() => el.classList.remove('success'), 600);
    }
}

// ─── AJAX Save Semua Nilai ───
function collectNilaiData() {
    const data = {};
    document.querySelectorAll('.grade-cell input').forEach(inp => {
        const match = inp.name.match(/nilai\[(\d+)\]\[(\d+)\]/);
        if (!match) return;
        const siswaId = match[1];
        const jabatanId = match[2];
        const val = parseFloat(inp.value);
        if (!isNaN(val) && val > 0) {
            if (!data[siswaId]) data[siswaId] = {};
            data[siswaId][jabatanId] = val;
        }
    });
    return data;
}

function collectFormExtra() {
    const kokurikuler = {}, ekskul = {}, catatan = {};
    // Kokurikuler
    document.querySelectorAll('textarea[name^="kokurikuler["]').forEach(ta => {
        const match = ta.name.match(/kokurikuler\[(\d+)\]/);
        if (match) kokurikuler[match[1]] = ta.value;
    });
    // Ekstrakurikuler — nilai tersinkron dari editor terstruktur ke input hidden
    document.querySelectorAll('input[name^="ekskul["]').forEach(inp => {
        const match = inp.name.match(/ekskul\[(\d+)\]/);
        if (match) ekskul[match[1]] = inp.value;
    });
    // Catatan
    document.querySelectorAll('input[name^="catatan["]').forEach(inp => {
        const match = inp.name.match(/catatan\[(\d+)\]/);
        if (match) catatan[match[1]] = inp.value;
    });
    // Ketidakhadiran manual (total hari)
    const ketidakhadiran = {};
    document.querySelectorAll('input[name^="ketidakhadiran["]').forEach(inp => {
        const match = inp.name.match(/ketidakhadiran\[(\d+)\]\[(\w+)\]/);
        if (!match) return;
        if (!ketidakhadiran[match[1]]) ketidakhadiran[match[1]] = {};
        ketidakhadiran[match[1]][match[2]] = Math.max(0, parseInt(inp.value, 10) || 0);
    });
    return { kokurikuler, ekskul, catatan, ketidakhadiran };
}

function collectCapaianData() {
    const capaian = {};
    const ketBelum = {};
    document.querySelectorAll('textarea[name^="capaian["]').forEach(ta => {
        const match = ta.name.match(/capaian\[(\d+)\]\[(\d+)\]/);
        if (!match) return;
        const sw = match[1], jab = match[2];
        if (!capaian[sw]) capaian[sw] = {};
        if (!ketBelum[sw]) ketBelum[sw] = {};
        capaian[sw][jab] = ta.value;
        const ketEl = document.getElementById('ket_belum_' + sw + '_' + jab);
        ketBelum[sw][jab] = ketEl ? ketEl.value : '';
    });
    return { capaian, keterangan_belum: ketBelum };
}

function setSaveStatus(status, text) {
    const el = document.getElementById('saveStatusText');
    const icon = document.querySelector('#saveStatus i');
    if (!el) return;

    if (status === 'saving') {
        el.innerHTML = '<span style="color:#f59e0b;"><i class="bi bi-hourglass-split me-1"></i>Menyimpan...</span>';
    } else if (status === 'saved') {
        el.innerHTML = '<span style="color:#22c55e;"><i class="bi bi-check-circle-fill me-1"></i>' + text + '</span>';
        setTimeout(() => {
            el.innerHTML = '<i class="bi bi-lightbulb"></i> Menyimpan semua data: Nilai, Kokurikuler, Ekstrakurikuler, Capaian Pembelajaran, dan Catatan Wali Kelas';
        }, 4000);
    } else if (status === 'error') {
        el.innerHTML = '<span style="color:#dc2626;"><i class="bi bi-exclamation-circle-fill me-1"></i>' + text + '</span>';
        setTimeout(() => {
            el.innerHTML = '<i class="bi bi-lightbulb"></i> Menyimpan semua data: Nilai, Kokurikuler, Ekstrakurikuler, Capaian Pembelajaran, dan Catatan Wali Kelas';
        }, 5000);
    }
}

async function saveAllAjax() {
    if (isSaving) return;
    isSaving = true;

    const btn = document.getElementById('btnSaveAll');
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Menyimpan...';
    btn.style.cursor = 'wait';

    setSaveStatus('saving');

    const nilaiData = collectNilaiData();
    const jumlahNilai = Object.values(nilaiData).reduce((a, b) => a + Object.keys(b).length, 0);
    const { capaian, keterangan_belum } = collectCapaianData();
    const jumlahCapaian = Object.values(capaian).reduce((a, b) => a + Object.keys(b).length, 0);
    const extra = collectFormExtra();

    try {
        const resp = await fetch(API_SIMPAN, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({
                rombel_id: ROMBEL_ID,
                tahun_ajaran_id: TA_ID,
                nilai: nilaiData,
                capaian: capaian,
                keterangan_belum: keterangan_belum,
                kokurikuler: extra.kokurikuler,
                ekskul: extra.ekskul,
                catatan: extra.catatan,
                ketidakhadiran: extra.ketidakhadiran
            })
        });

        const result = await resp.json();

        if (result.success) {
            const capMsg = jumlahCapaian ? ' · ' + (result.saved_capaian ?? jumlahCapaian) + ' capaian' : '';
            const raporMsg = result.saved_rapor ? ' · ' + result.saved_rapor + ' data rapor' : '';
            const absMsg = result.saved_absensi ? ' · ketidakhadiran ' + result.saved_absensi + ' siswa' : '';
            setSaveStatus('saved', 'Tersimpan! ' + result.saved + ' data nilai' + capMsg + raporMsg + absMsg + ' · ' + result.timestamp);
            showToast('✓ ' + result.message, 'success', 3000);
        } else {
            setSaveStatus('error', 'Gagal: ' + (result.error || 'Unknown error'));
            showToast('✗ ' + (result.error || 'Gagal menyimpan'), 'danger', 4000);
        }
    } catch (err) {
        setSaveStatus('error', 'Kesalahan jaringan: ' + err.message);
        showToast('✗ Kesalahan jaringan: ' + err.message, 'danger', 4000);
    } finally {
        isSaving = false;
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        btn.style.cursor = 'pointer';
    }
}

// ─── Keyboard Shortcuts ───
function setupKeyboardShortcuts() {
    const gradeInputs = document.querySelectorAll('.grade-cell input');
    if (gradeInputs.length === 0) return;

    // Build grid map: row x col
    const table = document.getElementById('spreadsheetTable');
    if (!table) return;

    const rows = table.querySelectorAll('tbody tr');
    const grid = [];
    rows.forEach(row => {
        const cells = row.querySelectorAll('.grade-cell input');
        if (cells.length > 0) grid.push(Array.from(cells));
    });

    gradeInputs.forEach(function(inp, idx) {
        inp.addEventListener('keydown', function(e) {
            // Find current position in grid
            let curRow = -1, curCol = -1;
            for (let r = 0; r < grid.length; r++) {
                for (let c = 0; c < grid[r].length; c++) {
                    if (grid[r][c] === inp) { curRow = r; curCol = c; break; }
                }
                if (curRow >= 0) break;
            }

            if (e.key === 'ArrowRight' && curCol >= 0) {
                e.preventDefault();
                const next = grid[curRow]?.[curCol + 1];
                if (next) { next.focus(); next.select(); }
            } else if (e.key === 'ArrowLeft' && curCol >= 0) {
                e.preventDefault();
                const prev = grid[curRow]?.[curCol - 1];
                if (prev) { prev.focus(); prev.select(); }
            } else if (e.key === 'ArrowDown' && curRow >= 0) {
                e.preventDefault();
                const below = grid[curRow + 1]?.[curCol];
                if (below) { below.focus(); below.select(); }
            } else if (e.key === 'ArrowUp' && curRow >= 0) {
                e.preventDefault();
                const above = grid[curRow - 1]?.[curCol];
                if (above) { above.focus(); above.select(); }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                // Enter = next row, same column
                if (curRow >= 0) {
                    const below = grid[curRow + 1]?.[curCol];
                    if (below) { below.focus(); below.select(); }
                }
            } else if (e.key === 'Tab') {
                // Tab default behavior = next cell (let browser handle)
            } else if (e.key === 'Escape') {
                inp.value = '';
                inp.classList.remove('filled', 'error', 'success');
            }
        });

        // Auto-select on focus
        inp.addEventListener('focus', function() { this.select(); });
    });
}

// ─── Global Keyboard Shortcuts ───
document.addEventListener('keydown', function(e) {
    // Ctrl+S = Save
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        saveAllAjax();
    }
});

// ─── Auto-save timer (setiap 30 detik jika ada perubahan) ───
let hasUnsavedChanges = false;

function trackChanges() {
    hasUnsavedChanges = true;
}

function startAutoSave() {
    setInterval(() => {
        if (hasUnsavedChanges && !isSaving) {
            saveAllAjax();
            hasUnsavedChanges = false;
        }
    }, 30000); // 30 detik
}

// ─── Init ───
document.addEventListener('DOMContentLoaded', function() {
    // Tab panel transitions
    const panels = document.querySelectorAll('.tab-panel');
    panels.forEach(p => { p.style.transition = 'opacity 0.3s ease, transform 0.3s ease'; });

    // Buka tab dari URL (?tab=rapor|nilai|catatan|capaian|siswa)
    (function () {
        let t = '';
        try { t = (new URL(window.location)).searchParams.get('tab') || ''; } catch (e) {}
        if (t && t !== 'siswa' && document.getElementById('tab-' + t)) {
            switchTab(t);
        }
    })();

    // Setup keyboard shortcuts
    setupKeyboardShortcuts();

    // Mark filled inputs
    document.querySelectorAll('.grade-cell input').forEach(inp => {
        if (inp.value !== '') inp.classList.add('filled');
        inp.addEventListener('input', trackChanges);
    });

    // Track capaian / rapor fields for auto-save (ekskul: input row editor → serialize → trackChanges)
    document.querySelectorAll('textarea[name^="capaian["], textarea[name^="keterangan_belum["], textarea[name^="kokurikuler["], input[name^="catatan["], input[name^="ketidakhadiran["]').forEach(inp => {
        inp.addEventListener('input', trackChanges);
    });

    // Stagger row animations
    document.querySelectorAll('.input-table tbody tr').forEach((row, idx) => {
        row.style.animationDelay = `${idx * 0.02}s`;
    });

    // Smooth scroll
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    // Start auto-save
    startAutoSave();

    // Show keyboard shortcut hints
    console.log('%c⌨️ Keyboard Shortcuts:', 'font-weight:bold; font-size:14px; color:#3b82f6;');
    console.log('  Ctrl+S = Simpan semua');
    console.log('  Arrow Keys = Navigasi antar cell');
    console.log('  Enter = Cell berikutnya (kolom sama)');
    console.log('  Escape = Clear cell');
});

// ─── Ekskul editor terstruktur (format seperti cetak rapor) ───
function ekskulSerialize(editor) {
    const sid = editor.dataset.siswa;
    const hidden = editor.querySelector('input[name="ekskul[' + sid + ']"]');
    if (!hidden) return;
    const lines = [];
    ['wajib', 'pilihan'].forEach(tipe => {
        const parts = [];
        editor.querySelectorAll('.ek-row[data-tipe="' + tipe + '"]').forEach(row => {
            const nama = (row.querySelector('.ek-nama').value || '').trim();
            if (!nama || nama === '-') return;
            const pred = row.querySelector('.ek-pred').value || '';
            const ket = (row.querySelector('.ek-ket').value || '').trim();
            let s = nama;
            if (pred) s += ' (' + pred + ')';
            if (ket && ket !== '-') s += ' - ' + ket;
            parts.push(s);
        });
        if (parts.length) lines.push(tipe.toUpperCase() + ': ' + parts.join(' | '));
    });
    hidden.value = lines.join('\n');
    trackChanges();
}

function ekskulRenumber(editor) {
    editor.querySelectorAll('.ek-row').forEach((row, i) => {
        const no = row.querySelector('.ek-no');
        if (no) no.textContent = i + 1;
    });
}

// Delegasi event editor ekskul (baris bisa ditambah/dihapus dinamis)
document.addEventListener('input', function(e) {
    const editor = e.target.closest && e.target.closest('.ekskul-editor');
    if (editor && e.target.matches && e.target.matches('.ek-nama, .ek-ket')) ekskulSerialize(editor);
});
document.addEventListener('change', function(e) {
    const editor = e.target.closest && e.target.closest('.ekskul-editor');
    if (editor && e.target.matches && e.target.matches('.ek-pred')) ekskulSerialize(editor);
});
document.addEventListener('click', function(e) {
    const del = e.target.closest && e.target.closest('.ek-del');
    if (del) {
        const editor = del.closest('.ekskul-editor');
        del.closest('.ek-row').remove();
        ekskulRenumber(editor);
        ekskulSerialize(editor);
        return;
    }
    const add = e.target.closest && e.target.closest('.ek-add');
    if (add) {
        const editor = add.closest('.ekskul-editor');
        const tipe = add.dataset.tipe || 'wajib';
        const tr = document.createElement('tr');
        tr.className = 'ek-row';
        tr.dataset.tipe = tipe;
        tr.innerHTML = '<td class="ek-no"></td>' +
            '<td><input type="text" class="ek-nama" list="dl-ekskul" placeholder="Nama kegiatan"></td>' +
            '<td><select class="ek-pred"><option value="">-</option><option>A</option><option>B</option><option>C</option><option>D</option><option>E</option></select></td>' +
            '<td><input type="text" class="ek-ket" placeholder="Keterangan"></td>' +
            '<td><button type="button" class="ek-del" title="Hapus baris">&times;</button></td>';
        const groupRows = Array.prototype.slice.call(editor.querySelectorAll('.ek-row[data-tipe="' + tipe + '"]'));
        if (groupRows.length) {
            groupRows[groupRows.length - 1].after(tr);
        } else {
            const grp = editor.querySelector('.ek-group[data-tipe="' + tipe + '"]');
            if (grp) grp.after(tr);
            else editor.querySelector('.ek-mini tbody').appendChild(tr);
        }
        ekskulRenumber(editor);
        ekskulSerialize(editor);
        tr.querySelector('.ek-nama').focus();
    }
});

// ─── Ekskul: generate keterangan AI per baris ───
async function generateEkskul(siswaId) {
    const editor = document.querySelector('.ekskul-editor[data-siswa="' + siswaId + '"]');
    if (!editor) return;
    const btn = editor.querySelector('.ek-ai-btn');
    const rows = Array.prototype.slice.call(editor.querySelectorAll('.ek-row'));
    const entries = rows.map(r => ({
        row: r,
        tipe: r.dataset.tipe || 'wajib',
        nama: (r.querySelector('.ek-nama').value || '').trim(),
        pred: r.querySelector('.ek-pred').value || 'A',
        ket: (r.querySelector('.ek-ket').value || '').trim()
    })).filter(x => x.nama && x.nama !== '-' && !/#N\/A/i.test(x.nama));

    if (entries.length === 0) {
        alert('Isi dulu nama ekskul pada tabel (contoh: Pramuka, predikat A)');
        return;
    }

    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Generating...'; }
    try {
        let filled = 0;
        for (let i = 0; i < entries.length; i++) {
            const e = entries[i];
            if (e.ket && e.ket !== '-') continue; // sudah ada keterangan
            if (btn) btn.innerHTML = '<i class="bi bi-hourglass-split"></i> (' + (i + 1) + '/' + entries.length + ') ' + e.nama + '...';
            try {
                const resp = await fetch('<?= base_url("/api/ai.php") ?>', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                    body: JSON.stringify({
                        action: 'generate_ekskul_keterangan',
                        ekskul: e.nama,
                        predikat: e.pred,
                        jenis: e.tipe,
                        siswa_id: parseInt(siswaId)
                    })
                });
                const data = await resp.json();
                if (data.success && data.result) {
                    e.row.querySelector('.ek-ket').value = String(data.result).replace(/\s+/g, ' ').trim();
                    filled++;
                }
            } catch (err) {
                console.error('eks gen fail', e.nama, err);
            }
        }
        ekskulSerialize(editor);
    } finally {
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-magic"></i> AI Keterangan'; }
    }
}

// ─── Capaian Pembelajaran Generator (per siswa × mapel) ───
async function generateCapaian(siswaId, jabatanId, namaMapel) {
    const cellId = siswaId + '_' + jabatanId;
    const textarea = document.getElementById('capaian_' + cellId);
    if (!textarea) return false;

    const originalPlaceholder = textarea.placeholder;
    textarea.disabled = true;
    textarea.classList.add('loading');
    textarea.placeholder = '✨ Generating dengan AI...';

    try {
        const resp = await fetch('<?= base_url("/api/ai.php") ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF_TOKEN
            },
            body: JSON.stringify({
                action: 'generate_capaian_pembelajaran',
                mata_pelajaran: namaMapel,
                fase: CP_FASE,
                kelas: parseInt(CP_KELAS),
                siswa_id: parseInt(siswaId)
            })
        });
        const data = await resp.json();
        if (data.success) {
            textarea.value = data.result;
            textarea.classList.add('success');
            setTimeout(() => textarea.classList.remove('success'), 600);
            return true;
        } else {
            textarea.classList.add('error');
            console.error('Generate capaian gagal:', data.error);
            setTimeout(() => textarea.classList.remove('error'), 2000);
            return false;
        }
    } catch (err) {
        textarea.classList.add('error');
        console.error('Generate capaian error:', err.message);
        setTimeout(() => textarea.classList.remove('error'), 2000);
        return false;
    } finally {
        textarea.disabled = false;
        textarea.classList.remove('loading');
        textarea.placeholder = originalPlaceholder;
    }
}

/**
 * Generate capaian untuk semua siswa × semua mapel, atau untuk 1 siswa tertentu.
 * @param {number|null} siswaId - null = semua siswa
 */
async function generateCapaianForSiswa(siswaId) {
    const btn = document.getElementById('btnGenerateAll');
    const status = document.getElementById('cpStatus');
    const allTextareas = Array.from(document.querySelectorAll('#tab-capaian textarea[name^="capaian["]'));
    const targets = allTextareas.filter(ta => {
        if (siswaId == null) return true;
        const m = ta.name.match(/capaian\[(\d+)\]\[(\d+)\]/);
        return m && parseInt(m[1]) === parseInt(siswaId);
    });

    if (targets.length === 0) return;

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Generating...';
        btn.style.cursor = 'wait';
    }
    if (status) {
        status.style.display = 'inline';
        status.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Generating capaian...';
    }

    let success = 0, failed = 0;

    for (let i = 0; i < targets.length; i++) {
        const ta = targets[i];
        const m = ta.name.match(/capaian\[(\d+)\]\[(\d+)\]/);
        if (!m) continue;
        const sw = parseInt(m[1]);
        const jab = parseInt(m[2]);
        const row = document.getElementById('cp_row_' + sw + '_' + jab);
        const namaMapel = row ? (row.querySelector('td:nth-child(3)')?.textContent || '').replace(/^[A-Z]+\s+/, '').trim() : 'Mapel';

        if (status) {
            status.innerHTML = `<i class="bi bi-hourglass-split me-1"></i> (${i+1}/${targets.length}) ${namaMapel}...`;
        }
        if (row) row.style.background = 'linear-gradient(90deg, #dbeafe, #bfdbfe)';

        const ok = await generateCapaian(sw, jab, namaMapel);
        if (ok) success++; else failed++;

        if (row) setTimeout(() => { row.style.background = ''; }, 300);
    }

    if (btn) {
        btn.disabled = false;
        btn.style.cursor = 'pointer';
        btn.innerHTML = '<i class="bi bi-magic me-1"></i> Generate Semua (AI)';
    }
    if (status) {
        if (failed === 0) {
            status.innerHTML = `<i class="bi bi-check-circle-fill me-1" style="color:#22c55e"></i> Selesai! ${success} capaian berhasil di-generate`;
        } else {
            status.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1" style="color:#f59e0b"></i> Selesai: ${success} berhasil, ${failed} gagal`;
        }
        setTimeout(() => { status.style.display = 'none'; }, 6000);
    }
}

/** Salin isi capaian siswa pertama ke semua siswa lain (yang masih kosong). */
function copyCapaianFromFirst() {
    const firstSw = <?= json_encode($siswa_list[0]['id'] ?? 0) ?>;
    if (!firstSw) return;

    let copied = 0;
    document.querySelectorAll('#tab-capaian textarea[name^="capaian["]').forEach(ta => {
        const m = ta.name.match(/capaian\[(\d+)\]\[(\d+)\]/);
        if (!m) return;
        const sw = parseInt(m[1]);
        const jab = parseInt(m[2]);
        if (sw === firstSw) return;

        const source = document.getElementById('capaian_' + firstSw + '_' + jab);
        const ketSource = document.getElementById('ket_belum_' + firstSw + '_' + jab);
        const ketTarget = document.getElementById('ket_belum_' + sw + '_' + jab);

        if (!ta.value.trim() && source && source.value.trim()) {
            ta.value = source.value;
            copied++;
        }
        if (!ketTarget.value.trim() && ketSource && ketSource.value.trim()) {
            ketTarget.value = ketSource.value;
        }
    });

    showToast('✓ ' + copied + ' capaian disalin dari siswa pertama', 'success', 3000);
}

// ─── Filter Capaian per Mapel / per Siswa ───
(function () {
    const mapelSel = document.getElementById('cpMapelFilter');
    const siswaSel = document.getElementById('cpSiswaFilter');
    const resetBtn = document.getElementById('cpResetFilter');
    const infoEl = document.getElementById('cpFilterInfo');
    if (!mapelSel || !siswaSel) return;

    function applyFilter() {
        const mapel = mapelSel.value;
        const siswa = siswaSel.value;
        const rows = document.querySelectorAll('#tab-capaian .cp-row');
        let visible = 0;
        rows.forEach(r => {
            const okM = !mapel || r.dataset.mapel === mapel;
            const okS = !siswa || r.dataset.siswa === siswa;
            r.style.display = (okM && okS) ? '' : 'none';
            if (okM && okS) visible++;
        });
        // Renumber kolom No
        let no = 1;
        rows.forEach(r => {
            if (r.style.display === 'none') return;
            const td = r.querySelector('td:first-child');
            if (td) td.textContent = no++;
        });
        if (infoEl) {
            const parts = [];
            if (mapel) parts.push(mapelSel.options[mapelSel.selectedIndex].text);
            if (siswa) parts.push(siswaSel.options[siswaSel.selectedIndex].text);
            infoEl.textContent = parts.length ? '· ' + visible + ' baris (' + parts.join(' · ') + ')' : '· ' + visible + ' baris total';
        }
    }

    mapelSel.addEventListener('change', applyFilter);
    siswaSel.addEventListener('change', applyFilter);
    if (resetBtn) resetBtn.addEventListener('click', function () {
        mapelSel.value = '';
        siswaSel.value = '';
        applyFilter();
    });

    applyFilter();
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
