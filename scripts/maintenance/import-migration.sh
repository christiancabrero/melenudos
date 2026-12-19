#!/usr/bin/env bash
set -euo pipefail

# Script para restaurar e importar un paquete de migración de Melenudos en un nuevo equipo.
# Uso:
#   scripts/maintenance/import-migration.sh [ruta_al_paquete_tar_gz]
#
# Ejemplo:
#   scripts/maintenance/import-migration.sh ~/melenudos-migracion-20261106-190125.tar.gz

BASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$BASE_DIR"

ARCHIVE="${1:-}"

if [[ -z "$ARCHIVE" || ! -f "$ARCHIVE" ]]; then
    echo "=== Importador de Migración de Melenudos ==="
    echo "Uso: scripts/maintenance/import-migration.sh <archivo.tar.gz>"
    echo ""
    echo "Ejemplo:"
    echo "  scripts/maintenance/import-migration.sh ~/melenudos-migracion-*.tar.gz"
    exit 1
fi

echo "=== Iniciando restauración de Melenudos ==="
echo "Paquete origen: $ARCHIVE"

TMP_RESTORE="/tmp/melenudos_restore_$$"
mkdir -p "$TMP_RESTORE"

cleanup() {
    rm -rf "$TMP_RESTORE"
}
trap cleanup EXIT

echo "-> Descomprimiendo paquete de migración..."
tar -xzf "$ARCHIVE" -C "$TMP_RESTORE"

# 1. Archivo .env
if [[ -f "$TMP_RESTORE/.env" ]]; then
    if [[ -f "$BASE_DIR/.env" ]]; then
        echo "Aviso: Ya existe un archivo .env en el proyecto."
        read -r -p "¿Deseas sobrescribirlo con el del paquete migrado? [s/N]: " RESP
        if [[ "$RESP" =~ ^[sSyY]$ ]]; then
            cp "$TMP_RESTORE/.env" "$BASE_DIR/.env"
            chmod 600 "$BASE_DIR/.env"
            echo "-> .env restaurado."
        else
            echo "-> Se conserva el .env actual existente."
        fi
    else
        cp "$TMP_RESTORE/.env" "$BASE_DIR/.env"
        chmod 600 "$BASE_DIR/.env"
        echo "-> .env restaurado."
    fi
fi

# Cargar variables del entorno
source "$BASE_DIR/scripts/install/lib.sh"
load_env

# 2. Restaurar base de datos MariaDB
if [[ -f "$TMP_RESTORE/melenudos_db.sql" ]]; then
    echo "-> Restaurando base de datos MariaDB ($DB_NAME)..."
    MYSQL_BIN="$(which mariadb || which mysql || echo "")"
    if [[ -z "$MYSQL_BIN" ]]; then
        MYSQL_BIN="$(brew_prefix)/bin/mariadb"
    fi

    # Comprobar o crear base de datos si no existe
    MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
      --default-character-set=utf8mb4 -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    # Importar volcado
    MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
      --default-character-set=utf8mb4 "$DB_NAME" < "$TMP_RESTORE/melenudos_db.sql"

    echo "-> Base de datos importada correctamente."
fi

# 3. Restaurar carpetas de almacenamiento
echo "-> Restaurando avatares y carátulas de artistas..."
mkdir -p "$STORAGE_PATH"/{cache,covers/albums,covers/artists,transcodes,logs,sessions,avatars,run,backups}
chmod 700 "$STORAGE_PATH/sessions"

if [[ -d "$TMP_RESTORE/avatars" ]]; then
    cp -r "$TMP_RESTORE/avatars/." "$STORAGE_PATH/avatars/" 2>/dev/null || true
fi
if [[ -d "$TMP_RESTORE/artist_covers" ]]; then
    cp -r "$TMP_RESTORE/artist_covers/." "$STORAGE_PATH/covers/artists/" 2>/dev/null || true
fi

# 4. Asegurar dependencias Composer si falta vendor
if [[ ! -d "$BASE_DIR/vendor" ]]; then
    echo "-> Instalando dependencias PHP mediante Composer..."
    composer install --no-dev --optimize-autoloader
fi

# 5. Ejecutar migraciones por si hubiera actualizaciones pendientes
echo "-> Comprobando estado de migraciones..."
php "$BASE_DIR/scripts/install/migrate.php" up

echo ""
echo "✅ [OK] Restauración e importación completada con éxito."
echo ""
echo "Recomendaciones finales:"
echo "1. Comprueba en .env que LIBRARY_PATH apunte a la carpeta donde colocaste la música."
echo "2. Si la ruta de la música cambió respecto al equipo original, ejecuta:"
echo "   php scripts/maintenance/relocate-library.php /antigua/ruta /nueva/ruta"
echo "3. Si necesitas restablecer la clave de administrador, ejecuta:"
echo "   php scripts/maintenance/reset-admin-password.php admin TuNuevaContraseña"
echo ""
