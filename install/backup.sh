#!/usr/bin/env bash
set -euo pipefail

# Backup locale coerente del database SQLite (ultimi 7 giorni), senza dati fuori dal Raspberry.
DB="${DB_PATH:-/var/www/colloqui/data/colloqui.db}"
DEST="${BACKUP_DIR:-/var/backups/colloqui}"
OUT="$DEST/colloqui-$(date +%Y%m%d-%H%M%S).db"

if [[ ! -f "$DB" ]]; then
  echo "Database non trovato: $DB" >&2
  exit 1
fi

mkdir -p "$DEST"
chmod 700 "$DEST"
php -r '$pdo = new PDO("sqlite:" . $argv[1]); $pdo->exec("VACUUM INTO " . $pdo->quote($argv[2]));' "$DB" "$OUT"
chmod 600 "$OUT"
find "$DEST" -maxdepth 1 -name 'colloqui-*.db' -mtime +7 -delete
