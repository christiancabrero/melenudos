package main

import (
	"context"
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"net/http"
	"os"
	"os/signal"
	"path/filepath"
	"sync"
	"syscall"
	"time"
)

func main() {
	var (
		flagPort        = flag.Int("port", 0, "Override HTTP listen port")
		flagHost        = flag.String("host", "", "Override listen host (127.0.0.1 or 0.0.0.0)")
		flagDomain      = flag.String("domain", "", "Override custom public domain (e.g. music.example.com)")
		flagLibrary     = flag.String("library", "", "Override music library directory path")
		flagWebRoot     = flag.String("web-root", "", "Explicit path to Melenudos PHP web root")
		flagDataDir     = flag.String("data-dir", "", "Explicit path to persistent data directory")
		flagHeadless    = flag.Bool("headless", false, "Run without opening browser/tray (server/daemon mode)")
		flagOpenControl = flag.Bool("open-control", false, "Open Control Panel instead of main player on startup")
		flagVersion     = flag.Bool("version", false, "Print version and exit")
	)
	flag.Parse()

	if *flagVersion {
		fmt.Printf("Melenudos Desktop Server v%s\n", AppVersion)
		return
	}

	paths, err := ResolveRuntimePaths(*flagWebRoot, *flagDataDir)
	if err != nil {
		fmt.Fprintf(os.Stderr, "Melenudos startup error: %v\n", err)
		os.Exit(1)
	}

	logger := NewRingLogger(400, filepath.Join(paths.StorageDir, "logs", "desktop-server.log"))
	defer logger.Close()

	cfg, err := LoadConfig(paths.ConfigFile)
	if err != nil {
		logger.Logf("WARN: failed to load config.json (%v), using defaults", err)
		cfg = DefaultConfig()
	}

	if *flagPort > 0 {
		cfg.Port = *flagPort
	}
	if *flagHost != "" {
		cfg.Host = *flagHost
	}
	if *flagDomain != "" {
		cfg.Domain = *flagDomain
	}
	if *flagLibrary != "" {
		cfg.LibraryPath = ExpandUserPath(*flagLibrary)
	}
	cfg.Normalize()

	// Comprobación de instancia única: si ya hay un servidor Melenudos escuchando (en el puerto configurado o fallback), abrirlo y salir
	if !*flagHeadless {
		if runningPort, ok := findRunningInstancePort(paths, cfg.Port); ok {
			target := fmt.Sprintf("http://127.0.0.1:%d/", runningPort)
			if *flagOpenControl {
				target = fmt.Sprintf("http://127.0.0.1:%d/_control", runningPort)
			}
			openAppWindow(target)
			return
		}
	}

	quitCh := make(chan struct{})
	var quitOnce sync.Once
	triggerQuit := func() {
		quitOnce.Do(func() {
			close(quitCh)
		})
	}

	srv := NewMelenudosServer(paths, cfg, logger, triggerQuit)
	rootCtx, cancelRoot := context.WithCancel(context.Background())
	defer cancelRoot()

	if err := srv.Start(rootCtx); err != nil {
		logger.Logf("FATAL: %v", err)
		fmt.Fprintf(os.Stderr, "Melenudos failed to start: %v\n", err)
		os.Exit(1)
	}

	// Abrir automáticamente la interfaz si no es modo headless
	if !*flagHeadless && cfg.AutoOpen {
		target := srv.LocalURL() + "/"
		if *flagOpenControl {
			target = srv.ControlURL()
		}
		go func() {
			time.Sleep(450 * time.Millisecond)
			openAppWindow(target)
		}()
	}

	// Señales del sistema (Ctrl+C / SIGTERM)
	sigCh := make(chan os.Signal, 2)
	signal.Notify(sigCh, os.Interrupt, syscall.SIGTERM)
	go func() {
		<-sigCh
		triggerQuit()
	}()

	// Bucle de reinicio en caliente al guardar configuración desde /_control
	go func() {
		for {
			select {
			case <-quitCh:
				return
			case <-srv.restartCh:
				logger.Logf("Restarting server...")
				srv.Stop()
				if err := srv.Start(rootCtx); err != nil {
					logger.Logf("ERROR restarting server: %v", err)
				}
			}
		}
	}()

	runPlatformLoop(srv, *flagHeadless, quitCh)
	cancelRoot()
	srv.Stop()
}

func findRunningInstancePort(paths *RuntimePaths, configuredPort int) (int, bool) {
	if isAlreadyRunning(configuredPort) {
		return configuredPort, true
	}
	if paths != nil && paths.RuntimeFile != "" {
		if raw, err := os.ReadFile(paths.RuntimeFile); err == nil {
			var st RuntimeState
			if json.Unmarshal(raw, &st) == nil && st.ActivePort > 0 && st.ActivePort != configuredPort {
				if isAlreadyRunning(st.ActivePort) {
					return st.ActivePort, true
				}
			}
		}
	}
	return 0, false
}

func isAlreadyRunning(port int) bool {
	if port <= 0 || port > 65535 {
		return false
	}
	client := &http.Client{Timeout: 700 * time.Millisecond}
	resp, err := client.Get(fmt.Sprintf("http://127.0.0.1:%d/_control/api/status", port))
	if err != nil {
		return false
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return false
	}
	var payload struct {
		App     string `json:"app"`
		Version string `json:"version"`
		Running bool   `json:"running"`
	}
	if err := json.NewDecoder(io.LimitReader(resp.Body, 64<<10)).Decode(&payload); err != nil {
		return false
	}
	return payload.App == "melenudos" || (payload.Running && payload.Version != "")
}
