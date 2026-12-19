# Demo: una visita invitada, del teléfono a portería

Esta guía sirve para mostrar el cierre de la fase 2A-2. Una residente invita desde su teléfono, la visita llega con el QR, el guardia la registra sin escribir sus datos y la residente recibe el aviso. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/InvitationJourneyTest.php` hace el mismo recorrido de punta a punta.

## Antes de empezar

- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                  | Para qué                                     |
| ----------------------- | -------------------------------------------- |
| `propietario@demo.test` | Patricia: vive en A-101 y hace la invitación |
| `guardia@demo.test`     | Gabriel: registra el ingreso                 |
| `admin@demo.test`       | Ana: invitaciones y bitácora                 |

- **Dos sesiones:** abrí la de Patricia en una ventana y la del guardia en otra de incógnito, o usá dos teléfonos.
- **Correos:** en staging se leen en `http://192.168.0.12:8025`; en la PC, en `http://localhost:8025`.
- **Cola:** los avisos salen por la cola. En la PC tiene que estar corriendo `php artisan queue:work`.
- **HTTPS:** la cámara y los avisos en el dispositivo piden HTTPS o `localhost`. En staging, por IP, se usa el código de 8 caracteres y el aviso llega solo por correo.

## 1. Los avisos (residente)

1. En **Mi cuenta → Notificaciones**, tocá **Activar avisos** y aceptá el permiso. En staging este paso se saltea.

## 2. La invitación (residente)

1. **Portería → Mis visitas → Invitar.** Escribí un nombre y dejá las fechas que propone: de ahora a la medianoche.
2. Aparecen el QR, el código y **Compartir por WhatsApp**.
3. Abrí el enlace en otra ventana: es lo que ve la visita, sin cuenta y sin datos personales de más.

## 3. El ingreso (guardia)

1. **Portería → Registrar ingreso → Tiene invitación.** Apuntá al QR o escribí el código.
2. El formulario se completa solo y muestra quién invita. Anotá el CI si falta y tocá **Registrar ingreso**.
3. Intentá usar el mismo código otra vez: el sistema explica que ya se usó.

## 4. El aviso (residente)

1. A Patricia le llega «Entró…» con la hora. Al tocar el aviso se abre **Mis visitas**.
2. En **Últimos ingresos** está la visita, marcada como **Adentro**. Cuando el guardia registra la salida, aparece la hora.

## 5. Una visita frecuente

1. **Mis visitas frecuentes** (residente): Juana Choque viene lunes, miércoles y viernes de 08:00 a 17:00.
2. En portería, escribí su CI, `3344556`. Dentro de su horario dice **La esperan**; si no, **Fuera de horario**. El sistema avisa y no bloquea.

## 6. Lo que ve la administración

1. **Portería → Invitaciones:** las vigentes de todo el condominio, sin el QR de las que hicieron los residentes. Desde ahí también se invita, por ejemplo al técnico del ascensor.
2. **Portería → Visitas frecuentes:** las de todas las unidades.
3. **Portería → Bitácora:** se filtran las que entraron con invitación.

## Para el piloto

1. Publicar el sistema con HTTPS. Sin eso no hay cámara ni avisos en el teléfono.
2. Configurar una cuenta de correo real y los datos de Firebase (`.env.example`).
3. Compartir [la guía para residentes](guia-residentes.md) y repasar [la de portería](guia-porteria.md) con los guardias.
4. **Cuando un residente se muda, ponerle la fecha de salida («Hasta») en lugar de quitarlo de la unidad.** Así quien llega después, o el propietario, no ve sus visitas.
