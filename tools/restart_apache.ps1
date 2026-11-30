# restart_apache.ps1 — restart Apache (clear opcache) + cek base_url
# Jalankan: powershell -ExecutionPolicy Bypass -File "D:\htdocs\siswa\tools\restart_apache.ps1"

$ErrorActionPreference = "Continue"
$xampp = "C:\xampp"
$apache = Join-Path $xampp "apache\bin\httpd.exe"
$control = Join-Path $xampp "xampp-control.exe"

Write-Host "=== Restart Apache (clear opcache) ===" -ForegroundColor Cyan

# Stop Apache
Get-Process -Name "httpd","Apache*" -ErrorAction SilentlyContinue | ForEach-Object {
    Write-Host "Stopping $($_.Name) (PID $($_.Id))..." -ForegroundColor Yellow
    Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
}
Start-Sleep -Seconds 2

# Start via XAMPP control or httpd
if (Test-Path $control) {
    Start-Process -FilePath $control -WindowStyle Minimized
    Start-Sleep -Seconds 3
    Write-Host "[INFO] XAMPP Control dibuka — klik Start pada Apache jika belum jalan." -ForegroundColor Yellow
} elseif (Test-Path $apache) {
    Start-Process -FilePath $apache
    Start-Sleep -Seconds 3
    Write-Host "[OK] httpd dijalankan" -ForegroundColor Green
} else {
    Write-Host "[FAIL] Tidak menemukan Apache di $xampp" -ForegroundColor Red
}

# Tunggu port
$ok = $false
for ($i = 0; $i -lt 15; $i++) {
    Start-Sleep -Seconds 1
    $t = Test-NetConnection -ComputerName localhost -Port 8888 -WarningAction SilentlyContinue
    if ($t.TcpTestSucceeded) { $ok = $true; break }
}
if ($ok) {
    Write-Host "[OK] Port 8888 terbuka" -ForegroundColor Green
} else {
    Write-Host "[WARN] Port 8888 belum terbuka — start Apache manual di XAMPP" -ForegroundColor Yellow
}

Write-Host "`n=== Cek base_url via PHP CLI ===" -ForegroundColor Cyan
$php = "C:\xampp\php\php.exe"
if (Test-Path $php) {
    $script = @'
<?php
$_SERVER['SCRIPT_NAME'] = '/siswa/pages/guru/index.php';
putenv('APP_BASE_URL=/siswa');
require 'D:/htdocs/siswa/config/database.php';
require 'D:/htdocs/siswa/includes/helpers.php';
echo "SCRIPT_NAME=/siswa/pages/guru/index.php\n";
echo "base=/ " . base_url('') . "\n";
echo "siswa=" . base_url('/pages/siswa/index.php') . "\n";
echo "guru =" . base_url('/pages/guru/index.php') . "\n";
echo "css  =" . base_url('/assets/css/app.css') . "\n";
'@
    $tmp = Join-Path $env:TEMP "test_base_url.php"
    # Fix the typo in script - rewrite cleanly
    $script = @"
<?php
`$_SERVER['SCRIPT_NAME'] = '/siswa/pages/guru/index.php';
putenv('APP_BASE_URL=/siswa');
require 'D:/htdocs/siswa/config/database.php';
require 'D:/htdocs/siswa/includes/helpers.php';
echo "SCRIPT_NAME=/siswa/pages/guru/index.php\n";
echo "base=" . base_url('') . "\n";
echo "siswa=" . base_url('/pages/siswa/index.php') . "\n";
echo "guru =" . base_url('/pages/guru/index.php') . "\n";
echo "css  =" . base_url('/assets/css/app.css') . "\n";
"@
    Set-Content -Path $tmp -Value $script -Encoding UTF8
    & $php $tmp
    Remove-Item $tmp -ErrorAction SilentlyContinue
} else {
    Write-Host "[WARN] PHP CLI tidak ada di $php" -ForegroundColor Yellow
}

Write-Host "`n=== Langkah user ===" -ForegroundColor Cyan
Write-Host "1. Pastikan Apache Start di XAMPP" -ForegroundColor White
Write-Host "2. Buka: http://localhost:8888/siswa/debug_base_url.php" -ForegroundColor White
Write-Host "3. Hard refresh (Ctrl+F5) halaman yang berantakan" -ForegroundColor White
Write-Host "4. Expected: base_url(/pages/siswa/...) = /siswa/pages/siswa/..." -ForegroundColor White
