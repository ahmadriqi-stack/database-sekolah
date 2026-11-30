<?php
/**
 * Konfigurasi Notifikasi WhatsApp via Fonnte
 * Dapatkan token di https://fonnte.com/ setelah daftar & connect device.
 */

// Token Fonnte (WAJIB diisi agar notifikasi aktif)
define('WA_FONNTE_TOKEN', getenv('WA_FONNTE_TOKEN') ?: '');

// Nomor WA tujuan (format internasional tanpa +, contoh: 628123456789)
// Bisa dipisah koma untuk beberapa nomor: '628111,628222'
define('WA_NOTIFY_TO', getenv('WA_NOTIFY_TO') ?: '6281617809271');

// Aktif/nonaktif — set false untuk menonaktifkan sementara tanpa hapus token
define('WA_NOTIFY_ENABLED', getenv('WA_NOTIFY_ENABLED') !== '0');

// Hanya kirim untuk aksi tertentu (action list). Kosong = semua aksi penting.
// Contoh: ['LOGIN','SIMPAN_NILAI','TAMBAH_SISWA','HAPUS_SISWA']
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