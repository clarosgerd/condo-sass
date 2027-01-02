# Lista del primer despliegue

Lista para el día en que se instala producción desde cero. Va en orden: cada paso remite a la sección del [README](README.md) con los comandos y termina con una comprobación. No pases al siguiente si la comprobación no da.

## Antes del día

Sin estas cosas el día se corta a mitad de camino.

- [ ] **Dominio.** Sin dominio no hay HTTPS ni correo, y `produccion:revisar` no da el visto bueno. Si no llega a tiempo, instalá igual hasta el paso 6 y dejá el resto, y la apertura del piloto, para cuando esté.
- [ ] **Cuenta de Resend**, lista para verificar el dominio.
- [ ] **Bucket privado** (Spaces o B2) con su regla de 30 días y una clave de acceso solo para ese bucket.
- [ ] **Clave de cifrado de los respaldos** creada en tu PC con `age-keygen`, con una copia fuera de la PC (README §8).
- [ ] **Cobro del plan.** Decidí cómo te paga la administradora del piloto: por QR, con la cuenta SIP de la plataforma que se carga en el panel, o por transferencia, con los datos de la cuenta en `PLATFORM_BANK_*`. Pueden ser las dos.
- [ ] **Precios de Básico y Profesional.** La base nueva crea los cuatro planes sin precio y con 3 %. Premium ya está decidido (150 Bs, 2 %, 0 por vivienda). Los otros dos se cargan o se desactivan antes de abrir el registro.
- [ ] **`DEMO_PASSWORD`** elegida (no `password`) y, si querés que las facturas de servicios se lean solas, una `ANTHROPIC_API_KEY`.
- [ ] **Firebase** (opcional): sin él, los avisos salen por correo.

## El día: servidor

1. [ ] **Droplet** (README §1): Debian 13, 2 GB, firewall con 22, 80 y 443.
    - Comprobación: entrás por SSH con la llave.
2. [ ] **Servidor** (§2): usuario `condo`, SSH sin contraseña ni root, UTC, swap, paquetes y Node 22.
    - Comprobación, desde otra terminal y como `condo`: `php -v` da 8.4, `/opt/node22/bin/node -v` da 22 y `timedatectl` dice UTC.
3. [ ] **Base** (§3): rol `condominios`, base `condominios` y la extensión `btree_gist`.
    - Comprobación: `sudo -u postgres psql -d condominios -c '\dx'` muestra `btree_gist`.
4. [ ] **App** (§4): el clon de `main`, el `.env`, las dependencias, el build y `migrate --force`. En el `.env` revisá sobre todo:
    - `APP_URL=https://<dominio>`, `SANCTUM_STATEFUL_DOMAINS` y `MAIL_FROM_ADDRESS` con el dominio;
    - `DB_PASSWORD`, `RESEND_API_KEY` y `SUPPORT_EMAIL`;
    - `PAYMENTS_SIMULATOR=false`;
    - `DEMO_PASSWORD`, `DEMO_PUBLIC=true` (el botón «Probá la demo» de la página comercial), `ANTHROPIC_API_KEY` y, si corresponde, `PLATFORM_BANK_*` y `FCM_*`.

    Comprobación: `php artisan migrate:status --pending` no lista nada y `php artisan tinker --execute="echo App\Modules\Tenancy\Models\Plan::pluck('name');"` muestra Básico, Premium, Profesional y Demo.

5. [ ] **Dominio y HTTPS** (§5), con `certbot renew --dry-run`.
    - Comprobación: `https://<dominio>/login` abre con el candado.
6. [ ] **Cola y scheduler** (§6).
    - Comprobación: `systemctl status condo-queue` dice `active (running)` y existe `/etc/cron.d/condo`.
7. [ ] **Correo** (§7): dominio verificado en Resend, con SPF, DKIM y DMARC.
    - Comprobación: el correo de prueba llega a la bandeja de entrada, no a spam.
8. [ ] **Respaldos** (§8): clave pública, `rclone.conf`, scripts y timers.
    - Comprobación: en el bucket aparecen el `.dump.age` y el `archivos-*.tar.gz.age`, el `.dump.age` se descifra en tu PC y `sudo systemctl start condo-restauracion.service` termina bien.
9. [ ] **Superadmin** (§9): `plataforma:crear-superadmin` y después `produccion:revisar`.
    - Comprobación: `produccion:revisar` sin errores. Entrás con la cuenta y activás la verificación en dos pasos.
10. [ ] **Actualizar** (§10): instalá el `sudoers` y corré `actualizar.sh` una vez, aunque no haya nada nuevo.
    - Comprobación: termina con «sin migraciones nuevas» y `/login responde 200`.
11. [ ] **Snapshot del droplet**, con el servidor limpio y andando. Si algo de lo que sigue sale mal, se vuelve a este punto.

## El día: configuración en el panel

Con la cuenta de superadmin:

12. [ ] **Planes** (`/plataforma/planes`): Premium en 150 Bs, 2 % y 0 por vivienda. Básico y Profesional, según lo que decidiste; si no tienen precio todavía, desactivalos.
13. [ ] **Cobro por QR** (`/plataforma/cobro-qr`), si vas a cobrar el plan por QR: las credenciales SIP de la plataforma. Se guardan cifradas en la base.
14. [ ] **Empresas de servicios** (`/plataforma/empresas-de-servicios`): ya vienen cargadas. Revisá que Cochabamba tenga ELFEC y SEMAPA.
15. [ ] **Demo:** `sudo -u www-data php artisan plataforma:reiniciar-demo --dry-run` y después `--force` (README §9, «La Demo»).
    - Comprobación: entrás con `admin@prueba.test` y la `DEMO_PASSWORD`, ves Torres del Sur en La Paz y Jardines del Valle en Cochabamba, y **Ayuda** abre la guía de la administradora.
16. [ ] **Vigilancia** (§11): un chequeo externo a `https://<dominio>/up` cada 5 minutos, con aviso por correo.

## Abrir al piloto

17. [ ] Repasá la lista «Antes de abrir al piloto» del README: todo marcado.
18. [ ] La administradora del piloto se registra en la portada con **Registrá tu administradora** y paga el primer mes.
19. [ ] En `/plataforma/solicitudes` revisás el pago y le das el alta. Le llega un correo con los **Primeros pasos**. En **Administradoras**, confirmá que quedó en Premium al 2 %.
20. [ ] Crea el condominio con la ciudad **Cochabamba**, carga las viviendas e invita a su equipo. Para eso le pasás la [guía de la administradora](../../docs/guia-administradora.md), que también está en el botón **Ayuda**.

## Si algo sale mal

- **`actualizar.sh` cortó con la app en mantenimiento:** revisá el error y volvé con `php artisan up`.
- **La base quedó mal:** «Restaurar» del README §8, con el respaldo que sacó `actualizar.sh` antes de migrar.
- **El servidor quedó mal:** volvé a la Snapshot del paso 11.
