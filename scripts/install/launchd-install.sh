#!/usr/bin/env bash
# Instala / desinstala una tarea programada de Melenudos como LaunchAgent de usuario.
#
# Uso:
#   launchd-install.sh install   <nombre> <script-relativo> <intervalo-segundos>
#   launchd-install.sh uninstall <nombre>
#   launchd-install.sh list
#
# Ejemplo (backup diario de la BD):
#   scripts/install/launchd-install.sh install db-backup scripts/maintenance/backup-db.sh 86400
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
require_macos

AGENTS="$HOME/Library/LaunchAgents"
cmd="${1:-}"

case "$cmd" in
  install)
    name="${2:-}"; script="${3:-}"; interval="${4:-}"
    [[ "$name" =~ ^[a-z0-9-]+$ ]]      || die "nombre inválido (a-z, 0-9, guiones)"
    [[ "$interval" =~ ^[0-9]+$ ]]      || die "intervalo debe ser entero (segundos)"
    [ -f "$PROJECT_ROOT/$script" ]     || die "No existe $script"
    load_env
    export BREW_PREFIX="$(brew_prefix)" JOB_NAME="$name" JOB_INTERVAL="$interval" \
           JOB_SCRIPT="$PROJECT_ROOT/$script"
    out="$PROJECT_ROOT/config/generated/launchd/com.melenudos.$name.plist"
    render_template "$PROJECT_ROOT/config/templates/launchd/job.plist.tpl" "$out"
    plutil -lint "$out" >/dev/null || die "plist inválido"
    mkdir -p "$AGENTS"
    cp "$out" "$AGENTS/"
    uid="$(id -u)"
    launchctl bootout "gui/$uid/com.melenudos.$name" 2>/dev/null || true
    launchctl bootstrap "gui/$uid" "$AGENTS/com.melenudos.$name.plist"
    ok "Tarea com.melenudos.$name instalada (cada ${interval}s)"
    ;;
  uninstall)
    name="${2:-}"; [[ "$name" =~ ^[a-z0-9-]+$ ]] || die "nombre inválido"
    launchctl bootout "gui/$(id -u)/com.melenudos.$name" 2>/dev/null || true
    rm -f "$AGENTS/com.melenudos.$name.plist"
    ok "Tarea com.melenudos.$name eliminada"
    ;;
  list)
    launchctl list | grep -E 'PID|com\.melenudos\.' || echo "(sin tareas com.melenudos.*)"
    ;;
  *)
    die "Uso: $0 {install <nombre> <script> <segundos>|uninstall <nombre>|list}"
    ;;
esac
