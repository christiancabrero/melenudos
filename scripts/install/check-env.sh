#!/usr/bin/env bash
# Verifica que el entorno de la Fase 0 está completo y seguro.
# Salida: 0 si todo OK, 1 si hay algún fallo. Los avisos no fallan.
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
set +e   # queremos contar fallos, no abortar en el primero

FAILS=0; WARNS=0
pass() { ok "$*"; }
fail() { printf '%s\n' "${C_ERR}✘${C_OFF} $*"; FAILS=$((FAILS+1)); }
note() { warn "$*"; WARNS=$((WARNS+1)); }
check() { local desc="$1"; shift; if "$@" >/dev/null 2>&1; then pass "$desc"; else fail "$desc"; fi; }

BP="$(brew_prefix 2>/dev/null)"

echo "── Binarios ───────────────────────────────────────────────"
for b in php nginx mariadb ffmpeg ffprobe composer; do
  if command -v "$b" >/dev/null 2>&1; then
    case "$b" in nginx) v="$(nginx -v 2>&1 | head -1)";; *) v="$("$b" --version 2>&1 | head -1 | cut -c1-70)";; esac
    pass "$b → $v"
  else fail "$b no encontrado en PATH"; fi
done
check "php-fpm presente"                [ -x "$BP/opt/php/sbin/php-fpm" ]

echo "── PHP ────────────────────────────────────────────────────"
for ext in pdo_mysql mbstring gd fileinfo intl openssl sodium curl session json exif zip; do
  check "extensión $ext" php -r "exit(extension_loaded('$ext')?0:1);"
done
check "Argon2id disponible" php -r 'exit(defined("PASSWORD_ARGON2ID")?0:1);'
check "getID3 instalado (vendor/)" [ -f "$PROJECT_ROOT/vendor/james-heinrich/getid3/getid3/getid3.php" ]

echo "── FFmpeg ─────────────────────────────────────────────────"
enc="$(ffmpeg -hide_banner -encoders 2>/dev/null)"
for e in libopus libmp3lame aac; do
  echo "$enc" | grep -qw "$e" && pass "encoder $e" || fail "encoder $e ausente"
done
dec="$(ffmpeg -hide_banner -decoders 2>/dev/null)"
for d in flac mp3 aac vorbis opus wmav2 pcm_s16le; do
  echo "$dec" | grep -qw "$d" && pass "decoder $d" || note "decoder $d ausente"
done

if [ -f "$PROJECT_ROOT/.env" ]; then
  load_env
  pass ".env presente"
  [ "$(stat -f '%Lp' "$PROJECT_ROOT/.env" 2>/dev/null || stat -c '%a' "$PROJECT_ROOT/.env")" = "600" ] \
    && pass ".env con permisos 600" || note ".env debería tener permisos 600"

  echo "── Servicios y red ────────────────────────────────────────"
  URL="http://${LISTEN_ADDR}:${LISTEN_PORT}"
  body="$(curl -s -L -m 5 "$URL/")"
  case "$body" in
    *"melenudos-phase0-ok"*|*"<html"*|*"Melenudos"*) pass "Nginx → PHP-FPM responde ($URL/)" ;;
    *) fail "Sin respuesta correcta de $URL/" ;;
  esac
  check "socket PHP-FPM web"  [ -S "$BP/var/run/melenudos-web.sock" ]
  check "socket PHP-FPM sse"  [ -S "$BP/var/run/melenudos-sse.sock" ]

  echo "── Base de datos ──────────────────────────────────────────"
  out="$(MYSQL_PWD="$DB_PASS" mariadb -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME" \
        -N -e 'SELECT @@character_set_server, @@collation_server, @@default_storage_engine' 2>/dev/null)"
  if [ $? -eq 0 ]; then
    pass "Conexión con usuario de la app → $out"
    echo "$out" | grep -q 'utf8mb4' && pass "utf8mb4" || fail "charset no es utf8mb4"
    echo "$out" | grep -qi 'innodb' && pass "InnoDB por defecto" || fail "motor no es InnoDB"
  else fail "No se puede conectar a MariaDB con el usuario de la app: $out"; fi

  echo "── Aplicación ─────────────────────────────────────────────"
  if [ -f "$PROJECT_ROOT/vendor/autoload.php" ] && [ -f "$PROJECT_ROOT/database/migrations/0001_create_settings_table.sql" ]; then
    pending="$(php "$PROJECT_ROOT/scripts/install/migrate.php" status 2>&1 | grep -c -E 'pending|modified|missing')"
    [ "$pending" = "0" ] && pass "Migraciones al día" || fail "Hay migraciones pendientes o alteradas: php scripts/install/migrate.php status"
    hc="$(curl -s -m 5 "$URL/health")"
    echo "$hc" | grep -q '"status":"ok"' && pass "GET /health → ok" \
      || { echo "$hc" | grep -q '"status":"degraded"' && note "GET /health → degraded: $hc" || fail "GET /health → $hc"; }
    code="$(curl -s -o /dev/null -w '%{http_code}' -m 5 "$URL/")"
    case "$code" in
      200) pass "GET / → 200" ;;
      302) pass "GET / → 302 (redirige a /instalacion en primer arranque)" ;;
      *)   fail "GET / → $code" ;;
    esac
    code="$(curl -s -o /dev/null -w '%{http_code}' -m 5 "$URL/ruta-que-no-existe")"
    [ "$code" = "404" ] && pass "GET ruta inexistente → 404" || fail "GET ruta inexistente → $code"
  else
    note "Aplicación (fase 1) aún no instalada: omito comprobaciones"
  fi

  echo "── Seguridad ──────────────────────────────────────────────"
  listen="$(lsof -nP -iTCP:"$DB_PORT" -sTCP:LISTEN 2>/dev/null | awk 'NR>1{print $9}' | sort -u | tr '\n' ' ')"
  case "$listen" in
    *127.0.0.1:$DB_PORT*|*localhost:$DB_PORT*) echo "$listen" | grep -qE '\*:|\[::\]' \
        && fail "MariaDB escucha en todas las interfaces: $listen" || pass "MariaDB escucha solo en 127.0.0.1" ;;
    "") note "No se detecta MariaDB escuchando por TCP (¿solo socket? ¿parada?)" ;;
    *) fail "MariaDB escucha en: $listen" ;;
  esac
  for p in /.env /internal/music/x.mp3 /storage/logs/ /composer.json /index.php/x /config/ /app/; do
    code="$(curl -s -o "$STORAGE_PATH/run/probe.out" -w '%{http_code}' -m 5 "$URL$p")"
    # Válido: 403/404, o 200 atendido por el front controller (no por un fichero real).
    # Fase 0: el placeholder devuelve su marca; desde la Fase 1 el router devolverá 404.
    case "$code" in
      403|404) pass "GET $p → $code (bloqueado)";;
      200) grep -q 'melenudos-phase0-ok' "$STORAGE_PATH/run/probe.out" \
             && pass "GET $p → front controller (no sirve el fichero)" \
             || fail "GET $p → 200 con contenido inesperado (¿fichero expuesto?)";;
      *) fail "GET $p → $code";;
    esac
    rm -f "$STORAGE_PATH/run/probe.out"
  done
  [ "$LISTEN_ADDR" = "0.0.0.0" ] && fail "Nginx escucha en 0.0.0.0 (usa 127.0.0.1 o la IP privada)"

  echo "── Almacenamiento ─────────────────────────────────────────"
  for d in cache covers avatars transcodes logs sessions run backups; do
    check "storage/$d escribible" [ -w "$STORAGE_PATH/$d" ]
  done
  check "biblioteca existe: $LIBRARY_PATH" [ -d "$LIBRARY_PATH" ]
  free_gb="$(df -g "$PROJECT_ROOT" | awk 'NR==2{print $4}')"
  [ "${free_gb:-0}" -ge 50 ] && pass "Espacio libre: ${free_gb} GB" || note "Espacio libre bajo: ${free_gb} GB"
else
  note ".env no existe: omito comprobaciones de servicios, BD y almacenamiento"
fi

echo
if [ "$FAILS" -eq 0 ]; then
  ok "Entorno correcto ($WARNS avisos)"; exit 0
else
  printf '%s\n' "${C_ERR}✘ $FAILS fallos, $WARNS avisos${C_OFF}"; exit 1
fi
