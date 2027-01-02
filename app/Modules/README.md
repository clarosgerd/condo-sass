# Módulos

Monolito modular (ver `02-arquitectura.md` de la documentación). Cada carpeta es un módulo con
límites claros: `Tenancy`, `Billing` (cobranza, desde la fase 1A), `Community` (comunicados y
documentos), `Exports` (exportaciones a Excel y PDF), `Access` (portería, desde la fase 2A-1) y
`Tasks` (tareas y solicitudes) y `Payments` (cobro por QR); más adelante, `Facilities`. Lo común a todos va en `app/Shared/`.

## Estructura de un módulo

```
app/Modules/<Modulo>/
  <Modulo>ServiceProvider.php   migraciones, policies y rutas del módulo
  Actions/        un caso de uso por clase: final, con handle(); sin HTTP
  Models/         modelos Eloquent (los de negocio usan BelongsToCondominium)
  Enums/          estados y tipos
  Policies/       una por modelo, terminan en Policy
  Http/           controllers delgados, Form Requests, Resources
  Database/
    Migrations/   las carga el provider del módulo
    Factories/    el modelo las declara en newFactory()
  Events/ Listeners/ Jobs/   cuando hagan falta
```

Modelo de referencia: `Tenancy` (administradoras).

## Reglas

- **Actions:** las comparten la web (Inertia) y la API móvil. Reciben datos ya validados y no
  dependen de `Illuminate\Http`. La autorización la hace quien llama, con la Policy.
- **Controllers:** validan con un Form Request, autorizan con la Policy y llaman a la Action. Sin
  lógica de negocio.
- **Rutas:** en `Http/routes.php` del módulo (las carga su provider con el grupo `web`). Toda ruta
  lleva `->can(...)`: lo exige `tests/Feature/Architecture/RoutesAuthorizationTest.php`. Las de un
  condominio van con el middleware `condominium`, que se resuelve antes que los modelos de la ruta.
- **Roles y permisos:** catálogo en `Tenancy/Authorization` (`Permission` y `CondominiumRole`, según
  la matriz de `01-producto-y-alcance.md`). Un permiso nuevo se suma al enum y a los roles, y una
  migración llama a `SyncRolesAndPermissions`. Los roles se asignan por condominio con `AddMember`;
  el "team" de spatie es siempre el condominio activo de `TenantContext`.
- **Después del commit:** un aviso u otro trabajo que lea el condominio activo se deja con
  `TenantContext::afterCommit`, no con `DB::afterCommit` solo. El commit que cuenta es el de la
  transacción de más afuera, y puede cerrarse fuera del condominio (el reinicio de la Demo siembra todo
  en una). Borrar un archivo no lo necesita.
- **Policies de recursos de un condominio:** extienden `TenantPolicy` y resuelven cada habilidad con
  `$this->allows($user, Permission::X, $model)`: niega sin condominio activo y si el modelo es de
  otro condominio.
- **Entre módulos:** un módulo no consulta las tablas de otro; usa sus Actions o escucha sus
  eventos. Eventos de Tenancy: `CondominiumCreated` (dentro de la transacción del alta; Billing
  crea ahí las cuentas de sistema) y `UnitDeleting` (antes de borrar una vivienda; un listener lo
  impide con una `ValidationException`, como hace Billing si hay movimientos en el libro). Los
  listeners se registran con `Event::listen` en el provider.
- **Libro:** `ledger_entries` es de solo inserción (un trigger rechaza `UPDATE`, `DELETE` y
  `TRUNCATE`). Los asientos se crean con `Billing\Actions\PostLedgerEntry` y se anulan con
  `ReverseLedgerEntry` (contra-asiento); nunca se tocan a mano.
- **Abonos y saldo a favor:** lo cobrado de un cargo (`charges.paid_amount`) solo lo mueve
  `Billing\Actions\ApplyUnitCredit`, que asigna los abonos a los cargos abiertos más antiguos. Se
  llama al registrar un abono y al crear cargos (generación, individual, consumos, cuotas
  extraordinarias), así un saldo a favor cubre los cargos que llegan después. Un código nuevo que
  cree cargos tiene que llamarlo.
- **Cuotas extraordinarias (PL1):** `IssueExtraordinaryCharges` crea un lote con `concept`,
  `due_date`, `method` y `amount`, y cargos con `extraordinary = true`. El índice único de los
  periódicos (`charges_periodic_unique`, vivienda + cuenta + mes) las deja afuera; tienen el suyo,
  `charges_extraordinary_unique`, que suma el concepto sin distinguir mayúsculas. Lo que busque "el
  cargo del mes" de una cuenta tiene que filtrar `extraordinary = false`.
- **Comprobantes:** se guardan con `Billing\Support\ReceiptFiles` en el disco `local` (privado) y
  se bajan por una ruta con permiso, nunca por URL pública. Al aprobar una solicitud de pago (G3)
  el abono recibe su propia copia.
- **QR propio (bloque U):** la imagen que el condominio generó en su banco va en `bank_accounts.qr_path`,
  en el disco privado. `Billing\Support\CollectionQr` decide si los residentes la ven: vencida, no. El
  residente paga, sube el comprobante y la administración aprueba (G3); nada se acredita solo.
  `cobranza:avisar-qr` avisa 7 días antes de que venza.
- **Residentes:** para saber qué unidades tiene hoy un usuario en el condominio activo, otros
  módulos usan `Tenancy\Actions\ListResidentUnits` (residencia vigente y unidad que recibe cargos).
  Para escribirle a quien paga una unidad, `Tenancy\Actions\ListBillingContacts` (unidad → usuario).
- **Mora (H2):** las multas son cargos aparte en otra cuenta de ingreso, creados por
  `Billing\Actions\ApplyLateFees` (comando `cobranza:aplicar-mora`, cada día a las 06:00 de La Paz).
  `late_fees` guarda una fila por cargo multado (único): correrlo de nuevo no duplica nada.
- **Audiencias (I2):** para saber a quién le llega algo, `Tenancy\Actions\ListAudience` (todos los
  roles menos mantenimiento, un rol, o los residentes vigentes de un bloque), `DescribeAudienceMember`
  (roles y bloques de un usuario) y `ListBlocks`. Siempre con membresía activa en el condominio.
- **Comunicados (I2):** `Community\Actions\PublishAnnouncement` fija `published_at` y manda el
  correo a la audiencia (en cola); un publicado solo cambia título y texto. Lo ve quien está hoy en
  la audiencia (`Community\Support\Audience`); `community.manage` (administración) ve todos y
  quién los leyó. Abrirlo lo marca leído (`announcement_reads`, una fila por persona).
- **Tareas (R1, R2):** módulo `Tasks`. `Actions\SaveTask` da el número con `Sequences::next('tasks')`.
  `tasks.view` ve todas, `tasks.manage` las administra y `tasks.work` (mantenimiento) trabaja en las que
  tiene asignadas: las pasa a «En proceso» o «En revisión»; finalizar es de la administración. Las
  categorías y ubicaciones se desactivan, no se borran (arranque en `Support\DefaultCatalogs`).
  Archivar (S3) es aparte del estado: una archivada no se edita, y solo una archivada se borra.
  El historial de la tarea (S2) sale de la auditoría (`Support\TaskHistory`), no tiene tabla propia.
  Las solicitudes (T1, `ResidentRequest`) no se auditan a propósito: quién las envió lo ve solo la
  administración. Tampoco se muestra al directorio ni a quien tiene la tarea, ni lo dicen los avisos (`Support\TaskNotices`).
- **Tareas recurrentes (RC1, RC2, TAR-12):** `RecurringTask`, con número R (`Sequences::next('recurring_tasks')`).
  La próxima fecha no se guarda: sale de la regla con `Support\Recurrence`, que trabaja con días de
  calendario. `tareas:generar-recurrentes` (06:00 La Paz) llama a `Actions\GenerateRecurringTasks`:
  crea las tareas con la anticipación de cada regla y anota cada ocurrencia en `recurring_task_runs`,
  única por regla y fecha, para no repetirla aunque la tarea se borre. De lo que no corrió, solo la
  última; nada de antes de `active_since` (creación o reactivación).
- **Quién más ve una tarea privada (TV1, TAR-13):** `task_staff` y `task_units` (y sus pares
  `recurring_task_*`, que se copian a cada tarea generada), vía `Support\TaskViewers`. El personal
  (`tasks.work`) entra por `Task::forWorker` y `TaskPolicy` (ver, comentar, adjuntar; no el estado);
  las viviendas, por `Support\PublicTasks` con las unidades de quien mira. Con la tarea pública no
  cuentan.
- **Compartir una tarea por WhatsApp (TW2, TAR-14):** `Support\TaskShare`, solo para una tarea pública
  sin archivar y para quien la administra. Lee los mensajes de «Arreglos» con
  `Community\Actions\ListMessageTemplates` y los datos con `DescribeMessageData`; propone el del
  estado. El enlace es `condominium.requests.index?tarea=N`, que resalta la tarea (con sesión).
- **Alarma (AL1, ACC-18):** `alarms` en Access. `Actions\RaiseAlarm` (una abierta por persona,
  idempotente por `client_uuid`), `AttendAlarm`, `CloseAlarm` y `CancelAlarm`; los avisos los arma
  `Support\AlarmNotices` con `Notifications\AlarmNotice`, que no respeta preferencias y manda el push
  urgente (`PushMessage::$urgent`). Permisos `alarms.raise` (residentes) y `alarms.respond` (guardia y
  administración; el directorio ve el historial con `access.view`). El aviso en pantalla
  (`components/access/alarm-banner.tsx`) consulta `condominium.access.alarms.open` cada 15 segundos.
- **Perdidos y encontrados (LF1, ACC-19):** `lost_found_posts` en Access. `Actions\PostLostFound`
  (foto en `Support\LostFoundPhotos`; la vivienda solo con `show_unit` y si es propia),
  `ResolveLostFound` y `RemoveLostFound` (borra la foto). `Support\LostFoundBoard` arma el tablón
  (abiertos y resueltos de los últimos 7 días) y esconde quién publicó salvo para `lost_found.manage`
  (portería y administración). Un menor avisa a todo el condominio con `AlarmNotice` vía
  `Support\LostFoundNotices`. En la app, la foto va por URL firmada.
- **Mascotas y vehículos (PV1, ACC-20):** `unit_pets` y `unit_vehicles` en Access (la placa, única
  por condominio). `Actions\SavePet`, `SaveVehicle`, `RemovePet` y `RemoveVehicle`;
  `Support\HouseholdUnits` dice en qué viviendas puede cargar cada uno y `Support\HouseholdView`
  qué ve (residente: las suyas; `household.view`/`household.manage`: todas, con buscador). Las fotos
  de Access van por `Support\PrivatePhotos`. Portería recibe las placas (`resident_plates`) para avisar
  de qué vivienda es; «Se perdió» abre perdidos y encontrados con `?mascota=` y copia la foto.
- **Proveedores recomendados (SD1, ACC-21):** sobre el directorio de EG1 (`Billing\Models\Supplier`),
  `category`, `recommended` y `public_note`. Un recomendado tiene teléfono y rubro (check en la base).
  `Billing\Support\SupplierDirectory` arma la lista para residentes (`suppliers.directory`) sin NIT,
  correo, notas internas ni egresos; el ítem de menú va en la sección Comunidad.
- **Votaciones (VT1, COM-03):** `polls`, `poll_options`, `poll_ballots` (quién votó: vivienda o
  persona, única por votación) y `poll_votes` (qué se votó y cuánto pesa, sin votante ni hora: el
  voto es secreto). Modo por vivienda, por alícuota o encuesta (`PollMode`); al abrir (`OpenPoll`) se
  guarda cuántos votan y cuánto pesan, de `Tenancy\Actions\ListPollElectorate` (unidades del plan,
  propietarios y residentes vigentes). `CastVote` escribe boleta y voto en una transacción;
  `ClosePoll` guarda el resultado en `results`. `votaciones:procesar` (cada 15 min) cierra las
  vencidas y recuerda la víspera, de 8 a 21, a los que faltan. `polls.manage` (administración y
  directorio) y `polls.vote` (propietarios e inquilinos).
- **Reuniones (MT1, COM-04):** `meetings` y `meeting_attendances`. Las asambleas convocan a los
  propietarios y cuentan la asistencia por vivienda, con quórum por viviendas o por alícuota; las
  informativas convocan a todos los residentes y cuentan a cada persona. `MeetingRoster` usa el padrón
  de las votaciones (`PollElectorate`). `CallMeeting` guarda cuántos se convocan y avisa. `JoinMeeting`
  («Unirme») registra la asistencia y devuelve el link, que no se muestra en ninguna respuesta.
  `MarkAttendance` y `UnmarkAttendance` son la corrección manual, con poder. `CloseMeeting` guarda el
  acta (`minutes` y `summary`, con las votaciones de `polls.meeting_id`), arma el PDF
  (`community::meetings.minutes`) y lo deja en Documentos (actas). `reuniones:procesar` (cada 15 min)
  manda el recordatorio de la víspera, de 8 a 21. Usa los permisos de las votaciones.
- **Soporte (SP1, PLT-08):** módulo `Support`. `support_tickets` (de la administradora, no del
  condominio: `source_condominium_id` solo dice desde dónde se abrió), `support_messages` y
  `support_attachments` (hasta 3 por mensaje, en el disco privado). Escriben quienes responden por la
  administradora y los administradores de sus condominios (`Tenancy\Actions\ListAdministeredOrganizations`).
  Responde el superadmin en `/plataforma/soporte`. `OpenTicket` y las respuestas de la administradora
  avisan al buzón `SUPPORT_EMAIL`. `ReplyToTicket` y `UpdateTicket` le avisan a quienes escribieron, por
  correo y push, sin pasar por las preferencias. Escribir en uno resuelto lo vuelve a abrir.
- **Guías en el panel de ayuda (GU1):** el botón **Ayuda** de la barra de arriba abre un panel a la derecha
  con `docs/guia-administradora.md`, `guia-residentes.md` y `guia-porteria.md`. `Support\Support\UserGuides`
  elige según el rol en el condominio activo (administrador: las tres; directorio, contador y mantenimiento:
  la de la administradora; guardia: portería; propietario e inquilino: residentes; sin condominio activo:
  las tres) y pasa el Markdown a HTML con el HTML crudo escapado. Los links a otra guía cambian de pestaña;
  los links a otros documentos quedan como texto. Corregir una guía no pide tocar código.
- **Mensajes para WhatsApp:** `message_templates`, los mensajes comunes de cada condominio (arranca con
  `Community\Support\DefaultMessageTemplates`). Lo que va entre corchetes se completa en la pantalla;
  `MessageData` pone lo que el sistema ya sabe, nunca datos de una persona. No usa la API de WhatsApp:
  `lib/whatsapp.ts` arma el enlace y la persona elige el chat y envía. No usar `wa.me`: rompe los emojis.
- **Fotos de visitas (FV1, ACC-16):** `visit_photos`, hasta dos por visita (`VisitPhotoKind`: visitante,
  documento o placa) en la carpeta `visits` de `PrivatePhotos`. Las ven y sacan quienes pueden editar las
  observaciones (`VisitPolicy::photos`): la administración todas, portería las de su pantalla; el
  directorio no. La app las sube después de sincronizar, con el id de la visita; se sirven por URL
  firmada. `porteria:borrar-fotos` (03:00) las borra a los `access_settings.visit_photo_days` (30).
  La ubicación del registro es el punto de acceso: no se guarda GPS.
- **Rondas (RD1, ACC-17):** `round_checkpoints` (punto con `token`; el QR dice `RONDA:<token>`),
  `round_schedules` (desde/hasta en hora del condominio, `every_minutes`, `days` ISO y
  `checkpoint_ids`; si termina antes de empezar cruza la medianoche), `round_scans` (idempotente por
  `client_uuid`, hora del teléfono si es de las últimas 24 h, GPS opcional) y `round_results`.
  `Support\RoundSlots` reparte cada ronda en vueltas y mide el avance; `porteria:cerrar-rondas` (cada
  15 min) cierra las vueltas terminadas desde la creación de la ronda y avisa `RoundMissed`
  (`NotificationType::Rounds`) a access.manage si no se hizo. La pantalla del guardia guarda las
  pasadas en el teléfono (localStorage) y las manda en lote.
- **Recordatorio de deuda por WhatsApp (WP1, BIL-16):** el único mensaje a una persona. Su texto es el
  mensaje con `key = debt_reminder` (`DefaultMessageTemplates::debtReminder()`; se edita, no se borra,
  y `ListMessageTemplates` no lo ofrece salvo con `withSystem`). `Billing\Actions\BuildDebtReminders`
  lo completa por vivienda con algo vencido: responsable de pago (`ListBillingContacts`), su celular
  (`users.phone`, E.164 con `Shared\Phone\PhoneNumber`; 8 dígitos = +591), lo vencido, los meses, las
  multas impagas (`late_fees.fee_charge_id`) y la deuda total. El enlace lleva `phone=`; el navegador
  lo abre y un POST aparte anota `payment_reminders` (cuándo, a qué número y lo que se debía), que el
  estado de deudas muestra como "Último".
- **Documentos (I3):** cada uno lo ven los roles elegidos (`documents.roles`, nunca administración,
  que ve todos, ni mantenimiento). El archivo va al disco privado con `Community\Support\DocumentFiles`
  y se baja solo por la ruta con permiso; reemplazarlo o borrar el documento borra el archivo.
- **Exportaciones (J1):** un listado exportable implementa `App\Shared\Export\Exportable` (título,
  filtros aplicados, columnas y filas) en la misma clase que arma la consulta de la pantalla (p. ej.
  `Billing\Listings\PaymentList`), así salen los mismos filtros, búsqueda y orden. El provider del
  módulo lo registra en `ExportRegistry` con un tipo y la habilidad de su listado, y la tabla pasa
  `exportType` a `DataTable`. Hasta 1000 filas se baja en el momento; más, lo arma la cola
  (`exports`) y avisa por correo; se borran a los 7 días (`exportaciones:limpiar`). PDF hasta 5000.
- **Egresos (EG1):** `Billing\Models\Expense`, un gasto del condominio (no de una vivienda: no pasa
  por el libro por vivienda) en una cuenta de tipo egreso, con proveedor opcional
  (`Billing\Models\Supplier`). El número sale de `Sequences::next('expenses')`. No se edita ni se
  borra: `VoidExpense` lo anula con motivo y deja de sumar (los totales filtran `voided_at`). El
  comprobante va al disco privado con `ReceiptFiles`, como el de los abonos.
- **Gastos fijos e importación de egresos (EG2):** `Billing\Models\ExpenseTemplate` propone un
  egreso por mes (cuenta, proveedor, monto, día). Nada se registra solo: `FixedExpenses::proposals`
  arma la carga del mes y `ConfirmFixedExpenses` registra los elegidos, todo o nada, con
  `RegisterExpense` y `template_id` + `period`. Un índice único parcial (sin los anulados) impide
  cargar dos veces el mismo gasto fijo en un mes. `ImportExpenses` carga egresos desde la
  plantilla, fila por fila, y rechaza las iguales (fecha, cuenta, monto y detalle) a un egreso
  activo o a otra fila del archivo.
- **Reportes financieros (RE3):** por caja, no por lo emitido. `IncomeAndExpenses::year` reparte lo
  que los abonos de cada mes pagaron por cuenta (vía `payment_allocations`), lo que quedó a cuenta y
  los reintegros; las cuentas de custodia van aparte. Ingresos + custodia = abonos − reintegros.
  `ExpenseBreakdown` agrupa los egresos por proveedor y por cuenta; `AccountBook` es el libro por
  cuenta (cobros aplicados y egresos) y `PurchaseBookList`, el libro de compras con las
  columnas del Registro de Compras del SIAT (RE6); el PDF deja afuera las columnas `pdf: false`.
  `Support\SiatPurchaseFile` (RE7) arma el archivo para el Registro Masivo: los 23 encabezados oficiales y
  una fila por factura, sin título ni totales, y lista las facturas que el SIAT rechazaría.
- **Rendición de cuentas (RE4):** `Billing\Models\MonthlyReport`, una por mes y en orden.
  `MonthlyReportBuilder` arma los números por caja (sobre `IncomeAndExpenses`): saldo inicial (el
  final de la anterior, o el cargado en la primera), ingresos, lo registrado tarde (abonos y
  reintegros con fecha anterior al mes creados después del cierre anterior), egresos con su detalle y
  saldo final. `CloseMonthlyReport` los guarda en `snapshot` y el mes queda bloqueado para egresos
  (`MonthlyReports::assertOpen` en `RegisterExpense` y `VoidExpense`). La aprueba el directorio
  (`billing.approve`, que la administración no tiene): `ApproveMonthlyReport` sube el PDF para
  residentes (`forResidents`: solo totales) a Documentos y publica un comunicado;
  `ObserveMonthlyReport` la devuelve con el motivo. El mes siguiente se cierra solo con el anterior
  aprobado.
- **Personal (PE1):** módulo `Staff`. `StaffMember` y `StaffDocument` son de la administradora
  (`organization_id`), no de un condominio: no usan el scope del condominio ni van a su auditoría.
  `StaffAssignment` sí es de un condominio (`BelongsToCondominium`): `SaveStaffAssignment` la crea
  dentro de él con `TenantContext::run`, revisa que el condominio sea de la administradora
  (`Tenancy\Actions\ListOrganizationCondominiums`) y que no se pise en fechas con otra de la misma
  persona ahí. La administradora las lee con `StaffAssignment::forOrganization`; la administración
  del condominio, con `staff.view`. Desactivar a alguien termina hoy sus asignaciones abiertas.
  "Hoy" es `StaffCalendar::today()` (fecha de pared de Bolivia).
- **Turnos y ausencias (PE2):** `StaffShift` es el turno tipo de una asignación (días ISO, entrada y
  salida en la hora del condominio; si la salida es antes que la entrada, cruza la medianoche) y es
  del condominio, como la asignación. `SaveStaffShift` no deja que dos turnos de la misma asignación
  se pisen en la semana, contando el que pasa del domingo al lunes. `StaffAbsence` es de la persona
  (vale en todos sus condominios); `StaffReplacement` dice quién la cubre en un condominio: otra
  persona activa de la administradora que no falte ni cubra a otra ahí en esas fechas.
  `StaffWeek::build` arma la grilla del condominio activo. La administración carga ausencias y
  reemplazos con `staff.manage`; los turnos los define la administradora.
- **Asistencia (PE3):** `StaffAttendance` es cada marca de entrada o salida en un condominio, con
  cómo se marcó (`gate`, `self`, `manual`). No se borra: se anula con motivo; las manuales llevan
  motivo. `RecordStaffAttendance` exige que la persona trabaje ahí ese día (asignación abierta o
  cubriendo a alguien; una salida también vale con el día anterior) y es idempotente por
  `client_uuid`. Portería (`access.register`) escanea la credencial (`condo-personal:` + token; se
  guarda cifrado y se busca por SHA-256) y, sin conexión, usa `porteria/personal/paquete` y manda el
  lote a `porteria/personal/sincronizar` (`lib/offline-staff.ts`, base IndexedDB aparte). Quien
  tiene la cuenta vinculada a su ficha marca en `/mi-asistencia` escaneando el QR fijo del
  condominio (`StaffSiteCode`, `condo-sitio:`), sin ubicación (D-05). `AttendanceDay::build` compara
  las marcas con los turnos: presente, tarde, ausente, por llegar o justificada, y si salió antes.
- **Reportes y avisos del personal (PE4):** `AttendanceReport::build` suma `AttendanceDay` día por
  día (hasta 62): cubiertos, tardanzas, ausencias, faltas sin reemplazo y horas, por persona, por
  puesto y por día. En el condominio lo ve quien tiene `staff.summary` (directorio y administración);
  los nombres, solo con `staff.view`. La administradora ve todos sus condominios en
  `mi-administradora/{id}/personal/reporte`, con la cobertura de hoy (`StaffCoverage`). Avisos
  (`NotificationType::Staff`): `personal:avisar-documentos` (diario, 07:00) a quienes responden por la
  administradora, una vez por fecha de vencimiento (`expiry_notified_for`); `personal:avisar-turnos`
  (cada 15 min) a la administración y a la administradora, una vez por turno (`staff_alerts`): el
  ausente pasada la tolerancia y la falta sin reemplazo una hora antes. En el panel, «Turnos sin
  cubrir hoy».
- **Reportes de operación y egresos aplicados (RE5):** `App\Shared\Reports\ReportRange` es el rango
  de fechas de todos los reportes (antes en Billing); quien lo usa pasa el mes en curso del
  condominio, y `instants()` da los límites en UTC para columnas con hora. `GateReport` (Access)
  cuenta los ingresos por día y hora del condominio, por tipo y por vivienda, con los restringidos;
  `ReservationReport` (Reservations), las aprobadas por área: horas, ingresos (sin las sin cargo) y
  garantías en custodia, devueltas y retenidas; `TaskReport` (Tasks), las tareas creadas en el
  rango por categoría y ubicación, con el tiempo medio de resolución y el costo
  (`Billing\Actions\SumExpensesByTask`). Cada uno tiene su Excel (`access.report`,
  `reservations.report`, `tasks.report`). Un egreso puede llevar `task_id` (EGR-06; FK compuesta
  con la tarea del mismo condominio, `ON DELETE SET NULL (task_id)`) y `staff_member_id` (PER-10,
  el sueldo: D-01, monto fijo mensual por el gasto fijo, que lo copia a cada egreso).
  `RegisterExpense` valida la tarea con `Tasks\Actions\DescribeTasks` y la persona con
  `Staff\Actions\ListCondominiumStaff`. La ficha de la tarea muestra sus egresos
  (`Billing\Actions\ListTaskExpenses`) solo a quien ve los egresos.
- **Presupuesto (PR1):** `Budget` es el presupuesto anual del condominio, por versiones
  (`budgets`, único por condominio, año y versión) con montos por cuenta y mes (`budget_lines`,
  solo ingresos y egresos, sin ceros). Estados (`BudgetStatus`): borrador → esperando aprobación →
  aprobado, u observado y de nuevo al directorio; al aprobar una reformulación, la anterior queda
  reemplazada. Índices parciales: una sola versión aprobada y una sola abierta por año. Carga y
  envía quien tiene `billing.manage` (`SaveBudget`, `SubmitBudget`, `ReformulateBudget`,
  `DiscardBudget`), solo para el año anterior, el actual y el próximo (`Budgets::editableYears`);
  aprueba u observa quien tiene `billing.approve` (`ApproveBudget`, `ObserveBudget`;
  `BudgetPolicy::review`). `BudgetSuggestions` propone montos: el presupuesto del año anterior,
  lo realizado (`IncomeAndExpenses`) y lo que emiten las tarifas vigentes (`RateSchedule`). En el
  panel, «Presupuesto para aprobar» y «Presupuesto observado».
- **Ejecución del presupuesto (PR2):** `BudgetExecution` cruza el aprobado con lo real de
  `IncomeAndExpenses` (por caja: ingresos por lo cobrado, egresos por lo pagado sin anular), por
  cuenta, para un mes y el acumulado de enero a ese mes. Las cuentas con movimiento y sin
  presupuesto entran con `budgeted` en false; a cuenta y reintegros, como ingresos sin presupuesto.
  Pantalla `presupuestos/{year}/ejecucion` y Excel `billing.budget-execution`. La rendición guarda la
  comparación del mes en su foto (`snapshot.budget`; las anteriores no la tienen). En el panel,
  «Egresos sobre el presupuesto» (`BudgetExecution::overspent`: con presupuesto y el acumulado real
  por encima). El directorio publica el aprobado para residentes (`PublishBudget`,
  `BudgetPolicy::publish`, una vez por versión): un PDF con los totales por cuenta y por mes, sin
  notas, en Documentos (financiera), y un comunicado, como la rendición.
- **Cajas (CJ1):** `Treasury` es dónde está la plata: una caja de efectivo por condominio, la
  cuenta de cobro (ligada a `bank_accounts`, la única que ven los residentes; `SaveBankAccount` la
  sincroniza con `Treasuries::syncCollection`) y las cuentas bancarias que agregue la
  administración. Cada abono, egreso y reintegro lleva `treasury_id` (FK compuesta con el
  condominio); si no se elige, `Treasuries::propose` usa la de efectivo para el efectivo y la de
  cobro para lo demás. La migración 100080 completa los que ya había con la misma regla.
  `treasury_transfers` son los traspasos entre cajas (`RegisterTreasuryTransfer`, se anulan con
  motivo, no se borran); `MoveToTreasury` corrige la caja de un movimiento. El saldo inicial va con
  su fecha (D-07, `SaveTreasury`), que no puede ser futura ni de un mes con la rendición cerrada;
  lo anterior a esa fecha no cuenta para la caja. `TreasuryBalances` da el saldo de hoy, el de un
  período y el libro de una caja (Excel `billing.treasury-movements`). El saldo es el real: incluye
  las garantías en custodia. La rendición guarda el detalle por caja (`snapshot.treasuries`) solo
  si todas las cajas activas tienen saldo inicial, con la diferencia contra su saldo final; el PDF
  para residentes no lo muestra.
- **Fondos (FO1):** `Fund` es una parte del saldo del condominio apartada para un fin; no es una
  caja. Arranca en `starts_on` con su saldo inicial (no futura ni de un mes cerrado). Lo alimentan
  las cuentas de ingreso de `fund_accounts` (no las de custodia; una cuenta, un fondo a la vez), con
  `since`/`until`: sacar o agregar una cuenta no cambia lo que ya entró. `FundBalances` cuenta lo
  que los abonos pagaron de los cargos de esas cuentas (por la fecha del abono, como
  `IncomeAndExpenses`), los egresos con `fund_id` sin anular y `fund_transfers` (apartar del saldo
  libre o devolver, con motivo; se anulan con motivo). Un egreso (`RegisterExpense`,
  `ChangeExpenseFund`), devolver o anular lo apartado no dejan el fondo en negativo: bloquean la
  fila del fondo y comparan con el saldo de hoy (`Funds::assertCovers`). Si se anula un cargo, lo que
  entró por él sale del fondo y puede dejarlo en negativo: se ve, no se bloquea. `Funds::free` es el
  saldo libre: `Funds::condominiumBalance` (el de la rendición, desde la primera, sin custodia y sin
  depender de los cierres) menos los fondos; en negativo se avisa. La rendición guarda cada fondo y
  el saldo libre (`snapshot.funds`), también en el PDF para residentes. Excel `billing.fund-movements`.
- **Extracto del banco (CO1):** solo de una cuenta bancaria activa, en dos pasos. `UploadStatementFile`
  guarda el archivo en `statements/{condominio}/pending` (lo de más de un día se borra) y
  `StatementController::create` muestra la grilla y la vista previa con un `StatementMapping` (qué
  columna es fecha, descripción, referencia, débito y crédito o un monto con signo, saldo; fila del
  primer movimiento; coma o punto decimal). `StatementFile::parse` saltea las filas sin fecha o sin
  montos (títulos, totales) y las de monto cero; una fecha o un monto que no se lee es un error con
  la fila. `ImportStatement` es todo o nada: los saldos salen de la columna de saldo (en cualquier
  orden de fechas) o se cargan; con la cuenta bloqueada, cada línea lleva una huella (fecha, monto,
  descripción y referencia normalizadas) y su número de aparición, y las que ya estaban no se
  repiten (`unique(treasury_id, fingerprint, occurrence)`). El mapeo queda en
  `treasuries.statement_mapping` para la próxima. Un extracto se borra solo si todas sus líneas
  siguen `pending`; el cruce (`status`) es de CO2.
- **Cruce del extracto (CO2):** `StatementMovements` son los movimientos del libro de la caja
  (`TreasuryBalances::ledger`: abonos, reintegros, egresos y traspasos sin anular) con el monto con
  signo visto desde la cuenta y la línea que los explica (`bank_statement_matches`, único por
  cuenta y movimiento: un traspaso entre dos cuentas bancarias va a una línea en cada una).
  `ProposeMatches` (al importar y con «Buscar coincidencias») propone para cada línea `pending` el
  único movimiento libre con el mismo monto y sentido a ±3 días; con varios, desempata la
  referencia; si no, nada. `MatchLine` une una línea con uno o varios movimientos que suman su
  monto; `ResolveStatementLine` confirma o descarta la propuesta, marca «no corresponde» (con nota)
  y deshace; `RegisterFromStatementLine` carga el egreso, el abono o el traspaso con la fecha, el
  monto y la referencia de la línea, con las reglas de siempre. Anular un egreso o un traspaso, o
  cambiar de caja un movimiento (`StatementMatches::release`), devuelve su línea a `pending`. Un
  extracto se borra mientras sus líneas estén `pending` o `proposed`.
- **Cierre de la conciliación (CO2b):** `StatementReconciliation::for` compara a la última fecha
  del extracto el saldo del banco con el de la cuenta en el sistema: más lo que está en tránsito
  (movimientos hasta esa fecha sin línea, desde el primer extracto de la cuenta, o cruzados con una
  línea posterior), menos lo que el banco ya tiene y el sistema registró después y menos las líneas
  que no corresponden. `CloseStatement` exige saldo inicial en la caja, ninguna línea de la cuenta
  por revisar hasta esa fecha y diferencia cero, y guarda los números en
  `bank_statements.reconciliation` (el reporte de un extracto cerrado no cambia). Cerrado, sus
  líneas no se tocan (`StatementMatches::assertEditable`) y lo conciliado no se anula ni cambia de
  caja (`release` lo rechaza). `ReopenStatement` pide motivo y empieza por el último extracto
  cerrado de la cuenta. Excel y PDF `billing.bank-reconciliation`. Demo: `StatementsDemoSeeder`.
- **Avisos (J2):** una notificación a personas extiende `App\Notifications\UserNotification` y
  dice su `type()` (`App\Enums\NotificationType`): `via()` respeta lo que cada uno eligió por tipo
  y canal (`Notifications\Preferences`; sin fila, todo prendido). Con `HasPush` también va por
  push: `PushChannel` encola `SendPush`, que manda por FCM (`FCM_CREDENTIALS`, archivo de la cuenta
  de servicio fuera del repo), borra los tokens inválidos y reintenta los 429/5xx. Sin
  credenciales, `NullPushSender`: solo correo. Los avisos se mandan después de la transacción; un
  tipo nuevo se suma al enum y aparece solo en Ajustes → Notificaciones y en la API.
- **Push en el navegador:** `WebPush::config()` da los datos públicos de Firebase (`FCM_WEB_*`); sin ellos no se
  ofrece. Se activa por dispositivo en Ajustes → Notificaciones (`lib/push.ts`, `WebDeviceController`) y lo
  muestra `public/sw.js`. El dispositivo no tiene token de Sanctum: queda en la sesión web y se borra al
  cerrarla (`ForgetWebDevice`). Todo `toPush()` lleva `link` (app) y `url` (web). Pide HTTPS o `localhost`.
- **App instalable (J3):** manifest en `/manifest.webmanifest` (`PwaController`, nombre de
  `APP_NAME`, abre en `/dashboard`), service worker en `public/sw.js` y `public/offline.html`. Las
  páginas siempre van a la red (sin conexión, `offline.html`); solo los `/build/assets/` con hash
  salen de la caché. Al cambiar `sw.js`, subir su `VERSION`. Se registra solo en el build de
  producción. El service worker y la instalación en Android piden HTTPS (o `localhost`): en
  staging por IP y HTTP no se ofrecen; en iPhone se agrega desde Compartir igual.
- **Facturación de la plataforma (J4):** en Tenancy (lee administradoras y planes). Un cobro por
  administradora y mes (`subscription_charges`, con el plan y las viviendas facturables de ese
  momento; uno vigente por mes, índice parcial) y los pagos (`subscription_payments`). Nada se
  borra: se anula con motivo. `SubscriptionAccount` reparte lo pagado del cobro más viejo al más
  nuevo; lo impago con vencimiento pasado es la deuda vencida. En bolivianos y con días de La Paz.
- **Cobro por uso (PL2):** el cobro mensual que arma `GenerateSubscriptionCharges` lleva líneas
  (`subscription_charge_lines`, de `BuildSubscriptionLines`): el plan del mes y, por condominio, sus
  viviendas facturables por `plans.unit_price` (SP2, línea `units`) y un porcentaje
  (`organizations.usage_rate` o, si es null, `plans.usage_rate`; puntos básicos de 100 a 300) de lo
  que **recaudó** el mes **anterior**. La base la da el contrato `App\Shared\Platform\UsageBase`,
  que implementa `Billing\Support\CollectedBase` (SP2): los abonos con fecha de pago en el mes, en
  todas las cuentas, menos lo aplicado a garantías y a cuotas extraordinarias (PL4) y los reintegros
  del mes. Hasta SP2 era la cuota
  ordinaria emitida. La Demo no se cobra. Así Tenancy no lee tablas de Billing ni depende de ese
  módulo. Los cobros
  sin líneas (los anteriores y los cargados a mano) se muestran como una sola línea.
- **Planes (SP1, doc 22):** Básico (hasta 50 viviendas), Premium (51 a 150), Profesional (más de 150) y Demo. Los crea la migración 100103: renombra los planes de ejemplo para que cada
  administradora conserve el suyo. Cada plan tiene suscripción (`monthly_price`), precio por vivienda
  (`unit_price`, se cobra desde SP2), `min_units` solo para mostrar el rango, `features` (SP4) e
  `is_demo` (una sola Demo, que no se ofrece ni se borra; `Plan::offered()` es lo que puede elegir
  una administradora). El porcentaje va de 1 % a 3 % (CHECK 100–300 en plan y administradora).
- **Funciones por plan (SP4, doc 22):** `Tenancy\Support\PlanFeatures` define una habilidad por
  función de `Plan::FEATURES` (`plan.utilities`), sin argumentos, según el plan de la administradora
  del condominio activo (la Demo las tiene todas, sin plan ninguna). Una ruta la pide con
  `->can('plan.utilities')` y el menú la oculta solo; el frente la ve en `tenant.features`
  (`useTenant().hasFeature`). Hoy la piden los consumos por planilla (F4); los cargos ya emitidos
  no cambian.
- **Servicios (SP5, doc 22, solo `plan.utilities`):** una cuenta de ingreso puede ser de un
  servicio (`accounts.service_type`: luz, agua, gas u otro; `ServiceType` da la unidad). El
  catálogo de empresas `utility_providers` es de la plataforma (DELAPAZ, ELFEC, CRE, EPSAS,
  SEMAPA, SAGUAPAC, YPFB; migración 100106) y `utility_meters` guarda el medidor de cada vivienda
  por cuenta: empresa y número de suministro (100107). SC1 (doc 23): el condominio tiene su ciudad
  (`condominiums.city`, uno de los 9 departamentos de `App\Shared\Geography\Department`, opcional, 100109) y las empresas pueden ser de cualquiera o `NATIONAL` (100110). Billing la lee con
  `DescribeActiveCondominium`; `UtilityProvider::options($service, $city)` pone primero las de esa
  ciudad y las nacionales (`group: here`) y después las demás (`other`), sin ocultarlas. La lectura con
  IA recibe la lista en ese orden. SC2: el catálogo lo mantiene el superadmin en
  `/plataforma/empresas-de-servicios` (`Platform\UtilityProviderController` en Billing,
  `UtilityProviderPolicy`, `SaveUtilityProvider`/`DeleteUtilityProvider`). El slug no cambia al
  editar; una empresa en uso (`inUse()`, cruza condominios con el query builder) no se borra, se
  desactiva, y `options(..., $keep)` la sigue mostrando en los medidores que la tienen. Cobranza →
  **Servicios** carga las lecturas
  del mes a mano y reusa `ImportConsumption` (la misma validación, cargo y lectura que la planilla
  F4); **Medidores** los edita con `SaveUtilityMeters` (una fila vacía lo desactiva). El residente
  ve sus consumos en Mis pagos (`ResidentPortal::readings`) y la API v1 suma `reading` a cada cargo.
- **Facturas leídas (SP6, doc 22, solo `plan.utilities`):** Servicios → **Facturas** sube PDF o
  fotos (`UploadUtilityBills`, disco privado) a `utility_bills` (migración 100108) y la cola los lee
  (`ProcessUtilityBill`, TenantAwareJob). Capa 1: `Support\Bills\PdfText` (smalot/pdfparser) y
  `ProviderDetector` (NIT o nombre). Capa 2: `BillReader`, hoy `ClaudeBillReader` con el SDK
  oficial de Anthropic, salida estructurada con el esquema del PRD del extractor, `fallbacks` por
  si el modelo se niega y `services.anthropic` (`ANTHROPIC_API_KEY`, `UTILITY_EXTRACTOR_MODEL`);
  sin clave queda la carga a mano. El suministro busca el medidor de SP5. Nada se cobra hasta
  confirmar en la vista dividida: `VerifyUtilityBill` pasa por `ImportConsumption`. En los tests la
  IA es un transporte de Guzzle simulado, sin red.
- **Cierre de planes y servicios (SP7, doc 22):** las fechas de la demo salen de
  `Tenancy\Support\DemoDates`: son relativas al mes actual de La Paz, y un día que todavía no llegó
  queda en hoy, así el reinicio no deja nada en el futuro. `UtilitiesDemoSeeder` siembra los
  servicios solo donde el plan los tiene (la Demo): medidores de LUZ y AGUA, las lecturas de luz del
  mes pasado y una factura por verificar. El recorrido está en `docs/demo-planes-y-servicios.md` y
  en `PlansServicesJourneyTest`.
- **Demo (SP3, doc 22):** la administradora del plan Demo ("Administradora Demo") se carga con los
  mismos seeders de la demo dentro de `Tenancy\Support\DemoSeeding::run()`: cuentas `@prueba.test`,
  sin superadmin, contraseña `platform.demo.password`, y `RunForEachCondominium` acotado a ella, así
  corre también en producción. `plataforma:reiniciar-demo` (todos los días a las 03:00, `--si-existe`; LP2) la
  borra con `Tenancy\Support\DemoPurge`, que lee el esquema: las tablas con `condominium_id` u
  `organization_id` y las que cuelgan de ellas, de hijas a madres; el libro lo permite solo con
  `app.purging` en la transacción (migración 100105). Borra también a las personas que solo estaban
  ahí y sus archivos. No se cobra ni cambia de plan; un correo solo a direcciones `.test` no sale.
- **Demo pública (LP2):** con `DEMO_PUBLIC=true`, la página comercial ofrece «Probá la demo»:
  `POST /demo/{role}` (`demo.login`, limitador `demo-login`: 10 por minuto por IP) entra sin contraseña a `admin@`, `propietario@`
  o `guardia@prueba.test`. Como las cuentas se comparten, `Http\Middleware\BlockDemoAccountChanges`
  (en el grupo `web`) no les deja cambiar el perfil, la contraseña, la verificación en dos pasos, las
  passkeys ni registrar el celular. La Demo no le escribe a nadie de afuera (`Tenancy\Support\PublicDemo`):
  `Tenancy\Rules\DemoOnlyEmail` en invitaciones, residentes y cuentas del personal; no abre ni
  responde pedidos de soporte; no paga el plan ni manda comprobantes.
- **Tablero de la plataforma (PL3):** `/plataforma` (ability `bill`), armado por
  `Tenancy\Actions\BuildPlatformOverview`: lo facturado y cobrado de 12 meses, la deuda por
  antigüedad (al día, 1–30, 31–60, más de 60 días, con el mismo reparto FIFO que
  `SubscriptionAccount`), por administradora y condominio, y el crecimiento según
  `subscription_charges.billable_units`. La morosidad de los residentes la da el contrato
  `App\Shared\Platform\ResidentDebt` (lo implementa `Billing\Support\CondominiumResidentDebt`, solo
  totales). El Excel se escribe en el momento con `Exports\Actions\WriteExportWithHeader`, porque
  las exportaciones en cola son de un condominio.
- **Cierre de la fase 1A (J5):** cada módulo tiene su seeder de demo (`TenancyDemoSeeder`,
  `BillingDemoSeeder`, `CommunityDemoSeeder`), idempotente: lo que ya existe no se repite. Los
  datos pasan por las acciones del módulo (salvo planes y usuarios), así la demo prueba lo mismo que
  usa la app. `MonthCloseTest` cierra un mes de
  punta a punta. La guía para mostrarlo está en `docs/demo-cierre-de-mes.md`.
- **Portería (K1):** módulo Access, backlog en `12-fase-2a1-backlog.md`. Permisos `access.register`
  (guardia), `access.view` (directorio) y `access.manage` (administración). Cada condominio nace
  con el punto de acceso "General" (`CondominiumCreated`). Los puntos no se borran, se desactivan;
  el último activo no se desactiva. El nombre es único sin distinguir mayúsculas (índice sobre
  `lower(name)`).
- **Ingresos (K2):** `visits` es la bitácora; no se borra. Cada formulario trae un `client_uuid`
  nuevo y `RegisterVisit` es idempotente por él (doble toque o reintento devuelven la misma
  visita). Alcanza con el CI o el nombre (en el piloto anotan el CI); la hora la pone el servidor.
  "Hoy" es la medianoche del condominio pasada a UTC antes de comparar. La pantalla
  (`/condominio/porteria`) está pensada para el Android del guardia: foco en el CI, teclado
  numérico y lo poco usado plegado en "Más datos".
- **Salidas y "Adentro ahora" (K3):** `RegisterExits` marca la salida de una o varias visitas con
  la hora del servidor (nunca antes del ingreso); una salida repetida se ignora y cada una queda en
  la auditoría. "Adentro ahora" son todas las visitas sin salida, de cualquier día (las de otro día
  se resaltan); "Salieron hoy" se filtra por la hora de salida en la zona del condominio.
- **Personas restringidas (L1):** la administración restringe un CI para todo el condominio o para
  una sola vivienda (una activa por CI y alcance; se levanta, no se borra). Portería recibe la lista
  activa y avisa mientras se escribe, sin ir al servidor (sirve también sin conexión en la 2B). El
  ingreso no se bloquea: decide el guardia y la visita queda marcada con `restricted_person_id`.
- **Sugerencias por CI (L2):** desde 3 caracteres, `SuggestVisitors` devuelve la última visita de
  cada CI que empieza con lo escrito (exacta primero; `%` y `_` no son comodines), solo del
  condominio activo. Tocar una completa nombre, placa, tipo y vivienda (si sigue activa).
- **Bitácora (M1):** `Listings/VisitLog` arma la consulta de la pantalla y de la exportación
  (`access.visits`, habilidad `viewAny` de Visit = access.view). El rango es de días del
  condominio sobre la hora de entrada; sin fechas, los últimos 3 días. El archivo lleva las fechas
  explícitas, así una exportación en cola sale igual aunque cambie el día.
- **Observaciones (M2):** se editan desde portería y desde la bitácora por la misma ruta
  (`VisitPolicy::updateNotes`): la administración en cualquier visita; el guardia solo en las que
  siguen adentro o salieron hoy. El antes y el después quedan en la auditoría.
- **API del guardia (M3):** `Http/api.php` (`/api/v1/guard/...`, access.register) usa las Actions y
  los FormRequest de la web. Un `client_uuid` repetido devuelve la visita existente con 200 (la
  nueva, 201); `exit-batch` es todo o nada en la validación y no pisa salidas anteriores;
  `guard/restricted` y `guard/setup` (puntos, viviendas y tipos) van completas, sin paginar, para
  que la app funcione sin conexión.
- **Cierre de la 2A-1 (M4):** `GateWeekTest` recorre la fase de punta a punta. Guía para los
  guardias en `docs/guia-porteria.md` y para mostrarla en `docs/demo-porteria.md`.
- **Invitaciones de visitas (N1, N2):** backlog en `13-fase-2a2-backlog.md`. `visit_invitations` no es
  `user_invitations` (Tenancy, sumar usuarios). Invita quien es residente vigente, para una unidad
  suya, y cada uno ve y anula solo las suyas. El estado no se guarda: `VisitInvitation::status()`. El
  QR lleva la URL pública `/visita/{token}`; el token va firmado con la clave de la app
  (`Support/InvitationToken`, acepta `APP_PREVIOUS_KEYS`) y no se guarda. `code` es lo que se dicta si
  la cámara no sirve. Ni el token ni el código van a la auditoría, y la página pública nunca muestra
  CI ni placa.
- **Escanear la invitación (O1):** `FindVisitInvitation` la busca por la URL, el token o el código,
  solo en el condominio activo, y falla con el motivo si no deja entrar ahora (también si quien
  invitó ya no reside ahí). Buscar no gasta nada: el uso se descuenta en `RegisterVisit`, con la fila
  bloqueada y en la misma transacción que la visita (`source = invitation`, `visit_invitation_id`).
  La unidad sale siempre de la invitación y la alerta de restringidos sigue valiendo. La cámara usa
  `jsqr` (se carga al abrir el lector) y pide HTTPS; sin eso queda el código.
- **API de invitaciones (N3, O2):** el residente usa `/api/v1/invitations` (mismas Actions, FormRequest
  y Policy que la web). El guardia busca con `guard/scan`, que no registra nada, y confirma con
  `guard/visits` mandando `invitation`. `guard/invitations/today` va completa, con `code` y
  `token_hash` (nunca el token), para reconocer el QR sin conexión en la 2B.
- **Invitaciones de la administración (O3):** con `access.manage` se ven las vigentes de todos e invita
  para cualquier unidad activa, también "Administración". Llevan `by_administration`: no aparecen en
  "Mis visitas" de quien las cargó, el guardia y el invitado leen "Administración" y valen mientras
  la unidad esté activa. De las de los residentes no se muestra el QR, el código ni el CI, y no las
  anula. La bitácora filtra por `origin` (`invited`, `direct`).
- **Visitas frecuentes (P1):** `authorized_visitors`, personal doméstico y visitas que vienen seguido a
  una unidad, por CI. Cada residente lleva las suyas y no ve las de otros de su unidad; con
  `access.manage` se ven y cambian todas. `days` son días ISO y las horas son de pared del condominio;
  si la de fin es menor, termina al día siguiente. La unidad no cambia y no se borran: se pausan.
- **Reconocerlas en portería (P2):** `FindAuthorizedVisitors` busca por el CI exacto y dice si la esperan
  ahora, si vino fuera de horario o si está pausada; descarta las de un residente que ya no vive ahí.
  `RegisterVisit` lo vuelve a calcular y guarda `authorized_visitor_id` y `off_schedule`. Nunca
  bloquea el ingreso. Con invitación no se aplica.
- **Aviso de ingreso (Q1):** `Support/VisitNotices`, que llaman los controladores de portería (web y
  API) después de `RegisterVisit` y solo si la visita es nueva; los datos de demo no avisan. Va a quien
  invitó, a quien cargó la visita frecuente o a quienes viven en la unidad (`ListUnitOccupants`: si
  está alquilada, no al propietario). De un grupo se avisa solo la primera llegada. Nunca lleva el CI.
- **Visitas del residente (Q2):** `Listings/ResidentVisits`, en "Mis visitas" y en `GET /api/v1/visits`. Mismo
  criterio que los avisos: las que invitó o cargó, y las demás de la unidad donde vive, desde que vive ahí
  (`ListOccupiedUnits`). No ve las que invitó otro residente, ni las del inquilino si es el propietario.
  Sin CI, placa ni observaciones.
- **Cierre de la fase 2A-2 (Q3):** `tests/Feature/InvitationJourneyTest.php` hace el recorrido de punta a
  punta. La guía para mostrarlo está en `docs/demo-invitaciones.md` y la de residentes, en
  `docs/guia-residentes.md`.
- **Portería sin conexión (Z1):** backlog en `17-fase-2b-backlog.md`. `SyncVisits` recibe el lote de
  lo registrado sin red, por `POST /api/v1/sync/visits` y por `condominio/porteria/sincronizar` (misma
  Action, JSON). Cada ítem tiene su resultado (`created`, `duplicate`, `rejected`; salidas `exited`) y
  uno malo no frena a los demás. Vale la hora del teléfono (`device_entered_at`, `device_exited_at`):
  ni futura ni de hace más de 72 horas. Una invitación que ya no deja entrar se guarda como visita
  común con una nota, y el aviso al residente sale solo si el ingreso fue hace menos de 30 minutos.
  Las reglas de un ingreso viven en `Support/VisitInput`, compartidas con `VisitRequest`.
- **Paquete sin conexión (Z2):** `BuildOfflinePackage`, en `GET /api/v1/guard/offline` y
  `condominio/porteria/paquete` (`Cache-Control: no-store`). Trae puntos, viviendas, tipos,
  restringidos, frecuentes vigentes con días y horario (también las pausadas), invitaciones del día
  con `token_hash` (nunca el token) y hasta 500 visitas adentro con su `client_uuid`. `expires_at` es
  el fin del día del condominio. `ListGateInvitations` es la misma lista de `guard/invitations/today`.
- **Portería sin red en la web (Z3):** `resources/js/lib/offline-gate.ts` (cola en IndexedDB, UUID v7
  con `getRandomValues` porque `randomUUID` no existe fuera de HTTPS) y `hooks/use-offline-gate.ts`.
  Sin señal, o si un envío falla por red, el ingreso y la salida van a la cola y se mandan solos a
  `porteria/sincronizar` al volver; lo rechazado queda a la vista hasta "Entendido". El service
  worker (`public/sw.js`, v3) guarda una copia de `/condominio/porteria` y de los assets que nombra
  (mensaje `cache-gate`, cada 5 minutos con señal) y la sirve sin red. Cerrar sesión borra la cola y
  la copia, y avisa si quedaba algo sin enviar. Necesita HTTPS (o localhost): staging por IP no tiene
  service worker.
- **QR y frecuentes sin red (Z4):** el paquete de Z2 se guarda en IndexedDB (`package`, uno por
  condominio) y se renueva cada 5 minutos con señal. `lib/offline-lookup.ts` reconoce la invitación
  por el SHA-256 del token (necesita `crypto.subtle`, o sea HTTPS) o por el código, con vigencia y
  usos (cuenta los que esperan en la cola), y las frecuentes por CI con la misma regla de horario que
  `AuthorizedVisitor::isExpectedAt`. Pasado `expires_at` no confía en la lista. El service worker
  (v4) guarda también el lector de QR (`jsqr`), sacado de `build/manifest.json`.
- **Cierre de la fase 2B (Z5):** `tests/Feature/OfflineGateJourneyTest.php` recorre un turno sin internet
  del lado del servidor (paquete, lote, reenvío, bitácora, invitación usada en otro teléfono). Guía para
  mostrarlo en `docs/demo-sin-conexion.md`; para los guardias, la sección "Si no hay internet" de
  `docs/guia-porteria.md`. El lado del teléfono se probó en el navegador con la red cortada.
- **Cobro por QR (V1–V3):** módulo `Payments`. Cobra un monto y emite `PaymentConfirmed`; quien lo pidió lo
  reconoce por `purpose` y registra su pago ahí mismo, dentro de la transacción (nunca en la cola). Un
  cobro es de un condominio o de la plataforma (`HasPaymentOwner`) y la base exige que su cuenta sea del
  mismo dueño: sin cuenta propia no hay QR, nunca se usa la de otro. Solo `SettleIntent` marca un pago, y
  siempre después de preguntarle al proveedor; el aviso nada más dispara la consulta. Otro monto, un pago
  tardío o uno que no se puede aplicar (`CannotApplyPayment`) quedan en revisión. `cobros:consultar` corre
  cada 5 minutos. El simulador (`PAYMENTS_SIMULATOR`) no funciona en producción: todo pasa por `Support\Providers`.
- **SIP de MC4 (Y1):** `Payments\Providers\SipProvider`, con el cliente HTTP de Laravel. Se usa solo si están
  `SIP_AUTH_URL` y `SIP_API_URL`; las credenciales son de cada cuenta (`SipProvider::CREDENTIALS`). El token va
  cifrado en caché por cuenta hasta su `exp` y se renueva una vez ante un 401. El vencimiento de SIP es por día:
  si el cobro vence antes, se inhabilita al cerrarlo. Un estado `ERROR` o desconocido no confirma nada y se
  vuelve a consultar. Logs y excepciones llevan endpoint, estado HTTP y código, nunca credenciales ni el cuerpo.
  Las pruebas usan respuestas grabadas (`tests/Fixtures/sip`).
- **Credenciales SIP (Y2):** `/condominio/cobro-qr` (con `billing.manage`) y `/plataforma/cobro-qr` (superadmin).
  `ConnectSipAccount` pide un token antes de guardar: si SIP las rechaza, la cuenta anterior sigue. Se cargan
  enteras y no vuelven a la pantalla. `TestPaymentAccount` prueba la activa y `DisablePaymentAccount` la
  desactiva sin borrarla. Ninguna de las tres genera cobros.
- **Pagar expensas por QR (W1):** `Billing\Actions\StartQrPayment`. Como un abono cubre siempre lo más
  antiguo, se elige hasta qué cargo pagar (`Support\PayableCharges`) y entran los anteriores. Un QR
  nuevo cancela el que la misma persona tenía para esa unidad. `Listeners\RegisterQrPayment` registra el
  abono (`payments.payment_intent_id`, único). La pantalla del QR es de Payments: cada módulo describe su
  cobro en `PaymentPurposes`. Con cuenta de cobro activa no se muestra el QR propio (bloque U). Los botones
  del simulador los ve quien generó el QR.
- **Pagos por QR en revisión (W2, W3):** `PaymentNeedsReview` avisa a quienes cobran. En Abonos → Pagos por
  QR se aplican a una unidad (`ApplyReviewedPayment`, por lo que entró de verdad) o se marcan para devolver
  y después se confirma la devolución, que se hace desde el banco. Lo devuelto no pasa por el libro: nunca
  fue un abono. El cobro sigue en `mismatch` y la decisión va en `resolution`. La conciliación por día
  (`SummarizeIntents`) pone cada pago en el día que entró, en la hora del condominio.
- **Responsable de la administradora (X1):** `organization_managers`. Ve el plan, los cobros y los pagos en
  "Plan y pagos" (`mi-administradora`), también si está suspendida. No da acceso a ningún condominio: eso
  sigue siendo la membresía. Lo carga el superadmin en la ficha de la administradora.
- **Pagar el plan por QR (X2):** `StartSubscriptionPayment` cobra todo el saldo con la cuenta de la
  **plataforma** (`platform: true`), nunca con la de un condominio. `RegisterQrSubscriptionPayment` registra
  el pago (`subscription_payments.payment_intent_id`, único) y no reactiva a una suspendida. Lo que no calza
  lo resuelve el superadmin en Facturación. Un cobro de la plataforma entra a las rutas como `{platformIntent}`.
- **Registro de una administradora (X3):** `/registro`, sin sesión y con límite de intentos.
  `RegisterOrganization` crea la cuenta, la administradora en `pending`, su responsable y el cobro del primer
  mes (vence a los 7 días). Hasta el alta (`ActivateOrganization`) nadie entra a sus condominios. El primer mes
  se paga por QR (X2) o por transferencia con comprobante (`subscription_receipts`), que el superadmin aprueba
  o rechaza en Facturación. La cuenta para transferir sale de `config/platform.php`.
- **Solicitudes de registro (X4):** `/plataforma/solicitudes`, para el superadmin. El alta (`ActivateOrganization`)
  le avisa por correo al responsable. `RejectOrganization` deja la administradora en `rejected` con un motivo,
  anula sus cobros y rechaza los comprobantes sin revisar; lo pagado queda a favor, para devolverlo. Una
  rechazada no se activa ni recibe comprobantes. `plataforma:vencer-solicitudes` (diario, 07:00 La Paz)
  rechaza las que pasaron el vencimiento del primer mes sin pago, comprobante ni QR abierto; sin
  `rejected_by`, la rechazó el sistema.
- **Primeros pasos (X5):** `/mi-administradora/{id}/primeros-pasos` es el manual de la administradora nueva
  (`docs/guia-administradora.md`); marca lo hecho con sus datos. Con el alta, quien responde por ella crea sus
  condominios (`OrganizationPolicy::createCondominium`: activa y responsable), queda como administrador y entra
  al nuevo. El correo de alta lleva a esta página.
- **Cambio de plan (X6):** quien responde por una administradora activa pide otro plan en Plan y pagos
  (`SchedulePlanChange`); queda en `next_plan_id`/`next_plan_from` y rige el 1.º del mes siguiente. No baja a un
  plan con menos viviendas de las que tiene. Lo aplican `plataforma:aplicar-cambios-de-plan` (diario, 00:10 La
  Paz) y la generación de cobros de ese mes, que cobra con `Organization::planFor()`. Si el superadmin cambia
  el plan en la ficha, rige ya y descarta el pedido.
- **Áreas comunes (RS1):** módulo `Reservations`. `Amenity` lleva sus reglas en la misma fila: días ISO,
  horario en la hora del condominio (los dos null es todo el día, sin cruzar la medianoche), duración
  mínima y máxima en minutos, anticipación mínima en horas y máxima en días, límite por vivienda por mes y
  si requiere aprobación; la base vuelve a exigir cada regla. La foto va al disco privado
  (`AmenityPhotos`) y se sirve con `can:view`, que incluye a propietarios e inquilinos. Permisos
  `reservations.manage` (administración), `reservations.view` (directorio) y `reservations.request`
  (residentes). Backlog en `18-reservas-backlog.md`.
- **Reservas y bloqueos (RS2):** `Reservation` en `[starts_at, ends_at)`; pendiente y aprobada ocupan el
  horario y la base no deja dos que se pisen en la misma área (`reservations_no_overlap`, exclusión con
  `btree_gist`); la violación (`23P01`) se responde como "Ese horario ya no está disponible". Las reglas del
  área están en `Support\ReservationRules::violations()`: a la administración no le aplica la anticipación
  ni el límite mensual. `CreateReservation` bloquea la fila del área mientras cuenta. `AmenityBlock`
  impide reservar encima; al crearlo sobre reservas ya hechas avisa cuántas toca y no las anula. Al
  frente van día y horas ya en la hora del condominio (`PresentReservation`).
- **Calendario y lista (RS3):** `/condominio/reservas/calendario?area=&vista=day|week|month&fecha=`.
  `BuildReservationCalendar` arma la grilla (semana de lunes a domingo; el mes completa semanas) y corta
  cada reserva o bloqueo por día en la hora del condominio ("24:00" = medianoche); el frente solo
  dibuja. Las horas visibles salen del horario del área y se amplían si una reserva cae afuera; los
  bloqueos se recortan. `/condominio/reservas` es la lista con `Listing`: estado (por defecto, próximas),
  área, vivienda, días desde y hasta, y búsqueda en la nota.
- **Pedidos de residentes (RS4):** `/condominio/mis-reservas` (`can:request`: permiso
  `reservations.request` y vivienda vigente según `ListResidentUnits`). El residente pide para una vivienda
  suya con todas las reglas; si el área requiere aprobación queda `pending` y ocupa el horario. Ve lo
  ocupado del día sin vivienda ni nota, y cancela lo que pidió (`cancelOwn`). La administración aprueba
  (no si el horario ya empezó) o rechaza con motivo (`DecideReservation`). `by_administration` dice quién
  la hizo. Avisos (`ReservationNotices`, tipo `reservations`, correo y push): pedido nuevo a la
  administración; aprobada, rechazada o cancelada por la administración a quien la pidió; cancelada por
  el residente a la administración. Lo que reservó la administración no avisa.
- **API (RS5):** `GET /api/v1/amenities` (foto por URL firmada de 10 minutos, `SignedPhotoController`),
  `GET /amenities/{id}/availability?date=` (`BusySlots`: lo ocupado sin datos ajenos), `GET /reservations?scope=`,
  `POST /reservations` y `DELETE /reservations/{id}`. Mismos permisos y reglas que "Mis reservas".
- **Reservas pagas (RP1, RES-08):** el área tiene `price`, `booking_amount` (la parte que confirma),
  `deposit`, `balance_due_days` y `refund_notice_days`, en centavos y días; la reserva los copia al
  crearse. En un área que se cobra (`charges()`), lo que quedaría aprobado queda `awaiting_payment`,
  que ocupa el horario y no vence; la administración lo pasa a aprobado con `ConfirmReservationPayment`
  (`payment_confirmed_by/at`). Si el uso es gratis y hay garantía, confirma la garantía
  (`amountToConfirm()`). Avisos: reserva esperando pago a la administración, aprobada con lo que falta y
  pago confirmado a quien la pidió. La administración puede reservar sin cobro (asambleas): queda
  aprobada con los montos en 0 y `no_charge`; para un residente el campo no cuenta.
- **Cargos de reservas (RP2):** al quedar `awaiting_payment`, `ReservationCharges` crea los cargos en la
  cuenta de la vivienda con `CreateCharge`: reserva y saldo en `RESER` (ingreso), garantía en `GARAN`
  (tipo nuevo `custody`, en custodia: se carga pero no es ingreso ni lleva multas). Las dos cuentas se
  crean al usarse (`EnsureSystemAccounts::onDemand`). Billing emite `ChargePaid` (después del commit)
  y `ConfirmPaidReservation` aprueba la reserva cuyo `booking_charge_id` se pagó. Los abonos siguen
  cubriendo primero lo más viejo; por eso, con deuda vencida (`HasOverdueDebt`) el residente no
  reserva áreas que se cobran. Al cancelar se anulan los cargos sin pagar.
- **Cancelar con pagos (RP3):** `ReservationCharges::outcome()` dice cuánto se devuelve y cuánto se
  retiene; `settle()` lo aplica con `Billing\Actions\ReleaseChargePayments`, que anula un cargo pagado:
  revierte su débito, borra sus `PaymentAllocation` y deja lo pagado a favor de la vivienda (EXPEN).
  Si el residente cancela una reserva confirmada con menos de `refund_notice_days` de anticipación,
  el cargo de la reserva queda pagado para el condominio; saldo y garantía se devuelven siempre, y si
  cancela la administración se devuelve todo. La reserva guarda `refunded_amount` y `kept_amount`; el
  dinero se devuelve con un reintegro desde el abono (`RegisterRefund`). Mientras tanto, ese saldo a
  favor cubre los próximos cargos.
- **Cierre de la garantía (RP4):** después del uso, `CloseReservationDeposit` la cierra entera: devuelta
  (`ReleaseChargePayments`, queda a favor para el reintegro; si no estaba pagada, se anula el cargo) o
  retenida (solo pagada entera y con motivo; el cargo queda pagado en `GARAN`). Guarda
  `deposit_outcome` (`DepositOutcome`), `deposit_note`, `deposit_closed_by` y `deposit_closed_at`, y
  avisa a quien la pidió. La lista de la administración filtra "Garantías por cerrar"
  (`scopeDepositPending`). La API suma `charges` (cada cargo con lo pagado) y `deposit_outcome`.
- **Recordatorios (RES-09):** `reservas:recordar`, cada día a las 08:00 de La Paz, corre
  `SendReservationReminders` por condominio: el uso de mañana (aprobadas y esperando pago, con lo que
  falta pagar; si espera pago, también a la administración) y el saldo o la garantía sin pagar que vencen
  hoy o mañana. Una vez por reserva (`reminded_at`, `payment_reminded_at`); lo reservado por la
  administración no avisa. Son avisos del tipo Reservas, que cada uno puede apagar.
- **Fechas:** `timestampsTz()` y `timestampTz()` (timestamptz). La app corre en UTC y se muestra
  en la zona del condominio.
- **Dinero:** enteros en unidad menor (centavos) con su moneda.
- **Textos:** siempre con `__()`. El idioma es `es` (`lang/es` y `lang/es.json`, de laravel-lang);
  los textos propios son la clave. En el frente, fechas, números y dinero con
  `resources/js/lib/format.ts` (es-BO; `formatMoney(836000)` → `Bs. 8.360,00`); un test impide
  `toLocale…` o `Intl` sueltos.
- **Código:** `declare(strict_types=1);` en todos los archivos.
- **Jobs:** los que tocan datos de un condominio extienden `App\Shared\Jobs\TenantAwareJob` y se
  despachan con `->forTenant($id)`; sin condominio fallan cerrado. Pasar ids o modelos sin
  relaciones cargadas.
- **Comandos y tareas por condominio:** recorrer con `RunForEachCondominium` (solo administradoras
  activas, cada uno con su contexto). Ejemplo: `php artisan condominios:resumen`.
- **Correlativos** (tareas, recibos): `App\Shared\Tenancy\Sequences::next('clave')`, nunca el `id`.
  Su prueba de concurrencia está en `tests/Concurrency/`.
- **Menú** (D1): cada módulo registra sus ítems en su provider con
  `Navigation::add(new NavigationItem(sección, título, ruta, ícono))` (secciones: `general`,
  `condominium`, `administration`, `platform`). Un ítem aparece solo si su ruta deja entrar al
  usuario (mismo `can:` y condominio activo). El ícono se mapea en `resources/js/lib/nav-icons.ts`.
- **Panel** (RE1): cada módulo registra sus indicadores en su provider con
  `Dashboard::register(autorizar, fn () => [new Indicator(...)])`; `autorizar` recibe al usuario
  y usa la misma habilidad del listado al que lleva el indicador (`href`). Grupos: `money`
  (Cobranza), `today` (Hoy) y `pending` (Pendientes); `order` ordena entre módulos. Las consultas
  corren en el condominio activo y toman "hoy" y "este mes" de `DescribeActiveCondominium`. El
  resumen por condominio (`Reports\Http\Controllers\DashboardController`) repite los mismos
  indicadores en cada condominio del usuario, con `TenantContext::run`, y llega diferido.
- **Listados** (C8): en el controlador `App\Shared\Http\Listing::fromRequest($request, [clave => columna])`
  lee `q`, `sort`, `direction` y `per_page` (10/25/50/100); `search()`, `sort()` y `paginate()`
  sobre la query y `filters()` para la página. Solo se ordena por las claves declaradas. En el
  frente, `components/data-table.tsx` (`DataTable` y `useListing` para filtros extra).
- **Importación de viviendas** (C5/C6): columnas en `Tenancy/Support/UnitImportColumns` (de ahí
  salen la plantilla, el lector y el reporte de errores). Cada fila se importa en su propia
  transacción; la clave es el código de vivienda y, dentro de ella, el correo del residente.
  Excel con `maatwebsite/excel` (exportaciones en `Tenancy/Exports`).
- **Otras importaciones** (E2 cuentas; F4 consumos): lo común está en `App\Shared\Import`
  (`SpreadsheetReader` lee la planilla, `Cells` interpreta las celdas, `DataSheet` arma la plantilla
  y el reporte, `ImportErrorReport` guarda las filas con error una hora para quien importó) y
  `App\Shared\Http\ImportFileRequest` valida el archivo. Cada módulo define sus columnas en un
  `…ImportColumns` y su Action de importación. En el frente, `components/import/`.
- **Auditoría** (C9): los modelos de negocio usan el trait `App\Shared\Audit\Audited` y definen
  `auditType()` y `auditLabel()`; se registran alta, cambio y baja de los campos asignables, con
  autor y condominio. Campos sensibles: `protected array $auditExcept = [...]`. Lo que no dispara
  eventos de Eloquent (roles, por ejemplo) se registra con `activity('audit')` (ver
  `Tenancy/Support/RoleAudit`). Se lee con `Activity::query()->inActiveCondominium()`; la página
  es `/condominio/auditoria` (permiso `audit.view`).

Las reglas de capas las verifica `tests/Feature/Architecture/ModulesArchTest.php` y las de
tenancy `TenancyArchTest.php`.

## API móvil (`/api/v1`)

- Rutas en `routes/api.php`; controladores en `app/Http/Controllers/Api/V1` y respuestas con
  API Resources (`app/Http/Resources/Api/V1`), nunca modelos.
- Sesión con Sanctum: `POST auth/login` (email, contraseña, `device_name`) da un token por
  dispositivo que vence a los `API_DEVICE_TOKEN_DAYS` días (90); `auth/logout` y `auth/logout-all`.
  Cuentas sin verificar o con verificación en dos pasos no entran por la API (todavía).
- `GET me`: el usuario y sus condominios con roles y viviendas (`DescribeMemberships`).
- Errores con un solo formato (`App\Http\Api\ApiErrorRenderer`):
  `{"error": {"code", "message", "fields"?, "request_id"}}`. Para un código propio,
  `throw new ApiException(403, 'codigo', __('…'))`. Cada respuesta lleva `X-Request-Id`.
- Límites: login 10/min por IP y 5/min por cuenta; el resto 120/min por usuario.
- **Condominio en la API** (D4): las rutas de un módulo van en su `Http/api.php` (el provider les
  pone `api/v1`, `auth:sanctum`, `throttle:api` y `condominium.api`). La app manda
  `X-Condominium-Id`; sin membresía utilizable ahí, 403. Como en la web, toda ruta lleva `can:` y
  los modelos de la ruta se resuelven dentro de ese condominio. Listados por cursor
  (`?cursor=&limit=`, `meta.next_cursor`). Ejemplo: `GET /api/v1/units`. Plantilla de pruebas:
  `tests/Feature/Api/CondominiumContextTest.php`.
- **Cobranza del residente (I1):** `units/{id}/statement` (y `/pdf`), `charges`, `payments`,
  `payments/{id}/receipt`, `payment-requests` (GET y POST multipart) y `bank-account`. Solo las
  unidades donde el usuario es residente vigente (`Billing\Policies\ResidentAccessPolicy`). Los
  PDF salen por URL firmada que vence a los 10 minutos (`SignedDocumentController`): la API la da
  después de verificar el permiso y la descarga no pide token. Montos como `{amount, currency}`.
- **Comunicados (I2):** `announcements` (los publicados que le llegan, con `read`) y
  `announcements/{id}` (con el texto; lo marca leído).
- **Documentos (I3):** `documents` (`?category=`) y `documents/{id}/download` (URL firmada que vence
  a los 10 minutos, como los PDF de cobranza).
- **Preferencias de aviso (J2):** `GET/PUT notification-preferences` (sin `X-Condominium-Id`: son
  de la cuenta). El PUT lleva solo los tipos que cambian; `push_enabled` y `has_devices` dicen si el
  push puede llegar.

## Agregar un módulo

1. Crear la carpeta con su `<Modulo>ServiceProvider` y registrarlo en `bootstrap/providers.php`.
2. Cada modelo de negocio: columna `condominium_id`, trait `BelongsToCondominium` y un test de
   aislamiento entre condominios por HTTP (B8): con los ids del otro condominio, listar no los
   muestra y abrir, editar o borrar da 404. Plantilla: `tests/Feature/Modules/Tenancy/UnitsIsolationTest.php`.
3. Rutas anidadas (`{unit}/residentes/{resident}`) con `scopeBindings()`.
4. Listados con `Listing` + `DataTable`, los modelos con `Audited` y sus pantallas en el menú.
5. Tests en `tests/Feature/Modules/<Modulo>/`.
