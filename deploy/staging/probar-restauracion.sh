#!/usr/bin/env bash
# Prueba que un respaldo se restaura: lo carga en una base temporal con los
# mismos comandos de una restauración real y compara las filas por tabla con
# la base original. Corre como postgres. Sin argumento usa el respaldo más nuevo.
set -euo pipefail

DB="${DB:-condominios_staging}"
DIR="${DIR:-/var/backups/condo-staging}"
DUENO="${DUENO:-condominios_staging}"
PRUEBA="${PRUEBA:-condominios_restore_check}"
# Tablas que cambian solas (sesiones, caché, cola): no se comparan.
VOLATILES="'sessions','cache','cache_locks','jobs','job_batches','failed_jobs'"

archivo="${1:-$(ls -1t "$DIR/$DB"-*.dump | head -1)}"
echo "Respaldo: $archivo"

(cd "$(dirname "$archivo")" && sha256sum --check --quiet "$(basename "$archivo").sha256")

dropdb --if-exists "$PRUEBA"
trap 'dropdb --if-exists "$PRUEBA"' EXIT
createdb --owner="$DUENO" "$PRUEBA"
pg_restore --no-owner --no-acl --role="$DUENO" --exit-on-error --dbname="$PRUEBA" "$archivo"

conteo() {
    psql --no-psqlrc --tuples-only --no-align --dbname="$1" --command="
        select c.relname || ' ' || (xpath('/row/n/text()', query_to_xml(
            format('select count(*) as n from public.%I', c.relname), false, true, '')))[1]::text
        from pg_class c join pg_namespace s on s.oid = c.relnamespace
        where s.nspname = 'public' and c.relkind = 'r' and c.relname not in ($VOLATILES)
        order by c.relname"
}

original="$(conteo "$DB")"
restaurada="$(conteo "$PRUEBA")"

if ! diff <(echo "$original") <(echo "$restaurada"); then
    echo "FALLO: la base restaurada no coincide con $DB (arriba, < original y > restaurada)." >&2
    echo "Si hubo cambios después del respaldo, corré respaldar.sh y esta prueba seguidas." >&2
    exit 1
fi

tablas="$(echo "$original" | wc -l)"
filas="$(echo "$original" | awk '{s += $2} END {print s}')"
migraciones="$(psql --no-psqlrc -tA -d "$PRUEBA" -c 'select count(*) from migrations')"
echo "OK: $tablas tablas y $filas filas coinciden; $migraciones migraciones en la copia."
