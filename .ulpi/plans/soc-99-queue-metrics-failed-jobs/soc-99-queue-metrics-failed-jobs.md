# Plan: SOC-99: Cola y trabajos fallidos en el panel

Issue: [SOC-99](https://linear.app/social-hub-ang/issue/SOC-99/feature-show-queue-metrics-and-failed-jobs-with-retry-in-the-admin) (subtarea de SOC-96) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Una página nueva «Cola» en el grupo Administración muestra el estado de la cola sin salir del panel: si Horizon está activo, trabajos pendientes y espera por cola, trabajos por minuto con su gráfica y los fallidos de las últimas 24 horas. Debajo, la tabla de trabajos fallidos de `failed_jobs` con filtros, que abre un detalle por trabajo con datos seguros del payload y el error. Los operadores pueden reintentar o descartar uno o varios, con confirmación y auditoría. El escritorio avisa en «Requiere atención» cuando hay fallidos o esperas largas, y los fallidos de más de 30 días se podan cada día.

Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint, Rector (clear-cache, dry, apply), PHPStan sobre `app/Modules/Admin` (y `app/Modules/ActivityLog` en TASK-003) y la prueba de la tarea; al final `composer test` y `composer doctor`.

## Scope Challenge

- Modo EXPANSION y revisión claude, confirmados por el usuario: el alcance de SOC-99 más reintentar y descartar varios a la vez, la gráfica de trabajos por minuto, la tabla de colas, el enlace a `/horizon` y la poda diaria de fallidos.
- Fuente de los fallidos: la tabla `failed_jobs` de Laravel, elegida por el usuario frente al repositorio de Horizon; funciona con cualquier conexión de cola y conserva los fallos hasta la poda.
- Presentación: página Cola con una página de detalle por trabajo fallido, elegida por el usuario.
- Payload: solo datos seguros (clase, cola, conexión, intentos, límites y error), elegido por el usuario; nunca las propiedades serializadas del trabajo.
- Ya existe: Horizon instalado con su `horizon:snapshot` cada 5 minutos, el check `HorizonCheck`, la puerta `viewHorizon`, los permisos de monitoreo, `ActivityLogger` y los patrones de Tareas programadas y SOC-98. Es nuevo: modelo, tres servicios, la página, su detalle, tres widgets, las acciones y la poda.

## Prerequisites

- SOC-98 fusionado en `main`.
- La tabla `failed_jobs` (`database/migrations/0001_01_01_000002_create_jobs_table.php`) con el driver `database-uuids`.
- Horizon con Redis en producción (`QUEUE_CONNECTION=redis`); en pruebas la cola es `sync` y los repositorios de Horizon se reemplazan por falsos.
- Rama `soc-99-feature-show-queue-metrics-and-failed-jobs-with-retry`, creada desde `main` con GitButler.

## Non-Goals

- Reemplazar el dashboard de Horizon: trabajos recientes, completados, etiquetas y lotes siguen en `/horizon`.
- Pausar, reanudar o reiniciar Horizon o sus supervisores desde el panel.
- Mostrar o editar las propiedades serializadas de un trabajo.
- Incidentes y avisos de la cola (SOC-100) y reportes (SOC-101).

## Contracts

- Lectura: `QueueMetrics` (TASK-005) es la única que habla con Horizon; `FailedJob` (TASK-001) la única con `failed_jobs`; `FailedJobPayloadReader` (TASK-002) la única que abre un payload. Los widgets y páginas no leen Redis ni el payload por su cuenta.
- Escritura: solo `FailedJobManager` (TASK-004) reintenta o descarta, con `queue:retry` y `queue:forget`, exige `admin.monitoring.runChecks` y audita cada trabajo con `uuid`, clase y cola.
- Rutas: `QueueMonitor` en `/admin/queue` y `ViewFailedJob` en `/admin/queue/failed/{uuid}`, sin navegación; 404 para un `uuid` inválido o inexistente; el `uuid` es `#[Locked]`.
- Sin Horizon: si Redis o Horizon no responden, `QueueMetrics` devuelve `available = false`; las tarjetas, la tabla de colas, la gráfica y el escritorio lo dicen y la lista de fallidos sigue funcionando.
- Registro: Filament descubre la página y su detalle en `Filament/Pages/`; la página monta sus widgets (TASK-012); `AdminServiceProvider` programa la poda (TASK-015); los eventos de auditoría viven en el módulo ActivityLog (TASK-003).

## Existing Code Leverage

- Tareas programadas: `ScheduledTasks` y `ScheduledTasksTable` (página con tabla), `ScheduledTasksOverview` y el parcial `widgets/partials/indicator-card`, `RunScheduledTaskNowAction` (acción con confirmación y aviso) y `ScheduledTaskRunner` (Artisan más auditoría).
- SOC-98: `ViewHealthCheck` (detalle con `#[Locked]` y 404), `HasDashboardHeadingIcon` y los gráficos de detalle.
- Horizon: `MasterSupervisorRepository`, `WorkloadRepository`, `MetricsRepository` y `config('horizon.waits')`; la puerta `viewHorizon` de `App\Providers\HorizonServiceProvider`.
- `NeedsAttentionWidget` y su vista, con una sección por permiso.
- `ActivityLogger` y `ActivityLogAdminEvent`, como en `ScheduledTaskRunner`.

## Tasks

### TASK-001: Modelo de solo lectura de los trabajos fallidos

`Models/FailedJob` sobre la tabla `failed_jobs` de Laravel (`config('queue.failed.table')`), sin timestamps, con `failed_at` como fecha inmutable. Expone `jobName()` (el `displayName` del payload, o `null`; la interfaz muestra «desconocido»), `decodedPayload()`, `queueName()`, `exceptionMessage()` (solo la primera línea del error) y el scope `failedSince(CarbonInterface $since)`. No se escribe desde la app: Laravel guarda los fallos y `queue:retry` y `queue:forget` los quitan. Incluye `Database/Factories/FailedJobFactory` (pedida por `AddHasFactoryToModelsRector`) con un payload realista y el estado `forJob(string $class, string $queue)`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Models/FailedJob.php`
- `app/Modules/Admin/Database/Factories/FailedJobFactory.php`
- `app/Modules/Admin/Tests/Models/FailedJobTest.php`

**Acceptance Criteria:**

- Un fallo de `RunDatabaseBackup` en la cola `default` devuelve ese nombre, esa cola y la primera línea de su error, sin la traza.
- `failedSince()` deja fuera los fallos anteriores a la fecha dada.
- Borde: un payload que no es JSON o no trae `displayName` da `jobName()` = `null`, sin errores.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/FailedJobTest.php`

### TASK-002: Datos seguros del payload de un trabajo fallido

`Services/FailedJobPayloadReader::read(FailedJob $failedJob): FailedJobDetailsData` saca del payload solo datos seguros: clase (`displayName` y `job`), cola, conexión, `uuid`, intentos (`attempts`), `maxTries`, `maxExceptions`, `timeout`, `retryUntil`, `backoff` y cuándo se encoló (`pushedAt`). Nunca lee `data.command` ni ninguna otra propiedad del trabajo serializado. `Data/FailedJobDetailsData` (spatie/laravel-data) con esos campos, todos opcionales menos la cola.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/FailedJobPayloadReader.php`
- `app/Modules/Admin/Data/FailedJobDetailsData.php`
- `app/Modules/Admin/Tests/Services/FailedJobPayloadReaderTest.php`

**Acceptance Criteria:**

- Un payload con `maxTries` 3, `timeout` 120 y `attempts` 3 devuelve esos valores, la clase y la cola.
- Un payload con un correo y un token dentro de `data.command` no deja ni el correo ni el token en ningún campo de los datos devueltos.
- Borde: un payload sin `maxTries` ni `timeout`, o que no es JSON, devuelve esos campos y la clase en `null`, sin errores.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/FailedJobPayloadReaderTest.php`

### TASK-003: Eventos de auditoría para reintentar y descartar

Dos casos nuevos en `ActivityLogAdminEvent`: `FailedJobRetried` (`admin.failed_job_retried`) y `FailedJobForgotten` (`admin.failed_job_forgotten`), con sus nombres en `lang/{en,es}/admin/activity-log.php`. Las pruebas que ya recorren todos los eventos (contrato, catálogo y privacidad del módulo ActivityLog) los cubren; la de privacidad exige que un servicio registre cada evento, así que esta tarea se implementa y valida junto con TASK-004. También agrega los dos eventos a `ActivityLogEventCatalogTest`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php`
- `lang/en/admin/activity-log.php`
- `lang/es/admin/activity-log.php`

**Acceptance Criteria:**

- El catálogo encuentra los dos eventos y los nombra en inglés y en español.
- Borde: siguen pasando las pruebas de contrato, catálogo y privacidad de ActivityLog con los casos nuevos.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests app/Modules/Admin/Tests/Services/FailedJobManagerTest.php`

### TASK-004: Reintentar y descartar trabajos fallidos con auditoría

`Services/FailedJobManager`: `retry(User $user, list<string> $uuids): int` y `forget(User $user, list<string> $uuids): int`. Exige `admin.monitoring.runChecks` (`AuthorizationException` si falta), corre `queue:retry` o `queue:forget` por cada `uuid` que existe, ignora los que ya no están y devuelve cuántos procesó. Cada trabajo queda en la auditoría con el evento de TASK-003, su `uuid`, su clase y su cola, nunca el payload.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003

**writeScope:**

- `app/Modules/Admin/Services/FailedJobManager.php`
- `app/Modules/Admin/Tests/Services/FailedJobManagerTest.php`

**Acceptance Criteria:**

- Reintentar dos fallos los saca de `failed_jobs`, los vuelve a encolar (`Queue::fake()`) y deja dos entradas `admin.failed_job_retried` con clase y cola.
- Descartar un fallo lo borra sin encolarlo y deja una entrada `admin.failed_job_forgotten`.
- Borde: un lector de monitoreo recibe `AuthorizationException` y no cambia nada; un `uuid` que ya no existe se ignora y no se audita.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/FailedJobManagerTest.php`

### TASK-005: Métricas de la cola leídas de Horizon

`Services/QueueMetrics::current(): QueueMetricsData` lee los repositorios de Horizon: estado (`running`, `paused` o `inactive`, de `MasterSupervisorRepository`), por cola los pendientes, la espera en segundos y los procesos (`WorkloadRepository`), trabajos por minuto (`MetricsRepository::jobsProcessedPerMinute()`), la cola con más espera y si pasa su límite de `config('horizon.waits')` (60 s por defecto), y los fallidos de las últimas 24 horas (`FailedJob`, TASK-001). `throughputSeries(): list<{at, jobsPerMinute}>` arma la serie de las instantáneas de `horizon:snapshot`. Si Redis no responde, devuelve los datos con `available = false` y solo los fallidos, y reporta el error una vez. `Data/QueueMetricsData` con esos campos; cada cola es un arreglo tipado (`name`, `pending`, `waitSeconds`, `processes`, `waitLimitSeconds`, `exceedsWaitLimit`) y `hasLongWait()` dice si alguna pasa su límite. Un límite de 0 en `horizon.waits` desactiva el aviso de esa cola, como en Horizon.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/QueueMetrics.php`
- `app/Modules/Admin/Data/QueueMetricsData.php`
- `app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

**Acceptance Criteria:**

- Con repositorios falsos (una cola con 12 pendientes y 90 s de espera, Horizon activo), devuelve `running`, 12 pendientes y la cola marcada por pasar su límite de 60 s.
- Cuenta solo los fallidos de las últimas 24 horas.
- Borde: si un repositorio lanza una excepción de conexión, devuelve `available = false` con los fallidos contados y sin romper; sin supervisores, el estado es `inactive`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

### TASK-006: Textos de la página Cola (inglés y español)

Sección `queue` en `lang/{en,es}/admin/monitoring.php`: título y menú, estados de Horizon, tarjetas, columnas y filtros de la tabla de fallidos, el detalle (datos del trabajo, error, traza), acciones con su confirmación y su aviso (uno y varios), la gráfica, la tabla de colas, el aviso de Horizon no disponible, el enlace a `/horizon` y la sección `needs_attention.queue` de «Requiere atención», que va en `lang/{en,es}/admin/dashboard.php` junto a las demás secciones del escritorio. También el nombre y la descripción de la tarea programada `failed-jobs-prune` en `scheduled_tasks.tasks` y `detail.descriptions`. Las pruebas de paridad y de textos fijos ya existentes lo cubren.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`
- `lang/en/admin/dashboard.php`
- `lang/es/admin/dashboard.php`

**Acceptance Criteria:**

- Cada clave nueva existe en los dos idiomas y los plurales («1 trabajo», «3 trabajos») usan `trans_choice`.
- Borde: siguen pasando las pruebas de paridad, de textos fijos y de descripción de cada tarea programada.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-007: Página Cola con la tabla de trabajos fallidos

`Filament/Pages/Queue/QueueMonitor` (`/admin/queue`) en el grupo Administración, después de Tareas programadas; `admin.monitoring.view` la abre. Usa `Tables/FailedJobsTable` (como `ScheduledTasksTable`): clase del trabajo, cola, conexión, cuándo falló (y hace cuánto) y la primera línea del error, del más nuevo al más viejo, paginada, con búsqueda por clase y filtros por cola, clase y período (24 h, 7 días, todo). En el encabezado, «Abrir Horizon» solo si la puerta `viewHorizon` deja pasar al administrador. Vista `queue/queue-monitor.blade.php`. La búsqueda y el filtro por clase leen solo `payload->displayName`, nunca el trabajo serializado. Agrega `Pages/Queue` y `UI/Views/filament/queue` a las rutas que revisa `AdminHardcodedTextTest`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`
- `app/Modules/Admin/Filament/Pages/Queue/Tables/FailedJobsTable.php`
- `app/Modules/Admin/UI/Views/filament/queue/queue-monitor.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

**Acceptance Criteria:**

- Un lector de monitoreo ve la página en el menú y la tabla con clase, cola y la primera línea del error; los filtros por cola y período reducen la lista.
- Sin `admin.monitoring.view` la página responde 403 y no aparece en el menú.
- Borde: sin fallos, la tabla muestra su estado vacío; «Abrir Horizon» solo aparece para un correo de `HORIZON_ALLOWED_EMAILS`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-008: Reintentar y descartar desde la tabla, uno o varios

`Actions/RetryFailedJobAction` y `Actions/ForgetFailedJobAction`, cada una con su versión de fila y su versión masiva, con confirmación, que llaman a `FailedJobManager` (TASK-004) y avisan cuántos procesaron. Solo las ve quien tiene `admin.monitoring.runChecks`. `FailedJobsTable` las agrega a cada fila y como acciones masivas. Agrega la clave `queue.not_allowed` en `lang/{en,es}/admin/monitoring.php` para el aviso de falta de permiso.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-007

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/Actions/RetryFailedJobAction.php`
- `app/Modules/Admin/Filament/Pages/Queue/Actions/ForgetFailedJobAction.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/FailedJobActionsTest.php`
- `app/Modules/Admin/Filament/Pages/Queue/Tables/FailedJobsTable.php`

**Acceptance Criteria:**

- Un operador reintenta un fallo desde su fila: sale de la tabla, se vuelve a encolar y ve «Se reintentó 1 trabajo».
- Un operador selecciona tres fallos y los descarta de una vez: la tabla queda sin ellos y hay tres entradas en la auditoría.
- Borde: un lector de monitoreo no ve las acciones de fila ni las masivas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/FailedJobActionsTest.php`

### TASK-009: Tarjetas de la cola

`Queue/Widgets/QueueOverview` (no lazy, como `ScheduledTasksOverview`) con el parcial `widgets/partials/indicator-card`: estado de Horizon, trabajos pendientes, la espera más larga con su cola (ámbar si pasa su límite), trabajos por minuto y fallidos de las últimas 24 horas (rojo si hay). Si Horizon no está disponible, las tarjetas de Horizon muestran «No disponible» y la de fallidos sigue funcionando. Vista `queue/queue-overview.blade.php`. Agrega las claves `queue.overview.pending.queues` y `queue.overview.throughput.footer` en `lang/{en,es}/admin/monitoring.php`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005, TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php`
- `app/Modules/Admin/UI/Views/filament/queue/queue-overview.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`

**Acceptance Criteria:**

- Con métricas falsas (activo, 12 pendientes, 90 s en `default`, 40 por minuto, 2 fallidos) muestra esos valores y marca la espera y los fallidos.
- Borde: con Horizon no disponible muestra «No disponible» en sus tarjetas y los fallidos igual.
- Sin `admin.monitoring.view` el widget no se ve.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`

### TASK-010: Tabla de colas con pendientes, espera y procesos

Expansión. `Queue/Widgets/QueueWorkloadTable`: una fila por cola de `QueueMetricsData` (nombre, pendientes, espera, procesos) con la espera en ámbar cuando pasa su límite de `horizon.waits`. Tabla de Filament sobre registros que no son modelos (`records()`), sin paginación. Al implementar se agregó la clave `admin/monitoring.queue.whole_minutes` para mostrar «1 min» en vez de «1 min 0 s».

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-005, TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

**Acceptance Criteria:**

- Con dos colas falsas muestra las dos filas con sus pendientes, espera y procesos.
- Borde: sin colas o con Horizon no disponible muestra el estado vacío con el aviso de Horizon.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

### TASK-011: Gráfica de trabajos por minuto

Expansión. `Queue/Widgets/QueueThroughputChart` (`ChartWidget` de líneas, con `HasDashboardHeadingIcon`): trabajos por minuto según las instantáneas de `horizon:snapshot` (cada 5 minutos, las que guarda Horizon), de `QueueMetrics::throughputSeries()`. Estado vacío sin instantáneas o con Horizon no disponible.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-005, TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueThroughputChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueThroughputChartTest.php`

**Acceptance Criteria:**

- Con tres instantáneas falsas la gráfica tiene tres puntos con su hora y su valor.
- Borde: sin instantáneas o con Horizon no disponible muestra su estado vacío.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueThroughputChartTest.php`

### TASK-012: Montar las tarjetas, la tabla de colas y la gráfica en la página

`QueueMonitor::getHeaderWidgets()` agrega, en orden, las tarjetas, la tabla de colas y la gráfica, sobre la tabla de fallidos.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-007, TASK-009, TASK-010, TASK-011

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

**Acceptance Criteria:**

- La página muestra las tarjetas, la tabla de colas, la gráfica y la tabla de fallidos, en ese orden.
- Borde: con Horizon no disponible la página carga igual, con el aviso en sus widgets y la tabla de fallidos completa.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-013: Página de detalle de un trabajo fallido

`Queue/Pages/ViewFailedJob` (`/admin/queue/failed/{job}`, por `uuid`) con su vista `queue/view-failed-job.blade.php`: los datos seguros de `FailedJobPayloadReader` (TASK-002), cuándo falló, el mensaje del error y la traza completa en un bloque plegable, todo escapado. En el encabezado, «Reintentar» y «Descartar» (TASK-008); después de cualquiera de las dos vuelve a la página Cola, porque el registro ya no existe. El `uuid` queda `#[Locked]`; uno que no es UUID o no existe responde 404. Cada fila de `FailedJobsTable` abre este detalle.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-008

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php`
- `app/Modules/Admin/UI/Views/filament/queue/view-failed-job.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`
- `app/Modules/Admin/Filament/Pages/Queue/Tables/FailedJobsTable.php`

**Acceptance Criteria:**

- El detalle muestra clase, cola, conexión, intentos, `maxTries`, `timeout`, cuándo falló y el error con su traza.
- Un payload con un correo y un token en `data.command` no los muestra en ninguna parte de la página.
- Borde: un `uuid` inexistente o que no es UUID responde 404; reintentar desde el detalle vuelve a la página Cola con el aviso.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

### TASK-014: La cola en «Requiere atención» del escritorio

`NeedsAttentionWidget` agrega una sección `queue` para `admin.monitoring.view`, con un enlace a la página Cola, cuando hay fallidos en las últimas 24 horas, una cola pasa su límite de espera o Horizon está inactivo. Lee `QueueMetrics` (TASK-005) y su vista `widgets/needs-attention.blade.php` la dibuja con el mismo estilo que las otras secciones.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-005, TASK-006, TASK-007

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php`
- `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php`
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

**Acceptance Criteria:**

- Con 2 fallidos en 24 horas la sección dice «2 trabajos fallidos» y enlaza a la página Cola.
- Sin fallidos, sin esperas largas y con Horizon activo la sección no aparece; sin `admin.monitoring.view` tampoco.
- Borde: con Horizon no disponible la sección lo dice, sin romper el escritorio, y la prueba de consultas del escritorio sigue pasando.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

### TASK-015: Podar los trabajos fallidos viejos cada día

Expansión. `AdminServiceProvider` programa `queue:prune-failed --hours=720` (30 días) todos los días a las 03:50, con `monitorName('failed-jobs-prune')` y `storeOutputInDb()`, para que `failed_jobs` no crezca sin límite. Los textos de la tarea están en TASK-006.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-006

**writeScope:**

- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

**Acceptance Criteria:**

- El schedule tiene `queue:prune-failed --hours=720` a las 03:50, monitoreado como `failed-jobs-prune` y guardando su salida.
- Borde: la tarea aparece en Tareas programadas con su nombre traducido, no con el comando.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

### TASK-016: Documentación y gates finales

`docs/architecture/modules/admin.md`: la página Cola (ruta, permisos, widgets, tabla de fallidos, acciones y auditoría), el detalle de un fallido y qué datos muestra (y cuáles nunca), los servicios `QueueMetrics`, `FailedJobPayloadReader` y `FailedJobManager`, qué pasa sin Horizon, la sección de «Requiere atención» y la poda de 30 días. El mapa de módulos de `CLAUDE.md`. Después `composer test` y, al final, `composer doctor`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-012, TASK-013, TASK-014, TASK-015

**writeScope:**

- `docs/architecture/modules/admin.md`
- `CLAUDE.md`

**Acceptance Criteria:**

- La sección de monitoreo describe la página Cola, el detalle, los servicios y la poda.
- Borde: la doc dice qué datos del payload nunca se muestran y qué ve el panel cuando Horizon o Redis no responden.
- `composer test` y `composer doctor` pasan sin fallos.

**validateCommand:** `composer test && composer doctor`

## Failure Modes

- Redis o Horizon caídos: `available = false`, avisos en los widgets y el escritorio, y la tabla de fallidos completa.
- Payload que no es JSON o sin claves esperadas: nombre `null` (la interfaz dice «desconocido») y campos vacíos, sin errores.
- Un fallo que otro administrador ya reintentó o descartó: se ignora, no se audita y el aviso cuenta solo los procesados.
- Reintentar un trabajo que vuelve a fallar: aparece como un fallido nuevo con otro `uuid`.
- `uuid` manipulado en la URL o desde el cliente: 404 o rechazo por propiedad bloqueada.
- Tabla `failed_jobs` muy grande: paginación, filtro por período y poda diaria de 30 días.

## Ship Cut

- Corte 0 (TASK-001…006): modelo, lectura segura, auditoría, servicios y textos, sin cambios visibles.
- Corte 1 (+ TASK-007, TASK-008): la página Cola con la tabla de fallidos y reintentar o descartar, uno o varios.
- Corte 2 (+ TASK-009, TASK-012, TASK-013): tarjetas de métricas y detalle de cada fallido.
- Corte 3 (+ TASK-010, TASK-011, TASK-014, TASK-015): tabla de colas, gráfica, «Requiere atención» y poda.
- Corte 4 (+ TASK-016): documentación y gates.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Datos y lectura segura | TASK-001, TASK-002 |
| Auditoría y acciones | TASK-003, TASK-004, TASK-008 |
| Métricas de Horizon | TASK-005 |
| Textos | TASK-006 |
| Página, detalle y widgets | TASK-007, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013 |
| Escritorio y programación | TASK-014, TASK-015 |
| Suite completa | TASK-016 |

## Execution Summary

- Tareas: 16
- Capa 0: TASK-001, TASK-003, TASK-006
- Capa 1: TASK-002, TASK-004, TASK-005, TASK-007, TASK-015
- Capa 2: TASK-008, TASK-009, TASK-010, TASK-011, TASK-014
- Capa 3: TASK-012, TASK-013
- Capa 4: TASK-016
- Ruta crítica: TASK-001 → TASK-004 → TASK-008 → TASK-013 → TASK-016

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | — |
| TASK-004 | TASK-001, TASK-003 |
| TASK-005 | TASK-001 |
| TASK-006 | — |
| TASK-007 | TASK-001, TASK-006 |
| TASK-008 | TASK-004, TASK-007 |
| TASK-009 | TASK-005, TASK-006 |
| TASK-010 | TASK-005, TASK-006 |
| TASK-011 | TASK-005, TASK-006 |
| TASK-012 | TASK-007, TASK-009, TASK-010, TASK-011 |
| TASK-013 | TASK-002, TASK-008 |
| TASK-014 | TASK-005, TASK-006, TASK-007 |
| TASK-015 | TASK-006 |
| TASK-016 | TASK-012, TASK-013, TASK-014, TASK-015 |
