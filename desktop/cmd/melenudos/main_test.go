package main

import (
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
