#!/usr/bin/env bash
# Tarea programada (launchd / cron) para escaneo incremental de la biblioteca musical.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"

cd "$PROJECT_ROOT"
exec php "$PROJECT_ROOT/scripts/scanner/scan.php" --type=incremental --quiet
