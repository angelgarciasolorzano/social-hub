# Plan: SOC-97: Página de detalle de cada tarea programada

Issue: [SOC-97](https://linear.app/social-hub-ang/issue/SOC-97/feature-add-a-scheduled-task-detail-page-with-kpis-charts-full-history) (subtarea de SOC-96) · Modo: **HOLD** · Revisión por defecto: **claude**

## Overview

Cada tarea programada tiene su propia página en `/admin/scheduled-tasks/{tarea}`, que se abre al hacer clic en la fila. Muestra qué hace la tarea, su estado, horario y próximas ejecuciones; tarjetas de indicadores de 7 y 30 días (éxito, duración promedio y p95, memoria, ejecuciones y fallos); gráficas de duración y de ejecuciones por día; el historial completo con filtros, quién ejecutó las manuales y la salida de cada comando; enlaces relacionados y «Ejecutar ahora». Un servicio nuevo, `ScheduledTaskStatistics`, calcula todos los números, y los comandos programados pasan a guardar su salida, recortada a un límite.

Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint, Rector (clear-cache, dry, apply), PHPStan sobre los archivos tocados y la prueba de la tarea; al final `composer test` y `composer doctor`.

## Scope Challenge

- Modo HOLD y revisión claude, confirmados por el usuario: exactamente el alcance de SOC-97 en Linear.
- La salida de `trusted-devices:purge` se incluye en la ruta de la nueva arquitectura (`app/Modules/Auth/`) y se hace en esta rama, a pedido del usuario; si choca con la rama de SOC-90, se pospone a la siguiente subtarea (TASK-014).
- Ya existe: `ScheduledTaskMonitor` (estado, próxima ejecución, duración), el panel lateral de historial, «Ejecutar ahora», el parcial de tarjetas y los `ChartWidget` del Escritorio. Es nuevo: la página, el servicio de indicadores, las gráficas, la tabla de historial y la salida guardada.
- Página propia (`Page` con parámetro de ruta) en lugar de un Resource: `MonitoredScheduledTask` es un modelo del paquete, sin policy ni recurso, y el resto de Monitoreo ya son páginas sueltas.

## Prerequisites

- SOC-95 fusionado (PR #93): `ScheduledTaskMonitor`, `ScheduledTaskRunner` con `meta.manual`, el parcial `indicator-card` y la página de Tareas programadas en `Pages/ScheduledTasks/`.
- Las tareas sincronizadas con `schedule-monitor:sync`.
- Para TASK-014: la ruta `app/Modules/Auth/Providers/AuthServiceProvider.php` de SOC-90 disponible en la rama.

## Non-Goals

- Detalle de los checks de salud (SOC-98), cola en el panel (SOC-99), incidentes y alertas (SOC-100) y exportar a PDF o Word (SOC-101).
- Cambiar qué tareas se pueden ejecutar a mano (`SAFE_TO_RUN` sigue igual).
- Migraciones o tablas nuevas: todo sale del historial de schedule-monitor.
- Reescribir el panel lateral de historial: queda como vista rápida.

## Contracts

- `ScheduledTaskStatistics` (TASK-003, TASK-004) es la única fuente de los indicadores y las series; las tarjetas y las gráficas no consultan el historial por su cuenta.
- `ScheduledTaskMonitor` sigue siendo la única fuente del estado y del horario; la página no recalcula nada.
- Ruta: `ViewScheduledTask::getUrl(['task' => $id])` → `/admin/scheduled-tasks/{id}`; la página no se registra en la navegación.
- Seguridad: la página y cada widget guardan el id de la tarea como propiedad `#[Locked]`, la vuelven a consultar y exigen `admin.monitoring.view`; «Ejecutar ahora» sigue pidiendo `admin.monitoring.runChecks` y `SAFE_TO_RUN`.
- Persistencia: el `meta` de los log items del paquete. Claves nuevas: `user_id` (TASK-001) y `output` (la escribe el paquete con `storeOutputInDb()`, recortada por TASK-013).
- Registro: Filament descubre la página en `Filament/Pages/`; los widgets los registra la página en TASK-012; el listener de recorte lo registra `AdminServiceProvider` en TASK-013.

## Existing Code Leverage

- `App\Modules\Admin\Services\ScheduledTaskMonitor`: `status()`, `nextRunAt()`, `isLate()`, `isSafeToRun()`, `recentRuns()`.
- `ScheduledTasksTable`: `taskLabel()`, `taskIcon()`, `schedule()`, `duration()`, `historyEntries()`.
- `UI/Views/filament/widgets/partials/indicator-card.blade.php` y `Filament/Concerns/DrawsTrendLines`.
- `Filament/Widgets/ContentActivityChart` como modelo de `ChartWidget`, con `HasDashboardHeadingIcon` y `BuildsChartDateRanges`.
- `Filament/Concerns/ReadsDashboardBackupSummary` para la fecha del último respaldo.
- `ScheduledTaskRunner` y la acción `runNowAction()` de la tabla.

## Tasks

### TASK-001: Guardar quién ejecutó una tarea a mano

`ScheduledTaskRunner::run()` agrega `user_id` (el id del administrador) al `meta` de la entrada manual que escribe en el historial, junto a `manual`, `runtime`, `memory` y `exit_code`. Hoy ese dato solo está en la auditoría; guardarlo en la entrada evita cruzar las dos tablas por fecha. Las entradas manuales viejas quedan sin `user_id`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskRunner.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php`

**Acceptance Criteria:**

- Una ejecución manual, correcta o fallida, guarda `meta.user_id` con el id del administrador.
- Borde: un usuario sin permiso no genera entrada en el historial ni `user_id` (sigue lanzando `AuthorizationException`).
- La auditoría `admin.scheduled_task_run_manually` no cambia.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php`

### TASK-002: Próximas ejecuciones de una tarea

`ScheduledTaskMonitor::nextRunsAt(MonitoredScheduledTask, int $count = 5)` devuelve las próximas fechas en la zona horaria de la aplicación, con la misma lectura del cron y la zona de la tarea que `nextRunAt()`. De paso se quita el docblock duplicado que quedó sobre `problemTaskCounts()` (el de `summary()` está repetido).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskMonitor.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`

**Acceptance Criteria:**

- Para `0 3 * * *` a las 2026-12-10 12:00 devuelve las 5 fechas desde 2026-12-11 03:00, en orden.
- Borde: una expresión cron inválida devuelve una lista vacía, sin excepción.
- `nextRunAt()` sigue devolviendo la primera de esas fechas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`

### TASK-003: Servicio de indicadores de una tarea por periodo

Nuevo `Services/ScheduledTaskStatistics` con `forPeriod(MonitoredScheduledTask, int $days): Data/ScheduledTaskPeriodStatisticsData` (spatie/laravel-data): ejecuciones, fallos, % de éxito (terminadas / (terminadas + fallidas)), duración promedio y p95, memoria promedio y máxima, y el último fallo (fecha y mensaje). Lee solo `monitored_scheduled_task_log_items` del periodo, incluye las ejecuciones manuales (igual que las tarjetas de SOC-95) y calcula el p95 sobre las duraciones del periodo. Es la única fuente de estos números: los widgets no consultan el historial por su cuenta.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskStatistics.php` (nuevo)
- `app/Modules/Admin/Data/ScheduledTaskPeriodStatisticsData.php` (nuevo)
- `app/Modules/Admin/Tests/Services/ScheduledTaskStatisticsTest.php` (nuevo)

**Acceptance Criteria:**

- Con 19 terminadas y 1 fallida en 7 días da 20 ejecuciones, 1 fallo y 95 % de éxito; las de hace 8 días no cuentan en 7 pero sí en 30.
- El p95 y la memoria máxima coinciden con un conjunto de duraciones conocido; las entradas `starting` y `skipped` no cuentan como ejecución.
- Borde: una tarea sin ejecuciones en el periodo da 0 ejecuciones y `null` en % de éxito, duraciones, memoria y último fallo, sin dividir por cero.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskStatisticsTest.php`

### TASK-004: Series de las gráficas de una tarea

`ScheduledTaskStatistics` suma `dailyRunCounts(task, int $days)` (por día: terminadas y fallidas, con los días sin ejecuciones en 0, en la zona horaria de la aplicación) y `runtimeSeries(task, int $days)` (fecha y duración de cada ejecución terminada, como máximo 200 puntos repartidos en el periodo para que `horizon:snapshot`, que corre cada 5 minutos, no dibuje miles).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-003

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskStatistics.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskStatisticsTest.php`

**Acceptance Criteria:**

- `dailyRunCounts(task, 7)` devuelve 7 días seguidos, con 0 en los días sin ejecuciones.
- Borde: con 2000 ejecuciones en el periodo, `runtimeSeries()` devuelve como máximo 200 puntos, ordenados por fecha e incluyendo la más reciente.
- `forPeriod()` (TASK-003) sigue dando los mismos números.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskStatisticsTest.php`

### TASK-005: Textos de la página de detalle

Claves nuevas en `lang/{en,es}/admin/monitoring.php`, bajo `scheduled_tasks.detail`: título, encabezado (horario, cron, zona horaria, tolerancia, próximas ejecuciones), descripción en palabras simples de cada tarea conocida (con las mismas claves que `scheduled_tasks.tasks`), indicadores, periodos (7 y 30 días), gráficas, columnas y filtros del historial, origen (programada o manual, «Ejecutada por :name», «Desconocido»), salida («Ver salida», «Esta tarea no guarda su salida», «Salida recortada») y la sección de relacionados.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`

**Acceptance Criteria:**

- Cada clave existe en `en` y en `es` (prueba de paridad).
- Hay una descripción por cada clave de `scheduled_tasks.tasks`.
- Borde: una tarea sin descripción usa un texto genérico, no la clave cruda (la clave genérica existe).

**validateCommand:** `php artisan test --compact tests/Feature/Translation app/Modules/Admin/Tests/Translations`

### TASK-006: Página de detalle con su encabezado

Nueva página `Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask` en `/admin/scheduled-tasks/{task}` (`getRoutePath()`; `$slug` propio para el nombre de ruta; sin navegación) y su vista `view-scheduled-task.blade.php`. Guarda el id de la tarea como propiedad `#[Locked]` y vuelve a consultar la tarea en cada pedido (guía de seguridad de Filament). Muestra el encabezado: icono y nombre traducido (`ScheduledTasksTable::taskLabel()`), nombre guardado, qué hace, estado (`ScheduledTaskMonitor::status()`), horario en palabras con su cron y zona horaria, tolerancia y las próximas 5 ejecuciones (TASK-002). Filament la descubre en `Filament/Pages/`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-005

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php` (nuevo)

**Acceptance Criteria:**

- Con `admin.monitoring.view` la página muestra nombre, qué hace, estado, horario, cron, zona horaria, tolerancia y 5 próximas ejecuciones.
- Borde: sin el permiso responde 403; con un id inexistente responde 404.
- La ruta no aparece en la navegación y `ViewScheduledTask::getUrl(['task' => $id])` da `/admin/scheduled-tasks/{id}`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

### TASK-007: Abrir el detalle al hacer clic en una tarea

`ScheduledTasksTable` usa `recordUrl()` hacia `ViewScheduledTask`. La acción «Historial» (panel lateral) queda como vista rápida.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

**Acceptance Criteria:**

- Cada fila enlaza a `/admin/scheduled-tasks/{id}` de su tarea.
- Las acciones «Historial» y «Ejecutar ahora» siguen abriendo su panel y su confirmación sin navegar.
- Borde: un lector de monitoreo también ve el enlace (solo pide `admin.monitoring.view`).

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-008: Extraer «Ejecutar ahora» a una acción reutilizable

La acción privada `runNowAction()` de `ScheduledTasksTable` pasa a `Filament/Pages/ScheduledTasks/Actions/RunScheduledTaskNowAction` (`make(): Action`), con la misma visibilidad (operador y `SAFE_TO_RUN`), confirmación, notificaciones y uso de `ScheduledTaskRunner`. Sirve para la fila de la tabla y, con `->record()`, para la página de detalle. La tabla pasa a usarla; no cambia el comportamiento.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-007

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Actions/RunScheduledTaskNowAction.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php`

**Acceptance Criteria:**

- Las pruebas de «Ejecutar ahora» de `ScheduledTasksPageTest` pasan sin cambios.
- `ScheduledTasksTable` ya no define `runNowAction()`.
- Borde: en una tarea que cambia datos o para un lector, la acción sigue oculta.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-009: Tarjetas de indicadores del detalle

Nuevo widget `Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview` con su vista `scheduled-task-statistics.blade.php`, que reutiliza el parcial `widgets/partials/indicator-card`. Muestra % de éxito, duración promedio y p95, memoria promedio y máxima, ejecuciones y fallos, y el último fallo con hace cuánto, con un selector de 7 o 30 días. Lee todo de `ScheduledTaskStatistics::forPeriod()`. Recibe el id de la tarea (`#[Locked]`), la vuelve a consultar y exige `admin.monitoring.view` en `canView()`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-005

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-task-statistics.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskStatisticsOverviewTest.php` (nuevo)

**Acceptance Criteria:**

- Con ejecuciones conocidas muestra los mismos números que `forPeriod()` para 7 días, y al cambiar a 30 días, los de 30.
- Borde: una tarea sin ejecuciones muestra «—» en vez de 0 % o un error.
- Borde: sin `admin.monitoring.view` el widget no se muestra.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskStatisticsOverviewTest.php`

### TASK-010: Gráficas de duración y de ejecuciones por día

Dos `ChartWidget` en `Filament/Pages/ScheduledTasks/Widgets/`, con el estilo de los gráficos del Escritorio (`HasDashboardHeadingIcon`) y filtro de 7 o 30 días: `ScheduledTaskRuntimeChart` (línea de duración, de `runtimeSeries()`) y `ScheduledTaskRunsChart` (barras apiladas de terminadas y fallidas por día, de `dailyRunCounts()`). Los dos reciben el id de la tarea (`#[Locked]`), la vuelven a consultar y exigen `admin.monitoring.view`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-005

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRuntimeChart.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsChart.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskChartsTest.php` (nuevo)

**Acceptance Criteria:**

- Las etiquetas y los valores de cada gráfica coinciden con `runtimeSeries()` y `dailyRunCounts()` del periodo elegido.
- Borde: una tarea sin ejecuciones dibuja una gráfica vacía, sin error.
- Borde: sin `admin.monitoring.view` las gráficas no se muestran.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskChartsTest.php`

### TASK-011: Historial completo con filtros, origen y salida

Nuevo `TableWidget` `Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable` sobre `monitored_scheduled_task_log_items` de la tarea: resultado, fecha, duración, memoria, código de salida, error y origen (programada, o manual con «Ejecutada por :name» a partir de `meta.user_id` de TASK-001; «Desconocido» si falta o el usuario ya no existe). Paginado, más nuevo primero, con filtros por resultado y por origen; las entradas `starting` de ejecuciones ya terminadas no se listan. La acción «Ver salida» abre la vista `scheduled-task-run-output.blade.php` con `meta.output`, y solo aparece cuando hay salida.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-005

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-task-run-output.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskRunsTableTest.php` (nuevo)

**Acceptance Criteria:**

- Lista solo las ejecuciones de la tarea, más nueva primero, y los filtros por resultado y origen las reducen como corresponde.
- Una ejecución manual muestra el nombre de quien la ejecutó; borde: sin `user_id` o con un usuario borrado muestra «Desconocido».
- Borde: «Ver salida» no aparece en una ejecución sin `meta.output`, y la salida se muestra como texto escapado.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskRunsTableTest.php`

### TASK-012: Armar la página: indicadores, gráficas, historial, acción y relacionados

`ViewScheduledTask` suma las tarjetas (TASK-009) como widget de encabezado, las gráficas (TASK-010) y el historial (TASK-011) como widgets de pie, pasándoles el id de la tarea, y «Ejecutar ahora» (TASK-008) como acción de encabezado. La vista suma la sección de relacionados: en `database-backup` y `backup:monitor`, un enlace a Respaldos con la fecha del último respaldo (`ReadsDashboardBackupSummary`); y, cuando la tarea está atrasada o falló, que el check de salud de tareas programadas la está marcando, con enlace a Salud.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-008, TASK-009, TASK-010, TASK-011

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

**Acceptance Criteria:**

- La página muestra las tarjetas, las dos gráficas y el historial de su tarea, y no los de otra.
- «Ejecutar ahora» aparece solo para el operador y en tareas de `SAFE_TO_RUN`; borde: un lector no la ve.
- El enlace a Respaldos aparece solo en las dos tareas de respaldo; la nota del check de salud, solo si la tarea está atrasada o falló.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/`

### TASK-013: Guardar y limitar la salida de los comandos

`storeOutputInDb()` en los comandos programados de Admin (`backup:monitor`, `horizon:snapshot`, `monitoring-history-prune`) y en `activity-log:purge` (ActivityLog). `database-backup` es un job y no tiene salida: la página dice «Esta tarea no guarda su salida». Un listener `saving` de `MonitoredScheduledTaskLogItem`, registrado en `AdminServiceProvider`, recorta `meta.output` a `ScheduledTaskMonitor::OUTPUT_LIMIT` (10 000) caracteres y marca el registro con `meta[ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY] = true` (constantes creadas en TASK-011; el historial ya muestra el aviso «Salida recortada» con esa marca), para que una salida enorme no infle la tabla.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Tests/Monitoring/ScheduledTaskOutputTest.php` (nuevo)
- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/ActivityLog/Providers/ActivityLogServiceProvider.php`

**Acceptance Criteria:**

- Los cuatro comandos quedan programados con la salida guardada (verificado sobre los eventos del Schedule).
- Borde: una salida de 50 000 caracteres se guarda recortada a 10 000 con la marca; una corta queda igual.
- Borde: una entrada sin salida (`meta.output` nulo) se guarda sin cambios.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/ScheduledTaskOutputTest.php`

### TASK-014: Guardar la salida de trusted-devices:purge (Auth, nueva arquitectura)

`storeOutputInDb()` en `trusted-devices:purge`, en `app/Modules/Auth/Providers/AuthServiceProvider.php` (ruta de la nueva arquitectura de SOC-90), y su caso en la prueba de salida. Se hace en esta rama, como pidió el usuario. Si al hacer commit GitButler la marca como dependiente de la rama de SOC-90, o hay conflictos, la tarea se pospone a la siguiente subtarea de SOC-96 (SOC-98) y el resto del plan no cambia.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-013

**writeScope:**

- `app/Modules/Auth/Providers/AuthServiceProvider.php`
- `app/Modules/Admin/Tests/Monitoring/ScheduledTaskOutputTest.php`

**Acceptance Criteria:**

- `trusted-devices:purge` queda programado con la salida guardada, a las 03:00 como antes.
- Borde: si el commit depende de la rama de SOC-90, no se fuerza: se deja anotado el aplazamiento y la rama de SOC-97 sigue sin cambios en Auth.
- Las demás pruebas de Auth siguen pasando.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/ScheduledTaskOutputTest.php`

### TASK-015: Documentación y gates finales

`docs/architecture/modules/admin.md`: la página de detalle (ruta, widgets, servicio de indicadores, permisos), quién ejecutó a mano (`meta.user_id`), la salida de los comandos y su límite. Después `composer test` y, al final, `composer doctor`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-012, TASK-013

**writeScope:**

- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- La sección de monitoreo describe la página de detalle, sus widgets, el servicio de indicadores y la salida guardada.
- Borde: la doc dice qué tareas no guardan salida (`database-backup`, y `trusted-devices:purge` si TASK-014 se pospuso).
- `composer test` y `composer doctor` pasan sin fallos.

**validateCommand:** `composer test && composer doctor`

## Failure Modes

- Cron inválido: `nextRunsAt()` devuelve una lista vacía y el encabezado lo dice, sin error.
- Tarea sin ejecuciones: tarjetas con «—», gráficas vacías y estado vacío en el historial.
- `horizon:snapshot` corre cada 5 minutos (unas 8 640 ejecuciones en 30 días): los indicadores salen de consultas sobre el periodo y la serie de duración se limita a 200 puntos.
- Usuario borrado o entrada manual vieja sin `user_id`: el origen dice «Desconocido».
- Salida enorme: se recorta a 10 000 caracteres al guardarse; se muestra escapada.
- Los días de las gráficas se cuentan en la zona horaria de la aplicación (UTC), no en la del administrador.
- TASK-014 depende de la rama de SOC-90: si GitButler no deja hacer el commit sin apilarla, se pospone y el resto sigue.

## Ship Cut

- Corte 0 (TASK-001…005): datos y textos listos, sin cambios visibles.
- Corte 1 (+ TASK-006, TASK-007): la página de detalle con su encabezado, abierta desde la tabla.
- Corte 2 (+ TASK-008…012): página completa con tarjetas, gráficas, historial y acción.
- Corte 3 (+ TASK-013, TASK-014): la salida de los comandos en el historial.
- Corte 4 (TASK-015): documentación y gates finales.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Datos de las tareas | TASK-001, TASK-002, TASK-003, TASK-004 |
| Textos | TASK-005 |
| Página de detalle | TASK-006, TASK-007, TASK-012 |
| Ejecutar ahora | TASK-008, TASK-012 |
| Tarjetas y gráficas | TASK-009, TASK-010 |
| Historial y salida | TASK-011, TASK-013, TASK-014 |
| Suite completa | TASK-015 |

## Execution Summary

- Tareas: 15
- Capa 0: TASK-001, TASK-002, TASK-003, TASK-005, TASK-013
- Capa 1: TASK-004, TASK-006, TASK-009, TASK-011, TASK-014
- Capa 2: TASK-007, TASK-010
- Capa 3: TASK-008
- Capa 4: TASK-012
- Capa 5: TASK-015
- Ruta crítica: TASK-002 → TASK-006 → TASK-007 → TASK-008 → TASK-012 → TASK-015

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | — |
| TASK-004 | TASK-003 |
| TASK-005 | — |
| TASK-006 | TASK-002, TASK-005 |
| TASK-007 | TASK-006 |
| TASK-008 | TASK-007 |
| TASK-009 | TASK-003, TASK-005 |
| TASK-010 | TASK-004, TASK-005 |
| TASK-011 | TASK-001, TASK-005 |
| TASK-012 | TASK-006, TASK-008, TASK-009, TASK-010, TASK-011 |
| TASK-013 | — |
| TASK-014 | TASK-013 |
| TASK-015 | TASK-012, TASK-013 |
