#!/usr/bin/env bash
# Fase 0 · Paso 1 — Instala las dependencias del sistema con Homebrew (macOS).
# Idempotente: se puede ejecutar varias veces. NO usa sudo.
# Manual equivalente: docs/setup/INSTALL-MANUAL.md
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
require_macos

command -v brew >/dev/null 2>&1 || [ -x /opt/homebrew/bin/brew ] || [ -x /usr/local/bin/brew ] || \
  die "Falta Homebrew. Instálalo desde https://brew.sh y vuelve a ejecutar este script."
BREW="$(brew_prefix)/bin/brew"

# php: intérprete + php-fpm · nginx · mariadb · ffmpeg (incluye ffprobe) · composer
PACKAGES=(php nginx mariadb ffmpeg composer)

for pkg in "${PACKAGES[@]}"; do
  if "$BREW" list --formula "$pkg" >/dev/null 2>&1; then
    ok "$pkg ya instalado"
  else
    info "Instalando $pkg …"
    "$BREW" install "$pkg"
    ok "$pkg instalado"
  fi
done

# Dependencias PHP del proyecto (getID3 y autoload PSR-4)
cd "$PROJECT_ROOT"
if [ -f composer.json ]; then
  info "composer install …"
  composer install --no-interaction --prefer-dist
  ok "Dependencias Composer instaladas (vendor/)"
fi

ok "Paso 1 completado. Siguiente: scripts/install/02-configure.sh"
