<p align="center">
  <img src="../assets/melenudos-icon-flat.png" alt="Melenudos 公式ロゴ" width="128" height="128">
</p>

<h1 align="center">Melenudos</h1>

<p align="center">
  <strong>プライベート・セルフホスト型音楽ストリーミングサーバー、ロスレス FLAC/MP3 ライブラリ、リアルタイム同時再生 Playflow</strong><br>
  <strong>ネイティブデスクトップ＆ローカルサーバーアプリ</strong>（macOS · Windows · Linux）と <strong>Unix/Linux 手動サーバー版</strong> の2種類を提供。
</p>

<p align="center">
  <a href="../../README.md">🇬🇧 English</a> ·
  <a href="README.es.md">🇪🇸 Español</a> ·
  <a href="README.fr.md">🇫🇷 Français</a> ·
  <a href="README.ja.md"><strong>🇯🇵 日本語</strong></a> ·
  <a href="README.zh.md">🇨🇳 中文</a>
</p>

---

## Melenudos について

**Melenudos** は Navidrome・Plex・Jellyfin・Node.js・Electron に依存せず **ゼロから独自開発** された音楽プラットフォームです。**Spotify 風のビジュアルライブラリ** と **Cog 風のオーディオファイル向け技術テーブル**（コーデック、ビットレート、サンプルレート、ビット深度）を融合し、HTTP `206 Partial Content` レンジシーク対応の持続型 HTML5 プレーヤー、ネイティブ **Media Session API** 連携（Android/iOS ロック画面・通知コントロール、メディアキー、Bluetooth ヘッドセット、アートワーク＆再生位置同期）、FFmpeg オンデマンド変換、プレイリスト、星評価、そして SSE によるリアルタイム同時リスニング機能 **Playflow** を備えています。

---

## スクリーンショット

<table>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/01-control-panel.png" alt="Melenudos ローカルサーバー コントロールパネル"><br>
      <sub><strong>ローカルサーバー・コントロールパネル（<code>/_control</code>）</strong> — ローカルホスト限定の管理画面（EN/ES/FR/JP/CN 対応）。音楽フォルダ、ポート、LAN 公開、SQLite/MariaDB、ワンクリックスキャンを管理。</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/02-visual-library.png" alt="Melenudos ビジュアルライブラリ画面"><br>
      <sub><strong>ビジュアルライブラリ（Spotify 風）</strong> — アルバム・アーティストのアートワーク表示、ジャンルフィルタ、FLAC/MP3 バッジ、途切れない常駐オーディオプレーヤー。</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="../assets/screenshots/03-technical-cog.png" alt="Melenudos Cog 技術テーブル画面"><br>
      <sub><strong>テクニカルビュー（Cog 風）</strong> — 20 以上のカスタマイズ可能な技術列、高度なフィルタリング、お気に入り・5 段階評価、メタデータ詳細モーダル。</sub>
    </td>
    <td width="50%" align="center">
      <img src="../assets/screenshots/04-playflow-room.png" alt="Melenudos Playflow リアルタイム共有ルーム"><br>
      <sub><strong>Playflow リアルタイム共有リスニング</strong> — RTT クロック較正による SSE 同期再生、滑らかなドリフト補正、ドラッグ＆ドロップ対応の共有キューとライブチャット。</sub>
    </td>
  </tr>
</table>

---

## エディション比較

| 項目 | ネイティブデスクトップ＆ローカルサーバー版 | Unix / Linux 手動サーバー版 |
|---|---|---|
| **対応 OS** | **macOS**（Apple Silicon + Intel Universal）、**Windows**（`amd64`/`arm64`）、**Linux**（`amd64`/`arm64`） | Linux（Ubuntu / Debian / Raspberry Pi）・macOS |
| **導入方法** | `.dmg`（macOS）· `.zip` + `install.bat`（Windows）· `.deb` / `.tar.gz`（Linux） | `scripts/install/` または Nginx + PHP-FPM + MariaDB 手動構築 |
| **Web サーバー** | Go 製ネイティブ HTTP サーバー（静的配信 + `X-Accel-Redirect` Range 206 + Web/SSE PHP ワーカープール） | Nginx + PHP-FPM |
| **データベース** | **組み込み SQLite（WAL）**（設定不要）· 外部 MariaDB 切替可 | **MariaDB / MySQL**（標準）· SQLite 対応 |
| **OS 統合** | 公式アイコン、macOS メニューバー＆Cocoa ウィンドウ、Windows システムトレイ（コンソール非表示）、Linux `.desktop` | システムサービス（`systemd` / `launchd`） |

---

## クイックインストール

**[GitHub Releases](https://github.com/christiancabrero/melenudos/releases/latest)** からお使いの OS 向けパッケージをダウンロードしてください。

- **動作要件:** PHP 8.2 以上（`pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `openssl`）および FFmpeg（変換機能用・任意）。
  - macOS: `brew install php ffmpeg`
  - Debian / Ubuntu / Raspberry Pi: `sudo apt install -y php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg`
  - Windows: `winget install PHP.PHP.8.4` / `winget install Gyan.FFmpeg`
- **macOS:** `Melenudos-1.0.2-macos-universal.dmg` を開き、**Melenudos.app** を *アプリケーション* にドラッグして起動します。
- **Windows:** `Melenudos-1.0.2-windows-amd64.zip` を展開し、**`install.bat`** をダブルクリック（管理者権限不要）するか、**`Melenudos.exe`** をポータブル実行します。
- **Linux:** `sudo apt install ./melenudos_1.0.2_amd64.deb` 後に `melenudos` を実行（ヘッドレスモード: `melenudos --headless --host 0.0.0.0 --port 8080`）。
- 詳細ドキュメント: [`docs/DESKTOP-APP.md`](../DESKTOP-APP.md) · [`docs/setup/INSTALL-MANUAL.md`](../setup/INSTALL-MANUAL.md)
