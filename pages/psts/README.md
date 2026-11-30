# FITUR RAPOR PSTS (Penilaian Sumatif Tengah Semester)

## 📋 Deskripsi
Sistem Rapor PSTS adalah fitur untuk mengelola dan mencetak Rapor Penilaian Sumatif Tengah Semester sesuai dengan Kurikulum Merdeka.

## 🎯 Fitur Utama

### 1. **Manajemen Nilai PSTS**
- Input nilai per mata pelajaran:
  - Sumatif Harian 1
  - Sumatif Harian 2
  - PSTS (Penilaian Sumatif Tengah Semester)
  - Rata-rata Kelas
  - KKTP (Kriteria Ketercapaian Tujuan Pembelajaran)

### 2. **Capaian Pembelajaran Al-Quran**
- Capaian Materi (contoh: Ghorib Hal.15)
- Hafalan Terakhir (contoh: Al-Baqarah ayat 23)

### 3. **Ketidakhadiran**
- Sakit (dalam hari)
- Izin (dalam hari)
- Tanpa Keterangan (dalam hari)

### 4. **Catatan Wali Kelas**
- Input catatan/komentar untuk siswa

### 5. **Cetak Rapor**
- Format rapor sesuai template SMPIT Salsabila
- Print-friendly layout (A4)
- Lengkap dengan tanda tangan:
  - Orang Tua/Wali Murid
  - Wali Kelas
  - Kepala Sekolah

## 📁 Struktur File

```
pages/psts/
├── index.php       # Halaman utama - daftar siswa
├── input.php       # Form input nilai PSTS
├── detail.php      # Detail nilai PSTS siswa
└── cetak.php       # Cetak rapor PSTS (PDF-ready)
```

## 🗄️ Database

### Tabel: `psts`
```sql
- id (PK)
- siswa_id (FK)
- jabatan_id (FK)
- rombel_id (FK)
- tahun_ajaran_id (FK)
- sumatif_harian_1 (DECIMAL)
- sumatif_harian_2 (DECIMAL)
- psts (DECIMAL)
- rata_rata_kelas (DECIMAL)
- kktp (DECIMAL, default: 75)
- created_at
- updated_at
```

### Tabel: `psts_detail`
```sql
- id (PK)
- siswa_id (FK)
- tahun_ajaran_id (FK)
- capaian_materi (VARCHAR)
- hafalan_terakhir (VARCHAR)
- sakit (INT)
- izin (INT)
- tanpa_keterangan (INT)
- catatan_walas (TEXT)
- created_at
- updated_at
```

## 🚀 Cara Penggunaan

### 1. Install Database
```bash
# Jalankan SQL file untuk membuat tabel
mysql -u root db_erapor < database/create_psts_table.sql

# Insert menu PSTS ke sidebar
mysql -u root db_erapor < database/insert_menu_psts.sql
```

### 2. Akses Menu
1. Login ke sistem
2. Buka menu **Kurikulum** → **Rapor PSTS**
3. Pilih siswa yang akan diinput nilai

### 3. Input Nilai
1. Klik tombol **Input PSTS** pada siswa yang dipilih
2. Isi nilai untuk setiap mata pelajaran:
   - Sumatif Harian 1
   - Sumatif Harian 2
   - PSTS
   - Rata-rata Kelas
   - KKTP
3. Isi Capaian Al-Quran (opsional)
4. Isi Ketidakhadiran
5. Isi Catatan Wali Kelas
6. Klik **Simpan & Cetak PSTS**

### 4. Cetak Rapor
- Setelah data tersimpan, otomatis redirect ke halaman cetak
- Atau klik tombol **Cetak** pada daftar siswa
- Klik tombol **🖨️ Cetak** untuk print rapor

## 📊 Statistik Dashboard

### Halaman Utama Menampilkan:
- Total Siswa Aktif
- Total Kelas
- Total Rapor PSTS Tersedia

### Filter & Pencarian:
- Filter berdasarkan Kelas
- Pencarian berdasarkan Nama Siswa
- Status PSTS (Lengkap/Belum Ada)

## 🎨 Desain UI

### Tema Warna:
- Primary: Purple (`#7c3aed`, `#a855f7`)
- Gradient: Linear gradient purple
- Background: Light purple (`#faf5ff`, `#f3e8ff`)

### Komponen:
- Hero banner dengan gradient
- Stat cards dengan icons
- Table responsive dengan hover effects
- Badge status (Lengkap/Belum Ada)
- Button actions (Input, Cetak, Detail)

## 📄 Format Cetak Rapor

### Header:
```
RAPOR
PENILAIAN SUMATIF TENGAH SEMESTER (PSTS)
SMPIT SALSABILA
```

### Isi:
1. **Informasi Siswa**
   - Nama Peserta Didik
   - Nomor Induk
   - NISN
   - Kelas / Fase
   - Semester
   - Tahun Ajaran

2. **Tabel Nilai**
   - No
   - Bidang Studi
   - Sumatif Harian 1
   - Sumatif Harian 2
   - PSTS
   - Rata-rata Kelas
   - KKTP

3. **Statistik**
   - Jumlah Nilai (total per kolom)
   - Nilai Rata-rata

4. **Capaian Al-Quran**
   - Capaian Materi
   - Hafalan Terakhir

5. **Ketidakhadiran**
   - Sakit
   - Izin
   - Tanpa Keterangan

6. **Catatan Wali Kelas**

7. **Tanda Tangan**
   - Orang Tua/Wali Murid
   - Wali Kelas (dengan NIK)
   - Kepala Sekolah (dengan NIK)

## 🔒 Keamanan

### Validasi:
- CSRF protection pada form input
- Authentication check (login required)
- Authorization check (role-based)
- SQL injection prevention (prepared statements)
- XSS prevention (htmlspecialchars)

### Data Validation:
- Nilai: 0-100 (DECIMAL)
- Ketidakhadiran: Integer positive
- Input sanitization untuk text fields

## 📱 Responsive Design

### Breakpoints:
- Desktop: Full layout
- Tablet: Grid adjustment
- Mobile: Stack layout, full-width components

### Print Layout:
- A4 size optimization
- Hide navigation & buttons
- Print-friendly fonts & spacing
- Page break management

## 🔄 Update & Maintenance

### Update Nilai:
- Edit nilai yang sudah ada via halaman Input
- Data akan di-update, bukan insert baru
- Unique constraint: (siswa_id, jabatan_id, tahun_ajaran_id)

### Hapus Data:
- Cascade delete ketika siswa dihapus
- Cascade delete ketika mata pelajaran dihapus

## 🎯 Integrasi dengan Modul Lain

### Terintegrasi dengan:
- ✅ Siswa (data siswa, kelas)
- ✅ Guru (wali kelas)
- ✅ Jabatan (mata pelajaran)
- ✅ Rombel (kelas)
- ✅ Tahun Ajaran (periode aktif)
- ✅ Sekolah (data sekolah, kepala sekolah)

## 📊 Laporan & Export

### Fitur Cetak:
- Print individual per siswa
- Format A4 portrait
- Browser print dialog
- PDF-ready layout

### Future Enhancement:
- Export Excel per kelas
- Cetak massal (bulk print)
- Export PDF otomatis
- Kirim via email/WhatsApp

## 🐛 Troubleshooting

### Issue: Tabel tidak ada
**Solusi:**
```sql
mysql -u root db_erapor < database/create_psts_table.sql
```

### Issue: Menu tidak muncul
**Solusi:**
1. Cek apakah tabel `menus` ada
2. Jalankan: `mysql -u root db_erapor < database/insert_menu_psts.sql`
3. Atau tambahkan manual via halaman Settings → Menus

### Issue: Data tidak tersimpan
**Solusi:**
1. Cek koneksi database
2. Cek error log PHP
3. Pastikan tahun ajaran aktif sudah di-set

## 📝 Changelog

### Version 1.0.0 (2026-09-13)
- ✅ Initial release
- ✅ CRUD nilai PSTS
- ✅ Cetak rapor format SMPIT Salsabila
- ✅ Integrasi dengan database existing
- ✅ Responsive design
- ✅ Print-friendly layout

## 👨‍💻 Developer Notes

### Teknologi:
- PHP 8+
- MySQL 8+
- Bootstrap 5.3.2
- Bootstrap Icons
- Vanilla JavaScript

### Best Practices:
- Prepared statements untuk query
- CSRF token pada form
- Input validation & sanitization
- Error handling
- Code documentation

## 📞 Support

Untuk bantuan lebih lanjut:
- Dokumentasi: `/pages/psts/README.md`
- Database schema: `/database/create_psts_table.sql`
- Menu integration: `/database/insert_menu_psts.sql`

---

**© 2026 SMPIT SALSABILA - Sistem e-Rapor PSTS**
