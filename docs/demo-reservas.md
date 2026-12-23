# Demo: reservar un área común

Esta guía sirve para mostrar el módulo de reservas. La administración arma las áreas con sus reglas, una residente pide el salón para su departamento, la administración lo aprueba, confirma el pago y el horario queda ocupado para los demás. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/Api/ReservationsApiTest.php` hace el mismo recorrido con la app.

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
- **Datos:** la demo trae el salón de eventos, el parrillero y la cancha. El salón cuesta Bs. 500 (Bs. 200 al reservar) con Bs. 300 de garantía; el parrillero, Bs. 100 al reservar con Bs. 100 de garantía; la cancha es gratis. El sábado que viene, el salón está reservado de 18:00 a 23:00 y el parrillero de 12:00 a 16:00, los dos esperando pago, con sus cargos en la cuenta de cada departamento. A-101 y A-102 tienen expensas vencidas. El domingo, el salón está cerrado por mantenimiento. El sábado siguiente hay un pedido de A-102 que espera aprobación. En las últimas semanas se usó la cancha varias veces: se ve en **Reservas → Reporte de uso**.

## 1. Las áreas (administración)

1. **Reservas → Áreas comunes.** Cada área tiene sus días y su horario, la duración mínima y máxima, la anticipación, el límite por vivienda, si se aprueba cada pedido y su **Costo**: precio de uso, cuánto se paga al reservar, garantía, cuántos días antes se pagan el saldo y la garantía, y con cuánta anticipación se devuelve la reserva si el residente cancela.
2. Abrí **Salón de eventos → Editar** y subí una foto. Los residentes la ven antes de pedir.
3. En **Bloqueos** está el mantenimiento del domingo. Un bloqueo nuevo encima de reservas ya hechas avisa cuáles toca, pero no las cancela solo.

## 2. El calendario (administración)

1. **Reservas → Reservas** abre la semana del salón. Las aprobadas, las pendientes o esperando pago y los bloqueos se ven distintos.
2. Arriba, un aviso dice cuántos pedidos esperan respuesta; en la lista, otro dice cuántas reservas esperan que confirmes el pago.
3. Pasá a **Mes** y tocá un día para verlo entero.

## 3. El pedido (residente)

1. **Reservas → Mis reservas.** Están las áreas con su foto, sus reglas y lo que cuestan, y las reservas de A-101.
2. Tocá **Reservar** en el parrillero. Como A-101 tiene expensas vencidas, aparece «Esta vivienda tiene deuda vencida» y no deja reservar: un área que se cobra pide estar al día. Las gratis, como la cancha, se reservan igual.
3. Ana, en **Cobranza → Abonos → Registrar**, elige A-101 y registra lo que debe. Los abonos cubren primero lo más viejo, así que también paga la reserva del salón del sábado, que queda **Aprobada** sola.
4. Patricia vuelve al parrillero y reserva el domingo de 17:00 a 20:00. Queda **Esperando pago** con Bs. 100,00 por pagar, y el cargo ya está en su cuenta.
5. En **Reservas → Lista**, Ana toca **Registrar pago** en esa reserva: abre el abono con A-101 elegido. Registra Bs. 100 y la reserva queda **Aprobada** sin hacer nada más; a Patricia le llega «confirmaron tu reserva».

El pedido del salón, que espera aprobación:

6. Tocá **Reservar** en el salón y elegí el sábado que viene. Abajo aparece lo ocupado, de 18:00 a 23:00, sin decir de quién es.
7. Probá de 20:00 a 23:00: dice «Ese horario ya no está disponible».
8. Pedí de 12:00 a 16:00, escribí «Almuerzo familiar» y tocá **Enviar el pedido**. Queda **Espera aprobación** y el horario ya está tomado.

A Ana le llega «pedido de reserva», con el departamento y el horario.

## 4. La respuesta (administración)

1. Tocá el aviso de pedidos pendientes. Al lado de cada uno están **Aprobar** y **Rechazar**.
2. Aprobá el de A-101. Como el salón se cobra, queda **Esperando pago**: a la cuenta de A-101 van la reserva (Bs. 200), el saldo (Bs. 300) y la garantía (Bs. 300, en custodia), y a Patricia le llega «aprobaron tu reserva», con lo que falta pagar: Bs. 200,00.
3. Cuando llegue el pago, tocá **Registrar pago** y registrá el abono. La reserva queda **Aprobada** sola y a Patricia le llega «confirmaron tu reserva». Mientras no se pague, el horario sigue tomado: no vence sola.
4. Rechazá el de A-102 con un motivo, por ejemplo «Ese día se pinta el salón». El horario queda libre y el motivo le llega a quien lo pidió.

## 5. El cierre

1. En **Mis reservas**, Patricia ve su reserva **Aprobada** y puede cancelarla. Antes de cancelar ve cuánto le devuelven. Si la cancela, se anulan los cargos y lo pagado queda a favor de su vivienda; a la administración le llega un aviso para registrar el reintegro desde el abono. Si cancela con menos días de anticipación que los que pide el área, lo pagado de la reserva queda para el condominio.
2. La administración también puede reservar para cualquier vivienda desde **Nueva reserva**. A ella no le aplican la anticipación, el límite mensual ni la deuda vencida. Para una asamblea, marcá **Sin cobro**.
3. Después del uso, la reserva aparece en **Garantías por cerrar**. Con **Cerrar garantía**, la administración la devuelve entera (queda a favor de la vivienda para el reintegro) o la retiene entera, con el motivo. Al residente le llega el aviso. La demo no trae una reserva ya usada: para verlo, hace falta una reserva pagada cuyo horario ya pasó.
4. Cada mañana a las 08:00, `reservas:recordar` manda los recordatorios: el uso de mañana y el saldo o la garantía por vencer. Para probarlo en la demo, correlo a mano el día antes de una reserva.

## Para el piloto

1. **Cargar las áreas reales** con sus reglas y una foto de cada una.
2. **Decidir qué áreas se aprueban** a mano y cuáles se confirman al reservar.
3. **Cargar el costo** de cada área: precio, lo que se paga al reservar, la garantía y los días.
4. **Cargar los feriados y mantenimientos** como bloqueos.
5. Compartir [la guía para residentes](guia-residentes.md) en el grupo de WhatsApp.
