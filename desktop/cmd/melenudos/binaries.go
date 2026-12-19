package main

import (
	"bytes"
	"context"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strings"
	"time"
)

// BinaryStatus resume los ejecutables externos detectados en el sistema o empaquetados.
type BinaryStatus struct {
	PHPPath       string   `json:"php_path"`
	PHPVersion    string   `json:"php_version"`
	PHPModulesOK  bool     `json:"php_modules_ok"`
	MissingMods   []string `json:"missing_modules"`
	FFmpegPath    string   `json:"ffmpeg_path"`
	FFprobePath   string   `json:"ffprobe_path"`
	SQLiteReady   bool     `json:"sqlite_ready"`
	MariaDBReady  bool     `json:"mariadb_ready"`
}

func DetectBinaries(cfg AppConfig, paths *RuntimePaths) BinaryStatus {
	st := BinaryStatus{}
	st.PHPPath = findExecutable("php", cfg.PHPBin, paths.BinDir)
	st.FFmpegPath = findExecutable("ffmpeg", cfg.FFmpegBin, paths.BinDir)
	st.FFprobePath = findExecutable("ffprobe", cfg.FFprobeBin, paths.BinDir)

	if st.PHPPath != "" {
		st.PHPVersion, st.MissingMods, st.SQLiteReady, st.MariaDBReady = inspectPHP(st.PHPPath)
		st.PHPModulesOK = len(st.MissingMods) == 0
	}
	return st
}

func findExecutable(name, configured, bundledBinDir string) string {
	if configured != "" {
		expanded := ExpandUserPath(configured)
		if isRunnable(expanded) {
			return expanded
		}
	}

	exts := []string{""}
	if runtime.GOOS == "windows" {
		exts = []string{".exe", ".cmd", ".bat", ""}
	}

	// 1. Buscar en directorio bin/ empaquetado junto a la app
	if bundledBinDir != "" {
		for _, ext := range exts {
			cand := filepath.Join(bundledBinDir, name+ext)
			if isRunnable(cand) {
				return cand
			}
		}
	}

	// 2. Buscar en PATH del sistema
	if found, err := exec.LookPath(name); err == nil && isRunnable(found) {
		return found
	}

	// 3. Directorios habituales por SO (macOS launchd/Finder no hereda /opt/homebrew/bin)
	var extraDirs []string
	switch runtime.GOOS {
	case "darwin":
		extraDirs = []string{"/opt/homebrew/bin", "/usr/local/bin", "/usr/bin"}
	case "linux":
		extraDirs = []string{"/usr/local/bin", "/usr/bin", "/bin", "/snap/bin"}
	case "windows":
		extraDirs = windowsCommonDirs()
	}

	for _, dir := range extraDirs {
		if dir == "" {
			continue
		}
		for _, ext := range exts {
			cand := filepath.Join(dir, name+ext)
			if isRunnable(cand) {
				return cand
			}
		}
	}
	return ""
}

func windowsCommonDirs() []string {
	dirs := []string{
		`C:\php`,
		`C:\Program Files\PHP`,
		`C:\Program Files\PHP\v8.4`,
		`C:\Program Files\PHP\v8.3`,
		`C:\xampp\php`,
		`C:\ffmpeg\bin`,
		`C:\Program Files\ffmpeg\bin`,
		`C:\ProgramData\chocolatey\bin`,
	}
	if local := os.Getenv("LOCALAPPDATA"); local != "" {
		dirs = append(dirs, filepath.Join(local, "Microsoft", "WinGet", "Links"))
		// WinGet PHP installs under Packages/PHP.PHP.*
		if matches, err := filepath.Glob(filepath.Join(local, "Microsoft", "WinGet", "Packages", "PHP.*")); err == nil {
			dirs = append(dirs, matches...)
		}
	}
	if home, err := os.UserHomeDir(); err == nil {
		dirs = append(dirs, filepath.Join(home, "scoop", "shims"))
	}
	// Laragon installations
	if matches, err := filepath.Glob(`C:\laragon\bin\php\php-*`); err == nil {
		dirs = append(dirs, matches...)
	}
	return dirs
}

func isRunnable(p string) bool {
	info, err := os.Stat(p)
	if err != nil || info.IsDir() {
		return false
	}
	if runtime.GOOS == "windows" {
		return true
	}
	return info.Mode()&0o111 != 0
}

func inspectPHP(phpBin string) (version string, missing []string, sqliteReady bool, mysqlReady bool) {
	ctx, cancel := context.WithTimeout(context.Background(), 4*time.Second)
	defer cancel()

	// Comprobar versión y extensiones en una única invocación rápida de PHP
	code := `echo PHP_VERSION . "\n" . implode(",", array_map("strtolower", get_loaded_extensions()));`
	cmd := exec.CommandContext(ctx, phpBin, "-r", code)
	hideWindow(cmd)
	var out bytes.Buffer
	cmd.Stdout = &out
	if err := cmd.Run(); err != nil {
		return "", []string{"exec-failed"}, false, false
	}

	lines := strings.Split(strings.TrimSpace(out.String()), "\n")
	if len(lines) > 0 {
		version = strings.TrimSpace(lines[0])
	}
	loaded := map[string]bool{}
	if len(lines) > 1 {
		for _, m := range strings.Split(lines[1], ",") {
			loaded[strings.TrimSpace(strings.ToLower(m))] = true
		}
	}

	sqliteReady = loaded["pdo_sqlite"]
	mysqlReady = loaded["pdo_mysql"]

	required := []string{"pdo", "mbstring", "gd", "fileinfo", "openssl", "json", "session"}
	for _, req := range required {
		if !loaded[req] {
			missing = append(missing, req)
		}
	}
	if !sqliteReady && !mysqlReady {
		missing = append(missing, "pdo_sqlite|pdo_mysql")
	}
	return version, missing, sqliteReady, mysqlReady
}
