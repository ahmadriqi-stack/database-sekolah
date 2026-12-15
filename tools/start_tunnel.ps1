# start_tunnel.ps1 — Start Cloudflare Tunnel and save URL
# Used by Claude Code hook on session start

$urlFile = "D:\htdocs\siswa\tools\tunnel_url.txt"
$cloudflared = "D:\htdocs\siswa\cloudflared.exe"
$envFile = "D:\htdocs\siswa\.env"

function Send-WaNotify($message) {
    # Baca token & chat id dari .env
    if (!(Test-Path $envFile)) { return }
    $token = $null; $to = $null; $enabled = $null
    foreach ($line in Get-Content $envFile) {
        if ($line -match '^\s*TG_BOT_TOKEN\s*=\s*(.*)$')  { $token = $Matches[1].Trim() }
        elseif ($line -match '^\s*TG_CHAT_ID\s*=\s*(.*)$') { $to = $Matches[1].Trim() }
        elseif ($line -match '^\s*TG_NOTIFY_ENABLED\s*=\s*(.*)$') { $enabled = $Matches[1].Trim() }
    }
    if ($enabled -eq '0') { return }
    if ([string]::IsNullOrWhiteSpace($token)) { return }
    if ([string]::IsNullOrWhiteSpace($to)) { return }

    $targets = $to -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ -ne '' }
    foreach ($target in $targets) {
        $body = @{ chat_id = $target; text = $message } | ConvertTo-Json -Compress
        try {
            $resp = Invoke-WebRequest -Uri "https://api.telegram.org/bot${token}/sendMessage" -Method Post `
                -Headers @{ "Content-Type" = "application/json" } `
                -Body $body -UseBasicParsing -TimeoutSec 8
            Write-Output "WA_NOTIFY_SENT to $target (HTTP $($resp.StatusCode))"
        } catch {
            Write-Output ("WA_NOTIFY_FAILED to " + $target + ": " + $($_.Exception.Message))
        }
    }
}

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
$argList = @("tunnel", "--url", "http://localhost:8888/siswa")
$process = Start-Process -FilePath $cloudflared -ArgumentList $argList -WindowStyle Hidden -PassThru -RedirectStandardError "$env:TEMP\cf_err.txt" -RedirectStandardOutput "$env:TEMP\cf_out.txt"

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
        $wanow = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
        Send-WaNotify "Tunnel Aktif - URL: $url"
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
        $wanow = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
        Send-WaNotify "Tunnel Aktif - URL: $url"
    } else {
        Write-Output "ERROR: Could not get tunnel URL after ${maxWait}s"
    }
}
