# Demo: portería sin cuaderno

Esta guía sirve para mostrar el cierre de la fase 2A-1. Un guardia registra ingresos y salidas desde el teléfono, y la administración busca y exporta la bitácora. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/GateWeekTest.php` hace el mismo recorrido de punta a punta.

## Antes de empezar

- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                 | Para qué                                    |
| ---------------------- | ------------------------------------------- |
| `guardia@demo.test`    | Gabriel: registra desde portería            |
| `admin@demo.test`      | Ana: restringidos, puntos y bitácora        |
| `directorio@demo.test` | Directorio: mira la bitácora, pero no edita |

- **Teléfono:** la parte del guardia se muestra mejor en un Android. También sirve el navegador en tamaño de teléfono.
- **Datos:** cada condominio trae dos puntos de acceso (General y Vehicular), seis visitas y una persona restringida (Ricardo Saucedo, CI 4455667). Las visitas son de los tres días anteriores a la primera carga. Si la demo es vieja, ampliá las fechas en la bitácora.

## 1. Un ingreso (guardia)

1. **Portería → Registrar ingreso.** Escribí `690`: aparece Jardinería El Bosque, que ya vino antes. Al tocarla se completan el nombre, la placa, el tipo y el departamento.
2. Tocá **Registrar ingreso**. La hora la pone el servidor, y el contador **Adentro** sube.

## 2. Una persona restringida (guardia)

1. Escribí el CI `4455667`. La alerta roja muestra el motivo, y el botón pasa a **Registrar igual**.
2. Registralo. El sistema no bloquea: decide el guardia, y la visita queda marcada como **Restringido**.

## 3. Las salidas (guardia)

1. **Adentro ahora:** tocá **Salió** en una visita.
2. Marcá las demás y tocá **Registrar salidas**. Pide confirmación antes de guardar.
3. En **Salieron hoy**, tocá el lápiz de una visita y anotá una observación.

## 4. La bitácora (administración)

1. **Portería → Bitácora:** abre con los últimos 3 días. Filtrá por fechas, departamento, tipo, placa, punto o estado, o buscá por CI o nombre.
2. Corregí una observación con el lápiz. En **Administración → Auditoría** quedan el antes, el después y quién hizo el cambio.
3. **Exportar:** Excel o PDF, con los mismos filtros que la pantalla.

## 5. Lo que se configura (administración)

- **Portería → Restringidos:** se restringe un CI para todo el condominio o para un solo departamento. La lista muestra cuántas veces se presentó. Una restricción se levanta, no se borra.
- **Portería → Puntos de acceso:** agregar o desactivar puntos.

## 6. Una alarma (residente y guardia)

1. Entrá como `propietario@demo.test` (mejor en el teléfono) y abrí **Portería → Alarma**. Tocá **Emergencia médica**, escribí una nota y confirmá con **Activar alarma**.
2. En otra ventana, entrá como `guardia@demo.test`: arriba aparece el aviso rojo y la pestaña muestra 🚨. Tocá el aviso y después **La tomo**.
3. En la pantalla del propietario, a los pocos segundos, dice quién la tomó.
4. El guardia toca **Cerrar** y anota qué pasó. El aviso desaparece; en el historial queda la alarma, junto a la de ejemplo de hace tres días.

## 7. Perdidos y encontrados (residente y guardia)

1. Como `propietario@demo.test`, abrí **Portería → Perdidos y encontrados**: está Luna, la perra perdida (marcada **Tuyo**), las llaves que encontró portería y un paraguas ya resuelto.
2. Tocá **Publicar**: «Se encontró», «Objeto», «Billetera marrón», con una foto y **Mostrar mi vivienda**.
3. Como `inquilino@demo.test` se ve el aviso sin el nombre de quien lo publicó.
4. Como `guardia@demo.test`, en **Se encontró** se ve quién publicó cada uno. Tocá **Resuelto** en la billetera y anotá quién la retiró.

## 8. Mascotas y vehículos (residente y guardia)

1. Como `propietario@demo.test`, abrí **Portería → Mascotas y vehículos**: están el auto `2345ABC` y Luna. Agregá un vehículo y una foto de Luna.
2. En Luna tocá **Se perdió**: se abre el aviso de perdidos ya completo, con la foto. Publicalo.
3. Como `guardia@demo.test`, buscá `2345` en **Mascotas y vehículos**: aparece con su vivienda.
4. En **Registrar ingreso**, abrí **Más datos** y escribí la placa `2345ABC`: avisa que es un vehículo de esa vivienda.

## Para el piloto

La fase termina cuando portería trabaja **dos semanas sin el cuaderno de papel**. Antes de empezar:

1. Cargar los departamentos y residentes del condominio.
2. Crear los puntos de acceso y la lista de restringidos.
3. Crear una cuenta para cada guardia, con el rol de guardia.
4. Publicar el sistema con HTTPS. Sin HTTPS, Android no ofrece instalar la app. Staging ya lo tiene, con una CA propia: en cada celular de prueba hay que instalar su certificado raíz (ver `deploy/staging/README.md`).
5. Probar la conexión en portería. El sistema necesita internet para registrar.
6. Repasar [la guía para portería](guia-porteria.md) con cada guardia.

Durante el piloto conviene anotar cuántas visitas hay por día y cuántas veces se cortó internet. Con eso se decide si el modo sin conexión (fase 2B) se adelanta.

Las invitaciones con QR, las visitas frecuentes y los avisos se muestran en [otra guía](demo-invitaciones.md). Portería sin internet, en [su propia guía](demo-sin-conexion.md).
