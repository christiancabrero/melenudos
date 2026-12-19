package main

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"sync"
	"time"
)

// MelenudosServer gestiona el servidor HTTP nativo, los pools PHP (web + SSE),
// el streaming X-Accel-Redirect (HTTP 206 Range) y el Panel de Control local.
type MelenudosServer struct {
	mu           sync.RWMutex
	paths        *RuntimePaths
	cfg          AppConfig
	bins         BinaryStatus
	logger       *RingLogger
	scanner      *LibraryScanner
	webPool      *WorkerPool
	ssePool      *WorkerPool
	httpServer   *http.Server
	startedAt    time.Time
	running      bool
	lastErr      string
	controlToken string
	quitFn       func()
	restartCh    chan struct{}
}

func NewMelenudosServer(paths *RuntimePaths, cfg AppConfig, logger *RingLogger, quitFn func()) *MelenudosServer {
	tok := make([]byte, 20)
	_, _ = rand.Read(tok)
	return &MelenudosServer{
		paths:        paths,
		cfg:          cfg,
		logger:       logger,
		scanner:      &LibraryScanner{},
		controlToken: hex.EncodeToString(tok),
		quitFn:       quitFn,
		restartCh:    make(chan struct{}, 1),
	}
}

func (s *MelenudosServer) Start(ctx context.Context) error {
	s.mu.Lock()
	cfg := s.cfg
	paths := s.paths
	s.bins = DetectBinaries(cfg, paths)
	bins := s.bins
	s.lastErr = ""
	s.mu.Unlock()

	s.logger.Logf("Melenudos Desktop Server v%s (%s/%s)", AppVersion, runtime.GOOS, runtime.GOARCH)
	s.logger.Logf("WebRoot: %s", paths.WebRoot)
	s.logger.Logf("DataDir: %s", paths.DataDir)
	s.logger.Logf("Library: %s", cfg.LibraryPath)

	workerEnv := BuildWorkerEnv(cfg, paths, bins)

	// Iniciar pools PHP únicamente si PHP está disponible y con extensiones requeridas
	if bins.PHPPath != "" && bins.PHPModulesOK {
		s.logger.Logf("PHP %s detected at %s (SQLite=%v, MariaDB=%v)", bins.PHPVersion, bins.PHPPath, bins.SQLiteReady, bins.MariaDBReady)
		if err := RunMigrations(ctx, bins.PHPPath, paths.WebRoot, workerEnv, s.logger); err != nil {
			s.logger.Logf("ERROR: %v", err)
			s.mu.Lock()
			s.lastErr = err.Error()
			s.mu.Unlock()
		} else {
			webPool := NewWorkerPool("web", cfg.WebWorkers, bins.PHPPath, paths.WebRoot, workerEnv, s.logger)
			ssePool := NewWorkerPool("sse", cfg.SSEWorkers, bins.PHPPath, paths.WebRoot, workerEnv, s.logger)
			if err := webPool.Start(ctx); err != nil {
				s.logger.Logf("ERROR starting web pool: %v", err)
				s.mu.Lock()
				s.lastErr = err.Error()
				s.mu.Unlock()
			} else {
				if err := ssePool.Start(ctx); err != nil {
					s.logger.Logf("WARN starting SSE pool: %v", err)
				}
				s.mu.Lock()
				s.webPool = webPool
				s.ssePool = ssePool
				s.mu.Unlock()
				s.logger.Logf("PHP pools online (web=%d, sse=%d)", webPool.ActiveCount(), ssePool.ActiveCount())
			}
		}
	} else {
		msg := "PHP 8.2+ runtime not found or missing required extensions. Open the Control Panel to complete setup."
		s.logger.Logf("WARN: %s", msg)
		s.mu.Lock()
		s.lastErr = msg
		s.mu.Unlock()
	}

	addr := fmt.Sprintf("%s:%d", cfg.Host, cfg.Port)
	ln, err := net.Listen("tcp", addr)
	if err != nil {
		return fmt.Errorf("cannot bind %s: %w", addr, err)
	}

	srv := &http.Server{
		Handler:           s.buildHandler(),
		ReadHeaderTimeout: 15 * time.Second,
		IdleTimeout:       90 * time.Second,
	}

	s.mu.Lock()
	s.httpServer = srv
	s.startedAt = time.Now()
	s.running = true
	s.mu.Unlock()

	s.logger.Logf("HTTP server listening on http://127.0.0.1:%d (bind=%s)", cfg.Port, addr)
	if cfg.Host == "0.0.0.0" {
		if lan := DetectLANIP(); lan != "" {
			s.logger.Logf("LAN access enabled at http://%s:%d", lan, cfg.Port)
		}
	}

	go func() {
		if err := srv.Serve(ln); err != nil && err != http.ErrServerClosed {
			s.logger.Logf("HTTP server error: %v", err)
		}
	}()

	return nil
}

func (s *MelenudosServer) Stop() {
	s.mu.Lock()
	srv := s.httpServer
	webPool := s.webPool
	ssePool := s.ssePool
	s.httpServer = nil
	s.webPool = nil
	s.ssePool = nil
	s.running = false
	s.mu.Unlock()

	if srv != nil {
		ctx, cancel := context.WithTimeout(context.Background(), 4*time.Second)
		_ = srv.Shutdown(ctx)
		cancel()
	}
	if ssePool != nil {
		ssePool.Stop()
	}
	if webPool != nil {
		webPool.Stop()
	}
	s.logger.Logf("Melenudos server stopped cleanly.")
}

func (s *MelenudosServer) Config() AppConfig {
	s.mu.RLock()
	defer s.mu.RUnlock()
	return s.cfg
}

func (s *MelenudosServer) LocalURL() string {
	s.mu.RLock()
	defer s.mu.RUnlock()
	return fmt.Sprintf("http://127.0.0.1:%d", s.cfg.Port)
}

func (s *MelenudosServer) ControlURL() string {
	return s.LocalURL() + "/_control"
}

func (s *MelenudosServer) buildHandler() http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		path := r.URL.Path

		// 1. Panel de Control nativo de la app (estrictamente solo desde 127.0.0.1 / ::1)
		if path == "/_control" || strings.HasPrefix(path, "/_control/") {
			if !isLoopbackRequest(r) {
				http.Error(w, "403 Forbidden: Control Panel is restricted to localhost.", http.StatusForbidden)
				return
			}
			s.handleControl(w, r)
			return
		}

		// 2. Bloqueo estricto de archivos sensibles y rutas internas (equivalente a Nginx)
		if isBlockedPath(path) {
			http.NotFound(w, r)
			return
		}

		// 3. Servir archivos estáticos de public/assets directamente desde Go (máxima velocidad)
		if strings.HasPrefix(path, "/assets/") || path == "/favicon.ico" || path == "/robots.txt" || path == "/site.webmanifest" {
			if s.servePublicStatic(w, r, path) {
				return
			}
		}

		// 4. Si los workers PHP no están activos (ej. falta PHP), redirigir al asistente /_control en local
		s.mu.RLock()
		webPool := s.webPool
		ssePool := s.ssePool
		lastErr := s.lastErr
		s.mu.RUnlock()

		if webPool == nil || webPool.ActiveCount() == 0 {
			if isLoopbackRequest(r) {
				http.Redirect(w, r, "/_control", http.StatusFound)
				return
			}
			http.Error(w, "Melenudos backend is initializing or missing PHP runtime: "+lastErr, http.StatusServiceUnavailable)
			return
		}

		// 5. Enrutamiento a pool SSE dedicado (sin buffering) vs pool Web principal
		isSSE := strings.HasPrefix(path, "/playflow/") && strings.HasSuffix(path, "/sse")
		pool := webPool
		if isSSE && ssePool != nil && ssePool.ActiveCount() > 0 {
			pool = ssePool
		}

		worker := pool.NextWorker()
		if worker == nil {
			http.Error(w, "No healthy PHP workers available", http.StatusServiceUnavailable)
			return
		}

		// Cabeceras internas para X-Accel-Redirect nativo y forwarding limpio
		r2 := r.Clone(r.Context())
		r2.Header = r.Header.Clone()
		r2.Header.Set("X-Melenudos-Accel", "1")
		if host, _, err := net.SplitHostPort(r.RemoteAddr); err == nil {
			r2.Header.Set("X-Forwarded-For", host)
		}

		if isSSE {
			worker.proxy.ServeHTTP(w, r2)
			return
		}

		// Interceptar X-Accel-Redirect devuelto por PHP para entregar audio/transcode con HTTP 206 Range nativo en Go
		aw := newAccelResponseWriter(w)
		worker.proxy.ServeHTTP(aw, r2)

		if accelURI := aw.accelRedirect; accelURI != "" {
			s.serveInternalAccel(w, r, accelURI, aw.header)
			return
		}
		aw.flush()
	})
}

func isBlockedPath(rawPath string) bool {
	decoded, err := url.PathUnescape(rawPath)
	if err != nil {
		decoded = rawPath
	}
	clean := strings.ReplaceAll(decoded, "\\", "/")
	for _, seg := range strings.Split(clean, "/") {
		if strings.HasPrefix(seg, ".") && seg != "" {
			return true
		}
	}
	lower := strings.ToLower(clean)
	blockedPrefixes := []string{
		"/internal/", "/app/", "/config/", "/storage/", "/database/",
		"/scripts/", "/vendor/", "/tests/", "/desktop/",
		"/composer.json", "/composer.lock", "/phpunit.xml", "/index.php/",
	}
	for _, p := range blockedPrefixes {
		if strings.HasPrefix(lower, p) || lower == strings.TrimSuffix(p, "/") {
			return true
		}
	}
	return false
}

func (s *MelenudosServer) servePublicStatic(w http.ResponseWriter, r *http.Request, urlPath string) bool {
	publicDir := filepath.Join(s.paths.WebRoot, "public")
	target, ok := safeJoinUnder(publicDir, strings.TrimPrefix(urlPath, "/"))
	if !ok {
		return false
	}
	if strings.HasSuffix(strings.ToLower(target), ".php") {
		return false
	}
	info, err := os.Stat(target)
	if err != nil || info.IsDir() {
		return false
	}
	w.Header().Set("Cache-Control", "public, max-age=86400")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	http.ServeFile(w, r, target)
	return true
}

// serveInternalAccel entrega un archivo de música o caché transcodificada con soporte nativo
// HTTP 206 Partial Content (Range) y contención estricta de rutas multiplataforma (Unix/Windows).
func (s *MelenudosServer) serveInternalAccel(w http.ResponseWriter, r *http.Request, accelURI string, phpHeaders http.Header) {
	s.mu.RLock()
	libDir := s.cfg.LibraryPath
	transDir := filepath.Join(s.paths.StorageDir, "transcodes")
	coversDir := filepath.Join(s.paths.StorageDir, "covers")
	s.mu.RUnlock()

	var baseDir, relEncoded string
	switch {
	case strings.HasPrefix(accelURI, "/internal/music/"):
		baseDir = libDir
		relEncoded = strings.TrimPrefix(accelURI, "/internal/music/")
	case strings.HasPrefix(accelURI, "/internal/transcodes/"):
		baseDir = transDir
		relEncoded = strings.TrimPrefix(accelURI, "/internal/transcodes/")
	case strings.HasPrefix(accelURI, "/internal/covers/"):
		baseDir = coversDir
		relEncoded = strings.TrimPrefix(accelURI, "/internal/covers/")
	default:
		http.NotFound(w, r)
		return
	}

	relDecoded, err := url.PathUnescape(relEncoded)
	if err != nil {
		http.NotFound(w, r)
		return
	}

	target, ok := safeJoinUnder(baseDir, relDecoded)
	if !ok {
		http.NotFound(w, r)
		return
	}
	info, err := os.Stat(target)
	if err != nil || info.IsDir() {
		http.NotFound(w, r)
		return
	}

	// Propagar cabeceras seguras generadas por PHP (Content-Type, Cache-Control, X-Stream-Mode)
	for _, h := range []string{"Content-Type", "Cache-Control", "X-Stream-Mode", "X-Content-Type-Options"} {
		if val := phpHeaders.Get(h); val != "" {
			w.Header().Set(h, val)
		}
	}
	if w.Header().Get("X-Content-Type-Options") == "" {
		w.Header().Set("X-Content-Type-Options", "nosniff")
	}
	http.ServeFile(w, r, target)
}

// safeJoinUnder combina baseDir y relPath garantizando que el resultado permanece
// estrictamente dentro de baseDir tanto en Unix como en Windows (evita path traversal).
func safeJoinUnder(baseDir, relPath string) (string, bool) {
	if baseDir == "" {
		return "", false
	}
	absBase, err := filepath.Abs(baseDir)
	if err != nil {
		return "", false
	}
	normRel := strings.ReplaceAll(relPath, "\\", "/")
	for _, seg := range strings.Split(normRel, "/") {
		if seg == ".." {
			return "", false
		}
	}
	joined := filepath.Join(absBase, filepath.FromSlash(strings.TrimLeft(normRel, "/")))
	absTarget, err := filepath.Abs(joined)
	if err != nil {
		return "", false
	}
	relCheck, err := filepath.Rel(absBase, absTarget)
	if err != nil || relCheck == ".." || strings.HasPrefix(relCheck, ".."+string(os.PathSeparator)) {
		return "", false
	}
	return absTarget, true
}

func isLoopbackRequest(r *http.Request) bool {
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		host = r.RemoteAddr
	}
	ip := net.ParseIP(strings.Trim(host, "[]"))
	return ip != nil && ip.IsLoopback()
}

// accelResponseWriter captura las cabeceras de PHP para detectar `X-Accel-Redirect`
// antes de escribir al cliente; si no hay redirección interna, transmite la respuesta normal.
type accelResponseWriter struct {
	dst           http.ResponseWriter
	header        http.Header
	statusCode    int
	wroteHeader   bool
	accelRedirect string
	buf           bytes.Buffer
}

func newAccelResponseWriter(dst http.ResponseWriter) *accelResponseWriter {
	return &accelResponseWriter{
		dst:        dst,
		header:     make(http.Header),
		statusCode: http.StatusOK,
	}
}

func (a *accelResponseWriter) Header() http.Header {
	return a.header
}

func (a *accelResponseWriter) WriteHeader(code int) {
	if a.wroteHeader {
		return
	}
	a.wroteHeader = true
	a.statusCode = code
	if accel := a.header.Get("X-Accel-Redirect"); accel != "" {
		a.accelRedirect = accel
		return
	}
	copyHeaders(a.dst.Header(), a.header)
	a.dst.WriteHeader(code)
}

func (a *accelResponseWriter) Write(p []byte) (int, error) {
	if !a.wroteHeader {
		a.WriteHeader(http.StatusOK)
	}
	if a.accelRedirect != "" {
		return len(p), nil
	}
	return a.dst.Write(p)
}

func (a *accelResponseWriter) Flush() {
	if a.accelRedirect != "" {
		return
	}
	if fl, ok := a.dst.(http.Flusher); ok {
		fl.Flush()
	}
}

func (a *accelResponseWriter) flush() {
	if !a.wroteHeader && a.accelRedirect == "" {
		copyHeaders(a.dst.Header(), a.header)
		a.dst.WriteHeader(a.statusCode)
	}
	if a.buf.Len() > 0 && a.accelRedirect == "" {
		_, _ = io.Copy(a.dst, &a.buf)
	}
}

func copyHeaders(dst, src http.Header) {
	for k, vv := range src {
		if strings.EqualFold(k, "X-Accel-Redirect") {
			continue
		}
		dst[k] = append([]string(nil), vv...)
	}
}

// ── Control Panel HTTP & JSON API (/_control) ────────────────────────────────

func (s *MelenudosServer) handleControl(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.Header().Set("X-Frame-Options", "SAMEORIGIN")

	switch r.URL.Path {
	case "/_control", "/_control/":
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		_, _ = io.WriteString(w, renderControlHTML(s.controlToken))
		return

	case "/_control/api/status":
		s.mu.RLock()
		cfg := s.cfg
		bins := s.bins
		running := s.running
		lastErr := s.lastErr
		startedAt := s.startedAt
		webActive, sseActive := 0, 0
		if s.webPool != nil {
			webActive = s.webPool.ActiveCount()
		}
		if s.ssePool != nil {
			sseActive = s.ssePool.ActiveCount()
		}
		s.mu.RUnlock()

		// Nunca devolver contraseñas en claro al navegador
		safeCfg := cfg
		if safeCfg.DBPass != "" {
			safeCfg.DBPass = "********"
		}
		lanIP := DetectLANIP()
		lanURL := ""
		if cfg.Host == "0.0.0.0" && lanIP != "" {
			lanURL = fmt.Sprintf("http://%s:%d", lanIP, cfg.Port)
		}

		writeJSON(w, http.StatusOK, map[string]any{
			"version":         AppVersion,
			"os":              runtime.GOOS,
			"arch":            runtime.GOARCH,
			"running":         running,
			"uptime_seconds":  int(time.Since(startedAt).Seconds()),
			"local_url":       fmt.Sprintf("http://127.0.0.1:%d", cfg.Port),
			"lan_url":         lanURL,
			"lan_ip":          lanIP,
			"web_workers":     webActive,
			"sse_workers":     sseActive,
			"data_dir":        s.paths.DataDir,
			"sqlite_file":     s.paths.SQLiteFile,
			"config":          safeCfg,
			"binaries":        bins,
			"last_error":      lastErr,
			"scan_running":    s.scanner.IsRunning(),
			"scan_status":     s.scanner.LastStatus(),
			"logs":            s.logger.Lines(),
		})
		return

	case "/_control/api/config":
		if r.Method != http.MethodPost || !s.checkControlToken(r) {
			http.Error(w, "Unauthorized", http.StatusForbidden)
			return
		}
		var incoming AppConfig
		if err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&incoming); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]string{"error": "Invalid JSON payload"})
			return
		}
		s.mu.Lock()
		prev := s.cfg
		if incoming.DBPass == "********" {
			incoming.DBPass = prev.DBPass
		}
		if incoming.AppKey == "" {
			incoming.AppKey = prev.AppKey
		}
		incoming.Normalize()
		if err := SaveConfig(s.paths.ConfigFile, incoming); err != nil {
			s.mu.Unlock()
			writeJSON(w, http.StatusInternalServerError, map[string]string{"error": err.Error()})
			return
		}
		s.cfg = incoming
		s.mu.Unlock()

		s.logger.Logf("Configuration updated via Control Panel (port=%d, host=%s, db=%s, library=%s)",
			incoming.Port, incoming.Host, incoming.DBDriver, incoming.LibraryPath)

		writeJSON(w, http.StatusOK, map[string]any{
			"ok":           true,
			"new_local_url": fmt.Sprintf("http://127.0.0.1:%d/_control", incoming.Port),
		})
		s.triggerRestart()
		return

	case "/_control/api/scan":
		if r.Method != http.MethodPost || !s.checkControlToken(r) {
			http.Error(w, "Unauthorized", http.StatusForbidden)
			return
		}
		var body struct {
			Type string `json:"type"`
		}
		_ = json.NewDecoder(io.LimitReader(r.Body, 4096)).Decode(&body)
		s.mu.RLock()
		cfg := s.cfg
		bins := s.bins
		s.mu.RUnlock()

		env := BuildWorkerEnv(cfg, s.paths, bins)
		if err := s.scanner.Trigger(bins.PHPPath, s.paths.WebRoot, body.Type, env, s.logger); err != nil {
			writeJSON(w, http.StatusConflict, map[string]string{"error": err.Error()})
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})
		return

	case "/_control/api/restart":
		if r.Method != http.MethodPost || !s.checkControlToken(r) {
			http.Error(w, "Unauthorized", http.StatusForbidden)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})
		s.triggerRestart()
		return

	case "/_control/api/quit":
		if r.Method != http.MethodPost || !s.checkControlToken(r) {
			http.Error(w, "Unauthorized", http.StatusForbidden)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{"ok": true})
		go func() {
			time.Sleep(250 * time.Millisecond)
			if s.quitFn != nil {
				s.quitFn()
			}
		}()
		return
	}

	http.NotFound(w, r)
}

func (s *MelenudosServer) checkControlToken(r *http.Request) bool {
	return r.Header.Get("X-Control-Token") == s.controlToken
}

func (s *MelenudosServer) triggerRestart() {
	select {
	case s.restartCh <- struct{}{}:
	default:
	}
}

func writeJSON(w http.ResponseWriter, status int, payload any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(payload)
}
