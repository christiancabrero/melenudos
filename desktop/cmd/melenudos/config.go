package main

import (
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"os"
	"path/filepath"
	"runtime"
	"strings"
)

const AppVersion = "1.0.0"

// AppConfig almacena la configuración persistente de la aplicación de escritorio
// en el directorio de datos nativo del sistema operativo.
type AppConfig struct {
	Host        string `json:"host"`          // "127.0.0.1" (solo local) o "0.0.0.0" (red local LAN)
	Port        int    `json:"port"`          // Puerto HTTP local (por defecto 8080)
	Domain      string `json:"domain"`        // Dominio personalizado opcional (ej. music.midominio.com)
	UseHTTPS    bool   `json:"use_https"`     // Activo cuando un proxy inverso (Nginx/Caddy/Cloudflare) sirve HTTPS
	LibraryPath string `json:"library_path"`  // Carpeta de música (solo lectura)
	DBDriver    string `json:"db_driver"`     // "sqlite" (por defecto) o "mysql" (MariaDB externo)
	DBHost      string `json:"db_host"`       // Solo si db_driver == "mysql"
	DBPort      int    `json:"db_port"`       // Solo si db_driver == "mysql"
	DBName      string `json:"db_name"`       // Solo si db_driver == "mysql"
	DBUser      string `json:"db_user"`       // Solo si db_driver == "mysql"
	DBPass      string `json:"db_pass"`       // Solo si db_driver == "mysql"
	PHPBin      string `json:"php_bin"`       // Ruta personalizada opcional de PHP
	FFmpegBin   string `json:"ffmpeg_bin"`    // Ruta personalizada opcional de FFmpeg
	FFprobeBin  string `json:"ffprobe_bin"`   // Ruta personalizada opcional de FFprobe
	WebWorkers  int    `json:"web_workers"`   // Número de workers PHP para HTTP general
	SSEWorkers  int    `json:"sse_workers"`   // Número de workers PHP dedicados a Playflow SSE
	AutoOpen    bool   `json:"auto_open"`     // Abrir navegador/ventana al arrancar
	Language    string `json:"language"`      // en, es, fr, ja, zh
	AppKey      string `json:"app_key"`       // Clave aleatoria local
}

// RuntimePaths reúne todos los directorios resueltos de forma multiplataforma.
type RuntimePaths struct {
	WebRoot     string // Raíz de la aplicación PHP (app/, public/, vendor/, database/, templates/)
	DataDir     string // Directorio persistente de datos de usuario del SO
	StorageDir  string // Subdirectorio storage/ dentro de DataDir (logs, covers, avatars, transcodes, sessions, sqlite)
	ConfigFile  string // config.json dentro de DataDir
	RuntimeFile string // runtime.json con puerto activo y estado en vivo (para macOS app y detección de instancia)
	SQLiteFile  string // melenudos.sqlite dentro de StorageDir
	BinDir      string // Directorio opcional de binarios empaquetados (bin/)
}

// DefaultDataDir devuelve el directorio de datos estándar según el SO:
// - macOS:   ~/Library/Application Support/Melenudos
// - Windows: %LOCALAPPDATA%\Melenudos
// - Linux:   $XDG_DATA_HOME/melenudos o ~/.local/share/melenudos
func DefaultDataDir() (string, error) {
	if override := strings.TrimSpace(os.Getenv("MELENUDOS_DATA_DIR")); override != "" {
		return filepath.Clean(override), nil
	}
	home, err := os.UserHomeDir()
	if err != nil {
		return "", err
	}
	switch runtime.GOOS {
	case "darwin":
		return filepath.Join(home, "Library", "Application Support", "Melenudos"), nil
	case "windows":
		if local := strings.TrimSpace(os.Getenv("LOCALAPPDATA")); local != "" {
			return filepath.Join(local, "Melenudos"), nil
		}
		return filepath.Join(home, "AppData", "Local", "Melenudos"), nil
	default:
		if xdg := strings.TrimSpace(os.Getenv("XDG_DATA_HOME")); xdg != "" {
			return filepath.Join(xdg, "melenudos"), nil
		}
		return filepath.Join(home, ".local", "share", "melenudos"), nil
	}
}

// DefaultMusicDir devuelve la carpeta de música por defecto del usuario en el SO actual.
func DefaultMusicDir() string {
	home, err := os.UserHomeDir()
	if err != nil {
		return "."
	}
	return filepath.Join(home, "Music")
}

// ResolveRuntimePaths localiza la raíz web PHP (empaquetada o en desarrollo) y prepara DataDir.
func ResolveRuntimePaths(explicitWebRoot, explicitDataDir string) (*RuntimePaths, error) {
	webRoot, err := findWebRoot(explicitWebRoot)
	if err != nil {
		return nil, err
	}

	dataDir := strings.TrimSpace(explicitDataDir)
	if dataDir == "" {
		dataDir, err = DefaultDataDir()
		if err != nil {
			return nil, err
		}
	}
	dataDir = filepath.Clean(dataDir)
	storageDir := filepath.Join(dataDir, "storage")

	// Crear estructura de almacenamiento persistente (el usuario siempre tiene permisos aquí)
	subdirs := []string{"logs", "sessions", "covers", "avatars", "transcodes", "cache", "backups", "run"}
	for _, sub := range subdirs {
		if err := os.MkdirAll(filepath.Join(storageDir, sub), 0o750); err != nil {
			return nil, fmt.Errorf("creating storage subdir %s: %w", sub, err)
		}
	}

	binDir := ""
	if exe, err := os.Executable(); err == nil {
		exeDir := filepath.Dir(exe)
		for _, cand := range []string{
			filepath.Join(exeDir, "bin"),
			filepath.Join(exeDir, "..", "Resources", "bin"),
			filepath.Join(webRoot, "bin"),
		} {
			if st, err := os.Stat(cand); err == nil && st.IsDir() {
				binDir = filepath.Clean(cand)
				break
			}
		}
	}

	return &RuntimePaths{
		WebRoot:     webRoot,
		DataDir:     dataDir,
		StorageDir:  storageDir,
		ConfigFile:  filepath.Join(dataDir, "config.json"),
		RuntimeFile: filepath.Join(dataDir, "runtime.json"),
		SQLiteFile:  filepath.Join(storageDir, "melenudos.sqlite"),
		BinDir:      binDir,
	}, nil
}

func findWebRoot(explicit string) (string, error) {
	var candidates []string
	if strings.TrimSpace(explicit) != "" {
		candidates = append(candidates, explicit)
	}
	if envRoot := strings.TrimSpace(os.Getenv("MELENUDOS_WEB_ROOT")); envRoot != "" {
		candidates = append(candidates, envRoot)
	}
	if exe, err := os.Executable(); err == nil {
		exeDir := filepath.Dir(exe)
		candidates = append(candidates,
			filepath.Join(exeDir, "web"),
			filepath.Join(exeDir, "..", "Resources", "web"),
			filepath.Join(exeDir, "..", "share", "melenudos", "web"),
			filepath.Join(exeDir, "..", ".."),
			exeDir,
		)
	}
	if cwd, err := os.Getwd(); err == nil {
		candidates = append(candidates, cwd, filepath.Join(cwd, ".."), filepath.Join(cwd, "..", ".."))
	}

	for _, c := range candidates {
		abs, err := filepath.Abs(c)
		if err != nil {
			continue
		}
		if isValidWebRoot(abs) {
			return abs, nil
		}
	}
	return "", errors.New("could not locate Melenudos web root (public/index.php + app/Core/Application.php)")
}

func isValidWebRoot(dir string) bool {
	if _, err := os.Stat(filepath.Join(dir, "public", "index.php")); err != nil {
		return false
	}
	if _, err := os.Stat(filepath.Join(dir, "app", "Core", "Application.php")); err != nil {
		return false
	}
	return true
}

func DefaultConfig() AppConfig {
	keyBytes := make([]byte, 24)
	_, _ = rand.Read(keyBytes)

	workers := 4
	sseWorkers := 4
	if runtime.GOOS != "windows" {
		workers = 6
		sseWorkers = 6
	}

	return AppConfig{
		Host:        "127.0.0.1",
		Port:        8080,
		LibraryPath: DefaultMusicDir(),
		DBDriver:    "sqlite",
		DBHost:      "127.0.0.1",
		DBPort:      3306,
		DBName:      "melenudos",
		DBUser:      "melenudos",
		DBPass:      "",
		WebWorkers:  workers,
		SSEWorkers:  sseWorkers,
		AutoOpen:    true,
		Language:    "en",
		AppKey:      hex.EncodeToString(keyBytes),
	}
}

func LoadConfig(path string) (AppConfig, error) {
	cfg := DefaultConfig()
	data, err := os.ReadFile(path)
	if err != nil {
		if os.IsNotExist(err) {
			_ = SaveConfig(path, cfg)
			return cfg, nil
		}
		return cfg, err
	}
	if err := json.Unmarshal(data, &cfg); err != nil {
		return cfg, err
	}
	cfg.Normalize()
	return cfg, nil
}

func SaveConfig(path string, cfg AppConfig) error {
	cfg.Normalize()
	if err := os.MkdirAll(filepath.Dir(path), 0o750); err != nil {
		return err
	}
	b, err := json.MarshalIndent(cfg, "", "  ")
	if err != nil {
		return err
	}
	return os.WriteFile(path, b, 0o600)
}

func (c *AppConfig) Normalize() {
	c.Host = strings.TrimSpace(c.Host)
	if c.Host != "0.0.0.0" && c.Host != "127.0.0.1" && c.Host != "::1" {
		c.Host = "127.0.0.1"
	}
	if c.Port < 1024 || c.Port > 65535 {
		if c.Port != 80 && c.Port != 443 {
			c.Port = 8080
		}
	}
	c.Domain = SanitizeDomain(c.Domain)
	if c.Domain == "" {
		c.UseHTTPS = false
	}
	c.LibraryPath = ExpandUserPath(c.LibraryPath)
	if c.LibraryPath == "" {
		c.LibraryPath = DefaultMusicDir()
	}
	c.DBDriver = strings.ToLower(strings.TrimSpace(c.DBDriver))
	if c.DBDriver != "mysql" && c.DBDriver != "sqlite" {
		c.DBDriver = "sqlite"
	}
	if c.DBPort <= 0 || c.DBPort > 65535 {
		c.DBPort = 3306
	}
	if c.WebWorkers < 2 || c.WebWorkers > 24 {
		c.WebWorkers = 4
	}
	if c.SSEWorkers < 2 || c.SSEWorkers > 24 {
		c.SSEWorkers = 4
	}
	switch strings.ToLower(strings.TrimSpace(c.Language)) {
	case "en", "es", "fr", "ja", "zh":
		c.Language = strings.ToLower(strings.TrimSpace(c.Language))
	default:
		c.Language = "en"
	}
	if c.AppKey == "" {
		b := make([]byte, 24)
		_, _ = rand.Read(b)
		c.AppKey = hex.EncodeToString(b)
	}
}

// ExpandUserPath expande ~ o ~/ y normaliza separadores nativos de Windows/Unix.
func ExpandUserPath(p string) string {
	p = strings.TrimSpace(p)
	if p == "" {
		return ""
	}
	if p == "~" || strings.HasPrefix(p, "~/") || strings.HasPrefix(p, `~\`) {
		if home, err := os.UserHomeDir(); err == nil {
			p = filepath.Join(home, p[1:])
		}
	}
	return filepath.Clean(p)
}

// SanitizeDomain limpia un dominio o IP introducido por el usuario, eliminando esquema y rutas.
func SanitizeDomain(raw string) string {
	d := strings.TrimSpace(raw)
	if d == "" {
		return ""
	}
	lower := strings.ToLower(d)
	lower = strings.TrimPrefix(lower, "https://")
	lower = strings.TrimPrefix(lower, "http://")
	if idx := strings.IndexAny(lower, "/?#"); idx >= 0 {
		lower = lower[:idx]
	}
	lower = strings.TrimSpace(strings.TrimSuffix(lower, "."))
	if lower == "" {
		return ""
	}
	// Si el usuario incluyó :puerto en el campo dominio, conservar solo el host
	if host, _, err := net.SplitHostPort(lower); err == nil {
		lower = host
	}
	// Permitir solo caracteres válidos de hostname / IPv4 / IPv6
	for _, r := range lower {
		isAllowed := (r >= 'a' && r <= 'z') || (r >= '0' && r <= '9') || r == '-' || r == '.' || r == ':'
		if !isAllowed {
			return ""
		}
	}
	return lower
}

// PublicURL construye la URL pública si el usuario configuró un dominio personalizado.
func (c AppConfig) PublicURL(activePort int) string {
	d := SanitizeDomain(c.Domain)
	if d == "" {
		return ""
	}
	if activePort <= 0 {
		activePort = c.Port
	}
	if c.UseHTTPS {
		return "https://" + d
	}
	if activePort == 80 {
		return "http://" + d
	}
	return fmt.Sprintf("http://%s:%d", d, activePort)
}

// BuildWorkerEnv construye las variables de entorno inyectadas a cada worker PHP y al escáner.
func BuildWorkerEnv(cfg AppConfig, paths *RuntimePaths, bins BinaryStatus, activePort int) []string {
	if activePort <= 0 {
		activePort = cfg.Port
	}
	appURL := fmt.Sprintf("http://127.0.0.1:%d", activePort)
	if pub := cfg.PublicURL(activePort); pub != "" {
		appURL = pub
	}
	forceHTTPS := "0"
	if cfg.UseHTTPS && cfg.Domain != "" {
		forceHTTPS = "1"
	}

	env := os.Environ()
	overrides := map[string]string{
		"APP_ENV":          "production",
		"APP_DEBUG":        "false",
		"APP_URL":          appURL,
		"APP_DOMAIN":       cfg.Domain,
		"APP_PORT":         fmt.Sprintf("%d", activePort),
		"APP_FORCE_HTTPS":  forceHTTPS,
		"APP_TIMEZONE":     "UTC",
		"STORAGE_PATH":     paths.StorageDir,
		"LIBRARY_PATH":     cfg.LibraryPath,
		"DB_DRIVER":        cfg.DBDriver,
		"DB_SQLITE_PATH":   paths.SQLiteFile,
		"DB_HOST":          cfg.DBHost,
		"DB_PORT":          fmt.Sprintf("%d", cfg.DBPort),
		"DB_NAME":          cfg.DBName,
		"DB_USER":          cfg.DBUser,
		"DB_PASS":          cfg.DBPass,
		"DB_CHARSET":       "utf8mb4",
		"SSE_MAX_DURATION": "25",
	}
	if bins.PHPPath != "" {
		overrides["MELENUDOS_PHP_BIN"] = bins.PHPPath
	}
	if bins.FFmpegPath != "" {
		overrides["FFMPEG_BIN"] = bins.FFmpegPath
	}
	if bins.FFprobePath != "" {
		overrides["FFPROBE_BIN"] = bins.FFprobePath
	}
	if paths.BinDir != "" {
		overrides["MELENUDOS_BIN_DIR"] = paths.BinDir
	}

	// Filtrar duplicados existentes antes de añadir los nuevos valores
	out := make([]string, 0, len(env)+len(overrides))
	for _, kv := range env {
		idx := strings.IndexByte(kv, '=')
		if idx <= 0 {
			continue
		}
		key := kv[:idx]
		if runtime.GOOS == "windows" {
			found := false
			for ok := range overrides {
				if strings.EqualFold(ok, key) {
					found = true
					break
				}
			}
			if found {
				continue
			}
		} else {
			if _, exists := overrides[key]; exists {
				continue
			}
		}
		out = append(out, kv)
	}
	for k, v := range overrides {
		out = append(out, k+"="+v)
	}
	return out
}

// DetectLANIP devuelve la IPv4 local principal de la máquina para compartir en red doméstica.
func DetectLANIP() string {
	ifaces, err := net.Interfaces()
	if err != nil {
		return ""
	}
	for _, iface := range ifaces {
		if iface.Flags&net.FlagUp == 0 || iface.Flags&net.FlagLoopback != 0 {
			continue
		}
		addrs, err := iface.Addrs()
		if err != nil {
			continue
		}
		for _, addr := range addrs {
			var ip net.IP
			switch v := addr.(type) {
			case *net.IPNet:
				ip = v.IP
			case *net.IPAddr:
				ip = v.IP
			}
			if ip == nil || ip.IsLoopback() {
				continue
			}
			if ip4 := ip.To4(); ip4 != nil {
				return ip4.String()
			}
		}
	}
	return ""
}
