#!/usr/bin/env bash
# PR1: la copia de producción fuera del servidor. Corre como root después de respaldar.sh (que deja el
# .dump en DIR, como postgres):
#   1. empaqueta los archivos privados (comprobantes, documentos, actas: storage/app/private);
#   2. cifra el último .dump y ese paquete con age, para la clave pública de RECEPTOR (la privada no está
#      en el servidor: quien entre al bucket no puede leerlos);
#   3. los sube con rclone a REMOTO y comprueba que llegaron con el mismo tamaño.
# La retención del bucket (30 días) la pone una regla de ciclo de vida del bucket, no este script.
set -euo pipefail
umask 077

DB="${DB:-condominios}"
DIR="${DIR:-/var/backups/condo}"
APP="${APP:-/var/www/condo}"
RECEPTOR="${RECEPTOR:-/etc/condo/respaldo-age.pub}"
REMOTO="${REMOTO:-respaldos:condo-respaldos}"
RCLONE_CONFIG="${RCLONE_CONFIG:-/etc/condo/rclone.conf}"
DIAS_ARCHIVOS="${DIAS_ARCHIVOS:-7}"
export RCLONE_CONFIG

dump="$(ls -1t "$DIR/$DB"-*.dump | head -1)"
(cd "$DIR" && sha256sum --check --quiet "$(basename "$dump").sha256")

fecha="$(date +%Y%m%d-%H%M%S)"
archivos="$DIR/archivos-$fecha.tar.gz"
tar --create --gzip --file="$archivos" --directory="$APP/storage/app" private

trabajo="$(mktemp -d)"
trap 'rm -rf "$trabajo"' EXIT

for origen in "$dump" "$archivos"; do
    cifrado="$trabajo/$(basename "$origen").age"
    age --encrypt --recipients-file "$RECEPTOR" --output "$cifrado" "$origen"
    rclone copyto --s3-no-check-bucket "$cifrado" "$REMOTO/$(date +%Y/%m)/$(basename "$cifrado")"
    local_size=$(stat -c %s "$cifrado")
    remote_size=$(rclone size --json "$REMOTO/$(date +%Y/%m)/$(basename "$cifrado")" | sed -E 's/.*"bytes":([0-9]+).*/\1/')
    [[ "$local_size" == "$remote_size" ]] || { echo "No coincide el tamaño de $(basename "$cifrado") en el bucket." >&2; exit 1; }
    echo "Subido: $(basename "$cifrado") ($(du -h "$cifrado" | cut -f1))"
done

find "$DIR" -maxdepth 1 -name 'archivos-*.tar.gz' -mtime +"$DIAS_ARCHIVOS" -delete
