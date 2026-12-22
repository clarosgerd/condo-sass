# Demo: pagar las expensas con QR

Esta guía sirve para mostrar el cobro automático por QR sin mover dinero. Un residente paga, el abono se registra solo, y la administración resuelve un pago que no calzó.

## Antes de empezar

- **Simulador:** tiene que estar `PAYMENTS_SIMULATOR=true` en el `.env` y haber corrido `php artisan db:seed`. En producción no funciona.
- **Cola:** los avisos del banco entran por la cola. En la PC tiene que estar corriendo `php artisan queue:work`.
- **Condominio:** Torres del Sur. Jardines del Valle sigue con su QR propio y comprobante, para mostrar la diferencia.
- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                | Para qué                                     |
| --------------------- | -------------------------------------------- |
| `inquilino@demo.test` | Debe varios cargos y paga con QR             |
| `admin@demo.test`     | Revisa los pagos que no se registraron solos |

## 1. El pago (residente, en el teléfono)

1. **Cobranza → Mis pagos → Pagar con QR.** Aparecen los cargos, del más antiguo al más nuevo.
2. Desmarcá el segundo: quedan solo los anteriores. Siempre se cubre primero lo más viejo.
3. Tocá **Generar QR**. Abajo dice «SIMULADO, no pagar».
4. En **Simulador**, tocá **Se paga**. A los pocos segundos la pantalla pasa sola a **Pagado**, con el botón **Ver recibo**.

## 2. Lo que no calza (administración)

1. **Cobranza → Abonos → Pagos por QR.** La pestaña muestra cuántos esperan una decisión. La demo trae uno: el inquilino pagó de más.
2. Abrilo: muestra el monto del QR, lo que entró y lo que debe la unidad.
3. **Aplicar** registra un abono por lo que entró; lo que sobra queda a favor. **Marcar para devolver** pide un motivo y queda pendiente hasta confirmar la devolución.
4. El residente recibe un correo con lo que se decidió.

## 3. La conciliación

En **Pagos por QR → Conciliación por día** se compara «Recibido» con el extracto del banco. Se exporta a Excel y PDF.

## 4. El plan de la administradora

1. Con `admin@demo.test`: **Administradora → Plan y pagos**. Muestra el plan, las viviendas usadas y lo que debe.
2. **Pagar con QR** genera un QR por todo el saldo. Se paga igual que antes, desde el simulador.
3. Con `superadmin@demo.test`: **Plataforma → Facturación → Gestora Andina**. El pago ya está registrado. Si en el simulador se eligió **Se paga otro monto**, acá se aplica o se devuelve.

## 5. Una administradora nueva

1. Sin sesión, en la portada: **Registrá tu administradora**. Se completa el nombre, el teléfono, el plan y los datos de quien responde.
2. Hay que verificar el correo: en staging llega a Mailpit.
3. En **Plan y pagos** queda **En revisión**, con el primer mes cobrado. Se paga por QR, o se avisa una transferencia con el comprobante.
4. Con `superadmin@demo.test`: en **Facturación** se aprueba el comprobante.
5. En **Solicitudes** aparece con lo que pagó. **Dar el alta** la activa y le manda un correo al responsable con los **Primeros pasos**: desde ahí crea su condominio y sigue sola ([guía](guia-administradora.md)).
6. O se escribe un motivo y se toca **Rechazar**: los cobros se anulan, al responsable le llega el motivo y, si pagó, se le avisa que se le devuelve. Las que no pagan en 7 días vencen solas y quedan en la pestaña **Rechazadas**.

## Otros casos para mostrar

| En el simulador                        | Qué pasa                                                         |
| -------------------------------------- | ---------------------------------------------------------------- |
| **Se paga y el aviso llega dos veces** | Se registra un solo abono                                        |
| **Se paga después de vencer**          | Queda en revisión                                                |
| **El banco no responde**               | Sigue pendiente. Al tocar **Se paga** después, entra normalmente |
| **Vence sin pagarse**                  | El QR deja de servir y hay que generar otro                      |
