#!/usr/bin/env bash
# Fase 0 · Paso 3 — Gestiona los servicios (Nginx, PHP-FPM, MariaDB) mediante
# `brew services` (LaunchAgents de usuario en ~/Library/LaunchAgents).
# Uso: 03-services.sh {start|stop|restart|status}
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
require_macos

BREW="$(brew_prefix)/bin/brew"
SERVICES=(mariadb php nginx)   # orden de arranque
action="${1:-status}"

case "$action" in
  start|restart)
    # La BD primero; Nginx el último (necesita los sockets de PHP-FPM).
    for s in "${SERVICES[@]}"; do "$BREW" services "$action" "$s" >/dev/null; ok "$s: $action"; done
    ;;
  stop)
    # Orden inverso
    for ((i=${#SERVICES[@]}-1; i>=0; i--)); do
      "$BREW" services stop "${SERVICES[$i]}" >/dev/null; ok "${SERVICES[$i]}: stop"
    done
    ;;
  status)
    "$BREW" services list | grep -E '^(Name|mariadb|php|nginx)\b' || true
    ;;
  *)
    die "Uso: $0 {start|stop|restart|status}"
    ;;
esac
