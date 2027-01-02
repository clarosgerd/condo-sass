# Producción (PR1)

Producción corre en un droplet propio de DigitalOcean, armado a mano con los mismos pasos que [staging](../staging/README.md): Nginx, PHP-FPM, PostgreSQL, la cola y el cron en el mismo servidor. No comparte servidor con otros sistemas.

| Qué       | Dónde                                                                                                     |
| --------- | --------------------------------------------------------------------------------------------------------- |
| Servidor  | Droplet Debian 13 x64, usuario `condo` con sudo; acceso solo con llave SSH                                |
| App       | `/var/www/condo` (clon de `main`), dueño `condo:www-data`; `.env` 640 grupo `www-data`                    |
| PHP       | 8.4-FPM de Debian, socket `/run/php/php8.4-fpm.sock`                                                      |
| Node      | 22 oficial en `/opt/node22`, solo para el build                                                           |
| Base      | `condominios`, dueño `condominios` (no es superusuario); conexión por `::1`                               |
| Nginx     | `/etc/nginx/sites-available/condo` (copia: [nginx-condo.conf](nginx-condo.conf)), HTTPS con Let's Encrypt |
| Cola      | servicio `condo-queue` ([condo-queue.service](condo-queue.service))                                       |
| Scheduler | `/etc/cron.d/condo` ([cron-condo](cron-condo))                                                            |
| Correo    | Resend, con el dominio verificado                                                                         |
| Respaldos | timers `condo-respaldo` (base y archivos, con copia cifrada a un bucket) y `condo-restauracion`           |

Para el día de la primera instalación, seguí la [lista del primer despliegue](primer-despliegue.md): recorre estas secciones en orden, con una comprobación en cada paso.

El dominio todavía no está decidido: en los archivos figura `condominios.ejemplo.com`. Se reemplaza en tres lugares: [nginx-condo.conf](nginx-condo.conf), el `.env` (`APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, `MAIL_FROM_ADDRESS`) y el comando de `certbot`.

## Antes de empezar

| Qué                                            | Para qué                                                                    | Costo aproximado  |
| ---------------------------------------------- | --------------------------------------------------------------------------- | ----------------- |
| Droplet de 2 GB                                | La app, la base y el build (con 1 GB el build de Vite se queda sin memoria) | 12 USD/mes        |
| Dominio                                        | HTTPS, el correo y el push web                                              | según el dominio  |
| Cuenta de Resend                               | Los correos (invitaciones, avisos, soporte)                                 | 0 hasta 3.000/mes |
| Bucket S3 (DigitalOcean Spaces o Backblaze B2) | La copia de los respaldos fuera del servidor                                | 5 USD/mes o menos |
| Proyecto de Firebase                           | El push (opcional: sin él los avisos salen por correo)                      | 0                 |

## 1. Crear el droplet

1. **Imagen:** Debian 13 x64, plan de 2 GB. Elegí la región que mejor responda desde Bolivia: medilo con `ping` a las IP de prueba de cada región.
2. **Acceso:** solo con llave SSH; no cargues contraseña de root.
3. **Firewall de DigitalOcean:** entrada 22 (si podés, solo desde tu IP), 80 y 443; nada más.
4. **Backups del droplet** (opcional, +20 %): una foto semanal de todo el disco. No reemplaza los respaldos de la base, que son diarios y se prueban.

## 2. Preparar el servidor

Como root, la primera vez:

```bash
adduser condo && usermod -aG sudo condo
install -d -m 700 -o condo -g condo /home/condo/.ssh
cp ~/.ssh/authorized_keys /home/condo/.ssh/ && chown condo:condo /home/condo/.ssh/authorized_keys
# SSH solo con llave y sin root:
sed -i 's/^#\?PasswordAuthentication .*/PasswordAuthentication no/; s/^#\?PermitRootLogin .*/PermitRootLogin no/' /etc/ssh/sshd_config
systemctl reload ssh
# La app espera el servidor en UTC (las horas de pared se calculan en la app).
timedatectl set-timezone UTC
# Swap de 2 GB, para que el build no se quede sin memoria.
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile && echo '/swapfile none swap sw 0 0' >> /etc/fstab
apt-get update && apt-get install -y unattended-upgrades && dpkg-reconfigure -plow unattended-upgrades
```

Probá entrar como `condo` en otra terminal **antes** de cerrar la de root.

Paquetes:

```bash
sudo apt-get install -y nginx postgresql php8.4-fpm php8.4-cli php8.4-pgsql php8.4-intl php8.4-mbstring \
    php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-bcmath composer unzip git certbot age rclone
```

**Node 22:** bajar `node-v22.x-linux-x64.tar.xz` de nodejs.org, verificarlo contra `SHASUMS256.txt` y descomprimirlo en `/opt`, con el enlace `/opt/node22`.

## 3. Base

Como `postgres`. La extensión la crea `postgres`, porque un usuario común no puede:

```sql
CREATE ROLE condominios LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD '...';
CREATE DATABASE condominios OWNER condominios;
\c condominios
CREATE EXTENSION btree_gist;
```

PostgreSQL escucha solo en el servidor (es lo que trae Debian): no lo abras al exterior. Como en staging, el `.env` usa `DB_HOST=::1`.

## 4. App

```bash
sudo install -d -o condo -g www-data -m 2775 /var/www/condo
git clone --branch main https://github.com/clarosgerd/condo-sass.git /var/www/condo
cd /var/www/condo
cp deploy/produccion/env.produccion.example .env && chmod 640 .env && sudo chgrp www-data .env
```

Completá el `.env`: contraseña de la base, dominio, `RESEND_API_KEY`, `SUPPORT_EMAIL` y el resto de lo que está vacío. Después:

```bash
umask 002
php artisan key:generate
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
PATH=/opt/node22/bin:$PATH npm ci && PATH=/opt/node22/bin:$PATH npm run build
php artisan migrate --force
sudo chgrp -R www-data storage bootstrap/cache && sudo chmod -R g+rwX storage bootstrap/cache
```

**Nunca** corras `db:seed` ni `actualizar.sh --demo` en producción: la demo crea cuentas con contraseña conocida (`produccion:revisar` lo marca como error, y los seeders de la demo se niegan a correr con `APP_ENV=production`).

## 5. Dominio y HTTPS

1. En el DNS del dominio, un registro `A` (y `AAAA` si el droplet tiene IPv6) hacia el droplet.
2. Para sacar el certificado, Nginx tiene que atender el 80 antes de tener certificado. Copiá la configuración con solo el primer bloque `server` (el del 80), o comentá temporalmente el del 443:
    ```bash
    sudo install -d /var/www/letsencrypt
    sudo cp deploy/produccion/nginx-condo.conf /etc/nginx/sites-available/condo
    sudo sed -i 's/condominios.ejemplo.com/<dominio>/g' /etc/nginx/sites-available/condo
    sudo ln -s /etc/nginx/sites-available/condo /etc/nginx/sites-enabled/condo && sudo rm -f /etc/nginx/sites-enabled/default
    sudo certbot certonly --webroot -w /var/www/letsencrypt -d <dominio> --email <tu correo> --agree-tos
    ```
3. Con el certificado, dejá los dos bloques, `sudo nginx -t` y `sudo systemctl reload nginx`.
4. La renovación la hace el timer de `certbot` solo. Para que Nginx tome el certificado nuevo:
    ```bash
    echo -e '#!/bin/sh\nsystemctl reload nginx' | sudo tee /etc/letsencrypt/renewal-hooks/deploy/nginx && sudo chmod 755 /etc/letsencrypt/renewal-hooks/deploy/nginx
    sudo certbot renew --dry-run
    ```

El encabezado HSTS obliga a los navegadores a usar HTTPS durante un año: dejalo recién cuando el dominio y el certificado estén firmes.

## 6. Cola y scheduler

```bash
sudo cp deploy/produccion/condo-queue.service /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now condo-queue
sudo cp deploy/produccion/cron-condo /etc/cron.d/condo
```

## 7. Correo (Resend)

1. En Resend, **Domains → Add domain** con el dominio (o un subdominio, por ejemplo `avisos.<dominio>`), y cargá en el DNS los registros que muestra (SPF y DKIM). Sumá un DMARC: `_dmarc` TXT `v=DMARC1; p=none; rua=mailto:<tu correo>`.
2. Cuando figure **Verified**, creá una API key con permiso **Sending access** solo para ese dominio y ponela en `RESEND_API_KEY`.
3. `MAIL_FROM_ADDRESS` tiene que ser de ese dominio.
4. Probá: `php artisan tinker --execute="Mail::raw('Prueba', fn (\$m) => \$m->to('<tu correo>')->subject('Prueba'));"`.

## 8. Respaldos

Cada noche a las 03:00 (`condo-respaldo.timer`):

1. [respaldar.sh](../staging/respaldar.sh), el mismo de staging, saca el `pg_dump` de `condominios`, comprueba que se pueda leer y deja 14 días en `/var/backups/condo`;
2. [subir-respaldo.sh](subir-respaldo.sh) empaqueta `storage/app/private` (comprobantes, documentos, actas), cifra los dos con `age` y los sube al bucket, comprobando el tamaño.

Los domingos a las 04:00, `condo-restauracion.timer` prueba que el respaldo se restaura, con el mismo [probar-restauracion.sh](../staging/probar-restauracion.sh) de staging.

### Clave de cifrado

Se crea **en tu PC**, no en el servidor:

```bash
age-keygen -o condo-respaldos.key   # guardala en un lugar seguro y con copia: sin ella no se puede restaurar
age-keygen -y condo-respaldos.key   # muestra la clave pública (age1...)
```

En el servidor va solo la pública: `sudo install -d -m 750 /etc/condo && echo 'age1...' | sudo tee /etc/condo/respaldo-age.pub`. Así, quien entre al bucket, o incluso al servidor, no puede leer los respaldos que ya se subieron.

### Bucket

1. Creá un bucket privado (DigitalOcean Spaces o Backblaze B2), por ejemplo `condo-respaldos`.
2. Ponele una regla de ciclo de vida que borre los objetos de más de 30 días.
3. Creá una clave de acceso **solo para ese bucket** y cargala en `/etc/condo/rclone.conf` (600, root):
    ```ini
    [respaldos]
    type = s3
    provider = DigitalOcean
    access_key_id = ...
    secret_access_key = ...
    endpoint = nyc3.digitaloceanspaces.com
    acl = private
    ```
    Para B2: `provider = Other` y el `endpoint` S3 que muestra el bucket.

### Instalar

```bash
sudo install -d -m 755 /usr/local/lib/condo
sudo install -m 755 deploy/staging/respaldar.sh deploy/staging/probar-restauracion.sh deploy/produccion/subir-respaldo.sh /usr/local/lib/condo/
sudo install -d -o postgres -g postgres -m 750 /var/backups/condo
sudo cp deploy/produccion/condo-respaldo.* deploy/produccion/condo-restauracion.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now condo-respaldo.timer condo-restauracion.timer
sudo systemctl start condo-respaldo.service && journalctl -u condo-respaldo.service -n 20
```

Fijate en el bucket que aparezcan el `.dump.age` y el `archivos-*.tar.gz.age`.

### Restaurar

Desde el servidor (los 14 días locales):

```bash
sudo systemctl stop condo-queue
cd /var/www/condo && php artisan down
sudo -u postgres dropdb --force condominios
sudo -u postgres createdb --owner=condominios condominios
sudo -u postgres pg_restore --no-owner --no-acl --role=condominios --exit-on-error \
    --dbname=condominios /var/backups/condo/<archivo>.dump
php artisan migrate --force && php artisan up
sudo systemctl start condo-queue
```

Desde el bucket (si se perdió el servidor), en tu PC:

```bash
rclone copy respaldos:condo-respaldos/<año>/<mes>/<archivo>.dump.age .
age --decrypt -i condo-respaldos.key -o <archivo>.dump <archivo>.dump.age
scp <archivo>.dump condo@<servidor>:
```

y seguí con los pasos de arriba usando esa ruta. Los archivos privados: `age --decrypt` del `archivos-*.tar.gz.age` y `tar -xzf` dentro de `/var/www/condo/storage/app` (con `umask 002` y el grupo `www-data`).

## 9. Primer superadmin y revisión

```bash
php artisan plataforma:crear-superadmin <tu correo> --name="<tu nombre>"
php artisan produccion:revisar
```

`produccion:revisar` sale con error si algo impide abrir: debug prendido, sin HTTPS, cookie de sesión insegura, correo que no sale, cola síncrona, simulador de pagos, base sin conectar o con migraciones pendientes, carpetas sin permiso, cuentas de la demo. Los avisos (sin buzón de soporte, sin push, sin cuenta bancaria del plan) no cortan. Entrá con la cuenta nueva y activá la verificación en dos pasos en tu perfil.

### La Demo

La administradora del plan Demo es para quien quiere probar el sistema. Se crea una vez a mano y después el scheduler la vuelve a sus datos de ejemplo todos los días a las 03:00:

```bash
php artisan plataforma:reiniciar-demo --dry-run   # qué se borraría
php artisan plataforma:reiniciar-demo --force     # la crea (o la reinicia) ahora
```

Sus cuentas son `admin@`, `directorio@`, `contador@`, `mantenimiento@`, `guardia@`, `propietario@` e `inquilino@prueba.test`, con la contraseña de `DEMO_PASSWORD` (sin superadmin). A las direcciones `.test` no les sale ningún correo. El comando se niega si hay más de una administradora en el plan Demo o si la que está tiene pagos del plan.

Con `DEMO_PUBLIC=true`, la página comercial muestra **Probá la demo**: tres botones (administración, residente, portería) que entran a `admin@`, `propietario@` y `guardia@prueba.test` sin contraseña. Esas cuentas no cambian la cuenta (perfil, contraseña, dos pasos, passkeys, avisos al celular) y la Demo solo suma cuentas `@prueba.test`, no escribe al soporte ni paga el plan.

### Planes y servicios (doc 22)

En una instalación nueva, las migraciones crean los cuatro planes sin precio y con 3 %: cargalos en `/plataforma/planes` antes de abrir el registro. Lo que sigue es solo para un servidor que ya tenía datos.

La primera actualización con los planes nuevos (SP1–SP6) trae las migraciones 100103 a 100108. `actualizar.sh` hace el respaldo de la base, pero antes conviene también una **Snapshot** del droplet. Antes de actualizar:

1. **Revisá el porcentaje de uso.** El rango pasa a ser de 1 % a 3 %, y la migración 100103 sube a 1 % a la administradora que tenga 0 % (exenta). Para ver si hay alguna, corré en la base: `SELECT name, usage_rate FROM organizations WHERE usage_rate = 0;`. Si aparece una, avisale antes del próximo cobro.
2. **Completá el `.env`:** `DEMO_PASSWORD`, y `ANTHROPIC_API_KEY` para que las facturas de servicios se lean solas. Sin la clave, se cargan a mano. `UTILITY_EXTRACTOR_MODEL` cambia el modelo.
3. **La cola tiene que estar corriendo:** las facturas se leen en la cola (`ProcessUtilityBill`, hasta 10 minutos cada una).

Después de actualizar, creá la Demo con `php artisan plataforma:reiniciar-demo --force` y entrá con `admin@prueba.test` para revisarla. El cron ya trae el reinicio diario a las 03:00. La Demo usa fechas relativas al mes actual, así que nunca queda vieja.

## 10. Actualizar

```bash
sudo install -m 440 deploy/produccion/sudoers-condo /etc/sudoers.d/condo && sudo visudo -cf /etc/sudoers.d/condo
ssh condo@<servidor> /var/www/condo/deploy/produccion/actualizar.sh
```

[actualizar.sh](actualizar.sh) se niega si hay cambios sin commitear en el servidor. Hace `git pull` de `main`, `composer install --no-dev`, el build y, **solo si hay migraciones nuevas**, un respaldo y la migración con la app en mantenimiento. Después rearma los cachés, recarga PHP y la cola, corre `produccion:revisar` y comprueba que `/login` responda 200. Si corta con la app en mantenimiento, queda así para revisar: se vuelve con `php artisan up`.

## 11. Vigilar

- **Que esté arriba:** un chequeo externo cada 5 minutos a `https://<dominio>/up` (DigitalOcean Uptime o UptimeRobot), con aviso por correo.
- **Errores:** `storage/logs/laravel-<fecha>.log` (30 días, nivel `warning`). `php artisan queue:failed` muestra los envíos que fallaron.
- **Respaldos:** `systemctl list-timers 'condo-*'` y `systemctl status condo-restauracion.service` (si la prueba falla, queda en `failed`).

## Antes de abrir al piloto

- [ ] `produccion:revisar` sin errores.
- [ ] Un correo de prueba llegó a la bandeja de entrada (no a spam).
- [ ] El primer respaldo está en el bucket y se pudo descifrar en tu PC con la clave privada.
- [ ] La prueba de restauración pasó (`sudo systemctl start condo-restauracion.service`).
- [ ] `certbot renew --dry-run` pasó.
- [ ] El chequeo externo de `/up` está andando.
- [ ] La cuenta de superadmin tiene la verificación en dos pasos.
