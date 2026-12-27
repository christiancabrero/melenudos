<p align="center">
  <img src="../assets/melenudos-icon-flat.png" alt="Melenudos 官方图标" width="128" height="128">
</p>

<h1 align="center">Melenudos</h1>

<p align="center">
  <strong>私有自托管音乐流媒体服务器、无损 FLAC/MP3 音乐库与 Playflow 实时同步听歌平台</strong><br>
  同时提供 <strong>跨平台原生桌面与本地服务器应用</strong>（macOS · Windows · Linux）与 <strong>Unix/Linux 手动服务器版</strong>。
</p>

<p align="center">
  <a href="../../README.md">🇬🇧 English</a> ·
  <a href="README.es.md">🇪🇸 Español</a> ·
  <a href="README.fr.md">🇫🇷 Français</a> ·
  <a href="README.ja.md">🇯🇵 日本語</a> ·
  <a href="README.zh.md"><strong>🇨🇳 中文</strong></a>
</p>

---

## 项目简介

**Melenudos** **100% 从零独立构建**，不依赖 Navidrome、Plex、Jellyfin、Node.js 或 Electron。它将 **Spotify 风格的现代视觉浏览体验** 与 **Cog 风格的发烧友技术参数表格**（编码格式、比特率、采样率、位深、无损标识）合二为一，支持 HTTP `206 Partial Content` 断点拖拽、原生 **Media Session API** 系统媒体控制（Android/iOS 锁屏与通知栏控制、硬件媒体键、蓝牙耳机、封面与实时进度同步）、FFmpeg 按需转码、歌单、收藏、1–5 星评分以及基于 SSE 的 **Playflow 实时同步听歌房与聊天室**。

---

## 界面截图

<table>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/01-control-panel.png" alt="Melenudos 本地服务器控制面板"><br>
      <sub><strong>原生服务器控制面板（<code>/_control</code>）</strong> — 仅限本机访问的多语言控制台（EN/ES/FR/JP/CN），支持 PHP Web/SSE 进程池、零配置嵌入式 SQLite 或外部 MariaDB、局域网共享与一键扫描。</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/02-visual-library.png" alt="Melenudos 视觉音乐库视图"><br>
      <sub><strong>视觉音乐库（Spotify 风格）</strong> — 专辑与艺人封面网格、流派筛选标签、FLAC/MP3 徽章与跨页面不中断的底部 HTML5 播放器。</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/03-technical-cog.png" alt="Melenudos Cog 技术参数表格"><br>
      <sub><strong>发烧友技术视图（Cog 风格）</strong> — 多维过滤、20+ 可定制技术列、即时收藏与五星评分及完整元数据检查器。</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/04-playflow-room.png" alt="Melenudos Playflow 实时同步听歌房"><br>
      <sub><strong>Playflow 实时同步听歌房</strong> — 基于 SSE 与 RTT 时钟校准的低延迟同步、平滑漂移微调、可拖拽共享队列及内置实时聊天。</sub>
    </td>
  </tr>
</table>

---

## 版本对比

| 特性 | 原生桌面与本地服务器应用 | Unix / Linux 手动服务器版 |
|---|---|---|
| **支持平台** | **macOS**（Apple Silicon + Intel 通用版）、**Windows**（`amd64`/`arm64`）、**Linux**（`amd64`/`arm64`） | Linux（Ubuntu / Debian / 树莓派）与 macOS |
| **安装方式** | `.dmg`（macOS）· `.zip` + `install.bat`（Windows）· `.deb` / `.tar.gz`（Linux） | `scripts/install/` 或手动部署 Nginx + PHP-FPM + MariaDB |
| **Web 服务器** | Go 原生 HTTP 服务器（静态文件 + `X-Accel-Redirect` 206 分段流 + Web/SSE 独立 PHP 进程池） | Nginx + PHP-FPM |
| **数据库引擎** | 默认 **嵌入式 SQLite（WAL 模式）** 零配置 · 可选外部 MariaDB | 默认 **MariaDB / MySQL** · 可选 SQLite |
| **系统集成** | 官方图标、macOS 菜单栏与原生窗口、Windows 系统托盘（无黑框）、Linux `.desktop` 启动器 | 系统后台服务（`systemd` / `launchd`） |

---

## 快速安装

前往 **[GitHub Releases](https://github.com/christiancabrero/melenudos/releases/latest)** 下载对应操作系统的安装包：

- **运行依赖：** PHP 8.2+（`pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `openssl`）及可选 FFmpeg（用于按需转码）。
  - macOS：`brew install php ffmpeg`
  - Debian / Ubuntu / 树莓派：`sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg`
  - Windows：`winget install PHP.PHP.8.4` 与 `winget install Gyan.FFmpeg`
- **macOS：** 打开 `Melenudos-1.0.2-macos-universal.dmg`，将 **Melenudos.app** 拖入 *应用程序* 启动。
- **Windows：** 解压 `Melenudos-1.0.2-windows-amd64.zip`，双击 **`install.bat`**（无需管理员权限）或直接运行便携版 **`Melenudos.exe`**。
- **Linux：** 执行 `sudo apt install ./melenudos_1.0.2_amd64.deb` 后运行 `melenudos`（无界面服务器模式：`melenudos --headless --host 0.0.0.0 --port 8080`）。
- 完整文档：[`docs/DESKTOP-APP.md`](../DESKTOP-APP.md) · [`docs/setup/INSTALL-MANUAL.md`](../setup/INSTALL-MANUAL.md)
