#!/usr/bin/env bash
set -euo pipefail

# Script para empaquetar todos los datos necesarios para migrar Melenudos a otro equipo.
# Exporta:
#   1. Volcado completo de la base de datos MariaDB (tablas, datos, índices).
#   2. Configuración (.env).
#   3. Fotos de perfil de usuarios (storage/avatars/).
#   4. Fotos oficiales de artistas descargadas (storage/covers/artists/).

BASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$BASE_DIR"

source "$BASE_DIR/scripts/install/lib.sh"
load_env

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
EXPORT_DIR="$STORAGE_PATH/backups/migracion_${TIMESTAMP}"
ARCHIVE="$STORAGE_PATH/backups/melenudos-migracion-${TIMESTAMP}.tar.gz"

mkdir -p "$EXPORT_DIR"
echo "=== Iniciando exportación de Melenudos para migración ==="

# 1. Volcado de la base de datos
DB_DUMP_FILE="$EXPORT_DIR/melenudos_db.sql"
echo "-> Exportando base de datos MariaDB..."
DUMP_BIN="$(which mariadb-dump || which mysqldump || echo "")"
if [[ -z "$DUMP_BIN" ]]; then
    DUMP_BIN="$(brew_prefix)/bin/mariadb-dump"
fi

MYSQL_PWD="$DB_PASS" "$DUMP_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
  --single-transaction --routines --events --default-character-set=utf8mb4 "$DB_NAME" > "$DB_DUMP_FILE"

# 2. Copiar .env
echo "-> Copiando archivo de entorno .env..."
cp "$BASE_DIR/.env" "$EXPORT_DIR/.env"

# 3. Copiar avatares y carátulas de artistas si existen
echo "-> Copiando avatares y carátulas de artistas..."
mkdir -p "$EXPORT_DIR/avatars" "$EXPORT_DIR/artist_covers"
if [[ -d "$STORAGE_PATH/avatars" ]]; then
    cp -r "$STORAGE_PATH/avatars/." "$EXPORT_DIR/avatars/" 2>/dev/null || true
fi
if [[ -d "$STORAGE_PATH/covers/artists" ]]; then
    cp -r "$STORAGE_PATH/covers/artists/." "$EXPORT_DIR/artist_covers/" 2>/dev/null || true
fi

# 4. Empaquetar todo en tar.gz
echo "-> Comprimiendo paquete de migración..."
tar -czf "$ARCHIVE" -C "$EXPORT_DIR" .
rm -rf "$EXPORT_DIR"

SIZE="$(du -h "$ARCHIVE" | cut -f1)"
echo ""
echo "✅ [OK] Paquete de migración generado con éxito:"
echo "   $ARCHIVE ($SIZE)"
echo ""
echo "Pasos siguientes para el nuevo equipo:"
echo "1. Copia este archivo .tar.gz al nuevo equipo (vía scp, rsync o pendrive)."
echo "2. En el nuevo equipo, clona el código de Melenudos y extrae este archivo."
echo "3. Consulta la guía detallada en docs/setup/MIGRACION.md."
echo ""
