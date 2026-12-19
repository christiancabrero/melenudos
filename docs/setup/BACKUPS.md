# Copias de seguridad

Principio: **la biblioteca musical y la aplicación se respaldan por separado**. La BD es pequeña y regenerable parcialmente (la biblioteca se puede reescanear), pero **no** lo son los datos de usuario: cuentas, listas, valoraciones, historial.

| Qué | Dónde | Importancia | Cómo |
|---|---|---|---|
| Base de datos | MariaDB | **Crítica** (usuarios, listas, likes, historial) | `scripts/maintenance/backup-db.sh` (diario por launchd, 14 días) |
| `.env` | raíz | **Crítica** (contraseñas) | Copia manual y cifrada, fuera del repo |
| `storage/avatars`, `storage/covers` | storage | Media (covers regenerables con reescaneo) | Copia con la BD |
| Biblioteca musical | `LIBRARY_PATH` | Tu decisión | Time Machine / disco externo / rsync |
| `storage/cache`, `transcodes`, `sessions`, `logs` | storage | Ninguna | No respaldar |

**Importante:** los backups de `storage/backups/` están en el mismo disco que la BD. Copia esa carpeta a **otro soporte** (disco externo, NAS, o al Ubuntu por `rsync`/`scp`). Un backup que vive solo en el equipo que falla no es un backup.

Restaurar:
```bash
gunzip -c storage/backups/melenudos-AAAAMMDD-HHMMSS.sql.gz | mariadb melenudos
```

### Migración y recuperación integral (v1.0.0)

Para empaquetar de forma automatizada la base de datos, el archivo `.env`, las imágenes de perfil (`storage/avatars/`) y las fotos oficiales de artistas (`storage/covers/artists/`), utiliza los scripts de la Fase 7:
```bash
# Exportar bundle completo para migración o respaldo externo:
scripts/maintenance/export-migration.sh

# Importar y restaurar en el equipo nuevo o tras desastre:
scripts/maintenance/import-migration.sh ruta/al/bundle.tar.gz
```

Para una guía detallada paso a paso, consulta [`docs/setup/MIGRACION.md`](MIGRACION.md).
