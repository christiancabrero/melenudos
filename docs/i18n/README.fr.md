<p align="center">
  <img src="../assets/melenudos-icon-flat.png" alt="Logo officiel Melenudos" width="128" height="128">
</p>

<h1 align="center">Melenudos</h1>

<p align="center">
  <strong>Serveur musical privé auto-hébergé, bibliothèque lossless FLAC/MP3 et écoute partagée Playflow en temps réel</strong><br>
  Disponible en <strong>Application Native &amp; Serveur Local</strong> (macOS · Windows · Linux) et en <strong>Serveur Manuel Unix/Linux</strong>.
</p>

<p align="center">
  <a href="../../README.md">🇬🇧 English</a> ·
  <a href="README.es.md">🇪🇸 Español</a> ·
  <a href="README.fr.md"><strong>🇫🇷 Français</strong></a> ·
  <a href="README.ja.md">🇯🇵 日本語</a> ·
  <a href="README.zh.md">🇨🇳 中文</a>
</p>

---

## Présentation

**Melenudos** est développé **100 % depuis zéro** (sans Navidrome, Plex, Jellyfin, Node.js ni Electron). Il réunit une **interface visuelle moderne type Spotify** et une **table technique audiophile style Cog** (codec, débit, fréquence d'échantillonnage, profondeur de bits), un lecteur HTML5 continu avec streaming `206 Partial Content`, l'intégration native **Media Session API** (contrôles écran verrouillé Android/iOS, touches multimédia, casques Bluetooth, pochette et barre de progression synchronisées), transcodage FFmpeg à la volée, playlists, favoris, notes 1–5 étoiles et **Playflow** (salons d'écoute synchronisée par SSE avec chat en direct).

---

## Captures d'écran

<table>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/01-control-panel.png" alt="Panneau de contrôle local Melenudos"><br>
      <sub><strong>Panneau de Contrôle Local (<code>/_control</code>)</strong> — Interface localhost multilingue (EN/ES/FR/JP/CN) pour gérer le dossier musical, le port, le partage LAN, SQLite/MariaDB et le scanner.</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/02-visual-library.png" alt="Bibliothèque visuelle Melenudos"><br>
      <sub><strong>Bibliothèque Visuelle (style Spotify)</strong> — Pochettes d'albums et d'artistes, filtres par genre, badges FLAC/MP3 et lecteur audio persistant.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/03-technical-cog.png" alt="Table technique Cog Melenudos"><br>
      <sub><strong>Vue Technique Audiophile (style Cog)</strong> — Filtrage multicritère, plus de 20 colonnes configurables, favoris, notes par étoiles et inspecteur de métadonnées.</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/04-playflow-room.png" alt="Salon d'écoute Playflow en direct"><br>
      <sub><strong>Salon Playflow en Temps Réel</strong> — Synchronisation SSE avec calibration d'horloge RTT, correction douce de dérive, file partagée réordonnable et chat intégré.</sub>
    </td>
  </tr>
</table>

---

## Comparatif des Éditions

| Critère | App Native & Serveur Local | Serveur Manuel Unix / Linux |
|---|---|---|
| **Plateformes** | **macOS** (Universal arm64/x86_64), **Windows** (`amd64`/`arm64`), **Linux** (`amd64`/`arm64`) | Linux (Ubuntu / Debian / Raspberry Pi) & macOS |
| **Installation** | `.dmg` (macOS) · `.zip` + `install.bat` (Windows) · `.deb` / `.tar.gz` (Linux) | `scripts/install/` ou Nginx + PHP-FPM + MariaDB |
| **Serveur Web** | Serveur Go natif (statiques + `X-Accel-Redirect` Range 206 + pools PHP Web & SSE) | Nginx + PHP-FPM |
| **Base de données** | **SQLite embarqué (WAL)** sans configuration · MariaDB externe en option | **MariaDB / MySQL** par défaut · SQLite en option |
| **Intégration OS** | Icône officielle, barre de menus macOS + fenêtre Cocoa, barre système Windows, `.desktop` Linux | Services système (`systemd` / `launchd`) |

---

## Installation Rapide

Téléchargez les paquets depuis **[GitHub Releases](https://github.com/christiancabrero/melenudos/releases/latest)**.

- **Prérequis :** PHP 8.2+ (`pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `openssl`) et FFmpeg (optionnel).
  - macOS : `brew install php ffmpeg`
  - Debian / Ubuntu : `sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg`
  - Windows : `winget install PHP.PHP.8.4` et `winget install Gyan.FFmpeg`
- **macOS :** Ouvrez `Melenudos-1.0.2-macos-universal.dmg` et glissez **Melenudos.app** dans *Applications*.
- **Windows :** Extrayez `Melenudos-1.0.2-windows-amd64.zip` et lancez **`install.bat`** (ou **`Melenudos.exe`** en mode portable).
- **Linux :** `sudo apt install ./melenudos_1.0.2_amd64.deb` puis `melenudos` (ou `melenudos --headless --host 0.0.0.0 --port 8080`).
- **Serveur Manuel Unix/Linux :** Consultez [`docs/setup/INSTALL-MANUAL.md`](../setup/INSTALL-MANUAL.md) et [`docs/DESKTOP-APP.md`](../DESKTOP-APP.md).
