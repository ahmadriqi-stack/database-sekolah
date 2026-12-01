<?php
/**
 * Notifikasi Telegram — non-blocking (fire-and-forget).
 * Dipanggil setelah aksi penting (login, simpan/hapus data, dll).
 * Tidak mempengaruhi flow utama jika Telegram gagal.
 */

function wa_notify($action, $details = '') {
    if (!defined('TG_NOTIFY_ENABLED') || !TG_NOTIFY_ENABLED) return false;
    if (!defined('TG_BOT_TOKEN') || TG_BOT_TOKEN === '') return false;

    $tgActions = $GLOBALS['WA_NOTIFY_ACTIONS'] ?? [];
    if (!empty($tgActions) && !in_array($action, $tgActions, true)) return false;

    $to = defined('TG_CHAT_ID') ? TG_CHAT_ID : '';
    if ($to === '') return false;

    $user = $_SESSION['user_username'] ?? ($_SESSION['nama_lengkap'] ?? 'system');
    $role = $_SESSION['user_role'] ?? '';
    $ip = function_exists('get_client_ip') ? get_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '-');
    $url = $_SERVER['REQUEST_URI'] ?? '-';
    $time = date('Y-m-d H:i:s');

    $pesan = "🔔 *e-Rapor Notifikasi*\n"
        . "Waktu: $time\n"
        . "User: $user ($role)\n"
        . "Aksi: $action\n"
        . "Detail: $details\n"
        . "URL: $url\n"
        . "IP: $ip";

    $targets = array_filter(array_map('trim', explode(',', $to)));
    $ok = false;
    foreach ($targets as $target) {
        $payload = [
            'chat_id' => $target,
            'text' => $pesan,
            'parse_mode' => 'Markdown',
        ];
        $ch = curl_init('https://api.telegram.org/bot' . TG_BOT_TOKEN . '/sendMessage');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($code >= 200 && $code < 300) $ok = true;
        else error_log("wa_notify gagal ($action): HTTP $code - " . substr((string)$res, 0, 200));
    }
    return $ok;
}