#!/usr/bin/env bash
# Funciones comunes para los scripts de instalación y mantenimiento de Melenudos.
# Se carga con:  source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
# Compatible con bash 3.2 (el de macOS) y bash 5 (Linux).

set -euo pipefail

# Raíz del proyecto = dos niveles por encima de scripts/<carpeta>/
LIB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$LIB_DIR/../.." && pwd)"
export PROJECT_ROOT

# ── Salida ──────────────────────────────────────────────────────
if [ -t 1 ]; then
  C_OK=$'\033[32m'; C_WARN=$'\033[33m'; C_ERR=$'\033[31m'; C_DIM=$'\033[2m'; C_OFF=$'\033[0m'
else
  C_OK=""; C_WARN=""; C_ERR=""; C_DIM=""; C_OFF=""
fi
info() { printf '%s\n' "${C_DIM}•${C_OFF} $*"; }
ok()   { printf '%s\n' "${C_OK}✔${C_OFF} $*"; }
warn() { printf '%s\n' "${C_WARN}!${C_OFF} $*" >&2; }
die()  { printf '%s\n' "${C_ERR}✘${C_OFF} $*" >&2; exit 1; }

# ── Sistema operativo ───────────────────────────────────────────
detect_os() {
  case "$(uname -s)" in
    Darwin) echo macos ;;
    Linux)  echo linux ;;
    *)      echo unsupported ;;
  esac
}

require_macos() {
  [ "$(detect_os)" = "macos" ] || die "Este script es solo para macOS. En Linux sigue docs/setup/INSTALL-MANUAL.md."
}

# Prefijo de Homebrew (/opt/homebrew en Apple Silicon, /usr/local en Intel)
brew_prefix() {
  if command -v brew >/dev/null 2>&1; then brew --prefix
  elif [ -x /opt/homebrew/bin/brew ]; then echo /opt/homebrew
  elif [ -x /usr/local/bin/brew ]; then echo /usr/local
  else die "Homebrew no está instalado. Ver docs/setup/INSTALL-MANUAL.md, paso 1."
  fi
}

# ── .env ────────────────────────────────────────────────────────
# Carga .env en el entorno del script (los valores no llevan comentarios inline).
load_env() {
  local f="$PROJECT_ROOT/.env"
  [ -f "$f" ] || die "No existe $f. Ejecuta scripts/install/02-configure.sh primero."
  set -a
  # shellcheck disable=SC1090
  . "$f"
  set +a
  STORAGE_PATH="${STORAGE_PATH:-$PROJECT_ROOT/storage}"
  # Biblioteca: si LIBRARY_PATH está vacío, se usa la carpeta Música del usuario
  # (~/Music en macOS y Linux). Se admite el prefijo "~/".
  LIBRARY_PATH="${LIBRARY_PATH:-$HOME/Music}"
  case "$LIBRARY_PATH" in "~"|"~/"*) LIBRARY_PATH="$HOME${LIBRARY_PATH#\~}";; esac
  LIBRARY_PATH="${LIBRARY_PATH%/}"
  export STORAGE_PATH LIBRARY_PATH
}

# ── Plantillas ──────────────────────────────────────────────────
# render_template <entrada.tpl> <salida>
# Sustituye @@VARIABLE@@ por el valor de la variable de entorno VARIABLE.
render_template() {
  local in="$1" out="$2" vars sed_args=() v val
  vars="$(grep -o '@@[A-Z_]*@@' "$in" | sort -u | tr -d '@' || true)"
  for v in $vars; do
    val="${!v:-}"
    [ -n "$val" ] || die "Variable $v requerida por $(basename "$in") no está definida."
    val="${val//\\/\\\\}"; val="${val//|/\\|}"; val="${val//&/\\&}"
    sed_args+=(-e "s|@@${v}@@|${val}|g")
  done
  mkdir -p "$(dirname "$out")"
  if [ ${#sed_args[@]} -gt 0 ]; then sed "${sed_args[@]}" "$in" > "$out"; else cp "$in" "$out"; fi
}

# Enlaza <origen> en <destino>; si <destino> es un fichero real, lo respalda una vez.
link_with_backup() {
  local src="$1" dst="$2"
  if [ -e "$dst" ] && [ ! -L "$dst" ] && [ ! -e "$dst.melenudos-orig" ]; then
    mv "$dst" "$dst.melenudos-orig"
    info "Copia del original: $dst.melenudos-orig"
  fi
  ln -sfn "$src" "$dst"
}
