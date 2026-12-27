<p align="center">
  <img src="docs/assets/melenudos-icon-flat.png" alt="Melenudos Official Logo" width="128" height="128">
</p>

<h1 align="center">Melenudos</h1>

<p align="center">
  <strong>Private, self-hosted music streaming server, lossless FLAC/MP3 library &amp; real-time Playflow listening platform</strong><br>
  Available as a <strong>Native Desktop &amp; Local Web Server App</strong> (macOS · Windows · Linux) and as a <strong>Manual Unix/Linux Server</strong>.
</p>

<p align="center">
  <a href="README.md"><strong>🇬🇧 English</strong></a> ·
  <a href="docs/i18n/README.es.md">🇪🇸 Español</a> ·
  <a href="docs/i18n/README.fr.md">🇫🇷 Français</a> ·
  <a href="docs/i18n/README.ja.md">🇯🇵 日本語</a> ·
  <a href="docs/i18n/README.zh.md">🇨🇳 中文</a>
</p>

<p align="center">
  <img alt="Version" src="https://img.shields.io/badge/version-1.0.2-ff5000?style=flat-square">
  <img alt="Platforms" src="https://img.shields.io/badge/platforms-macOS%20%7C%20Windows%20%7C%20Linux-1c222c?style=flat-square">
  <img alt="Stack" src="https://img.shields.io/badge/stack-Go%20%2B%20PHP%208.2%2B%20%2B%20SQLite%2FMariaDB-0b0d10?style=flat-square">
  <img alt="Audio" src="https://img.shields.io/badge/audio-FLAC%20%7C%20MP3%20%7C%20WAV%20%7C%20OPUS%20%7C%20M4A-22c55e?style=flat-square">
  <img alt="Privacy" src="https://img.shields.io/badge/privacy-100%25%20Self--Hosted-eb5e28?style=flat-square">
</p>

---

## Why Melenudos?

**Melenudos** is built **100% from scratch** — no Navidrome, Plex, Jellyfin, Node.js, or Electron bloat. It combines a **Spotify-inspired visual browsing experience** with a **Cog-inspired audiophile technical table** (codec, bitrate, sample rate, bit depth, lossless badges), persistent gapless-feeling HTML5 audio streaming with HTTP `206 Partial Content` Range seeking, on-the-fly FFmpeg transcoding, multi-user accounts, playlists, star ratings, and **Playflow** (live synchronized listening rooms with Server-Sent Events and live chat).

---

## Screenshots

<table>
  <tr>
    <td width="50%" align="center">
      <img src="docs/assets/screenshots/01-control-panel.png" alt="Melenudos Native Local Server Control Panel"><br>
      <sub><strong>Native Server Control Panel (<code>/_control</code>)</strong> — Localhost-only dashboard in EN/ES/FR/JP/CN with PHP Web/SSE worker pools, zero-config SQLite or MariaDB selection, LAN sharing toggle, and one-click library scanning.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/assets/screenshots/02-visual-library.png" alt="Melenudos Visual Library View"><br>
      <sub><strong>Visual Library (Spotify-style)</strong> — Album &amp; artist artwork grid, instant genre pills, format badges (FLAC/MP3), and a persistent bottom HTML5 audio player across PJAX navigation.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="docs/assets/screenshots/03-technical-cog.png" alt="Melenudos Technical Cog Audio Table"><br>
      <sub><strong>Technical Audiophile View (Cog-style)</strong> — Multi-level filtering, 20+ configurable technical columns, instant favorites &amp; 1–5 star ratings, and metadata inspector.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/assets/screenshots/04-playflow-room.png" alt="Melenudos Playflow Shared Listening Room"><br>
      <sub><strong>Playflow Real-Time Listening Room</strong> — Live SSE synchronization with RTT clock calibration, smooth drift adjustment, Drag &amp; Drop shared queue, and integrated room chat.</sub>
    </td>
  </tr>
</table>

---

## Editions Comparison: Native Desktop App vs. Manual Unix/Linux Server

Melenudos ships in **two official editions** from the exact same codebase:

| Aspect | Native Desktop & Local Server App | Manual Unix / Linux Server |
|---|---|---|
| **Platforms** | **macOS** (Universal Apple Silicon + Intel), **Windows** (`amd64` + `arm64`), **Linux** (`amd64` + `arm64`) | Linux (Ubuntu / Debian / Raspberry Pi) & macOS |
| **Installers** | `.dmg` / `.zip` (macOS) · `.zip` + `install.bat` (Windows) · `.deb` / `.tar.gz` (Linux) | `scripts/install/` or manual Nginx + PHP-FPM + MariaDB |
| **Web Server** | Native Go HTTP server (static assets + `X-Accel-Redirect` HTTP 206 Range + dedicated Web & SSE PHP worker pools) | Nginx + PHP-FPM (`melenudos-web` + `melenudos-sse`) |
| **Database** | **Embedded SQLite (WAL mode)** zero-config by default · Optional external MariaDB | **MariaDB / MySQL** by default · Optional SQLite |
| **OS Integration** | Official Rock-Note icon, macOS Cocoa Menu Bar + `WKWebView` window, Windows Win32 System Tray (no console), Linux `.desktop` + icons | System services (`systemd` / `launchd`) |
| **Configuration** | Localhost Control Panel (`http://127.0.0.1:8080/_control`) | `.env` + CLI scripts + `/admin` |
| **Best For** | Personal computers, home LAN streaming, quick cross-platform setup without sysadmin overhead | 24/7 dedicated home servers, VPS, public HTTPS domains |

Full technical details and differences: **[`docs/DESKTOP-APP.md`](docs/DESKTOP-APP.md)**.

---

## Quick Installation

### Option 1 · Native Desktop & Local Server App (Recommended)

Download the pre-compiled package for your OS from **[GitHub Releases](https://github.com/christiancabrero/melenudos/releases/latest)**:

- **Prerequisites:** PHP 8.2+ (`pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `openssl`) and optional FFmpeg (for on-demand transcoding).
  - macOS: `brew install php ffmpeg`
  - Debian / Ubuntu / Raspberry Pi: `sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg`
  - Windows: `winget install PHP.PHP.8.4` and `winget install Gyan.FFmpeg`

#### macOS (Apple Silicon & Intel Universal)
1. Open **`Melenudos-1.0.2-macos-universal.dmg`** and drag **Melenudos.app** to **Applications**.
2. Launch **Melenudos** *(on first launch, right-click → Open or run `xattr -dr com.apple.quarantine /Applications/Melenudos.app`)*.
3. Use the native window, Menu Bar icon, and **⚙ Server Control** (`http://127.0.0.1:8080/_control`) to set your Music folder or enable LAN sharing.

#### Windows (`amd64` & `arm64`)
1. Extract **`Melenudos-1.0.2-windows-amd64.zip`** (or `arm64`).
2. Double-click **`install.bat`** to install to `%LOCALAPPDATA%\Programs\Melenudos` with Start Menu & Desktop shortcuts (no Admin required), **or** run **`Melenudos.exe`** directly in portable mode.
3. Melenudos runs quietly in the **Windows System Tray** without a console window and handles Windows paths (`C:\Users\...\Music`, `D:\Audio`, UNC `\\NAS\Music`) natively.

#### Linux (`amd64` & `arm64`)
```bash
# Debian / Ubuntu / Raspberry Pi OS:
sudo apt install ./melenudos_1.0.2_amd64.deb   # or arm64.deb
melenudos

# Generic Linux (.tar.gz):
tar -xzf melenudos-1.0.2-linux-amd64.tar.gz && cd melenudos-1.0.2-linux-amd64
./install.sh

# Headless server / Raspberry Pi daemon mode:
melenudos --headless --host 0.0.0.0 --port 8080 --library /media/music
```

---

### Option 2 · Manual Unix / Linux / macOS Native Server

For dedicated servers using Nginx + PHP-FPM + MariaDB:

```bash
git clone https://github.com/christiancabrero/melenudos.git && cd melenudos
composer install --no-dev --optimize-autoloader
# macOS Homebrew automated setup (for Linux see docs/setup/INSTALL-MANUAL.md):
scripts/install/01-install-deps-macos.sh
scripts/install/02-configure.sh
scripts/install/03-services.sh start
scripts/install/04-database.sh
php scripts/install/migrate.php up
scripts/install/check-env.sh
```

---

## Core Features

- **4 Library Views:** Visual (Spotify-style), Technical (Cog-style, 20+ columns), Visual Directory Tree, and Technical Directory Tree.
- **Lossless & Adaptive Audio Streaming:** Direct MP3, FLAC, WAV, AAC, M4A, OGG, OPUS delivery via HTTP `206 Partial Content` Range + on-demand FFmpeg transcoding (128k–320k) with LRU disk cache.
- **Persistent Playback & Per-Device Queues:** Uninterrupted PJAX navigation, Drag & Drop queue reordering, crossfade, and native **OS Media Session API** integration (Android/iOS lock screen & notification controls, macOS/Windows/Linux media overlays, hardware media keys, Bluetooth headsets, live progress scrubbing, and automatic album artwork).
- **Playlists, Favorites & 1–5 Star Ratings:** Auto-generated 2×2 playlist covers, inline title/description editing, heart likes, and star ratings.
- **Playflow Real-Time Shared Listening:** Host DJ rooms synced via Server-Sent Events (SSE), RTT clock calibration, soft drift correction (`0.97×–1.03×`), shared reorderable queue, live room chat, and read-only guest preview mode.
- **Granular Access Control & Custom Landing:** Multi-user roles (`admin`, `member`, `guest`), Argon2id passwords, invitation links with usage limits, per-user listening statistics, optional HTTPS/HSTS enforcement, and customizable public marketing landing page (`templates/pages/landing.php`).
- **Migration & Recovery CLI Suite:** `export-migration.sh`, `import-migration.sh`, `relocate-library.php`, and `reset-admin-password.php`.

---

## Security & Privacy

- **Strict Read-Only Music Library:** Melenudos never modifies, renames, or deletes files inside your music folder.
- **Zero Telemetry or External Tracking:** 100% self-hosted on your hardware with no external API keys required.
- **Hardened Web Security:** Prepared PDO statements (SQLite & MariaDB), strict Content-Security-Policy (no inline scripts/styles), CSRF protection, Argon2id password hashing, `HttpOnly; SameSite=Lax` cookies, optional HTTPS/HSTS enforcement, and loopback-only token-protected Control Panel (`/_control`).

---

## Building All Releases from Source

```bash
./desktop/build/build-all.sh 1.0.2
```
Produces macOS Universal `.dmg`/`.zip`, Windows `amd64`/`arm64` `.zip`, Linux `amd64`/`arm64` `.tar.gz`/`.deb`, Unix Manual Server `.tar.gz`, and `SHA256SUMS.txt` in `dist/`.

---

## Documentation Index

- [`docs/DESKTOP-APP.md`](docs/DESKTOP-APP.md) — Desktop App architecture, OS installation, Control Panel & edition comparison
- [`docs/setup/INSTALL-MANUAL.md`](docs/setup/INSTALL-MANUAL.md) — Manual Nginx + PHP-FPM + MariaDB setup
- [`docs/setup/MIGRACION.md`](docs/setup/MIGRACION.md) — Server migration, library path relocation & admin password recovery
- [`docs/06-clasificacion-y-playflow.md`](docs/06-clasificacion-y-playflow.md) — Playlists, ratings, access restrictions, Playflow SSE & chat
- [`docs/README.md`](docs/README.md) — Full architectural & phase documentation index
