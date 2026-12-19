#!/usr/bin/env bash
set -euo pipefail

if [ "$(id -u)" -eq 0 ]; then
  rm -rf /opt/melenudos /usr/local/bin/melenudos /usr/share/applications/melenudos.desktop
  rm -f /usr/share/icons/hicolor/*/apps/melenudos.png /usr/share/icons/hicolor/scalable/apps/melenudos.svg
else
  rm -rf "${HOME}/.local/share/melenudos-app" "${HOME}/.local/bin/melenudos" "${HOME}/.local/share/applications/melenudos.desktop"
  rm -f "${HOME}/.local/share/icons/hicolor/"*/apps/melenudos.png "${HOME}/.local/share/icons/hicolor/scalable/apps/melenudos.svg"
fi

echo "✓ Melenudos app uninstalled. User data in ~/.local/share/melenudos was preserved."
