@echo off
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\pages\nilai\input.php"
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\api\simpan_nilai.php"
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\pages\rapor\cetak.php"
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\pages\rapor\cetak_massal.php"
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\api\ai.php"
C:\newappraporsmp2025\php\php.exe -l "D:\htdocs\siswa\tools\migrate_capaian_per_siswa.php"
echo === MIGRATE ===
C:\newappraporsmp2025\php\php.exe "D:\htdocs\siswa\tools\migrate_capaian_per_siswa.php"
echo === DONE ===
