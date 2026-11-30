# maintenance_cleanup.ps1
# Pindah media tak terpakai + lint PHP file yang diubah hardening
# Jalankan: powershell -ExecutionPolicy Bypass -File "D:\htdocs\siswa\tools\maintenance_cleanup.ps1"

$ErrorActionPreference = "Stop"
$root = "D:\htdocs\siswa"
$privateMedia = Join-Path $root "_private\media"
$php = "C:\xampp\php\php.exe"

Write-Host "=== e-Rapor Maintenance Cleanup ===" -ForegroundColor Cyan

# 1) Buat folder media privat
if (!(Test-Path $privateMedia)) {
    New-Item -ItemType Directory -Force -Path $privateMedia | Out-Null
    Write-Host "[OK] Dibuat: $privateMedia" -ForegroundColor Green
} else {
    Write-Host "[OK] Sudah ada: $privateMedia" -ForegroundColor Green
}

# 2) Pindah media root yang tidak dipakai
#    JANGAN dipindah: LOGO.png, SD2.png, LOGO -.png (referensi kode)
$patterns = @('WhatsApp Image*.jpeg', 'WhatsApp Image*.jpg', 'SALSABILA_page*.jpg', 'F4-New Kop*.jpg', 'F4-New Kop*.jpeg')
$moved = 0
foreach ($pat in $patterns) {
    $files = Get-ChildItem -Path $root -File -Filter $pat -ErrorAction SilentlyContinue
    foreach ($f in $files) {
        $dest = Join-Path $privateMedia $f.Name
        if (Test-Path $dest) {
            Write-Host "[SKIP] Sudah ada di _private: $($f.Name)" -ForegroundColor Yellow
        } else {
            Move-Item -Path $f.FullName -Destination $dest -Force
            Write-Host "[MOVE] $($f.Name) -> _private\media\" -ForegroundColor Green
            $moved++
        }
    }
}
Write-Host "[INFO] Total media dipindah: $moved" -ForegroundColor Cyan

# 3) Verifikasi logo publik masih ada
Write-Host "`n=== Logo publik (harus tetap ada) ===" -ForegroundColor Cyan
foreach ($logo in @('LOGO.png', 'SD2.png', 'LOGO -.png')) {
    $p = Join-Path $root $logo
    if (Test-Path $p) {
        Write-Host "[OK] $logo" -ForegroundColor Green
    } else {
        Write-Host "[WARN] $logo tidak ditemukan!" -ForegroundColor Red
    }
}

# 4) PHP lint
Write-Host "`n=== php -l ===" -ForegroundColor Cyan
if (!(Test-Path $php)) {
    Write-Host "[SKIP] PHP CLI tidak ditemukan di $php" -ForegroundColor Yellow
} else {
    $files = @(
        "$root\includes\helpers.php",
        "$root\includes\auth.php",
        "$root\includes\notifications.php",
        "$root\includes\psts_schema.php",
        "$root\api\ai.php",
        "$root\api\check_pembelajaran_table.php",
        "$root\api\migrate_absensi.php",
        "$root\api\hapus_menu_rapor.php",
        "$root\api\add_menu_pembelajaran.php",
        "$root\api\check_log.php",
        "$root\api\get_notifications.php",
        "$root\api\setup_psts.php",
        "$root\api\setup_pembelajaran.php",
        "$root\api\setup_together.php",
        "$root\api\setup_groq.php",
        "$root\api\migrate_absensi_web.php",
        "$root\pages\pembelajaran\hapus.php",
        "$root\pages\pembelajaran\index.php",
        "$root\pages\settings\akun.php",
        "$root\pages\guru\akun.php",
        "$root\pages\settings\menus.php",
        "$root\pages\notifications\index.php",
        "$root\pages\psts\index.php",
        "$root\pages\psts\input.php",
        "$root\pages\psts\input_mapel.php",
        "$root\pages\psts\detail.php",
        "$root\pages\psts\cetak.php",
        "$root\pages\psts\cover_psts.php",
        "$root\database\migrate_psts.php",
        "$root\check_ai_settings.php",
        "$root\add_urutan.php",
        "$root\fix_jabatan.php",
        "$root\check_surat_schema.php",
        "$root\pages\nilai\_check_rapor_data.php",
        "$root\api\read_psts_excel.php"
    )
    $fail = 0
    foreach ($f in $files) {
        if (!(Test-Path $f)) {
            Write-Host "[MISS] $f" -ForegroundColor Yellow
            continue
        }
        $out = & $php -l $f 2>&1
        if ($LASTEXITCODE -eq 0) {
            Write-Host "[OK]   $(Split-Path $f -Leaf)" -ForegroundColor Green
        } else {
            Write-Host "[FAIL] $(Split-Path $f -Leaf)" -ForegroundColor Red
            Write-Host $out -ForegroundColor Red
            $fail++
        }
    }
    Write-Host "`nLint result: $($files.Count - $fail) OK, $fail FAIL" -ForegroundColor Cyan
}

Write-Host "`n=== Selesai ===" -ForegroundColor Cyan
Write-Host "Smoke test:" -ForegroundColor White
Write-Host "  1. Buka halaman PSTS (input/cetak)" -ForegroundColor White
Write-Host "  2. Hapus modul ajar (form POST)" -ForegroundColor White
Write-Host "  3. Buka /siswa/api/setup_psts.php -> harus 403/410" -ForegroundColor White
Write-Host "  4. Notifikasi + sidebar tetap render" -ForegroundColor White
