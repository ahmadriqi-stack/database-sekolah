# start_tunnel.ps1 — Start Cloudflare Tunnel and save URL
# Used by Claude Code hook on session start

$urlFile = "D:\htdocs\siswa\tools\tunnel_url.txt"
$cloudflared = "D:\htdocs\siswa\cloudflared.exe"

# Check if cloudflared exists
if (!(Test-Path $cloudflared)) {
    Write-Output "ERROR: cloudflared.exe not found at $cloudflared"
    exit 1
}

# Kill any existing cloudflared process
Get-Process -Name "cloudflared" -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 1

# Start XAMPP if not running
try {
    $test = Invoke-WebRequest -Uri "http://localhost:8888/siswa/" -UseBasicParsing -TimeoutSec 3
} catch {
    Start-Process -FilePath "C:\xampp\xampp_start.exe" -WindowStyle Hidden
    Start-Sleep -Seconds 4
}

# Start cloudflared tunnel
$process = Start-Process -FilePath $cloudflared -ArgumentList "tunnel --url http://localhost:8888" -NoNewWindow -PassThru -RedirectStandardError "$env:TEMP\cf_err.txt" -RedirectStandardOutput "$env:TEMP\cf_out.txt"

# Wait for URL to appear
$maxWait = 20
$found = $false
for ($i = 0; $i -lt $maxWait; $i++) {
    Start-Sleep -Seconds 1
    $content = Get-Content "$env:TEMP\cf_err.txt" -ErrorAction SilentlyContinue
    $match = $content | Select-String "https://.*trycloudflare\.com"
    if ($match) {
        $url = $match.Matches[0].Value
        $url | Out-File -FilePath $urlFile -Encoding UTF8
        Write-Output "TUNNEL_URL=$url"
        $found = $true
        break
    }
}

if (!$found) {
    # Check output too
    $content = Get-Content "$env:TEMP\cf_out.txt" -ErrorAction SilentlyContinue
    $match = $content | Select-String "https://.*trycloudflare\.com"
    if ($match) {
        $url = $match.Matches[0].Value
        $url | Out-File -FilePath $urlFile -Encoding UTF8
        Write-Output "TUNNEL_URL=$url"
    } else {
        Write-Output "ERROR: Could not get tunnel URL after ${maxWait}s"
    }
}
