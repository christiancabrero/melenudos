//go:build darwin

package main

import (
	"os/exec"
)

func openAppWindow(urlStr string) {
	_ = exec.Command("open", urlStr).Start()
}

func runPlatformLoop(srv *MelenudosServer, headless bool, quitCh <-chan struct{}) {
	<-quitCh
}
