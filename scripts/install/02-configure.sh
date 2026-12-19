#!/usr/bin/env bash
# Fase 0 · Paso 2 — Genera la configuración (.env + Nginx + PHP-FPM + MariaDB)
# a partir de config/templates/ y la enlaza en Homebrew.
# Idempotente. NO usa sudo. Los ficheros originales de Homebrew se respaldan
# una sola vez con el sufijo .melenudos-orig.
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
require_macos

cd "$PROJECT_ROOT"

# ── 1. .env ─────────────────────────────────────────────────────
if [ ! -f .env ]; then
  command -v openssl >/dev/null || die "Falta openssl para generar la contraseña de BD."
  pass="$(openssl rand -hex 16)"
  sed "s|__GENERATED__|$pass|" .env.example > .env
  chmod 600 .env
  ok ".env creado (contraseña de BD generada, permisos 600)"
else
  ok ".env ya existe (no se toca)"
fi
load_env

# ── 2. Variables derivadas para las plantillas ──────────────────
BREW_PREFIX="$(brew_prefix)"
RUN_USER="$(id -un)"
RUN_GROUP="$(id -gn)"
PHP_MM="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
export BREW_PREFIX RUN_USER RUN_GROUP PHP_MM

# ── 3. Directorios de ejecución ─────────────────────────────────
for d in cache covers transcodes logs sessions avatars run backups; do
  mkdir -p "$STORAGE_PATH/$d"
done
chmod 700 "$STORAGE_PATH/sessions"
mkdir -p "$LIBRARY_PATH"
mkdir -p "$BREW_PREFIX/var/run"
ok "Directorios de storage/ y biblioteca preparados ($LIBRARY_PATH)"

# ── 4. Render de plantillas → config/generated/ ─────────────────
GEN="$PROJECT_ROOT/config/generated"
T="$PROJECT_ROOT/config/templates"
render_template "$T/nginx/nginx.conf.tpl"           "$GEN/nginx/nginx.conf"
render_template "$T/nginx/melenudos.conf.tpl"       "$GEN/nginx/melenudos.conf"
render_template "$T/php-fpm/melenudos-web.conf.tpl" "$GEN/php-fpm/melenudos-web.conf"
render_template "$T/php-fpm/melenudos-sse.conf.tpl" "$GEN/php-fpm/melenudos-sse.conf"
render_template "$T/mariadb/melenudos.cnf.tpl"      "$GEN/mariadb/melenudos.cnf"
ok "Plantillas generadas en config/generated/ (no versionado)"

# ── 5. Enlazar en Homebrew ──────────────────────────────────────
link_with_backup "$GEN/nginx/nginx.conf"            "$BREW_PREFIX/etc/nginx/nginx.conf"

FPM_D="$BREW_PREFIX/etc/php/$PHP_MM/php-fpm.d"
[ -d "$FPM_D" ] || die "No existe $FPM_D (¿PHP $PHP_MM instalado con Homebrew?)"
ln -sfn "$GEN/php-fpm/melenudos-web.conf" "$FPM_D/melenudos-web.conf"
ln -sfn "$GEN/php-fpm/melenudos-sse.conf" "$FPM_D/melenudos-sse.conf"
# El pool 'www' por defecto (127.0.0.1:9000) no se usa: se desactiva sin borrarlo.
if [ -f "$FPM_D/www.conf" ] && [ ! -L "$FPM_D/www.conf" ]; then
  mv "$FPM_D/www.conf" "$FPM_D/www.conf.melenudos-disabled"
  info "Pool 'www' por defecto desactivado"
fi

mkdir -p "$BREW_PREFIX/etc/my.cnf.d"
ln -sfn "$GEN/mariadb/melenudos.cnf" "$BREW_PREFIX/etc/my.cnf.d/melenudos.cnf"
ok "Configuración enlazada en $BREW_PREFIX/etc"

# ── 6. Validación de sintaxis ───────────────────────────────────
"$BREW_PREFIX/bin/nginx" -t >/dev/null 2>"$STORAGE_PATH/logs/nginx-test.txt" \
  && ok "nginx -t correcto" \
  || { cat "$STORAGE_PATH/logs/nginx-test.txt" >&2; die "nginx -t falló"; }
"$BREW_PREFIX/opt/php/sbin/php-fpm" -t >/dev/null 2>&1 \
  && ok "php-fpm -t correcto" \
  || die "php-fpm -t falló: ejecuta '$BREW_PREFIX/opt/php/sbin/php-fpm -t' para ver el detalle"

ok "Paso 2 completado. Siguiente: scripts/install/03-services.sh start && scripts/install/04-database.sh"
