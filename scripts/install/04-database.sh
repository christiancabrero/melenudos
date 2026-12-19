#!/usr/bin/env bash
# Fase 0 · Paso 4 — Crea la base de datos y el usuario de la aplicación.
# Requiere MariaDB en marcha (03-services.sh start). Idempotente.
# Se conecta como administrador por socket Unix (sin contraseña en Homebrew);
# el usuario de la app solo puede entrar desde localhost.
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
load_env

MARIADB="$(brew_prefix)/bin/mariadb"
[ -x "$MARIADB" ] || die "No se encuentra el cliente mariadb."

# Espera hasta 30 s a que acepte conexiones
for _ in $(seq 1 30); do
  "$MARIADB" -e 'SELECT 1' >/dev/null 2>&1 && break
  sleep 1
done
"$MARIADB" -e 'SELECT 1' >/dev/null 2>&1 \
  || die "No se puede conectar a MariaDB como administrador. ¿Está arrancado? Ver docs/setup/TROUBLESHOOTING.md"

# Identificadores validados (se interpolan en SQL DDL, que no admite parámetros)
for v in DB_NAME DB_USER; do
  [[ "${!v}" =~ ^[A-Za-z0-9_]+$ ]] || die "$v contiene caracteres no válidos"
done
[[ "$DB_PASS" =~ ^[A-Za-z0-9]+$ ]] || die "DB_PASS debe ser alfanumérica (usa la generada por 02-configure.sh)"

"$MARIADB" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}_test\`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}_test\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}_test\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

ok "Base de datos de pruebas '${DB_NAME}_test' lista (la usa PHPUnit)"
ok "Base de datos '${DB_NAME}' y usuario '${DB_USER}' listos (solo localhost)"
ok "Paso 4 completado. Verifica todo con scripts/install/check-env.sh"
