<?php
/**
 * API Absensi Siswa — sumber data: tabel absensi_siswa (sama dengan UI + absensi_scan.php)
 * Scope: admin = semua; guru = hanya kelas yang diampu (wali).
 */
require_once __DIR__ . '/../includes/auth.php';
require_guru_or_admin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// CSRF wajib untuk aksi tulis
if ($action === 'scan' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) $input = $_POST;
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
    if (empty($csrf) || !verify_csrf($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF token invalid']);
        return;
    }
}

switch ($action) {
    case 'scan':
        handleScan();
        break;
    case 'today':
        getTodayAbsensi();
        break;
    case 'history':
        getHistory();
        break;
    case 'stats':
        getStats();
        break;
    case 'export':
        exportAbsensi();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Action tidak valid']);
}

/** Admin = full access. Guru = hanya kelas yang diampu (wali). */
function absensi_is_admin() {
    return get_user_role() === 'admin';
}

/** Guru id untuk user login (0 jika bukan guru / tidak ada referensi). */
function absensi_guru_id($conn) {
    if (!isset($_SESSION['_guru_id'])) {
        $_SESSION['_guru_id'] = 0;
        if (function_exists('get_user_role') && get_user_role() === 'guru' && isset($_SESSION['user_id'])) {
            $stmt = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
            $stmt->bind_param("i", $_SESSION['user_id']);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $_SESSION['_guru_id'] = intval($row['referensi_id'] ?? 0);
        }
    }
    return intval($_SESSION['_guru_id']);
}

/**
 * Filter rombel_id yang boleh dibaca guru.
 * Admin: null (tanpa filter). Guru: array id rombel wali, [] jika bukan wali.
 */
function absensi_allowed_rombel_ids($conn) {
    if (absensi_is_admin()) {
        return null;
    }
    $guruId = absensi_guru_id($conn);
    if ($guruId <= 0) {
        return [];
    }
    $ids = [];
    $stmt = $conn->prepare("SELECT id FROM rombel WHERE wali_kelas_id=?");
    $stmt->bind_param("i", $guruId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ids[] = intval($row['id']);
    }
    $stmt->close();
    return $ids;
}

/** true jika guru boleh baca siswa ini (admin atau wali rombel siswa). */
function absensi_can_read_siswa($conn, $rombelId) {
    if (absensi_is_admin()) {
        return true;
    }
    return is_wali_kelas($conn, intval($rombelId));
}

/** Bangun clause WHERE scope untuk absensi_siswa. */
function absensi_scope_clause($allowed, $prefix = 's') {
    if ($allowed === null) {
        return ['sql' => '', 'params' => [], 'types' => ''];
    }
    if (empty($allowed)) {
        return ['sql' => ' AND 1=0', 'params' => [], 'types' => ''];
    }
    $placeholders = implode(',', array_fill(0, count($allowed), '?'));
    $sql = " AND {$prefix}.rombel_id IN ($placeholders)";
    return ['sql' => $sql, 'params' => array_values($allowed), 'types' => str_repeat('i', count($allowed))];
}

function handleScan() {
    global $conn;

    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) {
        $data = $_POST;
    }

    $nisn = $data['nisn'] ?? '';
    if (empty($nisn)) {
        echo json_encode(['success' => false, 'message' => 'NISN tidak boleh kosong']);
        return;
    }

    if (!check_rate_limit('absensi_scan', 60, 60)) {
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak scan. Mohon tunggu sebentar.']);
        return;
    }

    $stmt = $conn->prepare("SELECT id, nama_lengkap, nisn, rombel_id FROM siswa WHERE nisn = ? LIMIT 1");
    $stmt->bind_param("s", $nisn);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$siswa) {
        echo json_encode(['success' => false, 'message' => "Siswa tidak ditemukan. Periksa kembali NISN Anda."]);
        return;
    }

    // Scope scan: admin atau wali kelas siswa
    if (!absensi_can_read_siswa($conn, $siswa['rombel_id'] ?? 0)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak - hanya wali kelas atau admin']);
        return;
    }

    $siswa_id = intval($siswa['id']);
    $rombel_id = intval($siswa['rombel_id'] ?? 0);
    $tanggal = date('Y-m-d');
    $jam_sekarang = date('H:i:s');
    // Batas toleransi (setelah jam ini = terlambat bila enum mendukung)
    $jam_batas = '07:01:00';
    $status = ($jam_sekarang > $jam_batas) ? 'terlambat' : 'hadir';

    $stmt = $conn->prepare("SELECT id, status FROM absensi_siswa WHERE siswa_id = ? AND tanggal = ? LIMIT 1");
    $stmt->bind_param("is", $siswa_id, $tanggal);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $stmt = $conn->prepare("UPDATE absensi_siswa SET status = ?, keterangan = 'Scan QR', updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("si", $status, $existing['id']);
        if (!$stmt->execute()) {
            // Fallback bila ENUM tidak punya terlambat
            $stmt->close();
            $stmt = $conn->prepare("UPDATE absensi_siswa SET status = 'hadir', keterangan = 'Scan QR', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $existing['id']);
            $stmt->execute();
            $status = 'hadir';
        }
        $stmt->close();

        echo json_encode([
            'success' => true,
            'type' => 'checkin',
            'message' => " {$siswa['nama_lengkap']} - Hadir ($jam_sekarang)",
            'siswa' => $siswa,
            'jam_masuk' => $jam_sekarang,
            'status' => $status
        ]);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status, keterangan) VALUES (?, ?, ?, ?, 'Scan QR')");
    $stmt->bind_param("iisis", $siswa_id, $rombel_id, $tanggal, $status);
    if (!$stmt->execute()) {
        $stmt->close();
        $stmt = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status, keterangan) VALUES (?, ?, ?, 'hadir', 'Scan QR')");
        $stmt->bind_param("iis", $siswa_id, $rombel_id, $tanggal);
        $stmt->execute();
        $status = 'hadir';
    }
    $stmt->close();

    $statusText = $status === 'terlambat' ? ' - Terlambat' : '';

    echo json_encode([
        'success' => true,
        'type' => 'checkin',
        'message' => " {$siswa['nama_lengkap']} - Hadir ($jam_sekarang)$statusText",
        'siswa' => $siswa,
        'jam_masuk' => $jam_sekarang,
        'status' => $status
    ]);
}

function getTodayAbsensi() {
    global $conn;

    $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
    $kelas = $_GET['kelas'] ?? '';

    $allowed = absensi_allowed_rombel_ids($conn);
    if (is_array($allowed) && count($allowed) === 0) {
        echo json_encode([
            'success' => true,
            'tanggal' => $tanggal,
            'absensi' => [],
            'stats' => ['total' => 0, 'hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'alpha' => 0],
            'scope' => 'guru_non_wali',
        ]);
        return;
    }

    $scope = absensi_scope_clause($allowed, 's');

    $sql = "SELECT a.id, a.siswa_id, a.rombel_id, a.tanggal, a.status, a.keterangan, a.created_at,
            s.nama_lengkap, s.nisn, s.foto, r.nama_kelas
            FROM absensi_siswa a
            JOIN siswa s ON a.siswa_id = s.id
            LEFT JOIN rombel r ON s.rombel_id = r.id
            WHERE a.tanggal = ?" . $scope['sql'];
    $params = array_merge([$tanggal], $scope['params']);
    $types = 's' . $scope['types'];

    if ($kelas) {
        $sql .= " AND r.nama_kelas = ?";
        $params[] = $kelas;
        $types .= 's';
    }
    $sql .= " ORDER BY a.created_at ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $absensi = [];
    while ($row = $result->fetch_assoc()) {
        $row['jam_masuk'] = date('H:i:s', strtotime($row['created_at'] ?? 'now'));
        $absensi[] = $row;
    }

    $statsSql = "SELECT
        COUNT(*) as total,
        SUM(a.status='hadir') as hadir,
        SUM(a.status='terlambat') as terlambat,
        SUM(a.status='sakit') as sakit,
        SUM(a.status='izin') as izin,
        SUM(a.status='alpha') as alpha
        FROM absensi_siswa a
        JOIN siswa s ON a.siswa_id = s.id
        WHERE a.tanggal = ?" . $scope['sql'];
    $statsParams = array_merge([$tanggal], $scope['params']);
    $statsTypes = 's' . $scope['types'];
    if ($kelas) {
        $statsSql .= " AND s.rombel_id IN (SELECT id FROM rombel WHERE nama_kelas=?)";
        $statsParams[] = $kelas;
        $statsTypes .= 's';
    }

    $stmt = $conn->prepare($statsSql);
    $stmt->bind_param($statsTypes, ...$statsParams);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    echo json_encode([
        'success' => true,
        'tanggal' => $tanggal,
        'absensi' => $absensi,
        'stats' => $stats,
        'scope' => absensi_is_admin() ? 'all' : 'wali_kelas',
    ]);
}

function getHistory() {
    global $conn;

    $sisn = $_GET['nisn'] ?? '';
    $bulan = $_GET['bulan'] ?? date('Y-m');

    if (!$sisn) {
        echo json_encode(['success' => false, 'message' => 'NISN harus diisi']);
        return;
    }

    $stmt = $conn->prepare("SELECT id, rombel_id FROM siswa WHERE nisn = ? LIMIT 1");
    $stmt->bind_param("s", $sisn);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$siswa) {
        echo json_encode(['success' => false, 'message' => 'Siswa tidak ditemukan']);
        return;
    }

    if (!absensi_can_read_siswa($conn, $siswa['rombel_id'] ?? 0)) {
        echo json_encode(['success' => false, 'message' => 'Akses ditolak - hanya wali kelas atau admin']);
        http_response_code(403);
        return;
    }

    $stmt = $conn->prepare("SELECT * FROM absensi_siswa WHERE siswa_id = ? AND tanggal LIKE ? ORDER BY tanggal DESC");
    $siswa_id = $siswa['id'];
    $like_bulan = $bulan . '%';
    $stmt->bind_param("is", $siswa_id, $like_bulan);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $history = [];
    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }

    echo json_encode([
        'success' => true,
        'nisn' => $sisn,
        'bulan' => $bulan,
        'history' => $history,
        'scope' => absensi_is_admin() ? 'all' : 'wali_kelas',
    ]);
}

function getStats() {
    global $conn;

    $bulan = $_GET['bulan'] ?? date('Y-m');
    $allowed = absensi_allowed_rombel_ids($conn);

    if (is_array($allowed) && count($allowed) === 0) {
        echo json_encode([
            'success' => true,
            'bulan' => $bulan,
            'stats' => [],
            'total_siswa' => 0,
            'scope' => 'guru_non_wali',
        ]);
        return;
    }

    $scope = absensi_scope_clause($allowed, 's');

    $sql = "SELECT
        a.status,
        COUNT(*) as jumlah
        FROM absensi_siswa a
        JOIN siswa s ON a.siswa_id = s.id
        WHERE a.tanggal LIKE ?" . $scope['sql'] . " GROUP BY a.status";
    $params = array_merge([$bulan . '%'], $scope['params']);
    $types = 's' . $scope['types'];

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $stats = [];
    while ($row = $result->fetch_assoc()) {
        $stats[$row['status']] = $row['jumlah'];
    }

    $totalSql = "SELECT COUNT(*) as total FROM siswa WHERE status='aktif'";
    $totalParams = [];
    $totalTypes = '';
    if (is_array($allowed)) {
        if (!empty($allowed)) {
            $placeholders = implode(',', array_fill(0, count($allowed), '?'));
            $totalSql .= " AND rombel_id IN ($placeholders)";
            foreach ($allowed as $rid) {
                $totalParams[] = $rid;
                $totalTypes .= 'i';
            }
        } else {
            $totalSql .= " AND 1=0";
        }
    }
    if ($totalParams) {
        $st = $conn->prepare($totalSql);
        $st->bind_param($totalTypes, ...$totalParams);
        $st->execute();
        $total_siswa = intval($st->get_result()->fetch_assoc()['total'] ?? 0);
        $st->close();
    } else {
        $total_siswa = intval($conn->query("SELECT COUNT(*) as total FROM siswa WHERE status='aktif'")->fetch_assoc()['total'] ?? 0);
    }

    echo json_encode([
        'success' => true,
        'bulan' => $bulan,
        'stats' => $stats,
        'total_siswa' => $total_siswa,
        'scope' => absensi_is_admin() ? 'all' : 'wali_kelas',
    ]);
}

/** CSV export absensi hari ini (scope wali kelas). */
function exportAbsensi() {
    global $conn;

    $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $tanggal = date('Y-m-d');
    }

    $allowed = absensi_allowed_rombel_ids($conn);
    if (is_array($allowed) && count($allowed) === 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
        return;
    }

    $scope = absensi_scope_clause($allowed, 's');
    $sql = "SELECT s.nisn, s.nis, s.nama_lengkap, r.nama_kelas, a.status, a.keterangan, a.created_at
            FROM absensi_siswa a
            JOIN siswa s ON a.siswa_id = s.id
            LEFT JOIN rombel r ON s.rombel_id = r.id
            WHERE a.tanggal = ?" . $scope['sql'] . " ORDER BY r.nama_kelas, s.nama_lengkap";
    $params = array_merge([$tanggal], $scope['params']);
    $types = 's' . $scope['types'];
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    $fname = 'absensi_' . preg_replace('/[^0-9-]/', '', $tanggal) . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['NISN', 'NIS', 'Nama', 'Kelas', 'Status', 'Keterangan', 'Waktu']);
    while ($row = $res->fetch_assoc()) {
        fputcsv($out, [
            $row['nisn'] ?? '',
            $row['nis'] ?? '',
            $row['nama_lengkap'] ?? '',
            $row['nama_kelas'] ?? '',
            $row['status'] ?? '',
            $row['keterangan'] ?? '',
            $row['created_at'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}
?>
