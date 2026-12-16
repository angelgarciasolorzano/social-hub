# Plan: SOC-100: Incidentes de monitoreo

Issue: [SOC-100](https://linear.app/social-hub-ang/issue/SOC-100/feature-add-monitoring-incidents-with-recovery-alerts-acknowledgement) (subtarea de SOC-96) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Los fallos seguidos de un check o de una tarea programada se agrupan en un incidente con inicio, fin, duración, gravedad y estado. Se avisa una vez al abrirse y otra al resolverse, por mail y Slack si es crítico y solo por mail si es una advertencia. Un operador puede tomarlo («Lo estoy revisando»), resolverlo, silenciar un objetivo hasta una fecha con motivo y cambiar su gravedad desde el panel, todo con auditoría. También se detectan tareas mucho más lentas que su promedio y tablas que crecen mucho más rápido que la semana anterior. El panel suma la lista de incidentes, el detalle con su línea de tiempo y una sección en «Requiere atención».

Todo va en un solo PR. Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint en los archivos propios, Rector (clear-cache, dry, apply), PHPStan en todo el proyecto con código de salida 0 (sin las variables de agente, que cambian su salida) y la prueba de la tarea. Tras agregar un scope, `composer ide-helper` y luego Pint. Cada tarea toca como máximo 4 archivos: hasta 3 de código más su prueba, o los pares de idioma.

## Scope Challenge

- Modo EXPANSION y revisión claude, confirmados por el usuario: todo SOC-100 más el detalle con línea de tiempo, la sección del escritorio y la poda. En un solo PR, pedido por el usuario.
- Abren incidente los fallos y las advertencias, elegido por el usuario. Una advertencia es de gravedad baja y sube si llega a fallar.
- La gravedad se edita en el panel, elegido por el usuario; `config/monitoring.php` solo da el valor inicial.
- Propuesto en el plan: un check necesita 2 ejecuciones seguidas para abrir y 2 para cerrar, para que un fallo de un minuto no genere avisos. Retrasa el primer aviso cerca de un minuto.
- Propuesto en el plan: resolver a mano un incidente que sigue fallando no abre otro hasta que se recupere; si no, volvería a abrirse al minuto.
- Propuesto en el plan: el check `ScheduledTasks` no abre incidentes, porque cada tarea tiene el suyo y habría dos avisos por el mismo problema.
- Encontrado al explorar: hoy un check que termina en `crashed` no avisa a nadie, porque laravel-health solo avisa de `failed`. Con los incidentes sí avisará.
- Ya existe: el historial de checks, `ScheduledTaskMonitor`, `ScheduledTaskStatistics`, `HealthCheckTrends`, los canales de `config/health.php` y los permisos de monitoreo. Es nuevo: tres tablas, siete servicios, dos comandos, el recurso y sus acciones.

## Prerequisites

- SOC-98, SOC-99 y SOC-103 fusionados en `main`.
- Rama `soc-100-feature-add-monitoring-incidents-with-recovery`, creada desde `main` con GitButler, sin la rama de SOC-103 aplicada.
- El scheduler corriendo cada minuto y `schedule-monitor:sync` en cada despliegue, como hoy.
- `HEALTH_NOTIFICATIONS_ENABLED`, `HEALTH_TO_ADDRESS` y `HEALTH_SLACK_WEBHOOK_URL`: no hacen falta variables nuevas.

## Non-Goals

- Botones dentro de Slack: está conectado por webhook, que solo publica. El incidente se toma en el panel y Slack lo anuncia con un mensaje nuevo.
- Resumen semanal y reportes (SOC-101). Hasta entonces, las advertencias van solo por mail.
- Reemplazar los mails de problemas de respaldo (`Notifications/Backups/`), que van a otra dirección y se conservan.
- Asignar incidentes a otra persona, comentarios, guardias o escalamiento por tiempo.
- Incidentes de la cola fuera de los checks `Queue` y `Horizon`, y permisos nuevos.
- Seeder de incidentes: los crea el monitoreo; para pruebas están las factories.

## Contracts

- Objetivo: `target_type` más `target_key`, que es el nombre guardado del check o de la tarea, nunca el traducido.
- `active_key` es única mientras el objetivo no se recupere y nula después. Garantiza un solo incidente por objetivo, clase y `subject`, aunque corran dos procesos.
- Escritura: solo `MonitoringIncidentTracker` abre, sube de gravedad y cierra; solo `MonitoringIncidentManager` toma y resuelve a mano; solo `MonitoringTargetSettings` silencia y cambia gravedades; solo `MonitoringIncidentNotifier` envía y marca lo avisado.
- Permisos: `admin.monitoring.view` para ver y `admin.monitoring.runChecks` para actuar, comprobados en la política y otra vez en el servicio.
- Silencio: no se envían avisos, pero el incidente se registra y el estado del check o la tarea, y `/up`, siguen igual.
- Avisos: nunca llevan mensajes guardados, excepciones, trazas ni correos de usuarios.
- Registro: `AdminServiceProvider` registra y programa los comandos (TASK-015 y TASK-017); Filament descubre el recurso; la política va con `#[UsePolicy]` (TASK-018).

## Existing Code Leverage

- `ScheduledTaskMonitor::status()` para el estado de las tareas, y `HealthCheckTrends::series()` para el crecimiento de las tablas.
- `HealthCheckResults::labelFor()` y `ScheduledTasksTable::taskLabel()` para los nombres traducidos.
- `FailedJobManager` como modelo de servicio con permiso y auditoría, y `RetryFailedJobAction` de acción con confirmación.
- `HealthCheckDailySummary` para la poda, y `WritesBackupProblemMail` con su vista para el mail traducido.
- `Spatie\Health\Notifications\Notifiable` para los destinos de mail y Slack, y `storeHealthHistoryRun()` de `tests/Pest.php` para las pruebas.
- `RoleResource` y `RolePolicy` para la estructura del recurso y su política.

## Tasks

### TASK-001: Textos de los incidentes (inglés y español)

Sección `incidents` en `lang/{en,es}/admin/monitoring.php`: menú, tabla, filtros, detalle, línea de tiempo, estados, tipos, gravedades, acciones con su confirmación y su aviso, silencio, y los textos del mail y de Slack (saludo, despedida y pie incluidos). También el nombre y la descripción de la tarea `monitoring:detect-anomalies` en `scheduled_tasks.tasks` y `detail.descriptions`, y la sección `needs_attention.incidents` en `lang/{en,es}/admin/dashboard.php`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`
- `lang/en/admin/dashboard.php`
- `lang/es/admin/dashboard.php`

**Acceptance Criteria:**

- Cada clave nueva existe en los dos idiomas y los conteos usan `trans_choice`.
- Borde: siguen pasando las pruebas de paridad y de textos fijos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-002: Gravedad, tipo de objetivo y valores por defecto

Enums `MonitoringSeverity` (`critical`, `warning`, con `label()` e `isHigherThan()`) y `MonitoringTargetType` (`health_check`, `scheduled_task`). Un «objetivo» es un check o una tarea programada, identificado por su tipo y su nombre guardado. Sección `incidents` en `config/monitoring.php`: gravedad por defecto (críticos: `Database`, `Redis`, `Queue`, `Schedule`, `Horizon`, `Backups` y la tarea `database-backup`; el resto, advertencia), canales por gravedad según `HEALTH_TO_ADDRESS` y `HEALTH_SLACK_WEBHOOK_URL` (crítica: mail y Slack; advertencia: solo mail), ejecuciones seguidas para abrir y para cerrar (2 y 2), y los límites de las anomalías.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Enums/MonitoringSeverity.php`
- `app/Modules/Admin/Enums/MonitoringTargetType.php`
- `app/Modules/Admin/Tests/Enums/MonitoringIncidentEnumsTest.php`
- `app/Modules/Admin/config/monitoring.php`

**Acceptance Criteria:**

- `critical` es más alta que `warning`, y cada caso tiene su nombre en inglés y en español.
- Con mail y Slack configurados, la gravedad crítica usa los dos canales y la advertencia solo mail.
- Borde: sin `HEALTH_SLACK_WEBHOOK_URL`, la gravedad crítica usa solo mail; sin ninguna dirección, no hay canales.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Enums/MonitoringIncidentEnumsTest.php`

### TASK-003: Ajustes de cada objetivo: gravedad y silencio

Tabla `monitoring_targets`, única por `target_type` y `target_key`, con `severity` (nula: usa la de la configuración), `silenced_until`, `silence_reason` y `silenced_by` (a `users`, nula si se borra la cuenta). Modelo `MonitoringTarget` con `isSilenced()` y su factory con el estado `silenced()`. Solo hay fila cuando alguien cambió algo.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `app/Modules/Admin/Database/Migrations/2026_12_16_000000_create_monitoring_targets_table.php`
- `app/Modules/Admin/Models/MonitoringTarget.php`
- `app/Modules/Admin/Database/Factories/MonitoringTargetFactory.php`
- `app/Modules/Admin/Tests/Models/MonitoringTargetTest.php`

**Acceptance Criteria:**

- Un objetivo silenciado hasta mañana responde `isSilenced()` = `true`.
- Borde: con `silenced_until` en el pasado ya no está silenciado, y la base rechaza dos filas del mismo objetivo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/MonitoringTargetTest.php`

### TASK-004: Tablas de incidentes y de su línea de tiempo

Una migración con dos tablas. `monitoring_incidents`: objetivo, `subject` (nulo; la tabla que crece, en una anomalía), `kind`, `severity`, `status`, `message`, `opened_at`, `acknowledged_at` y `acknowledged_by`, `resolved_at` y `resolved_by`, `recovered_at`, `notified_severity`, `resolution_notified_at` y `active_key` (única y nula). `monitoring_incident_events`: incidente (borrado en cascada), `type`, `user_id` nulo, `severity` nula, `message` y fecha. Enums `MonitoringIncidentStatus` (`open`, `acknowledged`, `resolved`) y `MonitoringIncidentKind` (`failure`, `anomaly`). Índices por estado y fecha, y por objetivo.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Database/Migrations/2026_12_16_000100_create_monitoring_incidents_tables.php`
- `app/Modules/Admin/Enums/MonitoringIncidentStatus.php`
- `app/Modules/Admin/Enums/MonitoringIncidentKind.php`
- `app/Modules/Admin/Tests/Database/MonitoringIncidentsMigrationTest.php`

**Acceptance Criteria:**

- La migración crea y revierte las dos tablas con sus índices.
- Borde: la base rechaza dos incidentes con la misma `active_key` y acepta muchos con `active_key` nula.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Database/MonitoringIncidentsMigrationTest.php`

### TASK-005: Modelo del incidente

`MonitoringIncident` con sus casts, las relaciones a quien lo tomó y a quien lo resolvió, los scopes `unresolved()` y `forTarget()`, `durationInSeconds()` (hasta ahora si sigue abierto) y `isStillFailing()` (resuelto a mano sin recuperarse). `activeKeyFor()` arma la clave con tipo, nombre, `kind` y `subject`. Es `MassPrunable`: borra los recuperados hace más de `RETENTION_DAYS` = 365. Factory con los estados `acknowledged()`, `resolved()` y `anomaly()`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002, TASK-004

**writeScope:**

- `app/Modules/Admin/Models/MonitoringIncident.php`
- `app/Modules/Admin/Database/Factories/MonitoringIncidentFactory.php`
- `app/Modules/Admin/Tests/Models/MonitoringIncidentTest.php`

**Acceptance Criteria:**

- Un incidente de las 10:00 resuelto a las 10:45 dura 2700 segundos.
- La poda borra uno recuperado hace 366 días.
- Borde: la poda nunca borra uno sin recuperar, por viejo que sea.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/MonitoringIncidentTest.php`

### TASK-006: Línea de tiempo del incidente

`MonitoringIncidentEvent` con el enum `MonitoringIncidentEventType`: `opened`, `escalated`, `acknowledged`, `resolved`, `recovered` y `target_removed`. Solo se agregan entradas, nunca se editan. La relación `events()` va en `MonitoringIncident`, en orden de fecha.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-005

**writeScope:**

- `app/Modules/Admin/Models/MonitoringIncidentEvent.php`
- `app/Modules/Admin/Enums/MonitoringIncidentEventType.php`
- `app/Modules/Admin/Tests/Models/MonitoringIncidentEventTest.php`
- `app/Modules/Admin/Models/MonitoringIncident.php`

**Acceptance Criteria:**

- `events()` devuelve las entradas de la más vieja a la más nueva, con quién hizo cada una.
- Borde: al borrar al usuario, la entrada queda sin autor; al borrar el incidente, se van sus entradas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/MonitoringIncidentEventTest.php`

### TASK-007: Eventos de auditoría

Cinco casos en `ActivityLogAdminEvent`: `MonitoringIncidentAcknowledged`, `MonitoringIncidentResolved`, `MonitoringTargetSilenced`, `MonitoringTargetUnsilenced` y `MonitoringSeverityChanged` (`admin.monitoring_…`), con sus nombres en `lang/{en,es}/admin/activity-log.php`. La prueba de privacidad de ActivityLog exige que un servicio registre cada evento, así que vuelve a pasar al terminar TASK-009, que la ejecuta.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php`
- `lang/en/admin/activity-log.php`
- `lang/es/admin/activity-log.php`
- `app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php`

**Acceptance Criteria:**

- El catálogo encuentra los cinco eventos y los nombra en los dos idiomas.
- Borde: siguen pasando las pruebas de contrato y de catálogo.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php app/Modules/ActivityLog/Tests/Contracts/ActivityLogEventTest.php`

### TASK-008: Servicio de gravedad y silencio

`Services/MonitoringTargetSettings`: `severity(type, key)` (la guardada o la de la configuración), `isSilenced(type, key)`, `silence(User, type, key, until, reason)`, `unsilence(User, type, key)` y `changeSeverity(User, type, key, ?severity)` (`null` vuelve a la de la configuración). Las escrituras exigen `admin.monitoring.runChecks`, corren en una transacción y quedan en la auditoría con el objetivo, la fecha, el motivo o las gravedades. El silencio dura 30 días como máximo.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-007

**writeScope:**

- `app/Modules/Admin/Services/MonitoringTargetSettings.php`
- `app/Modules/Admin/Tests/Services/MonitoringTargetSettingsTest.php`

**Acceptance Criteria:**

- Silenciar `Redis` por dos horas con un motivo lo deja silenciado y crea una entrada `admin.monitoring_target_silenced`.
- Cambiar la gravedad de `Redis` a advertencia reemplaza la de la configuración, y `null` la devuelve.
- Borde: un lector recibe `AuthorizationException` sin cambiar nada; una fecha pasada o de más de 30 días se rechaza.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringTargetSettingsTest.php`

### TASK-009: Servicio para tomar y resolver un incidente

`Services/MonitoringIncidentManager`: `acknowledge(User, incident)` y `resolve(User, incident)`. Exige `admin.monitoring.runChecks`, bloquea la fila, cambia el estado, agrega la entrada a la línea de tiempo y audita. Resolver a mano no libera `active_key`: mientras el objetivo siga fallando no se abre otro incidente, y se libera cuando se recupera (TASK-011).

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-007, TASK-008

**writeScope:**

- `app/Modules/Admin/Services/MonitoringIncidentManager.php`
- `app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`

**Acceptance Criteria:**

- Tomar un incidente abierto lo pasa a «en revisión» con quién y cuándo, y deja su entrada en la línea de tiempo y en la auditoría.
- Resolverlo guarda quién y cuándo, y `isStillFailing()` sigue en `true` hasta que el objetivo se recupere.
- Borde: un lector recibe `AuthorizationException`; tomar uno ya tomado o resolver uno ya resuelto no cambia nada ni se audita otra vez.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php app/Modules/ActivityLog/Tests/Security/ActivityLogPrivacyTest.php`

### TASK-010: Lectura del estado de checks y tareas

`Services/MonitoringStateReader::read(): list<MonitoringStateData>` da el estado de cada objetivo registrado: `failing`, `warning`, `healthy` o `unknown`, con su mensaje y desde cuándo. Para los checks lee las últimas ejecuciones guardadas y exige las seguidas de la configuración (2); `crashed` cuenta como fallo. Para las tareas usa `ScheduledTaskMonitor::status()`: fallida o atrasada es `failing`. Son `unknown` un check omitido o con la última ejecución de hace más de 5 minutos, y una tarea en marcha, omitida o que nunca corrió. El check `ScheduledTasks` queda fuera, porque cada tarea tiene su propio incidente.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `app/Modules/Admin/Services/MonitoringStateReader.php`
- `app/Modules/Admin/Data/MonitoringStateData.php`
- `app/Modules/Admin/Tests/Services/MonitoringStateReaderTest.php`

**Acceptance Criteria:**

- Dos ejecuciones seguidas en `failed` o `crashed` dan `failing`; dos en `warning` dan `warning`; dos en `ok`, `healthy`.
- Una tarea atrasada da `failing` y el check `ScheduledTasks` no aparece.
- Borde: un solo fallo entre ejecuciones buenas, un historial vencido y una tarea en marcha dan `unknown`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringStateReaderTest.php`

### TASK-011: Abrir, subir de gravedad y cerrar incidentes

`Services/MonitoringIncidentTracker`: `apply(list<MonitoringStateData>, kind)` y `closeRemovedTargets(list)`. Un fallo abre un incidente con la gravedad del objetivo (TASK-008) y una advertencia abre uno de gravedad `warning`. Si ya hay uno activo lo actualiza, y solo sube de gravedad, nunca baja. `healthy` lo resuelve, guarda `recovered_at` y libera `active_key`. `unknown` no toca nada. Solo mira los objetivos que recibe, así que los fallos y las anomalías no se pisan. Un check o tarea que ya no existe cierra su incidente con `target_removed`, sin aviso. No envía nada.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-006, TASK-008, TASK-010

**writeScope:**

- `app/Modules/Admin/Services/MonitoringIncidentTracker.php`
- `app/Modules/Admin/Tests/Services/MonitoringIncidentTrackerTest.php`

**Acceptance Criteria:**

- Diez pasadas seguidas con el mismo fallo dejan un solo incidente, con su inicio original.
- De advertencia a fallo, el incidente sube a la gravedad del objetivo y agrega `escalated`; al recuperarse queda resuelto con su duración.
- Borde: uno resuelto a mano no se abre otra vez mientras siga el fallo, salvo que suba de gravedad; tras recuperarse, un fallo nuevo abre otro.
- Borde: `unknown` no abre ni cierra, y dos procesos a la vez no crean dos incidentes del mismo objetivo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTrackerTest.php`

### TASK-012: Aviso de incidente por mail y Slack

`Notifications/Monitoring/MonitoringIncidentNotification` con cuatro momentos: abierto, subió de gravedad, en revisión y resuelto. Dice el nombre traducido del objetivo, la gravedad, desde cuándo, quién lo tomó (solo su nombre), la duración al resolverse y un enlace al panel. Nunca lleva el mensaje guardado, una excepción ni una traza, que pueden traer datos internos; el detalle queda en el panel. Vista propia `email/monitoringIncident.blade.php`, en el idioma de la aplicación y fuera de Pint (`pint.json`), como la de respaldos. Se envía sin cola, porque la cola puede ser lo que falló.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005

**writeScope:**

- `app/Modules/Admin/Notifications/Monitoring/MonitoringIncidentNotification.php`
- `app/Modules/Admin/UI/Views/email/monitoringIncident.blade.php`
- `app/Modules/Admin/Tests/Monitoring/MonitoringIncidentNotificationTest.php`
- `pint.json`

**Acceptance Criteria:**

- El mail y Slack de un incidente resuelto dicen el nombre, la gravedad y la duración, en inglés y en español.
- El aviso de «en revisión» nombra a quien lo tomó, sin su correo.
- Borde: un mensaje guardado con una contraseña o una traza no aparece en ningún canal.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/MonitoringIncidentNotificationTest.php`

### TASK-013: Envío de los avisos pendientes

`Services/MonitoringIncidentNotifier`: `notifyPending()` busca los incidentes con algo por avisar (gravedad mayor que `notified_severity`, o resueltos y ya avisados sin `resolution_notified_at`), y `notifyAcknowledged(incident)` avisa quién lo tomó. Usa los canales de la gravedad (TASK-002) y los destinos de `config/health.php`, y solo con `HEALTH_NOTIFICATIONS_ENABLED`. Cada canal se envía por separado: si uno falla se reporta y no frena al otro. Se marca como avisado cuando sale al menos un canal; si no sale ninguno, se reintenta en la pasada siguiente. Un objetivo silenciado no avisa.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008, TASK-012

**writeScope:**

- `app/Modules/Admin/Services/MonitoringIncidentNotifier.php`
- `app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php`

**Acceptance Criteria:**

- Un incidente crítico avisa una vez al abrirse y otra al resolverse, por mail y Slack; uno de advertencia, solo por mail.
- Un objetivo silenciado no avisa; si el silencio vence y el incidente sigue abierto, avisa entonces.
- Borde: si Slack falla, el mail sale igual y el error se reporta; si fallan los dos, se reintenta.
- Borde: un incidente que se abrió y se resolvió en silencio nunca avisa.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php`

### TASK-014: Comando que sincroniza los incidentes

`monitoring:sync-incidents` lee el estado (TASK-010), aplica los cambios (TASK-011) y envía los avisos (TASK-013). Los incidentes viven en la base de datos, así que sin ella no habría aviso: si la lectura o la escritura fallan por la base, el comando envía `MonitoringUnavailableNotification` por los canales críticos, como máximo una vez por hora (en caché), y termina con error. Ese aviso es fijo y no incluye la excepción.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-011, TASK-013

**writeScope:**

- `app/Modules/Admin/Console/Commands/SyncMonitoringIncidentsCommand.php`
- `app/Modules/Admin/Notifications/Monitoring/MonitoringUnavailableNotification.php`
- `app/Modules/Admin/Tests/Commands/SyncMonitoringIncidentsCommandTest.php`

**Acceptance Criteria:**

- Un check que falla varias pasadas y se recupera deja un incidente resuelto y exactamente dos avisos.
- Borde: con la base caída sale un solo aviso por hora, sin el texto de la excepción, y el comando termina con error.
- Borde: con los avisos apagados, los incidentes se guardan igual y no se envía nada.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Commands/SyncMonitoringIncidentsCommandTest.php`

### TASK-015: Programar la sincronización y apagar los avisos del paquete

`AdminServiceProvider` registra el comando y lo programa cada minuto justo después de `health:check`, sin `withoutOverlapping()` (la `active_key` única evita duplicados) y fuera del monitor de tareas, y suma `MonitoringIncident` a la poda diaria. En `config/health.php`, `CheckFailedNotification` queda sin canales: así tampoco avisa el botón «Ejecutar checks». `HealthNotificationsTest` pasa a comprobar eso; sus casos de canales, de apagado y de no repetir ya los cubren TASK-002, TASK-013 y TASK-014.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-014

**writeScope:**

- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `config/health.php`
- `app/Modules/Admin/Tests/Monitoring/HealthNotificationsTest.php`
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

**Acceptance Criteria:**

- El schedule tiene `monitoring:sync-incidents` cada minuto, después de `health:check`, y la poda incluye los incidentes.
- Borde: `health:check` con un check fallido y los dos canales configurados ya no envía nada por su cuenta.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthNotificationsTest.php app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

### TASK-016: Detección de anomalías

`Services/MonitoringAnomalyDetector::detect(): list<MonitoringStateData>`. Tarea lenta: su última ejecución programada tardó más de 3 veces la mediana de las anteriores en 30 días (la mediana casi no cambia con unas pocas lentas, así que una tarea que sigue lenta no pasa pronto por normal) y al menos 30 segundos más, con 5 ejecuciones previas como mínimo; las manuales no cuentan. Tabla que crece: en los últimos 7 días creció más del doble que en los 7 anteriores y al menos 10 MB, según `HealthCheckTrends::series()` a 15 días. Los límites vienen de la configuración (TASK-002). Sin datos suficientes devuelve `unknown`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-010

**writeScope:**

- `app/Modules/Admin/Services/MonitoringAnomalyDetector.php`
- `app/Modules/Admin/Tests/Services/MonitoringAnomalyDetectorTest.php`

**Acceptance Criteria:**

- Una tarea que suele tardar 20 s y tarda 90 s es anomalía, y deja de serlo tras una ejecución normal.
- Una tabla que creció 10 MB una semana y 40 MB la siguiente es anomalía, con el nombre de la tabla en `subject`.
- Borde: pasar de 0,1 s a 0,5 s no es anomalía; con menos de 5 ejecuciones o de 15 días de datos, `unknown`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringAnomalyDetectorTest.php`

### TASK-017: Comando horario de anomalías

`monitoring:detect-anomalies` aplica lo que detecta TASK-016 con `kind = anomaly`, siempre de gravedad `warning`. El aviso sale en la siguiente pasada de `monitoring:sync-incidents`. Corre cada hora, al minuto 10, y guarda su salida; es horario porque leer el crecimiento de las tablas cada minuto sería caro.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-011, TASK-015, TASK-016

**writeScope:**

- `app/Modules/Admin/Console/Commands/DetectMonitoringAnomaliesCommand.php`
- `app/Modules/Admin/Tests/Commands/DetectMonitoringAnomaliesCommandTest.php`
- `app/Modules/Admin/Providers/AdminServiceProvider.php`

**Acceptance Criteria:**

- Una tarea lenta abre un incidente de anomalía que se resuelve cuando vuelve a lo normal.
- Borde: una tarea lenta que además falla tiene dos incidentes, uno de cada tipo, y cerrar uno no cierra el otro.
- Borde: la tarea aparece en Tareas programadas con su nombre traducido.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Commands/DetectMonitoringAnomaliesCommandTest.php`

### TASK-018: Política de los incidentes

`MonitoringIncidentPolicy`, unida al modelo con `#[UsePolicy]`: `viewAny` y `view` piden `admin.monitoring.view`; `acknowledge` y `resolve`, `admin.monitoring.runChecks`. Niega crear, editar y borrar.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:**

- `app/Modules/Admin/Policies/MonitoringIncidentPolicy.php`
- `app/Modules/Admin/Tests/Policies/MonitoringIncidentPolicyTest.php`
- `app/Modules/Admin/Models/MonitoringIncident.php`

**Acceptance Criteria:**

- Un lector ve los incidentes y no puede tomarlos ni resolverlos; un operador puede las tres cosas.
- Borde: ni siquiera un operador puede crear, editar o borrar un incidente.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Policies/MonitoringIncidentPolicyTest.php`

### TASK-019: Lista de incidentes en el panel

Recurso `MonitoringIncidentResource` (`/admin/monitoring-incidents`) en el grupo Administración. Es un recurso y no una página propia, porque el modelo es nuestro. Tabla con objetivo, tipo, gravedad, estado, inicio, duración y quién lo atiende; primero los activos y luego los más nuevos. Marca los objetivos silenciados y hasta cuándo. Filtros por estado, gravedad, tipo de objetivo, clase (fallo o anomalía) y período.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-008, TASK-018

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/MonitoringIncidentResource.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidents.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Tables/MonitoringIncidentsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

**Acceptance Criteria:**

- Un lector ve los activos primero, con nombre traducido y duración, y los filtros reducen la lista.
- Sin `admin.monitoring.view` responde 403 y no aparece en el menú.
- Borde: un incidente de un check que ya no existe muestra su nombre guardado; sin incidentes, se ve el estado vacío.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

### TASK-020: Acciones «Lo estoy revisando» y «Resolver»

`Actions/AcknowledgeIncidentAction` y `Actions/ResolveIncidentAction`, con confirmación, sobre `MonitoringIncidentManager` (TASK-009). Tomar un incidente también lo anuncia con `notifyAcknowledged()` (TASK-013). Resolver uno que sigue fallando advierte que no habrá otro aviso hasta que se recupere y vuelva a fallar.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-009, TASK-013, TASK-019

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Actions/AcknowledgeIncidentAction.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Actions/ResolveIncidentAction.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Tables/MonitoringIncidentsTable.php`

**Acceptance Criteria:**

- Un operador toma un incidente crítico: la tabla muestra su nombre y sale un aviso por mail y Slack.
- Borde: un lector no ve las acciones; en uno resuelto no aparece ninguna.
- Borde: si el aviso falla, el incidente queda tomado igual.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

### TASK-021: Detalle del incidente

`Pages/ViewMonitoringIncident` con `Schemas/MonitoringIncidentInfolist`: estado, gravedad, inicio, fin, duración, quién lo tomó y quién lo resolvió, el último mensaje (escapado), si sigue fallando tras resolverse a mano, la línea de tiempo y un enlace al detalle del check o de la tarea. Las dos acciones van en el encabezado. La fila de la lista abre esta página. El enlace del aviso (TASK-012), que hasta entonces abre el check o la tarea, pasa a abrir esta página.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-020

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncident.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Schemas/MonitoringIncidentInfolist.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/MonitoringIncidentResource.php`

**Acceptance Criteria:**

- Muestra la línea de tiempo en orden, con quién hizo cada cosa, y enlaza al detalle del objetivo.
- Borde: un mensaje con HTML se ve como texto; un objetivo que ya no existe no muestra enlace.
- Borde: un incidente inexistente responde 404, y sin permiso, 403.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

### TASK-022: Silenciar y cambiar la gravedad desde el detalle de un check

Trait `Filament/Concerns/ManagesMonitoringTarget`, compartido con las tareas (TASK-023): acciones «Silenciar avisos» (hasta cuándo y motivo obligatorio), «Reactivar avisos» y «Cambiar gravedad», para `admin.monitoring.runChecks`, sobre `MonitoringTargetSettings`. `ViewHealthCheck` las usa y muestra la gravedad, si está silenciado, hasta cuándo, por quién y por qué, y un enlace al incidente activo. En el check `ScheduledTasks` no aparecen, porque se silencia cada tarea.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008, TASK-021

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/ManagesMonitoringTarget.php`
- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/UI/Views/filament/health/view-health-check.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- Un operador silencia `Redis` hasta mañana con un motivo, y la página lo muestra sin ocultar el estado del check.
- Borde: sin motivo, con fecha pasada o a más de 30 días, el formulario marca el error.
- Borde: un lector ve el silencio y la gravedad, pero ninguna acción.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-023: Silenciar y cambiar la gravedad desde el detalle de una tarea

`ViewScheduledTask` usa el trait de TASK-022 con el nombre guardado de la tarea y muestra lo mismo. Además agrega el recurso de incidentes y sus vistas a las rutas que revisa `AdminHardcodedTextTest`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-022

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

**Acceptance Criteria:**

- Un operador silencia `database-backup` y cambia su gravedad, y la página muestra los dos cambios.
- Borde: silenciar una tarea no silencia las demás, y su estado atrasado se sigue viendo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-024: Incidentes en «Requiere atención»

Sección `incidents` en `NeedsAttentionWidget` para `admin.monitoring.view`: cuántos incidentes sin resolver hay y los 5 primeros (críticos antes), con desde cuándo y quién los atiende, y enlace a cada uno y a la lista.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-021

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php`
- `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php`
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

**Acceptance Criteria:**

- Con siete incidentes sin resolver muestra «7» y cinco filas, los críticos primero.
- Borde: sin incidentes o sin permiso, la sección no aparece; los resueltos no cuentan.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

### TASK-025: Documentación de variables y auditoría

`environment.md` y `.env.example`: los avisos ahora son por incidente, uno al abrirse y otro al resolverse, con la gravedad crítica por mail y Slack y la advertencia solo por mail (con Slack como único canal, las advertencias no avisan). `activity-log.md`: los cinco eventos nuevos.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-015

**writeScope:**

- `docs/development/environment.md`
- `.env.example`
- `docs/architecture/modules/activity-log.md`

**Acceptance Criteria:**

- Ya no se describe el límite de un aviso por hora de laravel-health.
- Borde: se explica qué pasa con las advertencias cuando solo hay Slack.

**validateCommand:** `grep -q 'monitoring_incident_acknowledged' docs/architecture/modules/activity-log.md && ! grep -rqi 'once an hour' docs/development/environment.md`

### TASK-026: Documentación del módulo y gates finales

`docs/architecture/modules/admin.md`: ciclo de un incidente, tablas, servicios, comandos, avisos, silencio, gravedad, anomalías, aviso de base caída y límites conocidos. El mapa de módulos de `CLAUDE.md`. Después PHPStan en todo el proyecto, `vendor/bin/pint --test`, `composer test` y, al final, `composer doctor`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-017, TASK-023, TASK-024, TASK-025

**writeScope:**

- `docs/architecture/modules/admin.md`
- `CLAUDE.md`

**Acceptance Criteria:**

- La sección de monitoreo describe el ciclo completo y reemplaza el párrafo de avisos anterior.
- Borde: la doc dice qué no se avisa: Redis o el scheduler caídos, y objetivos silenciados.
- `composer test` y `composer doctor` pasan sin fallos.

**validateCommand:** `composer test && composer doctor`

## Failure Modes

- Base de datos caída: no se pueden guardar incidentes; sale un aviso fijo por los canales críticos, como máximo uno por hora (TASK-014).
- Redis caído: el caché usa Redis, y el scheduler lo necesita para `withoutOverlapping()` en `health:check`, así que puede no correr nada. Ya pasa hoy y no se resuelve aquí; TASK-014 lo comprueba y TASK-026 lo documenta.
- Scheduler detenido: no hay avisos, como hoy. Hace falta un monitor externo.
- Slack o mail caídos: cada canal va por separado y el error se reporta. Si no sale ninguno, se reintenta al minuto.
- Un check que falla y se recupera muy rápido: las 2 ejecuciones seguidas evitan avisos repetidos.
- `health:check` deja de guardar resultados: pasados 5 minutos el estado es `unknown` y los incidentes no se cierran por error.
- Dos operadores toman el mismo incidente: gana el primero y el segundo no cambia nada.
- Un check o una tarea que se quita del código: su incidente se cierra sin aviso.

## Ship Cut

- El PR es uno solo; los cortes son puntos seguros si hay que parar antes.
- Corte 0 (TASK-001…010): textos, tablas, modelos, auditoría y lectura del estado, sin cambios visibles.
- Corte 1 (+ TASK-011…015): incidentes y avisos funcionando, con los del paquete apagados.
- Corte 2 (+ TASK-018…021): lista, detalle, «Lo estoy revisando» y resolver.
- Corte 3 (+ TASK-022, TASK-023): silenciar y cambiar la gravedad en el panel.
- Corte 4 (+ TASK-016, TASK-017, TASK-024): anomalías y escritorio.
- Corte 5 (+ TASK-025, TASK-026): documentación y gates.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Datos y modelos | TASK-002, TASK-003, TASK-004, TASK-005, TASK-006 |
| Textos y auditoría | TASK-001, TASK-007, TASK-009 |
| Permisos | TASK-008, TASK-009, TASK-018 |
| Ciclo del incidente | TASK-010, TASK-011, TASK-014 |
| Avisos | TASK-012, TASK-013, TASK-015 |
| Anomalías | TASK-016, TASK-017 |
| Panel | TASK-019, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024 |
| Suite completa | TASK-026 |

## Execution Summary

- Tareas: 26
- Capa 0: TASK-001, TASK-007
- Capa 1: TASK-002, TASK-004
- Capa 2: TASK-003, TASK-005, TASK-010
- Capa 3: TASK-006, TASK-008, TASK-012, TASK-016
- Capa 4: TASK-009, TASK-011, TASK-013, TASK-018
- Capa 5: TASK-014, TASK-019
- Capa 6: TASK-015, TASK-020
- Capa 7: TASK-017, TASK-021, TASK-025
- Capa 8: TASK-022, TASK-024
- Capa 9: TASK-023
- Capa 10: TASK-026
- Ruta crítica: TASK-001 → TASK-004 → TASK-005 → TASK-012 → TASK-013 → TASK-020 → TASK-021 → TASK-022 → TASK-023 → TASK-026

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | TASK-002 |
| TASK-004 | TASK-001 |
| TASK-005 | TASK-002, TASK-004 |
| TASK-006 | TASK-005 |
| TASK-007 | — |
| TASK-008 | TASK-003, TASK-007 |
| TASK-009 | TASK-006, TASK-007, TASK-008 |
| TASK-010 | TASK-002 |
| TASK-011 | TASK-006, TASK-008, TASK-010 |
| TASK-012 | TASK-005 |
| TASK-013 | TASK-008, TASK-012 |
| TASK-014 | TASK-011, TASK-013 |
| TASK-015 | TASK-014 |
| TASK-016 | TASK-010 |
| TASK-017 | TASK-011, TASK-015, TASK-016 |
| TASK-018 | TASK-006 |
| TASK-019 | TASK-001, TASK-008, TASK-018 |
| TASK-020 | TASK-009, TASK-013, TASK-019 |
| TASK-021 | TASK-020 |
| TASK-022 | TASK-008, TASK-021 |
| TASK-023 | TASK-022 |
| TASK-024 | TASK-021 |
| TASK-025 | TASK-015 |
| TASK-026 | TASK-017, TASK-023, TASK-024, TASK-025 |
