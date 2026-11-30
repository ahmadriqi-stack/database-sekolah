# e-Rapor SMPIT Salsabila

## Project Info
- PHP/MySQL web app for student reporting system
- Located at: `D:\htdocs\siswa`
- Web server: Apache (XAMPP) on port 8888
- Access URL: `http://localhost:8888/siswa/`

## Session Start
When starting a new session, check and display the Cloudflare Tunnel URL:
1. Read file `tools/tunnel_url.txt` for the current tunnel URL
2. If the file doesn't exist or tunnel is not running, run: `powershell -ExecutionPolicy Bypass -File "D:\htdocs\siswa\tools\start_tunnel.ps1"`
3. Display the URL to the user so they can access the project remotely

## Cloudflare Tunnel
- Binary: `D:\htdocs\siswa\cloudflared.exe`
- Tunnel URL is saved to: `tools/tunnel_url.txt`
- URL changes every time tunnel is restarted
- Local URL: `http://localhost:8888/siswa/`
