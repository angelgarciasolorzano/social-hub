# Plan: SOC-94: Monitoreo del sistema con laravel-health, Horizon y schedule-monitor

Issue: [SOC-94](https://linear.app/social-hub-ang/issue/SOC-94/feature-add-system-monitoring-with-a-filament-page-incidents-and) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Se arma el monitoreo con paquetes existentes en lugar de código propio. `spatie/laravel-health` corre cada minuto checks de base de datos, caché, Redis, cola, scheduler, Horizon, Reverb, disco y configuración, guarda el historial y avisa por correo (apagado por defecto); su plugin de Filament muestra la página de salud dentro del panel. `spatie/laravel-schedule-monitor` registra cada ejecución de las tareas programadas y una página propia del panel la muestra. Laravel Horizon administra las colas en Redis con su propio panel en `/horizon`, protegido por su gate `viewHorizon` con una lista de emails, sin pasar por los permisos de Filament. Los permisos nuevos `admin.monitoring.view` y `admin.monitoring.runChecks` aplican solo al panel de Filament. Además: `/up` responde 500 si el último health check falló, contexto por petición en logs y jobs, reporte de excepciones con throttle, `.env.example` y documentación alineados con Redis, y `laravel/nightwatch` instalado y apagado.

Una tarea atómica a la vez; al terminar cada una se resumen cambios y validaciones y se pausa para revisión (.ai/rules/linear.md). Gates por tarea PHP: Pint, Rector (clear-cache, dry, apply) y la prueba de la tarea; `composer doctor` solo al final.

## Scope Challenge

- Modo EXPANSION, revisión claude (confirmados).
- Revisión v2: el usuario pidió no reinventar la rueda; se descartan el módulo `app/Modules/Monitoring/`, la tabla `system_incidents`, el recorder, los listeners de colas y los widgets propios.
- Permisos: solo para el panel de Filament (decisión del usuario). Horizon se controla con su gate `viewHorizon` y una lista de emails.
- Consultas lentas: fuera; las cubre Nightwatch al desplegar. N+1 ya cubierto por `nunomaduro/essentials` (`Model::shouldBeStrict()`).
- Paquetes nuevos aprobados por el usuario al elegir este enfoque: spatie/laravel-health, shuvroroy/filament-spatie-laravel-health, laravel/horizon, spatie/laravel-schedule-monitor, laravel/nightwatch.

## Prerequisites

- Redis local con `phpredis` (ya es la configuración de `.env`).
- Catálogo de autorización sembrado para las pruebas del panel.
- Compatibilidad verificada en Packagist: laravel-health 1.42 y schedule-monitor 4.3 (Laravel 13), plugin 3.5 (Filament ^5), Horizon 5.52 (Laravel ^13).

## Non-Goals

- Módulo de monitoreo propio, tabla de incidentes o widgets de colas en Filament.
- Telescope y Pulse.
- Usar los permisos de Filament para Horizon, o un enlace a Horizon desde el panel.
- Desplegar a Laravel Cloud o activar Nightwatch.
- Oh Dear y notificaciones por Slack.
- Otorgar los roles nuevos a administradores existentes (`admin:user-role grant`).

## Contracts

- Persistencia la dan los paquetes: `health_check_result_history_items` (TASK-002) y `monitored_scheduled_tasks` / `monitored_scheduled_task_log_items` (TASK-003); sus migraciones van en `database/migrations/`.
- Registro: los paquetes se autodescubren (TASK-001); `HorizonServiceProvider` lo registra `horizon:install` (TASK-004); checks, heartbeats, snapshot y podas los registra `AdminServiceProvider` (TASK-008); el plugin lo registra `AdminPanelProvider` (TASK-010); la página de tareas se descubre por `discoverPages`.
- `/up` no corre checks: lee el último resultado guardado (TASK-009).
- Superficies estables: valores de permisos y roles (fijados en TASK-006), `X-Request-Id`, `/up`, `/horizon`.
- Variables de entorno nuevas (TASK-017): `HEALTH_NOTIFICATIONS_ENABLED`, `HEALTH_TO_ADDRESS`, `HORIZON_ALLOWED_EMAILS`, `HORIZON_NOTIFICATION_EMAIL`, `NIGHTWATCH_*`.
- `schedule-monitor:sync` debe correr en cada deploy y después de cambiar el schedule (documentado en TASK-017 y TASK-019).
- Textos solo en `lang/{en,es}/admin/*.php` con paridad.

## Existing Code Leverage

- `AdminServiceProvider::registerBackupSchedule()`: patrón de tareas programadas del módulo.
- `BackupManagement`: patrón de página con `canAccess()` por permiso.
- `AdminPermission` (`requires()`, `area()`), `AdminRole` y `AdminAuthorizationSeeder`.
- `AdminPanelProvider` con `discoverPages` y notificaciones de base de datos.
- `bootstrap/app.php` ya declara `health: '/up'`.
- `tests/Feature/Console/DevProcessConfigurationTest.php` fija los procesos de `composer run dev`.

## Tasks

### TASK-001: Instalar los paquetes de monitoreo

`composer require spatie/laravel-health shuvroroy/filament-spatie-laravel-health laravel/horizon spatie/laravel-schedule-monitor laravel/nightwatch` (aprobados en SOC-94). Versiones verificadas en Packagist: laravel-health 1.42 (Laravel 13), plugin de Filament 3.5 (Filament 5), Horizon 5.52 (Laravel 13), schedule-monitor 4.3 (Laravel 13). Al empezar se revisaron las dos excepciones de avisos de seguridad de `laravel/framework`: Packagist ya corrigió los rangos, así que se quitaron de `composer.json` junto con su sección en `docs/development/backend-commands.md` y su viñeta en `CLAUDE.md`. Horizon reemplaza el proceso `queue` de `composer run dev`, por eso se actualizó `DevProcessConfigurationTest`. `boost:update` agregó las skills `configure-nightwatch` y `configuring-horizon` y actualizó `boost.json`. No se publica configuración todavía.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `composer.json` (modifica)
- `composer.lock` (modifica)
- `tests/Feature/Console/DevProcessConfigurationTest.php` (modifica)

**Acceptance Criteria:**

- `composer show --direct` lista los cinco paquetes.
- `composer audit` no reporta avisos de `laravel/framework` sin las excepciones ni avisos nuevos (los tres de `laravel/mcp` v1.0.0 ya existían).
- Borde: `php artisan test --compact tests/Feature/Console` pasa con los paquetes autodescubiertos y sin configuración publicada.

**validateCommand:** `composer show --direct | grep -cE 'laravel-health|filament-spatie-laravel-health|laravel/horizon|schedule-monitor|nightwatch' | grep -q 5 && php artisan test --compact tests/Feature/Console`

### TASK-002: Publicar configuración y migración de laravel-health

Publicar `config/health.php` y la migración de `health_check_result_history_items` (los migrations de paquetes van en `database/migrations/`, regla de CLAUDE.md). Configurar: `result_stores` con solo `EloquentHealthResultStore` (`keep_history_for_days` 7); `notifications.enabled` desde `HEALTH_NOTIFICATIONS_ENABLED` (por defecto `false`), mail a `HEALTH_TO_ADDRESS` (nombre que trae el paquete); se agregó `down()` a la migración publicada, `throttle_notifications_for_minutes` 60.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `config/health.php` (nuevo)
- `database/migrations/2026_12_10_175653_create_health_tables.php` (nuevo)

**Acceptance Criteria:**

- `php artisan migrate` crea `health_check_result_history_items` y `migrate:rollback` la borra.
- `config('health.result_stores')` contiene solo el store de Eloquent.
- Borde: sin `HEALTH_NOTIFICATIONS_ENABLED`, las notificaciones quedan apagadas.

**validateCommand:** `php artisan migrate --pretend && php artisan config:show health.notifications.enabled`

### TASK-003: Publicar configuración y migración de schedule-monitor

Publicar `config/schedule-monitor.php` y la migración de `monitored_scheduled_tasks` y `monitored_scheduled_task_log_items`. `delete_log_items_older_than_days` en 30. Sin Oh Dear (sin token configurado).

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `config/schedule-monitor.php` (nuevo)
- `database/migrations/2026_12_10_185856_create_schedule_monitor_tables.php` (nuevo)

**Acceptance Criteria:**

- Tras `migrate` y `php artisan schedule-monitor:sync`, `schedule-monitor:list` muestra `backup:monitor`, `trusted-devices:purge` y `activity-log:purge`.
- `migrate:rollback` borra las dos tablas.
- Borde: sin `OH_DEAR_API_TOKEN`, `schedule-monitor:sync` no intenta conectarse a Oh Dear.

**validateCommand:** `php artisan migrate --pretend && php artisan config:show schedule-monitor.delete_log_items_older_than_days`

### TASK-004: Instalar Horizon (`horizon:install`)

`php artisan horizon:install`: crea `config/horizon.php` y `app/Providers/HorizonServiceProvider.php` (proveedor global, permitido por SOC-42) y lo registra en `bootstrap/providers.php`. Un supervisor para la cola `default` en la conexión `redis` (valores generados: `tries` 1, `timeout` 60 < `retry_after` 90). `horizon:install` reescribe `bootstrap/providers.php` completo (sin `declare`, sin imports y en otro orden): se restauró el archivo y solo se agregó `HorizonServiceProvider` al final.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `config/horizon.php` (nuevo)
- `app/Providers/HorizonServiceProvider.php` (nuevo)
- `bootstrap/providers.php` (modifica)

**Acceptance Criteria:**

- `php artisan horizon:status` responde (inactive si no corre) y `php artisan route:list --path=horizon` muestra las rutas.
- `config('horizon.environments.local')` define un supervisor sobre `default`.
- Borde: `.env.testing` (`QUEUE_CONNECTION=sync`) no cambia y `composer test` no necesita Redis para Horizon.

**validateCommand:** `php artisan route:list --path=horizon && php artisan config:show horizon.defaults`

### TASK-005: Permisos y roles de monitoreo (solo para el panel)

`AdminPermission`: `AdminMonitoringView = 'admin.monitoring.view'` (ver salud y tareas programadas) y `AdminMonitoringRunChecks = 'admin.monitoring.runChecks'` (correr checks desde el panel; requiere View; no sensible). `AdminRole`: `AdminMonitoringReader = 'admin-monitoring-reader'` (View) y `AdminMonitoringOperator = 'admin-monitoring-operator'` (View + RunChecks). Agregarlos a `requires()` y al seeder. Horizon no usa estos permisos. Al implementarla hubo que actualizar cuatro pruebas que fijan el catálogo completo o la lista de áreas (`AdminAnnouncementAuthorizationEnumsTest`, `AdminRoleManagementAuthorizationEnumsTest`, `EditsRolePermissionsTest`, `ViewUserTest`). `AdminTranslationKeysTest` falla hasta TASK-006.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Enums/AdminPermission.php` (modifica)
- `app/Modules/Admin/Enums/AdminRole.php` (modifica)
- `app/Modules/Admin/Database/Seeders/AdminAuthorizationSeeder.php` (modifica)

**Acceptance Criteria:**

- `AdminPermission::AdminMonitoringRunChecks->requires()` es `[AdminMonitoringView]` y `area()` es `monitoring`.
- `AdminAuthorizationSeederTest` pasa con los dos permisos y los dos roles de sistema.
- Borde: el seeder sobre un catálogo existente no cambia roles ya creados.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Database/AdminAuthorizationSeederTest.php app/Modules/Admin/Tests/Enums`

### TASK-006: Textos de permisos y roles, y prueba de identificadores

En `lang/{en,es}/admin/roles.php`: `catalog.permissions.admin_monitoring_view|admin_monitoring_run_checks`, `catalog.roles.admin_monitoring_reader|admin_monitoring_operator` y `catalog.areas.monitoring`. Crear `AdminMonitoringAuthorizationEnumsTest` siguiendo `AdminBackupAuthorizationEnumsTest`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005

**writeScope:**

- `app/Modules/Admin/Tests/Enums/AdminMonitoringAuthorizationEnumsTest.php` (nuevo)
- `lang/en/admin/roles.php` (modifica)
- `lang/es/admin/roles.php` (modifica)

**Acceptance Criteria:**

- La prueba fija `admin.monitoring.view`, `admin.monitoring.runChecks`, `admin-monitoring-reader` y `admin-monitoring-operator`.
- Borde: `AdminPermission::tryFrom('admin.monitoring.manage')` es `null`.
- `RolePermissionMatrixTest` y `AdminTranslationKeysTest` siguen pasando con el área nueva.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Enums/AdminMonitoringAuthorizationEnumsTest.php app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/RolePermissionMatrixTest.php`

### TASK-007: Textos de las páginas de monitoreo

Crear `lang/{en,es}/admin/monitoring.php`: `navigation_group` (mismo valor que Backups, "Administration"/"Administración", para compartir grupo), `health.navigation_label`, y `scheduled_tasks.*` (título, etiqueta, formato de fecha, `never`, columnas, estados `finished`/`failed`/`running`/`never_ran` y estado vacío).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/en/admin/monitoring.php` (nuevo)
- `lang/es/admin/monitoring.php` (nuevo)

**Acceptance Criteria:**

- `AdminTranslationKeysTest` pasa con las mismas claves en ambos idiomas.
- Ningún texto en español queda en inglés salvo nombres propios.
- Borde: nada nuevo en `resources/lang` ni en `resources/js`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-008: Registrar los health checks y sus tareas programadas

En `AdminServiceProvider`, `registerHealthChecks()` con `Health::checks([...])`: `DatabaseCheck`, `CacheCheck`, `RedisCheck`, `QueueCheck`, `ScheduleCheck`, `HorizonCheck`, `ReverbCheck` y `UsedDiskSpaceCheck`; `DebugModeCheck` y `EnvironmentCheck` solo en producción (en local siempre fallarían). Nombres verificados en `vendor/spatie/laravel-health/src/Checks/Checks/` (la documentación decía `DbConnectionCheck`; la clase real es `DatabaseCheck`). `registerMonitoringSchedule()`: `health:check` (sin solaparse), `health:schedule-check-heartbeat` y `health:queue-check-heartbeat` cada minuto con `doNotMonitor()` para no llenar el log de schedule-monitor, `horizon:snapshot` cada cinco minutos y `model:prune` a las 03:45 para `HealthCheckResultHistoryItem` y `MonitoredScheduledTaskLogItem`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-003, TASK-004

**writeScope:**

- `app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php` (nuevo)
- `app/Modules/Admin/Providers/AdminServiceProvider.php` (modifica)

**Acceptance Criteria:**

- Fuera de producción, `Health::registeredChecks()` contiene los ocho checks en ese orden.
- `Schedule::events()` contiene los tres comandos cada minuto, `horizon:snapshot` cada cinco minutos y la poda diaria; `AdminBackupScheduleTest` sigue pasando.
- Falla: con un check que devuelve `failed`, `health:check --no-notification` guarda un resultado `failed` en `health_check_result_history_items`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthCheckRegistrationTest.php app/Modules/Admin/Tests/Backups/AdminBackupScheduleTest.php`

### TASK-009: `/up` responde 500 si el último health check falló

Listener `FailHealthRouteOnFailingChecks` de `DiagnosingHealth` (en Admin): lee los últimos resultados del `ResultStore` (sin correr checks, para que `/up` siga siendo barato) y lanza si alguno está en `failed`. Sin resultados guardados, no lanza. Registrarlo en `AdminServiceProvider`. Confirmar en el código del paquete el método para leer los últimos resultados (`latestResults()` / `containsFailingCheck()`).

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008

**writeScope:**

- `app/Modules/Admin/Listeners/FailHealthRouteOnFailingChecks.php` (nuevo)
- `app/Modules/Admin/Tests/Monitoring/HealthRouteTest.php` (nuevo)
- `app/Modules/Admin/Providers/AdminServiceProvider.php` (modifica)

**Acceptance Criteria:**

- Con el último lote de resultados en `ok`, `GET /up` responde 200.
- Con un resultado `failed` en el último lote, `GET /up` responde 500.
- Borde: sin historial (instalación nueva) `GET /up` responde 200.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthRouteTest.php`

### TASK-010: Página de salud en el panel con permisos

Registrar `FilamentSpatieLaravelHealthPlugin::make()` en `AdminPanelProvider` con `->authorize(...)` (`admin.monitoring.view`), `->authorizeRunChecks(...)` (`admin.monitoring.runChecks`), `->navigationGroup()` y `->navigationLabel()` desde `TranslatedText::of('admin/monitoring...')`. Correr `php artisan filament:assets` si el plugin publica assets.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-005, TASK-007

**writeScope:**

- `app/Modules/Admin/Tests/Monitoring/HealthPageAccessTest.php` (nuevo)
- `app/Modules/Admin/Providers/AdminPanelProvider.php` (modifica)

**Acceptance Criteria:**

- Un administrador con `admin-monitoring-reader` abre la página de salud y no ve la acción de correr checks.
- Uno con `admin-monitoring-operator` ve y ejecuta la acción.
- Falla: uno sin permisos recibe 403 y la página no aparece en la navegación; `AdminPanelConfigurationTest` sigue pasando.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/HealthPageAccessTest.php app/Modules/Admin/Tests/Filament`

### TASK-011: Acceso a Horizon y avisos de espera larga

En `HorizonServiceProvider::gate()`: `viewHorizon` permite a los usuarios (guard `web`) cuyo email está en `config('horizon.allowed_emails')`, que viene de `HORIZON_ALLOWED_EMAILS` (lista separada por comas, vacía por defecto). En local sigue abierto (comportamiento de Horizon). `Horizon::routeMailNotificationsTo()` solo si `HORIZON_NOTIFICATION_EMAIL` está definido; `waits` de `redis:default` en 60 s.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004

**writeScope:**

- `tests/Feature/Horizon/HorizonAccessTest.php` (nuevo)
- `app/Providers/HorizonServiceProvider.php` (modifica)
- `config/horizon.php` (modifica)

**Acceptance Criteria:**

- En entorno `production`, un usuario cuyo email está en la lista abre `/horizon` con 200.
- Falla: un usuario fuera de la lista, o un invitado, recibe 403.
- Borde: con la lista vacía nadie entra fuera de local.

**validateCommand:** `php artisan test --compact tests/Feature/Horizon/HorizonAccessTest.php`

### TASK-012: Horizon en `composer run dev` (absorbida por TASK-001)

Horizon 5.52 registra su propio dev command (`DevCommands::artisan('horizon', 'horizon')`) y quita `queue` (`DevCommands::except('queue')`) al autodescubrirse, así que no hace falta código. `DevProcessConfigurationTest` se actualizó en TASK-001 porque fallaba al instalar el paquete. Esta tarea solo verifica.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-011

**writeScope:**


**Acceptance Criteria:**

- `php artisan dev list` muestra `horizon` y no `queue`.
- `DevProcessConfigurationTest` exige `reverb`, `horizon` y `vite` y rechaza `queue`.
- Borde: la prueba de `BROADCAST_CONNECTION=reverb` en `.env.example` sigue pasando.

**validateCommand:** `php artisan test --compact tests/Feature/Console/DevProcessConfigurationTest.php`

### TASK-013: Página de tareas programadas en el panel

`ScheduledTasks` (Page en `Filament/Pages/Monitoring/`, descubierta por el panel) con una tabla de solo lectura sobre `Spatie\ScheduleMonitor\Models\MonitoredScheduledTask`: nombre, cron, último inicio, último fin, último fallo y un badge de estado (falló si el último fallo es posterior al último fin). `canAccess()` con `admin.monitoring.view`. Usar `content()` con una tabla embebida para no crear vista Blade; si Filament 5 no lo permite, la vista entra en esta tarea en lugar del archivo de tabla. Textos en `admin/monitoring.scheduled_tasks.*` (TASK-007). Agregar `app/Modules/Admin/Filament/Pages/Monitoring` a `ADMIN_TRANSLATED_PATHS` de `AdminHardcodedTextTest`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-005, TASK-007

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Monitoring/ScheduledTasks.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/Monitoring/Tables/ScheduledTasksTable.php` (nuevo)
- `app/Modules/Admin/Tests/Monitoring/ScheduledTasksPageTest.php` (nuevo)

**Acceptance Criteria:**

- Tras `schedule-monitor:sync`, un lector ve las tareas del proyecto en la tabla.
- Una tarea cuyo último fallo es posterior a su último fin muestra el badge de fallo en color de peligro.
- Falla: sin `admin.monitoring.view`, 403 y sin entrada en la navegación.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Monitoring/ScheduledTasksPageTest.php`

### TASK-014: Middleware global de contexto de petición

`AddRequestContext` (global con `$middleware->append()` en `bootstrap/app.php`): `Context::add('request_id', (string) Str::uuid())` siempre generado, `Context::add('surface', 'admin' | 'app')` según la ruta, y header de respuesta `X-Request-Id`. El contexto viaja solo a los jobs encolados.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Http/Middleware/AddRequestContext.php` (nuevo)
- `tests/Feature/Http/AddRequestContextTest.php` (nuevo)
- `bootstrap/app.php` (modifica)

**Acceptance Criteria:**

- Una petición a `/` responde con `X-Request-Id` y `surface` = `app`; una a `/admin/login` da `admin`.
- Un job despachado en la petición recibe el mismo `request_id`.
- Falla/borde: un `X-Request-Id` enviado por el cliente se ignora.

**validateCommand:** `php artisan test --compact tests/Feature/Http/AddRequestContextTest.php`

### TASK-015: Usuario autenticado en el contexto

Listener global `AddAuthenticatedUserToContext` de `Illuminate\Auth\Events\Authenticated`: `Context::add('user_id', ...)` y `Context::add('guard', $event->guard)`. Laravel lo descubre solo en `app/Listeners` (`event:list` lo muestra); no se registra a mano en `AppServiceProvider` porque se ejecutaría dos veces. Cubre los guards `web` y `admin`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Listeners/AddAuthenticatedUserToContext.php` (nuevo)
- `tests/Feature/Context/AuthenticatedUserContextTest.php` (nuevo)

**Acceptance Criteria:**

- Una petición autenticada en la app deja `user_id` y `guard` = `web`.
- Una petición del panel deja `guard` = `admin`.
- Borde: un invitado no deja `user_id`.

**validateCommand:** `php artisan test --compact tests/Feature/Context/AuthenticatedUserContextTest.php`

### TASK-016: Reporte de excepciones con throttle y sin duplicados

En `withExceptions()`: `$exceptions->dontReportDuplicates()` y `$exceptions->throttle(fn (Throwable $e) => Limit::perMinute(30)->by($e::class))`. Confirmar la firma con `search-docs` antes.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-014

**writeScope:**

- `tests/Feature/Exceptions/ExceptionReportingTest.php` (nuevo)
- `bootstrap/app.php` (modifica)

**Acceptance Criteria:**

- Reportar la misma instancia dos veces escribe un solo log.
- Más de 30 excepciones de una clase en un minuto se recortan a 30.
- Borde: clases distintas no comparten el límite.

**validateCommand:** `php artisan test --compact tests/Feature/Exceptions/ExceptionReportingTest.php`

### TASK-017: Variables de entorno: Redis, salud, Horizon y Nightwatch

`.env.example`: `SESSION_DRIVER`, `QUEUE_CONNECTION` y `CACHE_STORE` en `redis`; `HEALTH_NOTIFICATIONS_ENABLED=false`, `HEALTH_TO_ADDRESS=`, `HORIZON_ALLOWED_EMAILS=`, `HORIZON_NOTIFICATION_EMAIL=`, `NIGHTWATCH_ENABLED=false`, `NIGHTWATCH_TOKEN=` y las tasas de muestreo de Nightwatch (confirmar nombres con `search-docs` o el config del paquete). `.env.testing`: `NIGHTWATCH_ENABLED=false`. `docs/development/environment.md`: Redis requerido, Horizon en desarrollo, `schedule-monitor:sync` en cada deploy y cómo activar Nightwatch.

**Type:** chore · **Effort:** S · **Agent:** general-purpose · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-001, TASK-002, TASK-011

**writeScope:**

- `.env.example` (modifica)
- `.env.testing` (modifica)
- `docs/development/environment.md` (modifica)

**Acceptance Criteria:**

- `.env.example` tiene `redis` en las tres variables y todas las variables nuevas que leen `config/health.php` y `config/horizon.php`.
- `DevProcessConfigurationTest` sigue pasando (lee `.env.example`).
- Borde: `composer test` pasa sin conexión a Nightwatch.

**validateCommand:** `grep -cE '^(SESSION_DRIVER|QUEUE_CONNECTION|CACHE_STORE)=redis' .env.example | grep -q 3 && php artisan test --compact tests/Feature/Console/DevProcessConfigurationTest.php`

### TASK-018: Documentar el monitoreo en Admin y en las guías

`docs/architecture/modules/admin.md`: sección de monitoreo (página de salud, tareas programadas, permisos y roles nuevos, `/up`, Horizon fuera del panel con su gate). `.ai/guidelines/foundation.blade.php`: agregar los paquetes aprobados en SOC-94 a la lista de paquetes instalados y regenerar CLAUDE.md/AGENTS.md con `php artisan boost:update`. Fila de Admin en el mapa de módulos de `CLAUDE.md`: mencionar el monitoreo.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-009, TASK-010, TASK-012, TASK-013

**writeScope:**

- `docs/architecture/modules/admin.md` (modifica)
- `.ai/guidelines/foundation.blade.php` (modifica)
- `CLAUDE.md` (modifica)

**Acceptance Criteria:**

- `admin.md` lista `admin.monitoring.view`, `admin.monitoring.runChecks` y los dos roles con su comando para otorgarlos.
- CLAUDE.md y AGENTS.md nombran los paquetes nuevos y siguen sincronizados con la guía.
- Borde: la documentación no nombra clases ni comandos que no existan.

**validateCommand:** `grep -q 'admin.monitoring.view' docs/architecture/modules/admin.md && grep -q 'laravel/horizon' CLAUDE.md`

### TASK-019: README: requisitos y arranque

Agregar Redis (con `phpredis`) a los requisitos, Horizon en el arranque local y `schedule-monitor:sync` después de migrar.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-012, TASK-017

**writeScope:**

- `README.md` (modifica)

**Acceptance Criteria:**

- El README pide Redis y explica que `composer run dev` arranca Horizon.
- Incluye `php artisan schedule-monitor:sync` en el setup.
- Borde: no menciona `queue:listen` como proceso de desarrollo.

**validateCommand:** `grep -q 'schedule-monitor:sync' README.md && ! grep -q 'queue:listen' README.md`

### TASK-020: Rol de operador de monitoreo para Angel en local

`AdminUserSeeder` asigna `admin-monitoring-operator` a la cuenta local de Angel, como ya hace con `admin-backups-operator`, para probar las páginas de Salud y Tareas programadas sin otorgar el rol a mano. Actualizar la prueba del seeder y la lista de roles de Angel en `admin.md`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-005, TASK-018

**writeScope:**

- `app/Modules/Admin/Database/Seeders/AdminUserSeeder.php` (modifica)
- `app/Modules/Admin/Tests/Database/AdminUserSeederTest.php` (modifica)
- `docs/architecture/modules/admin.md` (modifica)

**Acceptance Criteria:**

- En `local` y `testing`, Angel tiene `admin-monitoring-operator` y los permisos `admin.monitoring.view` y `admin.monitoring.runChecks`.
- Correr el seeder dos veces no duplica la asignación.
- Borde: los administradores aleatorios no reciben el rol.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Database/AdminUserSeederTest.php`

## Failure Modes

- BD caída: `/up` no puede leer el último resultado; el listener lanza y responde 500 (correcto).
- Scheduler detenido: `ScheduleCheck` falla en el siguiente `health:check`… que también depende del scheduler; por eso `/up` y Nightwatch son la red de seguridad externa.
- Horizon detenido: `HorizonCheck` falla y la página de salud lo muestra.
- Un nombre de clase de check inferido de la documentación no existe: TASK-008 lo verifica en `vendor/` antes de escribir.
- Olvidar `schedule-monitor:sync` en un deploy: tareas nuevas no aparecen en la página; documentado.

## Ship Cut

- Corte 1 (TASK-001…010): salud con historial, página en el panel y `/up` real.
- Corte 2 (+ TASK-011…013): Horizon protegido y en desarrollo, página de tareas programadas.
- Corte 3 (TASK-014…016): contexto y excepciones; independientes, se pueden adelantar.
- Corte 4 (TASK-017…019): entorno y documentación.

## Test Coverage Map

| Área | Tareas |
| --- | --- |
| Health checks y /up | TASK-008, TASK-009 |
| Página de salud y permisos | TASK-005, TASK-006, TASK-010 |
| Tareas programadas | TASK-003, TASK-013 |
| Horizon | TASK-011, TASK-012 |
| Contexto y excepciones | TASK-014, TASK-015, TASK-016 |

## Execution Summary

- Tareas: 20
- Capa 0: TASK-001, TASK-005, TASK-007, TASK-014, TASK-015
- Capa 1: TASK-002, TASK-003, TASK-004, TASK-006, TASK-010, TASK-016
- Capa 2: TASK-008, TASK-011, TASK-013
- Capa 3: TASK-009, TASK-012, TASK-017
- Capa 4: TASK-018, TASK-019
- Capa 5: TASK-020
- Ruta crítica: TASK-001 → TASK-002 → TASK-008 → TASK-009 → TASK-018 → TASK-020

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | TASK-001 |
| TASK-004 | TASK-001 |
| TASK-005 | — |
| TASK-006 | TASK-005 |
| TASK-007 | — |
| TASK-008 | TASK-002, TASK-003, TASK-004 |
| TASK-009 | TASK-008 |
| TASK-010 | TASK-001, TASK-005, TASK-007 |
| TASK-011 | TASK-004 |
| TASK-012 | TASK-011 |
| TASK-013 | TASK-003, TASK-005, TASK-007 |
| TASK-014 | — |
| TASK-015 | — |
| TASK-016 | TASK-014 |
| TASK-017 | TASK-001, TASK-002, TASK-011 |
| TASK-018 | TASK-009, TASK-010, TASK-012, TASK-013 |
| TASK-019 | TASK-012, TASK-017 |
| TASK-020 | TASK-005, TASK-018 |
