# Plan: SOC-98: Página de detalle de cada health check

Issue: [SOC-98](https://linear.app/social-hub-ang/issue/SOC-98/feature-add-a-health-check-detail-page-with-history-thresholds-uptime-and-growth-trends) (subtarea de SOC-96) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Cada health check tiene su propia página en `/admin/health/{check}`, que se abre al hacer clic en su tarjeta de la página Salud. Muestra el estado y desde cuándo está así, la última corrida, el valor frente a su umbral (disco, Redis, base, tablas y respaldos), la disponibilidad de 24 horas y 7 días, la línea de tiempo de los cambios de estado y las tendencias de crecimiento con una proyección al límite. Todo sale del historial guardado, sin volver a correr el check. Un resumen diario nuevo guarda los valores de cada día durante 365 días, para que las tendencias pasen de los 7 días del historial.

Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint, Rector (clear-cache, dry, apply), PHPStan sobre `app/Modules/Admin` y la prueba de la tarea; al final `composer test` y `composer doctor`.

## Scope Challenge

- Modo EXPANSION y revisión claude, confirmados por el usuario: el alcance de SOC-98 en Linear más mejoras cercanas (qué hace cada check, relacionados, «Correr los checks» en el detalle, el índice del historial y el enlace desde el detalle de tareas).
- Resumen diario: tabla nueva `health_check_daily_summaries` con un comando programado, elegida por el usuario frente a ampliar `keep_history_for_days` (unos 24 000 registros al día).
- La tarjeta de la página Salud abre el detalle y «Ver detalles» se conserva como vista rápida, a pedido del usuario. Como la tarjeta es del plugin, la página Salud pasa a usar una copia propia de su vista.
- `DatabaseBackupsCheck` guarda la edad del último respaldo, a pedido del usuario, para compararla con su umbral de 26 horas.
- Ya existe: el historial de 7 días con `meta`, la página Salud traducida (`HealthCheckResults::checkLabel()` y `translatedText()`), los umbrales de `module.admin_monitoring.health`, el parcial de tarjetas y los patrones de SOC-97. Es nuevo: la página, tres servicios, tres widgets, el resumen diario y su comando.

## Prerequisites

- SOC-97 fusionado en `main` (commit 8185ded): la estructura `Pages/`, `Widgets/` y `Concerns/` de las páginas personalizadas y `ViewScheduledTask`.
- El store `EloquentHealthResultStore` activo (`config/health.php`) con `keep_history_for_days` = 7, y `health:check` programado cada minuto.
- Rama `soc-98-feature-add-a-health-check-detail-page-with-history`, creada desde `main` con GitButler.

## Non-Goals

- Incidentes, avisos de recuperación, silenciado y severidad (SOC-100), cola en el panel (SOC-99) y reportes PDF o Word (SOC-101).
- Cambiar los umbrales, los checks registrados o cada cuánto corre `health:check`.
- Reemplazar el panel lateral «Ver detalles» del plugin: queda como vista rápida.
- Rellenar resúmenes de días anteriores a la instalación: el primero sale del historial que exista (hasta 7 días, con `--date`).

## Contracts

- Lectura: `HealthCheckHistory` (TASK-007) es la única fuente del estado, la racha, la disponibilidad y los cambios; `HealthCheckTrends` (TASK-008), la de las series y la proyección; `HealthCheckMeasurements` (TASK-004), la de qué número y qué umbral tiene cada check. Los widgets no consultan tablas por su cuenta.
- Umbrales: siempre de `module.admin_monitoring.health` (los mismos que usa `registerHealthChecks()`), salvo las tablas, que traen su máximo en el `meta`.
- Ruta: `ViewHealthCheck::getUrl(['check' => $name])` → `/admin/health/{check}`, con el nombre que guarda el paquete (`UsedDiskSpace`, `Backups`); sin navegación; 404 si el nombre no está registrado.
- Seguridad: la página y cada widget guardan el nombre como `#[Locked]` y exigen `admin.monitoring.view`; «Correr los checks» exige `admin.monitoring.runChecks`.
- Persistencia: `health_check_daily_summaries` (TASK-003), escrita solo por `health:summarize-daily` (TASK-005) con `upsert` por `(check_name, date)`, podada a 365 días por `monitoring-history-prune`; y el `meta` del check de respaldos (TASK-002).
- Registro: Filament descubre la página en `Filament/Pages/`; los widgets los monta la página (TASK-014); `AdminServiceProvider` registra el comando (TASK-005) y su horario y su poda (TASK-006).

## Existing Code Leverage

- `App\Modules\Admin\Filament\Pages\Health\HealthCheckResults`: `checkLabel()` y `translatedText()` para nombres, resúmenes y mensajes traducidos.
- Plugin `shuvroroy/filament-spatie-laravel-health`: su vista de página y su tarjeta (base de la copia), `check-icon` y `status-badge`, y el filtro por nombre exacto de `checkHistory()`.
- `AdminServiceProvider::registerHealthChecks()` y `HEALTH_THRESHOLDS`, y el `model:prune` de `monitoring-history-prune`.
- SOC-97: `ViewScheduledTask` (ruta con parámetro, `#[Locked]`, relacionados), `Concerns/DrawsScheduledTaskCharts`, `ScheduledTaskStatistics` (series y relleno de días) y el parcial `widgets/partials/indicator-card`.
- `BackupManagement::canAccess()` y `ScheduledTasks::getUrl()` para los relacionados.

## Tasks

### TASK-001: Índice por check y fecha en el historial de salud

Migración del módulo Admin que agrega un índice compuesto `(check_name, created_at)` a `health_check_result_history_items`. La tabla recibe una fila por check cada minuto (unas 24 000 al día) y todas las consultas del detalle filtran por check y fecha; hoy solo hay índices en `created_at` y `batch`. La migración del paquete queda en `database/migrations/` sin tocar.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Database/Migrations/2026_12_14_000000_add_check_name_index_to_health_check_result_history_items_table.php`
- `app/Modules/Admin/Tests/Database/HealthHistoryIndexMigrationTest.php`

**Acceptance Criteria:**

- Después de migrar, `Schema::getIndexes()` incluye un índice con las columnas `check_name` y `created_at`, en ese orden.
- Borde: `down()` quita solo ese índice; los de `created_at` y `batch` siguen.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Database/HealthHistoryIndexMigrationTest.php`

### TASK-002: Edad del último respaldo en el check de respaldos

`DatabaseBackupsCheck` guarda en su `meta`, además de `backup_count` y `minimum_size`, `newest_backup_at` (ISO 8601) y `newest_backup_age_hours` (con un decimal), leídos del disco de respaldos. El dato viaja con el resultado guardado en caché (`rememberResultForMinutes`), así que la edad es la del momento en que corrió el check.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Tests/Monitoring/DatabaseBackupsCheckTest.php`
- `app/Modules/Admin/Checks/DatabaseBackupsCheck.php`

**Acceptance Criteria:**

- Con un respaldo de hace 5 horas en el disco falso, el `meta` trae `newest_backup_age_hours` = 5.0 y su fecha.
- Borde: sin respaldos, el check sigue fallando con «No backups found» y el `meta` no trae las claves de edad.
- El resultado en caché conserva las claves nuevas (una segunda corrida dentro del tiempo de caché devuelve el mismo `meta`).

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/DatabaseBackupsCheckTest.php`

### TASK-003: Tabla y modelo del resumen diario de salud

Migración `health_check_daily_summaries` en el módulo Admin: `check_name`, `date`, `status_counts` (json: cuántas corridas hubo por estado), `measurements` (json: por medida, `min`, `max` y `last`), timestamps y único `(check_name, date)`. Modelo `Models/HealthCheckDailySummary` con casts (`date` como fecha inmutable, los json como arrays) y `MassPrunable` a `RETENTION_DAYS = 365`. Incluye su factory (`forCheckOn()`, `withMeasurement()`), que pide Rector (`AddHasFactoryToModelsRector`) y usan las pruebas del comando y de tendencias.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Database/Migrations/2026_12_14_000100_create_health_check_daily_summaries_table.php`
- `app/Modules/Admin/Models/HealthCheckDailySummary.php`
- `app/Modules/Admin/Database/Factories/HealthCheckDailySummaryFactory.php`
- `app/Modules/Admin/Tests/Models/HealthCheckDailySummaryTest.php`

**Acceptance Criteria:**

- Se guarda y se lee un resumen con sus casts: `date` es `CarbonImmutable` y `status_counts` y `measurements` son arrays.
- Borde: un segundo resumen del mismo check y día viola el índice único.
- `prunable()` selecciona solo los resúmenes de hace más de 365 días.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/HealthCheckDailySummaryTest.php`

### TASK-004: Catálogo de medidas y umbrales por check

`Services/HealthCheckMeasurements` dice qué número tiene cada check y contra qué umbral se compara, leído del `meta` guardado, sin volver a correr el check. `forResult(string $checkName, array $meta): list<HealthCheckMeasurementData>`. Medidas: `UsedDiskSpace` (`disk_space_used_percentage`, %, aviso y fallo de `module.admin_monitoring.health`), `RedisMemoryUsage` (`memory_usage`, MB, aviso y fallo), `DatabaseSize` (`database_size`, GB, fallo), `DatabaseTableSize` (una por tabla: `actualSize` frente a `maxSize`, MB) y `Backups` (`newest_backup_age_hours` frente a `backup_max_age_hours`, y `backup_count` sin umbral). `Data/HealthCheckMeasurementData`: `key`, `label` (clave de traducción), `value`, `unit`, `warningAt`, `failureAt` y `usedRatio()` (valor sobre el umbral más alto). Un check sin medidas devuelve una lista vacía.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckMeasurements.php`
- `app/Modules/Admin/Data/HealthCheckMeasurementData.php`
- `app/Modules/Admin/Tests/Services/HealthCheckMeasurementsTest.php`

**Acceptance Criteria:**

- Disco al 72 % devuelve una medida con valor 72, aviso en 70 y fallo en 90 (los de la config); cambiar la config cambia los umbrales.
- `DatabaseTableSize` devuelve una medida por tabla con su propio máximo, y `Backups` la edad frente a 26 h más la cantidad sin umbral.
- Borde: un `meta` sin la clave, con un valor no numérico o de un check sin medidas (`Database`, `Horizon`) devuelve una lista vacía, sin errores.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckMeasurementsTest.php`

### TASK-005: Comando que resume un día de cada check

`Console/Commands/SummarizeHealthChecksCommand` (`health:summarize-daily {--date=}`, por defecto ayer en la zona de la app) agrupa el historial de ese día por check: cuenta las corridas por estado y, con `HealthCheckMeasurements`, guarda el mínimo, el máximo y el último valor de cada medida. Hace `upsert` por `(check_name, date)`, así que correrlo dos veces no duplica. Imprime cuántos checks resumió. El comando se registra en `AdminServiceProvider` en esta tarea, porque la prueba lo llama por su nombre.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003, TASK-004

**writeScope:**

- `app/Modules/Admin/Console/Commands/SummarizeHealthChecksCommand.php`
- `app/Modules/Admin/Tests/Commands/SummarizeHealthChecksCommandTest.php`
- `app/Modules/Admin/Providers/AdminServiceProvider.php`

**Acceptance Criteria:**

- Con corridas de disco de 60 %, 65 % y 62 % en el día, el resumen guarda 3 corridas OK y `{min: 60, max: 65, last: 62}`.
- Correrlo dos veces el mismo día deja un solo resumen por check, con los valores de la última corrida del comando.
- Borde: un día sin historial no crea resúmenes y termina con código 0; un `--date` inválido termina con código 1 y un mensaje.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Commands/SummarizeHealthChecksCommandTest.php`

### TASK-006: Registrar, programar y podar el resumen diario

`AdminServiceProvider` programa el comando (ya registrado en TASK-005) a las 03:40 (antes del prune de las 03:45, que borra lo de más de 7 días) con `storeOutputInDb()`, y agrega `HealthCheckDailySummary` a la lista de modelos de `monitoring-history-prune`. Las pruebas de registro de monitoreo cubren el horario y la poda.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005

**writeScope:**

- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

**Acceptance Criteria:**

- El schedule tiene `health:summarize-daily` a las 03:40, guardando su salida, y `model:prune` incluye `HealthCheckDailySummary`.
- Borde: el resumen corre antes que el prune, así que el día anterior todavía está completo en el historial.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php`

### TASK-007: Historial de un check: estado, desde cuándo, disponibilidad y cambios

`Services/HealthCheckHistory`, solo lectura sobre `health_check_result_history_items`: `latest(string $checkName)` (última corrida), `statusSince(string $checkName)` (inicio de la racha del estado actual), `uptimePercentage(string $checkName, int $hours)` (% de corridas OK en la ventana; `skipped` no cuenta, `null` sin corridas) y `statusChanges(string $checkName, int $days, int $limit = 50)` (cada cambio de estado con su fecha y mensaje, del más nuevo al más viejo). Filtra por nombre exacto, como el plugin.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckHistory.php`
- `app/Modules/Admin/Tests/Services/HealthCheckHistoryTest.php`

**Acceptance Criteria:**

- Con OK, OK, fallo, fallo, la racha actual empieza en el primer fallo y hay 2 cambios (el más nuevo primero, con su mensaje).
- 24 corridas con 18 OK y 6 fallos dan 75 % en 24 h; las corridas de hace más de 24 h no cuentan.
- Borde: un check sin historial devuelve `null` en `latest`, `statusSince` y la disponibilidad, y una lista vacía de cambios; otro check con nombre parecido no se mezcla.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckHistoryTest.php`

### TASK-008: Tendencias de crecimiento y proyección al límite

`Services/HealthCheckTrends`: `series(string $checkName, int $days)` devuelve, por medida, los puntos `{at, value}`. Hasta 7 días usa el historial (el máximo por hora); para períodos más largos usa el resumen diario (`max`) y completa los días que el historial ya tiene. `projection(HealthCheckMeasurementData $measurement, array $points)` ajusta una recta por mínimos cuadrados sobre los valores diarios y devuelve en cuántos días llega al umbral de fallo, o `null`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-004, TASK-005

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckTrends.php`
- `app/Modules/Admin/Tests/Services/HealthCheckTrendsTest.php`

**Acceptance Criteria:**

- Con 7 días de historial y 30 de resúmenes, la serie de 30 días tiene un punto por día y los días recientes salen del historial.
- Disco que sube 1 punto por día desde 78 % con fallo en 90 % proyecta 12 días.
- Borde: menos de 3 días, una tendencia plana o que baja, o una medida sin umbral de fallo devuelven `null`, sin división por cero.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckTrendsTest.php`

### TASK-009: Textos del detalle de checks (inglés y español)

Nuevas claves en `lang/{en,es}/admin/monitoring.php`, bajo `health.detail`: encabezado (estado, «desde hace :time», última corrida, nada guardado), qué hace cada check (`descriptions.*` por nombre en snake case, más `generic`), medidas y unidades, disponibilidad, línea de tiempo, tendencias y proyección («llega al límite en :days días», «sin tendencia de crecimiento»), períodos, relacionados y «Correr los checks». También el nombre y la descripción de la tarea `health:summarize-daily` en `scheduled_tasks`. Una prueba exige descripción para cada check de `health.checks`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`
- `app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

**Acceptance Criteria:**

- Cada clave de `health.checks` tiene `health.detail.descriptions.<clave>` en los dos idiomas, y existe `generic`.
- Borde: las pruebas de paridad y de textos sin traducir siguen pasando, con las mismas claves en `en` y `es`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations tests/Feature/Translation`

### TASK-010: Página de detalle de un check

`Filament/Pages/Health/Pages/ViewHealthCheck` (ruta `/admin/health/{check}`, nombre `health.view`, sin navegación) con la vista `health/view-health-check.blade.php`. Se abre con `admin.monitoring.view`; un nombre que no está en `Health::registeredChecks()` responde 404. Guarda el nombre como propiedad `#[Locked]`. Encabezado: ícono y nombre traducido, qué hace, estado con su mensaje traducido (`HealthCheckResults::translatedText()`), «desde hace» y la última corrida; las medidas frente a su umbral con una barra; relacionados (Respaldos en `Backups` si `BackupManagement::canAccess()`, Tareas programadas en `ScheduledTasks` y `Schedule`). Acción «Correr los checks» para `admin.monitoring.runChecks`, que corre `health:check` como el botón de la página Salud. Sin historial, un estado vacío.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-007, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/UI/Views/filament/health/view-health-check.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- Un lector de monitoreo ve el estado, «desde hace», la última corrida y «Disco 72 %» con aviso en 70 % y fallo en 90 %, todo del historial guardado (`Health` no corre ningún check).
- Borde: un nombre inexistente responde 404, sin `admin.monitoring.view` responde 403 y un check sin historial muestra el estado vacío.
- «Correr los checks» solo aparece con `admin.monitoring.runChecks`; el enlace a Respaldos solo en `Backups` y con permiso de respaldos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-011: Tarjetas de disponibilidad, medida principal y proyección

`Filament/Pages/Health/Widgets/HealthCheckOverview` con su vista, reutilizando el parcial `widgets/partials/indicator-card`: disponibilidad de 24 h y de 7 días, la medida principal frente a su umbral y la proyección («llega al límite en 12 días» o «sin tendencia de crecimiento»). Guarda el nombre del check como `#[Locked]` y exige `admin.monitoring.view`. Un check sin medidas muestra solo las de disponibilidad.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-007, TASK-008, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-overview.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

**Acceptance Criteria:**

- Con 18 de 24 corridas OK en el día, la tarjeta de 24 h muestra 75 %.
- Borde: sin corridas, las tarjetas muestran «—»; un check sin medidas (`Database`) no muestra la de medida ni la de proyección.
- El widget de un check no muestra datos de otro, aunque se cambie el nombre desde el cliente (propiedad bloqueada).

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

### TASK-012: Línea de tiempo de los cambios de estado

`Filament/Pages/Health/Widgets/HealthCheckStatusTimeline` con su vista: los cambios de estado de los últimos 7 días (`HealthCheckHistory::statusChanges()`), cada uno con su insignia, fecha, cuánto duró y el mensaje traducido. Mismo bloqueo y permiso que las tarjetas.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-007, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-status-timeline.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

**Acceptance Criteria:**

- Un check que pasó de OK a fallo y volvió a OK muestra los 3 tramos con su duración, el más nuevo primero.
- Borde: un check que nunca cambió muestra un solo tramo «desde»; sin historial, el estado vacío. El mensaje se muestra escapado.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

### TASK-013: Gráfica de tendencia de las medidas

`Filament/Pages/Health/Widgets/HealthCheckTrendChart` (`ChartWidget` de líneas) con filtro de 7, 30 y 90 días: una serie por medida (una por tabla en `DatabaseTableSize`) y una línea punteada con el umbral de fallo cuando hay uno. Solo se muestra (`canView`) en checks con medidas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

**Acceptance Criteria:**

- Con 30 días de resúmenes de disco, el filtro de 30 días da 30 puntos y una línea de umbral en 90.
- `DatabaseTableSize` da una serie por tabla configurada.
- Borde: un check sin medidas no muestra el widget y uno sin datos muestra el estado vacío de la gráfica.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

### TASK-014: Montar los widgets en la página de detalle

`ViewHealthCheck::getFooterWidgets()` agrega, en orden, las tarjetas, la gráfica y la línea de tiempo, cada uno con el nombre del check (`::make(['checkName' => …])`), en dos columnas desde `md`. La prueba de la página comprueba el orden y que los widgets reciben el check de la página.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-010, TASK-011, TASK-012, TASK-013

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- La página de `UsedDiskSpace` monta las tarjetas, la gráfica y la línea de tiempo en ese orden, con `checkName` = `UsedDiskSpace`.
- Borde: en `Database`, sin medidas, la gráfica no aparece y las otras dos sí.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-015: Tarjetas de la página Salud que abren el detalle

`HealthCheckResults` usa una vista propia, `admin::filament.health.health-check-results`, copia de la del plugin con la tarjeta incluida en la misma vista. Toda la tarjeta lleva a `ViewHealthCheck::getUrl(['check' => $name])` y el enlace «Ver detalles» sigue abriendo el panel lateral como vista rápida. Al ver una corrida guardada (`?run=`) la tarjeta no enlaza, porque el detalle muestra el estado actual. Riesgo: si el plugin cambia su vista en una actualización, hay que revisar la copia (se anota en la doc).

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-010

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/health/health-check-results.blade.php`
- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

**Acceptance Criteria:**

- Cada tarjeta enlaza a `/admin/health/{check}` y conserva «Ver detalles» con su panel lateral e historial.
- Siguen pasando las pruebas existentes de la página Salud: textos traducidos, filtro «Necesitan atención» y permisos.
- Borde: en una corrida guardada las tarjetas no enlazan al detalle.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health`

### TASK-016: El aviso de Salud del detalle de tareas abre su check

Expansión. En `ViewScheduledTask`, el aviso «el check de tareas programadas lo está reportando» enlaza al detalle del check `ScheduledTasks` en vez de a la página Salud general.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-010

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

**Acceptance Criteria:**

- Una tarea atrasada o fallida muestra el aviso con enlace a `/admin/health/ScheduledTasks`.
- Borde: una tarea al día sigue sin mostrar el aviso.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

### TASK-017: Documentación y gates finales

`docs/architecture/modules/admin.md`: la página de detalle de checks (ruta, permisos, widgets), los servicios `HealthCheckMeasurements`, `HealthCheckHistory` y `HealthCheckTrends`, el resumen diario (tabla, comando, horario, retención de 365 días), el índice nuevo, la edad del último respaldo y la vista propia de la página Salud (copia de la del plugin, a revisar al actualizarlo). Después `composer test` y, al final, `composer doctor`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-006, TASK-014, TASK-015, TASK-016

**writeScope:**

- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- La sección de monitoreo describe la página, los servicios, el resumen diario y su programación.
- Borde: la doc dice que la página Salud usa una copia de la vista del plugin y qué revisar al actualizarlo.
- `composer test` y `composer doctor` pasan sin fallos.

**validateCommand:** `composer test && composer doctor`

## Failure Modes

- Check sin historial (recién agregado o después del prune): encabezado con estado vacío, tarjetas con «—» y gráficas vacías, sin errores.
- Nombre de check inexistente o manipulado en la URL: 404; nombre cambiado desde el cliente en un widget: Livewire lo rechaza por estar bloqueado.
- `meta` sin la clave o con un valor no numérico: la medida no se muestra.
- Menos de 3 días de datos o tendencia plana o en baja: «sin tendencia de crecimiento», nunca una proyección negativa ni infinita.
- El comando corre dos veces o falla a medias: `upsert` deja un solo resumen por día; la próxima corrida lo completa.
- El plugin cambia su vista al actualizarse: la copia propia sigue funcionando, pero puede quedar desactualizada; se anota en la doc.

## Ship Cut

- Corte 0 (TASK-001…004, TASK-007, TASK-009): índice, edad de respaldos, tabla, servicios de lectura y textos, sin cambios visibles.
- Corte 1 (+ TASK-010): la página de detalle con encabezado, medidas y relacionados, accesible por URL.
- Corte 2 (+ TASK-011, TASK-012, TASK-014, TASK-015): disponibilidad, línea de tiempo y tarjetas de Salud que abren el detalle.
- Corte 3 (+ TASK-005, TASK-006, TASK-008, TASK-013): resumen diario, tendencias y proyección.
- Corte 4 (+ TASK-016, TASK-017): enlace desde el detalle de tareas, documentación y gates.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Datos y persistencia | TASK-001, TASK-002, TASK-003, TASK-005, TASK-006 |
| Servicios de lectura | TASK-004, TASK-007, TASK-008 |
| Textos | TASK-009 |
| Página y widgets | TASK-010, TASK-011, TASK-012, TASK-013, TASK-014 |
| Integración con otras páginas | TASK-015, TASK-016 |
| Suite completa | TASK-017 |

## Execution Summary

- Tareas: 17
- Capa 0: TASK-001, TASK-002, TASK-003, TASK-009
- Capa 1: TASK-004, TASK-007
- Capa 2: TASK-005, TASK-010, TASK-012
- Capa 3: TASK-006, TASK-008, TASK-015, TASK-016
- Capa 4: TASK-011, TASK-013
- Capa 5: TASK-014
- Capa 6: TASK-017
- Ruta crítica: TASK-002 → TASK-004 → TASK-005 → TASK-008 → TASK-011 → TASK-014 → TASK-017

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | — |
| TASK-004 | TASK-002 |
| TASK-005 | TASK-001, TASK-003, TASK-004 |
| TASK-006 | TASK-005 |
| TASK-007 | TASK-001 |
| TASK-008 | TASK-003, TASK-004, TASK-005 |
| TASK-009 | — |
| TASK-010 | TASK-004, TASK-007, TASK-009 |
| TASK-011 | TASK-004, TASK-007, TASK-008, TASK-009 |
| TASK-012 | TASK-007, TASK-009 |
| TASK-013 | TASK-008, TASK-009 |
| TASK-014 | TASK-010, TASK-011, TASK-012, TASK-013 |
| TASK-015 | TASK-010 |
| TASK-016 | TASK-010 |
| TASK-017 | TASK-006, TASK-014, TASK-015, TASK-016 |
