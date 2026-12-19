#!/usr/bin/env bash
# Copia de seguridad de la base de datos (mariadb-dump) con rotación.
# Uso: backup-db.sh [días_a_conservar]   (por defecto 14)
# NO copia la biblioteca musical: eso se respalda aparte (ver docs/setup/BACKUPS.md).
source "$(dirname "${BASH_SOURCE[0]}")/../install/lib.sh"
load_env

KEEP_DAYS="${1:-14}"
[[ "$KEEP_DAYS" =~ ^[0-9]+$ ]] || die "días_a_conservar debe ser un entero"

DEST="$STORAGE_PATH/backups"
mkdir -p "$DEST"
umask 077
FILE="$DEST/${DB_NAME}-$(date +%Y%m%d-%H%M%S).sql.gz"

DUMP="$(brew_prefix)/bin/mariadb-dump"
MYSQL_PWD="$DB_PASS" "$DUMP" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
  --single-transaction --routines --events --default-character-set=utf8mb4 "$DB_NAME" \
  | gzip -9 > "$FILE"

[ -s "$FILE" ] || { rm -f "$FILE"; die "El volcado está vacío"; }
ok "Backup creado: $FILE ($(du -h "$FILE" | cut -f1))"

find "$DEST" -name "${DB_NAME}-*.sql.gz" -type f -mtime +"$KEEP_DAYS" -print -delete \
  | sed 's/^/  rotado: /' || true
