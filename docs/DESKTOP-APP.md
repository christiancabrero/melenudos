# Melenudos Desktop App & Local Server (macOS · Linux · Windows)

Melenudos is distributed in **two complementary editions** within the same repository, sharing 100% of the same PHP core, frontend UI, audio player, and Playflow engine:

| Feature | **Native Desktop & Local Server App** (`desktop/`) | **Manual Unix/Linux Native Server** (`scripts/install/`) |
|---|---|---|
| **Target Platforms** | **macOS** (Universal Apple Silicon + Intel), **Windows** (`amd64` + `arm64`), **Linux** (`amd64` + `arm64`) | Linux (Ubuntu/Debian/Raspberry Pi) & macOS |
| **Installation** | Double-click `.dmg` (macOS), `.bat`/`.exe` (Windows), or `.deb`/`install.sh` (Linux) | Manual Nginx + PHP-FPM + MariaDB setup or `scripts/install/` |
| **Web Server Engine** | Embedded native Go HTTP server + static asset server + native `X-Accel-Redirect` HTTP 206 Range streaming | Nginx + PHP-FPM (`melenudos-web` + `melenudos-sse` pools) |
| **Concurrency / SSE** | Multi-worker PHP pool supervised by Go (dedicated Web pool + dedicated unbuffered SSE pool — works identically on Windows!) | Separate PHP-FPM pools (`melenudos-web.sock` + `melenudos-sse.sock`) |
| **Database Engine** | **Embedded SQLite (WAL mode)** zero-config by default · Optional external MariaDB | **MariaDB / MySQL** (default) · Optional SQLite |
| **Desktop Integration** | Native app icon, macOS Cocoa Menu Bar + `WKWebView` window, Windows Win32 System Tray (no console window), Linux `.desktop` + app window | Headless system services (`systemd` / `launchd`) |
| **Server Control Panel** | Built-in localhost dashboard at `http://127.0.0.1:8080/_control` (EN/ES/FR/JP/CN) | `.env` + CLI scripts + `/admin` |
| **LAN Sharing** | One-click toggle in Control Panel (`127.0.0.1` ↔ `0.0.0.0`) | Nginx `listen` + reverse proxy / Cloudflare Tunnel / Tailscale |
| **Best For** | Personal computers, quick evaluation, Windows/macOS/Linux desktops, home LAN sharing without sysadmin setup | 24/7 dedicated servers, VPS, multi-user public HTTPS domains |

---

## 1. Requirements

- **PHP 8.2+** with standard extensions (`pdo`, `pdo_sqlite`, `mbstring`, `gd`, `fileinfo`, `openssl`, `json`, `session`; optional `pdo_mysql`, `intl`, `curl`, `zip`).
- **FFmpeg / FFprobe** *(optional)*: required only for on-the-fly transcoding (128k–320k MP3/Opus) or legacy WMA decoding. Direct playback of MP3, FLAC, WAV, AAC, M4A, OGG, and OPUS works without FFmpeg.

Quick prerequisite install per OS:
- **macOS (Homebrew):** `brew install php ffmpeg`
- **Ubuntu / Debian / Raspberry Pi OS:**
  ```bash
  sudo apt update && sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg
  ```
- **Windows (WinGet):**
  ```powershell
  winget install PHP.PHP.8.4
  winget install Gyan.FFmpeg
  ```
  *(Ensure `extension=pdo_sqlite`, `extension=gd`, `extension=mbstring`, `extension=fileinfo`, `extension=openssl` are uncommented in `php.ini`.)*

---

## 2. Installation & Execution

### macOS (Apple Silicon & Intel Universal)
1. Download `Melenudos-<version>-macos-universal.dmg` (or `.zip`).
2. Open the DMG and drag **Melenudos.app** into **Applications**.
3. Launch **Melenudos** from Applications or Spotlight.
   - *(Note: Because the open-source release is ad-hoc signed, on first launch right-click `Melenudos.app` → **Open**, or run `xattr -dr com.apple.quarantine /Applications/Melenudos.app`.)*
4. Melenudos opens its native window with a toolbar (**Player**, **Server Control**, **Browser**) and adds an icon to your **macOS Menu Bar**.
   - Closing the window keeps the local web server running in the Menu Bar so phones/browsers on your LAN can continue streaming.
   - Choose **Quit Melenudos** (`Cmd+Q` or Menu Bar → Quit) to stop the server and all workers cleanly.

### Windows (`amd64` & `arm64`)
1. Download `Melenudos-<version>-windows-amd64.zip` (or `arm64.zip`) and extract it.
2. **Installed mode:** Double-click **`install.bat`** (no Administrator privileges required). Installs to `%LOCALAPPDATA%\Programs\Melenudos` and creates Start Menu & Desktop shortcuts with the Melenudos icon.
   **Portable mode:** Simply double-click **`Melenudos.exe`** directly from the extracted folder.
3. Melenudos starts silently without a console window, places an icon in the **Windows System Tray** (right-click for *Open Melenudos*, *Server Control Panel*, *Restart*, *Quit*), and opens the app window.
4. Windows paths (`C:\Users\...\Music`, `D:\Audio\FLAC`, UNC `\\NAS\Music`) are handled natively with automatic separator normalization and hidden background workers (`CREATE_NO_WINDOW`).

### Linux (`amd64` & `arm64`)
- **Debian / Ubuntu / Mint / Raspberry Pi OS (`.deb`):**
  ```bash
  sudo apt install ./melenudos_<version>_amd64.deb   # or arm64.deb
  melenudos
  ```
- **Any Linux distribution (`.tar.gz`):**
  ```bash
  tar -xzf melenudos-<version>-linux-amd64.tar.gz
  cd melenudos-<version>-linux-amd64
  ./install.sh     # Installs to ~/.local (or run with sudo for /opt/melenudos)
  ```
- **Headless / Server CLI mode (Linux, macOS, Windows):**
  ```bash
  melenudos --headless --host 0.0.0.0 --port 8080 --library /media/music
  ```

---

## 3. Persistent Data Locations

User data (configuration, embedded SQLite database, album covers, avatars, transcode cache, logs) is stored **outside** the application bundle in standard OS user directories so updates never erase your library or playlists:

| OS | Persistent Data Directory | Default Music Folder (read-only) |
|---|---|---|
| **macOS** | `~/Library/Application Support/Melenudos/` | `~/Music` |
| **Windows** | `%LOCALAPPDATA%\Melenudos\` | `%USERPROFILE%\Music` |
| **Linux** | `~/.local/share/melenudos/` (`$XDG_DATA_HOME/melenudos`) | `~/Music` |

Melenudos **never modifies or deletes** files inside your Music Library folder.

---

## 4. Server Control Panel (`/_control`), Custom Domains & Port Conflicts

Accessible exclusively from the host machine (`http://127.0.0.1:<active-port>/_control`, blocked with HTTP 403 for remote LAN devices):
- Switch interface language (**EN / ES / FR / 日本語 / 中文**).
- Configure **Music Library path**, **HTTP Port**, **Localhost vs LAN sharing (`0.0.0.0`)**, **Custom Domain**, **HTTPS / Reverse Proxy mode**, and **Database engine** (Embedded SQLite vs External MariaDB).
- Inspect detected PHP extensions & FFmpeg status.
- Trigger incremental or full music library scans and watch live server logs.

### Automatic Port-Conflict Detection (macOS · Windows · Linux/Debian)
- **At startup:** If your configured port (default `8080`) is already occupied by another service (or requires root/admin privileges such as ports `< 1024`), Melenudos **never crashes silently**. It automatically probes and binds to the next free port (e.g. `8081`), writes the live active port to `<DataDir>/runtime.json` (automatically synced with the macOS app window & Menu Bar, Windows System Tray, and Linux desktop launcher), and displays a clear warning banner in `/_control` with a one-click option to keep the fallback port.
- **In the Control Panel (`/_control`):** Typing any port runs a real-time availability check (`GET /_control/api/check-port`) showing immediately whether the port is free, currently used by Melenudos, or occupied by another application (with a one-click suggested free port button). Attempting to save an occupied port returns HTTP `409 Conflict` with the next free port.
- **Single-instance awareness:** Relaunching Melenudos while it is already running (even on an automatic fallback port) opens the running instance instead of spawning a duplicate server.

### Using Your Own Custom Domain & HTTPS
You can enter your custom domain (e.g., `music.yourdomain.com`), HTTP port, and HTTPS mode either:
1. During the initial web setup wizard (`/instalacion`),
2. Inside the **Server Control Panel (`/_control`)** (macOS / Windows / Linux), or
3. Anytime later in **Administration (`/admin`)** or via CLI (`melenudos --domain music.yourdomain.com --port 8080`).

When exposing Melenudos publicly over HTTPS on your own domain, point your reverse proxy (**Nginx**, **Caddy**, **Traefik**, or **Cloudflare Tunnel**) to `http://127.0.0.1:<active-port>` and enable **HTTPS active via Reverse Proxy** so Melenudos generates canonical `https://` links and Playflow URLs.

---

## 5. Building from Source

To reproduce all platform builds locally (requires Go 1.24+, Composer, and macOS `swiftc`/`hdiutil` for the macOS DMG):

```bash
./desktop/build/build-all.sh 1.0.0
```

All release artifacts and `SHA256SUMS.txt` are generated cleanly in `dist/`.
