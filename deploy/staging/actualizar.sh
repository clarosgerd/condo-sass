#!/usr/bin/env bash
# A7: actualiza staging (Raspberry del homelab) a la última versión de `dev`.
#
#   ssh gerd@192.168.0.12 /var/www/condo-staging/deploy/staging/actualizar.sh          # actualizar
#   ssh gerd@192.168.0.12 /var/www/condo-staging/deploy/staging/actualizar.sh --demo   # y recargar la demo
#
# Corta en el primer error (set -e) y no esconde la salida de ningún paso: si falla un caché o una
# migración, se ve en la terminal.
set -euo pipefail
# Lo que cree artisan (logs, cachés) queda escribible para www-data, que comparte el grupo.
umask 0002

APP=/var/www/condo-staging
BRANCH=dev
export PATH=/opt/node22/bin:$PATH

cd "$APP"

echo "==> Código ($BRANCH)"
git fetch --quiet origin "$BRANCH"
git checkout --quiet "$BRANCH"
git pull --ff-only --quiet origin "$BRANCH"
git log --oneline -1

echo "==> Dependencias"
# Con las de desarrollo: la demo usa factories (Faker). En producción va --no-dev.
composer install --no-interaction --no-progress --prefer-dist --optimize-autoloader
npm ci --no-audit --no-fund --loglevel=error

echo "==> Build"
# Antes del build: Wayfinder genera el frente desde las rutas, y con la caché del deploy anterior
# no ve las rutas nuevas (el build falla buscando sus archivos).
php artisan optimize:clear
npm run build

echo "==> Base"
if [[ "${1:-}" == "--demo" ]]; then
    php artisan migrate:fresh --seed --force
else
    php artisan migrate --force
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

# Por HTTPS, validando con la CA de staging (certificados.sh).
code=$(curl -s -o /dev/null -w '%{http_code}' --cacert /var/www/condo-staging-ca/condo-staging-ca.crt https://192.168.0.12:8443/login)
echo "==> /login responde $code"
[[ "$code" == "200" ]]
