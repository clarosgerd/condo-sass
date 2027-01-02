# Staging (A7)

Staging corre en la Raspberry del homelab. Sirve para probar la rama `dev` con la demo de D9 antes de llevar algo a [producción](../produccion/README.md). Solo se entra desde la red local, por HTTPS con una CA propia (ver [HTTPS](#https)).

| Qué       | Dónde                                                                                                                 |
| --------- | --------------------------------------------------------------------------------------------------------------------- |
| URL       | https://192.168.0.12:8443 (el 8080 redirige)                                                                          |
| Servidor  | Raspberry Pi, Debian 13 (trixie), ARM 64 bits; usuario `gerd` con sudo                                                |
| App       | `/var/www/condo-staging` (clon de `dev`); `.env` con permisos 640 y grupo `www-data`                                  |
| PHP       | 8.4-FPM de Debian, socket `/run/php/php8.4-fpm.sock`                                                                  |
| Node      | 22 oficial en `/opt/node22` (solo para el build); el `npm` de Debian no lee el lockfile                               |
| Base      | `condominios_staging`, dueño `condominios_staging` (no es superusuario); conexión por `::1`                           |
| Nginx     | `/etc/nginx/sites-available/condo-staging` (copia: [nginx-condo-staging.conf](nginx-condo-staging.conf)), 8443 y 8080 |
| Cola      | servicio `condo-staging-queue` (copia: [condo-staging-queue.service](condo-staging-queue.service))                    |
| Scheduler | `/etc/cron.d/condo-staging` (copia: [cron-condo-staging](cron-condo-staging))                                         |
| Respaldos | timers `condo-staging-respaldo` y `condo-staging-restauracion`; ver [Respaldos](#respaldos-a9)                        |

## Cuentas de la demo

Todas usan la contraseña `password`: `superadmin@`, `admin@`, `directorio@`, `contador@`, `mantenimiento@`, `guardia@`, `propietario@` e `inquilino@demo.test`. El detalle está en `TenancyDemoSeeder`.

La administradora del plan Demo (SP3) es aparte, igual que en producción: se crea con `php artisan plataforma:reiniciar-demo --force` y el scheduler la reinicia todos los días a las 03:00. Sus cuentas son las mismas con `@prueba.test` (sin superadmin) y la contraseña de `DEMO_PASSWORD`.

La Demo tiene todas las funciones, así que ahí se ven los servicios (SP5–SP6): medidores, lecturas y una factura por verificar. Para que las facturas nuevas se lean con IA, cargá `ANTHROPIC_API_KEY` en el `.env`; sin la clave se cargan a mano. Los pasos de la demo están en [demo-planes-y-servicios.md](../../docs/demo-planes-y-servicios.md).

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

Un comando de `artisan` corrido a mano que escriba en `storage` (por ejemplo, un seeder que guarda
comprobantes) va con `umask 002`, así las carpetas nuevas quedan para el grupo `www-data`:

```sh
cd /var/www/condo-staging && umask 002 && php artisan db:seed --class="…" --force
```

Los archivos privados ya quedan en 0660 por la configuración del disco `local`; las carpetas
dependen de la umask.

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
        - `APP_URL=https://192.168.0.12:8443` y `SESSION_SECURE_COOKIE=true`;
        - `DB_HOST=::1`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`;
        - `SANCTUM_STATEFUL_DOMAINS=192.168.0.12:8443`.
    - Correr `php artisan key:generate`.
    - Dejar `storage` y `bootstrap/cache` escribibles para el grupo `www-data`.
5. **Nginx:** primero `sudo deploy/staging/certificados.sh` (ver [HTTPS](#https)). Después copiar [nginx-condo-staging.conf](nginx-condo-staging.conf) a `sites-available`, enlazarlo en `sites-enabled`, validar con `sudo nginx -t` y recargar.
6. **Cola y scheduler:** copiar [condo-staging-queue.service](condo-staging-queue.service) a `/etc/systemd/system/` y correr `systemctl enable --now condo-staging-queue`. Copiar [cron-condo-staging](cron-condo-staging) a `/etc/cron.d/`.
7. **Demo:** `deploy/staging/actualizar.sh --demo`.

## Cosas que se aprendieron al instalar

- **Debian 13 manda `HTTP_HOST` sin el puerto.** Su `fastcgi_params` usa `$host` por seguridad. Por eso el sitio agrega `fastcgi_param HTTP_HOST $host:$server_port;`: sin eso, las redirecciones pierden el `:8080`. El puerto sale de Nginx, no del cliente.
- **`config:cache` falla con objetos en `config/`.** Le pasó a Scramble en D6, y ningún test lo detectaba porque los tests no cachean la config. Desde A7 lo cubre `tests/Feature/ConfigCacheTest.php`.
- **El `npm` de Debian (9.2) no lee el `package-lock.json`.** Por eso Node va aparte, en `/opt`.
- **La caché de rutas tiene que limpiarse antes del build.** Wayfinder arma `resources/js/actions` y `resources/js/routes` desde las rutas de Laravel. Con el `route:cache` del deploy anterior no ve las rutas nuevas, y el build falla con "No such file or directory". Pasó en el primer deploy de E1. Por eso `actualizar.sh` corre `optimize:clear` antes de `npm run build`.

## HTTPS

Staging no tiene dominio público, así que usa una CA propia creada por [certificados.sh](certificados.sh):

- **La CA** (10 años) solo puede firmar para `192.168.0.12`: tiene restricciones de nombre (`nameConstraints`), así que no sirve para ninguna otra IP ni para dominios reales, aunque esté instalada en un equipo. Su clave queda en `/etc/condo-staging/tls/ca.key`, solo para root, y no sale de la Raspberry.
- **El certificado del sitio** dura 397 días: el primero vence el 23/01/2028. `sudo deploy/staging/certificados.sh` lo renueva si le quedan menos de 30 días (`--renovar` lo fuerza) y recarga Nginx. Renovarlo no obliga a reinstalar nada en los equipos.
- **El certificado raíz** (público) se baja por HTTP en `http://192.168.0.12:8080/condo-staging-ca.crt`; todo lo demás del 8080 redirige al 8443.

Hace falta HTTPS para el push web, la cámara (escanear QR desde el celular) y la instalación como app.

### Instalar el certificado raíz en un equipo de prueba

Se hace una vez por equipo. Antes de confiar en él, compará su huella SHA-256 con la que muestra `certificados.sh`:
`30:10:57:1E:C7:2B:B7:9A:C5:4B:C7:CF:29:F9:50:8F:5A:F5:4B:8F:46:90:5B:DF:0F:74:63:61:FC:B7:2D:F0`.

- **Windows (Chrome y Edge):** bajarlo, abrirlo, **Instalar certificado** → Usuario actual → "Colocar todos los certificados en el siguiente almacén" → **Entidades de certificación raíz de confianza**. O, en PowerShell: `certutil -user -addstore Root condo-staging-ca.crt`.
- **Android:** bajarlo desde el celular y entrar a Ajustes → Seguridad → Más ajustes → Encriptación y credenciales → **Instalar un certificado** → Certificado de CA. Chrome lo usa; otras apps no.
- **iPhone:** bajarlo con Safari, instalar el perfil en Ajustes → Perfil descargado y después activar la confianza en Ajustes → General → Información → **Ajustes de confianza de certificados**.

Para sacarlo: en Windows, `certmgr.msc`; en Android e iPhone, desde el mismo menú.

## Correo de prueba (Mailpit)

Staging no entrega correos: los recibe Mailpit y se leen en `http://192.168.0.12:8025`, sin clave, desde
la red local. Incluye los de recuperar contraseña, así que en staging no van datos de gente real.

Para instalarlo: bajar `mailpit-linux-arm64.tar.gz` (v1.35.1) de las versiones oficiales de
`axllent/mailpit`, verificar su sha256 y dejar el binario en `/usr/local/bin/mailpit`. Después:

```bash
sudo cp deploy/staging/condo-staging-mailpit.service /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now condo-staging-mailpit.service
```

En el `.env` van `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1` y `MAIL_PORT=1025`; luego `php artisan config:cache` y
`php artisan queue:restart`. Si se edita con `sed -i`, revisar que el `.env` siga siendo del grupo `www-data`.

## Respaldos (A9)

Hay dos copias de cada respaldo: una en la Raspberry y otra fuera del homelab, en la PC de desarrollo.

| Qué                                                                       | Dónde                                                           | Cuándo                                                        |
| ------------------------------------------------------------------------- | --------------------------------------------------------------- | ------------------------------------------------------------- |
| `pg_dump` de `condominios_staging` ([respaldar.sh](respaldar.sh))         | `/var/backups/condo-staging/` en la Pi, 14 días                 | Todas las noches a las 03:00                                  |
| Prueba de restauración ([probar-restauracion.sh](probar-restauracion.sh)) | Base temporal `condominios_restore_check`, se borra al terminar | Domingos a las 04:00, con un respaldo fresco antes            |
| Copia fuera del homelab ([traer-respaldos.ps1](traer-respaldos.ps1))      | `%USERPROFILE%\Respaldos\condo-staging\` en la PC, 30 días      | Todos los días a las 10:00, o al prender la PC si se la saltó |

Cada respaldo es un `.dump` en formato custom con su `.sha256`. Antes de darlo por bueno, `respaldar.sh` comprueba que `pg_restore` lo pueda leer. La PC verifica el hash después de copiarlo.

### La prueba de restauración

`probar-restauracion.sh` usa los mismos comandos que una restauración real:

1. verifica el `.sha256`;
2. crea una base temporal con dueño `condominios_staging`;
3. restaura el respaldo con `pg_restore --no-owner --no-acl --role=condominios_staging --exit-on-error`;
4. compara la cantidad de filas de cada tabla con la base original. No compara `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` ni `failed_jobs`, que cambian solas.

Si algo no coincide, termina con error y el servicio queda en `failed`. Para verla:

```bash
systemctl status condo-staging-restauracion.service
journalctl -u condo-staging-restauracion.service -n 20
```

Para correrla a mano: `sudo systemctl start condo-staging-restauracion.service`.

Primera prueba, el 2026-12-16: `OK: 20 tablas y 200 filas coinciden; 22 migraciones en la copia.` También se comprobó que falla con una copia alterada (una migración de menos) y con un `.sha256` que no coincide.

### Restaurar staging desde un respaldo

Esto reemplaza la base de staging. En la Pi:

```bash
sudo systemctl stop condo-staging-queue
cd /var/www/condo-staging && php artisan down
sudo -u postgres dropdb --force condominios_staging
sudo -u postgres createdb --owner=condominios_staging condominios_staging
sudo -u postgres pg_restore --no-owner --no-acl --role=condominios_staging --exit-on-error \
    --dbname=condominios_staging /var/backups/condo-staging/<archivo>.dump
php artisan migrate --force
php artisan up
sudo systemctl start condo-staging-queue
```

- `migrate --force` solo hace algo si el respaldo es de antes de la última migración.
- `btree_gist` vuelve con el respaldo: es una extensión _trusted_ y el dueño de la base la puede crear.
- Para restaurar desde la copia de la PC, primero se sube el archivo: `scp <archivo>.dump gerd@192.168.0.12:` y se usa esa ruta.

### Instalar los respaldos

En la Pi:

```bash
sudo install -d -m 755 /usr/local/lib/condo-staging
sudo install -m 755 deploy/staging/respaldar.sh deploy/staging/probar-restauracion.sh /usr/local/lib/condo-staging/
sudo install -d -o postgres -g gerd -m 2750 /var/backups/condo-staging
sudo cp deploy/staging/condo-staging-respaldo.* deploy/staging/condo-staging-restauracion.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now condo-staging-respaldo.timer condo-staging-restauracion.timer
```

Los servicios corren como `postgres`, con grupo `gerd`. Así `gerd` puede leer los respaldos por scp sin ser dueño de nada en PostgreSQL. Los scripts se copian a `/usr/local/lib` para no depender de la rama que tenga el clon.

En la PC, desde PowerShell:

```powershell
Copy-Item deploy\staging\traer-respaldos.ps1 "$HOME\Respaldos\traer-respaldos-condo-staging.ps1"
$accion = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$HOME\Respaldos\traer-respaldos-condo-staging.ps1`""
$ajustes = New-ScheduledTaskSettingsSet -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
Register-ScheduledTask -TaskName 'condo-staging traer respaldos' -Action $accion -Trigger (New-ScheduledTaskTrigger -Daily -At '10:00') -Settings $ajustes
```

Usa la llave `~/.ssh/condo_homelab_ed25519`. El resultado de cada corrida queda en `traer-respaldos.log`, en la carpeta de respaldos.

## Pendiente

- **HTTPS:** se decide cuando haga falta mostrar staging fuera de la red local, por ejemplo con Cloudflare Tunnel.
