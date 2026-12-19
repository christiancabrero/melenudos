# Melenudos Desktop Uninstaller for Windows
$ErrorActionPreference = "SilentlyContinue"
$InstallDir = Join-Path $env:LOCALAPPDATA "Programs\Melenudos"

Stop-Process -Name "Melenudos" -Force
Remove-Item (Join-Path $env:APPDATA "Microsoft\Windows\Start Menu\Programs\Melenudos.lnk") -Force
Remove-Item (Join-Path ([Environment]::GetFolderPath("Desktop")) "Melenudos.lnk") -Force
Remove-Item $InstallDir -Recurse -Force

Write-Host "Melenudos application removed." -ForegroundColor Green
Write-Host "Your database and settings in $env:LOCALAPPDATA\Melenudos were preserved (delete manually if not needed)."
