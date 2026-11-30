# Redact API keys from .claude/settings.local.json
# Run: powershell -ExecutionPolicy Bypass -File tools/redact_keys.ps1

$file = "D:\htdocs\siswa\.claude\settings.local.json"
$content = Get-Content $file -Raw

# Pattern: gsk_ followed by alphanumeric chars (Groq API keys)
$content = $content -replace 'gsk_[a-zA-Z0-9]{20,}', '[REDACTED]'

# Pattern: 32+ hex chars that look like API keys
$content = $content -replace '8353b644[a-f0-9]{20,}', '[REDACTED]'

Set-Content $file -Value $content -NoNewline
Write-Host "API keys redacted from settings.local.json"
