# Demo: reservar un área común

Esta guía sirve para mostrar el módulo de reservas. La administración arma las áreas con sus reglas, una residente pide el salón para su departamento, la administración lo aprueba y el horario queda ocupado para los demás. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/Api/ReservationsApiTest.php` hace el mismo recorrido con la app.

## Antes de empezar

- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                  | Para qué                                   |
| ----------------------- | ------------------------------------------ |
| `admin@demo.test`       | Ana: arma las áreas y responde los pedidos |
| `propietario@demo.test` | Patricia: vive en A-101 y pide una reserva |

- **Sesiones:** abrí cada cuenta en una ventana distinta, o usá un teléfono y una computadora.
- **Condominio:** Torres del Sur.
- **Correos:** en staging se leen en `http://192.168.0.12:8025`; en la PC, en `http://localhost:8025`.
- **Cola:** los avisos salen por la cola. En la PC tiene que estar corriendo `php artisan queue:work`.
- **Datos:** la demo trae el salón de eventos, el parrillero y la cancha. El sábado que viene, el salón está reservado de 18:00 a 23:00 y el parrillero de 12:00 a 16:00. El domingo, el salón está cerrado por mantenimiento. El sábado siguiente hay un pedido de A-102 que espera aprobación.

## 1. Las áreas (administración)

1. **Reservas → Áreas comunes.** Cada área tiene sus días y su horario, la duración mínima y máxima, la anticipación, el límite por vivienda y si se aprueba cada pedido.
2. Abrí **Salón de eventos → Editar** y subí una foto. Los residentes la ven antes de pedir.
3. En **Bloqueos** está el mantenimiento del domingo. Un bloqueo nuevo encima de reservas ya hechas avisa cuáles toca, pero no las cancela solo.

## 2. El calendario (administración)

1. **Reservas → Reservas** abre la semana del salón. Las aprobadas, las pendientes y los bloqueos se ven distintos.
2. Arriba, un aviso dice cuántos pedidos esperan respuesta.
3. Pasá a **Mes** y tocá un día para verlo entero.

## 3. El pedido (residente)

1. **Reservas → Mis reservas.** Están las áreas con su foto y sus reglas, y las reservas de A-101.
2. Tocá **Reservar** en el salón y elegí el sábado que viene. Abajo aparece lo ocupado, de 18:00 a 23:00, sin decir de quién es.
3. Probá de 20:00 a 23:00: dice «Ese horario ya no está disponible».
4. Pedí de 12:00 a 16:00, escribí «Almuerzo familiar» y tocá **Enviar el pedido**. Queda **Espera aprobación** y el horario ya está tomado.

A Ana le llega «pedido de reserva», con el departamento y el horario.

## 4. La respuesta (administración)

1. Tocá el aviso de pedidos pendientes. Al lado de cada uno están **Aprobar** y **Rechazar**.
2. Aprobá el de A-101. A Patricia le llega «aprobaron tu reserva».
3. Rechazá el de A-102 con un motivo, por ejemplo «Ese día se pinta el salón». El horario queda libre y el motivo le llega a quien lo pidió.

## 5. El cierre

1. En **Mis reservas**, Patricia ve su reserva **Aprobada** y puede cancelarla. Si la cancela, le llega un aviso a la administración.
2. La administración también puede reservar para cualquier vivienda desde **Nueva reserva**. A ella no le aplican la anticipación ni el límite mensual.

## Para el piloto

1. **Cargar las áreas reales** con sus reglas y una foto de cada una.
2. **Decidir qué áreas se aprueban** a mano y cuáles se confirman al reservar.
3. **Cargar los feriados y mantenimientos** como bloqueos.
4. Compartir [la guía para residentes](guia-residentes.md) en el grupo de WhatsApp.
