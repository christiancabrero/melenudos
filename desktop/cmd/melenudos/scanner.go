package main

import (
	"bufio"
	"context"
	"fmt"
	"os/exec"
	"path/filepath"
	"strings"
	"sync"
	"time"
)

// RunMigrations ejecuta `php scripts/install/migrate.php up` antes de abrir el tráfico HTTP,
// creando o actualizando automáticamente las tablas SQLite/MariaDB en un entorno nuevo.
func RunMigrations(ctx context.Context, phpBin, webRoot string, env []string, logger *RingLogger) error {
	if phpBin == "" {
		return fmt.Errorf("PHP binary not available")
	}
	script := filepath.Join(webRoot, "scripts", "install", "migrate.php")
	runCtx, cancel := context.WithTimeout(ctx, 30*time.Second)
	defer cancel()

	cmd := exec.CommandContext(runCtx, phpBin, "-d", "date.timezone=UTC", script, "up")
	cmd.Dir = webRoot
	cmd.Env = env
	hideWindow(cmd)

	out, err := cmd.CombinedOutput()
	trimmed := strings.TrimSpace(string(out))
	if trimmed != "" {
		for _, line := range strings.Split(trimmed, "\n") {
			logger.Logf("[migrate] %s", strings.TrimSpace(line))
		}
	}
	if err != nil {
		return fmt.Errorf("database migration failed: %w (%s)", err, trimmed)
	}
	return nil
}

// LibraryScanner coordina escaneos musicales lanzados desde el Panel de Control de la app.
type LibraryScanner struct {
	mu      sync.Mutex
	running bool
	lastMsg string
}

func (s *LibraryScanner) IsRunning() bool {
	s.mu.Lock()
	defer s.mu.Unlock()
	return s.running
}

func (s *LibraryScanner) LastStatus() string {
	s.mu.Lock()
	defer s.mu.Unlock()
	return s.lastMsg
}

func (s *LibraryScanner) Trigger(phpBin, webRoot, scanType string, env []string, logger *RingLogger) error {
	s.mu.Lock()
	if s.running {
		s.mu.Unlock()
		return fmt.Errorf("a library scan is already running")
	}
	if phpBin == "" {
		s.mu.Unlock()
		return fmt.Errorf("PHP binary not found")
	}
	if scanType != "full" && scanType != "incremental" && scanType != "verify" {
		scanType = "incremental"
	}
	s.running = true
	s.lastMsg = "Scanning library (" + scanType + ")..."
	s.mu.Unlock()

	go func() {
		defer func() {
			s.mu.Lock()
			s.running = false
			s.mu.Unlock()
		}()

		script := filepath.Join(webRoot, "scripts", "scanner", "scan.php")
		cmd := exec.Command(phpBin, "-d", "date.timezone=UTC", script, "--type="+scanType)
		cmd.Dir = webRoot
		cmd.Env = env
		hideWindow(cmd)

		stdout, _ := cmd.StdoutPipe()
		cmd.Stderr = cmd.Stdout

		logger.Logf("[scanner] Starting %s scan...", scanType)
		if err := cmd.Start(); err != nil {
			logger.Logf("[scanner] Failed to start: %v", err)
			s.mu.Lock()
			s.lastMsg = "Scan error: " + err.Error()
			s.mu.Unlock()
			return
		}

		sc := bufio.NewScanner(stdout)
		for sc.Scan() {
			line := strings.TrimSpace(sc.Text())
			if line != "" {
				logger.Logf("[scanner] %s", line)
			}
		}

		if err := cmd.Wait(); err != nil {
			logger.Logf("[scanner] Finished with error: %v", err)
			s.mu.Lock()
			s.lastMsg = "Scan failed: " + err.Error()
			s.mu.Unlock()
			return
		}
		logger.Logf("[scanner] Scan completed successfully.")
		s.mu.Lock()
		s.lastMsg = "Last scan completed at " + time.Now().Format("15:04:05")
		s.mu.Unlock()
	}()

	return nil
}
