#!/usr/bin/env bash
# PR1: actualiza producción a la última versión de `main`.
#
#   ssh condo@<servidor> /var/www/condo/deploy/produccion/actualizar.sh
#
# Antes de migrar saca un respaldo de la base (si la migración sale mal, se restaura ese) y pone la app
# en mantenimiento solo mientras migra. Corta en el primer error (set -e); si corta con la app en
# mantenimiento, la deja así para revisar: se vuelve con `php artisan up`.
set -euo pipefail
umask 0002

APP=/var/www/condo
BRANCH=main
export PATH=/opt/node22/bin:$PATH

cd "$APP"

if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    echo "Hay cambios sin commitear en $APP: no actualizo." >&2
    git status --short >&2
    exit 1
fi

echo "==> Código ($BRANCH)"
antes=$(git rev-parse HEAD)
git fetch --quiet origin "$BRANCH"
git checkout --quiet "$BRANCH"
git pull --ff-only --quiet origin "$BRANCH"
git log --oneline -1

echo "==> Dependencias"
composer install --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-dev
npm ci --no-audit --no-fund --loglevel=error

echo "==> Build"
# Wayfinder genera el frente desde las rutas: sin limpiar la caché del deploy anterior no ve las nuevas.
php artisan optimize:clear
npm run build

# migrate:status --pending sale con 1 si hay pendientes: se guarda la salida antes de buscar.
pendientes="$(php artisan migrate:status --pending --no-ansi 2>&1 || true)"
if grep -q 'Pending' <<< "$pendientes"; then
    echo "$pendientes"
    echo "==> Respaldo antes de migrar"
    sudo systemctl start condo-respaldo.service
    echo "==> Base (en mantenimiento)"
    php artisan down --retry=30 --refresh=15
    php artisan migrate --force
    php artisan up
else
    echo "==> Base: sin migraciones nuevas"
fi

echo "==> Cachés"
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "==> Permisos"
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R g+rwX storage bootstrap/cache

echo "==> Servicios"
sudo systemctl reload php8.4-fpm
php artisan queue:restart

echo "==> Revisión"
php artisan produccion:revisar

url="$(grep -E '^APP_URL=' .env | cut -d= -f2- | tr -d '"')"
code=$(curl -s -o /dev/null -w '%{http_code}' "$url/login")
echo "==> $url/login responde $code (antes: ${antes:0:7}, ahora: $(git rev-parse --short HEAD))"
[[ "$code" == "200" ]]
