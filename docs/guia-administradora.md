# Guía para una administradora nueva

Cómo dejar un condominio listo para cobrar: crearlo, cargar las viviendas, armar la cobranza e invitar a la gente. La misma lista está en el sistema, en **Administradora → Primeros pasos**, y marca lo que ya hiciste.

## Antes de empezar

1. Registrá la administradora en la portada, con **Registrá tu administradora**, y verificá tu correo.
2. Pagá el primer mes en **Plan y pagos**, por QR o avisando la transferencia con el comprobante.
3. Cuando revisemos el pago te llega un correo con el alta. Desde ahí ya podés crear condominios.

## 1. Creá el condominio

1. En **Primeros pasos**, tocá **Crear el condominio**.
2. Completá el nombre, el país, la moneda, la zona horaria, la **ciudad** (su departamento) y cómo le dicen a cada vivienda (departamento, casa, lote…). La ciudad sirve para ofrecerte primero las empresas de luz, agua y gas de ahí; si no la elegiste, la cambiás después en **Ajustes del condominio**.
3. Tocá **Crear condominio**. Quedás como su administrador y el sistema te deja adentro.

Si administrás varios, repetí el paso por cada uno. Para pasar de uno a otro, usá **Entrar** en **Primeros pasos** o el selector de condominio del menú.

## 2. Cargá las viviendas

1. En el menú del condominio, abrí **Viviendas** y tocá **Importar**.
2. Bajá la plantilla de Excel y completá una fila por vivienda, con su propietario o inquilino si lo sabés.
3. Subí el archivo. Las filas correctas se cargan; las que tienen un error vuelven con el motivo. Corregilas y subí el archivo de nuevo: lo que ya estaba no se duplica.

También podés cargar una vivienda suelta desde **Viviendas**, con el botón para crear una.

## 3. Armá la cobranza

1. **Cuentas:** la de expensas ya viene creada. Sumá las otras que cobrás, como agua o fondo de reserva, con su día de vencimiento.
2. **Tarifas:** cuánto paga cada vivienda por mes en cada cuenta.
3. **Abonos → Cuenta bancaria:** dónde te pagan, con la cuenta o el QR del condominio. Los residentes la ven al pagar.
4. **Cargos:** generá los cargos del mes. Los residentes los ven en su portal y les llega el aviso.
5. **Mora:** en la cuenta, abrí **Editar** y cargá la regla de mora: días de gracia y una multa fija
   o un porcentaje de lo que falta. La multa sale como un cargo aparte, una vez por cada cargo vencido.

### Un ejemplo: expensa fija con el agua incluida

Un condominio cobra 350 Bs por departamento, con el agua incluida porque tiene pozos propios. La luz
y el gas los paga cada departamento por su medidor. Si se paga después del 15, la multa es de 50 Bs.

| Qué                        | Cómo se carga                                                                                        |
| -------------------------- | ---------------------------------------------------------------------------------------------------- |
| Expensa de 350 Bs          | Cuenta EXPEN, tarifa de **monto fijo** de 350. No hace falta una cuenta de agua                      |
| Vence el 15                | En EXPEN, día de vencimiento 15                                                                      |
| Multa de 50 Bs desde el 16 | Regla de mora de EXPEN: monto fijo 50, 0 días de gracia, y una cuenta de multas (por ejemplo, MULTA) |
| Si la multa sube           | Se cambia el monto en la regla. Rige para las multas que salgan desde ese día                        |

### Cuotas extraordinarias

Para un gasto puntual, como pintar la fachada, usá **Cargos → Cuota extraordinaria**:

1. Elegí la cuenta. Conviene una propia, como EXTRA · Cuotas extraordinarias.
2. Escribí el concepto, que es lo que ven los residentes, y el mes.
3. Elegí el cálculo: un **monto fijo por vivienda** o un **total repartido por alícuota**.
4. Poné la **fecha límite**.
5. Tocá **Ver vista previa**, revisá lo que le toca a cada unidad y tocá **Emitir**.

La multa por pagar tarde sale de la regla de mora de esa cuenta, desde el día siguiente a la fecha
límite. Emitirla otra vez con el mismo concepto y el mismo mes no la duplica: solo la reciben las
unidades nuevas. En el mismo mes puede haber varias cuotas con conceptos distintos.

### Recordar la deuda por WhatsApp

En **Abonos → Estado de deudas**, cada vivienda con algo vencido tiene un botón **WhatsApp**. Abre
el chat de su responsable de pago con un mensaje privado listo: lo vencido y de qué meses, las multas
impagas, la deuda total, los datos para pagar y el enlace a Mis pagos. Revisalo y tocá Enviar. El
mismo botón está en el estado de cuenta de la vivienda.

- Hace falta el **celular** del responsable de pago. Lo carga la persona en su perfil, o vos en su
  ficha de residente o en la columna **Residente celular** de la importación. Con 8 dígitos se toma
  de Bolivia (+591); de otro país, con su código.
- Debajo del botón queda la fecha del **último** recordatorio, para no mandarlo dos veces. El sistema
  no sabe si lo enviaste: anota cuándo abriste WhatsApp.
- El texto se cambia en **Mensajes para WhatsApp → Recordatorio de deuda (a una persona)**.
  [nombre], [vivienda], [vencido], [meses], [multas] y [deuda total] los completa el sistema. Ese
  mensaje no se borra.
- Las deudas nunca van al grupo del condominio: para el grupo están los recordatorios generales.

## 4. Invitá a tu equipo y a los residentes

1. Abrí **Invitaciones**.
2. Escribí el correo y elegí el rol: directorio, contador, mantenimiento, guardia, propietario o inquilino. Para propietarios e inquilinos, elegí también la vivienda. Tocá **Invitar**.
3. A cada persona le llega un correo para crear su contraseña y entrar.

Las personas que cargaste en la importación no reciben nada hasta que las invitás.

## 5. Contale a la gente cómo entrar

- Los residentes ven sus cargos, pagan y avisan sus pagos desde el celular. Para ellos está la [guía para residentes](guia-residentes.md).
- La guardia registra las visitas en **Portería**. Para ella está la [guía de portería](guia-porteria.md).

## Áreas comunes y reservas

1. En **Reservas → Áreas comunes**, cargá cada área con sus días y horario, la duración, la anticipación, el límite por vivienda, si aprobás cada pedido y su costo (precio de uso, lo que se paga al reservar y la garantía).
2. Para feriados o mantenimiento, usá **Bloqueos**: nadie puede reservar encima.
3. Los pedidos de los residentes llegan por correo y se responden en **Reservas → Lista**, con **Aprobar** o **Rechazar**.
4. En un área que se cobra, la reserva queda **Esperando pago** y sus cargos (reserva, saldo y garantía) van a la cuenta de la vivienda. Cuando recibas el pago, tocá **Registrar pago** y registrá el abono: la reserva se confirma sola. Los abonos cubren primero lo más viejo. No vence sola: si no pagan, cancelala y se anulan los cargos sin pagar.
5. Si se cancela una reserva con pagos, lo pagado queda a favor de la vivienda y te llega un aviso: devolvelo en efectivo o transferencia desde el abono, con **Registrar reintegro**. Hasta que lo hagas, ese saldo cubre sus próximos cargos. Si cancelás vos, se devuelve todo; si el residente cancela tarde una reserva ya confirmada, lo pagado de la reserva queda para el condominio.
6. Una vivienda con deuda vencida no puede reservar por sí misma un área que se cobra. Vos sí podés reservar para ella.
7. Para una asamblea u otro uso del condominio, al reservar marcá **Sin cobro**: queda aprobada sin precio ni garantía.
8. Después del uso, revisá **Garantías por cerrar** y tocá **Cerrar garantía**. Si todo quedó bien, devolvela: queda a favor de la vivienda y la devolvés en efectivo o transferencia con **Registrar reintegro** desde su abono. Si se rompió algo o el área quedó sin limpiar, retenela entera y escribí el motivo: le avisamos al residente. Solo se retiene una garantía pagada entera.
9. Cada mañana el sistema recuerda a los residentes sus reservas del día siguiente y el saldo o la garantía por vencer. Si mañana se usa una reserva que sigue esperando pago, también te avisa a vos: no vence sola, así que decidí si la cancelás.

En **Reservas → Reporte de uso** ves, por área y para el período que elijas, cuántas reservas aprobadas hubo, cuántas horas se usó, lo que se cobró y las garantías: las que siguen en custodia, las devueltas y las retenidas. Las garantías no son ingreso. Se baja en Excel.

La demo completa está en [demo de reservas](demo-reservas.md).

## Quién ve una tarea

Una tarea nace privada: la ven la administración, el directorio y el responsable. Marcada **Visible para los residentes**, la ven todos. Si es privada, en **Quién más la ve** podés sumar:

- **Personal de mantenimiento:** la ve entera en su tablero, comenta y sube fotos. El estado lo sigue cambiando el responsable (o vos).
- **Viviendas:** sus residentes la ven como una visible para todos (título, categoría, ubicación y en qué está), sin saber con qué otras viviendas se compartió. Sirve para una filtración que afecta a dos departamentos sin publicarla a todo el condominio. Hasta 50 viviendas; para más, hacela visible.

En la tarea ves con quién se compartió. Las tareas recurrentes también tienen **Quién más la ve**, y lo copian a cada tarea que crean.

## Avisar una tarea por WhatsApp

En una tarea visible para los residentes, **Compartir por WhatsApp** arma el mensaje para el grupo con los mensajes de «Arreglos» de **Mensajes para WhatsApp**. Propone el que va con el estado: «Fuera de servicio» si es nueva, «Avance» si está en proceso o en revisión, «Solucionado» si está finalizada. Podés elegir otro o el **Texto simple** (título, estado y lugar).

El equipo o lugar sale del título de la tarea; corregilo si queda largo. Lo que falta, como la hora, lo completás antes de abrir WhatsApp. Al final va un enlace a **Lo que se está atendiendo**: el residente entra con su cuenta y ve la tarea resaltada. Las tareas privadas no tienen el botón, aunque estén compartidas con algunas viviendas.

## Tareas recurrentes

Lo que se repite (barrer el ingreso, revisar las bombas, limpiar los tanques, fumigar) se carga una vez en **Mantenimiento → Tareas → Recurrentes → Nueva recurrente**:

- **Frecuencia:** diaria (todos los días o de lunes a viernes), semanal (los días que elijas, cada 1 a 12 semanas) o mensual (un día del mes, cada 1 a 12 meses). Si el mes no tiene ese día, va el último: el 31 en febrero cae el 28.
- **Desde y hasta:** desde cuándo cuenta y, si querés, hasta cuándo. «Cada 6 meses» se cuenta desde el mes de arranque.
- **Días de anticipación:** cuántos días antes aparece la tarea. La fecha límite es la del día que toca.

Cada día, a las 6 de la mañana, se crean solas las tareas que tocan, con el título, la categoría, el responsable y lo demás de la recurrente. Al responsable le llega el aviso como con cualquier tarea. Se crean aunque la anterior siga abierta, así queda a la vista lo que no se hizo. En la lista ves la próxima fecha y la última tarea creada; en cada tarea, de qué recurrente salió.

Cambiar una recurrente no toca las tareas que ya se crearon. **Pausar** la frena: al **Reactivar**, sigue desde ese día, sin crear lo que tocaba mientras estuvo pausada. El directorio ve las recurrentes, pero no las cambia.

## Alarmas de los residentes

Los residentes activan la alarma desde **Portería → Alarma** (en la web o en la app). Te llega a vos y a portería por correo y por push, aunque tengan los avisos apagados, y aparece un aviso rojo arriba en todas las pantallas hasta que alguien la toma. En **Portería → Alarmas** están las abiertas, para tomarlas y cerrarlas con lo que pasó, y el historial. El directorio ve el historial pero no las atiende.

El aviso en pantalla se revisa cada 15 segundos: aunque el push no llegue, se ve. Para que llegue al teléfono con la pantalla apagada, cada guardia tiene que activar los avisos en **Mi cuenta → Notificaciones**.

## Perdidos y encontrados

En **Portería → Perdidos y encontrados** publican los residentes, portería y la administración. Los vecinos no ven quién publicó: el contacto es por portería. Vos y portería sí lo ven, y pueden resolver o sacar cualquier aviso (por ejemplo, uno que no corresponde). Un aviso de un **menor** le llega a todo el condominio por correo y push, aunque tengan los avisos apagados; los de mascotas y objetos quedan solo en el tablón.

## Mascotas y vehículos

En la **Bitácora**, las visitas con fotos muestran la cámara: las podés ver y borrar. Portería saca hasta dos por visita (visitante, documento o placa), siempre opcionales. Se borran solas a los **30 días**; el plazo lo cambiás arriba de la bitácora, de 1 a 365 días. El directorio ve la bitácora, pero no las fotos.

### Rondas de los guardias

En **Portería → Rondas → Puntos y horarios**:

1. Cargá los **puntos** por donde pasa el guardia (portón, piscina, parqueo), con una nota de dónde está el cartel.
2. Tocá **Imprimir QR** y pegá cada cartel en su lugar, a la vista y a resguardo de la lluvia.
3. Armá las **rondas**: desde, hasta, cada cuántos minutos, qué días y por qué puntos. Si termina antes de empezar (22:00 a 06:00), sigue al día siguiente.

En **Portería → Rondas** elegís un día y ves cada vuelta: **completa**, **incompleta** (con los puntos que faltaron), **no hecha**, en curso o por hacer, y todas las pasadas con hora, guardia y ubicación. Si una vuelta **no se hizo**, te llega un aviso por correo y push (se apaga en Notificaciones → Rondas de portería). Un punto inactivo sale de las rondas; una ronda pausada no se controla. El directorio ve las rondas, pero no las configura.

En **Portería → Mascotas y vehículos** cada residente carga los de su vivienda. Vos ves los de todas, los podés buscar por placa, mascota o vivienda, y cargar o corregir los de cualquiera (por ejemplo, si un residente no usa la plataforma). Una placa no se puede repetir en el condominio. Portería los ve, pero no los edita; el directorio no los ve.

## Reportes de mantenimiento y portería

- **Tareas → Reporte de mantenimiento:** las tareas creadas en el período, por categoría y por ubicación: cuántas se terminaron, cuántas siguen abiertas o vencidas, cuánto tardaron en promedio y lo gastado en ellas. Para que un gasto sume al costo de una tarea, al registrar el egreso elegí la **Tarea de mantenimiento**, o entrá desde la tarea con **Registrar un gasto**. En la tarea ves sus gastos y el total.
- **Portería → Reporte de ingresos:** los ingresos del período por día, por hora, por tipo (personas, deliveries, proveedores) y las viviendas con más visitas, y cuántas veces se detectó a una persona restringida.

Los dos se bajan en Excel. El directorio también los ve.

## Proveedores recomendados a los residentes

En **Cobranza → Proveedores**, editá un proveedor, elegí el **rubro** y marcá **Recomendarlo a los residentes**. Hace falta el teléfono. Los residentes lo ven en **Comunidad → Proveedores recomendados** con el nombre, el contacto, el teléfono y la **nota para los residentes**. Nunca ven el NIT, el correo, las notas internas ni lo que se le pagó. Para sacarlo de la lista, desmarcalo o desactivalo.

## Votaciones

En **Comunidad → Votaciones** armás una votación: la pregunta, el detalle, las opciones (de 2 a 10), cuándo cierra y, si querés, un **quórum** (la participación mínima para que valga). Elegí cómo se cuenta:

- **Una vivienda, un voto:** votan los propietarios, uno por vivienda.
- **Por alícuota:** votan los propietarios y cada vivienda pesa lo que su alícuota. Hace falta tener las alícuotas cargadas.
- **Una persona, un voto:** para encuestas; vota cada residente, propietario o inquilino. Sirve para consultar.

Se guarda como borrador. Cuando esté lista, tocá **Abrir y avisar**: les llega un aviso a los que votan y ya no se puede editar. El día antes del cierre se les recuerda a los que todavía no votaron. Se cierra sola a la hora elegida, o antes con **Cerrar ahora**.

El voto es **secreto**: ves qué viviendas o personas votaron, para recordarles, pero nunca qué votó cada una. El resultado lo ven todos recién al cerrar, con la participación y si llegó al quórum. El directorio también arma y abre votaciones.

## Reuniones

En **Comunidad → Reuniones** armás una reunión: el título, el **orden del día** (un punto por línea), la fecha, la duración y la modalidad.

- **Virtual:** pegás el link de la sala de Google Meet, Zoom o Jitsi. Los convocados no lo ven: entran con **Unirme**, y así queda registrada su asistencia.
- **Presencial:** ponés el lugar y marcás vos la asistencia.
- **Mixta:** las dos cosas.

Elegí a quién convocás:

- **Asamblea de propietarios:** la asistencia cuenta por vivienda. Podés poner un **quórum**, medido por viviendas o por alícuota.
- **Reunión informativa:** se convoca a todos los residentes, también a los inquilinos, y cuenta cada persona.

Se guarda como borrador. Cuando esté lista, tocá **Convocar y avisar**: les llega un aviso a los convocados y otro el día antes. Convocada la podés seguir editando, por ejemplo para pegar el link; si cambiás la fecha, se avisa de nuevo. Si la cancelás, también se avisa.

Durante la reunión ves quién entró y si hay quórum. Podés marcar presente a quien vino en persona, anotar un **poder** (a nombre de quién) o sacar a alguien que no estuvo.

Desde la reunión creás sus **votaciones**. Al terminar, cerrá las votaciones y después escribí el **acta**: lo que se trató y lo que se acordó. Al tocar **Cerrar y generar el acta**, se arma un PDF con la convocatoria, la asistencia, el quórum y el resultado de las votaciones. El PDF queda en **Documentos → Actas** y les llega un aviso a los convocados. El directorio también puede convocar reuniones y cerrarlas.

## Libro de compras

En **Cobranza → Reportes → Gastos**, al pie, está el **libro de compras** del rango: los egresos con número de factura, sin los anulados. El Excel trae las columnas del Registro de Compras del SIAT en su orden, para que el contador las copie al Registro Masivo; al final van el número de egreso y el detalle, que no se copian. Los importes que el egreso no guarda (ICE, IEHD, IPJ, tasas, exentos, tasa cero, descuentos y gift card) van en 0: la base es el total y el crédito fiscal, el 13 %. El PDF trae solo las columnas con datos, para leerlo. Lo baja también el contador.

Para subirlo al SIAT sin copiar nada, tocá **Archivo para el SIAT**. Baja un Excel con solo los encabezados de la plantilla del Registro Masivo y una fila por factura: la fecha como DD/MM/AAAA y los montos con dos decimales. Si alguna factura no tiene código de autorización, o si su NIT o su número de factura llevan letras, la pantalla la lista con el número de egreso. Sale igual en el archivo: corregila ahí o sacala antes de subir.

Al cargar un egreso con factura, el número lleva solo dígitos y el código de autorización (o CUF) es obligatorio. Así el libro sale listo.

## Presupuesto del año

En **Cobranza → Presupuesto** cargás cuánto esperás cobrar y gastar cada mes, por cuenta:

1. Elegí el año. Podés cargar el anterior, el actual y el próximo.
2. Escribí los montos de cada mes, o el total del año en la última columna: se reparte en los 12 meses.
3. Para no empezar de cero, **Completar con:** el presupuesto del año anterior, lo que pasó el año anterior o lo que emiten las tarifas de expensas.
4. **Guardar borrador** cuantas veces quieras y, cuando esté listo, **Enviar al directorio**.

El directorio lo aprueba o lo observa con un comentario; si lo observa, lo corregís y lo volvés a enviar. Ya aprobado, si hace falta cambiarlo, **Reformular** crea una nueva versión con los mismos montos; mientras el directorio no la apruebe, sigue valiendo la anterior. Las versiones quedan en la lista, al pie.

Con el presupuesto aprobado:

- **Ver la ejecución:** lo presupuestado contra lo real de cada cuenta, del mes que elijas y de lo que va del año, con la diferencia y el porcentaje. Lo real es lo que entró y salió de caja: lo cobrado y lo pagado. En rojo, un ingreso por debajo o un egreso por encima de lo previsto. Se baja en Excel.
- **La rendición del mes** suma la comparación con el presupuesto, también en el PDF para residentes.
- **En el panel** te avisamos cuando una cuenta de egreso pasó lo presupuestado en lo que va del año.
- **Publicar para residentes:** lo hace el directorio. Queda en Documentos un PDF con los totales por cuenta y por mes, sin las notas, y les llega un comunicado. Si después se aprueba una reformulación, se puede publicar la versión nueva.

## Cajas: dónde está la plata

En **Cobranza → Cajas** ves cuánto hay hoy en la caja de efectivo, en la cuenta de cobro (la que ven los residentes para pagar) y en las otras cuentas bancarias que agregues.

1. **Cargá el saldo inicial** de cada caja, con su fecha: el arqueo del efectivo y el saldo del extracto del banco ese día. Desde ese mes, la rendición muestra el detalle por caja; los meses anteriores quedan como estaban.
2. Al registrar un abono, un egreso o un reintegro, elegís la **Caja**. Si no la tocás, el efectivo va a la caja de efectivo y lo demás a la cuenta de cobro. Si te equivocaste, **Cambiar** en el detalle del movimiento.
3. **Traspaso entre cajas:** cuando depositás el efectivo en el banco o retirás para la caja chica. No cambia el saldo del condominio. Podés adjuntar la boleta. Un traspaso mal cargado se anula con el motivo.

En cada caja ves sus movimientos con el saldo después de cada uno, del rango que elijas, y se bajan en Excel para compararlos con el extracto del banco. El saldo de las cajas incluye las garantías que están en custodia, por eso puede no coincidir con el saldo final de la rendición: la rendición lo indica.

Con la rendición del mes ya cerrada, no se cargan traspasos ni se cambian cajas ni saldos iniciales en ese mes. Una cuenta bancaria se desactiva cuando queda en cero.

## Fondos: la plata apartada

En **Cobranza → Fondos** apartás parte del saldo para un fin: el fondo de reserva, el mantenimiento mayor, la pintura del edificio. Un fondo no es una cuenta bancaria: la plata sigue en las cajas, pero queda reservada.

1. **Creá el fondo** con un nombre, la meta si la hay, el saldo que ya tenía apartado y desde qué fecha arranca.
2. Elegí las **cuentas que lo alimentan**: lo que se cobre de esas cuentas entra solo al fondo. Por ejemplo, la cuota de reserva que se cobra con la expensa. Una cuenta alimenta a un solo fondo; si la sacás, lo que ya entró se queda.
3. **Apartar o devolver:** pasa plata del saldo libre al fondo, o al revés, siempre con el motivo.
4. Al registrar un egreso, **Pagado con un fondo** lo descuenta del fondo. Si el fondo no alcanza, no te deja. También lo podés poner o sacar desde el detalle del egreso.

Arriba ves el **saldo libre**: el saldo del condominio menos lo que está en los fondos. Es lo que se puede gastar sin tocar los fondos; si queda en negativo, te avisamos. Cada fondo tiene sus movimientos con el saldo después de cada uno, y se bajan en Excel.

La rendición muestra cada fondo (saldo inicial, lo que entró, lo que se gastó, lo apartado y el saldo final) y el saldo libre, también en el PDF para residentes. Con la rendición de un mes cerrada no se aparta ni se cambia el fondo de un egreso en ese mes. Un fondo se desactiva cuando queda en cero.

## Extracto del banco

En **Cobranza → Cajas**, cada cuenta bancaria tiene sus **Extractos**. Bajá el extracto del banco en Excel o CSV y subilo:

1. **Subí el archivo.** Se ve tal como vino, con el número de cada fila y la letra de cada columna.
2. **Elegí las columnas:** la fila del primer movimiento, cuál es la fecha, la descripción, la referencia, y si los montos vienen en dos columnas (débito y crédito) o en una con signo. Si hay columna de saldo, elegila también. Con **Ver cómo queda** revisás los movimientos antes de importar.
3. **Importá.** Si el archivo no trae la columna de saldo, copiá el saldo inicial y el final del extracto.

La próxima vez que subas un extracto de esa cuenta ya están elegidas las columnas. Si un movimiento ya estaba en otro extracto (porque los períodos se pisan), no se repite. Si una fila no se puede leer, no se importa nada y te decimos cuál es.

En el extracto importado ves si cuadra (saldo inicial más movimientos igual al saldo final) y la diferencia entre el saldo del banco y el de la cuenta en el sistema. Mientras ninguna línea esté cruzada, el extracto se puede borrar e importar de nuevo.

### Cruzar el extracto con el sistema

Al importar, el sistema busca para cada línea el movimiento que calza: de la misma cuenta, con el mismo monto y hasta 3 días antes o después. Si hay más de uno, elige el de la misma referencia; si igual no sabe cuál es, no propone nada.

Los pagos por QR el banco los acredita juntos, en una línea por día. Si una acreditación no calza con un solo abono, el sistema prueba con los abonos por QR de un mismo día (el de la línea o hasta 3 días antes): si suman justo el monto, los propone juntos. Si calzan dos días, no propone y elegís vos.

**Gastos bancarios:** al importar, los débitos que el banco cobra (comisiones, ITF, mantenimiento de la cuenta) se cargan solos como egreso en la cuenta **Gastos bancarios**, con la fecha, el monto y la referencia de la línea. Si el gasto ya estaba cargado, se propone ese y no se repite. Si la rendición de ese mes está cerrada, la línea queda por revisar. Abajo de la lista de extractos elegís las palabras que los reconocen y la cuenta de egreso; sin palabras, no se carga nada solo.

- **Propuesta:** confirmala o descartala. Si es otro, descartala y elegilo con **Resolver**.
- **Resolver** una línea por revisar:
    - **Cruzar con movimientos:** marcá uno o varios que sumen el monto de la línea (por ejemplo, varios pagos por QR que el banco acreditó juntos).
    - **Registrar lo que falta:** una comisión del banco como egreso, un depósito sin aviso como abono de la vivienda, o un traspaso con la caja de efectivo. Se carga con la fecha, el monto y la referencia del banco.
    - **No corresponde:** con una nota, por ejemplo un error del banco que se revirtió.
- **Deshacer** vuelve la línea a por revisar. Si la habías registrado, el movimiento queda cargado.
- **Buscar coincidencias** vuelve a proponer, por ejemplo después de cargar abonos que faltaban.

Si anulás un egreso o un traspaso que estaba cruzado, o lo cambiás de caja, su línea vuelve a por revisar.

### Cerrar la conciliación

Abajo del extracto ves la **conciliación**: parte del saldo del banco y llega al del sistema.

- **En tránsito:** lo que está en el sistema y el banco todavía no muestra, por ejemplo un cheque que no se cobró. Queda para el extracto siguiente.
- **Registrado después:** el banco ya lo tiene, pero en el sistema tiene una fecha posterior.
- **No corresponde:** las líneas que marcaste, como un error del banco y su reversión.

Cuando no quedan líneas por revisar y la diferencia es cero, **Cerrar conciliación**. Cerrada, lo conciliado no se anula ni se cambia de caja; si hace falta, **Reabrir** con el motivo (empezando por el último extracto cerrado).

El reporte de la conciliación se baja en Excel o PDF desde **Exportar**: el resumen, lo que está en tránsito y cada línea del extracto con lo que la explica. Lo ven y lo bajan también el directorio y el contador.

## Tu personal

En **Administradora → Personal** cargás a la gente que trabaja para vos (limpieza, guardias, mantenimiento, jardinería):

1. **Nueva persona:** nombre, CI, teléfono, puesto y foto. La foto sirve para reconocerla en portería.
2. En su ficha, **Agregar un documento:** contrato, antecedentes o certificados, en PDF o imagen. Si tiene vencimiento, la ficha y la lista avisan desde 30 días antes.
3. **Asignar a un condominio:** con el puesto y desde cuándo. Una persona puede trabajar en varios condominios a la vez. Cuando deja uno, ponele fecha de fin: borrar es para lo cargado por error.
4. Si alguien deja de trabajar con vos, desactivalo desde **Editar ficha**: sus asignaciones abiertas terminan ese día. La ficha y sus documentos quedan.
5. En cada asignación, **Agregar turno:** los días, la entrada, la salida y cuántos minutos de tolerancia tiene para llegar. Un turno de noche puede terminar al día siguiente (22:00 a 06:00). Si trabaja distinto el sábado, cargale otro turno.
6. **Cargar una ausencia:** permiso, vacaciones o baja médica, con sus fechas. Vale en todos los condominios donde trabaja.
7. **Generar credencial:** en la ficha, sección Asistencia. Imprimila con **Ver e imprimir**; portería la escanea para marcar la entrada y la salida. Si se pierde, **Renovar**: la anterior deja de servir.
8. Si la persona tiene cuenta en el sistema, anotá su correo en **Cuenta para marcar su asistencia**. Así marca la suya desde **Mi asistencia**, escaneando el QR del condominio.

La administración de cada condominio ve en **Administración → Personal** quién trabaja en el suyo y los **turnos de la semana**, con quién falta. Ahí también carga las ausencias de su gente y elige quién la cubre en ese condominio. En **Asistencia** ve, día por día, quién llegó a tiempo, tarde o no vino, y a qué hora salió. Si una marca está mal, la anula con el motivo y agrega la correcta a mano. En **QR del condominio** imprime el código que se pega en portería para que el personal con cuenta marque el suyo. En **Asistencia del personal** ve el período: cobertura, tardanzas, ausencias y horas, por persona, por puesto y por día. Con **Exportar** lo baja en Excel o PDF. El directorio ve ese mismo reporte sin nombres, también al exportarlo. Los datos personales no los ven ni el directorio ni los residentes.

En **Administradora → Asistencia** ves todos tus condominios juntos: cómo viene hoy cada uno, con los turnos que quedaron sin cubrir, y el período por condominio y por persona. Con **Exportar** bajás el período en Excel o PDF: el total de cada condominio y las horas de cada persona en cada uno, para repartir el costo del personal entre los condominios.

Te avisamos por correo y en el teléfono (se apaga en Ajustes → Notificaciones → Personal):

- Cada mañana, de los documentos del personal que vencen en 30 días o ya vencieron. Una vez por vencimiento.
- De los turnos sin cubrir: cuando alguien no marcó la entrada pasada la tolerancia, y una hora antes del turno de quien falta sin reemplazo. También le llega a la administración del condominio.

El sueldo de cada persona se carga como **gasto fijo** del condominio (Cobranza → Egresos → Gastos fijos), con un monto por mes: elegí la persona en **Sueldo de**. Cada mes, al cargar los gastos fijos, el egreso queda a su nombre. El sistema no calcula sueldos por horas.

## Servicios: luz, agua y gas

En el plan **Profesional** podés cobrarle a cada vivienda lo que consumió de luz, agua, gas u otro servicio (internet, cable).

1. En **Cobranza → Cuentas**, creá o editá una cuenta de ingreso y elegí el **Servicio** (luz, agua, gas u otro). El nombre lo ponés vos.
2. En **Cobranza → Servicios → Medidores**, elegí la cuenta y cargá, por vivienda, la empresa y el número de suministro o de medidor. Primero aparecen las empresas de la ciudad del condominio y las nacionales (en Santa Cruz, CRE, SAGUAPAC e YPFB); las de otras ciudades quedan abajo, en **Otras ciudades**. Si el condominio no tiene ciudad, la pantalla te pide elegirla. Si tu empresa no está en la lista, pedila por **Soporte** con una foto de una factura: la plataforma la suma sin que tengas que esperar una actualización. Si vaciás una fila, esa vivienda deja de tener medidor.
3. Cada mes, en **Cobranza → Servicios**, elegí la cuenta y el mes. La lectura anterior aparece sola (la actual del mes pasado). Cargá la lectura actual y el precio por unidad, o directamente el monto del aviso, y tocá **Cargar** con el mes. Las viviendas que dejás vacías no se cobran.

Lo que ya se cargó ese mes queda marcado **ya cargado** y no se puede repetir; para corregirlo, anulá el cargo. Los residentes ven su consumo en **Mis pagos** y en la app. Lo que le pagás a la empresa de servicios se carga como egreso, como cualquier otro gasto.

### Facturas leídas solas

En vez de tipear cada lectura, podés subir la factura o el aviso de la empresa: en **Cobranza → Servicios → Facturas**, elegí hasta 10 archivos (PDF o fotos, de hasta 5 MB) y tocá **Subir**. El sistema reconoce la empresa y lee el suministro, el mes, las lecturas y el monto; con el número de suministro encuentra la vivienda, si cargaste sus medidores.

Cada factura queda **Por verificar**: abrila, comparala con el documento que se ve al lado y corregí lo que haga falta. Recién al tocar **Confirmar y cobrar** se crean la lectura y el cargo del mes de esa vivienda. Si una factura no se pudo leer, queda en **Cargar a mano** con el documento a la vista para que completes los datos. Si no corresponde, **Descartala**: no se cobra nada.

## Tu plan

En **Plan y pagos** ves tu plan, lo que debés y tus pagos. Hay tres planes según la cantidad de viviendas: **Básico** (hasta 50), **Premium** (hasta 150) y **Profesional** (más de 150, que suma el cobro de servicios: **Servicios** y **Cargar consumos** solo aparecen en este plan; lo que ya cargaste en otro plan se conserva). Si pasás el tope de tu plan, te avisamos, pero el sistema sigue funcionando; el cambio de plan lo hacés vos o la plataforma.

Cada mes la plataforma te cobra tres cosas, con el detalle por condominio:

- la **suscripción** de tu plan;
- tus **viviendas** por el precio por vivienda del plan;
- un **cobro por uso**: un porcentaje, de 1 % a 3 %, de **lo que recaudó** cada condominio el mes anterior. Cuenta lo que pagaron los residentes (expensas, multas, reservas y servicios), menos las garantías y los reintegros. Las cuotas extraordinarias no cuentan: el mes en que se paga una obra, como la pintura, el cobro no sube. Por ejemplo, con el 3 %, un condominio que recaudó 28.000 Bs suma 840 Bs. Si un mes no se cobra nada, ese mes no paga uso. Se le cobra a la administradora, no a los residentes: incluilo en el precio de tu servicio.

Para cambiar de plan, elegí el nuevo en **Cambiar de plan**. Rige desde el 1.º del mes siguiente, porque este mes ya está cobrado. Hasta entonces podés cancelar el cambio. No se puede bajar a un plan con menos viviendas de las que ya cargaste.

## Soporte

Si no sabés cómo hacer algo, si algo falla o si querés pedir un cambio, escribinos desde **Administradora → Soporte → Nuevo pedido**. Elegí de qué se trata y la prioridad, y contanos qué estabas haciendo y qué pasó. Podés sumar hasta 3 capturas o PDF.

Anotamos solos la última página que abriste y tu navegador, para ver lo mismo que vos. Si la página no es la correcta, cambiala.

Te respondemos en el mismo pedido y te llega un correo. Cuando lo resolvemos también te avisamos. Si te vuelve a pasar, respondé en ese pedido y lo volvemos a abrir. Los pedidos de tu administradora los ven quienes responden por ella y los administradores de sus condominios. Los residentes no nos escriben: te consultan a vos.
