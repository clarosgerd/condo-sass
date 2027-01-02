# Demo: planes y cobro de servicios

Esta guía sirve para mostrarle el sistema a una administradora que lo está evaluando. Primero el plan Demo, después el cobro de luz, agua y gas del plan Profesional, y al final cómo le cobra la plataforma a cada administradora.

## Antes de empezar

- **La Demo:** se crea con `php artisan plataforma:reiniciar-demo --force` y vuelve a sus datos de ejemplo todos los días a las 03:00. Las fechas son relativas al mes actual: los cargos, abonos y lecturas siempre son de este mes y de los dos anteriores.
- **Cuentas:** usan la contraseña de `DEMO_PASSWORD`. En la PC, sin esa variable, es `password`.

| Cuenta                    | Para qué                                |
| ------------------------- | --------------------------------------- |
| `admin@prueba.test`       | La administración: servicios y facturas |
| `propietario@prueba.test` | Una residente que ve su consumo         |
| `superadmin@demo.test`    | La plataforma (solo en la PC y staging) |

- **Facturas con IA:** para subir una factura nueva y que se lea sola, tiene que estar `ANTHROPIC_API_KEY` en el `.env` y corriendo la cola (`php artisan queue:work`). Sin la clave, igual se muestra la factura de ejemplo, que ya viene leída.

## 1. El plan Demo

1. Entrá con `admin@prueba.test`. Arriba se ve el aviso de que es una demo y se reinicia cada noche.
2. **Administradora → Plan y pagos** dice «Plan Demo: sin cobro» y no ofrece pagar. Tiene todas las funciones, así que se puede mostrar lo del plan Profesional.

## 2. Medidores (administración)

1. **Cobranza → Servicios → Medidores.** Elegí la cuenta **LUZ · Luz**.
2. Torres del Sur está en La Paz: cada vivienda tiene su medidor de DELAPAZ con el número de suministro, y en **AGUA** son de EPSAS. En la lista, DELAPAZ va primero y ELFEC y CRE quedan en **Otras ciudades**. Jardines del Valle está en Cochabamba: sus medidores son de ELFEC y SEMAPA.
3. Se cambia la empresa o el número y se toca **Guardar**. Si vaciás una fila, esa vivienda deja de tener medidor.

## 3. Una factura leída sola (administración)

1. **Cobranza → Servicios → Facturas.** En Torres del Sur, la demo trae una factura de DELAPAZ **Por verificar** (en Jardines del Valle, una de ELFEC).
2. Abrila. A la izquierda está el documento y a la derecha los datos ya leídos: vivienda, mes, lecturas y monto (Bs 170,40).
3. Mostrá que nada se cobró todavía. Tocá **Confirmar y cobrar**: se crean la lectura y el cargo de esa vivienda.
4. Con la clave de la IA, subí la foto de un aviso real. En unos segundos queda **Por verificar** con los datos. Si no se pudo leer, queda en **Cargar a mano**.

## 4. Las lecturas del mes (administración)

1. **Cobranza → Servicios**, cuenta **LUZ**, mes actual. La lectura anterior de cada vivienda ya está: es la del mes pasado.
2. La vivienda de la factura aparece **ya cargado**: no se puede cobrar dos veces.
3. Cargá la lectura actual de dos o tres viviendas y el precio por kWh (por ejemplo `1,20`). También se puede poner el monto del aviso. Tocá **Cargar**.
4. El resultado dice cuántos cargos se generaron. Las viviendas que quedaron vacías no se cobran.

## 5. El consumo (residente)

1. Entrá con `propietario@prueba.test`: **Cobranza → Mis pagos**.
2. En **Mis consumos** se ve «De … a …: consumiste … kWh» con el monto, mes por mes. La API de la app trae la lectura junto a cada cargo.

## 6. Cómo cobra la plataforma (superadmin)

Esto se muestra en la PC o en staging, con Gestora Andina (plan Premium):

1. Con `superadmin@demo.test`: **Plataforma → Planes**. Cada plan tiene su suscripción, el precio por vivienda y el porcentaje de lo recaudado, de 1 % a 3 %.
2. **Plataforma → Facturación → Gestora Andina.** Cada cobro mensual tiene tres líneas por condominio: la suscripción, las viviendas por el precio y el porcentaje de lo que pagaron los residentes el mes anterior.
3. Si una administradora pasa el tope de viviendas de su plan, se le avisa, pero el sistema sigue funcionando. El cambio de plan rige desde el mes siguiente.

## 7. Sumar una empresa de servicios (superadmin)

El catálogo de empresas de luz, agua y gas es de la plataforma y vale para todos los condominios. Se suma una empresa sin deploy:

1. Con `superadmin@demo.test`: **Plataforma → Empresas de servicios**. Se filtra por ciudad y por servicio.
2. **Nueva empresa.** Con una factura real a mano, copiá:
    - el nombre corto y la razón social;
    - el NIT, si lo trae;
    - la ciudad (o Nacional) y el servicio;
    - cómo llama la factura al número de suministro (NUS, Código fijo, Nro. de cuenta…).

    La unidad sale del servicio: kWh para la luz, m³ para el agua y el gas.

3. **Palabras clave**: una por línea. Ayudan a reconocer la factura cuando no trae el NIT. El nombre va siempre; vacías, se usan el nombre y la razón social.
4. Para verla, poné un condominio en esa ciudad (**Ajustes del condominio**) y abrí **Medidores**: la empresa nueva aparece primero. La lectura con IA ya la conoce.
5. Una empresa que usan medidores o facturas no se borra. Se desactiva: deja de ofrecerse, pero los medidores que ya la tienen la conservan, marcada «(desactivada)».
