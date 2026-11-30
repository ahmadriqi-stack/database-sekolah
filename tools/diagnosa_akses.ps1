# diagnosa_akses.ps1 — cek Apache/PHP/DB + URL login yang benar
# Jalankan: powershell -ExecutionPolicy Bypass -File "D:\htdocs\siswa\tools\diagnosa_akses.ps1"

$ErrorActionPreference = "Continue"
$root = "D:\htdocs\siswa"
$php = "C:\xampp\php\php.exe"
$apacheConf = "C:\xampp\apache\conf\httpd.conf"

Write-Host "=== DIAGNOSA e-RAPOR ===" -ForegroundColor Cyan

# 1) Apache DocumentRoot
Write-Host "`n[1] Apache httpd.conf" -ForegroundColor Cyan
if (Test-Path $apacheConf) {
    $docRoot = Select-String -Path $apacheConf -Pattern '^\s*DocumentRoot\s+"?([^"\r\n]+)"?' | ForEach-Object { $_.Matches[0].Groups[1].Value }
    $listen = Select-String -Path $apacheConf -Pattern '^\s*Listen\s+(\d+)' | ForEach-Object { $_.Matches[0].Groups[1].Value }
    Write-Host "  DocumentRoot : $docRoot"
    Write-Host "  Listen       : $($listen -join ', ')"
    if ($docRoot -eq 'D:/htdocs' -or $docRoot -eq 'D:\htdocs') {
        Write-Host "  [OK] Apache melayani D:\htdocs\siswa" -ForegroundColor Green
    } else {
        Write-Host "  [WARN] DocumentRoot tidak D:/htdocs — live app bisa copy lama!" -ForegroundColor Yellow
    }
} else {
    Write-Host "  [FAIL] httpd.conf tidak ditemukan" -ForegroundColor Red
}

# 2) File login ada?
Write-Host "`n[2] File login di live path" -ForegroundColor Cyan
$loginLive = Join-Path $root "login.php"
if (Test-Path $loginLive) {
    Write-Host "  [OK] $loginLive" -ForegroundColor Green
} else {
    Write-Host "  [FAIL] login.php tidak ada di $root" -ForegroundColor Red
}

# 3) Port 8888
Write-Host "`n[3] Port 8888" -ForegroundColor Cyan
$conn = Test-NetConnection -ComputerName localhost -Port 8888 -WarningAction SilentlyContinue
if ($conn.TcpTestSucceeded) {
    Write-Host "  [OK] localhost:8888 terbuka" -ForegroundColor Green
} else {
    Write-Host "  [FAIL] port 8888 tidak terbuka — start Apache di XAMPP" -ForegroundColor Red
}

# 4) HTTP response
Write-Host "`n[4] HTTP cek" -ForegroundColor Cyan
$urls = @(
    "http://localhost:8888/siswa/login.php",
    "http://localhost:8888/siswa/pages/siswa/login.php",
    "http://localhost:8888/siswa/"
)
foreach ($u in $urls) {
    try {
        $r = Invoke-WebRequest -Uri $u -UseBasicParsing -TimeoutSec 5 -MaximumRedirection 5
        Write-Host ("  [{0}] {1} -> HTTP {2} ({3} bytes)" -f $(if ($r.StatusCode -eq 200) {'OK'} else {'--'}), $u, $r.StatusCode, $r.RawContentLength)
    } catch {
        $code = $null
        if ($_.Exception.Response) { $code = [int]$_.Exception.Response.StatusCode }
        if (-not $code -and $_.Exception.Message -match '404') { $code = 404 }
        $msg = if ($code) { "HTTP $code" } else { $_.Exception.Message }
        Write-Host "  [FAIL] $u -> $msg" -ForegroundColor Red
    }
}

# 5) PHP CLI + koneksi DB
Write-Host "`n[5] PHP + Database" -ForegroundColor Cyan
if (Test-Path $php) {
    Write-Host "  [OK] PHP: $php" -ForegroundColor Green
    $envFile = Join-Path $root ".env"
    if (Test-Path $envFile) {
        Write-Host "  [OK] .env ada (port/user default dari sana)" -ForegroundColor Green
        Get-Content $envFile | Where-Object { $_ -match '^(DB_|APP_)' } | ForEach-Object { Write-Host "    $_" }
    } else {
        Write-Host "  [WARN] .env tidak ada — pakai config/database.php default" -ForegroundColor Yellow
    }
} else {
    Write-Host "  [WARN] PHP CLI tidak ditemukan di $php" -ForegroundColor Yellow
}

# 6) Catatan copy lama
Write-Host "`n[6] Salinan project" -ForegroundColor Cyan
$stale = "C:\xampp\htdocs\siswa"
if (Test-Path $stale) {
    Write-Host "  [INFO] Ada copy LAMA di $stale" -ForegroundColor Yellow
    Write-Host "        Apache TIDAK memakai path ini (DocumentRoot=D:/htdocs)." -ForegroundColor Yellow
    Write-Host "        Live app = D:\htdocs\siswa" -ForegroundColor Green
}

Write-Host "`n=== URL YANG BENAR ===" -ForegroundColor Cyan
Write-Host "  Login     : http://localhost:8888/siswa/login.php" -ForegroundColor White
Write-Host "  Dashboard : http://localhost:8888/siswa/index.php" -ForegroundColor White
Write-Host "  Data Siswa: http://localhost:8888/siswa/pages/siswa/index.php" -ForegroundColor White
Write-Host "  (SALAH)   : http://localhost:8888/siswa/pages/siswa/login.php" -ForegroundColor Red
