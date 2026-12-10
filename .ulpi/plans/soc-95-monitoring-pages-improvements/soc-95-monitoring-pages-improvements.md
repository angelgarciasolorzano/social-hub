# Plan: SOC-95: Mejorar las páginas de monitoreo con tarjetas, historial y avisos por Slack

Issue: [SOC-95](https://linear.app/social-hub-ang/issue/SOC-95/feature-improve-monitoring-pages-with-dashboard-widgets-task-history) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Convierte Salud y Tareas programadas en páginas de monitoreo completas con el estilo del Escritorio (SOC-93). Un servicio, `ScheduledTaskMonitor`, calcula el estado de cada tarea (incluido «Atrasada»), su próxima ejecución, su duración y los totales; con él se arman la tabla mejorada, las tarjetas de resumen, el historial en timeline y «Ejecutar ahora» para tareas seguras. Salud suma checks de respaldos, Redis, tamaño de la base y de tablas, app optimizada, umbrales de disco y un check propio de tareas programadas, con sus mensajes traducidos. El Escritorio gana un widget de salud y dos secciones en «Requiere atención». Los fallos se avisan por mail y por Slack a través de laravel-health, con un límite de un aviso por hora.

Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint, Rector (clear-cache, dry, apply), PHPStan sobre los archivos tocados y la prueba de la tarea; al final `composer test` y `composer doctor`.

## Scope Challenge

- Modo EXPANSION y revisión claude, confirmados por el usuario.
- Alcance completo pedido por el usuario: tarjetas, tabla, historial, «Ejecutar ahora», checks nuevos (incluidos los de tamaño), mensajes traducidos, widget del Escritorio, «Requiere atención» y avisos por mail y Slack.
- Widgets propios en lugar de plugins visuales (recomendación aceptada): se reutiliza el estilo de las tarjetas del Escritorio.
- «Ejecutar ahora» solo para tareas sin efectos: `horizon:snapshot` y `backup:monitor` (decisión del usuario).
- `laravel/slack-notification-channel` aprobado por el usuario.
- Una carpeta por página (pedido del usuario): `Pages/ScheduledTasks/` y `Pages/Health/`, con sus vistas en `UI/Views/filament/scheduled-tasks/` y sus pruebas en `Tests/Filament/Pages/<Página>/`, como `Pages/Backups/`. Los textos siguen en `admin/monitoring.php` (comparten el grupo de navegación) y las pruebas de checks y avisos siguen en `Tests/Monitoring/`.

## Prerequisites

- SOC-94 en `main` o en la rama base (páginas de Salud y Tareas programadas, permisos de monitoreo y `monitorName()` en el respaldo y la poda).
- Redis local, y el disco `backups` configurado en `config/filesystems.php` (lo usan los respaldos y `BackupsCheck`).
- MySQL como base: `DatabaseSizeCheck` y `DatabaseTableSizeCheck` no soportan SQLite.

## Non-Goals

- Plugins visuales de terceros para Filament.
- Un permiso nuevo para «Ejecutar ahora»: se reutiliza `admin.monitoring.runChecks`.
- Ejecutar limpiezas o el respaldo desde el panel.
- Avisos por Teams, Oh Dear o canales distintos de mail y Slack.
- Avisos inmediatos por cada fallo de una tarea: llegan por el check de tareas programadas en el siguiente `health:check` (máximo un minuto).
- Crear el webhook de Slack: lo crea el usuario y lo pone en `HEALTH_SLACK_WEBHOOK_URL`.

## Contracts

- `ScheduledTaskMonitor` (TASK-006) es la única fuente del estado de una tarea; la tabla, las tarjetas, el historial, el check, el widget y «Requiere atención» no recalculan nada por su cuenta.
- Persistencia: la dan los paquetes (`monitored_scheduled_tasks`, `monitored_scheduled_task_log_items`, `health_check_result_history_items`). No hay migraciones nuevas.
- Mover una página es un solo paso (crear lo nuevo y borrar lo viejo en la misma tarea): con las dos copias, Filament registraría dos páginas en la misma URL.
- Registro: los widgets de la página van en `Pages/ScheduledTasks/Widgets/` y los registra `ScheduledTasks::getHeaderWidgets()` (TASK-010); los de `Filament/Widgets/` se descubren para el Escritorio y su lugar lo fija `FillsDashboardRows` (TASK-021). Los checks los registra `AdminServiceProvider` (TASK-018).
- Avisos: el único canal es `CheckFailedNotification` de laravel-health (TASK-025); las tareas atrasadas o fallidas llegan por `ScheduledTasksCheck` (TASK-017).
- «Ejecutar ahora» pasa siempre por `ScheduledTaskRunner` (TASK-014), que autoriza, filtra por `SAFE_TO_RUN` y audita.
- Superficies estables: valores de permisos y roles, nombres guardados de las tareas, `/up`.
- Textos solo en `lang/{en,es}/admin/*.php` con paridad, leídos con `TranslatedText::of()`.

## Existing Code Leverage

- `key-indicators.blade.php` y `KeyIndicatorsWidget::indicator()`: forma y estilo de las tarjetas.
- `NeedsAttentionWidget` y `FillsDashboardRows`: secciones y columnas del Escritorio.
- `DrawsTrendLines`: líneas de tendencia en SVG.
- `HealthCheckResults::checkLabel()`: patrón para traducir lo guardado por laravel-health.
- `BackupManagementService` con `ActivityLogger::record()`: patrón de acción administrativa auditada.
- Los checks de `spatie/laravel-health` (`BackupsCheck`, `RedisMemoryUsageCheck`, `DatabaseSizeCheck`, `DatabaseTableSizeCheck`, `OptimizedAppCheck`) y su frecuencia por check (`ManagesFrequencies`).

## Tasks

### TASK-001: Mover la página Tareas programadas a su carpeta

Mueve `Pages/Monitoring/ScheduledTasks.php` y `Pages/Monitoring/Tables/ScheduledTasksTable.php` a `Pages/ScheduledTasks/` (namespace `App\Modules\Admin\Filament\Pages\ScheduledTasks`), como `Pages/Backups/`, y su prueba a `Tests/Filament/Pages/ScheduledTasks/`. Se mueve en un solo paso y se borran los archivos viejos en la misma tarea: Filament descubre las dos copias y registraría dos páginas en la misma URL. La vista no se mueve todavía.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php` (nuevo)

**Acceptance Criteria:**

- La página sigue en `/admin/scheduled-tasks`, con la misma navegación, permisos y tabla.
- No queda ninguna referencia a `Pages\Monitoring\ScheduledTasks` ni a su tabla.
- Borde: la ruta `filament.admin.pages.scheduled-tasks` existe una sola vez.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-002: Mover la vista de Tareas programadas a su carpeta

Mueve `filament/monitoring/scheduled-tasks.blade.php` a `filament/scheduled-tasks/scheduled-tasks.blade.php`, actualiza `$view` de la página y borra la carpeta vieja de vistas.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks.blade.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php` (modifica)

**Acceptance Criteria:**

- La página se renderiza con la vista nueva (`admin::filament.scheduled-tasks.scheduled-tasks`).
- La carpeta `UI/Views/filament/monitoring/` ya no existe.
- Borde: la prueba de textos sin traducir sigue pasando.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-003: Mover la página Salud a su carpeta

Mueve `Pages/Monitoring/HealthCheckResults.php` a `Pages/Health/` (namespace `...\Pages\Health`), actualiza el `use` de `AdminPanelProvider` y mueve su prueba a `Tests/Filament/Pages/Health/`. Borra las carpetas `Pages/Monitoring/` y `Tests/Filament/Pages/Monitoring/`, que quedan vacías.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php` (nuevo)
- `app/Modules/Admin/Providers/AdminPanelProvider.php` (modifica)

**Acceptance Criteria:**

- La página sigue en `/admin/health-check-results`, con los nombres traducidos.
- `usingPage()` apunta a la clase nueva y no queda ninguna referencia a `Pages\Monitoring`.
- Borde: las carpetas `Pages/Monitoring/` y `Tests/Filament/Pages/Monitoring/` ya no existen.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php app/Modules/Admin/Tests/Filament/AdminPanelConfigurationTest.php`

### TASK-004: Actualizar las rutas en la prueba de textos y la doc

`AdminHardcodedTextTest` revisa `Pages/ScheduledTasks` y `Pages/Health` en lugar de `Pages/Monitoring`, y `admin.md` nombra las rutas nuevas.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002, TASK-003

**writeScope:**

- `app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php` (modifica)
- `docs/architecture/modules/admin.md` (modifica)

**Acceptance Criteria:**

- La prueba de textos sin traducir revisa las dos carpetas nuevas.
- `admin.md` no menciona `Pages/Monitoring`.
- Borde: la prueba falla si se agrega un texto sin traducir en `Pages/ScheduledTasks`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-005: Textos de la página Tareas programadas

Agrega a `admin/monitoring.scheduled_tasks` las claves de esta parte, en `en` y `es` a la vez: estados `late` y `skipped`; columnas `next_run_at` y `duration`; el filtro por estado; las tarjetas del resumen (encabezado, descripción, tareas monitoreadas, ejecuciones de 24 h, fallos de 7 días, atrasadas, próxima tarea y sus pies); el historial (título, vacío, resultados `starting`/`finished`/`failed`/`skipped`, duración, memoria, error) y la acción «Ejecutar ahora» (etiqueta, confirmación, éxito, fallo, tarea no permitida).

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php` (modifica)
- `lang/es/admin/monitoring.php` (modifica)

**Acceptance Criteria:**

- Cada clave nueva existe en `en` y `es` con la misma estructura.
- Las claves que ya existen (`tasks`, `types`, `schedules`, `statuses`) conservan sus valores.
- Borde: la prueba de paridad de traducciones de Admin pasa.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-006: Servicio que calcula el estado de las tareas programadas

Crea `Services/ScheduledTaskMonitor`, la única fuente del estado de una tarea, y lo usan la tabla, las tarjetas, el historial, el check y el Escritorio. Métodos: `status()` (`never_ran`, `running`, `failed`, `late`, `skipped`, `finished`), `nextRunAt()` y `previousDueAt()` con `Cron\CronExpression` en la zona horaria de la app, `isLate()`, `lastRuntimeInSeconds()` (del último log `finished`), `recentRuns(task, limit)` y `summary()`, que devuelve un `ScheduledTasksSummaryData` con tareas monitoreadas, ejecuciones de 24 h, fallos de 7 días con su tendencia diaria, atrasadas y próxima tarea. También fija `SAFE_TO_RUN = ['horizon:snapshot', 'backup:monitor']` con `isSafeToRun()`. Una tarea está atrasada cuando su última ejecución debida, más `grace_time_in_minutes`, ya pasó, no empezó desde entonces y ya existía en esa fecha (así un `schedule-monitor:sync` reciente no la marca).

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskMonitor.php` (nuevo)
- `app/Modules/Admin/Data/ScheduledTasksSummaryData.php` (nuevo)
- `app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php` (nuevo)

**Acceptance Criteria:**

- Con el reloj fijo, una tarea diaria que no corrió después de su hora más el margen es `late`; la misma tarea dentro del margen sigue en su estado anterior.
- `nextRunAt()` de `30 3 * * *` a las 04:00 devuelve las 03:30 del día siguiente; `summary()` cuenta ejecuciones y fallos por ventana con una cantidad de consultas que no crece con las tareas.
- Borde: una tarea creada por `schedule-monitor:sync` después de su última hora debida no es `late`, y `isSafeToRun()` rechaza `activity-log:purge`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`

### TASK-007: Extraer la tarjeta de indicador del Escritorio a un parcial

Mueve el marcado de una tarjeta de `key-indicators.blade.php` (icono, número, línea, tendencia, pie) a `widgets/partials/indicator-card.blade.php` y la vista del Escritorio lo incluye con `@include`. Las tarjetas de Tareas programadas lo reutilizan, para que tengan el mismo estilo que el Escritorio sin duplicar el marcado.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/widgets/partials/indicator-card.blade.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/widgets/key-indicators.blade.php` (modifica)

**Acceptance Criteria:**

- El Escritorio muestra las mismas tarjetas, con los mismos textos y enlaces que antes.
- El parcial solo recibe un `$indicator` con la forma que ya arma `KeyIndicatorsWidget::indicator()`; no consulta nada.
- Borde: una tarjeta sin tendencia ni enlace se ve igual que antes (sin espacio vacío).

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php`

### TASK-008: Tabla de tareas: icono, próxima ejecución, duración, estados y filtro

`ScheduledTasksTable` toma el estado de `ScheduledTaskMonitor`, y suma: un icono por tarea (base de datos, respaldo, limpieza, métricas; uno genérico para el resto), las columnas «Próxima ejecución» (relativa, con la fecha en el tooltip) y «Duración», los estados «Atrasada» (ámbar) y «Omitida» (gris), un filtro por estado y el mensaje del último fallo en el tooltip del estado.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-002, TASK-005, TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php` (modifica)

**Acceptance Criteria:**

- Una tarea atrasada muestra «Atrasada» en ámbar, y el filtro por estado deja solo las atrasadas.
- La duración sale del último log `finished`; una tarea sin ejecuciones muestra el marcador «Nunca», no `0 s`.
- Borde: el tooltip de una tarea fallida muestra el `failure_message` del log, y una tarea sin icono propio usa el genérico.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-009: Tarjetas de resumen de Tareas programadas

Widget `Pages/ScheduledTasks/Widgets/ScheduledTasksOverview` (fuera de `Filament/Widgets/` para que no aparezca en el Escritorio) con su vista: tareas monitoreadas, ejecuciones de 24 h con tendencia, fallos de 7 días (rojo solo si hay), atrasadas (ámbar solo si hay) y próxima tarea. Usa `ScheduledTaskMonitor::summary()` y el parcial de tarjeta. `canView()` exige `admin.monitoring.view`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-002, TASK-005, TASK-006, TASK-007

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks-overview.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksOverviewTest.php` (nuevo)

**Acceptance Criteria:**

- Muestra las cinco tarjetas con los números de `summary()` y los textos en el idioma del panel.
- Fallos y atrasadas usan un tono neutro cuando son 0, y rojo o ámbar solo cuando hay alguno.
- Borde: no lo ve un administrador sin `admin.monitoring.view`, y no está entre los widgets del Escritorio.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksOverviewTest.php`

### TASK-010: Mostrar las tarjetas arriba de la tabla

`ScheduledTasks::getHeaderWidgets()` devuelve `ScheduledTasksOverview` a todo el ancho, sobre la tabla.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php` (modifica)

**Acceptance Criteria:**

- La página muestra las tarjetas y debajo la tabla.
- Un lector de monitoreo ve las tarjetas; la página sigue prohibida sin `admin.monitoring.view`.
- Borde: con 0 tareas monitoreadas, las tarjetas muestran 0 y la tabla su estado vacío.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-011: Historial de ejecuciones con timeline

Acción de fila «Ver historial» que abre un slide-over con una vista propia: las últimas 20 ejecuciones de `ScheduledTaskMonitor::recentRuns()`, en vertical, cada una con icono y color según el resultado, fecha, duración, memoria y el error si falló. Cumple con la regla de textos traducidos.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005, TASK-006, TASK-008

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-task-history.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskHistoryTest.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php` (modifica)

**Acceptance Criteria:**

- El slide-over lista las ejecuciones de esa tarea, de la más nueva a la más vieja, con resultado, fecha, duración y memoria.
- Una ejecución fallida muestra su `failure_message`; un log `starting` sin cierre se muestra como «En curso».
- Borde: una tarea sin ejecuciones muestra el estado vacío, y no aparecen logs de otras tareas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskHistoryTest.php`

### TASK-012: Evento de auditoría para «Ejecutar ahora»

Agrega `ActivityLogAdminEvent::ScheduledTaskRunManually` (`admin.scheduled_task_run_manually`), en el mismo log que los eventos de respaldo, con su etiqueta en `admin/activity-log.php` (`en` y `es`).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php` (modifica)
- `lang/en/admin/activity-log.php` (modifica)
- `lang/es/admin/activity-log.php` (modifica)

**Acceptance Criteria:**

- El catálogo encuentra el evento y su etiqueta en los dos idiomas.
- El evento pertenece al log de administración, como `BackupCreated`.
- Borde: las pruebas de contrato y privacidad del registro de actividad siguen pasando con el caso nuevo.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Support app/Modules/ActivityLog/Tests/Contracts app/Modules/ActivityLog/Tests/Security`

### TASK-013: Ampliar el texto del permiso de operador

«Ejecutar ahora» usa el permiso existente `admin.monitoring.runChecks` (decisión del plan: no se crea uno nuevo). Su etiqueta y descripción en `admin/roles.php` pasan a decir que también permite correr las tareas programadas seguras.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/roles.php` (modifica)
- `lang/es/admin/roles.php` (modifica)

**Acceptance Criteria:**

- La etiqueta y la descripción del permiso mencionan las comprobaciones y las tareas seguras, en `en` y `es`.
- El valor `admin.monitoring.runChecks` no cambia.
- Borde: las pruebas del catálogo de roles y de paridad pasan.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations app/Modules/Admin/Tests/Enums`

### TASK-014: Servicio que ejecuta una tarea segura

`Services/ScheduledTaskRunner::run(User, MonitoredScheduledTask)`: exige `admin.monitoring.runChecks`, rechaza lo que no sea `isSafeToRun()`, corre el comando con `Artisan::call()`, registra `ScheduledTaskRunManually` con el nombre y el código de salida, y devuelve si terminó bien.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-012

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskRunner.php` (nuevo)
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php` (nuevo)

**Acceptance Criteria:**

- Un operador corre `horizon:snapshot`: el comando se ejecuta una vez y queda el registro de auditoría con su causante.
- Un lector (sin `runChecks`) recibe una excepción de autorización y nada se ejecuta ni se registra.
- Borde: `activity-log:purge` se rechaza aunque lo pida un operador.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php`

### TASK-015: Acción «Ejecutar ahora» en la tabla

Acción de fila visible solo para tareas seguras y para quien tiene `admin.monitoring.runChecks`; pide confirmación, llama a `ScheduledTaskRunner` y avisa con una notificación de Filament si terminó bien o falló.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005, TASK-010, TASK-011, TASK-013, TASK-014

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php` (modifica)

**Acceptance Criteria:**

- Un operador ve la acción en `horizon:snapshot` y `backup:monitor`, confirma y recibe la notificación de éxito.
- Un lector no ve la acción, y nadie la ve en las limpiezas ni en el respaldo.
- Borde: si el comando sale con un código distinto de 0, la notificación es de fallo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-016: Textos de los checks nuevos y de sus mensajes

Agrega a `admin/monitoring.health` los nombres de los checks nuevos (`backups`, `redis_memory_usage`, `database_size`, `database_table_size`, `optimized_app`, `scheduled_tasks`), y las traducciones de los resúmenes y mensajes fijos del paquete (`summaries.*`, `messages.*`, por check y estado), en `en` y `es`.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-005

**writeScope:**

- `lang/en/admin/monitoring.php` (modifica)
- `lang/es/admin/monitoring.php` (modifica)

**Acceptance Criteria:**

- Cada check registrado tiene nombre en los dos idiomas.
- Los resúmenes fijos («Ok», «Running», «Connected») tienen traducción.
- Borde: la prueba de paridad pasa.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-017: Check propio de tareas programadas

`app/Modules/Admin/Checks/ScheduledTasksCheck` (carpeta nueva del módulo para checks propios): falla cuando alguna tarea está atrasada o su último resultado es un fallo, y nombra esas tareas en el mensaje; sin problemas, queda en verde con el número de tareas monitoreadas. Usa `ScheduledTaskMonitor`. Así las tareas atrasadas o fallidas llegan a la página de Salud, a `/up` y a los avisos sin otro canal.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:**

- `app/Modules/Admin/Checks/ScheduledTasksCheck.php` (nuevo)
- `app/Modules/Admin/Tests/Monitoring/ScheduledTasksCheckTest.php` (nuevo)

**Acceptance Criteria:**

- Una tarea atrasada hace fallar el check, con su nombre en el mensaje.
- Una tarea cuyo último resultado es un fallo hace fallar el check; si después termina bien, vuelve a verde.
- Borde: sin tareas monitoreadas, el check queda en verde.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/ScheduledTasksCheckTest.php`

### TASK-018: Registrar los checks nuevos y los umbrales

En `registerHealthChecks()`: `BackupsCheck` en el disco `backups`, con el respaldo más reciente de menos de 26 horas, cada hora; `RedisMemoryUsageCheck` (aviso y fallo por MB); `DatabaseSizeCheck` y `DatabaseTableSizeCheck` para `activity_log`, `health_check_result_history_items` y `monitored_scheduled_task_log_items`; `UsedDiskSpaceCheck` con aviso al 70 % y fallo al 90 %; `ScheduledTasksCheck`; y `OptimizedAppCheck` solo en producción. Los umbrales van en constantes del provider.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-017

**writeScope:**

- `app/Modules/Admin/Providers/AdminServiceProvider.php` (modifica)
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php` (modifica)

**Acceptance Criteria:**

- Fuera de producción se registran los checks actuales más los cinco nuevos, en un orden fijo.
- En producción también se registran `OptimizedAppCheck`, `DebugModeCheck` y `EnvironmentCheck`.
- Borde: los umbrales del disco son 70/90, y `BackupsCheck` corre cada hora, no cada minuto.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

### TASK-019: Mensajes de Salud en el idioma del panel

`HealthCheckResults` traduce también el resumen y el mensaje de cada resultado: busca `summaries.*` y `messages.*` por check y estado, y deja el texto guardado cuando no hay traducción (por ejemplo, «20%»).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-016, TASK-018

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php` (modifica)

**Acceptance Criteria:**

- En español, la tarjeta de base de datos dice «Correcto» en lugar de «Ok».
- Un resumen con números, como el porcentaje del disco, se muestra tal cual.
- Borde: un check sin traducciones conserva su nombre, resumen y mensaje guardados.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

### TASK-020: Textos del Escritorio para salud y tareas

Agrega a `admin/dashboard.php` los textos del widget de salud (encabezado, descripción, estados, última comprobación, enlace a Salud y a Tareas programadas) y las secciones nuevas de «Requiere atención» (checks con problemas, tareas atrasadas o fallidas), en `en` y `es`.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/dashboard.php` (modifica)
- `lang/es/admin/dashboard.php` (modifica)

**Acceptance Criteria:**

- Cada clave nueva existe en los dos idiomas.
- Las claves actuales del Escritorio no cambian.
- Borde: la prueba de paridad pasa.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-021: Widget de salud del sistema en el Escritorio

`Filament/Widgets/SystemHealthWidget` con su vista, en la columna lateral (`FillsDashboardRows`, después de «Requiere atención»): cuántos checks están bien, con aviso o con fallo según el último resultado guardado, la hora de la última comprobación, cuántas tareas tienen problemas según `ScheduledTaskMonitor`, y enlaces a las dos páginas. Solo lo ve quien tiene `admin.monitoring.view`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-020

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/SystemHealthWidget.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/widgets/system-health.blade.php` (nuevo)
- `app/Modules/Admin/Filament/Concerns/FillsDashboardRows.php` (modifica)

**Acceptance Criteria:**

- Con un resultado guardado, el widget muestra los conteos por estado y la hora de la última comprobación.
- Sin resultados guardados muestra un estado vacío, sin error.
- Borde: las pruebas actuales del Escritorio pasan, porque los roles que usan no tienen el permiso de monitoreo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php`

### TASK-022: Pruebas del widget de salud y del Escritorio

Pruebas del widget (conteos, estado vacío, permisos), su lugar en `FillsDashboardRows` y la composición del Escritorio para un administrador con el rol lector de monitoreo.

**Type:** test · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-021

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php` (modifica)

**Acceptance Criteria:**

- Un lector de monitoreo ve el widget en la columna lateral, después de «Requiere atención».
- Un administrador sin el permiso no lo ve y el Escritorio no hace sus consultas.
- Borde: la cantidad de consultas del Escritorio sigue sin crecer con 5 o 20 filas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php`

### TASK-023: Salud y tareas en «Requiere atención»

`NeedsAttentionWidget` suma dos secciones para quien tiene `admin.monitoring.view`: los checks con aviso o fallo del último resultado y las tareas atrasadas o fallidas, cada una con enlace a su página.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-020

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php` (modifica)
- `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php` (modifica)
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php` (modifica)

**Acceptance Criteria:**

- Un check fallido y una tarea atrasada aparecen en sus secciones, con enlace.
- Sin problemas, las secciones no se muestran.
- Borde: un administrador sin el permiso de monitoreo no ve las secciones y no se hacen sus consultas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

### TASK-024: Instalar el canal de Slack

`composer require laravel/slack-notification-channel` (aprobado por el usuario en SOC-95). laravel-health lo usa para `toSlack()` con un webhook.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `composer.json` (modifica)
- `composer.lock` (modifica)

**Acceptance Criteria:**

- `composer show --direct` lista `laravel/slack-notification-channel`.
- `composer audit` no reporta avisos nuevos.
- Borde: la suite de monitoreo pasa con el paquete instalado y sin configuración.

**validateCommand:** `composer show laravel/slack-notification-channel && php artisan test --compact app/Modules/Admin/Tests/Monitoring`

### TASK-025: Avisos por mail y Slack

En `config/health.php`, los canales de `CheckFailedNotification` se arman según lo configurado: `mail` si `HEALTH_TO_ADDRESS` tiene valor, `slack` si `HEALTH_SLACK_WEBHOOK_URL` tiene valor. Siguen apagados hasta `HEALTH_NOTIFICATIONS_ENABLED`, avisan solo de fallos (`only_on_failure`) y no repiten el aviso por 60 minutos. `.env.example` documenta las variables.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-018, TASK-024

**writeScope:**

- `app/Modules/Admin/Tests/Monitoring/HealthNotificationsTest.php` (nuevo)
- `config/health.php` (modifica)
- `.env.example` (modifica)

**Acceptance Criteria:**

- Con mail y Slack configurados y un check fallido, `health:check` envía la notificación por los dos canales.
- Con solo uno configurado, se envía solo por ese; con avisos apagados, no se envía nada.
- Borde: una segunda corrida dentro de los 60 minutos no repite el aviso, y un aviso (warning) no notifica.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthNotificationsTest.php`

### TASK-026: Documentar el monitoreo nuevo

`admin.md`: tarjetas, historial, «Ejecutar ahora» y su lista de tareas seguras, estado «Atrasada», checks nuevos con umbrales, widget y secciones del Escritorio, avisos. `environment.md`: `HEALTH_SLACK_WEBHOOK_URL` y cómo se eligen los canales.

**Type:** docs · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-004, TASK-015, TASK-019, TASK-022, TASK-023, TASK-025

**writeScope:**

- `docs/architecture/modules/admin.md` (modifica)
- `docs/development/environment.md` (modifica)

**Acceptance Criteria:**

- La sección de monitoreo de `admin.md` describe cada pieza nueva y dónde vive.
- `environment.md` lista todas las variables `HEALTH_*` con su efecto.
- Borde: ningún archivo, clase o variable nombrada en la doc deja de existir.

**validateCommand:** `rg -n 'ScheduledTaskMonitor|HEALTH_SLACK_WEBHOOK_URL' docs/architecture/modules/admin.md docs/development/environment.md`

### TASK-027: Registrar el paquete de Slack en las guías

Agrega `laravel/slack-notification-channel` a la lista de paquetes aprobados en `.ai/guidelines/foundation.blade.php` y regenera `CLAUDE.md` y `AGENTS.md` con `php artisan boost:update`.

**Type:** docs · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-024

**writeScope:**

- `.ai/guidelines/foundation.blade.php` (modifica)
- `CLAUDE.md` (modifica)
- `AGENTS.md` (modifica)

**Acceptance Criteria:**

- `CLAUDE.md` y `AGENTS.md` nombran el paquete y su versión, aprobado en SOC-95.
- El resto de las guías generadas no cambia.
- Borde: `boost:update` no deja cambios sin aplicar al correrlo de nuevo.

**validateCommand:** `rg -n 'slack-notification-channel' CLAUDE.md AGENTS.md`

## Failure Modes

- El job de respaldo corre en la cola: un fallo dentro del job no dispara `ScheduledTaskFailed`. Lo cubre `BackupsCheck` cuando el respaldo más reciente es demasiado viejo.
- `BackupsCheck` lee el disco (S3 en producción): corre cada hora y no cada minuto, para no pagar una lectura por minuto.
- El scheduler detenido deja de correr `health:check`, así que tampoco hay avisos; `/up` y Nightwatch siguen siendo la red externa.
- Un `schedule-monitor:sync` reciente no debe marcar tareas como atrasadas: lo cubre la condición de creación de TASK-006.
- Slack devuelve error o el webhook es inválido: la notificación falla en la cola sin afectar los checks; queda en los logs con su `request_id`.

## Ship Cut

- Corte 0 (TASK-001…004): cada página en su carpeta, sin cambios de comportamiento.
- Corte 1 (TASK-005…007): Tareas programadas con tarjetas, tabla e historial.
- Corte 2 (+ TASK-012…011): «Ejecutar ahora» auditado.
- Corte 3 (TASK-016…019): Salud con checks nuevos, mensajes traducidos y Escritorio.
- Corte 4 (TASK-024…023): avisos por mail y Slack, y documentación.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Estado de las tareas | TASK-006, TASK-017 |
| Página de Tareas programadas | TASK-008, TASK-009, TASK-010, TASK-011, TASK-015 |
| Ejecutar ahora y auditoría | TASK-012, TASK-014, TASK-015 |
| Checks y página de Salud | TASK-018, TASK-019 |
| Escritorio | TASK-007, TASK-021, TASK-022, TASK-023 |
| Avisos | TASK-025 |

## Execution Summary

- Tareas: 27
- Capa 0: TASK-001, TASK-005, TASK-006, TASK-007, TASK-012, TASK-013, TASK-020, TASK-024
- Capa 1: TASK-002, TASK-003, TASK-014, TASK-016, TASK-017, TASK-021, TASK-023, TASK-027
- Capa 2: TASK-004, TASK-008, TASK-009, TASK-018, TASK-022
- Capa 3: TASK-010, TASK-011, TASK-019, TASK-025
- Capa 4: TASK-015
- Capa 5: TASK-026
- Ruta crítica: TASK-001 → TASK-002 → TASK-008 → TASK-010 → TASK-015 → TASK-026

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | TASK-001 |
| TASK-004 | TASK-002, TASK-003 |
| TASK-005 | — |
| TASK-006 | — |
| TASK-007 | — |
| TASK-008 | TASK-001, TASK-002, TASK-005, TASK-006 |
| TASK-009 | TASK-001, TASK-002, TASK-005, TASK-006, TASK-007 |
| TASK-010 | TASK-008, TASK-009 |
| TASK-011 | TASK-005, TASK-006, TASK-008 |
| TASK-012 | — |
| TASK-013 | — |
| TASK-014 | TASK-006, TASK-012 |
| TASK-015 | TASK-005, TASK-010, TASK-011, TASK-013, TASK-014 |
| TASK-016 | TASK-005 |
| TASK-017 | TASK-006 |
| TASK-018 | TASK-017 |
| TASK-019 | TASK-003, TASK-016, TASK-018 |
| TASK-020 | — |
| TASK-021 | TASK-006, TASK-020 |
| TASK-022 | TASK-021 |
| TASK-023 | TASK-006, TASK-020 |
| TASK-024 | — |
| TASK-025 | TASK-018, TASK-024 |
| TASK-026 | TASK-004, TASK-015, TASK-019, TASK-022, TASK-023, TASK-025 |
| TASK-027 | TASK-024 |
