//go:build linux

package main

import (
	"os/exec"
)

func openAppWindow(urlStr string) {
	// Intentar abrir en ventana dedicada estilo app nativa con Chrome/Chromium/Brave/Edge
	browsers := []string{"google-chrome", "chromium", "chromium-browser", "brave-browser", "microsoft-edge"}
	for _, b := range browsers {
		if bin, err := exec.LookPath(b); err == nil {
			cmd := exec.Command(bin, "--app="+urlStr)
			if err := cmd.Start(); err == nil {
				return
			}
		}
	}
	// Fallback universal en Linux desktop
	_ = exec.Command("xdg-open", urlStr).Start()
}

func runPlatformLoop(srv *MelenudosServer, headless bool, quitCh <-chan struct{}) {
	<-quitCh
}
