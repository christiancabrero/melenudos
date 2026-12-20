import Cocoa
import WebKit

final class AppDelegate: NSObject, NSApplicationDelegate, NSWindowDelegate, WKNavigationDelegate {
    private var window: NSWindow!
    private var webView: WKWebView!
    private var statusItem: NSStatusItem!
    private var serverProcess: Process?
    private var serverPort: Int = 8080
    private var serverHost: String = "127.0.0.1"
    private var portConflict: Bool = false
    private var urlLabelItem: NSMenuItem?

    func applicationDidFinishLaunching(_ notification: Notification) {
        NSApp.setActivationPolicy(.regular)
        loadSavedPort()
        setupMainMenu()
        setupStatusBar()
        setupWindow()
        startBackendServer()
    }

    func applicationShouldHandleReopen(_ sender: NSApplication, hasVisibleWindows flag: Bool) -> Bool {
        showMainWindow()
        return true
    }

    func applicationWillTerminate(_ notification: Notification) {
        stopBackendServer()
    }

    func windowShouldClose(_ sender: NSWindow) -> Bool {
        // Ocultar ventana manteniendo el servidor web activo en la barra de menú
        sender.orderOut(nil)
        return false
    }

    // MARK: - Config & Runtime state reading

    private func appSupportDir() -> URL {
        let appSupport = FileManager.default.urls(for: .applicationSupportDirectory, in: .userDomainMask).first!
        return appSupport.appendingPathComponent("Melenudos")
    }

    private func configFilePath() -> URL {
        return appSupportDir().appendingPathComponent("config.json")
    }

    private func runtimeFilePath() -> URL {
        return appSupportDir().appendingPathComponent("runtime.json")
    }

    private func loadSavedPort() {
        portConflict = false
        // 1. Leer primero runtime.json (puerto activo real, incluso tras fallback automático por conflicto)
        if let rData = try? Data(contentsOf: runtimeFilePath()),
           let rJson = try? JSONSerialization.jsonObject(with: rData) as? [String: Any] {
            if let ap = rJson["active_port"] as? Int, ap >= 80 && ap <= 65535 {
                serverPort = ap
                portConflict = (rJson["port_conflict"] as? Bool) ?? false
                if let h = rJson["host"] as? String, !h.isEmpty {
                    serverHost = h
                }
                updateStatusBarLabel()
                return
            }
        }
        // 2. Fallback a config.json si aún no existe runtime.json
        let cfgURL = configFilePath()
        guard let data = try? Data(contentsOf: cfgURL),
              let json = try? JSONSerialization.jsonObject(with: data) as? [String: Any] else {
            updateStatusBarLabel()
            return
        }
        if let p = json["port"] as? Int, p >= 80 && p <= 65535 {
            serverPort = p
        }
        if let h = json["host"] as? String, !h.isEmpty {
            serverHost = h
        }
        updateStatusBarLabel()
    }

    private func updateStatusBarLabel() {
        let suffix = portConflict ? " (fallback)" : ""
        urlLabelItem?.title = "Server: \(baseURL)\(suffix)"
    }

    private var baseURL: String {
        return "http://127.0.0.1:\(serverPort)"
    }

    // MARK: - Native Menu & Status Bar

    private func setupMainMenu() {
        let mainMenu = NSMenu()

        // App menu
        let appItem = NSMenuItem()
        mainMenu.addItem(appItem)
        let appMenu = NSMenu()
        appMenu.addItem(withTitle: "About Melenudos", action: #selector(showAbout), keyEquivalent: "")
        appMenu.addItem(NSMenuItem.separator())
        appMenu.addItem(withTitle: "Server Control Panel", action: #selector(openControlPanel), keyEquivalent: ",")
        appMenu.addItem(withTitle: "Open in Default Browser", action: #selector(openInBrowser), keyEquivalent: "o")
        appMenu.addItem(NSMenuItem.separator())
        appMenu.addItem(withTitle: "Hide Melenudos", action: #selector(NSApplication.hide(_:)), keyEquivalent: "h")
        appMenu.addItem(withTitle: "Quit Melenudos", action: #selector(quitApp), keyEquivalent: "q")
        appItem.submenu = appMenu

        // Edit menu (permite Cmd+C / Cmd+V / Cmd+X / Cmd+A dentro del WebView)
        let editItem = NSMenuItem()
        mainMenu.addItem(editItem)
        let editMenu = NSMenu(title: "Edit")
        editMenu.addItem(withTitle: "Cut", action: #selector(NSText.cut(_:)), keyEquivalent: "x")
        editMenu.addItem(withTitle: "Copy", action: #selector(NSText.copy(_:)), keyEquivalent: "c")
        editMenu.addItem(withTitle: "Paste", action: #selector(NSText.paste(_:)), keyEquivalent: "v")
        editMenu.addItem(withTitle: "Select All", action: #selector(NSText.selectAll(_:)), keyEquivalent: "a")
        editItem.submenu = editMenu

        // View menu
        let viewItem = NSMenuItem()
        mainMenu.addItem(viewItem)
        let viewMenu = NSMenu(title: "View")
        viewMenu.addItem(withTitle: "Reload", action: #selector(reloadPage), keyEquivalent: "r")
        viewMenu.addItem(withTitle: "Back", action: #selector(goBack), keyEquivalent: "[")
        viewMenu.addItem(withTitle: "Forward", action: #selector(goForward), keyEquivalent: "]")
        viewMenu.addItem(NSMenuItem.separator())
        viewMenu.addItem(withTitle: "Player Home", action: #selector(openPlayerHome), keyEquivalent: "1")
        viewMenu.addItem(withTitle: "Server Control Panel", action: #selector(openControlPanel), keyEquivalent: "2")
        viewItem.submenu = viewMenu

        // Window menu
        let winItem = NSMenuItem()
        mainMenu.addItem(winItem)
        let winMenu = NSMenu(title: "Window")
        winMenu.addItem(withTitle: "Minimize", action: #selector(NSWindow.performMiniaturize(_:)), keyEquivalent: "m")
        winMenu.addItem(withTitle: "Close Window (Keep Server Running)", action: #selector(NSWindow.performClose(_:)), keyEquivalent: "w")
        winItem.submenu = winMenu

        NSApp.mainMenu = mainMenu
    }

    private func setupStatusBar() {
        statusItem = NSStatusBar.system.statusItem(withLength: NSStatusItem.squareLength)
        if let button = statusItem.button {
            if let iconURL = Bundle.main.url(forResource: "melenudos-menubar", withExtension: "png"),
               let img = NSImage(contentsOf: iconURL) {
                img.isTemplate = true
                img.size = NSSize(width: 18, height: 18)
                button.image = img
            } else if let img = NSImage(systemSymbolName: "music.note.house.fill", accessibilityDescription: "Melenudos") {
                img.isTemplate = true
                button.image = img
            } else {
                button.title = "M"
            }
            button.toolTip = "Melenudos Local Music Server"
        }

        let menu = NSMenu()
        let urlItem = NSMenuItem(title: "Server: \(baseURL)", action: nil, keyEquivalent: "")
        urlItem.isEnabled = false
        self.urlLabelItem = urlItem
        menu.addItem(urlItem)
        menu.addItem(NSMenuItem.separator())
        menu.addItem(withTitle: "Open Melenudos Window", action: #selector(openPlayerHome), keyEquivalent: "")
        menu.addItem(withTitle: "Server Control Panel", action: #selector(openControlPanel), keyEquivalent: "")
        menu.addItem(withTitle: "Open in Default Browser", action: #selector(openInBrowser), keyEquivalent: "")
        menu.addItem(withTitle: "Copy Server URL", action: #selector(copyServerURL), keyEquivalent: "")
        menu.addItem(NSMenuItem.separator())
        menu.addItem(withTitle: "Restart Local Server", action: #selector(restartBackendServer), keyEquivalent: "")
        menu.addItem(NSMenuItem.separator())
        menu.addItem(withTitle: "Quit Melenudos", action: #selector(quitApp), keyEquivalent: "q")

        statusItem.menu = menu
    }

    // MARK: - Window & WKWebView

    private func setupWindow() {
        let frame = NSRect(x: 0, y: 0, width: 1280, height: 840)
        window = NSWindow(
            contentRect: frame,
            styleMask: [.titled, .closable, .miniaturizable, .resizable],
            backing: .buffered,
            defer: false
        )
        window.title = "Melenudos"
        window.minSize = NSSize(width: 820, height: 560)
        window.center()
        window.delegate = self
        window.isReleasedWhenClosed = false
        window.backgroundColor = NSColor(red: 0.043, green: 0.051, blue: 0.063, alpha: 1.0)
        window.appearance = NSAppearance(named: .darkAqua)

        // Barra superior nativa compacta con botones rápidos
        let container = NSView(frame: frame)
        container.autoresizingMask = [.width, .height]

        let barHeight: CGFloat = 38
        let topBar = NSView(frame: NSRect(x: 0, y: frame.height - barHeight, width: frame.width, height: barHeight))
        topBar.autoresizingMask = [.width, .minYMargin]
        topBar.wantsLayer = true
        topBar.layer?.backgroundColor = NSColor(red: 0.078, green: 0.094, blue: 0.122, alpha: 1.0).cgColor

        let btnBack = makeBarButton(title: "◀", x: 10, width: 32, action: #selector(goBack))
        let btnFwd = makeBarButton(title: "▶", x: 46, width: 32, action: #selector(goForward))
        let btnReload = makeBarButton(title: "↻", x: 82, width: 32, action: #selector(reloadPage))
        let btnHome = makeBarButton(title: "Melenudos", x: 126, width: 118, action: #selector(openPlayerHome))
        if let iconURL = Bundle.main.url(forResource: "melenudos-menubar", withExtension: "png"),
           let img = NSImage(contentsOf: iconURL) {
            img.isTemplate = true
            img.size = NSSize(width: 14, height: 14)
            btnHome.image = img
            btnHome.imagePosition = .imageLeading
        }
        let btnCtrl = makeBarButton(title: "⚙ Server Control", x: 252, width: 138, action: #selector(openControlPanel))
        let btnBrowser = makeBarButton(title: "↗ Browser", x: 398, width: 96, action: #selector(openInBrowser))

        topBar.addSubview(btnBack)
        topBar.addSubview(btnFwd)
        topBar.addSubview(btnReload)
        topBar.addSubview(btnHome)
        topBar.addSubview(btnCtrl)
        topBar.addSubview(btnBrowser)

        let webCfg = WKWebViewConfiguration()
        webCfg.mediaTypesRequiringUserActionForPlayback = []
        webView = WKWebView(frame: NSRect(x: 0, y: 0, width: frame.width, height: frame.height - barHeight), configuration: webCfg)
        webView.autoresizingMask = [.width, .height]
        webView.navigationDelegate = self
        webView.setValue(false, forKey: "drawsBackground")

        container.addSubview(topBar)
        container.addSubview(webView)
        window.contentView = container

        // Pantalla inicial de carga mientras arranca el servidor local
        var iconTag = "<div style=\"width:68px;height:68px;margin:0 auto 14px;border-radius:16px;background:#FF5000;\"></div>"
        if let svgURL = Bundle.main.url(forResource: "web/public/assets/images/melenudos-icon", withExtension: "svg"),
           let svgData = try? Data(contentsOf: svgURL) {
            let b64 = svgData.base64EncodedString()
            iconTag = "<img src=\"data:image/svg+xml;base64,\(b64)\" width=\"72\" height=\"72\" style=\"margin:0 auto 14px;display:block;\" alt=\"Melenudos\">"
        }
        let loadingHTML = """
        <!doctype html><html><body style="margin:0;background:#0b0d10;color:#edf1f7;font-family:-apple-system,sans-serif;display:grid;place-items:center;height:100vh;">
        <div style="text-align:center;">
          \(iconTag)
          <h2 style="margin:0 0 6px;">Starting Melenudos Server…</h2>
          <p style="margin:0;color:#9aa4b2;font-size:14px;">Initializing local web server &amp; embedded database</p>
        </div></body></html>
        """
        webView.loadHTMLString(loadingHTML, baseURL: nil)
        showMainWindow()
    }

    private func makeBarButton(title: String, x: CGFloat, width: CGFloat, action: Selector) -> NSButton {
        let btn = NSButton(frame: NSRect(x: x, y: 6, width: width, height: 26))
        btn.title = title
        btn.bezelStyle = .rounded
        btn.font = NSFont.systemFont(ofSize: 12, weight: .medium)
        btn.target = self
        btn.action = action
        return btn
    }

    private func showMainWindow() {
        window.makeKeyAndOrderFront(nil)
        NSApp.activate(ignoringOtherApps: true)
    }

    // MARK: - Go Server Process Management

    private func startBackendServer() {
        loadSavedPort()
        urlLabelItem?.title = "Server: \(baseURL)"

        // Si ya hay un servidor respondiendo en ese puerto, conectamos directamente
        checkServerReady { [weak self] ready in
            guard let self = self else { return }
            if ready {
                self.loadURL(self.baseURL + "/")
                return
            }
            self.spawnGoServer()
        }
    }

    private func spawnGoServer() {
        guard let resURL = Bundle.main.resourceURL else { return }
        let serverBin = resURL.appendingPathComponent("melenudos-server")
        let webRoot = resURL.appendingPathComponent("web")

        guard FileManager.default.isExecutableFile(atPath: serverBin.path) else {
            showErrorAlert("Missing melenudos-server binary inside app bundle.")
            return
        }

        let proc = Process()
        proc.executableURL = serverBin
        proc.arguments = [
            "--headless",
            "--web-root", webRoot.path
        ]
        var env = ProcessInfo.processInfo.environment
        let extraPath = "/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin"
        env["PATH"] = extraPath + ":" + (env["PATH"] ?? "")
        proc.environment = env

        do {
            try proc.run()
            self.serverProcess = proc
            waitForServerAndLoad(attemptsLeft: 40)
        } catch {
            showErrorAlert("Could not launch Melenudos server: \(error.localizedDescription)")
        }
    }

    private func stopBackendServer() {
        if let proc = serverProcess, proc.isRunning {
            proc.terminate()
            let deadline = Date().addingTimeInterval(3.0)
            while proc.isRunning && Date() < deadline {
                Thread.sleep(forTimeInterval: 0.05)
            }
            if proc.isRunning {
                kill(proc.processIdentifier, SIGKILL)
            }
        }
        serverProcess = nil
    }

    private func waitForServerAndLoad(attemptsLeft: Int) {
        loadSavedPort()
        checkServerReady { [weak self] ready in
            guard let self = self else { return }
            if ready {
                self.updateStatusBarLabel()
                self.loadURL(self.baseURL + "/")
            } else if attemptsLeft > 0 {
                DispatchQueue.main.asyncAfter(deadline: .now() + 0.25) {
                    self.waitForServerAndLoad(attemptsLeft: attemptsLeft - 1)
                }
            } else {
                self.loadSavedPort()
                self.loadURL(self.baseURL + "/_control")
            }
        }
    }

    private func checkServerReady(completion: @escaping (Bool) -> Void) {
        guard let url = URL(string: baseURL + "/_control/api/status") else {
            completion(false)
            return
        }
        var req = URLRequest(url: url)
        req.timeoutInterval = 0.8
        URLSession.shared.dataTask(with: req) { data, resp, err in
            var ok = false
            if err == nil,
               (resp as? HTTPURLResponse)?.statusCode == 200,
               let data = data,
               let json = try? JSONSerialization.jsonObject(with: data) as? [String: Any] {
                if let appName = json["app"] as? String, appName == "melenudos" {
                    ok = true
                } else if let running = json["running"] as? Bool, running, json["version"] != nil {
                    ok = true
                }
                if ok, let ap = json["active_port"] as? Int, ap >= 80 && ap <= 65535 {
                    let conflict = (json["port_conflict"] as? Bool) ?? false
                    DispatchQueue.main.async {
                        self.serverPort = ap
                        self.portConflict = conflict
                        self.updateStatusBarLabel()
                        completion(true)
                    }
                    return
                }
            }
            DispatchQueue.main.async { completion(ok) }
        }.resume()
    }

    private func loadURL(_ str: String) {
        guard let u = URL(string: str) else { return }
        webView.load(URLRequest(url: u))
    }

    private func showErrorAlert(_ msg: String) {
        let alert = NSAlert()
        alert.messageText = "Melenudos"
        alert.informativeText = msg
        alert.alertStyle = .warning
        alert.runModal()
    }

    // MARK: - Actions

    @objc private func goBack() { webView.goBack() }
    @objc private func goForward() { webView.goForward() }
    @objc private func reloadPage() { webView.reload() }

    @objc private func openPlayerHome() {
        loadSavedPort()
        showMainWindow()
        loadURL(baseURL + "/")
    }

    @objc private func openControlPanel() {
        loadSavedPort()
        showMainWindow()
        loadURL(baseURL + "/_control")
    }

    @objc private func openInBrowser() {
        loadSavedPort()
        if let u = URL(string: baseURL + "/") {
            NSWorkspace.shared.open(u)
        }
    }

    @objc private func copyServerURL() {
        loadSavedPort()
        NSPasteboard.general.clearContents()
        NSPasteboard.general.setString(baseURL + "/", forType: .string)
    }

    @objc private func restartBackendServer() {
        stopBackendServer()
        DispatchQueue.main.asyncAfter(deadline: .now() + 0.4) { [weak self] in
            self?.startBackendServer()
        }
    }

    @objc private func showAbout() {
        let alert = NSAlert()
        alert.messageText = "Melenudos v1.0.1"
        alert.informativeText = "Private, self-hosted music platform & local web server for macOS, Linux, and Windows.\n\nLocal server: \(baseURL)"
        alert.runModal()
    }

    @objc private func quitApp() {
        stopBackendServer()
        NSApp.terminate(nil)
    }
}

let app = NSApplication.shared
let delegate = AppDelegate()
app.delegate = delegate
app.run()
