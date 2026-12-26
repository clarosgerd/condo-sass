# Demo: de un reclamo a la respuesta

Esta guía sirve para mostrar el módulo de tareas y solicitudes. Una residente avisa de algo roto con una foto, la administración lo convierte en tarea, mantenimiento lo resuelve desde su teléfono y la residente ve en qué quedó. Se hace sobre la demo (`php artisan db:seed`). La prueba `tests/Feature/TaskJourneyTest.php` hace el mismo recorrido.

## Antes de empezar

- **Cuentas:** todas usan la contraseña `password`.

| Cuenta                    | Para qué                                     |
| ------------------------- | -------------------------------------------- |
| `propietario@demo.test`   | Patricia: vive en A-101 y envía la solicitud |
| `admin@demo.test`         | Ana: la responde y finaliza la tarea         |
| `mantenimiento@demo.test` | Mario: la resuelve                           |

- **Sesiones:** abrí cada cuenta en una ventana distinta, o usá dos teléfonos y una computadora.
- **Condominio:** Torres del Sur.
- **Correos:** en staging se leen en `http://192.168.0.12:8025`; en la PC, en `http://localhost:8025`.
- **Cola:** los avisos salen por la cola. En la PC tiene que estar corriendo `php artisan queue:work`.

## 1. La solicitud (residente)

1. **Mantenimiento → Solicitudes → Nueva solicitud.** Elegí **Ascensores**: aparece que ya se está atendiendo, y así no se repite el reclamo.
2. Cambiá a **Ruidos**: la pantalla recuerda avisar a portería si está pasando ahora.
3. Elegí **Iluminación**, escribí «No prende la luz del tercer piso», sumá una foto y tocá **Enviar**.

## 2. La respuesta (administración)

1. **Mantenimiento → Tareas → Solicitudes.** La pestaña muestra cuántas esperan respuesta.
2. Abrí la de Patricia. Solo la administración ve quién la envió y de qué departamento.
3. Tocá **Crear tarea**. El formulario ya tiene lo que escribió Patricia. Asignala a Mario, poné una fecha y guardá.
4. Volvé a **Solicitudes** y abrí **Perros sueltos en el jardín**. Archivala con un motivo: Patricia lo lee.

Si varios avisan de lo mismo, cada solicitud se une a la misma tarea y todos reciben la respuesta.

## 3. El trabajo (mantenimiento, en el teléfono)

1. El **Tablero** muestra solo sus tareas: las vencidas en rojo y las próximas en amarillo.
2. Abrí la tarea nueva. Están el aviso y la foto, sin el nombre de quien la envió.
3. Subí una foto del arreglo, dejá un comentario y pasala a **En revisión**.

## 4. El cierre

1. A Ana le llega que una tarea espera su revisión. Desde el tablero, toca **Finalizar**.
2. A Patricia le llega «se resolvió tu solicitud», y en **Solicitudes** dice **Resuelta**.
3. En la tarea, **Historial** muestra quién hizo cada cambio y cuándo.

## 5. Lo que se repite (administración)

1. **Mantenimiento → Tareas → Recurrentes.** La demo trae cuatro: barrer el ingreso de lunes a viernes, revisar las bombas cada 2 semanas, limpiar los tanques cada 6 meses y fumigar cada 3 meses. Cada una muestra su próxima fecha.
2. Las que ya tocaban se crearon solas: en el **Tablero** está la del día, con su responsable.
3. Tocá **Nueva recurrente** y cargá «Revisar extintores», mensual, el día 31, con 5 días de anticipación. La próxima fecha cae el último día del mes.
4. **Pausar** una: deja de crear tareas hasta que la reactives.

## 6. Compartir una tarea privada (administración)

1. Abrí una tarea privada y tocá **Editar**. En **Quién más la ve**, sumá a otra persona de mantenimiento y a dos viviendas.
2. Esa persona la ve en su tablero y puede comentar, pero no tiene los botones de estado.
3. Un residente de una de esas viviendas la ve en **Solicitudes → Lo que se está atendiendo**; uno de otra vivienda, no.

## 7. Avisar por WhatsApp (administración)

1. Abrí «El ascensor no funciona», que está visible para los residentes, y tocá **Compartir por WhatsApp**. Como está en proceso, propone «Avance».
2. Completá la hora y mirá la vista previa: al final va el enlace a la lista. **Abrir WhatsApp** queda apagado mientras falte un dato.
3. Entrá como `propietario@demo.test` con ese enlace: en **Lo que se está atendiendo** la tarea aparece resaltada.

## Para el piloto

1. **Revisar las categorías y ubicaciones** en **Mantenimiento → Categorías y ubicaciones**, con las del condominio.
2. **Cargar a quien hace los arreglos** con el rol Mantenimiento, para poder asignarle tareas.
3. **Cuidar los títulos de las tareas visibles:** los leen todos los residentes. Sin nombres ni números de departamento.
4. Compartir [la guía para residentes](guia-residentes.md) en el grupo de WhatsApp.
