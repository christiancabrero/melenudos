package main

import "strings"

// renderControlHTML devuelve el Panel de Control local (/_control) embebido en el binario Go,
// con selector de idioma EN/ES/FR/JP/CN, diagnóstico de PHP/FFmpeg, configuración de biblioteca y logs en vivo.
func renderControlHTML(token string) string {
	return strings.ReplaceAll(controlHTMLTemplate, "__CONTROL_TOKEN__", token)
}

const controlHTMLTemplate = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Melenudos · Local Server Control Panel</title>
<link rel="icon" type="image/svg+xml" href="/assets/images/melenudos-icon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/images/favicon-32x32.png">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/images/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<style>
:root {
  --bg: #0b0d10;
  --surface: #14181f;
  --surface-2: #1c222c;
  --border: #2a3240;
  --fg: #edf1f7;
  --muted: #9aa4b2;
  --accent: #eb5e28;
  --accent-hover: #ff733b;
  --ok: #22c55e;
  --warn: #f59e0b;
  --bad: #ef4444;
  --radius: 12px;
}
* { box-sizing: border-box; }
body {
  margin: 0;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
  background: var(--bg);
  color: var(--fg);
  line-height: 1.5;
  padding: 24px 16px 48px;
}
.wrap { max-width: 980px; margin: 0 auto; display: grid; gap: 18px; }
header {
  display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;
  background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 18px 20px;
}
.brand { display: flex; align-items: center; gap: 14px; }
.brand-badge {
  width: 46px; height: 46px; border-radius: 11px;
  display: block; object-fit: contain;
}
.brand h1 { margin: 0; font-size: 1.3rem; letter-spacing: -.01em; }
.brand small { color: var(--muted); display: block; font-size: .84rem; }
.header-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.pill {
  display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px;
  font-size: .82rem; font-weight: 600; background: var(--surface-2); border: 1px solid var(--border);
}
.dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ok); }
.dot.warn { background: var(--warn); }
.dot.bad { background: var(--bad); }
.grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 18px; }
.card {
  background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 18px 20px; display: grid; gap: 14px; align-content: start;
}
.card h2 { margin: 0; font-size: 1.05rem; }
.muted { color: var(--muted); font-size: .88rem; }
.kv-list { display: grid; gap: 8px; font-size: .9rem; }
.kv { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 7px 10px; background: var(--surface-2); border-radius: 8px; }
.kv code { color: #ffb085; font-size: .84rem; word-break: break-all; }
.btn {
  border: 0; border-radius: 8px; padding: 9px 14px; font-weight: 600; font-size: .88rem; cursor: pointer;
  background: var(--accent); color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
}
.btn:hover { background: var(--accent-hover); }
.btn-ghost { background: var(--surface-2); color: var(--fg); border: 1px solid var(--border); }
.btn-ghost:hover { border-color: var(--accent); background: #222936; }
.btn-danger { background: rgba(239,68,68,.16); color: #fca5a5; border: 1px solid rgba(239,68,68,.35); }
.btn-danger:hover { background: rgba(239,68,68,.28); }
.btn-sm { padding: 6px 10px; font-size: .8rem; }
.btn-row { display: flex; flex-wrap: wrap; gap: 8px; }
form { display: grid; gap: 12px; }
label { display: grid; gap: 5px; font-size: .86rem; font-weight: 600; }
input[type="text"], input[type="number"], input[type="password"], select {
  width: 100%; padding: 9px 11px; border-radius: 8px; border: 1px solid var(--border);
  background: var(--bg); color: var(--fg); font-size: .9rem;
}
input:focus, select:focus { outline: 2px solid var(--accent); border-color: var(--accent); }
.row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.check-row { display: flex; align-items: center; gap: 8px; font-weight: 500; }
.check-row input { width: auto; }
.alert {
  padding: 12px 14px; border-radius: 8px; border-left: 4px solid var(--warn);
  background: rgba(245,158,11,.10); font-size: .88rem;
}
.alert.ok { border-left-color: var(--ok); background: rgba(34,197,94,.10); }
.alert.bad { border-left-color: var(--bad); background: rgba(239,68,68,.12); }
.alert-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.port-hint {
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
  font-size: .8rem; font-weight: 500; margin-top: 2px; min-height: 22px;
}
.port-hint.ok { color: #86efac; }
.port-hint.warn { color: #fcd34d; }
.port-hint.bad { color: #fca5a5; }
.hint-box {
  font-size: .8rem; color: var(--muted); background: var(--surface-2);
  border: 1px solid var(--border); border-radius: 8px; padding: 8px 10px;
}
.hint-box code { color: #ffb085; }
pre.logs {
  margin: 0; background: #07090c; border: 1px solid var(--border); border-radius: 8px;
  padding: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: .78rem; color: #cbd5e1; max-height: 260px; overflow: auto; white-space: pre-wrap; word-break: break-word;
}
.hidden { display: none !important; }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand">
      <img class="brand-badge" src="/assets/images/melenudos-icon.svg" alt="Melenudos">
      <div>
        <h1 data-i18n="title">Melenudos · Local Server</h1>
        <small id="meta-line">v1.0.0</small>
      </div>
    </div>
    <div class="header-actions">
      <span class="pill"><span class="dot" id="status-dot"></span><span id="status-text">Running</span></span>
      <select id="lang-select" aria-label="Language" style="width:auto;padding:6px 10px;font-size:.82rem;">
        <option value="en">EN</option>
        <option value="es">ES</option>
        <option value="fr">FR</option>
        <option value="ja">日本語</option>
        <option value="zh">中文</option>
      </select>
      <a class="btn" id="btn-open-app" href="/" target="_self" data-i18n="openApp">Open Melenudos</a>
    </div>
  </header>

  <div id="banner" class="alert hidden"></div>
  <div id="port-conflict-banner" class="alert hidden"></div>

  <div class="grid-2">
    <section class="card">
      <h2 data-i18n="serverStatus">Server &amp; Network</h2>
      <div class="kv-list">
        <div class="kv"><span data-i18n="localUrl">Local URL</span><code id="kv-local">—</code></div>
        <div class="kv"><span data-i18n="lanUrl">LAN URL</span><code id="kv-lan">—</code></div>
        <div class="kv"><span data-i18n="publicUrl">Public Domain URL</span><code id="kv-public">—</code></div>
        <div class="kv"><span data-i18n="workers">PHP Pools</span><code id="kv-workers">—</code></div>
        <div class="kv"><span data-i18n="phpRuntime">PHP Runtime</span><code id="kv-php">—</code></div>
        <div class="kv"><span data-i18n="ffmpegRuntime">FFmpeg</span><code id="kv-ffmpeg">—</code></div>
        <div class="kv"><span data-i18n="dataDir">Data Directory</span><code id="kv-data">—</code></div>
      </div>
      <div class="btn-row">
        <button class="btn btn-sm" id="btn-scan-inc" data-i18n="scanInc">Scan Library</button>
        <button class="btn btn-ghost btn-sm" id="btn-scan-full" data-i18n="scanFull">Full Rescan</button>
        <button class="btn btn-ghost btn-sm" id="btn-restart" data-i18n="restart">Restart Server</button>
        <button class="btn btn-danger btn-sm" id="btn-quit" data-i18n="quit">Stop &amp; Quit</button>
      </div>
      <div class="muted" id="scan-status"></div>
    </section>

    <section class="card">
      <h2 data-i18n="settings">Server Configuration</h2>
      <form id="cfg-form">
        <label>
          <span data-i18n="libraryPath">Music Library Folder (read-only)</span>
          <input type="text" id="f-library" required placeholder="/Users/you/Music or C:\Users\you\Music">
        </label>
        <div class="row-2">
          <label>
            <span data-i18n="port">HTTP Port</span>
            <input type="number" id="f-port" min="80" max="65535" value="8080">
            <div id="port-check-status" class="port-hint"></div>
          </label>
          <label>
            <span data-i18n="networkMode">Network Binding</span>
            <select id="f-host">
              <option value="127.0.0.1">Localhost only (127.0.0.1)</option>
              <option value="0.0.0.0">Share on LAN (0.0.0.0)</option>
            </select>
          </label>
        </div>
        <label>
          <span data-i18n="customDomain">Custom Domain (optional)</span>
          <input type="text" id="f-domain" placeholder="music.yourdomain.com">
        </label>
        <label class="check-row">
          <input type="checkbox" id="f-https">
          <span data-i18n="useHttps">HTTPS active via Reverse Proxy (Nginx / Caddy / Cloudflare Tunnel)</span>
        </label>
        <div id="domain-proxy-hint" class="hint-box hidden"></div>
        <label>
          <span data-i18n="dbMode">Database Engine</span>
          <select id="f-dbdriver">
            <option value="sqlite">Embedded SQLite (Zero-config · Recommended)</option>
            <option value="mysql">External MariaDB / MySQL</option>
          </select>
        </label>
        <div id="mysql-fields" class="hidden" style="display:grid;gap:8px;">
          <div class="row-2">
            <label>DB Host <input type="text" id="f-dbhost" value="127.0.0.1"></label>
            <label>DB Port <input type="number" id="f-dbport" value="3306"></label>
          </div>
          <div class="row-2">
            <label>DB Name <input type="text" id="f-dbname" value="melenudos"></label>
            <label>DB User <input type="text" id="f-dbuser" value="melenudos"></label>
          </div>
          <label>DB Password <input type="password" id="f-dbpass" placeholder="********"></label>
        </div>
        <div class="row-2">
          <label>
            <span data-i18n="customPhp">Custom PHP Path (optional)</span>
            <input type="text" id="f-phpbin" placeholder="Auto-detected">
          </label>
          <label>
            <span data-i18n="customFfmpeg">Custom FFmpeg Path (optional)</span>
            <input type="text" id="f-ffmpegbin" placeholder="Auto-detected">
          </label>
        </div>
        <div class="btn-row">
          <button type="submit" class="btn" data-i18n="saveRestart">Save &amp; Restart Server</button>
        </div>
      </form>
    </section>
  </div>

  <section class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;">
      <h2 data-i18n="liveLogs">Live Server Logs</h2>
      <button class="btn btn-ghost btn-sm" id="btn-refresh" data-i18n="refresh">Refresh</button>
    </div>
    <pre class="logs" id="logs-box">Loading...</pre>
  </section>
</div>

<script>
const TOKEN = "__CONTROL_TOKEN__";
const I18N = {
  en: {
    title: "Melenudos · Local Server", openApp: "Open Melenudos", serverStatus: "Server & Network",
    localUrl: "Local URL", lanUrl: "LAN URL", publicUrl: "Public Domain URL", workers: "PHP Pools", phpRuntime: "PHP Runtime",
    ffmpegRuntime: "FFmpeg", dataDir: "Data Directory", scanInc: "Scan Library", scanFull: "Full Rescan",
    restart: "Restart Server", quit: "Stop & Quit", settings: "Server Configuration",
    libraryPath: "Music Library Folder (read-only)", port: "HTTP Port", networkMode: "Network Binding",
    customDomain: "Custom Domain (optional)", useHttps: "HTTPS active via Reverse Proxy (Nginx / Caddy / Cloudflare Tunnel)",
    dbMode: "Database Engine", customPhp: "Custom PHP Path (optional)", customFfmpeg: "Custom FFmpeg Path (optional)",
    saveRestart: "Save & Restart Server", liveLogs: "Live Server Logs", refresh: "Refresh",
    portAvail: "✓ Port is available", portCurrent: "✓ Active Melenudos port", portBusy: "✕ Port is in use",
    portPriv: "⚠ Ports <1024 usually need admin/root or a reverse proxy", usePort: "Use",
    notConfigured: "Not configured (local/LAN only)",
    proxyHint: "Reverse proxy target: point your domain to"
  },
  es: {
    title: "Melenudos · Servidor Local", openApp: "Abrir Melenudos", serverStatus: "Servidor y Red",
    localUrl: "URL Local", lanUrl: "URL Red Local (LAN)", publicUrl: "Dominio Público", workers: "Pools PHP", phpRuntime: "Motor PHP",
    ffmpegRuntime: "FFmpeg", dataDir: "Carpeta de Datos", scanInc: "Escanear Biblioteca", scanFull: "Reescaneo Completo",
    restart: "Reiniciar Servidor", quit: "Detener y Salir", settings: "Configuración del Servidor",
    libraryPath: "Carpeta de Música (solo lectura)", port: "Puerto HTTP", networkMode: "Acceso de Red",
    customDomain: "Dominio Personalizado (opcional)", useHttps: "HTTPS activo vía Proxy Inverso (Nginx / Caddy / Cloudflare Tunnel)",
    dbMode: "Base de Datos", customPhp: "Ruta PHP personalizada (opcional)", customFfmpeg: "Ruta FFmpeg personalizada (opcional)",
    saveRestart: "Guardar y Reiniciar", liveLogs: "Logs en Vivo", refresh: "Actualizar",
    portAvail: "✓ Puerto disponible", portCurrent: "✓ Puerto activo de Melenudos", portBusy: "✕ Puerto ocupado",
    portPriv: "⚠ Los puertos <1024 suelen requerir permisos de administrador o proxy inverso", usePort: "Usar",
    notConfigured: "No configurado (solo local/LAN)",
    proxyHint: "Destino del proxy inverso: apunta tu dominio hacia"
  },
  fr: {
    title: "Melenudos · Serveur Local", openApp: "Ouvrir Melenudos", serverStatus: "Serveur et Réseau",
    localUrl: "URL Locale", lanUrl: "URL Réseau Local", publicUrl: "Domaine Public", workers: "Pools PHP", phpRuntime: "Moteur PHP",
    ffmpegRuntime: "FFmpeg", dataDir: "Dossier de Données", scanInc: "Scanner la Bibliothèque", scanFull: "Rescan Complet",
    restart: "Redémarrer", quit: "Arrêter et Quitter", settings: "Configuration du Serveur",
    libraryPath: "Dossier Musique (lecture seule)", port: "Port HTTP", networkMode: "Accès Réseau",
    customDomain: "Domaine Personnalisé (optionnel)", useHttps: "HTTPS actif via Reverse Proxy (Nginx / Caddy / Cloudflare Tunnel)",
    dbMode: "Base de Données", customPhp: "Chemin PHP (optionnel)", customFfmpeg: "Chemin FFmpeg (optionnel)",
    saveRestart: "Enregistrer et Redémarrer", liveLogs: "Journaux en Direct", refresh: "Actualiser",
    portAvail: "✓ Port disponible", portCurrent: "✓ Port actif de Melenudos", portBusy: "✕ Port déjà utilisé",
    portPriv: "⚠ Les ports <1024 nécessitent généralement root ou un reverse proxy", usePort: "Utiliser",
    notConfigured: "Non configuré (local/LAN)",
    proxyHint: "Cible du reverse proxy : pointez votre domaine vers"
  },
  ja: {
    title: "Melenudos · ローカルサーバー", openApp: "Melenudosを開く", serverStatus: "サーバー・ネットワーク",
    localUrl: "ローカルURL", lanUrl: "LAN URL", publicUrl: "公開ドメインURL", workers: "PHPワーカー", phpRuntime: "PHPランタイム",
    ffmpegRuntime: "FFmpeg", dataDir: "データフォルダ", scanInc: "ライブラリをスキャン", scanFull: "完全再スキャン",
    restart: "再起動", quit: "停止して終了", settings: "サーバー設定",
    libraryPath: "音楽フォルダ（読み取り専用）", port: "HTTPポート", networkMode: "ネットワーク公開",
    customDomain: "カスタムドメイン（任意）", useHttps: "リバースプロキシ経由でHTTPS有効（Nginx / Caddy / Cloudflare）",
    dbMode: "データベース", customPhp: "PHPパス（任意）", customFfmpeg: "FFmpegパス（任意）",
    saveRestart: "保存して再起動", liveLogs: "サーバーログ", refresh: "更新",
    portAvail: "✓ ポート利用可能", portCurrent: "✓ 現在のMelenudosポート", portBusy: "✕ ポート使用中",
    portPriv: "⚠ 1024未満のポートには管理者権限またはリバースプロキシが必要です", usePort: "使用",
    notConfigured: "未設定（ローカル/LANのみ）",
    proxyHint: "リバースプロキシ先：ドメインを次に転送"
  },
  zh: {
    title: "Melenudos · 本地服务器", openApp: "打开 Melenudos", serverStatus: "服务器与网络",
    localUrl: "本地地址", lanUrl: "局域网地址", publicUrl: "自定义域名", workers: "PHP 进程池", phpRuntime: "PHP 运行时",
    ffmpegRuntime: "FFmpeg", dataDir: "数据目录", scanInc: "扫描音乐库", scanFull: "完整重新扫描",
    restart: "重启服务器", quit: "停止并退出", settings: "服务器配置",
    libraryPath: "音乐库目录（只读）", port: "HTTP 端口", networkMode: "网络绑定",
    customDomain: "自定义域名（可选）", useHttps: "已通过反向代理启用 HTTPS（Nginx / Caddy / Cloudflare Tunnel）",
    dbMode: "数据库引擎", customPhp: "自定义 PHP 路径（可选）", customFfmpeg: "自定义 FFmpeg 路径（可选）",
    saveRestart: "保存并重启", liveLogs: "实时日志", refresh: "刷新",
    portAvail: "✓ 端口可用", portCurrent: "✓ 当前 Melenudos 端口", portBusy: "✕ 端口已被占用",
    portPriv: "⚠ 低于 1024 的端口通常需要管理员权限或反向代理", usePort: "改用",
    notConfigured: "未配置（仅本地/局域网）",
    proxyHint: "反向代理目标：请将域名指向"
  }
};

let initialized = false;
let currentLang = "en";
let lastActivePort = 8080;
let portCheckTimer = null;

function t(k) {
  return (I18N[currentLang] && I18N[currentLang][k]) || I18N.en[k] || k;
}

function applyLang(lang) {
  currentLang = I18N[lang] ? lang : "en";
  const dict = I18N[currentLang];
  document.querySelectorAll("[data-i18n]").forEach(el => {
    const k = el.getAttribute("data-i18n");
    if (dict[k]) el.textContent = dict[k];
  });
  updateDomainHint();
}

function updateDomainHint() {
  const dom = document.getElementById("f-domain").value.trim();
  const box = document.getElementById("domain-proxy-hint");
  if (!dom) {
    box.classList.add("hidden");
    return;
  }
  const portVal = parseInt(document.getElementById("f-port").value, 10) || lastActivePort || 8080;
  box.textContent = "";
  box.append(document.createTextNode(t("proxyHint") + " "));
  const code = document.createElement("code");
  code.textContent = "http://127.0.0.1:" + portVal;
  box.append(code);
  box.classList.remove("hidden");
}

async function checkPortLive() {
  const portVal = parseInt(document.getElementById("f-port").value, 10) || 0;
  const hostVal = document.getElementById("f-host").value || "127.0.0.1";
  const el = document.getElementById("port-check-status");
  if (!portVal) {
    el.textContent = "";
    el.className = "port-hint";
    return;
  }
  try {
    const r = await fetch("/_control/api/check-port?port=" + encodeURIComponent(portVal) + "&host=" + encodeURIComponent(hostVal), { cache: "no-store" });
    if (!r.ok) return;
    const d = await r.json();
    el.textContent = "";
    if (d.status === "current") {
      el.className = "port-hint ok";
      el.textContent = t("portCurrent") + " (" + d.port + ")";
    } else if (d.available) {
      el.className = d.privileged ? "port-hint warn" : "port-hint ok";
      el.textContent = d.privileged ? (t("portAvail") + " · " + t("portPriv")) : (t("portAvail") + " (" + d.port + ")");
    } else {
      el.className = "port-hint bad";
      const msg = d.privileged ? (t("portBusy") + " · " + t("portPriv")) : (t("portBusy") + " (" + d.port + ")");
      el.append(document.createTextNode(msg));
      if (d.suggested_port) {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "btn btn-ghost btn-sm";
        btn.style.padding = "2px 8px";
        btn.style.fontSize = ".74rem";
        btn.textContent = t("usePort") + " " + d.suggested_port;
        btn.addEventListener("click", () => {
          document.getElementById("f-port").value = d.suggested_port;
          updateDomainHint();
          checkPortLive();
        });
        el.append(btn);
      }
    }
  } catch (e) {}
}

function schedulePortCheck() {
  updateDomainHint();
  clearTimeout(portCheckTimer);
  portCheckTimer = setTimeout(checkPortLive, 260);
}

function showBanner(msg, cls) {
  const b = document.getElementById("banner");
  b.className = "alert " + (cls || "");
  b.textContent = msg;
  b.classList.remove("hidden");
}

function toggleMysqlFields() {
  const drv = document.getElementById("f-dbdriver").value;
  document.getElementById("mysql-fields").classList.toggle("hidden", drv !== "mysql");
}

async function fetchStatus() {
  try {
    const r = await fetch("/_control/api/status", { cache: "no-store" });
    if (!r.ok) return;
    const d = await r.json();
    lastActivePort = d.active_port || (d.config && d.config.port) || 8080;
    document.getElementById("meta-line").textContent = "v" + d.version + " · " + d.os + "/" + d.arch;
    document.getElementById("kv-local").textContent = d.local_url;
    document.getElementById("kv-lan").textContent = d.lan_url || (d.lan_ip ? "Disabled (LAN IP: " + d.lan_ip + ")" : "Local only");
    document.getElementById("kv-public").textContent = d.public_url || t("notConfigured");
    document.getElementById("kv-workers").textContent = "Web: " + d.web_workers + " · SSE: " + d.sse_workers;
    document.getElementById("kv-data").textContent = d.data_dir;
    document.getElementById("btn-open-app").href = d.local_url + "/";

    const conflictBanner = document.getElementById("port-conflict-banner");
    if (d.port_conflict && d.port_conflict_reason) {
      conflictBanner.textContent = "";
      const row = document.createElement("div");
      row.className = "alert-row";
      const span = document.createElement("span");
      span.textContent = "⚠ " + d.port_conflict_reason;
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "btn btn-ghost btn-sm";
      btn.textContent = t("usePort") + " " + d.active_port;
      btn.addEventListener("click", () => {
        document.getElementById("f-port").value = d.active_port;
        document.getElementById("f-port").focus();
        checkPortLive();
      });
      row.append(span, btn);
      conflictBanner.append(row);
      conflictBanner.classList.remove("hidden");
    } else {
      conflictBanner.classList.add("hidden");
    }

    const phpOk = d.binaries.php_path && d.binaries.php_modules_ok;
    document.getElementById("kv-php").textContent = d.binaries.php_path
      ? ("PHP " + d.binaries.php_version + (d.binaries.php_modules_ok ? " ✓" : " (missing: " + (d.binaries.missing_modules||[]).join(", ") + ")"))
      : "Not found";
    document.getElementById("kv-ffmpeg").textContent = d.binaries.ffmpeg_path ? (d.binaries.ffmpeg_path + " ✓") : "Optional (not found)";

    const dot = document.getElementById("status-dot");
    const stText = document.getElementById("status-text");
    if (d.web_workers > 0) {
      dot.className = "dot";
      stText.textContent = "Online (" + d.uptime_seconds + "s)";
    } else {
      dot.className = "dot bad";
      stText.textContent = "Setup Required";
    }

    if (d.last_error) {
      let hint = "";
      if (!phpOk) {
        if (d.os === "windows") hint = " Install PHP 8.4+: winget install PHP.PHP.8.4 (enable pdo_sqlite, gd, mbstring, openssl in php.ini)";
        else if (d.os === "darwin") hint = " Install PHP & FFmpeg: brew install php ffmpeg";
        else hint = " Install PHP & FFmpeg: sudo apt install php-cli php-sqlite3 php-gd php-mbstring php-intl php-curl php-zip ffmpeg";
      }
      showBanner(d.last_error + hint, "bad");
    }

    document.getElementById("scan-status").textContent = d.scan_status || "";
    document.getElementById("logs-box").textContent = (d.logs || []).join("\n") || "(No logs yet)";

    if (!initialized && d.config) {
      initialized = true;
      document.getElementById("f-library").value = d.config.library_path || "";
      document.getElementById("f-port").value = d.config.port || 8080;
      document.getElementById("f-host").value = d.config.host || "127.0.0.1";
      document.getElementById("f-domain").value = d.config.domain || "";
      document.getElementById("f-https").checked = !!d.config.use_https;
      document.getElementById("f-dbdriver").value = d.config.db_driver || "sqlite";
      document.getElementById("f-dbhost").value = d.config.db_host || "127.0.0.1";
      document.getElementById("f-dbport").value = d.config.db_port || 3306;
      document.getElementById("f-dbname").value = d.config.db_name || "melenudos";
      document.getElementById("f-dbuser").value = d.config.db_user || "melenudos";
      document.getElementById("f-dbpass").value = d.config.db_pass || "";
      document.getElementById("f-phpbin").value = d.config.php_bin || "";
      document.getElementById("f-ffmpegbin").value = d.config.ffmpeg_bin || "";
      document.getElementById("lang-select").value = d.config.language || "en";
      applyLang(d.config.language || "en");
      toggleMysqlFields();
      updateDomainHint();
      checkPortLive();
    }
  } catch (e) {}
}

document.getElementById("f-dbdriver").addEventListener("change", toggleMysqlFields);
document.getElementById("f-port").addEventListener("input", schedulePortCheck);
document.getElementById("f-host").addEventListener("change", schedulePortCheck);
document.getElementById("f-domain").addEventListener("input", updateDomainHint);
document.getElementById("lang-select").addEventListener("change", e => applyLang(e.target.value));
document.getElementById("btn-refresh").addEventListener("click", fetchStatus);

document.getElementById("cfg-form").addEventListener("submit", async e => {
  e.preventDefault();
  const payload = {
    library_path: document.getElementById("f-library").value.trim(),
    port: parseInt(document.getElementById("f-port").value, 10) || 8080,
    host: document.getElementById("f-host").value,
    domain: document.getElementById("f-domain").value.trim(),
    use_https: document.getElementById("f-https").checked,
    db_driver: document.getElementById("f-dbdriver").value,
    db_host: document.getElementById("f-dbhost").value.trim(),
    db_port: parseInt(document.getElementById("f-dbport").value, 10) || 3306,
    db_name: document.getElementById("f-dbname").value.trim(),
    db_user: document.getElementById("f-dbuser").value.trim(),
    db_pass: document.getElementById("f-dbpass").value,
    php_bin: document.getElementById("f-phpbin").value.trim(),
    ffmpeg_bin: document.getElementById("f-ffmpegbin").value.trim(),
    language: document.getElementById("lang-select").value,
    auto_open: true
  };
  const r = await fetch("/_control/api/config", {
    method: "POST",
    headers: { "Content-Type": "application/json", "X-Control-Token": TOKEN },
    body: JSON.stringify(payload)
  });
  const d = await r.json();
  if (r.ok) {
    showBanner("Configuration saved. Restarting server...", "ok");
    setTimeout(() => { window.location.href = d.new_local_url || "/_control"; }, 1800);
  } else {
    showBanner(d.error || "Failed to save config", "bad");
    if (d.port_conflict && d.suggested_port) {
      checkPortLive();
    }
  }
});

async function postAction(path, body) {
  const r = await fetch(path, {
    method: "POST",
    headers: { "Content-Type": "application/json", "X-Control-Token": TOKEN },
    body: JSON.stringify(body || {})
  });
  return r.json().catch(() => ({}));
}

document.getElementById("btn-scan-inc").addEventListener("click", async () => {
  const res = await postAction("/_control/api/scan", { type: "incremental" });
  showBanner(res.error ? res.error : "Library scan started in background.", res.error ? "bad" : "ok");
  fetchStatus();
});
document.getElementById("btn-scan-full").addEventListener("click", async () => {
  const res = await postAction("/_control/api/scan", { type: "full" });
  showBanner(res.error ? res.error : "Full library rescan started.", res.error ? "bad" : "ok");
  fetchStatus();
});
document.getElementById("btn-restart").addEventListener("click", async () => {
  await postAction("/_control/api/restart");
  showBanner("Restarting Melenudos server...", "ok");
  setTimeout(fetchStatus, 2000);
});
document.getElementById("btn-quit").addEventListener("click", async () => {
  if (!confirm("Stop Melenudos server and quit?")) return;
  await postAction("/_control/api/quit");
  showBanner("Melenudos server stopped. You can close this tab.", "ok");
});

fetchStatus();
setInterval(fetchStatus, 3500);
</script>
</body>
</html>`
