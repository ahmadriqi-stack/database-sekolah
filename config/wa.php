<?php
/**
 * Konfigurasi Notifikasi Telegram
 * Buat bot via @BotFather → dapat token. Chat ID via @userinfobot.
 */

// Token bot Telegram (WAJIB diisi agar notifikasi aktif)
define('TG_BOT_TOKEN', getenv('TG_BOT_TOKEN') ?: '');

// Chat ID tujuan. Bisa dipisah koma untuk beberapa chat.
define('TG_CHAT_ID', getenv('TG_CHAT_ID') ?: '');

// Aktif/nonaktif — set false untuk menonaktifkan sementara tanpa hapus token
define('TG_NOTIFY_ENABLED', getenv('TG_NOTIFY_ENABLED') !== '0');

// Hanya kirim untuk aksi tertentu (action list). Kosong = semua aksi penting.
$WA_NOTIFY_ACTIONS = [
    'LOGIN',
    'LOGOUT',
    'SIMPAN_NILAI',
    'HAPUS_SEMUA_NILAI',
    'TAMBAH_SISWA',
    'EDIT_SISWA',
    'HAPUS_SISWA',
    'HAPUS_SISWA_SEMUA',
    'TAMBAH_GURU',
    'HAPUS_GURU',
    'HAPUS_GURU_SEMUA',
    'RESET_PASSWORD',
    'CHANGE_PASSWORD',
    'TAMBAH_EKSKUL',
    'EDIT_EKSKUL',
    'HAPUS_EKSKUL',
    'JADWAL_CREATE',
    'JADWAL_UPDATE',
    'JADWAL_DELETE',
    'JADWAL_DELETE_ALL',
    'DB_RESTORE',
    'ADMIN_SETUP',
];