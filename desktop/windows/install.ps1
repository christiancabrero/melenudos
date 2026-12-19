# Melenudos Desktop Installer for Windows (no Administrator privileges required)
$ErrorActionPreference = "Stop"

$SourceDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$InstallDir = Join-Path $env:LOCALAPPDATA "Programs\Melenudos"

Write-Host "=========================================" -ForegroundColor DarkYellow
Write-Host "  Melenudos Desktop Installer (Windows)  " -ForegroundColor Yellow
Write-Host "=========================================" -ForegroundColor DarkYellow
Write-Host ""
Write-Host "Installing to: $InstallDir"

if (Test-Path $InstallDir) {
    Write-Host "Updating existing installation..."
} else {
    New-Item -ItemType Directory -Path $InstallDir -Force | Out-Null
}

Copy-Item -Path (Join-Path $SourceDir "Melenudos.exe") -Destination $InstallDir -Force
Copy-Item -Path (Join-Path $SourceDir "melenudos.ico") -Destination $InstallDir -Force
Copy-Item -Path (Join-Path $SourceDir "uninstall.ps1") -Destination $InstallDir -Force
if (Test-Path (Join-Path $InstallDir "web")) {
    Remove-Item -Path (Join-Path $InstallDir "web") -Recurse -Force
}
Copy-Item -Path (Join-Path $SourceDir "web") -Destination (Join-Path $InstallDir "web") -Recurse -Force

# Create Start Menu & Desktop Shortcuts with Melenudos Icon
$WshShell = New-Object -ComObject WScript.Shell

$StartMenuDir = Join-Path $env:APPDATA "Microsoft\Windows\Start Menu\Programs"
$StartShortcut = $WshShell.CreateShortcut((Join-Path $StartMenuDir "Melenudos.lnk"))
$StartShortcut.TargetPath = Join-Path $InstallDir "Melenudos.exe"
$StartShortcut.WorkingDirectory = $InstallDir
$StartShortcut.IconLocation = (Join-Path $InstallDir "melenudos.ico")
$StartShortcut.Description = "Melenudos Private Music Server"
$StartShortcut.Save()

$DesktopShortcut = $WshShell.CreateShortcut((Join-Path ([Environment]::GetFolderPath("Desktop")) "Melenudos.lnk"))
$DesktopShortcut.TargetPath = Join-Path $InstallDir "Melenudos.exe"
$DesktopShortcut.WorkingDirectory = $InstallDir
$DesktopShortcut.IconLocation = (Join-Path $InstallDir "melenudos.ico")
$DesktopShortcut.Description = "Melenudos Private Music Server"
$DesktopShortcut.Save()

Write-Host ""
Write-Host "[OK] Melenudos installed successfully!" -ForegroundColor Green
Write-Host "Shortcuts created on Desktop and Start Menu."

# Check PHP runtime availability
$phpCmd = Get-Command php.exe -ErrorAction SilentlyContinue
if (-not $phpCmd) {
    Write-Host ""
    Write-Host "[NOTE] PHP 8.2+ was not detected in PATH." -ForegroundColor Yellow
    Write-Host "Install PHP easily via WinGet:"
    Write-Host "  winget install PHP.PHP.8.4" -ForegroundColor Cyan
    Write-Host "Optional (for transcoding): winget install Gyan.FFmpeg" -ForegroundColor Cyan
}

Write-Host ""
Write-Host "Launching Melenudos..."
Start-Process -FilePath (Join-Path $InstallDir "Melenudos.exe")
