# Demo: portería sin internet

Esta guía muestra el cierre de la fase 2B: el guardia sigue registrando sin conexión, y lo registrado se envía solo cuando vuelve la conexión. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/OfflineGateJourneyTest.php` recorre lo mismo del lado del servidor.

## Antes de empezar

- **Cuentas:** `guardia@demo.test` (Gabriel), con la contraseña `password`. Para mirar la bitácora, `admin@demo.test`.
- **HTTPS:** para reabrir la portería sin conexión y leer el QR, el sistema tiene que abrirse con `https://` o en `localhost`.
    - En staging, que se abre por IP, la portería funciona sin conexión si ya estaba abierta, y las invitaciones se reconocen por el código de 8 caracteres.
- **Cortar la red:**
    - en el teléfono, con el modo avión;
    - en la computadora, en Chrome: **F12 → Network → Offline**.
- **Datos que trae la demo:**
    - la invitación de Lucía Fernández, para un solo ingreso;
    - la del técnico del ascensor, para dos ingresos;
    - Juana Choque, visita frecuente con CI `3344556`, que va lunes, miércoles y viernes de 08:00 a 17:00;
    - Ricardo Saucedo, persona restringida con CI `4455667`.
    - Los códigos de las invitaciones se ven en **Portería → Invitaciones**, con `admin@demo.test`.

## 1. Preparar el teléfono (con conexión)

1. Entrá como guardia y abrí **Portería → Registrar ingreso**. Si aparece **Instalar**, instalala.
2. Esperá unos segundos. El teléfono guarda la portería y la lista del día: invitaciones, visitas frecuentes y restringidos.

## 2. Cortar la red

1. Activá el modo avión. Aparece el aviso amarillo **«Sin conexión»**.
2. **Un ingreso:** escribí un CI y un nombre y tocá **Registrar ingreso**.
    - En **Adentro ahora** aparece con la marca **Sin enviar**.
    - El aviso cuenta cuántos registros hay por enviar.
3. **Una invitación:** tocá **Tiene invitación** y escribí el código de Lucía Fernández.
    - El formulario se completa igual que con conexión.
    - Si intentás usar el mismo código otra vez, dice que **ya se usó**, porque cuenta el ingreso que espera en el teléfono.
4. **Una visita frecuente:** escribí `3344556`. Aparece Juana Choque con su horario y si la esperan a esta hora.
5. **Una persona restringida:** escribí `4455667`. Sale el cuadro rojo, igual que con conexión.
6. **Una salida:** tocá **Salió** en alguien que ya estaba adentro. Desaparece de la lista y queda por enviar.

## 3. Cerrar y volver a abrir sin conexión (solo con HTTPS)

1. Cerrá la app y volvé a abrirla en modo avión.
2. Si abre en **«Sin conexión»**, tocá **Abrir portería sin conexión**.
3. Lo registrado sigue ahí, marcado **Sin enviar**.

## 4. Volver a la conexión

1. Desactivá el modo avión. El aviso desaparece y la lista se actualiza sola.
2. Con `admin@demo.test`, abrí **Portería → Bitácora**. Los ingresos aparecen con la hora en que ocurrieron, no con la hora en que se enviaron.
3. Lucía Fernández figura como **Invitado**.

## 5. Lo que no se pudo guardar

Si al enviar algo no pasa la revisión del servidor, el teléfono lo muestra:

- **En rojo:** no se guardó. Puede ser porque pasaron más de 72 horas o porque la hora del teléfono está mal.
- **En amarillo:** se guardó, pero con una observación. Por ejemplo, la invitación ya se había usado en otro teléfono. En ese caso el ingreso queda como visita común.

El guardia lo lee y toca **Entendido**.

## Para el piloto

1. Publicar el sistema con HTTPS. Sin eso no se reabre la portería sin conexión, no se lee el QR y no hay cámara.
2. Pedir a cada guardia que abra **Portería** con conexión al empezar el turno. Así el teléfono guarda la lista del día.
3. Al cambiar de turno, revisar que no quede nada **Sin enviar** antes de cerrar la sesión.
