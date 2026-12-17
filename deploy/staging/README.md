# Staging (A7)

Staging corre en la Raspberry del homelab. Sirve para probar la rama `dev` con la demo de D9 antes de llevar algo a producción. Por ahora solo se entra desde la red local y sin HTTPS.

| Qué       | Dónde                                                                                                                 |
| --------- | --------------------------------------------------------------------------------------------------------------------- |
| URL       | http://192.168.0.12:8080                                                                                              |
| Servidor  | Raspberry Pi, Debian 13 (trixie), ARM 64 bits; usuario `gerd` con sudo                                                |
| App       | `/var/www/condo-staging` (clon de `dev`); `.env` con permisos 640 y grupo `www-data`                                  |
| PHP       | 8.4-FPM de Debian, socket `/run/php/php8.4-fpm.sock`                                                                  |
| Node      | 22 oficial en `/opt/node22` (solo para el build); el `npm` de Debian no lee el lockfile                               |
| Base      | `condominios_staging`, dueño `condominios_staging` (no es superusuario); conexión por `::1`                           |
| Nginx     | `/etc/nginx/sites-available/condo-staging` (copia: [nginx-condo-staging.conf](nginx-condo-staging.conf)), puerto 8080 |
| Cola      | servicio `condo-staging-queue` (copia: [condo-staging-queue.service](condo-staging-queue.service))                    |
| Scheduler | `/etc/cron.d/condo-staging` (copia: [cron-condo-staging](cron-condo-staging))                                         |

## Cuentas de la demo

Todas usan la contraseña `password`: `superadmin@`, `admin@`, `directorio@`, `contador@`, `mantenimiento@`, `guardia@`, `propietario@` e `inquilino@demo.test`. El detalle está en `TenancyDemoSeeder`.

## Actualizar

Para llevar staging a lo último de `dev`:

```bash
ssh gerd@192.168.0.12 /var/www/condo-staging/deploy/staging/actualizar.sh
```

El script hace, en orden:

1. `git pull` de `dev`;
2. `composer install`, `npm ci` y el build;
3. las migraciones;
4. los cachés de Laravel;
5. el ajuste de permisos de `storage`;
6. la recarga de PHP-FPM y el reinicio de la cola;
7. una verificación final de que `/login` responde 200.

Corta en el primer error y muestra la salida de cada paso.

Para vaciar la base y volver a cargar la demo, agregá `--demo`. **Esto borra todos los datos de staging.**

## Instalar desde cero

Si hay que rehacer staging, estos son los pasos que se siguieron el 2026-12-16:

1. **Paquetes:**
    ```bash
    sudo apt-get install php8.4-fpm php8.4-cli php8.4-pgsql php8.4-intl php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-bcmath composer unzip
    ```
2. **Node 22:** bajar `node-v22.x-linux-arm64.tar.xz` de nodejs.org, verificarlo contra `SHASUMS256.txt` y descomprimirlo en `/opt`, con el enlace `/opt/node22`.
3. **Base:** como `postgres`, crear la base y su usuario; la extensión la tiene que crear `postgres`, porque un usuario común no puede.
    ```sql
    CREATE ROLE condominios_staging LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD '...';
    CREATE DATABASE condominios_staging OWNER condominios_staging;
    \c condominios_staging
    CREATE EXTENSION btree_gist;
    ```
    `pg_hba.conf` no acepta conexiones por `127.0.0.1` (solo replicación), pero sí por `::1`. Por eso el `.env` usa `DB_HOST=::1`.
4. **App:**
    - Clonar `dev` en `/var/www/condo-staging`, con dueño `gerd:www-data`.
    - `cp .env.example .env` y ajustar:
        - `APP_ENV=staging` y `APP_DEBUG=false`;
        - `APP_URL=http://192.168.0.12:8080`;
        - `DB_HOST=::1`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`;
        - `SANCTUM_STATEFUL_DOMAINS=192.168.0.12:8080`.
    - Correr `php artisan key:generate`.
    - Dejar `storage` y `bootstrap/cache` escribibles para el grupo `www-data`.
5. **Nginx:** copiar [nginx-condo-staging.conf](nginx-condo-staging.conf) a `sites-available`, enlazarlo en `sites-enabled`, validar con `sudo nginx -t` y recargar.
6. **Cola y scheduler:** copiar [condo-staging-queue.service](condo-staging-queue.service) a `/etc/systemd/system/` y correr `systemctl enable --now condo-staging-queue`. Copiar [cron-condo-staging](cron-condo-staging) a `/etc/cron.d/`.
7. **Demo:** `deploy/staging/actualizar.sh --demo`.

## Cosas que se aprendieron al instalar

- **Debian 13 manda `HTTP_HOST` sin el puerto.** Su `fastcgi_params` usa `$host` por seguridad. Por eso el sitio agrega `fastcgi_param HTTP_HOST $host:$server_port;`: sin eso, las redirecciones pierden el `:8080`. El puerto sale de Nginx, no del cliente.
- **`config:cache` falla con objetos en `config/`.** Le pasó a Scramble en D6, y ningún test lo detectaba porque los tests no cachean la config. Desde A7 lo cubre `tests/Feature/ConfigCacheTest.php`.
- **El `npm` de Debian (9.2) no lee el `package-lock.json`.** Por eso Node va aparte, en `/opt`.

## Pendiente

- **HTTPS:** se decide cuando haga falta mostrar staging fuera de la red local, por ejemplo con Cloudflare Tunnel.
- **Respaldos de la base y prueba de restauración:** es A9.
