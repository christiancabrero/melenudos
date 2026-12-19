#!/usr/bin/env bash
set -euo pipefail

# Melenudos Desktop Installer for Linux
# Run as regular user (installs to ~/.local) or with sudo (installs to /opt/melenudos + /usr/local/bin).

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [ "$(id -u)" -eq 0 ]; then
  APP_DIR="/opt/melenudos"
  BIN_LINK="/usr/local/bin/melenudos"
  DESKTOP_DIR="/usr/share/applications"
  ICON_BASE="/usr/share/icons/hicolor"
else
  APP_DIR="${HOME}/.local/share/melenudos-app"
  BIN_LINK="${HOME}/.local/bin/melenudos"
  DESKTOP_DIR="${HOME}/.local/share/applications"
  ICON_BASE="${HOME}/.local/share/icons/hicolor"
fi

echo "Installing Melenudos to ${APP_DIR}..."
mkdir -p "${APP_DIR}" "$(dirname "${BIN_LINK}")" "${DESKTOP_DIR}"

rm -rf "${APP_DIR}/web"
cp -f "${SRC_DIR}/melenudos" "${APP_DIR}/melenudos"
chmod +x "${APP_DIR}/melenudos"
cp -R "${SRC_DIR}/web" "${APP_DIR}/web"

ln -sf "${APP_DIR}/melenudos" "${BIN_LINK}"

for sz in 48 64 128 256 512; do
  if [ -f "${SRC_DIR}/icons/melenudos-${sz}.png" ]; then
    mkdir -p "${ICON_BASE}/${sz}x${sz}/apps"
    cp -f "${SRC_DIR}/icons/melenudos-${sz}.png" "${ICON_BASE}/${sz}x${sz}/apps/melenudos.png"
  fi
done
if [ -f "${SRC_DIR}/icons/melenudos.svg" ]; then
  mkdir -p "${ICON_BASE}/scalable/apps"
  cp -f "${SRC_DIR}/icons/melenudos.svg" "${ICON_BASE}/scalable/apps/melenudos.svg"
fi

sed "s|__EXEC_PATH__|${BIN_LINK}|g" "${SRC_DIR}/melenudos.desktop.tpl" > "${DESKTOP_DIR}/melenudos.desktop"
chmod 644 "${DESKTOP_DIR}/melenudos.desktop"

command -v update-desktop-database >/dev/null 2>&1 && update-desktop-database "${DESKTOP_DIR}" >/dev/null 2>&1 || true
command -v gtk-update-icon-cache >/dev/null 2>&1 && gtk-update-icon-cache -f -t "${ICON_BASE}" >/dev/null 2>&1 || true

echo ""
echo "✓ Melenudos installed successfully!"
echo "  Run from your application menu or terminal: melenudos"
echo "  Headless server mode: melenudos --headless --host 0.0.0.0 --port 8080"
if ! command -v php >/dev/null 2>&1; then
  echo ""
  echo "Note: PHP 8.2+ is required. Install on Debian/Ubuntu:"
  echo "  sudo apt install php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg"
fi
