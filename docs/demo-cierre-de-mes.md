# Demo: cerrar un mes de cobranza

Esta guía sirve para mostrar el cierre de la fase 1A. Una administradora cierra un mes completo y el propietario ve su estado de cuenta. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/MonthCloseTest.php` hace el mismo recorrido de punta a punta.

## Antes de empezar

- **Datos:** la demo tiene una administradora, Gestora Andina, con dos condominios: Torres del Sur (la unidad se llama «departamento») y Jardines del Valle. Trae cargos de octubre a diciembre de 2026, abonos variados, el agua de diciembre por lecturas y una corrida de mora del 18 de diciembre.
- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                  | Para qué                                     |
| ----------------------- | -------------------------------------------- |
| `contador@demo.test`    | Carmen: cobranza, cierre y exportaciones     |
| `admin@demo.test`       | Administración, comunicados y documentos     |
| `directorio@demo.test`  | Directorio: aprueba la rendición de cuentas  |
| `propietario@demo.test` | Patricia: A-101 de Torres del Sur, sus pagos |
| `superadmin@demo.test`  | Plataforma: lo que cada administradora debe  |

- **Volver a cargar:** la demo es idempotente. `php artisan db:seed` completa lo que falta sin duplicar. Para empezar de cero en staging está `deploy/staging/actualizar.sh --demo`, que **borra todos los datos**.

## 1. Preparar el mes (contador)

1. **Cobranza → Cuentas:** EXPEN, EXTRA, AGUA y MORA. En EXPEN, el botón de mora muestra la regla: Bs. 20 fijos después de 5 días de gracia, a la cuenta MORA.
2. **Cobranza → Tarifas:** EXPEN reparte por alícuota y EXTRA cobra un monto fijo. AGUA no tiene tarifa: se carga por consumo.

## 2. Cargar el mes

1. **Cargos → Generar:** elegí el mes. Genera EXPEN y EXTRA para cada departamento. Si el mes ya está generado, avisa y no duplica.
2. **Cargos → Consumos:** bajá la plantilla y completá las lecturas (anterior y actual) o el monto. Después subila. Las filas con error se descargan en un reporte aparte. Cargar consumos es del plan Profesional (y de la Demo): Gestora Andina está en Premium, así que para probarlo el superadmin la pasa a Profesional desde la plataforma.
3. Cada propietario recibe el aviso de cargos nuevos, por correo y en la app si lo tiene activado.

## 3. Cobrar

1. **Abonos → Registrar:** un pago en efectivo o por transferencia. Cubre los cargos más viejos primero; lo que sobra queda a favor. Cada abono tiene su recibo numerado.
2. **Abonos → Solicitudes:** Patricia avisó un pago desde «Mis pagos» con su comprobante. Aprobalo para que se registre como abono, o rechazalo con un motivo. Ella recibe el aviso.
3. **Abonos → Estado de deudas:** quién debe, cuánto está vencido y cuántos meses lleva en mora.

## 4. Aplicar la mora

El proceso corre todos los días con el programador (`cobranza:aplicar-mora`). Multa una vez cada expensa vencida e impaga después de la gracia y le manda el recordatorio al responsable de pago. Para mostrarlo a mano:

```sh
php artisan cobranza:aplicar-mora
```

Si se corre dos veces el mismo día, no repite multas.

## 5. Cerrar el mes

1. **Cargos → Resumen:** lo cargado, lo cobrado y el saldo de cada cuenta en el mes.
2. **Cobranza → Indicadores:** cobranza del período y deuda total.
    - **Cobranza del mes:** emitido, cobrado y % de cada cuenta; abajo, lo que entró en el mes por medio de pago, menos los reintegros. Las garantías van aparte y no suman.
    - **Antigüedad por vivienda:** la deuda de cada vivienda por tramo (por vencer, 1–30, 31–60, 61–90 y más de 90 días), lo más viejo primero.
3. **Egresos:** los gastos del mes (luz, limpieza, portería y un arreglo); uno de diciembre está anulado por cargado dos veces. Para probar, registrá uno con su factura y anulalo con un motivo: queda a la vista y deja de sumar. El panel muestra los **gastos del mes**.
4. **Egresos → Gastos fijos:** luz, limpieza y portería se repiten cada mes. En «Cargar» se elige el mes, se revisan el monto y la fecha de cada uno y se confirman: quedan como egresos. Un mes ya cargado no se vuelve a cargar. Si en el mes en curso faltan, el panel avisa **gastos fijos sin cargar**.
5. **Proveedores:** los tres de la demo, con cuántos egresos tiene cada uno. Uno con egresos no se borra: se desactiva.
6. **Indicadores → Ingresos y egresos:** el año mes a mes, por cuenta, contra el año anterior. Cuenta lo que entró y salió de caja: un abono de diciembre que paga octubre cuenta en diciembre. Las garantías van aparte, porque no son ingreso.
7. **Egresos → Gastos por proveedor:** el mes por proveedor y por cuenta; cada fila abre sus egresos. Al pie está el **libro de compras** con las columnas del Registro de Compras del SIAT, en Excel, para el contador.
8. **Indicadores → Libro por cuenta:** cada cobro y cada egreso de una cuenta, con su recibo o número de egreso.
9. **Exportaciones:** el estado de deudas (y los demás reportes) en Excel. El archivo se arma en segundo plano y llega un aviso cuando está listo.
10. **Rendiciones:** la rendición de cuentas del mes, una por mes y en orden. La demo no trae ninguna: elegí el mes pasado para empezar.
    - La primera lleva el **saldo inicial** (caja y bancos, sin garantías); las siguientes toman el saldo final de la anterior. Las **notas** son para el directorio: no van en la versión para residentes.
    - **Cerrar y enviar al directorio** deja los números fijos y el mes ya no admite egresos nuevos ni anulaciones. Un cobro que se registre después con fecha de ese mes pasa a la rendición siguiente, como «registrado después del cierre anterior».
    - Entrá como `directorio@demo.test`: el panel avisa **rendiciones para aprobar**. **Observar** la devuelve a la administración con el motivo; **Aprobar y publicar** la sube a Documentos (solo con totales: sin el detalle de egresos, las notas ni cuántas viviendas están en mora) y manda un comunicado a todos.
    - El mes siguiente se cierra recién cuando el anterior está aprobado. El PDF completo se baja desde la rendición.

## 6. Lo que ve el propietario

Entrá como `propietario@demo.test`:

- **Mis pagos:** sus cargos abiertos, el saldo a favor y el botón para avisar un pago.
- **Estado de cuenta:** saldo inicial, cargos, abonos y saldo final del período, con el PDF para descargar. Solo ve sus propias unidades.
- **Comunicados y Documentos:** lo publicado para propietarios (el reglamento y el acta; el balance queda para el directorio y el contador). Cuando el directorio aprueba una rendición, aparece en Documentos con su comunicado.

## 7. La plataforma (superadmin)

**Facturación:** lo que Gestora Andina le debe a la plataforma por su plan. La demo tiene cobros de octubre a diciembre y un solo pago, así que noviembre aparece vencido desde el 10 de diciembre.

## Con datos reales del piloto

La demo no trae datos de un condominio real. Para el piloto, se cargan con las plantillas que ya existen, en este orden:

1. **Departamentos y residentes:** desde la lista de departamentos, en «Importar».
2. **Cuentas:** en Cobranza → Cuentas → Importar.
3. **Tarifas:** en Cobranza → Tarifas, una por cuenta.
4. **Consumos de cada mes:** en Cargos → Consumos, con el plan Profesional.
5. **Egresos de meses anteriores:** en Egresos → Importar. La cuenta va por código y el proveedor por nombre: los proveedores se cargan antes.
6. **Gastos fijos:** en Egresos → Gastos fijos, uno por gasto que se repite (sueldos, limpieza, servicios).

Las importaciones aceptan Excel o CSV. Las filas con error no se cargan y quedan en un reporte para corregirlas.
