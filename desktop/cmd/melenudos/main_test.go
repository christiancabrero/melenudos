package main

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestIsBlockedPath(t *testing.T) {
	blocked := []string{
		"/.env",
		"/.git/config",
		"/internal/music/song.mp3",
		"/app/Core/Database.php",
		"/config/database.php",
		"/storage/logs/app.log",
		"/composer.json",
		"/index.php/foo",
		"/%2eenv",
		"/assets/../.env",
	}
	for _, p := range blocked {
		if !isBlockedPath(p) {
			t.Errorf("expected path %q to be blocked", p)
		}
	}

	allowed := []string{
		"/",
		"/biblioteca",
		"/assets/css/app.css",
		"/stream/42",
		"/playflow/abc123/sse",
	}
	for _, p := range allowed {
		if isBlockedPath(p) {
			t.Errorf("expected path %q to be allowed", p)
		}
	}
}

func TestSafeJoinUnderPreventsTraversal(t *testing.T) {
	base := t.TempDir()
	good, ok := safeJoinUnder(base, "Artist/Album/01 Track.flac")
	if !ok {
		t.Fatalf("expected valid subpath to succeed")
	}
	if !strings.HasPrefix(good, base) {
		t.Fatalf("joined path %q does not stay under %q", good, base)
	}

	// Windows-style backslashes & traversal attempts
	badCases := []string{
		"../secret.txt",
		`..\..\Windows\System32\cmd.exe`,
		"Artist/../../etc/passwd",
		`Artist\..\..`,
	}
	for _, bad := range badCases {
		if _, ok := safeJoinUnder(base, bad); ok {
			t.Errorf("expected traversal %q to be rejected", bad)
		}
	}
}

func TestServeInternalAccelRange206(t *testing.T) {
	tmp := t.TempDir()
	libDir := filepath.Join(tmp, "music")
	if err := os.MkdirAll(filepath.Join(libDir, "Rock Band"), 0o750); err != nil {
		t.Fatal(err)
	}
	audioContent := "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ"
	audioFile := filepath.Join(libDir, "Rock Band", "01 Demo.mp3")
	if err := os.WriteFile(audioFile, []byte(audioContent), 0o640); err != nil {
		t.Fatal(err)
	}

	paths := &RuntimePaths{
		WebRoot:    tmp,
		DataDir:    tmp,
		StorageDir: filepath.Join(tmp, "storage"),
	}
	cfg := DefaultConfig()
	cfg.LibraryPath = libDir
	srv := NewMelenudosServer(paths, cfg, NewRingLogger(50, ""), nil)

	// 1. Petición Range 0-9 → HTTP 206 Partial Content
	req := httptest.NewRequest(http.MethodGet, "/stream/1", nil)
	req.Header.Set("Range", "bytes=0-9")
	rec := httptest.NewRecorder()
	phpHeaders := http.Header{}
	phpHeaders.Set("Content-Type", "audio/mpeg")
	phpHeaders.Set("X-Stream-Mode", "direct-accel")

	srv.serveInternalAccel(rec, req, "/internal/music/Rock%20Band/01%20Demo.mp3", phpHeaders)
	if rec.Code != http.StatusPartialContent {
		t.Fatalf("expected 206 Partial Content, got %d", rec.Code)
	}
	if rec.Body.String() != "0123456789" {
		t.Fatalf("unexpected range slice %q", rec.Body.String())
	}
	if rec.Header().Get("Content-Type") != "audio/mpeg" {
		t.Fatalf("expected audio/mpeg, got %q", rec.Header().Get("Content-Type"))
	}

	// 2. Intento de traversal en X-Accel-Redirect → 404
	recBad := httptest.NewRecorder()
	srv.serveInternalAccel(recBad, req, "/internal/music/../../etc/passwd", phpHeaders)
	if recBad.Code != http.StatusNotFound {
		t.Fatalf("expected 404 on traversal, got %d", recBad.Code)
	}
}

func TestControlPanelLoopbackAndTokenSecurity(t *testing.T) {
	tmp := t.TempDir()
	paths := &RuntimePaths{
		WebRoot:    tmp,
		DataDir:    tmp,
		StorageDir: filepath.Join(tmp, "storage"),
		ConfigFile: filepath.Join(tmp, "config.json"),
		SQLiteFile: filepath.Join(tmp, "storage", "melenudos.sqlite"),
	}
	cfg := DefaultConfig()
	srv := NewMelenudosServer(paths, cfg, NewRingLogger(50, ""), nil)
	handler := srv.buildHandler()

	// Remote LAN IP cannot access /_control
	reqRemote := httptest.NewRequest(http.MethodGet, "/_control", nil)
	reqRemote.RemoteAddr = "192.168.1.44:54321"
	recRemote := httptest.NewRecorder()
	handler.ServeHTTP(recRemote, reqRemote)
	if recRemote.Code != http.StatusForbidden {
		t.Fatalf("expected 403 for remote /_control access, got %d", recRemote.Code)
	}

	// Loopback can access /_control
	reqLocal := httptest.NewRequest(http.MethodGet, "/_control", nil)
	reqLocal.RemoteAddr = "127.0.0.1:54321"
	recLocal := httptest.NewRecorder()
	handler.ServeHTTP(recLocal, reqLocal)
	if recLocal.Code != http.StatusOK {
		t.Fatalf("expected 200 for local /_control access, got %d", recLocal.Code)
	}

	// POST to /_control/api/restart without token must fail with 403
	reqNoTok := httptest.NewRequest(http.MethodPost, "/_control/api/restart", nil)
	reqNoTok.RemoteAddr = "127.0.0.1:54321"
	recNoTok := httptest.NewRecorder()
	handler.ServeHTTP(recNoTok, reqNoTok)
	if recNoTok.Code != http.StatusForbidden {
		t.Fatalf("expected 403 without control token, got %d", recNoTok.Code)
	}
}

func TestConfigSaveLoadNormalize(t *testing.T) {
	tmp := t.TempDir()
	cfgPath := filepath.Join(tmp, "config.json")
	cfg := DefaultConfig()
	cfg.Port = 9090
	cfg.Host = "0.0.0.0"
	cfg.Language = "es"
	if err := SaveConfig(cfgPath, cfg); err != nil {
		t.Fatal(err)
	}
	loaded, err := LoadConfig(cfgPath)
	if err != nil {
		t.Fatal(err)
	}
	if loaded.Port != 9090 || loaded.Host != "0.0.0.0" || loaded.Language != "es" {
		t.Fatalf("unexpected loaded config: %+v", loaded)
	}
}

func TestDomainNormalizationAndWorkerEnv(t *testing.T) {
	if got := SanitizeDomain("  https://Music.Example.COM/some/path?x=1 "); got != "music.example.com" {
		t.Fatalf("expected music.example.com, got %q", got)
	}
	if got := SanitizeDomain("http://192.168.1.50:8080/"); got != "192.168.1.50" {
		t.Fatalf("expected 192.168.1.50, got %q", got)
	}
	if got := SanitizeDomain("bad domain with spaces"); got != "" {
		t.Fatalf("expected empty for invalid domain, got %q", got)
	}

	cfg := DefaultConfig()
	cfg.Port = 8080
	cfg.Domain = "https://Audio.MyHome.net/"
	cfg.UseHTTPS = true
	cfg.Normalize()

	if cfg.Domain != "audio.myhome.net" {
		t.Fatalf("unexpected normalized domain %q", cfg.Domain)
	}
	if pub := cfg.PublicURL(8085); pub != "https://audio.myhome.net" {
		t.Fatalf("expected https://audio.myhome.net, got %q", pub)
	}

	paths := &RuntimePaths{StorageDir: t.TempDir(), SQLiteFile: "/tmp/test.sqlite"}
	env := BuildWorkerEnv(cfg, paths, BinaryStatus{}, 8085)
	envMap := map[string]string{}
	for _, kv := range env {
		if k, v, ok := strings.Cut(kv, "="); ok {
			envMap[k] = v
		}
	}
	if envMap["APP_DOMAIN"] != "audio.myhome.net" || envMap["APP_PORT"] != "8085" || envMap["APP_FORCE_HTTPS"] != "1" || envMap["APP_URL"] != "https://audio.myhome.net" {
		t.Fatalf("unexpected worker env: domain=%q port=%q https=%q url=%q",
			envMap["APP_DOMAIN"], envMap["APP_PORT"], envMap["APP_FORCE_HTTPS"], envMap["APP_URL"])
	}
}

func TestPortConflictAutoFallbackAndCheckPortAPI(t *testing.T) {
	// 1. Ocupar un puerto libre con un listener externo simulado (otra app)
	blocker, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	defer blocker.Close()
	busyPort := blocker.Addr().(*net.TCPAddr).Port

	// También ocupar un segundo puerto para probar POST /_control/api/config -> 409 Conflict
	blocker2, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	defer blocker2.Close()
	busyPort2 := blocker2.Addr().(*net.TCPAddr).Port

	tmp := t.TempDir()
	paths := &RuntimePaths{
		WebRoot:     tmp,
		DataDir:     tmp,
		StorageDir:  filepath.Join(tmp, "storage"),
		ConfigFile:  filepath.Join(tmp, "config.json"),
		RuntimeFile: filepath.Join(tmp, "runtime.json"),
		SQLiteFile:  filepath.Join(tmp, "storage", "melenudos.sqlite"),
	}
	cfg := DefaultConfig()
	cfg.Host = "127.0.0.1"
	cfg.Port = busyPort
	cfg.PHPBin = "/nonexistent-php-for-unit-test"
	cfg.Domain = "music.local"

	srv := NewMelenudosServer(paths, cfg, NewRingLogger(50, ""), nil)
	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()

	if err := srv.Start(ctx); err != nil {
		t.Fatalf("expected auto-fallback start to succeed even when port %d is busy, got: %v", busyPort, err)
	}
	defer srv.Stop()

	activePort := srv.ActivePort()
	if activePort == busyPort || activePort <= 0 {
		t.Fatalf("expected fallback port different from busyPort=%d, got %d", busyPort, activePort)
	}
	conflict, reason := srv.PortConflict()
	if !conflict || reason == "" {
		t.Fatalf("expected port conflict flag & reason, got conflict=%v reason=%q", conflict, reason)
	}

	// 2. Verificar que runtime.json refleja el puerto activo real
	rawRT, err := os.ReadFile(paths.RuntimeFile)
	if err != nil {
		t.Fatalf("expected runtime.json to exist: %v", err)
	}
	var st RuntimeState
	if err := json.Unmarshal(rawRT, &st); err != nil {
		t.Fatalf("invalid runtime.json: %v", err)
	}
	if st.App != "melenudos" || st.ActivePort != activePort || st.ConfiguredPort != busyPort || !st.PortConflict {
		t.Fatalf("unexpected runtime state: %+v", st)
	}

	// 3. Verificar /_control/api/check-port sobre el puerto ocupado
	resp, err := http.Get(fmt.Sprintf("http://127.0.0.1:%d/_control/api/check-port?port=%d", activePort, busyPort))
	if err != nil {
		t.Fatalf("check-port request failed: %v", err)
	}
	defer resp.Body.Close()
	var chk map[string]any
	if err := json.NewDecoder(resp.Body).Decode(&chk); err != nil {
		t.Fatal(err)
	}
	if avail, _ := chk["available"].(bool); avail {
		t.Fatalf("expected busyPort %d to report available=false, got %+v", busyPort, chk)
	}
	if sug, _ := chk["suggested_port"].(float64); int(sug) <= 0 || int(sug) == busyPort {
		t.Fatalf("expected valid suggested_port, got %+v", chk)
	}

	// 4. Verificar que intentar guardar otro puerto ocupado en POST /_control/api/config devuelve 409 Conflict
	payload := fmt.Sprintf(`{"port":%d,"host":"127.0.0.1","library_path":"%s","db_driver":"sqlite"}`, busyPort2, filepath.ToSlash(tmp))
	reqCfg, _ := http.NewRequest(http.MethodPost, fmt.Sprintf("http://127.0.0.1:%d/_control/api/config", activePort), strings.NewReader(payload))
	reqCfg.Header.Set("Content-Type", "application/json")
	reqCfg.Header.Set("X-Control-Token", srv.controlToken)
	respCfg, err := http.DefaultClient.Do(reqCfg)
	if err != nil {
		t.Fatal(err)
	}
	defer respCfg.Body.Close()
	if respCfg.StatusCode != http.StatusConflict {
		t.Fatalf("expected 409 Conflict when saving busy port %d, got %d", busyPort2, respCfg.StatusCode)
	}

	// 5. Detener servidor y verificar limpieza de runtime.json
	srv.Stop()
	if _, err := os.Stat(paths.RuntimeFile); !os.IsNotExist(err) {
		t.Fatalf("expected runtime.json to be removed on Stop()")
	}
}
