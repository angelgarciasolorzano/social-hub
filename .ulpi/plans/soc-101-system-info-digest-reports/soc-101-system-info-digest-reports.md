# Plan: SOC-101: Página «Sistema», contadores, resumen semanal y reportes

Issue: [SOC-101](https://linear.app/social-hub-ang/issue/SOC-101/feature-add-a-system-info-page-navigation-badges-weekly-digest-and) (subtarea de SOC-96) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

El panel suma una página «Sistema» con versiones, entorno y drivers; contadores en el menú para Salud, Tareas programadas, Cola e Incidentes; y una página «Reportes». Cada lunes sale un resumen de la semana por correo y Slack. Los reportes del sistema, de una tarea, de un check o de los incidentes se piden en PDF o Word desde su página, se generan en la cola, avisan en la campana y se borran a los 30 días.

Todo va en un solo PR. Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint en los archivos propios, Rector (clear-cache, dry, apply), PHPStan en todo el proyecto con código de salida 0 (sin las variables de agente, que cambian su salida) y la prueba de la tarea. Cada tarea toca como máximo 4 archivos: hasta 3 de código más su prueba, o los pares de idioma.

## Scope Challenge

- Modo EXPANSION y revisión claude, elegidos por el usuario: todo SOC-101 más los contadores de «Cola» e «Incidentes». En un solo PR, pedido por el usuario.
- PDF con `chrome-php/chrome` en vez de `spatie/browsershot`, elegido por el usuario: no necesita Node ni Puppeteer. Reemplaza la dependencia aprobada en Linear.
- Página «Reportes» con historial y borrado a los 30 días, elegida por el usuario.
- Propuesto en el plan: los dos formatos parten de un mismo documento de datos. Es lo que garantiza el criterio «mismo contenido».
- Propuesto en el plan: los reportes no incluyen mensajes de error, salidas de comandos ni trazas, porque se comparten con gente que no entra al panel.
- Propuesto en el plan: todos los reportes van por la cola, no solo los largos. Así hay un solo camino que probar y ninguna petición espera a Chrome.
- Propuesto en el plan: el reporte de una tarea llega a 30 días, porque es lo que dura su historial; los demás, a 90.
- Ya existe: la campana del panel, el historial y las tendencias de checks, las estadísticas de tareas, los incidentes y el envío por correo y Slack. Es nuevo: las dependencias, una tabla, los servicios de resumen y reportes, un comando y dos páginas.

## Prerequisites

- SOC-97 a SOC-100 fusionadas en `main`.
- Rama `soc-101-feature-add-a-system-info-page-navigation-badges`, creada desde `main` con GitButler.
- Chrome o Chromium en la máquina que procesa la cola. En local ya está instalado Google Chrome.
- Horizon corriendo para generar reportes, y el scheduler para el resumen semanal y la poda.
- Extensiones `gd`, `zip` y `dom` de PHP, que pide PHPWord. En local están; en CI se confirma con el PR.

## Non-Goals

- Paperdoc, Browsershot, Gotenberg y Cloudflare. Cambiar de driver después es solo configuración.
- Reportes programados, enviados por correo o con enlaces públicos.
- Plantillas o marca editables desde el panel.
- Elegir el día, la hora o los destinatarios del resumen desde el panel.
- Errores y rendimiento por petición, que son de Nightwatch.
- Permisos nuevos y cambios en la aplicación React.

## Contracts

- Permisos: `admin.monitoring.view` para ver «Sistema», los contadores y los reportes, y para pedirlos y descargarlos. Borrar el de otra persona pide `admin.monitoring.runChecks`.
- Escritura: solo `MonitoringReportManager` crea y borra reportes desde el panel; solo `MonitoringReportGenerator` guarda archivos; la poda borra el archivo con el registro.
- Tiempos: los límites de Chrome suman 40 s, el trabajo 50 s, Horizon 60 s y `retry_after` 90 s. Ese orden no se puede invertir.
- Archivos: disco privado, nombre con UUID y descarga siempre por la aplicación. Con varios servidores, el disco debe ser compartido.
- Objetivo de un reporte: el nombre guardado del check o la tarea, nunca el traducido.
- El resumen semanal usa los mismos destinos e interruptor que los incidentes (`HEALTH_NOTIFICATIONS_ENABLED`) y nunca lleva mensajes guardados ni correos de usuarios.
- Registro: `AdminServiceProvider` registra y programa el comando (TASK-012) y la poda (TASK-029); Filament descubre las páginas y el recurso; `vite.config.ts` registra la hoja de estilos (TASK-023).

## Existing Code Leverage

- `SystemHealthWidget::latestHealthCheckCounts()`, `ScheduledTaskMonitor::problemTaskCounts()` y `MonitoringIncident::unresolved()` para los contadores.
- `HealthCheckTrends`, `HealthCheckMeasurements`, `HealthCheckHistory` y `ScheduledTaskStatistics` para el contenido de los reportes.
- `MonitoringIncidentNotifier` y `MonitoringIncidentNotification` para el envío y el estilo de los mensajes.
- `databaseNotifications()`, ya activo en el panel, y `AnnouncementService` como ejemplo de aviso en el idioma de quien lo recibe.
- `MonitoringIncidentResource`, su política y sus acciones para la estructura del recurso.
- `Tests/Support/MonitoringFactories`, `Tests/Support/FakeNotificationChannel` y `storeHealthHistoryRun()` para las pruebas.

## Tasks

### TASK-001: Textos del panel, el resumen y los reportes (inglés y español)

Secciones nuevas en `lang/{en,es}/admin/monitoring.php`: `system_info` (menú, grupos y filas), `navigation_badges` (texto de ayuda de cada contador), `digest` (asunto, líneas y enlace del correo y de Slack) y `reports` (menú, tabla, tipos, formatos, estados, formulario, avisos, y los títulos, tablas y gráficas del documento). También el nombre y la descripción de la tarea `monitoring:send-weekly-digest` en `scheduled_tasks.tasks` y `scheduled_tasks.detail.descriptions`. Una clave que una tarea posterior necesite cambiar se cambia en los dos archivos dentro de esa tarea.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`

**Acceptance Criteria:**

- Cada clave nueva existe en los dos idiomas y los conteos usan plural.
- Borde: siguen pasando las pruebas de paridad y de textos fijos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-002: Instalar las dependencias de los reportes y comprobarlas en PHP 8.5

Instalar `spatie/laravel-pdf:^2.14`, `chrome-php/chrome` y `phpoffice/phpword:^1.4`. Publicar `config/laravel-pdf.php` con `chrome` como driver por defecto y límites que sumen menos que el del trabajo: arranque 10 s, carga 15 s y operación 15 s. Con un script en el scratchpad, fuera del repositorio, generar un PDF con pie y número de página y un `.docx` con una gráfica nativa, para confirmar antes de construir encima que las dos librerías funcionan en PHP 8.5.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `config/laravel-pdf.php`
- `composer.json`
- `composer.lock`

**Acceptance Criteria:**

- El PDF y el `.docx` de prueba se abren y tienen el número de página y la gráfica.
- Borde: con una ruta de Chrome inválida, la excepción aparece dentro del límite de arranque y no deja procesos de Chrome abiertos.
- Si una librería falla o lanza avisos de obsolescencia en PHP 8.5, se detiene la tarea y se consulta antes de seguir.

**validateCommand:** `composer validate --no-check-publish && php artisan config:show laravel-pdf.driver`

### TASK-003: Servicio con la información del sistema

`SystemInformation` devuelve grupos de filas (`SystemInformationData`): versiones de PHP, Laravel, Filament, Livewire, Horizon, laravel-health y schedule-monitor (con `Composer\InstalledVersions`); entorno, modo debug, zona horaria e idioma; drivers de base de datos, caché, cola, sesión, correo y broadcasting; si configuración, rutas, eventos y vistas están en caché; y el estado de Reverb y Horizon según el último resultado guardado de sus checks, sin conectarse a ellos.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/SystemInformation.php`
- `app/Modules/Admin/Data/SystemInformationData.php`
- `app/Modules/Admin/Tests/Services/SystemInformationTest.php`

**Acceptance Criteria:**

- Los valores coinciden con la configuración y las versiones instaladas.
- Borde: sin resultados guardados, Reverb y Horizon salen como «sin datos»; un paquete no instalado sale como «no instalado» sin lanzar una excepción.
- Seguridad: el resultado no contiene hosts, usuarios, contraseñas, rutas del servidor ni `APP_KEY`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/SystemInformationTest.php`

### TASK-004: Página «Sistema»

Página `SystemInfo` (`/admin/system-info`) en el grupo Administración, con una tarjeta por grupo en el estilo de las páginas de monitoreo. Pide `admin.monitoring.view`. Filament la descubre sola.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003

**writeScope:**

- `app/Modules/Admin/Filament/Pages/SystemInfo/SystemInfo.php`
- `app/Modules/Admin/UI/Views/filament/system-info/system-info.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/SystemInfo/SystemInfoTest.php`

**Acceptance Criteria:**

- Un lector de monitoreo ve los grupos en inglés y español.
- Borde: sin `admin.monitoring.view` responde 403 y no aparece en el menú.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/SystemInfo`

### TASK-005: Servicio de los contadores de la navegación

`MonitoringNavigationCounts`, con `#[Scoped]` para calcular cada número una sola vez por petición: checks que fallan en la última ejecución (`SystemHealthWidget::latestHealthCheckCounts()`), tareas atrasadas o fallidas (`ScheduledTaskMonitor::problemTaskCounts()`), incidentes sin resolver y su gravedad más alta (`MonitoringIncident::unresolved()`), y trabajos fallidos en 24 horas. Este último se lee de `failed_jobs`, no de Horizon, para que el menú no dependa de Redis.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/MonitoringNavigationCounts.php`
- `app/Modules/Admin/Tests/Services/MonitoringNavigationCountsTest.php`

**Acceptance Criteria:**

- Cada contador coincide con los datos guardados.
- Borde: sin problemas devuelve null, para que el menú no muestre un cero.
- Pedir cada contador dos veces en la misma petición no repite consultas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringNavigationCountsTest.php`

### TASK-006: Contadores en «Salud» y «Tareas programadas»

`getNavigationBadge()`, `getNavigationBadgeColor()` y `getNavigationBadgeTooltip()` en las dos páginas, en rojo.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-005

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php`
- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php`

**Acceptance Criteria:**

- El número aparece en el menú y coincide con el de la página.
- Borde: sin problemas no hay contador; quien no puede ver el monitoreo no provoca sus consultas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

### TASK-007: Contadores en «Cola» e «Incidentes»

Lo mismo en `QueueMonitor` (trabajos fallidos en 24 horas, en rojo) y en `MonitoringIncidentResource` (sin resolver, en rojo si alguno es crítico y en ámbar si no).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/MonitoringIncidentResource.php`
- `app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php`

**Acceptance Criteria:**

- El color de los incidentes cambia con la gravedad.
- Borde: con Redis caído el menú se sigue mostrando, con el contador de fallidos correcto.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php`

### TASK-008: Separar el envío de avisos de `MonitoringIncidentNotifier`

Mover a `MonitoringNoticeSender` lo que el resumen semanal también necesita: saber si los avisos están activos, enviar por cada canal por separado en el idioma de la aplicación y reportar un canal caído sin la dirección del webhook. `MonitoringIncidentNotifier` lo usa y no cambia su comportamiento.

**Type:** refactor · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/MonitoringNoticeSender.php`
- `app/Modules/Admin/Tests/Services/MonitoringNoticeSenderTest.php`
- `app/Modules/Admin/Services/MonitoringIncidentNotifier.php`

**Acceptance Criteria:**

- Un canal que falla no detiene al otro, y el envío cuenta si al menos uno funcionó.
- Borde: el error reportado nunca contiene la dirección del webhook.
- Las pruebas actuales de `MonitoringIncidentNotifier` pasan sin cambiarlas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringNoticeSenderTest.php app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php app/Modules/Admin/Tests/Commands/SyncMonitoringIncidentsCommandTest.php`

### TASK-009: Disponibilidad de los checks en periodos largos

`HealthCheckHistory` solo alcanza 7 días. `HealthCheckAvailability` calcula el % de ejecuciones en OK de cada check entre dos días con los resúmenes diarios, y lee del historial los días aún sin resumen, como hace `HealthCheckTrends`. Las ejecuciones omitidas no cuentan.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckAvailability.php`
- `app/Modules/Admin/Tests/Services/HealthCheckAvailabilityTest.php`

**Acceptance Criteria:**

- Para 7 días coincide con `HealthCheckHistory::uptimePercentage()` sobre los mismos datos.
- Borde: un check sin ejecuciones en el periodo devuelve null, no 0 %; un día con resumen e historial no se cuenta dos veces.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckAvailabilityTest.php`

### TASK-010: Resumen del monitoreo en un periodo

`MonitoringPeriodSummary` junta, para un rango de días, lo que comparten el resumen semanal y el reporte del sistema (`MonitoringPeriodSummaryData`): disponibilidad por check, incidentes abiertos y resueltos con su duración, tareas con fallos, crecimiento de la base (`HealthCheckTrends::series()`) y fecha del último respaldo, leída del último resultado guardado del check `Backups`, sin consultar S3.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-009

**writeScope:**

- `app/Modules/Admin/Services/MonitoringPeriodSummary.php`
- `app/Modules/Admin/Data/MonitoringPeriodSummaryData.php`
- `app/Modules/Admin/Tests/Services/MonitoringPeriodSummaryTest.php`

**Acceptance Criteria:**

- Cada cifra coincide con los datos de prueba del periodo.
- Borde: un incidente abierto antes del periodo que sigue activo cuenta; uno resuelto antes no.
- Borde: sin datos devuelve valores nulos o listas vacías, sin errores.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringPeriodSummaryTest.php`

### TASK-011: Mensaje del resumen semanal por correo y Slack

`WeeklyMonitoringDigestNotification` con las cifras del periodo y un enlace al panel. Los canales salen de una sección `digest` nueva en `config/monitoring.php`: correo si hay `HEALTH_TO_ADDRESS` y Slack si hay `HEALTH_SLACK_WEBHOOK_URL`. El correo usa la plantilla de los avisos de incidentes.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-010

**writeScope:**

- `app/Modules/Admin/Notifications/Monitoring/WeeklyMonitoringDigestNotification.php`
- `app/Modules/Admin/Tests/Monitoring/WeeklyMonitoringDigestNotificationTest.php`
- `app/Modules/Admin/config/monitoring.php`

**Acceptance Criteria:**

- El correo y Slack muestran las mismas cifras, en inglés y español.
- Borde: una semana sin incidentes ni fallos lo dice, en vez de mostrar listas vacías.
- Seguridad: no incluye mensajes guardados, excepciones ni correos de usuarios, y escapa los nombres para Slack.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/WeeklyMonitoringDigestNotificationTest.php`

### TASK-012: Comando y programación del resumen semanal

`monitoring:send-weekly-digest` envía los 7 días completos anteriores. `AdminServiceProvider` lo registra y lo programa los lunes a las 08:00 (hora de la aplicación), sin solaparse, monitoreado y con su salida guardada. El envío usa `MonitoringNoticeSender`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-008, TASK-011

**writeScope:**

- `app/Modules/Admin/Console/Commands/SendWeeklyMonitoringDigestCommand.php`
- `app/Modules/Admin/Tests/Commands/SendWeeklyMonitoringDigestCommandTest.php`
- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

**Acceptance Criteria:**

- Corrido un lunes, cubre de lunes a domingo de la semana anterior.
- Borde: con los avisos apagados o sin canales no envía nada y termina bien.
- Borde: si fallan todos los canales termina con error, así que la tarea queda fallida y abre un incidente.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Commands/SendWeeklyMonitoringDigestCommandTest.php app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

### TASK-013: Documento neutral de un reporte

Objetos de datos que describen un reporte sin saber de PDF ni de Word: `ReportDocumentData` (título, subtítulo, periodo, fecha, quién lo generó, secciones), `ReportSectionData` (título, texto, datos sueltos y tablas) y `ReportChartData` (líneas o barras, etiquetas, series y unidad). Los dos formatos parten de este documento, y por eso tienen el mismo contenido.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Data/ReportDocumentData.php`
- `app/Modules/Admin/Data/ReportSectionData.php`
- `app/Modules/Admin/Data/ReportChartData.php`
- `app/Modules/Admin/Tests/Data/ReportDocumentDataTest.php`

**Acceptance Criteria:**

- Un documento con secciones, tablas y gráficas se construye con tipos estrictos.
- Borde: una serie con distinto número de valores que de etiquetas se rechaza.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Data/ReportDocumentDataTest.php`

### TASK-014: Tipos, formatos y estados de un reporte

Enums `MonitoringReportType` (`system`, `scheduled_task`, `health_check`, `incidents`), con los periodos que admite cada uno (7 y 30 días; 90 también, salvo las tareas, cuyo historial dura 30), `MonitoringReportFormat` (`pdf`, `docx`, con extensión y tipo MIME) y `MonitoringReportStatus` (`pending`, `ready`, `failed`), con sus textos.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Enums/MonitoringReportType.php`
- `app/Modules/Admin/Enums/MonitoringReportFormat.php`
- `app/Modules/Admin/Enums/MonitoringReportStatus.php`
- `app/Modules/Admin/Tests/Enums/MonitoringReportEnumsTest.php`

**Acceptance Criteria:**

- Cada caso tiene texto en los dos idiomas.
- Borde: 90 días no está entre los periodos del reporte de una tarea.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Enums/MonitoringReportEnumsTest.php`

### TASK-015: Tabla y modelo de los reportes

Tabla `monitoring_reports`: tipo, formato, `target_key` nulo, días del periodo, idioma, estado, disco, ruta, tamaño, `requested_by_user_id` (nulo si se borra la cuenta), `generated_at` y fechas. `MonitoringReport` usa `Prunable` y borra su archivo en `pruning()`, a los 30 días (`RETENTION_DAYS`).

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-014

**writeScope:**

- `app/Modules/Admin/Database/Migrations/2026_12_17_000000_create_monitoring_reports_table.php`
- `app/Modules/Admin/Models/MonitoringReport.php`
- `app/Modules/Admin/Database/Factories/MonitoringReportFactory.php`
- `app/Modules/Admin/Tests/Models/MonitoringReportTest.php`

**Acceptance Criteria:**

- La migración crea y revierte la tabla con sus índices.
- Borde: al podar se borra el archivo, y un archivo que ya no existe no detiene la poda.
- Borde: un reporte sin cuenta que lo pidió se sigue leyendo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/MonitoringReportTest.php`

### TASK-016: Política de los reportes

`MonitoringReportPolicy`, unida al modelo con `#[UsePolicy]`: ver, descargar y crear piden `admin.monitoring.view`; borrar, ser quien lo pidió o tener `admin.monitoring.runChecks`. Niega toda otra escritura.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-015

**writeScope:**

- `app/Modules/Admin/Policies/MonitoringReportPolicy.php`
- `app/Modules/Admin/Tests/Policies/MonitoringReportPolicyTest.php`
- `app/Modules/Admin/Models/MonitoringReport.php`

**Acceptance Criteria:**

- El lector y el operador de monitoreo obtienen lo indicado.
- Borde: un lector no borra el reporte de otra persona, y sin `admin.monitoring.view` nadie ve ni descarga.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Policies/MonitoringReportPolicyTest.php`

### TASK-017: Eventos de auditoría de los reportes

Tres eventos en `ActivityLogAdminEvent`: reporte pedido, descargado y borrado, con sus textos en los dos idiomas.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php`
- `app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php`
- `lang/en/admin/activity-log.php`
- `lang/es/admin/activity-log.php`

**Acceptance Criteria:**

- Los tres eventos aparecen en el catálogo con nombre y descripción.
- Borde: las pruebas del catálogo fallan si falta un idioma.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php app/Modules/Admin/Tests/Translations`

### TASK-018: Contenido del reporte del sistema

`SystemReportBuilder` arma el documento con `SystemInformation` y `MonitoringPeriodSummary`: resumen, versiones y entorno, disponibilidad por check, incidentes, tareas con fallos, gráfica del crecimiento de la base y respaldos.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003, TASK-010, TASK-013

**writeScope:**

- `app/Modules/Admin/Services/SystemReportBuilder.php`
- `app/Modules/Admin/Tests/Services/SystemReportBuilderTest.php`

**Acceptance Criteria:**

- El documento trae las secciones en orden y en el idioma pedido.
- Borde: sin datos del periodo, cada sección lo dice y no hay gráficas vacías.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/SystemReportBuilderTest.php`

### TASK-019: Contenido del reporte de incidentes

`IncidentsReportBuilder`: totales por gravedad y estado, duración media, gráfica de incidentes por día y tabla con objetivo, gravedad, inicio, fin y duración. La tabla lleva como máximo 500 filas, las más nuevas, y dice cuántas quedaron fuera.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-013

**writeScope:**

- `app/Modules/Admin/Services/IncidentsReportBuilder.php`
- `app/Modules/Admin/Tests/Services/IncidentsReportBuilderTest.php`

**Acceptance Criteria:**

- Los totales y la tabla coinciden con los incidentes del periodo.
- Borde: con más de 500 el documento avisa cuántos faltan, y los totales cuentan todos.
- Seguridad: no incluye el mensaje guardado de ningún incidente.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/IncidentsReportBuilderTest.php`

### TASK-020: Contenido del reporte de una tarea

`ScheduledTaskReportBuilder` con `ScheduledTaskStatistics` y `ScheduledTaskMonitor`: qué hace, horario, estado, cifras del periodo, gráficas de duración y de ejecuciones por día, y últimas ejecuciones con fecha, resultado y duración.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-013

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskReportBuilder.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskReportBuilderTest.php`

**Acceptance Criteria:**

- Las cifras coinciden con las de la página de la tarea.
- Borde: una tarea que nunca corrió da un documento válido.
- Seguridad: no incluye la salida del comando ni los mensajes de error.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskReportBuilderTest.php`

### TASK-021: Contenido del reporte de un check

`HealthCheckReportBuilder` con `HealthCheckAvailability`, `HealthCheckMeasurements`, `HealthCheckTrends` y `HealthCheckHistory`: qué revisa, estado, disponibilidad, mediciones frente a sus límites, gráfica de tendencia, cambios de estado de los últimos 7 días e incidentes del periodo.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-009, TASK-013

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckReportBuilder.php`
- `app/Modules/Admin/Tests/Services/HealthCheckReportBuilderTest.php`

**Acceptance Criteria:**

- Las mediciones y límites coinciden con los de la página del check.
- Borde: un check que no mide nada no lleva gráfica ni tabla de mediciones.
- Seguridad: no incluye los mensajes guardados.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckReportBuilderTest.php`

### TASK-022: Gráficas del PDF en SVG

`ReportChartGeometry` convierte un `ReportChartData` en puntos, barras, ejes y etiquetas, y la vista `chart` los dibuja como SVG con leyenda. No usa JavaScript, así que Chrome no tiene que esperar nada.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-013

**writeScope:**

- `app/Modules/Admin/Services/ReportChartGeometry.php`
- `app/Modules/Admin/UI/Views/reports/chart.blade.php`
- `app/Modules/Admin/Tests/Services/ReportChartGeometryTest.php`

**Acceptance Criteria:**

- Los valores extremos caen dentro del área de dibujo y la escala empieza en cero.
- Borde: un solo punto, o todos los valores en cero, no divide entre cero.
- Las etiquetas se escapan en el SVG.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ReportChartGeometryTest.php`

### TASK-023: Diseño del PDF

Vista `document` con portada (logo `public/logo.svg` incrustado, nombre de la app, título, periodo, fecha y quién lo generó), secciones, datos, tablas y gráficas. Estilos con Tailwind en `resources/css/reports.css`, como entrada nueva de Vite, incrustados con `Vite::content()` para que el PDF no pida nada por red. Los encabezados de tabla se repiten en cada página y una fila no se parte.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-022

**writeScope:**

- `app/Modules/Admin/UI/Views/reports/document.blade.php`
- `resources/css/reports.css`
- `vite.config.ts`

**Acceptance Criteria:**

- `npm run build` genera la hoja y solo contiene lo que usan las vistas de reportes.
- Borde: un texto largo sin espacios no se sale de la tabla.
- La vista no tiene direcciones externas de imágenes, fuentes ni scripts.

**validateCommand:** `npm run build && npm run types && php artisan view:cache && php artisan view:clear`

### TASK-024: Generar el PDF

`PdfReportRenderer` recibe el documento y devuelve el archivo con `spatie/laravel-pdf`: A4, encabezado con el nombre de la app y el título, y pie con fecha y número de página.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-023

**writeScope:**

- `app/Modules/Admin/Services/PdfReportRenderer.php`
- `app/Modules/Admin/UI/Views/reports/header.blade.php`
- `app/Modules/Admin/UI/Views/reports/footer.blade.php`
- `app/Modules/Admin/Tests/Services/PdfReportRendererTest.php`

**Acceptance Criteria:**

- Con `Pdf::fake()`, el HTML tiene la portada, todas las secciones y las gráficas.
- Borde: un nombre con HTML sale escapado.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/PdfReportRendererTest.php`

### TASK-025: Generar el Word

`WordReportRenderer` recibe el mismo documento y devuelve un `.docx` editable: portada con logo, estilos de título reales, encabezado, pie con número de página, tablas con encabezado repetido y gráficas nativas de Word. El logo es un PNG nuevo hecho a partir de `public/logo.svg`, porque PHPWord no admite SVG. Los archivos temporales se borran siempre.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-013

**writeScope:**

- `app/Modules/Admin/Services/WordReportRenderer.php`
- `public/logo.png`
- `app/Modules/Admin/Tests/Services/WordReportRendererTest.php`

**Acceptance Criteria:**

- El `.docx` generado se vuelve a abrir con PHPWord y tiene los mismos títulos, tablas y número de gráficas que el documento.
- Borde: `&`, `<` y acentos no corrompen el archivo.
- Borde: si falla a la mitad no quedan archivos temporales.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/WordReportRendererTest.php`

### TASK-026: Generador de reportes

`MonitoringReportGenerator` elige el contenido según el tipo y el formato, lo genera en el idioma del reporte, guarda el archivo y actualiza el registro. El disco sale de una sección `reports` nueva en `config/monitoring.php` (`SOCIALHUB_REPORTS_DISK`, por defecto `local`, que es privado). El nombre del archivo lleva un UUID.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-011, TASK-015, TASK-018, TASK-019, TASK-020, TASK-021, TASK-024, TASK-025

**writeScope:**

- `app/Modules/Admin/Services/MonitoringReportGenerator.php`
- `app/Modules/Admin/Tests/Services/MonitoringReportGeneratorTest.php`
- `app/Modules/Admin/config/monitoring.php`

**Acceptance Criteria:**

- Los cuatro tipos en los dos formatos dejan un archivo y el registro en `ready` con su tamaño.
- Borde: si el check o la tarea ya no existe, lanza una excepción clara y no guarda nada.
- El idioma anterior se restaura aunque falle.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringReportGeneratorTest.php`

### TASK-027: Trabajo en la cola y aviso en la campana

`GenerateMonitoringReport`: un solo intento, límite de 50 segundos (menor que los 60 de Horizon y los 90 de `retry_after`) y `failOnTimeout`. Al terminar o fallar avisa a quien lo pidió con una notificación de la campana en su idioma. La excepción se reporta y no se muestra.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-026

**writeScope:**

- `app/Modules/Admin/Jobs/GenerateMonitoringReport.php`
- `app/Modules/Admin/Tests/Jobs/GenerateMonitoringReportTest.php`

**Acceptance Criteria:**

- Al terminar, quien lo pidió recibe un aviso con el enlace a «Reportes».
- Borde: al fallar o agotar el tiempo queda en `failed` y el aviso no incluye la excepción.
- Borde: si el reporte o la cuenta se borraron mientras esperaba, termina sin error.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Jobs/GenerateMonitoringReportTest.php`

### TASK-028: Pedir, descargar y borrar reportes

`MonitoringReportManager` es el único que crea y borra reportes desde el panel: comprueba la política, valida tipo, objetivo y periodo, limita a 3 reportes pendientes por administrador, envía el trabajo a la cola después de guardar y registra la auditoría. La descarga pasa por la aplicación, nunca por una dirección pública.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-016, TASK-017, TASK-027

**writeScope:**

- `app/Modules/Admin/Services/MonitoringReportManager.php`
- `app/Modules/Admin/Exceptions/MonitoringReportRejectedException.php`
- `app/Modules/Admin/Tests/Services/MonitoringReportManagerTest.php`

**Acceptance Criteria:**

- Pedir, descargar y borrar dejan su evento de auditoría.
- Borde: rechaza un objetivo que no existe, un periodo que el tipo no admite y un cuarto pendiente, sin crear nada.
- Borde: descargar un archivo que falta en el disco da un mensaje claro, no un error 500.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringReportManagerTest.php`

### TASK-029: Poda diaria de los reportes

Sumar `MonitoringReport` al `model:prune` diario de las 03:45 que registra `AdminServiceProvider`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-012, TASK-015

**writeScope:**

- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

**Acceptance Criteria:**

- La tarea `monitoring-history-prune` incluye el modelo y conserva los cuatro que ya tenía.
- Borde: un reporte de 29 días se conserva y uno de 31 se borra con su archivo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php app/Modules/Admin/Tests/Models/MonitoringReportTest.php`

### TASK-030: Acciones de exportar, descargar y borrar

`RequestReportAction` pide formato y periodo en una ventana y recibe el tipo y el objetivo de la página que la usa; en «Reportes» también se elige el tipo. `DownloadReportAction` solo aparece con el reporte listo. `DeleteReportAction` pide confirmación. Las tres usan `MonitoringReportManager`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringReports/Actions/RequestReportAction.php`
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Actions/DownloadReportAction.php`
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Actions/DeleteReportAction.php`

**Acceptance Criteria:**

- Las clases pasan PHPStan; su comportamiento se prueba en la tarea siguiente, donde se conectan a la página.
- Borde: un rechazo del servicio se muestra como aviso y la ventana sigue abierta.

**validateCommand:** `vendor/bin/phpstan analyse --no-progress --memory-limit=2G`

### TASK-031: Página «Reportes»

Recurso `MonitoringReportResource` (`/admin/monitoring-reports`) con la tabla: tipo y objetivo, formato, periodo, estado, tamaño, quién lo pidió, fecha y cuándo se borra, con filtros por tipo y estado. Se actualiza sola mientras haya pendientes. Usa las tres acciones.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-030

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringReports/MonitoringReportResource.php`
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Pages/ListMonitoringReports.php`
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Tables/MonitoringReportsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/Pages/ListMonitoringReportsTest.php`

**Acceptance Criteria:**

- Pedir un reporte lo agrega como pendiente y manda el trabajo a la cola; descargar entrega el archivo.
- Borde: un lector no ve «Borrar» en el reporte de otra persona, y uno fallido no ofrece descarga.
- El número de consultas no crece con las filas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringReports`

### TASK-032: «Exportar» en «Sistema» e «Incidentes»

`RequestReportAction` en el encabezado de `SystemInfo` y de `ListMonitoringIncidents`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-031

**writeScope:**

- `app/Modules/Admin/Filament/Pages/SystemInfo/SystemInfo.php`
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidents.php`
- `app/Modules/Admin/Tests/Filament/Pages/SystemInfo/SystemInfoTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

**Acceptance Criteria:**

- Cada página pide el reporte de su tipo.
- Borde: un periodo alterado en la petición se rechaza.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/SystemInfo app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

### TASK-033: «Exportar» en el detalle de tareas y checks

`RequestReportAction` en el encabezado de `ViewScheduledTask` y `ViewHealthCheck`, junto a las acciones que ya tienen.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-031

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- El reporte queda con el nombre guardado de la tarea o el check, no el traducido.
- Borde: el detalle de una tarea no ofrece 90 días.
- Las acciones anteriores de las dos páginas siguen ahí.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-034: Prueba con Chrome de verdad y textos fijos

Una prueba en `Tests/Browser/`, del grupo `browser` que ya compila Vite y no corre en el CI, genera un PDF real. Se marca como omitida, con su motivo, si no hay Chrome. `AdminHardcodedTextTest` pasa a revisar las páginas, acciones y vistas nuevas.

**Type:** test · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-033, TASK-032

**writeScope:**

- `app/Modules/Admin/Tests/Browser/MonitoringReportPdfTest.php`
- `app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

**Acceptance Criteria:**

- El PDF real tiene más de una página y empieza con `%PDF`.
- Borde: `composer test` no lanza Chrome.

**validateCommand:** `npm run build && vendor/bin/pest app/Modules/Admin/Tests/Browser/MonitoringReportPdfTest.php && php artisan test --compact app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-035: Documentar el entorno y las dependencias

`environment.md`: Chrome en el servidor que procesa la cola, `LARAVEL_PDF_*`, `SOCIALHUB_REPORTS_DISK`, qué disco usar con varios servidores y el resumen semanal. `.env.example` con esas variables. Las dependencias nuevas en `.ai/guidelines/foundation.blade.php`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-012, TASK-028

**writeScope:**

- `docs/development/environment.md`
- `.env.example`
- `.ai/guidelines/foundation.blade.php`

**Acceptance Criteria:**

- Cada variable nueva está en `.env.example` y en la guía.
- Borde: la guía dice qué pasa si falta Chrome: el PDF queda fallido y el Word sigue funcionando.

**validateCommand:** `grep -q SOCIALHUB_REPORTS_DISK .env.example && grep -q LARAVEL_PDF_CHROME_BINARY docs/development/environment.md`

### TASK-036: Documentar el módulo y correr los gates finales

`docs/architecture/modules/admin.md`: página «Sistema», contadores, resumen semanal y reportes; `activity-log.md`: los tres eventos. El mapa de módulos y la lista de paquetes de `CLAUDE.md` y `AGENTS.md`, iguales a la guía. Después Rector, Pint, PHPStan, `composer test`, los checks de frontend por el cambio de Vite y, al final, `composer doctor`.

**Type:** docs · **Effort:** M · **Agent:** general-purpose · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-007, TASK-029, TASK-034, TASK-035

**writeScope:**

- `docs/architecture/modules/admin.md`
- `docs/architecture/modules/activity-log.md`
- `CLAUDE.md`
- `AGENTS.md`

**Acceptance Criteria:**

- La documentación describe el ciclo de un reporte y sus límites.
- `composer test` y `composer doctor` pasan.
- Borde: la lista de paquetes coincide en la guía, `CLAUDE.md` y `AGENTS.md`.

**validateCommand:** `composer test && composer doctor`

## Failure Modes

- Falta Chrome o no arranca: el PDF queda en «Fallido», la excepción se reporta y quien lo pidió recibe un aviso. El Word sigue funcionando.
- El trabajo agota su tiempo: `failOnTimeout` lo marca como fallido. Aparece en «Cola» y se puede pedir otra vez.
- La cola está detenida: el reporte queda pendiente y la página lo muestra; a los 30 días se borra. Los tres pendientes por persona evitan que se acumulen.
- El proceso muere sin aviso, por ejemplo por memoria: el reporte queda pendiente y se puede borrar a mano.
- La web y la cola están en servidores distintos con disco local: la descarga dice que el archivo no está. Se corrige con un disco compartido.
- Fallan el correo y Slack el lunes: el comando termina con error, la tarea queda fallida y abre un incidente. El resumen no se reenvía solo.
- El scheduler está detenido el lunes a las 08:00: ese resumen no sale.
- No se ha compilado Vite: los PDF fallan al no encontrar la hoja de estilos. El despliegue ya compila los recursos antes.
- PHPWord o chrome-php no funcionan bien en PHP 8.5: se descubre en TASK-002, antes de construir encima.

## Ship Cut

- Tras TASK-004: la página «Sistema».
- Tras TASK-007: los contadores del menú.
- Tras TASK-012: el resumen semanal. Hasta aquí, solo las dependencias de TASK-002 sobrarían en un PR sin reportes.
- Tras TASK-031: los reportes completos desde su página.
- Tras TASK-033: exportar desde cada página. TASK-034 a TASK-036 cierran pruebas y documentación.

## Test Coverage Map

- Información y página «Sistema»: TASK-003 y TASK-004.
- Contadores: TASK-005 a TASK-007.
- Resumen semanal: TASK-008 a TASK-012.
- Contenido de los reportes: TASK-018 a TASK-021.
- PDF y Word: TASK-022, TASK-024, TASK-025 y, con Chrome real, TASK-034.
- Ciclo de un reporte: TASK-015 y TASK-026 a TASK-029.
- Permisos y auditoría: TASK-016, TASK-017 y TASK-028.
- Panel: TASK-031 a TASK-033.

## Execution Summary

- Tareas: 36
- Ruta crítica (12): TASK-013 → TASK-022 → TASK-023 → TASK-024 → TASK-026 → TASK-027 → TASK-028 → TASK-030 → TASK-031 → TASK-033 → TASK-034 → TASK-036
- Capa 1: TASK-001, TASK-002, TASK-005, TASK-008, TASK-009, TASK-013, TASK-017
- Capa 2: TASK-003, TASK-006, TASK-010, TASK-014, TASK-019, TASK-020, TASK-021, TASK-022, TASK-025
- Capa 3: TASK-004, TASK-007, TASK-011, TASK-015, TASK-018, TASK-023
- Capa 4: TASK-012, TASK-016, TASK-024
- Capa 5: TASK-026, TASK-029
- Capa 6: TASK-027
- Capa 7: TASK-028
- Capa 8: TASK-030, TASK-035
- Capa 9: TASK-031
- Capa 10: TASK-032, TASK-033
- Capa 11: TASK-034
- Capa 12: TASK-036

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [],
  "TASK-003": [
    "TASK-001"
  ],
  "TASK-004": [
    "TASK-001",
    "TASK-003"
  ],
  "TASK-005": [],
  "TASK-006": [
    "TASK-001",
    "TASK-005"
  ],
  "TASK-007": [
    "TASK-006"
  ],
  "TASK-008": [],
  "TASK-009": [],
  "TASK-010": [
    "TASK-009"
  ],
  "TASK-011": [
    "TASK-001",
    "TASK-010"
  ],
  "TASK-012": [
    "TASK-001",
    "TASK-008",
    "TASK-011"
  ],
  "TASK-013": [],
  "TASK-014": [
    "TASK-001"
  ],
  "TASK-015": [
    "TASK-014"
  ],
  "TASK-016": [
    "TASK-015"
  ],
  "TASK-017": [],
  "TASK-018": [
    "TASK-001",
    "TASK-003",
    "TASK-010",
    "TASK-013"
  ],
  "TASK-019": [
    "TASK-001",
    "TASK-013"
  ],
  "TASK-020": [
    "TASK-001",
    "TASK-013"
  ],
  "TASK-021": [
    "TASK-001",
    "TASK-009",
    "TASK-013"
  ],
  "TASK-022": [
    "TASK-013"
  ],
  "TASK-023": [
    "TASK-022"
  ],
  "TASK-024": [
    "TASK-002",
    "TASK-023"
  ],
  "TASK-025": [
    "TASK-002",
    "TASK-013"
  ],
  "TASK-026": [
    "TASK-011",
    "TASK-015",
    "TASK-018",
    "TASK-019",
    "TASK-020",
    "TASK-021",
    "TASK-024",
    "TASK-025"
  ],
  "TASK-027": [
    "TASK-026"
  ],
  "TASK-028": [
    "TASK-016",
    "TASK-017",
    "TASK-027"
  ],
  "TASK-029": [
    "TASK-012",
    "TASK-015"
  ],
  "TASK-030": [
    "TASK-028"
  ],
  "TASK-031": [
    "TASK-001",
    "TASK-030"
  ],
  "TASK-032": [
    "TASK-004",
    "TASK-031"
  ],
  "TASK-033": [
    "TASK-031"
  ],
  "TASK-034": [
    "TASK-033",
    "TASK-032"
  ],
  "TASK-035": [
    "TASK-012",
    "TASK-028"
  ],
  "TASK-036": [
    "TASK-007",
    "TASK-029",
    "TASK-034",
    "TASK-035"
  ]
}
```
