package main

import (
	"bufio"
	"context"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"sync"
	"sync/atomic"
	"time"
)

// RingLogger guarda las últimas N líneas de log en memoria para mostrarlas en tiempo real
// en el Panel de Control sin necesidad de abrir la terminal.
type RingLogger struct {
	mu    sync.RWMutex
	lines []string
	max   int
	file  *os.File
}

func NewRingLogger(maxLines int, logFilePath string) *RingLogger {
	rl := &RingLogger{
		lines: make([]string, 0, maxLines),
		max:   maxLines,
	}
	if logFilePath != "" {
		_ = os.MkdirAll(filepath.Dir(logFilePath), 0o750)
		if f, err := os.OpenFile(logFilePath, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0o640); err == nil {
			rl.file = f
		}
	}
	return rl
}

func (l *RingLogger) Logf(format string, args ...any) {
	msg := fmt.Sprintf("[%s] %s", time.Now().Format("15:04:05"), fmt.Sprintf(format, args...))
	l.mu.Lock()
	if len(l.lines) >= l.max {
		l.lines = append(l.lines[1:], msg)
	} else {
		l.lines = append(l.lines, msg)
	}
	if l.file != nil {
		_, _ = fmt.Fprintln(l.file, msg)
	}
	l.mu.Unlock()
}

func (l *RingLogger) Lines() []string {
	l.mu.RLock()
	defer l.mu.RUnlock()
	out := make([]string, len(l.lines))
	copy(out, l.lines)
	return out
}

func (l *RingLogger) Close() {
	l.mu.Lock()
	defer l.mu.Unlock()
	if l.file != nil {
		_ = l.file.Close()
		l.file = nil
	}
}

type phpWorker struct {
	id      int
	kind    string // "web" o "sse"
	addr    string
	proxy   *httputil.ReverseProxy
	cmd     *exec.Cmd
	healthy atomic.Bool
	mu      sync.Mutex
}

// WorkerPool gestiona un conjunto de procesos PHP independientes en localhost,
// resolviendo la concurrencia tanto en macOS/Linux como en Windows (donde PHP_CLI_SERVER_WORKERS no existe).
type WorkerPool struct {
	kind    string
	count   int
	phpBin  string
	webRoot string
	env     []string
	logger  *RingLogger
	workers []*phpWorker
	rr      atomic.Uint64
	stopCh  chan struct{}
	wg      sync.WaitGroup
	stopped atomic.Bool
}

func NewWorkerPool(kind string, count int, phpBin, webRoot string, env []string, logger *RingLogger) *WorkerPool {
	return &WorkerPool{
		kind:    kind,
		count:   count,
		phpBin:  phpBin,
		webRoot: webRoot,
		env:     env,
		logger:  logger,
		stopCh:  make(chan struct{}),
	}
}

func (p *WorkerPool) Start(ctx context.Context) error {
	if p.phpBin == "" {
		return errors.New("PHP binary not found")
	}
	publicDir := filepath.Join(p.webRoot, "public")
	routerScript := filepath.Join(publicDir, "router.php")
	if _, err := os.Stat(routerScript); err != nil {
		return fmt.Errorf("missing router.php at %s: %w", routerScript, err)
	}

	p.workers = make([]*phpWorker, 0, p.count)
	for i := 0; i < p.count; i++ {
		port, err := pickFreePort()
		if err != nil {
			p.Stop()
			return err
		}
		addr := fmt.Sprintf("127.0.0.1:%d", port)
		target, _ := url.Parse("http://" + addr)

		transport := &http.Transport{
			Proxy:                 nil,
			DialContext:           (&net.Dialer{Timeout: 4 * time.Second, KeepAlive: 30 * time.Second}).DialContext,
			MaxIdleConns:          32,
			IdleConnTimeout:       45 * time.Second,
			ResponseHeaderTimeout: 65 * time.Second,
		}
		if p.kind == "sse" {
			transport.ResponseHeaderTimeout = 0 // Sin corte en cabeceras SSE
		}

		rp := httputil.NewSingleHostReverseProxy(target)
		rp.Transport = transport
		if p.kind == "sse" {
			rp.FlushInterval = -1 // Flush inmediato de eventos SSE sin buffering
		}

		w := &phpWorker{
			id:    i + 1,
			kind:  p.kind,
			addr:  addr,
			proxy: rp,
		}
		p.workers = append(p.workers, w)

		p.wg.Add(1)
		go p.supervise(w, publicDir, routerScript)
	}

	// Esperar hasta que al menos 1 worker esté listo (máx. 8 segundos)
	deadline := time.Now().Add(8 * time.Second)
	for time.Now().Before(deadline) {
		if p.ActiveCount() > 0 {
			return nil
		}
		select {
		case <-ctx.Done():
			p.Stop()
			return ctx.Err()
		case <-time.After(100 * time.Millisecond):
		}
	}
	if p.ActiveCount() == 0 {
		p.Stop()
		return fmt.Errorf("PHP %s worker pool failed to start within timeout", p.kind)
	}
	return nil
}

func (p *WorkerPool) supervise(w *phpWorker, publicDir, routerScript string) {
	defer p.wg.Done()
	for !p.stopped.Load() {
		args := []string{
			"-d", "date.timezone=UTC",
			"-d", "display_errors=0",
			"-d", "log_errors=1",
			"-d", "upload_max_filesize=20M",
			"-d", "post_max_size=25M",
			"-d", "memory_limit=256M",
			"-S", w.addr,
			"-t", publicDir,
			routerScript,
		}
		cmd := exec.Command(p.phpBin, args...)
		cmd.Dir = p.webRoot
		cmd.Env = p.env
		hideWindow(cmd)

		stderr, _ := cmd.StderrPipe()
		if err := cmd.Start(); err != nil {
			p.logger.Logf("ERROR [%s#%d] failed to launch PHP: %v", w.kind, w.id, err)
			select {
			case <-p.stopCh:
				return
			case <-time.After(2 * time.Second):
				continue
			}
		}

		w.mu.Lock()
		w.cmd = cmd
		w.mu.Unlock()

		// Leer stderr del worker sin bloquear (solo avisos/errores relevantes)
		go p.drainStderr(w, stderr)

		// Esperar a que el puerto TCP responda antes de marcarlo sano
		ready := waitForTCP(w.addr, 4*time.Second)
		if ready && !p.stopped.Load() {
			w.healthy.Store(true)
		}

		err := cmd.Wait()
		w.healthy.Store(false)

		if p.stopped.Load() {
			return
		}
		p.logger.Logf("WARN [%s#%d] PHP worker exited (%v), restarting...", w.kind, w.id, err)
		select {
		case <-p.stopCh:
			return
		case <-time.After(500 * time.Millisecond):
		}
	}
}

func (p *WorkerPool) drainStderr(w *phpWorker, r io.Reader) {
	if r == nil {
		return
	}
	sc := bufio.NewScanner(r)
	for sc.Scan() {
		line := strings.TrimSpace(sc.Text())
		if line == "" {
			continue
		}
		// Filtrar ruido normal del servidor embebido PHP (Accepted/Closing/Development Server)
		if strings.Contains(line, "Accepted") ||
			strings.Contains(line, "Closing") ||
			strings.Contains(line, "Development Server") ||
			strings.Contains(line, "Document root is") {
			continue
		}
		p.logger.Logf("[php-%s#%d] %s", w.kind, w.id, line)
	}
}

func (p *WorkerPool) NextWorker() *phpWorker {
	n := len(p.workers)
	if n == 0 {
		return nil
	}
	start := int(p.rr.Add(1) % uint64(n))
	for i := 0; i < n; i++ {
		w := p.workers[(start+i)%n]
		if w.healthy.Load() {
			return w
		}
	}
	return p.workers[start]
}

func (p *WorkerPool) ActiveCount() int {
	cnt := 0
	for _, w := range p.workers {
		if w.healthy.Load() {
			cnt++
		}
	}
	return cnt
}

func (p *WorkerPool) Stop() {
	if !p.stopped.CompareAndSwap(false, true) {
		return
	}
	close(p.stopCh)
	for _, w := range p.workers {
		w.healthy.Store(false)
		w.mu.Lock()
		cmd := w.cmd
		w.mu.Unlock()
		killProcessTree(cmd)
	}
	done := make(chan struct{})
	go func() {
		p.wg.Wait()
		close(done)
	}()
	select {
	case <-done:
	case <-time.After(3 * time.Second):
	}
}

func pickFreePort() (int, error) {
	ln, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		return 0, err
	}
	defer ln.Close()
	return ln.Addr().(*net.TCPAddr).Port, nil
}

func waitForTCP(addr string, timeout time.Duration) bool {
	deadline := time.Now().Add(timeout)
	for time.Now().Before(deadline) {
		conn, err := net.DialTimeout("tcp", addr, 250*time.Millisecond)
		if err == nil {
			_ = conn.Close()
			return true
		}
		time.Sleep(60 * time.Millisecond)
	}
	return false
}
