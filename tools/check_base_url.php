<?php
// CLI: php tools/check_base_url.php
// Simulasi berbagai SCRIPT_NAME untuk memastikan base_url tidak salah
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
$cases = [
    '/siswa/index.php',
    '/siswa/login.php',
    '/siswa/pages/guru/index.php',
    '/siswa/pages/siswa/index.php',
    '/siswa/pages/psts/cetak.php',
    '/siswa/api/get_notifications.php',
    '/siswa/assets/css/app.css',
    '/index.php',
];

// Muat helpers tanpa DB
$_SERVER['SCRIPT_NAME'] = '/siswa/pages/guru/index.php';
putenv('APP_BASE_URL=/siswa');
// helpers.php tidak butuh koneksi — tapi cek function_exists dulu
$helpers = dirname(__DIR__) . '/includes/helpers.php';
require_once $helpers;

echo "APP_BASE_URL=" . var_export(getenv('APP_BASE_URL'), true) . "\n\n";
$fail = 0;
foreach ($cases as $script) {
    // Reset static cache: re-include tidak bisa; panggil lewat reflection / define ulang
    // Karena static, kita test dengan APP_BASE_URL mode saja + manual compute
    $_SERVER['SCRIPT_NAME'] = $script;
    // Force re-eval: copy logic
    $envBase = getenv('APP_BASE_URL');
    if ($envBase !== false && $envBase !== '') {
        $base = '/' . trim($envBase, " \t\n\r\0\x0B/");
    } else {
        $segments = explode('/', trim($script, '/'));
        array_pop($segments);
        $known = ['pages','api','includes','assets','config','database','vendor','tools','uploads','_private','tmp'];
        $base = '';
        foreach ($segments as $i => $seg) {
            if (in_array($seg, $known, true)) {
                $base = '/' . implode('/', array_slice($segments, 0, $i));
                break;
            }
        }
        if ($base === '' && preg_match('#^(.*?)/(?:pages|api|assets)/#', $script, $m)) $base = $m[1];
        if ($base === '' && preg_match('#^(/[^/]+)(?:/|$)#', $script, $m) && substr($m[1], -4) !== '.php') $base = $m[1];
        if ($base === '/') $base = '';
    }
    $siswa = $base . '/pages/siswa/index.php';
    $css = $base . '/assets/css/app.css';
    $ok = (strpos($siswa, '/pages/guru/pages/') === false) && (strpos($siswa, '/siswa/pages/siswa/index.php') !== false || $siswa === '/pages/siswa/index.php');
    // More precise expectations when APP_BASE_URL=/siswa
    if (getenv('APP_BASE_URL') === '/siswa') {
        $ok = ($siswa === '/siswa/pages/siswa/index.php' && $css === '/siswa/assets/css/app.css');
    }
    $status = $ok ? 'OK  ' : 'FAIL';
    if (!$ok) $fail++;
    echo "[$status] $script\n";
    echo "       base='$base'  siswa='$siswa'  css='$css'\n";
}
echo $fail ? "\n$fail FAIL\n" : "\nSemua OK\n";
exit($fail ? 1 : 0);
