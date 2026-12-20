#!/usr/bin/env bash
set -euo pipefail

# Melenudos v1.0.1 — Cross-Platform Native App & Release Builder
# Builds:
#   - macOS Universal (.app + .dmg + .zip) [Apple Silicon arm64 + Intel x86_64]
#   - Windows (.zip with icon-embedded Melenudos.exe + installer) [amd64 + arm64]
#   - Linux (.tar.gz + .deb with .desktop & icons) [amd64 + arm64]
#   - Unix/Linux Manual Server archive (.tar.gz)
#   - SHA256SUMS.txt

VERSION="${1:-1.0.1}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DESKTOP_DIR="${ROOT_DIR}/desktop"
DIST_DIR="${ROOT_DIR}/dist"
STAGE_DIR="${DIST_DIR}/.stage"

echo "==> Building Melenudos v${VERSION}"
echo "    Root: ${ROOT_DIR}"

rm -rf "${DIST_DIR}"
mkdir -p "${DIST_DIR}" "${STAGE_DIR}"

# ── 1. Prepare clean, privacy-safe PHP production web root ───────────────────
echo "==> [1/6] Staging clean PHP web root (no personal data, no dev deps)..."
WEB_STAGE="${STAGE_DIR}/web"
mkdir -p "${WEB_STAGE}/config" "${WEB_STAGE}/database" "${WEB_STAGE}/scripts/install" \
         "${WEB_STAGE}/storage/logs" "${WEB_STAGE}/storage/sessions" "${WEB_STAGE}/storage/covers" \
         "${WEB_STAGE}/storage/avatars" "${WEB_STAGE}/storage/transcodes" "${WEB_STAGE}/storage/cache" \
         "${WEB_STAGE}/storage/backups" "${WEB_STAGE}/storage/run"

cp -R "${ROOT_DIR}/app" "${WEB_STAGE}/app"
cp "${ROOT_DIR}"/config/*.php "${WEB_STAGE}/config/"
cp -R "${ROOT_DIR}/database/migrations" "${WEB_STAGE}/database/migrations"
cp -R "${ROOT_DIR}/database/migrations_sqlite" "${WEB_STAGE}/database/migrations_sqlite"
cp -R "${ROOT_DIR}/public" "${WEB_STAGE}/public"
cp "${ROOT_DIR}/scripts/install/migrate.php" "${WEB_STAGE}/scripts/install/migrate.php"
cp -R "${ROOT_DIR}/scripts/scanner" "${WEB_STAGE}/scripts/scanner"
cp -R "${ROOT_DIR}/scripts/maintenance" "${WEB_STAGE}/scripts/maintenance"
cp -R "${ROOT_DIR}/templates" "${WEB_STAGE}/templates"
cp "${ROOT_DIR}/composer.json" "${ROOT_DIR}/composer.lock" "${WEB_STAGE}/"

# Install optimized production-only vendor/ (getID3 only, no PHPUnit)
composer install --no-dev --optimize-autoloader --no-interaction --quiet --working-dir="${WEB_STAGE}"

# Remove any macOS clutter
find "${WEB_STAGE}" -name '.DS_Store' -delete

# ── 2. Generate Windows COFF icon resources (.syso) ──────────────────────────
echo "==> [2/6] Generating Windows COFF icon resources (amd64 & arm64)..."
(
  cd "${DESKTOP_DIR}"
  go run ./windows/gen-winres.go ./assets/melenudos.ico amd64 ./cmd/melenudos/rsrc_windows_amd64.syso
  go run ./windows/gen-winres.go ./assets/melenudos.ico arm64 ./cmd/melenudos/rsrc_windows_arm64.syso
)

# ── 3. Cross-compile Go native server binaries for all 6 targets ─────────────
echo "==> [3/6] Cross-compiling Go server binaries (6 targets)..."
BIN_STAGE="${STAGE_DIR}/bins"
mkdir -p "${BIN_STAGE}"
(
  cd "${DESKTOP_DIR}"
  CGO_ENABLED=0 GOOS=darwin  GOARCH=arm64 go build -trimpath -ldflags="-s -w" -o "${BIN_STAGE}/melenudos-darwin-arm64" ./cmd/melenudos
  CGO_ENABLED=0 GOOS=darwin  GOARCH=amd64 go build -trimpath -ldflags="-s -w" -o "${BIN_STAGE}/melenudos-darwin-amd64" ./cmd/melenudos
  CGO_ENABLED=0 GOOS=linux   GOARCH=amd64 go build -trimpath -ldflags="-s -w" -o "${BIN_STAGE}/melenudos-linux-amd64"  ./cmd/melenudos
  CGO_ENABLED=0 GOOS=linux   GOARCH=arm64 go build -trimpath -ldflags="-s -w" -o "${BIN_STAGE}/melenudos-linux-arm64"  ./cmd/melenudos
  CGO_ENABLED=0 GOOS=windows GOARCH=amd64 go build -trimpath -ldflags="-s -w -H=windowsgui" -o "${BIN_STAGE}/Melenudos-windows-amd64.exe" ./cmd/melenudos
  CGO_ENABLED=0 GOOS=windows GOARCH=arm64 go build -trimpath -ldflags="-s -w -H=windowsgui" -o "${BIN_STAGE}/Melenudos-windows-arm64.exe" ./cmd/melenudos
)

# ── 4. Build macOS Universal App Bundle (.app + .dmg + .zip) ─────────────────
echo "==> [4/6] Building macOS Universal Melenudos.app + DMG..."
MAC_APP="${DIST_DIR}/Melenudos.app"
mkdir -p "${MAC_APP}/Contents/MacOS" "${MAC_APP}/Contents/Resources"

# Compile native Cocoa Swift wrapper for Apple Silicon + Intel (Universal)
swiftc -O -target arm64-apple-macos14.0 -framework Cocoa -framework WebKit \
  "${DESKTOP_DIR}/macos/MelenudosApp.swift" -o "${BIN_STAGE}/Melenudos-swift-arm64"
swiftc -O -target x86_64-apple-macos14.0 -framework Cocoa -framework WebKit \
  "${DESKTOP_DIR}/macos/MelenudosApp.swift" -o "${BIN_STAGE}/Melenudos-swift-amd64"
lipo -create -output "${MAC_APP}/Contents/MacOS/Melenudos" \
  "${BIN_STAGE}/Melenudos-swift-arm64" "${BIN_STAGE}/Melenudos-swift-amd64"
chmod +x "${MAC_APP}/Contents/MacOS/Melenudos"

# Universal Go server inside Contents/Resources
lipo -create -output "${MAC_APP}/Contents/Resources/melenudos-server" \
  "${BIN_STAGE}/melenudos-darwin-arm64" "${BIN_STAGE}/melenudos-darwin-amd64"
chmod +x "${MAC_APP}/Contents/Resources/melenudos-server"

cp "${DESKTOP_DIR}/assets/melenudos.icns" "${MAC_APP}/Contents/Resources/melenudos.icns"
cp "${DESKTOP_DIR}/assets/melenudos-menubar.png" "${MAC_APP}/Contents/Resources/melenudos-menubar.png"
cp "${DESKTOP_DIR}/assets/melenudos-menubar@2x.png" "${MAC_APP}/Contents/Resources/melenudos-menubar@2x.png"
sed "s|__VERSION__|${VERSION}|g" "${DESKTOP_DIR}/macos/Info.plist.tpl" > "${MAC_APP}/Contents/Info.plist"
cp -R "${WEB_STAGE}" "${MAC_APP}/Contents/Resources/web"

# Ad-hoc sign so Apple Silicon executes without invalid signature warnings
codesign --force --deep --sign - "${MAC_APP}" >/dev/null 2>&1 || true

# Create DMG installer with /Applications drag-and-drop link
DMG_STAGE="${STAGE_DIR}/dmg"
mkdir -p "${DMG_STAGE}"
cp -R "${MAC_APP}" "${DMG_STAGE}/Melenudos.app"
ln -s /Applications "${DMG_STAGE}/Applications"
hdiutil create -volname "Melenudos ${VERSION}" \
  -srcfolder "${DMG_STAGE}" \
  -ov -format UDZO \
  "${DIST_DIR}/Melenudos-${VERSION}-macos-universal.dmg" >/dev/null

# Also create macOS ZIP archive (preserving symlinks/permissions)
(cd "${DIST_DIR}" && ditto -c -k --sequesterRsrc --keepParent "Melenudos.app" "Melenudos-${VERSION}-macos-universal.zip")

# ── 5. Package Windows (amd64 + arm64) & Linux (tar.gz + .deb, amd64 + arm64) ─
echo "==> [5/6] Packaging Windows & Linux releases..."

for arch in amd64 arm64; do
  WIN_PKG="${STAGE_DIR}/Melenudos-${VERSION}-windows-${arch}"
  mkdir -p "${WIN_PKG}"
  cp "${BIN_STAGE}/Melenudos-windows-${arch}.exe" "${WIN_PKG}/Melenudos.exe"
  cp "${DESKTOP_DIR}/assets/melenudos.ico" "${WIN_PKG}/melenudos.ico"
  cp "${DESKTOP_DIR}/windows/install.bat" "${DESKTOP_DIR}/windows/install.ps1" "${DESKTOP_DIR}/windows/uninstall.ps1" "${WIN_PKG}/"
  cp -R "${WEB_STAGE}" "${WIN_PKG}/web"
  cat > "${WIN_PKG}/README-WINDOWS.txt" <<'EOF'
Melenudos Desktop & Local Music Server for Windows
===================================================

Quick Start:
  1. Double-click "install.bat" to install Melenudos to your user profile
     (creates Start Menu & Desktop shortcuts with icon; no Admin needed),
     OR simply double-click "Melenudos.exe" to run portable mode.
  2. Melenudos starts its local web server on http://127.0.0.1:8080
     with an embedded SQLite database and native System Tray icon.
  3. Requirement: PHP 8.2+ (install with: winget install PHP.PHP.8.4)
     Optional (transcoding): winget install Gyan.FFmpeg

Server Control Panel: http://127.0.0.1:8080/_control
EOF
  (cd "${STAGE_DIR}" && zip -qr "${DIST_DIR}/Melenudos-${VERSION}-windows-${arch}.zip" "Melenudos-${VERSION}-windows-${arch}")
done

for arch in amd64 arm64; do
  # Linux .tar.gz bundle
  LIN_PKG="${STAGE_DIR}/melenudos-${VERSION}-linux-${arch}"
  mkdir -p "${LIN_PKG}/icons"
  cp "${BIN_STAGE}/melenudos-linux-${arch}" "${LIN_PKG}/melenudos"
  chmod +x "${LIN_PKG}/melenudos"
  cp -R "${WEB_STAGE}" "${LIN_PKG}/web"
  cp "${DESKTOP_DIR}/assets/icons"/melenudos-*.png "${LIN_PKG}/icons/"
  cp "${DESKTOP_DIR}/assets/melenudos-icon.svg" "${LIN_PKG}/icons/melenudos.svg"
  cp "${DESKTOP_DIR}/linux/melenudos.desktop.tpl" "${DESKTOP_DIR}/linux/install.sh" "${DESKTOP_DIR}/linux/uninstall.sh" "${LIN_PKG}/"
  chmod +x "${LIN_PKG}/install.sh" "${LIN_PKG}/uninstall.sh"
  (cd "${STAGE_DIR}" && tar -czf "${DIST_DIR}/melenudos-${VERSION}-linux-${arch}.tar.gz" "melenudos-${VERSION}-linux-${arch}")

  # Build valid Debian/Ubuntu .deb package using standard ar + tar
  DEB_ROOT="${STAGE_DIR}/deb-${arch}"
  DEB_DATA="${DEB_ROOT}/data"
  DEB_CTRL="${DEB_ROOT}/control"
  mkdir -p "${DEB_DATA}/opt/melenudos" "${DEB_DATA}/usr/local/bin" \
           "${DEB_DATA}/usr/share/applications" "${DEB_DATA}/usr/share/icons/hicolor/scalable/apps" \
           "${DEB_CTRL}"
  cp "${BIN_STAGE}/melenudos-linux-${arch}" "${DEB_DATA}/opt/melenudos/melenudos"
  chmod 755 "${DEB_DATA}/opt/melenudos/melenudos"
  cp -R "${WEB_STAGE}" "${DEB_DATA}/opt/melenudos/web"
  ln -s /opt/melenudos/melenudos "${DEB_DATA}/usr/local/bin/melenudos"
  for sz in 48 64 128 256 512; do
    mkdir -p "${DEB_DATA}/usr/share/icons/hicolor/${sz}x${sz}/apps"
    cp "${DESKTOP_DIR}/assets/icons/melenudos-${sz}.png" "${DEB_DATA}/usr/share/icons/hicolor/${sz}x${sz}/apps/melenudos.png"
  done
  cp "${DESKTOP_DIR}/assets/melenudos-icon.svg" "${DEB_DATA}/usr/share/icons/hicolor/scalable/apps/melenudos.svg"
  sed "s|__EXEC_PATH__|/usr/local/bin/melenudos|g" "${DESKTOP_DIR}/linux/melenudos.desktop.tpl" > "${DEB_DATA}/usr/share/applications/melenudos.desktop"

  INSTALLED_KB="$(du -sk "${DEB_DATA}" | awk '{print $1}')"
  cat > "${DEB_CTRL}/control" <<EOF
Package: melenudos
Version: ${VERSION}
Section: sound
Priority: optional
Architecture: ${arch}
Installed-Size: ${INSTALLED_KB}
Depends: php-cli | php8.2-cli | php8.3-cli | php8.4-cli, php-sqlite3 | php8.2-sqlite3 | php8.3-sqlite3 | php8.4-sqlite3, php-gd | php8.2-gd | php8.3-gd | php8.4-gd, php-mbstring | php8.2-mbstring | php8.3-mbstring | php8.4-mbstring
Recommends: ffmpeg, php-intl, php-curl, php-zip
Maintainer: Melenudos Project <noreply@melenudos.local>
Description: Private self-hosted music platform and local web server
 Melenudos combines a Spotify-like visual library, a technical Cog-style
 audio table, persistent HTML5 streaming with HTTP 206 Range and FFmpeg
 transcoding, playlists, ratings, and Playflow real-time shared listening.
EOF
  printf '2.0\n' > "${DEB_ROOT}/debian-binary"
  (cd "${DEB_CTRL}" && COPYFILE_DISABLE=1 tar -czf "${DEB_ROOT}/control.tar.gz" .)
  (cd "${DEB_DATA}" && COPYFILE_DISABLE=1 tar -czf "${DEB_ROOT}/data.tar.gz" .)
  python3 - "${DEB_ROOT}" "${DIST_DIR}/melenudos_${VERSION}_${arch}.deb" <<'PY'
import os, sys, time
root, out = sys.argv[1], sys.argv[2]
now = int(time.time())
with open(out, "wb") as f:
    f.write(b"!<arch>\n")
    for name in ("debian-binary", "control.tar.gz", "data.tar.gz"):
        data = open(os.path.join(root, name), "rb").read()
        hdr = f"{name:<16}{now:<12}0     0     100644  {len(data):<10}`\n".encode("ascii")
        assert len(hdr) == 60
        f.write(hdr)
        f.write(data)
        if len(data) % 2 == 1:
            f.write(b"\n")
PY
done

# ── 6. Package Unix/Linux Manual Server Edition + SHA256SUMS ─────────────────
echo "==> [6/6] Packaging Unix/Linux Manual Server archive & checksums..."
SRV_PKG="${STAGE_DIR}/melenudos-${VERSION}-unix-server"
mkdir -p "${SRV_PKG}"
cp -R "${WEB_STAGE}"/* "${SRV_PKG}/"
cp -R "${ROOT_DIR}/config/templates" "${SRV_PKG}/config/templates"
cp -R "${ROOT_DIR}/scripts/install" "${SRV_PKG}/scripts/install"
cp "${ROOT_DIR}/.env.example" "${SRV_PKG}/.env.example"
cp "${ROOT_DIR}/README.md" "${SRV_PKG}/README.md"
cp -R "${ROOT_DIR}/docs" "${SRV_PKG}/docs"
find "${SRV_PKG}" -name '.DS_Store' -delete
(cd "${STAGE_DIR}" && COPYFILE_DISABLE=1 tar -czf "${DIST_DIR}/melenudos-${VERSION}-unix-server.tar.gz" "melenudos-${VERSION}-unix-server")

# Cleanup temporary stage folder
rm -rf "${STAGE_DIR}"

# Generate SHA256SUMS.txt for all distributable files
(
  cd "${DIST_DIR}"
  shasum -a 256 *.dmg *.zip *.tar.gz *.deb > SHA256SUMS.txt
)

echo ""
echo "==> Build complete! Release artifacts in ${DIST_DIR}:"
ls -lh "${DIST_DIR}"
