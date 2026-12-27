<p align="center">
  <img src="../assets/melenudos-icon-flat.png" alt="Logo oficial de Melenudos" width="128" height="128">
</p>

<h1 align="center">Melenudos</h1>

<p align="center">
  <strong>Servidor de música privado y autoalojado, biblioteca lossless FLAC/MP3 y escucha compartida Playflow en tiempo real</strong><br>
  Disponible como <strong>App Nativa de Escritorio y Servidor Local</strong> (macOS · Windows · Linux) y como <strong>Servidor Manual Unix/Linux</strong>.
</p>

<p align="center">
  <a href="../../README.md">🇬🇧 English</a> ·
  <a href="README.es.md"><strong>🇪🇸 Español</strong></a> ·
  <a href="README.fr.md">🇫🇷 Français</a> ·
  <a href="README.ja.md">🇯🇵 日本語</a> ·
  <a href="README.zh.md">🇨🇳 中文</a>
</p>

---

## ¿Qué es Melenudos?

**Melenudos** está desarrollado **100 % desde cero** sin Navidrome, Plex, Jellyfin, Node.js ni Electron. Combina una **interfaz visual moderna tipo Spotify** con una **tabla técnica audiófila estilo Cog** (códec, bitrate, frecuencia de muestreo, profundidad de bits, formato lossless), reproductor HTML5 persistente con streaming `206 Partial Content`, integración nativa con **Media Session API** (controles en pantalla de bloqueo de Android/iOS, notificaciones del SO, teclas multimedia y auriculares Bluetooth con progreso y carátula en vivo), transcodificación FFmpeg bajo demanda, listas personalizadas, favoritos, estrellas 1–5 y **Playflow** (salas de escucha sincronizada en directo mediante SSE con chat).

---

## Capturas de Pantalla

<table>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/01-control-panel.png" alt="Panel de Control del Servidor Local de Melenudos"><br>
      <sub><strong>Panel de Control Nativo (<code>/_control</code>)</strong> — Panel accesible solo desde localhost en EN/ES/FR/JP/CN con pools PHP Web/SSE, SQLite embebido o MariaDB, acceso en red local (LAN) y escaneo de biblioteca en un clic.</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/02-visual-library.png" alt="Vista Visual de la Biblioteca de Melenudos"><br>
      <sub><strong>Biblioteca Visual (estilo Spotify)</strong> — Parrilla de portadas de álbumes y artistas, filtros de género, insignias FLAC/MP3 y reproductor inferior continuo sin cortes.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/03-technical-cog.png" alt="Tabla Técnica Cog de Melenudos"><br>
      <sub><strong>Vista Técnica Audiófila (estilo Cog)</strong> — Filtrado avanzado, más de 20 columnas configurables, favoritos, valoración por estrellas e inspector de metadatos.</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/04-playflow-room.png" alt="Sala en Vivo Playflow de Melenudos"><br>
      <sub><strong>Sala en Vivo Playflow</strong> — Sincronización SSE en tiempo real con calibración RTT, corrección suave de deriva, cola compartida reordenable y chat integrado.</sub>
    </td>
  </tr>
</table>

---

## Comparativa de Ediciones

| Característica | App Nativa de Escritorio y Servidor Local | Servidor Manual Unix / Linux |
|---|---|---|
| **Sistemas** | **macOS** (Universal Apple Silicon + Intel), **Windows** (`amd64`/`arm64`), **Linux** (`amd64`/`arm64`) | Linux (Ubuntu / Debian / Raspberry Pi) y macOS |
| **Instalación** | `.dmg` / `.zip` (macOS) · `.zip` + `install.bat` (Windows) · `.deb` / `.tar.gz` (Linux) | `scripts/install/` o configuración manual Nginx + PHP-FPM + MariaDB |
| **Servidor web** | Binario nativo Go (activos estáticos + `X-Accel-Redirect` 206 Range + pools PHP Web y SSE) | Nginx + PHP-FPM (`melenudos-web` + `melenudos-sse`) |
| **Base de datos** | **SQLite embebido (WAL)** sin configuración · MariaDB externo opcional | **MariaDB / MySQL** por defecto · SQLite opcional |
| **Integración SO** | Icono oficial, Barra de Menú + ventana Cocoa en macOS, System Tray en Windows (sin consola), `.desktop` en Linux | Servicios de sistema (`systemd` / `launchd`) |
| **Configuración** | Panel de Control local (`http://127.0.0.1:8080/_control`) | `.env` + CLI + `/admin` |

Más información técnica en [`docs/DESKTOP-APP.md`](../DESKTOP-APP.md).

---

## Instalación Rápida

### Opción 1 · App Nativa (macOS, Windows, Linux)
Descarga la última versión desde **[Releases de GitHub](https://github.com/christiancabrero/melenudos/releases/latest)**.

- **Requisitos previos:** PHP 8.2+ (`pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `openssl`) y FFmpeg opcional para transcodificación.
  - **macOS:** `brew install php ffmpeg`
  - **Ubuntu / Debian / Raspberry Pi:** `sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg`
  - **Windows:** `winget install PHP.PHP.8.4` y `winget install Gyan.FFmpeg`

- **macOS:** Abre `Melenudos-1.0.2-macos-universal.dmg`, arrastra **Melenudos.app** a *Aplicaciones* y ábrela *(en el primer inicio: clic derecho → Abrir o `xattr -dr com.apple.quarantine /Applications/Melenudos.app`)*.
- **Windows:** Extrae `Melenudos-1.0.2-windows-amd64.zip` (o `arm64`) y haz doble clic en **`install.bat`** (sin permisos de administrador) o ejecuta **`Melenudos.exe`** en modo portátil.
- **Linux:** Instala `sudo apt install ./melenudos_1.0.2_amd64.deb` o descomprime `.tar.gz` y ejecuta `./install.sh`. Modo servidor sin entorno gráfico: `melenudos --headless --host 0.0.0.0 --port 8080 --library /media/musica`.

### Opción 2 · Servidor Manual Unix / Linux / macOS
```bash
git clone https://github.com/christiancabrero/melenudos.git && cd melenudos
composer install --no-dev --optimize-autoloader
scripts/install/01-install-deps-macos.sh   # Para Linux ver docs/setup/INSTALL-MANUAL.md
scripts/install/02-configure.sh
scripts/install/03-services.sh start
scripts/install/04-database.sh
php scripts/install/migrate.php up
scripts/install/check-env.sh
```

---

## Privacidad y Seguridad

- Tu carpeta musical se abre **estrictamente en modo solo lectura**: Melenudos nunca altera ni elimina tus archivos.
- 100 % autoalojado, sin telemetría ni claves API externas obligatorias.
- Contraseñas Argon2id, consultas preparadas PDO, CSP estricta sin inline, CSRF, HTTPS/HSTS activable desde `/admin` y Panel de Control `/_control` limitado exclusivamente a `127.0.0.1`/`::1`.
