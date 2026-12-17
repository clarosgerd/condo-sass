#!/usr/bin/env bash
# Respaldo de la base de staging con pg_dump (formato custom).
# Corre como postgres desde el timer condo-staging-respaldo.timer.
# Deja <base>-<fecha>.dump y su .sha256 en DIR y borra los de más de DIAS días.
set -euo pipefail
umask 027

DB="${DB:-condominios_staging}"
DIR="${DIR:-/var/backups/condo-staging}"
DIAS="${DIAS:-14}"

final="$DIR/$DB-$(date +%Y%m%d-%H%M%S).dump"
parcial="$final.parcial"
trap 'rm -f "$parcial"' EXIT

pg_dump --format=custom --compress=6 --file="$parcial" "$DB"
# Un archivo que pg_restore no puede listar no cuenta como respaldo.
pg_restore --list "$parcial" > /dev/null
mv "$parcial" "$final"
(cd "$DIR" && sha256sum "$(basename "$final")" > "$(basename "$final").sha256")

find "$DIR" -maxdepth 1 -name "$DB-*.dump*" -mtime +"$DIAS" -delete

echo "Respaldo listo: $final ($(du -h "$final" | cut -f1))"
