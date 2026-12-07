<?php
// Fungsi Utility

require_once __DIR__ . '/../config/wa.php';
require_once __DIR__ . '/wa_notify.php';

/**
 * Format tanggal ke format Indonesia
 */
function format_tanggal($tanggal, $format = 'd M Y') {
    if (empty($tanggal)) return '-';
    return date($format, strtotime($tanggal));
}

/**
 * Format mata uang Rupiah
 */
function format_rupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

/**
 * Escape output HTML
 */
function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitasi HTML (modul ajar / konten AI) via HTMLPurifier.
 * Blokir script/iframe/event handler; pertahankan format dokumen.
 */
function sanitize_html($html) {
    if ($html === null || $html === '') {
        return '';
    }
    if (!class_exists('HTMLPurifier')) {
        $auto = dirname(__DIR__) . '/vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';
        if (!file_exists($auto)) {
            return htmlspecialchars((string)$html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        require_once $auto;
    }
    static $purifier = null;
    if ($purifier === null) {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.Nofollow', true);
        $config->set('HTML.ForbiddenElements', [
            'script', 'style', 'iframe', 'object', 'embed', 'form',
            'input', 'button', 'select', 'textarea', 'link', 'meta',
            'base', 'svg', 'math', 'applet', 'frame', 'frameset',
            'audio', 'video', 'source', 'track', 'portal',
        ]);
        $config->set('CSS.AllowedProperties', [
            'background-color', 'background-image', 'background', 'border',
            'border-color', 'border-style', 'border-width', 'border-collapse',
            'border-radius', 'color', 'font-family', 'font-size',
            'font-weight', 'font-style', 'text-align', 'text-decoration',
            'line-height', 'list-style-type', 'margin', 'margin-left',
            'margin-right', 'margin-top', 'margin-bottom', 'padding',
            'padding-left', 'padding-right', 'padding-top', 'padding-bottom',
            'width', 'height', 'max-width', 'min-height', 'vertical-align',
            'white-space', 'page-break-inside', 'display',
        ]);
        $config->set('Attr.AllowedFrameTargets', []);
        $purifier = new HTMLPurifier($config);
    }
    return $purifier->purify((string)$html);
}

/**
 * IP klien asli di balik Cloudflare tunnel / proxy lokal.
 * Header CF-Connecting-IP HANYA dipercaya bila request datang dari loopback
 * (cloudflared lokal); dari klien publik header bisa dipalsukan — diabaikan.
 */
function get_client_ip() {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($remote === '127.0.0.1' || $remote === '::1' || $remote === '::ffff:127.0.0.1') {
        $cf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }
    }
    return $remote !== '' ? $remote : 'unknown';
}

/**
 * Ambil guru_id dari users.referensi_id (login guru)
 */
function get_current_guru_id() {
    global $conn;
    if (!isset($_SESSION['user_id'])) {
        return 0;
    }
    if (!isset($_SESSION['_guru_id']) && isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
        if ($stmt) {
            $user_id = intval($_SESSION['user_id']);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $_SESSION['_guru_id'] = intval($row['referensi_id'] ?? 0);
        }
    }
    return intval($_SESSION['_guru_id'] ?? 0);
}

/**
 * Cek apakah user login adalah wali kelas rombel tertentu (atau admin)
 */
function is_wali_kelas($conn, $rombel_id) {
    if (get_user_role() === 'admin') {
        return true;
    }
    $rombel_id = intval($rombel_id);
    if ($rombel_id <= 0) {
        return false;
    }
    if (!isset($_SESSION['_guru_id'])) {
        $stmt = $conn->prepare("SELECT referensi_id FROM users WHERE id=? AND role='guru'");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $_SESSION['_guru_id'] = intval($row['referensi_id'] ?? 0);
    }
    $guruId = intval($_SESSION['_guru_id']);
    if ($guruId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT wali_kelas_id FROM rombel WHERE id=?");
    $stmt->bind_param("i", $rombel_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && intval($row['wali_kelas_id']) === $guruId;
}

/**
 * Generate CSRF token
 */
function generate_csrf() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verify_csrf($token) {
    if (!is_string($token)) {
        return false;
    }
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Output CSRF hidden input field
 */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf()) . '">';
}

/**
 * Get CSRF token string value
 */
function csrf_token() {
    return generate_csrf();
}

/**
 * Check CSRF token from POST request
 */
function check_csrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf($token)) {
            set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
            redirect($_SERVER['HTTP_REFERER'] ?? base_url('/index.php'));
        }
    }
}

// ═══════════════════════════════════════════════════════════
// SQL Injection Protection Helpers
// ═══════════════════════════════════════════════════════════

/**
 * Sanitize string input: trim + mb_substr + strip dangerous chars
 * @param string $input Raw input
 * @param int $maxLen Maximum length (0 = no limit)
 * @return string Sanitized string
 */
function sanitize_string($input, $maxLen = 0) {
    $val = trim($input ?? '');
    $val = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $val); // strip control chars
    if ($maxLen > 0) {
        $val = mb_substr($val, 0, $maxLen);
    }
    return $val;
}

/**
 * Sanitize integer input
 * @param mixed $input Raw input
 * @param int $default Default value if invalid
 * @return int Sanitized integer
 */
function sanitize_int($input, $default = 0) {
    return intval($input ?? $default);
}

/**
 * Sanitize float input
 * @param mixed $input Raw input
 * @param float $default Default value if invalid
 * @return float Sanitized float
 */
function sanitize_float($input, $default = 0.0) {
    return floatval($input ?? $default);
}

/**
 * Sanitize email input
 * @param string $input Raw input
 * @return string|false Sanitized email or false if invalid
 */
function sanitize_email($input) {
    $val = strtolower(trim($input ?? ''));
    if (empty($val)) return false;
    return filter_var($val, FILTER_VALIDATE_EMAIL) ?: false;
}

/**
 * Sanitize phone number: only digits, +, -, spaces
 * @param string $input Raw input
 * @param int $maxLen Maximum length
 * @return string Sanitized phone number
 */
function sanitize_phone($input, $maxLen = 20) {
    $val = preg_replace('/[^0-9+\-\s]/', '', trim($input ?? ''));
    return mb_substr($val, 0, $maxLen);
}

/**
 * Sanitize NIS/NISN: alphanumeric only
 * @param string $input Raw input
 * @param int $maxLen Maximum length
 * @return string Sanitized NIS
 */
function sanitize_nis($input, $maxLen = 30) {
    $val = preg_replace('/[^0-9a-zA-Z]/', '', trim($input ?? ''));
    return mb_substr($val, 0, $maxLen);
}

/**
 * Sanitize date input (YYYY-MM-DD format)
 * @param string $input Raw input
 * @return string|false Sanitized date or false if invalid
 */
function sanitize_date($input) {
    $val = trim($input ?? '');
    if (empty($val)) return false;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) return false;
    $parts = explode('-', $val);
    if (!checkdate(intval($parts[1]), intval($parts[2]), intval($parts[0]))) return false;
    return $val;
}

/**
 * Sanitize time input (HH:MM format)
 * @param string $input Raw input
 * @return string|false Sanitized time or false if invalid
 */
function sanitize_time($input) {
    $val = trim($input ?? '');
    if (empty($val)) return false;
    if (!preg_match('/^\d{2}:\d{2}$/', $val)) return false;
    $parts = explode(':', $val);
    if (intval($parts[0]) > 23 || intval($parts[1]) > 59) return false;
    return $val;
}

/**
 * Whitelist validation: ensure value is in allowed list
 * @param mixed $input Raw input
 * @param array $allowed List of allowed values
 * @param mixed $default Default value if invalid
 * @return mixed Sanitized value
 */
function sanitize_whitelist($input, $allowed, $default = null) {
    $val = $input ?? $default;
    return in_array($val, $allowed, true) ? $val : $default;
}

/**
 * Build a safe prepared statement from dynamic conditions
 * Usage: $result = prepared_query($conn, "SELECT * FROM table WHERE col=?", [$value], "s");
 * @param mysqli $conn Database connection
 * @param string $sql SQL with ? placeholders
 * @param array $params Parameter values
 * @param string $types Type string (i=integer, d=double, s=string, b=blob)
 * @return mysqli_result|bool Query result
 */
function prepared_query($conn, $sql, $params = [], $types = '') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error . " | SQL: " . $sql);
        return false;
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}

/**
 * Fetch satu baris via prepared statement.
 * @return array|null
 */
function fetch_one($conn, $sql, $params = [], $types = '') {
    $res = prepared_query($conn, $sql, $params, $types);
    if (!$res) return null;
    $row = $res->fetch_assoc();
    return $row ?: null;
}

/**
 * Fetch semua baris via prepared statement.
 * @return array
 */
function fetch_all($conn, $sql, $params = [], $types = '') {
    $res = prepared_query($conn, $sql, $params, $types);
    if (!$res) return [];
    return $res->fetch_all(MYSQLI_ASSOC);
}

/**
 * Deteksi request API (bukan halaman HTML).
 * Dipakai auth.php untuk balas JSON 401/403 alih-alih redirect login.
 */
function is_api_request() {
    $uri = $_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#/api(/|$)#i', $uri)) {
        return true;
    }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (stripos($accept, 'application/json') !== false) {
        return true;
    }
    return false;
}

/**
 * Hitung predikat dari nilai akhir
 */
function hitung_predikat($nilai) {
    if ($nilai >= 90) return 'A';
    if ($nilai >= 80) return 'B';
    if ($nilai >= 70) return 'C';
    if ($nilai >= 60) return 'D';
    return 'E';
}

/**
 * Get warna badge untuk predikat
 */
function warna_predikat($predikat) {
    return match($predikat) {
        'A' => 'success',
        'B' => 'primary',
        'C' => 'warning',
        'D' => 'danger',
        default => 'dark',
    };
}

/**
 * Flash message
 */
function set_flash($type, $message) {
    $allowed = ['success', 'danger', 'warning', 'info'];
    $_SESSION['flash'] = ['type' => in_array($type, $allowed) ? $type : 'info', 'message' => $message];
}

function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Redirect with URL validation (prevent open redirect)
 */
function redirect($url) {
    // Only allow internal URLs (relative paths or same host)
    $url = str_replace(["\r", "\n"], '', (string)$url);
    $parsed = parse_url($url);
    if (isset($parsed['host'])) {
        $currentHost = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        if ($parsed['host'] !== $currentHost) {
            $url = base_url('/index.php');
        }
    }
    header("Location: $url");
    exit;
}

/**
 * Cek apakah user sudah login
 */
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

/**
 * Get user role
 */
function get_user_role() {
    return $_SESSION['user_role'] ?? '';
}

/**
 * Generate base URL for the application
 * Contoh SCRIPT_NAME:
 *   /siswa/index.php            → /siswa
 *   /siswa/login.php            → /siswa
 *   /siswa/pages/guru/index.php → /siswa   (bukan /siswa/guru atau /siswa/pages/guru)
 *   /index.php (docroot)        → ''
 * Override: set env APP_BASE_URL (contoh: /siswa)
 */
function base_url($path = '') {
    static $base = null;
    if ($base === null) {
        $base = '';
        $envBase = getenv('APP_BASE_URL');
        if ($envBase !== false && $envBase !== '') {
            // Buang whitespace/CRLF yang mungkin bocor dari .env Windows
            $envBase = trim($envBase, " \t\n\r\0\x0B/");
            if ($envBase !== '') {
                $base = '/' . $envBase;
            }
        } else {
            $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/siswa/index.php');

            // 1) Prefix sebelum folder internal (pages/api/assets/...)
            $segments = explode('/', trim($scriptName, '/'));
            if (!empty($segments)) array_pop($segments); // buang nama file
            $known = ['pages', 'api', 'includes', 'assets', 'config', 'database', 'vendor', 'tools', 'uploads', '_private', 'tmp'];
            foreach ($segments as $i => $seg) {
                if (in_array($seg, $known, true)) {
                    $base = '/' . implode('/', array_slice($segments, 0, $i));
                    break;
                }
            }

            // 2) Fallback regex: ambil prefix sebelum /pages/ atau /api/
            if ($base === '' && preg_match('#^(.*?)/(?:pages|api|assets)/#', $scriptName, $m)) {
                $base = $m[1];
            }

            // 3) Fallback terakhir: /siswa/... → /siswa
            if ($base === '' && preg_match('#^(/[^/]+)(?:/|$)#', $scriptName, $m) && $m[1] !== '') {
                // Hanya jika segmen pertama bukan nama file PHP di docroot
                if (substr($m[1], -4) !== '.php') {
                    $base = $m[1];
                }
            }
        }
        if ($base === '/' ) $base = '';
        if ($base !== '' && substr($base, -1) === '/') $base = rtrim($base, '/');
    }
    $clean_path = '/' . ltrim((string)$path, '/');
    return $base . $clean_path;
}

/**
 * Audit Log
 */
function audit_log($conn, $action, $details = '') {
    if (!isset($_SESSION['user_id'])) return;
    $user_id = $_SESSION['user_id'];
    $ip = get_client_ip();
    try {
        $stmt = $conn->prepare("INSERT INTO audit_log (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("isss", $user_id, $action, $details, $ip);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log("audit_log error: " . $e->getMessage());
    }
}

/**
 * Validate file upload
 */
function validate_upload($file, $allowed_ext, $max_size = 2048000) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) return ['valid' => false, 'error' => 'No file uploaded'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext)) return ['valid' => false, 'error' => 'Ekstensi file tidak diizinkan'];
    if ($file['size'] > $max_size) return ['valid' => false, 'error' => 'File terlalu besar (maks ' . ($max_size/1024/1024) . 'MB)'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $mime_map = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'xls' => ['application/vnd.ms-excel', 'application/excel'],
        'csv' => ['text/csv', 'application/csv'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'sql' => ['text/plain', 'application/sql'],
    ];
    $allowed_mime = [];
    foreach ($allowed_ext as $extItem) {
        if (isset($mime_map[strtolower($extItem)])) {
            $allowed_mime = array_merge($allowed_mime, $mime_map[strtolower($extItem)]);
        }
    }
    if (empty($allowed_mime)) {
        $allowed_mime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    }
    if (!in_array($mime, $allowed_mime)) return ['valid' => false, 'error' => 'Tipe file tidak valid'];
    return ['valid' => true, 'ext' => $ext, 'mime' => $mime];
}

/**
 * Generate safe filename
 */
function generate_filename($ext) {
    $ext = pathinfo($ext, PATHINFO_EXTENSION);
    $ext = preg_replace('/[^a-zA-Z0-9]/', '', $ext);
    return bin2hex(random_bytes(16)) . '.' . ($ext ?: 'bin');
}

/**
 * Get SSL options for cURL — auto-detects CA certificate bundle
 * for Windows/XAMPP/Linux/Mac environments
 */
function get_curl_ssl_options() {
    static $caPath = null;
    if ($caPath === null) {
        $caPath = false;
        $candidates = [
            // XAMPP on Windows
            dirname(__DIR__) . '/vendor/cacert.pem',
            dirname(__DIR__) . '/cacert.pem',
            'C:/xampp/php/extras/ssl/cacert.pem',
            'C:/xampp/curl/curl-ca-bundle.crt',
            'C:/Program Files/Common Files/SSL/cacert.pem',
            // Linux/Mac common paths
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
            '/usr/local/share/certs/ca-root-nss.crt',
            '/usr/local/etc/openssl/cert.pem',
            // Composer cafile
            dirname(__DIR__) . '/vendor/autoload.php',  // skip
        ];
        foreach ($candidates as $path) {
            if ($path === dirname(__DIR__) . '/vendor/autoload.php') continue;
            if (is_file($path)) {
                $caPath = $path;
                break;
            }
        }
        // If no CA bundle found, try PHP's built-in openssl.cafile
        if ($caPath === false) {
            $iniCafile = ini_get('openssl.cafile');
            if ($iniCafile && is_file($iniCafile)) {
                $caPath = $iniCafile;
            }
        }
    }
    $opts = [
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($caPath !== false) {
        $opts[CURLOPT_CAINFO] = $caPath;
    }
    return $opts;
}

// ─── Encryption helpers for sensitive settings (API keys) ──────
define('ENCRYPT_MARKER', 'enc:');
define('ENCRYPT_METHOD', 'aes-256-cbc');

function _getAppKey() {
    static $key = null;
    if ($key === null) {
        if (defined('APP_KEY')) {
            $key = APP_KEY;
        } else {
            require_once dirname(__DIR__) . '/config/app_key.php';
            $key = APP_KEY;
        }
    }
    return hex2bin($key);
}

function encrypt_setting($plaintext) {
    $key = _getAppKey();
    $iv = random_bytes(openssl_cipher_iv_length(ENCRYPT_METHOD));
    $encrypted = openssl_encrypt($plaintext, ENCRYPT_METHOD, $key, OPENSSL_RAW_DATA, $iv);
    if ($encrypted === false) {
        // Fail closed — jangan pernah menyimpan plaintext senyap
        error_log('encrypt_setting gagal — nilai TIDAK disimpan');
        return false;
    }
    return ENCRYPT_MARKER . base64_encode($iv . '::' . $encrypted);
}

function decrypt_setting($ciphertext) {
    if (strpos($ciphertext, ENCRYPT_MARKER) !== 0) {
        return $ciphertext; // not encrypted, return as-is (backward compatible)
    }
    $data = base64_decode(substr($ciphertext, strlen(ENCRYPT_MARKER)));
    if ($data === false) return $ciphertext;
    $parts = explode('::', $data, 2);
    if (count($parts) !== 2) return $ciphertext;
    $key = _getAppKey();
    $decrypted = openssl_decrypt($parts[1], ENCRYPT_METHOD, $key, OPENSSL_RAW_DATA, $parts[0]);
    return $decrypted !== false ? $decrypted : $ciphertext;
}

function is_encrypted($value) {
    return strpos($value, ENCRYPT_MARKER) === 0;
}

/**
 * Get a setting value from the settings table (auto-decrypts)
 */
function getSetting($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    if ($result && $result->num_rows > 0) {
        $val = trim($result->fetch_assoc()['setting_value'] ?? $default);
        return decrypt_setting($val);
    }
    return $default;
}

/**
 * Get raw (encrypted) setting value — for backup/export
 */
function getSettingRaw($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    if ($result && $result->num_rows > 0) {
        return trim($result->fetch_assoc()['setting_value'] ?? $default);
    }
    return $default;
}

/**
 * Save a setting value (insert or update) — auto-encrypts API keys
 */
function saveSetting($conn, $key, $value) {
    // Auto-encrypt sensitive keys (fail closed: jangan simpan plaintext)
    $sensitiveKeys = ['gemini_api_key', 'groq_api_key', 'openai_api_key', 'together_api_key', 'deepgram_api_key'];
    if (in_array($key, $sensitiveKeys) && !is_encrypted($value) && !empty($value)) {
        $encrypted = encrypt_setting($value);
        if ($encrypted === false) {
            error_log("saveSetting gagal encrypt — $key TIDAK disimpan");
            return false;
        }
        $value = $encrypted;
    }
    $check = $conn->prepare("SELECT id FROM settings WHERE setting_key = ?");
    $check->bind_param("s", $key);
    $check->execute();
    $result = $check->get_result();
    $check->close();
    if ($result->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->bind_param("ss", $value, $key);
    } else {
        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->bind_param("ss", $key, $value);
    }
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Format teks ekskul → JSON rapor {wajib:[], pilihan:[]} — dipakai input nilai + simpan_nilai API.
 *  Format:
 *    WAJIB: Pramuka (A) - ket | BPIS (A) - ket
 *    PILIHAN: Futsal (B) - ket
 *  atau baris:
 *    - Pramuka (A) - ket   (default wajib)
 *    * Futsal (B) - ket    (pilihan)
 *  JSON rapor yang sudah tersimpan juga diterima (passthrough).
 */
function ekskul_text_to_json(string $text): ?array {
    $text = trim($text);
    if ($text === '') return null;
    $decoded = json_decode($text, true);
    if (is_array($decoded) && (isset($decoded['wajib']) || isset($decoded['pilihan']))) {
        return $decoded;
    }

    $out = ['wajib' => [], 'pilihan' => []];
    $parse_line = function (string $line, string $tipe) use (&$out) {
        $line = trim($line);
        if ($line === '') return;
        $line = preg_replace('/^[-*•]\s*/u', '', $line);
        if ($line === '' || strcasecmp($line, '#N/A') === 0 || $line === '-') return;

        $nama = $line;
        $pred = '';
        $ket = '';
        if (preg_match('/^(.+?)\s*\(([A-Ea-e])\)\s*(?:[-–—|:]\s*(.*))?$/u', $line, $m)) {
            $nama = trim($m[1]);
            $pred = strtoupper($m[2]);
            $ket = trim($m[3] ?? '');
        } elseif (preg_match('/^(.+?)\s*\|\s*(.*)$/u', $line, $m)) {
            $nama = trim($m[1]);
            if (preg_match('/\(([A-Ea-e])\)\s*$/u', $nama, $pm)) {
                $pred = strtoupper($pm[1]);
                $nama = trim(preg_replace('/\s*\(([A-Ea-e])\)\s*$/u', '', $nama));
            }
            $ket = trim($m[2]);
        }
        $nama = trim($nama, " \t-–—|");
        if ($nama === '' || strcasecmp($nama, '#N/A') === 0) return;
        $out[$tipe][] = [
            'nama' => $nama,
            'predikat' => $pred !== '' ? $pred : '-',
            'keterangan' => $ket !== '' ? $ket : '',
        ];
    };

    foreach (preg_split('/\r\n|\r|\n/', $text) as $rawLine) {
        $line = trim($rawLine);
        if ($line === '') continue;
        if (preg_match('/^(WAJIB|Wajib|W)\s*[:：]\s*(.*)$/u', $line, $m)) {
            foreach (preg_split('/\s*\|\s*/', $m[2]) as $part) $parse_line($part, 'wajib');
            continue;
        }
        if (preg_match('/^(PILIHAN|Pilihan|P)\s*[:：]\s*(.*)$/u', $line, $m)) {
            foreach (preg_split('/\s*\|\s*/', $m[2]) as $part) $parse_line($part, 'pilihan');
            continue;
        }
        // Baris "- Nama (P) - ket" atau "* Nama..." — * = pilihan
        $tipe = (isset($line[0]) && $line[0] === '*') ? 'pilihan' : 'wajib';
        $parse_line($line, $tipe);
    }
    if (empty($out['wajib']) && empty($out['pilihan'])) return null;
    return $out;
}

/** JSON rapor ekskul → teks editable (untuk hidden input form) */
function ekskul_json_to_text(?string $json): string {
    if ($json === null || trim($json) === '') return '';
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return $json; // teks biasa lama

    $lines = [];
    foreach (['wajib' => 'WAJIB', 'pilihan' => 'PILIHAN'] as $tipe => $label) {
        $parts = [];
        if (!empty($decoded[$tipe]) && is_array($decoded[$tipe])) {
            foreach ($decoded[$tipe] as $ek) {
                $nama = trim($ek['nama'] ?? '');
                $pred = trim($ek['predikat'] ?? '');
                $ket = trim($ek['keterangan'] ?? '');
                if ($nama === '' || $nama === '-' || strcasecmp($nama, '#N/A') === 0) continue;
                $line = $nama;
                if ($pred !== '' && $pred !== '-') $line .= " ({$pred})";
                if ($ket !== '' && $ket !== '-') $line .= " - {$ket}";
                $parts[] = $line;
            }
        }
        if (!empty($parts)) $lines[] = $label . ': ' . implode(' | ', $parts);
    }
    return implode("\n", $lines);
}

/**
 * Rentang tanggal tahun ajaran untuk agregasi absensi.
 * Ganjil: Jul–Des tahun awal; Genap: Jan–Jun tahun berikutnya.
 * Return [start, end] (Y-m-d) atau null.
 */
function absensi_ta_range($conn, $tahun_ajaran_id): ?array
{
    static $cache = [];
    $tid = intval($tahun_ajaran_id);
    if ($tid <= 0) return null;
    if (isset($cache[$tid])) return $cache[$tid];
    $st = $conn->prepare("SELECT nama, semester FROM tahun_ajaran WHERE id=?");
    if (!$st) return null;
    $st->bind_param("i", $tid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) return null;
    $tahun_awal = intval(substr((string)$row['nama'], 0, 4));
    if ($tahun_awal <= 0) return null;
    if (($row['semester'] ?? '') === 'Ganjil') {
        $range = ["$tahun_awal-07-01", "$tahun_awal-12-31"];
    } else {
        $range = [($tahun_awal + 1) . "-01-01", ($tahun_awal + 1) . "-06-30"];
    }
    return $cache[$tid] = $range;
}

/**
 * Samakan total hari sakit/izin/alpha siswa pada satu TA dengan angka target.
 * Hanya baris harian buatan (keterangan='Input Rapor') yang dihapus/disisipkan
 * ulang; data absensi harian asli (input harian / scan QR) tidak disentuh.
 * Return jumlah baris yang ditulis ulang.
 */
function absensi_apply_totals($conn, int $siswa_id, int $rombel_id, $tahun_ajaran_id, int $sakit, int $izin, int $alpha): int
{
    $range = absensi_ta_range($conn, $tahun_ajaran_id);
    if (!$range || $siswa_id <= 0) return 0;
    [$tgl_awal, $tgl_akhir] = $range;
    $sakit = max(0, $sakit);
    $izin = max(0, $izin);
    $alpha = max(0, $alpha);

    $del = $conn->prepare("DELETE FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ? AND keterangan='Input Rapor'");
    if ($del) {
        $del->bind_param("iss", $siswa_id, $tgl_awal, $tgl_akhir);
        $del->execute();
        $del->close();
    }

    $real = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
    $dates = [];
    $sel = $conn->prepare("SELECT tanggal, status FROM absensi_siswa WHERE siswa_id=? AND tanggal BETWEEN ? AND ?");
    if (!$sel) return 0;
    $sel->bind_param("iss", $siswa_id, $tgl_awal, $tgl_akhir);
    $sel->execute();
    $sr = $sel->get_result();
    while ($x = $sr->fetch_assoc()) {
        $dates[$x['tanggal']] = true;
        if (isset($real[$x['status']])) $real[$x['status']]++;
    }
    $sel->close();

    $ins = $conn->prepare("INSERT INTO absensi_siswa (siswa_id, rombel_id, tanggal, status, keterangan) VALUES (?, ?, ?, ?, 'Input Rapor')");
    if (!$ins) return 0;
    $written = 0;
    foreach (['sakit' => $sakit, 'izin' => $izin, 'alpha' => $alpha] as $status => $target) {
        $need = $target - ($real[$status] ?? 0);
        if ($need <= 0) continue;
        $d = new DateTime($tgl_awal);
        $end = new DateTime($tgl_akhir);
        while ($need > 0 && $d <= $end) {
            $ds = $d->format('Y-m-d');
            if (!isset($dates[$ds])) {
                $rid = $rombel_id;
                $stt = $status;
                $ins->bind_param("iiss", $siswa_id, $rid, $ds, $stt);
                if (!$ins->execute()) break;
                $dates[$ds] = true;
                $need--;
                $written++;
            }
            $d->modify('+1 day');
        }
    }
    $ins->close();
    return $written;
}

/**
 * Rate limiting (session + IP — bukan session saja)
 */
function check_rate_limit($action, $max = 30, $window = 60) {
    $ip = get_client_ip();
    $uid = $_SESSION['user_id'] ?? 'anon';
    $key = 'rate_' . $action . '_' . $uid . '_' . md5($ip);
    $now = time();
    if (!isset($_SESSION[$key])) $_SESSION[$key] = [];
    $_SESSION[$key] = array_filter($_SESSION[$key], fn($t) => $now - $t < $window);
    if (count($_SESSION[$key]) >= $max) return false;
    $_SESSION[$key][] = $now;
    return true;
}

// ═══════════════════════════════════════════════════════════
// Capaian Pembelajaran — schema per siswa (auto-migrate)
// ═══════════════════════════════════════════════════════════

/**
 * Cek kolom yang benar-benar ada di tabel capaian_pembelajaran.
 * @return array list nama kolom yang ada
 */
function capaian_existing_columns($conn) {
    static $cols = null;
    if ($cols !== null) return $cols;
    $cols = [];
    try {
        $chk = $conn->query("SHOW COLUMNS FROM `capaian_pembelajaran`");
        if ($chk) {
            while ($row = $chk->fetch_assoc()) {
                $cols[] = $row['Field'] ?? '';
            }
        }
    } catch (Throwable $e) {
        error_log("capaian_existing_columns: " . $e->getMessage());
        $cols = [];
    }
    return $cols;
}

/** Apakah tabel + kolom minimum untuk query per-siswa sudah siap? */
function capaian_per_siswa_ready($conn) {
    $cols = capaian_existing_columns($conn);
    if (!$cols) return false;
    foreach (['siswa_id', 'jabatan_id', 'rombel_id', 'tahun_ajaran_id', 'capaian_text'] as $need) {
        if (!in_array($need, $cols, true)) return false;
    }
    return true;
}

/**
 * Cek apakah tabel capaian_pembelajaran sudah punya kolom siswa_id.
 * Hanya READ-ONLY — tidak menjalankan ALTER/DROP/INSERT di sini.
 * Migrasi otomatis hanya dipanggil dari pages/nilai/migrate_capaian.php (admin + POST).
 */
function capaian_has_siswa_id($conn) {
    return capaian_per_siswa_ready($conn);
}

/**
 * Jalankan migrasi capaian_pembelajaran per siswa (admin only).
 * Dipanggil dari pages/nilai/migrate_capaian.php via POST + CSRF.
 * Return true hanya jika kolom siswa_id benar-benar ada setelah ALTER.
 */
function capaian_run_migration($conn) {
    static $ran = null;
    if ($ran !== null) return $ran;

    $ran = false;
    try {
        $chk = $conn->query("SHOW COLUMNS FROM `capaian_pembelajaran` LIKE 'siswa_id'");
        $colExists = ($chk && $chk->num_rows > 0);

        if (!$colExists) {
            $okAlter = @$conn->query("ALTER TABLE `capaian_pembelajaran` ADD COLUMN `siswa_id` INT NULL AFTER `id`");
            $chk2 = $conn->query("SHOW COLUMNS FROM `capaian_pembelajaran` LIKE 'siswa_id'");
            $colExists = ($chk2 && $chk2->num_rows > 0);
            if (!$colExists) {
                error_log("capaian_run_migration: kolom siswa_id tidak ada dan ALTER gagal (cek privilege erapor_user)");
                return false;
            }
        }

        $indexCols = [];
        $ix = @$conn->query("SHOW INDEX FROM `capaian_pembelajaran`");
        if ($ix) {
            while ($row = $ix->fetch_assoc()) {
                $indexCols[$row['Key_name']][] = $row['Column_name'];
            }
        }

        foreach ($indexCols as $name => $cols) {
            if ($name === 'PRIMARY') continue;
            if (in_array('rombel_id', $cols) && in_array('jabatan_id', $cols)
                && in_array('tahun_ajaran_id', $cols) && !in_array('siswa_id', $cols)) {
                try {
                    @$conn->query("DROP INDEX `$name` ON `capaian_pembelajaran`");
                } catch (Throwable $eDrop) {
                    error_log("drop old capaian index $name: " . $eDrop->getMessage());
                }
            }
        }

        if (empty($indexCols['uk_cp_siswa'])) {
            try {
                @$conn->query("ALTER TABLE `capaian_pembelajaran` ADD UNIQUE KEY `uk_cp_siswa` (`siswa_id`, `jabatan_id`, `rombel_id`, `tahun_ajaran_id`)");
            } catch (Throwable $eUk) {
                error_log("add uk_cp_siswa: " . $eUk->getMessage());
                try {
                    @$conn->query("ALTER TABLE `capaian_pembelajaran` ADD UNIQUE KEY `uk_cp_sw` (`siswa_id`, `jabatan_id`, `rombel_id`, `tahun_ajaran_id`)");
                } catch (Throwable $eUk2) {
                    error_log("add uk_cp_sw: " . $eUk2->getMessage());
                }
            }
        }

        $allCols = capaian_existing_columns($conn);
        if (in_array('status_cp', $allCols, true) && in_array('keterangan_belum', $allCols, true)) {
            try {
                @$conn->query("
                    INSERT IGNORE INTO `capaian_pembelajaran`
                        (`siswa_id`, `rombel_id`, `jabatan_id`, `tahun_ajaran_id`, `capaian_text`, `status_cp`, `keterangan_belum`)
                    SELECT s.id, cp.rombel_id, cp.jabatan_id, cp.tahun_ajaran_id,
                           cp.capaian_text, cp.status_cp, cp.keterangan_belum
                    FROM `capaian_pembelajaran` cp
                    JOIN `siswa` s ON s.rombel_id = cp.rombel_id AND s.status = 'aktif'
                    WHERE cp.siswa_id IS NULL
                ");
            } catch (Throwable $eIns) {
                error_log("duplikasi capaian: " . $eIns->getMessage());
            }
        }

        $ran = capaian_per_siswa_ready($conn);
    } catch (Throwable $e) {
        error_log("capaian_run_migration: " . $e->getMessage());
        $ran = capaian_per_siswa_ready($conn);
    }
    return $ran;
}

// ═══════════════════════════════════════════════════════════
// CSP — nonce + output rewrite (hapus ketergantungan unsafe-inline)
// ═══════════════════════════════════════════════════════════

function csp_nonce() {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = bin2hex(random_bytes(16));
    }
    return $nonce;
}

function csp_nonce_attr() {
    return 'nonce="' . e(csp_nonce()) . '"';
}

function apply_csp_headers() {
    if (headers_sent()) return;
    $nonce = csp_nonce();
    // script-src: nonce + CDN — TANPA unsafe-inline
    // style-src: unsafe-inline masih dipertahankan (banyak <style>/style="")
    $csp = "default-src 'self'; "
        . "script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net https://unpkg.com https://cdnjs.cloudflare.com; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
        . "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; "
        . "img-src 'self' data: https://ui-avatars.com; "
        . "media-src 'self' https://www.soundhelix.com https://cdn.jsdelivr.net; "
        . "connect-src 'self'; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'self'";
    header("Content-Security-Policy: {$csp}");
    // Security headers (fallback bila mod_headers tidak aktif)
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(self)');
    header('X-XSS-Protection: 1; mode=block');
    header('X-Permitted-Cross-Domain-Policies: none');
    header_remove('X-Powered-By');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/**
 * Parse argumen JS sederhana: string, number, true/false/null.
 * @return array|null null jika ada ekspresi kompleks
 */
function csp_parse_js_args($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') return [];
    $args = [];
    $len = strlen($raw);
    $i = 0;
    while ($i < $len) {
        while ($i < $len && ctype_space($raw[$i])) $i++;
        if ($i >= $len) break;
        $ch = $raw[$i];
        if ($ch === ',') { $i++; continue; }
        if ($ch === "'" || $ch === '"') {
            $q = $ch; $i++; $buf = '';
            while ($i < $len) {
                if ($raw[$i] === '\\' && $i + 1 < $len) { $buf .= $raw[$i+1]; $i += 2; continue; }
                if ($raw[$i] === $q) { $i++; break; }
                $buf .= $raw[$i]; $i++;
            }
            $args[] = $buf;
            continue;
        }
        if (substr($raw, $i, 4) === 'null') { $args[] = null; $i += 4; continue; }
        if (substr($raw, $i, 4) === 'true') { $args[] = true; $i += 4; continue; }
        if (substr($raw, $i, 5) === 'false') { $args[] = false; $i += 5; continue; }
        if ($ch === '-' || ctype_digit($ch)) {
            $num = '';
            while ($i < $len && (ctype_digit($raw[$i]) || $raw[$i] === '.' || ($raw[$i] === '-' && $num === ''))) {
                $num .= $raw[$i]; $i++;
            }
            $args[] = $num;
            continue;
        }
        return null; // ekspresi kompleks
    }
    return $args;
}

/**
 * Split argumen top-level; deteksi `this`, null, string, number.
 * @return array|null
 */
function csp_split_args_with_this($argsRaw) {
    $argsRaw = trim((string)$argsRaw);
    if ($argsRaw === '') return [];
    $parts = [];
    $buf = '';
    $len = strlen($argsRaw);
    $i = 0; $depth = 0; $q = null;
    while ($i < $len) {
        $ch = $argsRaw[$i];
        if ($q !== null) {
            $buf .= $ch;
            if ($ch === '\\' && $i + 1 < $len) { $buf .= $argsRaw[$i+1]; $i += 2; continue; }
            if ($ch === $q) $q = null;
            $i++; continue;
        }
        if ($ch === '"' || $ch === "'") { $q = $ch; $buf .= $ch; $i++; continue; }
        if ($ch === '(' || $ch === '[' || $ch === '{') { $depth++; $buf .= $ch; $i++; continue; }
        if ($ch === ')' || $ch === ']' || $ch === '}') { $depth--; $buf .= $ch; $i++; continue; }
        if ($ch === ',' && $depth === 0) { $parts[] = trim($buf); $buf = ''; $i++; continue; }
        $buf .= $ch; $i++;
    }
    if (trim($buf) !== '' || !empty($parts)) $parts[] = trim($buf);
    foreach ($parts as $p) {
        if ($p === '') continue;
        if ($p === 'this' || $p === 'event' || $p === 'null' || $p === 'true' || $p === 'false') continue;
        if (preg_match("/^(['\"]).*\1$/s", $p)) continue;
        if (preg_match('/^-?\d+(\.\d+)?$/', $p)) continue;
        if (preg_match('/^this\.closest\(/', $p)) continue;
        if (preg_match('/^this\.value$/', $p)) continue;
        return null;
    }
    return $parts;
}

function csp_data_fn_attrs($fn, $argsRaw = '', $preventDefault = false) {
    $out = ' data-fn="' . htmlspecialchars($fn, ENT_QUOTES) . '"';
    if ($preventDefault) $out .= ' data-prevent-default="1"';
    $argsRaw = trim((string)$argsRaw);
    if ($argsRaw === '') return $out;

    if (preg_match('/\b(?:this|event)\b/', $argsRaw)) {
        $parts = csp_split_args_with_this($argsRaw);
        if ($parts !== null) {
            $n = 1;
            foreach ($parts as $p) {
                if ($p === 'this') {
                    $out .= ' data-arg-this="' . $n . '"';
                } elseif ($p === 'event') {
                    $out .= ' data-arg-event="' . $n . '"';
                } elseif ($p === 'null') {
                    $out .= ' data-arg-null="' . $n . '"';
                } elseif ($p === 'true') {
                    $out .= ' data-arg-true="' . $n . '"';
                } elseif ($p === 'false') {
                    $out .= ' data-arg-false="' . $n . '"';
                } elseif (preg_match('/^this\.closest\((["\'])(.*?)\1\)$/', $p, $cm)) {
                    $out .= ' data-arg-this-closest="' . $n . ':' . htmlspecialchars($cm[2], ENT_QUOTES) . '"';
                } elseif (preg_match('/^this\.value$/', $p)) {
                    $out .= ' data-arg-this-value="' . $n . '"';
                } else {
                    $out .= ' data-arg' . $n . '="' . htmlspecialchars($p, ENT_QUOTES) . '"';
                }
                $n++;
            }
            return $out;
        }
    }

    $args = csp_parse_js_args($argsRaw);
    if ($args === null) {
        return $out . ' data-args="' . htmlspecialchars($argsRaw, ENT_QUOTES) . '"';
    }
    $n = 1;
    foreach ($args as $a) {
        if ($a === null) $out .= ' data-arg-null="' . $n . '"';
        elseif ($a === true) $out .= ' data-arg-true="' . $n . '"';
        elseif ($a === false) $out .= ' data-arg-false="' . $n . '"';
        else $out .= ' data-arg' . $n . '="' . htmlspecialchars((string)$a, ENT_QUOTES) . '"';
        $n++;
    }
    return $out;
}

/**
 * Rewrite HTML output: nonce pada <script>, konversi event handler → data-*.
 * Hanya di luar <script>/<style>; argumen handler dibatasi [^"]* agar tidak
 * greedy melewati atribut lain (contoh: jadwal dengan banyak onclick).
 */
function csp_rewrite_html($html) {
    if (!is_string($html) || $html === '') return $html;
    if (strpos($html, '<script') === false && strpos($html, 'onclick=') === false
        && strpos($html, 'onchange=') === false && strpos($html, 'onsubmit=') === false
        && strpos($html, 'oninput=') === false && strpos($html, 'onload=') === false) {
        return $html;
    }

    $nonce = csp_nonce();
    $protected = [];

    // Amankan isi <script>/<style> + injeksi nonce pada tag script
    $html = preg_replace_callback(
        '/<(script|style)\b([^>]*)>(.*?)<\/\1>/is',
        function ($m) use (&$protected, $nonce) {
            $tag = strtolower($m[1]);
            $attrs = $m[2];
            $body = $m[3];
            if ($tag === 'script' && !preg_match('/\snonce\s*=/i', $attrs)) {
                $attrs = ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"' . $attrs;
            }
            $key = '@@CSP_P' . count($protected) . '@@';
            $protected[$key] = '<' . $tag . $attrs . '>' . $body . '</' . $tag . '>';
            return $key;
        },
        $html
    );

    // window.print()
    $html = preg_replace('/\son(?:click|mousedown)\s*=\s*"\s*window\.print\(\)\s*"/i', ' data-print="1"', $html);

    // this.form.submit()
    $html = preg_replace('/\son(?:click|change)\s*=\s*"\s*this\.form\.submit\(\)\s*"/i', ' data-submit-form="1"', $html);

    // return confirm('...')
    $html = preg_replace_callback(
        '/\sonsubmit\s*=\s*"return\s+confirm\((["\'])(.*?)\1\)\s*;?\s*"/is',
        function ($m) {
            return ' data-confirm="' . htmlspecialchars($m[2], ENT_QUOTES) . '"';
        },
        $html
    );
    $html = preg_replace_callback(
        '/\son(?:click|change)\s*=\s*"return\s+confirm\((["\'])(.*?)\1\)\s*;?\s*"/is',
        function ($m) {
            return ' data-confirm="' . htmlspecialchars($m[2], ENT_QUOTES) . '"';
        },
        $html
    );

    // onsubmit="return fn(...)" / onsubmit="return fn(event)"
    // [^"]* — jangan greedy melewati atribut lain
    $html = preg_replace_callback(
        '/\sonsubmit\s*=\s*"return\s+([a-zA-Z_$][\w$]*)\s*\(([^"]*)\)\s*;?\s*"/is',
        function ($m) {
            return csp_data_fn_attrs($m[1], $m[2], true);
        },
        $html
    );

    // window.scrollTo(...)
    $html = preg_replace('/\sonclick\s*=\s*"window\.scrollTo\([^"]*\)\s*"/i', ' data-scroll-top="1"', $html);

    // document.getElementById('X').click()
    $html = preg_replace_callback(
        '/\sonclick\s*=\s*"document\.getElementById\((["\'])(.*?)\1\)\.click\(\)\s*"/i',
        function ($m) {
            return ' data-click-target="' . htmlspecialchars($m[2], ENT_QUOTES) . '"';
        },
        $html
    );

    // window.location.href='?x='+this.value
    $html = preg_replace_callback(
        '/\sonchange\s*=\s*(["\'])window\.location\.href\s*=\s*(["\'])(.*?)\2\s*\+\s*this\.value\s*;?\s*\1/i',
        function ($m) {
            $urlPrefix = $m[3];
            if (preg_match('/^\?([a-zA-Z0-9_-]+)=?$/', $urlPrefix, $pm)) {
                return ' data-navigate-param="' . htmlspecialchars($pm[1], ENT_QUOTES) . '"';
            }
            return ' data-navigate-param="' . htmlspecialchars($urlPrefix, ENT_QUOTES) . '"';
        },
        $html
    );

    // oninput="fn(this)"
    $html = preg_replace_callback(
        '/\soninput\s*=\s*"([a-zA-Z_$][\w$]*)\s*\(\s*this\s*\)\s*;?\s*"/i',
        function ($m) {
            return ' data-oninput="1" data-fn="' . htmlspecialchars($m[1], ENT_QUOTES) . '" data-arg-this="1"';
        },
        $html
    );

    // fn(...); return false;
    $html = preg_replace_callback(
        '/\sonclick\s*=\s*"([a-zA-Z_$][\w$]*)\s*\(([^"]*)\)\s*;\s*return\s+false\s*;?\s*"/i',
        function ($m) {
            return csp_data_fn_attrs($m[1], $m[2], true);
        },
        $html
    );

    // onclick="fn(...)" / onclick="fn()" — termasuk this/event
    // [^"]* agar tidak menelan atribut/HTML berikutnya
    $html = preg_replace_callback(
        '/\sonclick\s*=\s*"([a-zA-Z_$][\w$]*)\s*\(([^"]*)\)\s*;?\s*"/is',
        function ($m) {
            return csp_data_fn_attrs($m[1], $m[2], false);
        },
        $html
    );

    // onchange="fn(...)"
    $html = preg_replace_callback(
        '/\sonchange\s*=\s*"([a-zA-Z_$][\w$]*)\s*\(([^"]*)\)\s*;?\s*"/is',
        function ($m) {
            return csp_data_fn_attrs($m[1], $m[2], false);
        },
        $html
    );

    // Inject bootstrap jika ada data-* interaksi
    // Cek juga blok script yang diamankan (footer biasanya sudah load bootstrap)
    if (preg_match('/\sdata-(?:fn|print|submit-form|confirm|scroll-top|click-target|navigate-param|oninput)\s*=/i', $html)) {
        $hasBootstrap = stripos($html, 'csp-bootstrap.js') !== false;
        if (!$hasBootstrap && $protected) {
            foreach ($protected as $block) {
                if (stripos($block, 'csp-bootstrap.js') !== false) {
                    $hasBootstrap = true;
                    break;
                }
            }
        }
        if (!$hasBootstrap) {
            $boot = htmlspecialchars(base_url('/assets/js/csp-bootstrap.js'), ENT_QUOTES);
            $tag = '<script nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '" src="' . $boot . '"></script>';
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('/<\/body>/i', $tag . "\n</body>", $html, 1);
            } else {
                $html .= $tag;
            }
        }
    }

    // Kembalikan blok script/style yang diamankan
    if ($protected) {
        $html = strtr($html, $protected);
    }

    return $html;
}

// Bootstrap CSP — non-CLI, sekali per request
if (PHP_SAPI !== 'cli' && empty($GLOBALS['_csp_booted'])) {
    $GLOBALS['_csp_booted'] = true;
    if (!headers_sent()) {
        apply_csp_headers();
    }
    ob_start(function ($buffer) {
        try {
            return csp_rewrite_html($buffer);
        } catch (Throwable $e) {
            return $buffer;
        }
    });
}
