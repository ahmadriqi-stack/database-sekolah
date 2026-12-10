<?php
/**
 * API Jadwal Pelajaran
 * Handles CRUD operations and conflict detection
 */

require_once __DIR__ . '/../includes/auth.php';
require_guru_or_admin();

// Rate limit — 10 req / 60 detik
if (!check_rate_limit('api_jadwal', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

header('Content-Type: application/json');

/** Query helper — fetch single row with prepared int param */
function q_int($conn, $sql, $id) {
    $stmt = $conn->prepare($sql . " LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// CSRF wajib untuk semua aksi tulis (POST) — JANGAN terima dari GET (bocor via referer/log)
$writeActions = ['save', 'delete', 'delete_all', 'add', 'update', 'create', 'set_wali'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' || in_array($action, $writeActions, true)) {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (empty($csrf) || !verify_csrf($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
        exit();
    }
}

switch ($action) {

    // ─── Check Conflict ───
    case 'check_conflict':
        $rombel_id = intval($_POST['rombel_id'] ?? 0);
        $guru_id = intval($_POST['guru_id'] ?? 0);

        if (get_user_role() !== 'admin') {
            $g = get_current_guru_id();
            $allowed = false;
            if ($g > 0 && $rombel_id > 0) {
                $st = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND rombel_id=? UNION SELECT 1 FROM guru_mapel WHERE guru_id=? AND rombel_id=? LIMIT 1");
                $st->bind_param('iiii', $g, $rombel_id, $g, $rombel_id);
                $st->execute();
                $allowed = (bool)$st->get_result()->fetch_row();
                $st->close();
            }
            if (!$allowed) {
                echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
                exit();
            }
        }
        $mapel_id = intval($_POST['mapel_id'] ?? 0);
        $hari = $_POST['hari'] ?? '';
        $jam_mulai = $_POST['jam_mulai'] ?? '';
        $jam_selesai = $_POST['jam_selesai'] ?? '';
        $tahun_ajaran_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        $exclude_id = intval($_POST['exclude_id'] ?? 0);

        // Normalisasi jam HH:MM
        $jam_mulai = substr(preg_replace('/[^\d:]/', '', $jam_mulai), 0, 5);
        $jam_selesai = substr(preg_replace('/[^\d:]/', '', $jam_selesai), 0, 5);

        // Mapel khusus: Istirahat, Apel (Senin), Solat Jum'at, IMLA & Piket (Jumat) — guru opsional
        $mapel_kode = '';
        $is_ist = false;
        $is_apel = false;
        $is_jumat = false;
        $is_imla = false;
        $is_piket = false;
        if ($mapel_id > 0) {
            $mi = q_int($conn, "SELECT id, kode FROM mapel WHERE id=?", $mapel_id);
            $mapel_kode = strtoupper($mi['kode'] ?? '');
            $is_ist = ($mapel_kode === 'IST');
            $is_apel = ($mapel_kode === 'APEL');
            $is_jumat = in_array($mapel_kode, ['JUMAT','SHOLAT'], true);
            $is_imla = ($mapel_kode === 'IMLA');
            $is_piket = ($mapel_kode === 'PIKET');
        }
        if ($is_ist && !$guru_id) {
            $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-IST'", 0);
            if ($gi) $guru_id = (int)$gi['id'];
        }
        if ($is_apel && !$guru_id) {
            $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-APEL'", 0);
            if ($gi) $guru_id = (int)$gi['id'];
        }
        if ($is_jumat && !$guru_id) {
            $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-JUMAT'", 0);
            if ($gi) $guru_id = (int)$gi['id'];
        }
        if ($is_imla && !$guru_id) {
            $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-IMLA'", 0);
            if ($gi) $guru_id = (int)$gi['id'];
        }
        if ($is_piket && !$guru_id) {
            $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-PIKET'", 0);
            if ($gi) $guru_id = (int)$gi['id'];
        }

        if ($is_apel && $hari !== 'Senin') {
            echo json_encode(['success' => false, 'error' => 'Apel hanya dijadwalkan pada hari Senin']);
            exit();
        }
        if (($is_jumat || $is_imla || $is_piket) && $hari !== 'Jumat') {
            $err = $is_imla ? 'IMLA hanya dijadwalkan pada hari Jumat'
                : ($is_piket ? 'Piket Kelas hanya dijadwalkan pada hari Jumat'
                : "Solat Jum'at hanya dijadwalkan pada hari Jumat");
            echo json_encode(['success' => false, 'error' => $err]);
            exit();
        }

        // Pusa Summah: Kamis — kelas 7/8/9 tidak boleh PJOK
        if ($rombel_id > 0 && $mapel_kode === 'PJOK' && $hari === 'Kamis') {
            $ri = q_int($conn, "SELECT tingkat FROM rombel WHERE id=?", $rombel_id);
            $tingkat_j = (int)($ri['tingkat'] ?? 0);
            if (in_array($tingkat_j, [7, 8, 9], true)) {
                echo json_encode(['success' => false, 'error' => 'PJOK tidak boleh dijadwalkan hari Kamis untuk kelas 7, 8, dan 9 (Pusa Summah)']);
                exit();
            }
        }

        if (!$rombel_id || (!$guru_id && !$is_ist && !$is_apel && !$is_jumat && !$is_imla && !$is_piket) || !$hari || !$jam_mulai || !$jam_selesai || !$tahun_ajaran_id) {
            echo json_encode(['success' => false, 'error' => 'Data tidak lengkap']);
            exit();
        }

        // Validasi hari dan format waktu
        $validHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        if (!in_array($hari, $validHari)) {
            echo json_encode(['success' => false, 'error' => 'Hari tidak valid']);
            exit();
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $jam_mulai) || !preg_match('/^\d{2}:\d{2}$/', $jam_selesai)) {
            echo json_encode(['success' => false, 'error' => 'Format waktu tidak valid']);
            exit();
        }
        if ($jam_mulai >= $jam_selesai) {
            echo json_encode(['success' => false, 'error' => 'Jam selesai harus lebih besar dari jam mulai']);
            exit();
        }

        $conflicts = [];

        // 1. Cek bentrok rombel + jam (sama kelas, waktu overlap)
        $sql = "SELECT j.*, g.nama_lengkap AS nama_guru, m.nama_mapel, m.kode AS kode_mapel, r.nama_kelas
                FROM jadwal_pelajaran j
                JOIN guru g ON j.guru_id = g.id
                JOIN mapel m ON j.mapel_id = m.id
                JOIN rombel r ON j.rombel_id = r.id
                WHERE j.rombel_id = ? AND j.hari = ? AND j.tahun_ajaran_id = ?
                AND j.jam_mulai < ? AND j.jam_selesai > ?";
        if ($exclude_id > 0) $sql .= " AND j.id != ?";
        $sql .= " ORDER BY j.jam_mulai";

        $stmt = $conn->prepare($sql);
        if ($exclude_id > 0) {
            $stmt->bind_param("issisi", $rombel_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai, $exclude_id);
        } else {
            $stmt->bind_param("issis", $rombel_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $gname = $row['nama_guru'];
            if (in_array($row['kode_mapel'] ?? '', ['IST','APEL','JUMAT','SHOLAT','IMLA','PIKET'], true) || in_array($gname, ['Istirahat','Apel'], true) || strpos((string)$gname, 'Solat Jum') === 0 || $gname === 'IMLA' || strpos((string)$gname, 'Piket') === 0) {
                $msg = "Kelas {$row['nama_kelas']} sudah ada jadwal: {$row['nama_mapel']} ({$row['jam_mulai']} - {$row['jam_selesai']})";
            } else {
                $msg = "Kelas {$row['nama_kelas']} sudah ada jadwal: {$row['nama_mapel']} ({$row['jam_mulai']} - {$row['jam_selesai']}) oleh {$gname}";
            }
            $conflicts[] = [
                'type' => 'rombel',
                'message' => $msg,
                'jadwal' => $row
            ];
        }
        $stmt->close();

        // 2. Cek bentrok guru + jam (lewati untuk Istirahat/Apel/Solat Jum'at/IMLA/Piket)
        if (!$is_ist && !$is_apel && !$is_jumat && !$is_imla && !$is_piket && $guru_id > 0) {
            $sql2 = "SELECT j.*, r.nama_kelas, m.nama_mapel, g.nama_lengkap AS nama_guru
                    FROM jadwal_pelajaran j
                    JOIN rombel r ON j.rombel_id = r.id
                    JOIN mapel m ON j.mapel_id = m.id
                    JOIN guru g ON j.guru_id = g.id
                    WHERE j.guru_id = ? AND j.hari = ? AND j.tahun_ajaran_id = ?
                    AND j.jam_mulai < ? AND j.jam_selesai > ?
                    AND m.kode NOT IN ('IST','APEL','JUMAT','SHOLAT','IMLA','PIKET')";
            if ($exclude_id > 0) $sql2 .= " AND j.id != ?";
            $sql2 .= " ORDER BY j.jam_mulai";

            $stmt2 = $conn->prepare($sql2);
            if ($exclude_id > 0) {
                $stmt2->bind_param("issisi", $guru_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai, $exclude_id);
            } else {
                $stmt2->bind_param("issis", $guru_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai);
            }
            $stmt2->execute();
            $result2 = $stmt2->get_result();
            while ($row = $result2->fetch_assoc()) {
                $conflicts[] = [
                    'type' => 'guru',
                    'message' => "BENTROK GURU: {$row['nama_guru']} sudah mengajar di {$row['nama_kelas']}: {$row['nama_mapel']} ({$row['jam_mulai']} - {$row['jam_selesai']})",
                    'jadwal' => $row
                ];
            }
            $stmt2->close();
        }

        echo json_encode([
            'success' => true,
            'has_conflict' => count($conflicts) > 0,
            'conflicts' => $conflicts
        ]);
        break;

    // ─── Save Jadwal ───
    case 'save':
        $rombel_id = intval($_POST['rombel_id'] ?? 0);
        $guru_id = intval($_POST['guru_id'] ?? 0);
        $mapel_id = intval($_POST['mapel_id'] ?? 0);
        $hari = $_POST['hari'] ?? '';
        $jam_mulai = $_POST['jam_mulai'] ?? '';
        $jam_selesai = $_POST['jam_selesai'] ?? '';
        $tahun_ajaran_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        $ruang = trim($_POST['ruang'] ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');
        $edit_id = intval($_POST['edit_id'] ?? 0);

        // Privilege: hanya admin atau wali kelas rombel yang boleh menyimpan jadwal
        if (get_user_role() !== 'admin' && !is_wali_kelas($conn, $rombel_id)) {
            echo json_encode(['success' => false, 'error' => 'Akses ditolak — hanya admin atau wali kelas yang dapat menyimpan jadwal']);
            exit();
        }
        if (get_user_role() !== 'admin' && $edit_id > 0) {
            $stmt = $conn->prepare("SELECT id FROM jadwal_pelajaran WHERE id=? AND rombel_id=? LIMIT 1");
            if (!$stmt) {
                echo json_encode(['success' => false, 'error' => 'Gagal memverifikasi jadwal']);
                exit();
            }
            $stmt->bind_param("ii", $edit_id, $rombel_id);
            $stmt->execute();
            $owned = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();
            if (!$owned) {
                echo json_encode(['success' => false, 'error' => 'Jadwal tidak ditemukan atau bukan rombel yang Anda kelola']);
                exit();
            }
        }

        // Normalisasi jam ke HH:MM
        $jam_mulai = substr(preg_replace('/[^\d:]/', '', $jam_mulai), 0, 5);
        $jam_selesai = substr(preg_replace('/[^\d:]/', '', $jam_selesai), 0, 5);

        // Validasi
        $valid_hari = ['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
        if (!in_array($hari, $valid_hari)) {
            echo json_encode(['success' => false, 'error' => 'Hari tidak valid']);
            exit();
        }

        // Mapel khusus: Istirahat, Apel, Solat Jum'at, IMLA, Piket — guru opsional (akun sistem)
        $mapel_kode = '';
        $is_ist = false;
        $is_apel = false;
        $is_jumat = false;
        $is_imla = false;
        $is_piket = false;
        if ($mapel_id > 0) {
            $mi = q_int($conn, "SELECT id, kode FROM mapel WHERE id=?", $mapel_id);
            $mapel_kode = strtoupper($mi['kode'] ?? '');
            $is_ist = ($mapel_kode === 'IST');
            $is_apel = ($mapel_kode === 'APEL');
            $is_jumat = in_array($mapel_kode, ['JUMAT','SHOLAT'], true);
            $is_imla = ($mapel_kode === 'IMLA');
            $is_piket = ($mapel_kode === 'PIKET');
        }
        if ($is_ist) {
            if (!$guru_id) {
                $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-IST'", 0);
                $guru_id = $gi ? (int)$gi['id'] : 0;
            }
            if (!$guru_id) {
                echo json_encode(['success' => false, 'error' => 'Akun sistem Istirahat belum tersedia']);
                exit();
            }
        }
        if ($is_apel) {
            if ($hari !== 'Senin') {
                echo json_encode(['success' => false, 'error' => 'Apel hanya dijadwalkan pada hari Senin']);
                exit();
            }
            if (!$guru_id) {
                $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-APEL'", 0);
                $guru_id = $gi ? (int)$gi['id'] : 0;
            }
            if (!$guru_id) {
                echo json_encode(['success' => false, 'error' => 'Akun sistem Apel belum tersedia']);
                exit();
            }
        }
        if ($is_jumat) {
            if ($hari !== 'Jumat') {
                echo json_encode(['success' => false, 'error' => "Solat Jum'at hanya dijadwalkan pada hari Jumat"]);
                exit();
            }
            if (!$guru_id) {
                $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-JUMAT'", 0);
                $guru_id = $gi ? (int)$gi['id'] : 0;
            }
            if (!$guru_id) {
                echo json_encode(['success' => false, 'error' => "Akun sistem Solat Jum'at belum tersedia"]);
                exit();
            }
        }
        if ($is_imla) {
            if ($hari !== 'Jumat') {
                echo json_encode(['success' => false, 'error' => 'IMLA hanya dijadwalkan pada hari Jumat']);
                exit();
            }
            if (!$guru_id) {
                $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-IMLA'", 0);
                $guru_id = $gi ? (int)$gi['id'] : 0;
            }
            if (!$guru_id) {
                echo json_encode(['success' => false, 'error' => 'Akun sistem IMLA belum tersedia']);
                exit();
            }
        }
        if ($is_piket) {
            if ($hari !== 'Jumat') {
                echo json_encode(['success' => false, 'error' => 'Piket Kelas hanya dijadwalkan pada hari Jumat']);
                exit();
            }
            if (!$guru_id) {
                $gi = q_int($conn, "SELECT id FROM guru WHERE nip='SYSTEM-PIKET'", 0);
                $guru_id = $gi ? (int)$gi['id'] : 0;
            }
            if (!$guru_id) {
                echo json_encode(['success' => false, 'error' => 'Akun sistem Piket Kelas belum tersedia']);
                exit();
            }
        }

        // Pusa Summah: Kamis — kelas 7/8/9 tidak boleh PJOK
        if ($rombel_id > 0 && $mapel_kode === 'PJOK' && $hari === 'Kamis') {
            $ri = q_int($conn, "SELECT tingkat FROM rombel WHERE id=?", $rombel_id);
            $tingkat = (int)($ri['tingkat'] ?? 0);
            if (in_array($tingkat, [7, 8, 9], true)) {
                echo json_encode(['success' => false, 'error' => 'PJOK tidak boleh dijadwalkan hari Kamis untuk kelas 7, 8, dan 9 (Pusa Summah)']);
                exit();
            }
        }

        if (!$rombel_id || (!$guru_id && !$is_ist && !$is_apel && !$is_jumat && !$is_imla && !$is_piket) || !$mapel_id || !$jam_mulai || !$jam_selesai || !$tahun_ajaran_id) {
            echo json_encode(['success' => false, 'error' => 'Data tidak lengkap']);
            exit();
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $jam_mulai) || !preg_match('/^\d{2}:\d{2}$/', $jam_selesai)) {
            echo json_encode(['success' => false, 'error' => 'Format waktu tidak valid (HH:MM)']);
            exit();
        }
        if ($jam_mulai >= $jam_selesai) {
            echo json_encode(['success' => false, 'error' => 'Jam selesai harus lebih besar dari jam mulai']);
            exit();
        }

        // Auto-check conflict server-side
        try {
            $sql = "SELECT j.id FROM jadwal_pelajaran j
                    WHERE j.rombel_id = ? AND j.hari = ? AND j.tahun_ajaran_id = ?
                    AND j.jam_mulai < ? AND j.jam_selesai > ?";
            if ($edit_id > 0) $sql .= " AND j.id != ?";
            $stmt = $conn->prepare($sql);
            if ($edit_id > 0) {
                $stmt->bind_param("issisi", $rombel_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai, $edit_id);
            } else {
                $stmt->bind_param("issis", $rombel_id, $hari, $tahun_ajaran_id, $jam_selesai, $jam_mulai);
            }
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $stmt->close();
                echo json_encode(['success' => false, 'error' => 'Bentrok! Kelas sudah memiliki jadwal pada jam tersebut']);
                exit();
            }
            $stmt->close();

            // Check guru conflict (lewati untuk Istirahat/Apel/Solat Jum'at/IMLA/Piket)
            if (!$is_ist && !$is_apel && !$is_jumat && !$is_imla && !$is_piket && $guru_id > 0) {
                $sql2 = "SELECT j.id FROM jadwal_pelajaran j
                         JOIN mapel m ON j.mapel_id = m.id
                         WHERE j.guru_id = ? AND j.hari = ? AND j.tahun_ajaran_id = ?
                         AND j.jam_mulai < ? AND j.jam_selesai > ?
                         AND m.kode NOT IN ('IST','APEL','JUMAT','SHOLAT','IMLA','PIKET')";
                if ($edit_id > 0) $sql2 .= " AND j.id != ?";
                $stmt2 = $conn->prepare($sql2);
                if ($edit_id > 0) {
                    $stmt2->bind_param("issisi", $guru_id, $hari, $tahun_ajaran_id, $jam_mulai, $jam_selesai, $edit_id);
                } else {
                    $stmt2->bind_param("issis", $guru_id, $hari, $tahun_ajaran_id, $jam_selesai, $jam_mulai);
                }
                $stmt2->execute();
                if ($stmt2->get_result()->num_rows > 0) {
                    $stmt2->close();
                    echo json_encode(['success' => false, 'error' => 'Bentrok! Nama guru tidak boleh dijadwalkan di 2 kelas sekaligus pada jam yang sama']);
                    exit();
                }
                $stmt2->close();
            }

            if ($edit_id > 0) {
                // Update — 10 param: i i i s s s i s s i
                $stmt = $conn->prepare("UPDATE jadwal_pelajaran SET rombel_id=?, guru_id=?, mapel_id=?, hari=?, jam_mulai=?, jam_selesai=?, tahun_ajaran_id=?, ruang=?, keterangan=? WHERE id=?");
                $stmt->bind_param("iiisssissi", $rombel_id, $guru_id, $mapel_id, $hari, $jam_mulai, $jam_selesai, $tahun_ajaran_id, $ruang, $keterangan, $edit_id);
            } else {
                // Insert — 9 param: i i i s s s i s s
                $stmt = $conn->prepare("INSERT INTO jadwal_pelajaran (rombel_id, guru_id, mapel_id, hari, jam_mulai, jam_selesai, tahun_ajaran_id, ruang, keterangan) VALUES (?,?,?,?,?,?,?,?,?)");
                $stmt->bind_param("iiisssiss", $rombel_id, $guru_id, $mapel_id, $hari, $jam_mulai, $jam_selesai, $tahun_ajaran_id, $ruang, $keterangan);
            }

            if ($stmt->execute()) {
                $newId = $edit_id > 0 ? $edit_id : $stmt->insert_id;
                audit_log($conn, $edit_id > 0 ? 'JADWAL_UPDATE' : 'JADWAL_CREATE', "Jadwal ID: " . $newId);
                echo json_encode(['success' => true, 'message' => $edit_id > 0 ? 'Jadwal berhasil diperbarui' : 'Jadwal berhasil ditambahkan', 'id' => $newId]);
            } else {
                error_log('jadwal save error: ' . $stmt->error);
                echo json_encode(['success' => false, 'error' => 'Gagal menyimpan jadwal']);
            }
            $stmt->close();
        } catch (Throwable $ex) {
            error_log('jadwal save error: ' . $ex->getMessage());
            echo json_encode(['success' => false, 'error' => 'Gagal menyimpan jadwal (server)']);
        }
        break;

    // ─── Delete Jadwal ───
    case 'delete':
        if (get_user_role() !== 'admin') {
            echo json_encode(['success' => false, 'error' => 'Hanya admin yang dapat menghapus jadwal']);
            exit();
        }
        $id = intval($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'ID tidak valid']);
            exit();
        }
        $stmt = $conn->prepare("DELETE FROM jadwal_pelajaran WHERE id=?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            audit_log($conn, 'JADWAL_DELETE', "Jadwal ID: $id");
            echo json_encode(['success' => true, 'message' => 'Jadwal berhasil dihapus']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Gagal menghapus jadwal']);
        }
        $stmt->close();
        break;

    // ─── Delete All Jadwal ───
    case 'delete_all':
        if (get_user_role() !== 'admin') {
            echo json_encode(['success' => false, 'error' => 'Hanya admin yang dapat menghapus semua jadwal']);
            exit();
        }
        $rombel_id = intval($_POST['rombel_id'] ?? 0);
        $guru_id = intval($_POST['guru_id'] ?? 0);
        $tahun_ajaran_id = intval($_POST['tahun_ajaran_id'] ?? 0);
        if (!$tahun_ajaran_id) {
            $ta = q_int($conn, "SELECT id, nama FROM tahun_ajaran WHERE is_aktif=1", 0);
            $tahun_ajaran_id = intval($ta['id'] ?? 0);
            $ta_nama = $ta['nama'] ?? '';
        } else {
            $ta = q_int($conn, "SELECT id, nama FROM tahun_ajaran WHERE id=?", $tahun_ajaran_id);
            $ta_nama = $ta['nama'] ?? '';
        }
        if (!$tahun_ajaran_id) {
            echo json_encode(['success' => false, 'error' => 'Tahun ajaran aktif tidak ditemukan']);
            exit();
        }

        try {
            $sql = "SELECT j.*, g.nama_lengkap AS nama_guru, m.nama_mapel, m.kode AS kode_mapel, r.nama_kelas
                    FROM jadwal_pelajaran j
                    JOIN guru g ON j.guru_id = g.id
                    JOIN mapel m ON j.mapel_id = m.id
                    JOIN rombel r ON j.rombel_id = r.id
                    WHERE j.tahun_ajaran_id = ?";
            $params = [$tahun_ajaran_id];
            $types = 'i';
            if ($rombel_id > 0) {
                $sql .= " AND j.rombel_id = ?";
                $params[] = $rombel_id;
                $types .= 'i';
            }
            if ($guru_id > 0) {
                $sql .= " AND j.guru_id = ?";
                $params[] = $guru_id;
                $types .= 'i';
            }
            $sql .= " ORDER BY FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $jumlah = count($rows);
            if ($jumlah === 0) {
                echo json_encode(['success' => false, 'error' => 'Tidak ada jadwal yang bisa dihapus']);
                exit();
            }

            // Backup sebelum hapus
            $backup_dir = dirname(__DIR__) . '/_private';
            if (!is_dir($backup_dir)) {
                @mkdir($backup_dir, 0755, true);
            }
            $stamp = date('Ymd_His');
            $scope = ($rombel_id > 0 ? 'k' . $rombel_id : 'all') . ($guru_id > 0 ? '_g' . $guru_id : '');
            $backup_file = $backup_dir . "/jadwal_backup_ta{$tahun_ajaran_id}_{$scope}_{$stamp}.json";
            $payload = [
                'tanggal_backup' => date('Y-m-d H:i:s'),
                'tahun_ajaran_id' => $tahun_ajaran_id,
                'tahun_ajaran' => $ta_nama,
                'filter_rombel_id' => $rombel_id,
                'filter_guru_id' => $guru_id,
                'total' => $jumlah,
                'data' => $rows,
            ];
            if (file_put_contents($backup_file, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
                echo json_encode(['success' => false, 'error' => 'Gagal membuat backup jadwal']);
                exit();
            }

            $sql_del = "DELETE FROM jadwal_pelajaran WHERE tahun_ajaran_id = ?";
            $del_params = [$tahun_ajaran_id];
            $del_types = 'i';
            if ($rombel_id > 0) {
                $sql_del .= " AND rombel_id = ?";
                $del_params[] = $rombel_id;
                $del_types .= 'i';
            }
            if ($guru_id > 0) {
                $sql_del .= " AND guru_id = ?";
                $del_params[] = $guru_id;
                $del_types .= 'i';
            }
            $stmt_del = $conn->prepare($sql_del);
            $stmt_del->bind_param($del_types, ...$del_params);
            $stmt_del->execute();
            $deleted = $stmt_del->affected_rows;
            $stmt_del->close();

            $scope_txt = 'seluruh TA ' . $ta_nama;
            if ($rombel_id > 0) {
                $rn = q_int($conn, "SELECT nama_kelas FROM rombel WHERE id=?", $rombel_id);
                $scope_txt = 'kelas ' . ($rn['nama_kelas'] ?? $rombel_id);
            }
            if ($guru_id > 0) {
                $gn = q_int($conn, "SELECT nama_lengkap FROM guru WHERE id=?", $guru_id);
                $scope_txt .= ' / guru ' . ($gn['nama_lengkap'] ?? $guru_id);
            }
            audit_log($conn, 'JADWAL_DELETE_ALL', "Hapus $deleted jadwal ($scope_txt); backup: " . basename($backup_file));
            echo json_encode([
                'success' => true,
                'message' => "Berhasil hapus $deleted jadwal",
                'deleted' => $deleted,
                'backup' => basename($backup_file),
            ]);
        } catch (Throwable $ex) {
            error_log('jadwal delete_all error: ' . $ex->getMessage());
            echo json_encode(['success' => false, 'error' => 'Gagal menghapus semua jadwal (server)']);
        }
        break;

    // ─── Get Jadwal List ───
    case 'list':
        $tahun_ajaran_id = intval($_GET['tahun_ajaran_id'] ?? 0);
        $rombel_id = intval($_GET['rombel_id'] ?? 0);

        if (!$tahun_ajaran_id) {
            $ta = q_int($conn, "SELECT id FROM tahun_ajaran WHERE is_aktif=1", 0);
            $tahun_ajaran_id = $ta['id'] ?? 0;
        }

        // Guru non-admin hanya boleh melihat jadwal rombel yang dia wali/guru mapel-nya.
        if (get_user_role() !== 'admin') {
            $guru_id = get_current_guru_id();
            $allowed_rombels = [];
            if ($guru_id > 0) {
                $st = $conn->prepare("SELECT DISTINCT rombel_id FROM guru_jabatan WHERE guru_id=? UNION SELECT DISTINCT rombel_id FROM guru_mapel WHERE guru_id=?");
                $st->bind_param('ii', $guru_id, $guru_id);
                $st->execute();
                $res = $st->get_result();
                while ($r = $res->fetch_row()) { $allowed_rombels[] = intval($r[0]); }
                $st->close();
            }
            if ($rombel_id > 0 && !in_array($rombel_id, $allowed_rombels, true)) {
                echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
                exit();
            }
            if ($rombel_id === 0 && !empty($allowed_rombels)) {
                // default filter ke rombel yang diizinkan
                $rombel_id = $allowed_rombels[0];
            } elseif ($rombel_id === 0) {
                echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
                exit();
            }
        }

        $sql = "SELECT j.*, g.nama_lengkap AS nama_guru, m.nama_mapel, m.kode AS kode_mapel, r.nama_kelas
                FROM jadwal_pelajaran j
                JOIN guru g ON j.guru_id = g.id
                JOIN mapel m ON j.mapel_id = m.id
                JOIN rombel r ON j.rombel_id = r.id
                WHERE j.tahun_ajaran_id = ?";
        $params = [$tahun_ajaran_id];
        $types = 'i';

        if ($rombel_id > 0) {
            $sql .= " AND j.rombel_id = ?";
            $params[] = $rombel_id;
            $types .= 'i';
        }

        $sql .= " ORDER BY FIELD(j.hari, 'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $jadwals = [];
        while ($row = $result->fetch_assoc()) {
            $jadwals[] = $row;
        }
        $stmt->close();

        echo json_encode(['success' => true, 'data' => $jadwals]);
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Action tidak valid']);
        break;
}
?>
