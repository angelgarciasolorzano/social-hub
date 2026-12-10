# Plan: SOC-93: Rediseñar el dashboard de Filament con KPIs, tendencias y actividad reciente

Issue: [SOC-93](https://linear.app/social-hub-ang/issue/SOC-93/feature-redesign-the-filament-dashboard-around-kpis-trends-and-recent) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Relacionada con: SOC-60, SOC-87, SOC-92

## Overview

Hoy, lo primero que se ve en `/admin` es el saludo de Filament y "Quick access", que repiten la barra lateral. Este plan cambia el dashboard por una página propia de 3 columnas con cinco filas. (1) Indicadores clave con su gráfica y su enlace. (2) Actividad de contenido a todo el ancho. (3) Registros con una dona del estado de las cuentas. (4) Actividad reciente con un bloque "Necesita atención". (5) Anuncios en curso con amistades. Cada widget define su `$sort`, y el trait `FillsDashboardRows` hace que un widget ocupe toda la fila cuando el administrador no puede ver su pareja, así no quedan huecos. Se quitan `AccountWidget`, `AdminQuickLinksWidget` y `OperationalSummaryWidget`, con sus pruebas y textos. `RegistrationSummaryWidget` queda solo en la página de Usuarios.

Se trabaja en el workspace de GitButler existente. Se ejecuta una tarea atómica a la vez; al terminar, se resumen los cambios y las validaciones y se pausa para revisión, como pide .ai/rules/linear.md. La revisión por defecto la hace Claude.

## Scope Challenge

- **Modo:** EXPANSION (confirmado por el usuario).
- **Alcance:** Todo SOC-93: quitar las dos piezas de navegación, fusionar las tarjetas de cuentas, ordenar sin huecos y sumar las seis piezas nuevas. Por la expansión se agregan: un enlace en cada indicador (reemplaza "Quick access"), la variación semanal de posts y comentarios, una tercera porción en la dona (activas sin verificar), las copias viejas (más de 48 horas) en "Necesita atención", el período de 12 meses en el gráfico de contenido y una prueba de composición del dashboard con conteo de consultas.
- **Dona:** La dona muestra el estado de las cuentas (activas verificadas, activas sin verificar y suspendidas), no los usuarios por rol. `UsersPerRoleChart` sigue en la página de Roles.
- **Reutilización:** `PostActivityOverview` y `CommentActivityOverview` muestran un solo post o comentario, así que no sirven para los totales del dashboard: los indicadores usan consultas nuevas con `BuildsDailyActivityCharts`.
- **`RegistrationSummaryWidget`:** `RegistrationSummaryWidget` no se borra, porque la página de Usuarios lo usa. Se fusionan sus tarjetas y deja de descubrirse en el dashboard (`$isDiscovered = false`).
- **`OperationalSummaryWidget`:** `OperationalSummaryWidget` se borra: su contenido pasa a los indicadores, la dona, la actividad reciente y "Necesita atención". La lógica de copias pasa al trait `ReadsDashboardBackupSummary`.
- **Permisos:** Los widgets con modelo piden la policy con `Gate::forUser()` (`viewAny`). Las piezas sin modelo (tarjeta de cuentas del dashboard, copias y revisión de anuncios) usan `AdminPermission`, como ya dice `admin.md`.
- **Aprobación:** Falta que el usuario apruebe el plan antes de implementar.
- **Mejoras de UI:** Tras ver el dashboard terminado (TASK-001 a TASK-021), el usuario pidió tres mejoras: que las tablas sigan a la izquierda y las tarjetas a la derecha sin el espacio vacío entre tarjetas, iconos para que no se vea tan simple, y un diseño para amistades parecido a "Necesita atención" pero no igual. Se suman como TASK-022 a TASK-030 en este mismo plan. El trait `FillsDashboardRows` conserva su nombre para no tocar los seis widgets que lo usan; cambia a columnas.
- **Indicadores clave:** Tras ver el dashboard con las mejoras de UI, el usuario pidió que los 6 indicadores clave se vean profesionales y a tono con el resto. Se reemplazan las tarjetas de Filament por una vista propia en el mismo lugar (fila 1), con el estilo del bloque de amistades. Se suman como TASK-031 a TASK-035.

## Prerequisites

- SOC-92 está en main (commit c41afec2): `Announcement::clickedBy()`, `dismissedBy()` y `hasButton()` existen (verificado).
- `discoverWidgets()` y `discoverPages()` de `AdminPanelProvider` buscan en `Filament/Widgets` y `Filament/Pages` (verificado). Los widgets nuevos se registran solos y la página propia la registra TASK-004.
- Filament 5 tiene `TableWidget`, `Widget::$isDiscovered` y `getColumnSpan()` de instancia, y `Dashboard::getColumns()` se puede sobrescribir (verificado en `vendor/filament`).
- `ActivityLogsTable`, `DescribesActivityLogParties` y `ActivityLogEventCatalog` dan las etiquetas de la actividad reciente sin mostrar contenido (verificado).
- `User::last_login_at` existe y se castea a `immutable_datetime` (verificado).

## Non-Goals

- Filtros globales del dashboard (`HasFiltersForm`) o polling en vivo.
- Mostrar el texto de posts o comentarios en el dashboard.
- Cambiar `UsersPerRoleChart`, `AnnouncementsOverview` u otros widgets de los recursos.
- Nuevos permisos o roles: se usan los que ya existen.
- Caché nueva para las consultas del dashboard, aparte de la de copias que ya existe.
- Cambiar el menú del avatar o la barra lateral.

## Contracts

- **Orden y filas:** Fila 1: `KeyIndicatorsWidget` (full). Fila 2: `ContentActivityChart` (full). Fila 3: `RegistrationsChart` (2) + `AccountStatusChart` (1). Fila 4: `RecentActivityTable` (2) + `NeedsAttentionWidget` (1). Fila 5: `RunningAnnouncementsTable` (2) + `FriendshipsOverviewWidget` (1). El `$sort` sale de `FillsDashboardRows` o del propio widget en las filas 1 y 2.
- **Sin huecos:** Si la pareja de un widget no existe o no se puede ver, el widget devuelve `'full'` en `getColumnSpan()`. Un widget que no se puede ver no se renderiza (`canView()`).
- **Permisos:** Indicadores y "Necesita atención": cada tarjeta o sección tiene su permiso, y el widget se ve si alguna está permitida. Modelos: `Gate::forUser($user)->allows('viewAny', Model::class)`. Sin modelo: `admin.dashboard.view`, `admin.backups.view` y `admin.announcements.review`.
- **Consultas:** Ninguna tabla hace una consulta por fila: `RecentActivityTable` carga `causer` y `subject` de antemano, `RunningAnnouncementsTable` usa `withCount(['clickedBy', 'dismissedBy'])` y "Necesita atención" carga `user`. TASK-019 comprueba que `/admin` hace las mismas consultas con 5 y con 20 filas.
- **Privacidad:** La actividad reciente usa las etiquetas de `DescribesActivityLogParties`, como `ActivityLogsTable`, y nunca el contenido de posts o comentarios.
- **Copias:** El resumen de copias se lee solo con `ReadsDashboardBackupSummary` y el caché `DashboardBackupSummaryCache::KEY`. Si `listBackups()` falla, se reporta con `report()` y solo esa pieza muestra "No disponible".
- **Textos:** Todo texto nuevo está en `lang/en` y `lang/es` (`admin/dashboard.php`), y las vistas Blade usan `__()`.

## Existing Code Leverage

- `BuildsDailyActivityCharts::getDailyActivityChartData()` para las gráficas de 7 días de los indicadores.
- `ReadsAggregateCounts::aggregateCounts()` para la dona, con una sola consulta agregada.
- `RegistrationsChart` (períodos y cubetas) da origen a `BuildsChartDateRanges`, que también usa `ContentActivityChart`.
- `OperationalSummaryWidget` (resumen de copias con caché) da origen a `ReadsDashboardBackupSummary`.
- `ActivityLogsTable`, `DescribesActivityLogParties` y `ActivityLogEventCatalog` para la actividad reciente.
- `AnnouncementsOverview::REVIEW_WAIT_WARNING_DAYS`, los scopes `approved()`, `running()` e `inReview()` y la regla de "—" de los clics de SOC-92, para los anuncios.
- `FriendshipsOverviewWidget` como modelo de un widget de estadísticas descubierto, sin polling.

## Tasks

### Base del dashboard

### TASK-001: Quitar `AccountWidget` y `AdminQuickLinksWidget` del dashboard

Sacar `AccountWidget::class` y `AdminQuickLinksWidget::class` de `->widgets([...])` en `AdminPanelProvider` (y sus `use`). Borrar `AdminQuickLinksWidget` y su prueba `AdminQuickLinksWidgetTest`. La barra lateral y el menú del avatar ya cubren lo que hacían. La vista Blade y los textos se borran en TASK-002 y TASK-018, cuando nada los use. La comprobación de que el panel no registra `FilamentInfoWidget`, que hoy vive en `AdminQuickLinksWidgetTest`, pasa a `DashboardTest` en TASK-004.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. El panel ya no registra `AccountWidget` ni `AdminQuickLinksWidget`: `AdminFilamentTestContext::adminPanel()->getWidgets()` no los contiene.
2. `AdminPanelProvider` no importa ninguna de las dos clases, y `AdminPanelConfigurationTest` y `AdminPanelAccessTest` siguen pasando.
3. Borde: `rg AdminQuickLinksWidget app` solo encuentra la vista Blade (que borra TASK-002), ninguna clase ni prueba.

**writeScope:**

- `app/Modules/Admin/Providers/AdminPanelProvider.php` (modificar)
- `app/Modules/Admin/Filament/Widgets/AdminQuickLinksWidget.php` (borrar)
- `app/Modules/Admin/Tests/Filament/Widgets/AdminQuickLinksWidgetTest.php` (borrar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Providers/AdminPanelProvider.php && php artisan test --compact app/Modules/Admin/Tests/Filament/AdminPanelConfigurationTest.php app/Modules/Admin/Tests/Filament/AdminPanelAccessTest.php`

### TASK-002: Borrar la vista y los textos de Roles de "Quick access"

Borrar `admin-quick-links.blade.php` y la clave `quick_links` de `lang/{en,es}/admin/roles.php` (solo la usaba el enlace a Roles del widget borrado). Los textos `quick_links` de `admin/dashboard.php` se borran en TASK-018, junto con el resto de claves viejas del dashboard. El dataset de `AdminHardcodedTextTest` que nombra `admin/dashboard.quick_links.*` solo usa esas cadenas como ejemplo de código y no cambia.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

1. La vista ya no existe y `rg "quick_links" lang/*/admin/roles.php` no encuentra nada.
2. `AdminTranslationKeysTest` y `AdminHardcodedTextTest` pasan: inglés y español siguen con las mismas claves.
3. Falla: si algún archivo fuera de los borrados aún usa `admin/roles.quick_links`, la prueba de claves falla y la tarea no se cierra.

**writeScope:**

- `lang/en/admin/roles.php` (modificar)
- `lang/es/admin/roles.php` (modificar)
- `app/Modules/Admin/UI/Views/filament/widgets/admin-quick-links.blade.php` (borrar)

**validateCommand:** `vendor/bin/pint --format agent lang/en/admin/roles.php lang/es/admin/roles.php && php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-003: Textos nuevos del dashboard en inglés y español

Agregar a `lang/{en,es}/admin/dashboard.php` las claves de todas las piezas nuevas, en los dos idiomas a la vez:
- `key_indicators`: título; tarjetas `accounts` ("201 cuentas · 100 % verificadas", con `trans_choice`), `active_users`, `posts`, `comments`, `announcements` y `backup`, cada una con su etiqueta, descripción, texto de no disponible y variación contra la semana anterior (`:change`).
- `content_activity_chart`: título, descripción, los tres datasets (posts, comentarios, me gusta) y el estado vacío.
- `account_status_chart`: título, descripción, las tres porciones (activas verificadas, activas sin verificar, suspendidas) y el estado vacío.
- `recent_activity`: título, descripción, columnas, acción "Ver todo el registro" y estado vacío.
- `needs_attention`: título, secciones (anuncios por revisar, cuentas suspendidas, copias de seguridad), los textos de cada problema y el estado "Nada pendiente".
- `running_announcements`: título, columnas (anuncio, presentación, termina, clics, cierres), "sin fin", "no aplica" y estado vacío.
- `chart_filters` (7, 30 y 90 días, 12 meses) y `chart_date_formats` (día, mes), compartidos por los gráficos (TASK-008).
- `registration_summary.accounts` para la tarjeta fusionada de la página de Usuarios (TASK-006).
Las claves viejas se borran en TASK-018.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. Todas las claves nuevas existen en `en` y `es` con la misma forma: `AdminTranslationKeysTest` pasa.
2. Los plurales usan el formato de `trans_choice` que ya usa `operational_summary` (por ejemplo `{1} :count cuenta|[2,*] :count cuentas`).
3. Falla: una clave en un solo idioma hace fallar la prueba de paridad.

**writeScope:**

- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent lang/en/admin/dashboard.php lang/es/admin/dashboard.php && php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-004: Página `Dashboard` propia con grilla de 3 columnas

Crear `Filament/Pages/Dashboard.php`, que extiende `Filament\Pages\Dashboard` y define `getColumns(): ['md' => 2, 'xl' => 3]`, para poder repartir filas en 2/3 + 1/3. `discoverPages()` ya busca en `Filament/Pages`, así que en `AdminPanelProvider` se cambia `->pages([Dashboard::class])` por la clase propia (o se quita, si el descubrimiento basta) y se comprueba que hay una sola ruta `filament.admin.pages.dashboard`. Crear `Tests/Filament/Pages/DashboardTest.php` con: la página responde 200 a un administrador con `admin.dashboard.view`, la grilla tiene 3 columnas en `xl`, y el panel no registra `AccountWidget`, `AdminQuickLinksWidget` ni `FilamentInfoWidget` (la comprobación que se fue con TASK-001). TASK-019 suma la prueba de composición a este archivo.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

1. `/admin` usa la clase propia: `Filament::getCurrentPanel()->getPages()` la contiene y no contiene `Filament\Pages\Dashboard`.
2. `getColumns()` devuelve `['md' => 2, 'xl' => 3]`.
3. Falla: un administrador sin acceso al panel sigue recibiendo la misma respuesta que hoy (redirección al login o 403), y no hay dos rutas para el dashboard.

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Dashboard.php` (crear)
- `app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php` (crear)
- `app/Modules/Admin/Providers/AdminPanelProvider.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Pages/Dashboard.php app/Modules/Admin/Providers/AdminPanelProvider.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php app/Modules/Admin/Tests/Filament/AdminPanelConfigurationTest.php`

### Piezas compartidas

### TASK-005: Concern `ReadsDashboardBackupSummary`

Sacar de `OperationalSummaryWidget` la lectura del resumen de copias (`backupSummary()` con `Cache::remember(DashboardBackupSummaryCache::KEY, ...)`, `summarizeBackups()`, `formatLatestBackupAge()`, `formatBackupDescription()` y `backupSummaryColor()`) a un trait nuevo `Filament/Concerns/ReadsDashboardBackupSummary.php`. Agregar `backupProblems(DashboardBackupSummaryData): list<string>`, que devuelve los textos de lo que falla: destino con problemas, copias no disponibles, ninguna copia, o la última copia con más de `STALE_BACKUP_HOURS = 48` horas (expansión). `OperationalSummaryWidget` usa el trait, sin cambiar lo que muestra, hasta que TASK-017 lo borre. Lo usan `KeyIndicatorsWidget` (TASK-007) y `NeedsAttentionWidget` (TASK-014). Las pruebas del caché y del resumen pasan a `ReadsDashboardBackupSummaryTest`.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. `OperationalSummaryWidgetTest` pasa sin cambios: mismos valores, colores y uso del caché.
2. `backupProblems()` devuelve una lista vacía con un destino sano y copias recientes, y un texto por problema en cada caso de falla (destino con problemas, copias no disponibles, ninguna copia, copia de más de 48 horas).
3. Falla: si `BackupManagementService::listBackups()` lanza una excepción, el trait no la atrapa ni guarda nada en caché. Quien lo llama decide qué mostrar.

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/ReadsDashboardBackupSummary.php` (crear)
- `app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php` (crear)
- `app/Modules/Admin/Filament/Widgets/OperationalSummaryWidget.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/ReadsDashboardBackupSummary.php app/Modules/Admin/Filament/Widgets/OperationalSummaryWidget.php app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php app/Modules/Admin/Tests/Filament/Widgets/OperationalSummaryWidgetTest.php`

### Widgets del dashboard

### TASK-006: Fusionar "Total accounts" y "Verified accounts" en `RegistrationSummaryWidget`

`RegistrationSummaryWidget` también se usa en la página de Usuarios (`ListUsers`, con `showPendingVerification`). Sus dos primeras tarjetas pasan a ser una sola, "201 cuentas · 100 % verificadas" (`admin/dashboard.registration_summary.accounts`), con la gráfica de registros de 7 días. La tarjeta de cuentas pendientes de verificar sigue igual. Un total de 0 muestra "0 cuentas" sin porcentaje (no divide por cero). El porcentaje usa `Number::percentage` con el idioma actual, como `AnnouncementPerformanceOverview`. TASK-019 lo saca del dashboard.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003

**Acceptance Criteria:**

1. Con 201 cuentas y 201 verificadas, la tarjeta muestra "201 accounts · 100% verified" en inglés y el texto equivalente en español. La página de Usuarios muestra esa tarjeta y la de pendientes.
2. Borde: sin cuentas, muestra "0 accounts" sin porcentaje y sin error.
3. `UsersAccountOverviewTest` y `RegistrationSummaryWidgetTest` se actualizan a la tarjeta nueva y pasan.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/RegistrationSummaryWidgetTest.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php app/Modules/Admin/Tests/Filament/Widgets/RegistrationSummaryWidgetTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/RegistrationSummaryWidgetTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php`

### TASK-007: Fila de indicadores clave (`KeyIndicatorsWidget`)

Crear `Filament/Widgets/KeyIndicatorsWidget.php` (`StatsOverviewWidget`, `$sort = 1`, `$columnSpan = 'full'`, sin polling). Cada tarjeta tiene su propio permiso, una gráfica pequeña y un enlace a su sección (esto reemplaza la navegación de "Quick access"):
1. **Cuentas:** "201 cuentas · 100 % verificadas", gráfica de registros de 7 días. Permiso: `admin.dashboard.view` o `viewAny` de `User`, como `RegistrationSummaryWidget`.
2. **Usuarios activos:** usuarios activos con `last_login_at` en los últimos 7 días; la descripción dice cuántos están suspendidos. Gráfica por `last_login_at`. Permiso: `viewAny` de `User`.
3. **Posts de la semana** y 4. **Comentarios de la semana:** conteo de 7 días, gráfica diaria (`BuildsDailyActivityCharts`) y variación contra los 7 días anteriores (expansión). Permisos: `viewAny` de `Post` y de `Comment`.
5. **Anuncios visibles ahora:** `Announcement::query()->approved()->running()->count()`. Permiso: `viewAny` de `Announcement`.
6. **Última copia de seguridad:** con `ReadsDashboardBackupSummary`. Si `listBackups()` falla, la tarjeta dice "No disponible" en `warning` y el error se reporta con `report()`, como hoy. Permiso: `admin.backups.view`.
`canView()` es verdadero si alguna tarjeta se puede ver. Los permisos de modelos se piden con `Gate::forUser()`. Solo las piezas sin modelo (dashboard y copias) usan `AdminPermission`, como dice `admin.md`.

**Type:** feature · **Effort:** L · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-005

**Acceptance Criteria:**

1. Un administrador con todos los permisos ve las 6 tarjetas en orden, cada una con su enlace. Un lector solo de posts ve solo "Posts de la semana".
2. La variación semanal es correcta en tres casos: semana anterior en 0 (no muestra porcentaje), subida y bajada.
3. Falla: si `listBackups()` lanza, solo la tarjeta de copias pasa a "No disponible". Las demás se muestran, y el número de consultas no depende de cuántas filas hay.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php`

### Piezas compartidas

### TASK-008: Concern `BuildsChartDateRanges` a partir de `RegistrationsChart`

Sacar de `RegistrationsChart` los filtros de período y la agrupación por día, semana o mes (`getSelectedRange()`, `getBuckets()` y las constantes `FILTER_*`) a un trait nuevo `Filament/Concerns/BuildsChartDateRanges.php`. El trait también ofrece `chartFilters(): array<string, string>`, con los textos `admin/dashboard.chart_filters.*` de TASK-003, y `bucketCounts(Collection, granularity): list<int>`, que suma filas `DATE(...) => total` en sus cubetas. `RegistrationsChart` lo usa y muestra lo mismo que hoy. Lo usa `ContentActivityChart` (TASK-009).

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-003

**Acceptance Criteria:**

1. `RegistrationsChartTest` pasa sin cambios: mismos filtros, etiquetas, cubetas y estado vacío.
2. `BuildsChartDateRangesTest` cubre los cuatro períodos: 7 y 30 días por día, 90 días por semana y 12 meses por mes, con los límites de inicio y fin.
3. Borde: un filtro desconocido cae en 30 días, como hoy, y una fecha fuera del rango no suma en ninguna cubeta.

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/BuildsChartDateRanges.php` (crear)
- `app/Modules/Admin/Tests/Filament/Concerns/BuildsChartDateRangesTest.php` (crear)
- `app/Modules/Admin/Filament/Widgets/RegistrationsChart.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/BuildsChartDateRanges.php app/Modules/Admin/Filament/Widgets/RegistrationsChart.php app/Modules/Admin/Tests/Filament/Concerns/BuildsChartDateRangesTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/BuildsChartDateRangesTest.php app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php`

### Widgets del dashboard

### TASK-009: Gráfico de actividad de contenido (`ContentActivityChart`)

Crear `Filament/Widgets/ContentActivityChart.php` (`ChartWidget` de líneas, `$sort = 2`, `$columnSpan = 'full'`, sin polling), con `BuildsChartDateRanges`. Muestra tres datasets, posts, comentarios y me gusta, en los mismos períodos que el gráfico de registros (7, 30 o 90 días y 12 meses, por la expansión). Usa una consulta agrupada por dataset. Los posts y los me gusta se muestran con `viewAny` de `Post`, y los comentarios con `viewAny` de `Comment`: un dataset sin permiso no se calcula ni se muestra. Los me gusta cuentan los de posts y los de comentarios. Sin datos, muestra el estado vacío de TASK-003.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-008

**Acceptance Criteria:**

1. Con datos sembrados en días conocidos, cada período devuelve las cubetas y los conteos esperados para los tres datasets.
2. Un administrador sin `viewAny` de `Comment` ve solo posts y me gusta, y uno sin ningún permiso de contenido no ve el widget (`assertForbidden`).
3. Borde: sin filas en el período, `getData()` devuelve `[]` y se ve el estado vacío.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/ContentActivityChart.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/ContentActivityChartTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/ContentActivityChart.php app/Modules/Admin/Tests/Filament/Widgets/ContentActivityChartTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/ContentActivityChartTest.php`

### TASK-010: Gráfico de dona del estado de las cuentas (`AccountStatusChart`)

Crear `Filament/Widgets/AccountStatusChart.php` (`ChartWidget` de tipo `doughnut`, sin polling), con `FillsDashboardRows` (pareja angosta de `RegistrationsChart`). Tiene tres porciones, sacadas de una sola consulta agregada con `ReadsAggregateCounts`: activas y verificadas, activas sin verificar (expansión) y suspendidas. Permiso: `viewAny` de `User`. Sin cuentas, muestra el estado vacío.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-011

**Acceptance Criteria:**

1. Con 3 activas verificadas, 2 sin verificar y 1 suspendida, los datos son `[3, 2, 1]`, con las etiquetas traducidas en orden.
2. Hace una sola consulta, sin importar cuántas cuentas hay.
3. Falla: un administrador sin `viewAny` de `User` no lo ve (`assertForbidden`), y sin cuentas `getData()` devuelve `[]`.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/AccountStatusChart.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/AccountStatusChart.php app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php`

### Piezas compartidas

### TASK-011: Concern `FillsDashboardRows` para filas sin huecos

Crear el trait `Filament/Concerns/FillsDashboardRows.php`. Define el `$sort` de cada widget y las parejas de filas en una sola constante:
- fila 3: `RegistrationsChart` (2 columnas) + `AccountStatusChart` (1);
- fila 4: `RecentActivityTable` (2) + `NeedsAttentionWidget` (1);
- fila 5: `RunningAnnouncementsTable` (2) + `FriendshipsOverviewWidget` (1).
Sobrescribe `getColumnSpan()`: si la pareja no existe (`class_exists`) o su `canView()` da `false`, el widget ocupa toda la fila (`'full'`); si no, ocupa su parte. Usar `::class` no carga la clase, así que la constante puede nombrar widgets que todavía no existen sin romper nada. Esto evita el ciclo entre parejas: cada widget usa el trait y ninguno depende del otro.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. Con las dos piezas visibles, la ancha devuelve `2` y la angosta `1`.
2. Borde: si la pareja no se puede ver (por permisos) o su clase no existe, el widget devuelve `'full'`.
3. Falla: un widget que usa el trait sin estar en la constante lanza `LogicException` en las pruebas, así que no puede quedar fuera del mapa sin que se note.

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/FillsDashboardRows.php` (crear)
- `app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/FillsDashboardRows.php app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php`

### Widgets del dashboard

### TASK-012: `RegistrationsChart` en la fila 3

`RegistrationsChart` usa `FillsDashboardRows`: toma el `$sort` de la fila 3 y ocupa 2 de 3 columnas junto a `AccountStatusChart`, o toda la fila si el administrador no puede ver la dona (por ejemplo, alguien con `admin.dashboard.view` y sin `viewAny` de `User`).

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008, TASK-010, TASK-011

**Acceptance Criteria:**

1. Con permiso para la dona, `getColumnSpan()` devuelve `2`; sin ese permiso, devuelve `'full'`.
2. Los casos que ya tenía `RegistrationsChartTest` siguen pasando sin cambios.
3. Borde: el `$sort` del gráfico es mayor que el de los indicadores y el de actividad de contenido, y menor que el de la dona.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RegistrationsChart.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RegistrationsChart.php app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php`

### TASK-013: Tabla de actividad reciente (`RecentActivityTable`)

Crear `Filament/Widgets/RecentActivityTable.php` (`TableWidget`), con `FillsDashboardRows` (pareja ancha de `NeedsAttentionWidget`). Muestra los últimos 10 eventos de `ActivityLog`, cargando `causer` y `subject` de antemano. Usa las columnas de `ActivityLogsTable` (fecha con `since()`, evento, realizado por, sobre qué), con `DescribesActivityLogParties` y `ActivityLogEventCatalog`. Nunca muestra el contenido de posts o comentarios. No tiene paginación, búsqueda ni filtros. Cada fila lleva a `ViewActivityLog`, y la acción de la cabecera, "Ver todo el registro", al listado. Permiso: `viewAny` de `ActivityLog`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-011

**Acceptance Criteria:**

1. Con 15 eventos, muestra los 10 más recientes en orden descendente, con los enlaces de fila y de cabecera correctos.
2. Hace el mismo número de consultas con 3 que con 10 eventos (carga anticipada), y no muestra el texto de un post ni de un comentario.
3. Falla: un administrador sin `viewAny` de `ActivityLog` no lo ve. Un evento sin causante o con el sujeto borrado se muestra con las etiquetas de `DescribesActivityLogParties`, sin error.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RecentActivityTable.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RecentActivityTable.php app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php`

### TASK-014: Bloque "Necesita atención" (`NeedsAttentionWidget`)

Crear `Filament/Widgets/NeedsAttentionWidget.php` (`Widget` con vista Blade `needs-attention.blade.php`), con `FillsDashboardRows` (pareja angosta de `RecentActivityTable`). Tiene tres secciones, cada una con su permiso:
- **Anuncios por revisar:** solo con `admin.announcements.review`, como `ResolvesAnnouncementAdministrator::canReviewAnnouncements()`. Muestra cuántos hay, marca los que esperan más de `AnnouncementsOverview::REVIEW_WAIT_WARNING_DAYS` días y enlaza al listado.
- **Cuentas suspendidas hace poco:** las últimas 5 suspensiones de 7 días (`AccountStatusChange` con estado `Suspended`, cargando `user` de antemano), con enlace a `ViewUser`. Permiso: `viewAny` de `User`.
- **Copias de seguridad:** los textos de `ReadsDashboardBackupSummary::backupProblems()`. Permiso: `admin.backups.view`.
Si no hay nada que mostrar en las secciones permitidas, se ve "Nada pendiente". `canView()` es verdadero si alguna sección está permitida. Todos los textos de la vista pasan por `__()`, para `AdminHardcodedTextTest`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-005, TASK-011

**Acceptance Criteria:**

1. Un revisor con todos los permisos ve las tres secciones con sus datos. Un administrador sin `admin.announcements.review` no ve la sección de anuncios.
2. Sin problemas en las secciones permitidas, muestra "Nada pendiente". Las suspensiones no hacen una consulta por fila.
3. Falla: si `listBackups()` lanza, la sección de copias muestra "No disponible" y el resto se ve igual. Un administrador sin ninguna sección permitida no ve el widget.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php` (crear)
- `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-015: Tabla de anuncios en curso (`RunningAnnouncementsTable`)

Crear `Filament/Widgets/RunningAnnouncementsTable.php` (`TableWidget`), con `FillsDashboardRows` (pareja ancha de `FriendshipsOverviewWidget`). Muestra `Announcement::query()->approved()->running()->withCount(['clickedBy', 'dismissedBy'])`, ordenados por `ends_at` (primero los que terminan antes; los que no tienen fin, al final), con un máximo de 10. Columnas: título (enlace a `ViewAnnouncement`), presentación (badge con `AnnouncementDisplay::label()`), termina (`since()` o "sin fin"), clics y cierres. Los clics muestran "—" en un anuncio sin botón (`hasButton()`) y en la barra de invitados (`display->isForGuests()`), igual que en SOC-92. Permiso: `viewAny` de `Announcement`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-011

**Acceptance Criteria:**

1. Solo aparecen los anuncios aprobados en curso, con los conteos de clics y cierres sembrados.
2. Hace el mismo número de consultas con 2 que con 10 anuncios: los conteos salen de `withCount`.
3. Borde: un anuncio sin botón y la barra de invitados muestran "—" en clics. Un administrador sin `viewAny` de `Announcement` no ve el widget.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php` (crear)
- `app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php` (crear)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php`

### TASK-016: `FriendshipsOverviewWidget` en la fila 5

`FriendshipsOverviewWidget` usa `FillsDashboardRows`: toma el `$sort` de la fila 5 y ocupa 1 de 3 columnas junto a `RunningAnnouncementsTable`, o toda la fila si el administrador no puede ver los anuncios. Las tres estadísticas no cambian.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-011

**Acceptance Criteria:**

1. Con permiso para ver anuncios, `getColumnSpan()` devuelve `1`; sin ese permiso, devuelve `'full'`.
2. Los casos que ya tenía `FriendshipsOverviewWidgetTest` siguen pasando sin cambios.
3. Borde: un administrador sin `viewAny` de `Friendship` sigue sin verlo, y entonces la tabla de anuncios ocupa toda la fila.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php`

### Limpieza

### TASK-017: Borrar `OperationalSummaryWidget`

Lo que mostraba `OperationalSummaryWidget` ya está en otros lugares: el estado de las cuentas en la dona y en "Necesita atención", la actividad de 7 días en la tabla de actividad reciente, y las copias en los indicadores y en "Necesita atención". Borrar el widget y `OperationalSummaryWidgetTest`; los casos del caché ya viven en `ReadsDashboardBackupSummaryTest` (TASK-005). En `RegistrationDashboardTest`, quitar `OperationalSummaryWidget` de la lista de widgets descubiertos. Sus textos se borran en TASK-018.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-005, TASK-007, TASK-014

**Acceptance Criteria:**

1. `rg OperationalSummaryWidget app` no encuentra nada.
2. `RegistrationDashboardTest`, `ReadsDashboardBackupSummaryTest` y las pruebas de copias (`RunBackupCleanupTest`, `RunDatabaseBackupTest`) pasan: el caché `DashboardBackupSummaryCache` sigue en uso.
3. Falla: si alguna prueba aún importa la clase, la suite de Admin falla en la carga y la tarea no se cierra.

**writeScope:**

- `app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php` (modificar)
- `app/Modules/Admin/Filament/Widgets/OperationalSummaryWidget.php` (borrar)
- `app/Modules/Admin/Tests/Filament/Widgets/OperationalSummaryWidgetTest.php` (borrar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php app/Modules/Admin/Tests/Backups`

### TASK-018: Borrar los textos viejos del dashboard

Quitar de `lang/{en,es}/admin/dashboard.php` las claves que ya nada usa: `quick_links`, `operational_summary`, `registration_summary.total`, `registration_summary.verified`, `registrations_chart.filters` y `registrations_chart.date_formats` (que pasaron a `chart_filters` y `chart_date_formats`). Antes de borrar cada grupo, confirmar con `rg` que nada lo usa.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-001, TASK-006, TASK-008, TASK-017

**Acceptance Criteria:**

1. `rg "admin/dashboard\.(quick_links|operational_summary)" app resources` solo encuentra el dataset de ejemplo de `AdminHardcodedTextTest`.
2. `AdminTranslationKeysTest` pasa y los dos idiomas tienen las mismas claves.
3. Falla: si una clave borrada sigue en uso, la prueba del widget que la usa falla. Se valida corriendo las pruebas de Admin/Filament.

**writeScope:**

- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent lang/en/admin/dashboard.php lang/es/admin/dashboard.php && php artisan test --compact app/Modules/Admin/Tests/Translations app/Modules/Admin/Tests/Filament`

### TASK-019: Composición del dashboard y `RegistrationSummaryWidget` fuera de él

Poner `protected static bool $isDiscovered = false;` en `RegistrationSummaryWidget`: su tarjeta fusionada ya está en los indicadores, y la página de Usuarios lo sigue mostrando porque lo registra a mano. Actualizar `RegistrationDashboardTest`, que hoy espera que se descubra. Sumar a `DashboardTest` la prueba de composición (expansión):
- un administrador con todos los permisos ve, en este orden: indicadores, actividad de contenido, registros + dona, actividad reciente + necesita atención, anuncios en curso + amistades;
- un lector solo del dashboard ve la tarjeta de cuentas y los registros a todo el ancho, sin huecos;
- ningún widget borrado aparece;
- el número de consultas al cargar `/admin` no crece entre 5 y 20 filas de cada tipo.

**Type:** test · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-004, TASK-006, TASK-007, TASK-009, TASK-010, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017

**Acceptance Criteria:**

1. El panel no descubre `RegistrationSummaryWidget`, pero la página de Usuarios lo sigue mostrando (`UsersAccountOverviewTest` pasa).
2. Los widgets del administrador completo salen en el orden de la tabla del plan, y el lector solo del dashboard no tiene huecos: cada widget visible sin pareja devuelve `'full'`.
3. Falla: el número de consultas de `/admin` es el mismo con 5 y con 20 filas de cada tipo; si crece, la prueba falla.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php` (modificar)
- `app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php app/Modules/Admin/Tests/Filament/RegistrationDashboardTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php`

### Documentación y gates

### TASK-020: Documentación del dashboard

En `docs/architecture/modules/admin.md`:
- el párrafo de la línea 11 deja de nombrar `AdminQuickLinksWidget` y `OperationalSummaryWidget`, y describe la página `Dashboard` propia (3 columnas);
- la lista de "Users, Posts and dashboard pages" nombra los widgets nuevos, su orden, `FillsDashboardRows`, `ReadsDashboardBackupSummary` y `BuildsChartDateRanges`, y dice que `RegistrationSummaryWidget` ya no se descubre (solo la página de Usuarios);
- la nota del dashboard de amistades dice que el widget comparte la fila 5.
En `docs/architecture/modules/announcement.md`, nombrar la tabla de anuncios en curso del dashboard. `CLAUDE.md` no cambia: el mapa de módulos sigue igual. Se confirma con `rg`.

**Type:** docs · **Effort:** S · **Agent:** `general-purpose` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-018, TASK-019

**Acceptance Criteria:**

1. La documentación nombra cada widget nuevo, su permiso y su fila, y ya no nombra las piezas borradas (`rg "AdminQuickLinksWidget|OperationalSummaryWidget" docs CLAUDE.md` no encuentra nada).
2. Borde: la regla de autorización de `admin.md` (solo las piezas sin modelo, como el dashboard y las copias, usan `AdminPermission`) sigue siendo cierta con los widgets nuevos.

**writeScope:**

- `docs/architecture/modules/admin.md` (modificar)
- `docs/architecture/modules/announcement.md` (modificar)

**validateCommand:** `! rg -n 'AdminQuickLinksWidget|OperationalSummaryWidget' docs CLAUDE.md && rg -n 'KeyIndicatorsWidget|NeedsAttentionWidget|RunningAnnouncementsTable|FillsDashboardRows' docs/architecture/modules/admin.md`

### TASK-021: Gates finales de calidad

Correr los gates en este orden:
1. `composer rector-clear-cache`, `composer rector-dry` y `composer rector`.
2. `vendor/bin/pint --format agent` y `composer phpstan`.
3. `npm run build`, porque el tema de Filament compila las clases de la vista Blade nueva.
4. `php artisan test --compact app/Modules/Admin`.
5. Pedir al usuario que corra la suite completa.
6. `composer doctor`, al final.
Solo escribe archivos si Rector o Pint corrigen algo.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-002, TASK-020

**Acceptance Criteria:**

1. Todos los gates pasan. Lo que proponga Rector se revisa con `rector-dry` y se aplica.
2. Falla: si un gate falla, se arregla en la tarea dueña del archivo, y no se corre `composer doctor` hasta que todo esté verde. `composer doctor` es lo último que se corre.

**writeScope:**


**validateCommand:** `composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run build && php artisan test --compact app/Modules/Admin && composer doctor`

### Mejoras de UI del dashboard

### TASK-022: Dos columnas apiladas debajo de las filas 1 y 2

Con el reparto por filas, el widget angosto de una fila queda con un gran espacio debajo cuando su pareja ancha es más alta ("Necesita atención" junto a la actividad reciente). Se cambia a dos columnas que se apilan solas: una principal (2 de 3 columnas) con `RegistrationsChart`, `RecentActivityTable` y `RunningAnnouncementsTable`, y una lateral (1 de 3) con `AccountStatusChart`, `NeedsAttentionWidget` y `FriendshipsOverviewWidget`. `FillsDashboardRows` deja de guardar parejas: su mapa da a cada widget su `sort` y su columna (`main` o `side`), `getColumnSpan()` devuelve `'full'` (llena su columna) y suma `dashboardColumn()`. `Dashboard::getWidgetsContentComponent()` arma la grilla: primero los widgets sin columna (indicadores y actividad de contenido), después un `Grid` de 1 columna por cada columna con sus widgets visibles. Si una columna queda vacía, la otra ocupa todo el ancho. En pantallas medianas las dos columnas ocupan el ancho y se apilan (principal arriba).

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-021

**Acceptance Criteria:**

1. Un administrador con todos los permisos ve los indicadores y la actividad de contenido arriba, y debajo la columna principal (registros, actividad reciente, anuncios en curso) junto a la lateral (dona, "Necesita atención", amistades); cada widget de columna devuelve `'full'`.
2. Borde: si el administrador no ve ningún widget lateral, la columna principal ocupa las 3 columnas; si no ve ninguno principal, la lateral ocupa todo el ancho. Una columna sin widgets no se renderiza.
3. Falla: un widget que usa el trait sin estar en el mapa sigue lanzando `LogicException`.

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/FillsDashboardRows.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php` (modificar)
- `app/Modules/Admin/Filament/Pages/Dashboard.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/FillsDashboardRows.php app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php app/Modules/Admin/Filament/Pages/Dashboard.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/FillsDashboardRowsTest.php`

### TASK-023: Pruebas de composición con dos columnas

`DashboardTest` pasa de comprobar anchos por fila a comprobar qué widgets caen en cada columna y cuánto ocupa cada columna, para el administrador completo y para el lector solo del dashboard. `RegistrationsChartTest` y `AccountStatusChartTest` dejan sus casos de ancho por pareja, que ya no existen, y comprueban su `sort` y su columna. La prueba de consultas de `DashboardTest` no cambia.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-022

**Acceptance Criteria:**

1. `DashboardTest` comprueba el orden de las dos filas de arriba y el contenido de cada columna, y que la columna principal ocupa todo el ancho para el lector solo del dashboard.
2. Ninguna prueba espera ya `['md' => 2, 'xl' => 1]` ni `['md' => 2, 'xl' => 2]` en un widget de columna.
3. Borde: la prueba de consultas con 5 y 20 filas sigue pasando con la grilla nueva.

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php` (modificar)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php`

### TASK-024: Textos del nuevo resumen de amistades

Agregar a `friendships_overview` una `description` de la sección y descripciones cortas para las tres métricas, pensadas para un bloque angosto (las actuales son frases largas de tarjeta). Se agregan en `en` y `es` a la vez; las claves viejas que deje de usar el widget se borran en TASK-029.

**Type:** feature · **Effort:** XS · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-021

**Acceptance Criteria:**

1. `AdminTranslationKeysTest` pasa: los dos idiomas tienen las mismas claves y los mismos marcadores.
2. Borde: los textos en español siguen el vocabulario del panel ("Amistades", "Solicitudes pendientes").

**writeScope:**

- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-025: Encabezados con icono para gráficos y tablas

Los gráficos y las tablas no tienen un lugar para un icono en el encabezado (el `section` del gráfico de Filament no pasa `icon`). Crear el trait `Concerns/HasDashboardHeadingIcon` con `dashboardHeading(string $heading, Heroicon $icon): HtmlString`, que arma el icono y el texto escapado en una fila (`flex items-center gap-2`, el icono en color primario). El tema de Filament ya escanea `app/Modules/Admin/Filament/**`, así que las clases se compilan. Usarlo primero en `ContentActivityChart` (`Heroicon::OutlinedPresentationChartLine`).

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-021

**Acceptance Criteria:**

1. `ContentActivityChart` muestra el icono y su título, y el título sigue siendo el texto traducido.
2. Falla: un título con HTML se escapa (`<b>` se ve como texto).

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/HasDashboardHeadingIcon.php` (crear)
- `app/Modules/Admin/Tests/Filament/Concerns/HasDashboardHeadingIconTest.php` (crear)
- `app/Modules/Admin/Filament/Widgets/ContentActivityChart.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/HasDashboardHeadingIcon.php app/Modules/Admin/Tests/Filament/Concerns/HasDashboardHeadingIconTest.php app/Modules/Admin/Filament/Widgets/ContentActivityChart.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/HasDashboardHeadingIconTest.php app/Modules/Admin/Tests/Filament/Widgets/ContentActivityChartTest.php`

### TASK-026: Iconos en registros, dona y actividad reciente

Usar `HasDashboardHeadingIcon` en `RegistrationsChart` (`OutlinedUserPlus`), `AccountStatusChart` (`OutlinedChartPie`) y `RecentActivityTable` (`OutlinedClipboardDocumentList`). En la tabla de actividad, la columna de evento lleva el icono del registro al que pertenece el evento (cuentas, contenido, amistades, anuncios, administración), con un `match` sobre `log_name`, para que la tabla no sea solo texto.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-025

**Acceptance Criteria:**

1. Los tres widgets muestran su icono en el encabezado y sus pruebas siguen pasando.
2. Borde: un `log_name` sin icono asignado usa un icono genérico, sin error.

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/RegistrationsChart.php` (modificar)
- `app/Modules/Admin/Filament/Widgets/AccountStatusChart.php` (modificar)
- `app/Modules/Admin/Filament/Widgets/RecentActivityTable.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/RegistrationsChart.php app/Modules/Admin/Filament/Widgets/AccountStatusChart.php app/Modules/Admin/Filament/Widgets/RecentActivityTable.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/RegistrationsChartTest.php app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php`

### TASK-027: Iconos en indicadores, anuncios en curso y "Necesita atención"

`KeyIndicatorsWidget`: cada tarjeta lleva un icono (`->icon()`): cuentas, usuarios activos, publicaciones, comentarios, anuncios y respaldo. `RunningAnnouncementsTable`: icono en el encabezado (`OutlinedMegaphone`) y en la presentación, y la tabla cabe sin barra horizontal: el título se ajusta en varias líneas y los conteos usan columnas angostas. `needs-attention.blade.php`: icono en la sección (`OutlinedBellAlert`) y en cada bloque (anuncios, cuentas suspendidas, respaldos) dentro de un círculo de color.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-025

**Acceptance Criteria:**

1. Las seis tarjetas de indicadores tienen icono, y las pruebas de los tres widgets siguen pasando.
2. La tabla de anuncios en curso no necesita desplazamiento horizontal en la columna principal de una pantalla ancha.
3. Borde: `AdminHardcodedTextTest` sigue pasando con la vista cambiada (los iconos no son texto).

**writeScope:**

- `app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php` (modificar)
- `app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php` (modificar)
- `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-028: Rediseñar el resumen de amistades como bloque

`FriendshipsOverviewWidget` deja de ser `StatsOverviewWidget` y pasa a `Widget` con la vista `friendships-overview.blade.php`: una sección con icono (`OutlinedUserGroup`) y descripción, y tres métricas en filas (amistades, solicitudes pendientes, nuevas en 30 días). Cada fila tiene un icono en un cuadro de color, la etiqueta con su descripción corta y el número grande a la derecha; las dos primeras llevan una línea de tendencia de 30 días dibujada en SVG con los mismos datos de hoy. Se parece a "Necesita atención" (sección con bloques) pero no es igual: son métricas con número y tendencia, no listas. Mismas consultas (3), mismo permiso. Las claves de `friendships_overview` que dejan de usarse se borran en TASK-029.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-022, TASK-024, TASK-025

**Acceptance Criteria:**

1. El widget muestra las tres métricas con sus totales y las dos tendencias de 30 días, con los mismos números que hoy (los casos de `FriendshipsOverviewWidgetTest` se adaptan sin cambiar sus datos).
2. Sigue haciendo 3 consultas con 3 o con 30 amistades, y sigue en la columna lateral (`sort` 8).
3. Falla: sin `admin.users.friendships` el widget sigue prohibido; una tendencia sin datos dibuja una línea plana, sin error.

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/widgets/friendships-overview.blade.php` (crear)
- `app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php app/Modules/Admin/Tests/Translations`

### TASK-029: Documentar las dos columnas y borrar los textos viejos de amistades

En `admin.md`, la tabla de filas del dashboard pasa a: dos filas a todo el ancho y debajo una columna principal y una lateral; `FillsDashboardRows` ya no habla de parejas; se nombran `HasDashboardHeadingIcon` y el nuevo bloque de amistades. En `lang/{en,es}/admin/dashboard.php`, borrar las claves de `friendships_overview` que el bloque nuevo ya no usa, comprobando antes con `rg` que nada las usa.

**Type:** docs · **Effort:** XS · **Agent:** `technical-writer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-023, TASK-026, TASK-027, TASK-028

**Acceptance Criteria:**

1. `admin.md` describe las dos columnas, qué widgets van en cada una y qué pasa cuando una queda vacía.
2. Borde: `rg "shares the (third|fifth) row" docs` no encuentra descripciones viejas del reparto por parejas, y `AdminTranslationKeysTest` pasa tras borrar las claves.

**writeScope:**

- `docs/architecture/modules/admin.md` (modificar)
- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php`

### TASK-030: Gates finales de las mejoras de UI

Correr los mismos gates que TASK-021: Rector (caché limpia, dry y aplicar), Pint, `composer phpstan`, `npm run build`, la suite de Admin, pedir al usuario la suite completa y `composer doctor` al final.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-029

**Acceptance Criteria:**

1. Todos los gates pasan; lo que proponga Rector se revisa y se aplica.
2. Falla: si un gate falla, se arregla en la tarea dueña del archivo antes de `composer doctor`.

**writeScope:**


**validateCommand:** `composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run build && php artisan test --compact app/Modules/Admin && composer doctor`

### Indicadores clave con vista propia

### TASK-031: Textos de los indicadores rediseñados

Agregar a `key_indicators`: una `description` de la sección ("Últimos 7 días comparados con los 7 anteriores"), una línea corta por tarjeta (`caption`, por ejemplo "100 % verificadas", ":count suspendidas"), las etiquetas de cambio (`change_up`, `change_down`, `no_change`, `no_previous`) y los estados del respaldo (`backup.status.*`: al día, desactualizado, sin respaldos, no disponible) con el enlace "Ver respaldos". En `en` y `es` a la vez; las claves que deje de usar la vista se borran en TASK-034.

**Type:** feature · **Effort:** XS · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-030

**Acceptance Criteria:**

1. `AdminTranslationKeysTest` pasa: los dos idiomas tienen las mismas claves y los mismos marcadores.
2. Borde: las líneas con número usan `trans_choice` ("1 suspendida" / "4 suspendidas").

**writeScope:**

- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-032: Líneas de tendencia compartidas

Mover `trendPoints()` de `FriendshipsOverviewWidget` al trait nuevo `Concerns/DrawsTrendLines` (con `getTrendViewBox()`), para que los indicadores dibujen sus tendencias igual que el bloque de amistades. `FriendshipsOverviewWidget` usa el trait y su comportamiento no cambia.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-030

**Acceptance Criteria:**

1. `DrawsTrendLines::trendPoints()` escala el día más alto arriba y dibuja una línea plana abajo cuando no hay datos.
2. Borde: `FriendshipsOverviewWidgetTest` sigue pasando sin cambios, incluido su caso de tendencias.

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/DrawsTrendLines.php` (crear)
- `app/Modules/Admin/Tests/Filament/Concerns/DrawsTrendLinesTest.php` (crear)
- `app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/DrawsTrendLines.php app/Modules/Admin/Tests/Filament/Concerns/DrawsTrendLinesTest.php app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/DrawsTrendLinesTest.php app/Modules/Admin/Tests/Filament/Widgets/FriendshipsOverviewWidgetTest.php`

### TASK-033: Rediseñar los indicadores clave con una vista propia

`KeyIndicatorsWidget` deja de ser `StatsOverviewWidget` y pasa a `Widget` con la vista `key-indicators.blade.php`, en el mismo lugar del dashboard (fila 1, todo el ancho). La vista es una sección con icono y descripción y una grilla de tarjetas iguales (3 columnas en pantallas anchas, 2 en medianas, 1 en pequeñas). Cada tarjeta lleva: icono en un cuadro de color, etiqueta, el número grande con separador de miles según el idioma, una línea corta y abajo una etiqueta de cambio (verde si sube, roja si baja, gris sin datos previos) o un estado. Cuentas, usuarios activos, publicaciones y comentarios llevan una línea de tendencia de 7 días (`DrawsTrendLines`); anuncios y respaldo llevan en su lugar una fila de estado con un punto de color, para que todas midan lo mismo. Los colores tienen significado: neutro por defecto, ámbar o rojo solo para lo que pide atención (cuentas suspendidas, respaldo con problemas). El respaldo muestra su estado en texto corto ("Sin respaldos", "Al día") con el enlace "Ver respaldos". Mismas consultas, mismos permisos por tarjeta y mismos enlaces que hoy.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-031, TASK-032

**Acceptance Criteria:**

1. Cada tarjeta muestra el mismo número que hoy, con su enlace y su permiso; `KeyIndicatorsWidgetTest` se adapta a `getIndicators()` sin cambiar sus datos y la prueba de consultas sigue pasando.
2. El cambio de publicaciones y comentarios se calcula igual que hoy (`+50 %` / `-50 %`), y sin actividad previa muestra "Sin datos previos" en gris.
3. Falla: si el almacenamiento de respaldos falla, solo la tarjeta de respaldo muestra "No disponible" en rojo y el error se reporta; un administrador sin ninguna tarjeta permitida no ve el widget.

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/widgets/key-indicators.blade.php` (crear)
- `app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php` (modificar)

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php app/Modules/Admin/Tests/Translations`

### TASK-034: Documentar los indicadores y borrar los textos viejos

En `admin.md`, la fila 1 del dashboard describe la vista propia de los indicadores (tarjetas iguales, cambio, tendencias, estado del respaldo) y nombra `DrawsTrendLines`. En `lang/{en,es}/admin/dashboard.php`, borrar las claves de `key_indicators` que la vista ya no usa, comprobando antes con `rg` que nada las usa.

**Type:** docs · **Effort:** XS · **Agent:** `technical-writer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-033

**Acceptance Criteria:**

1. `admin.md` describe la fila 1 tal como se ve ahora.
2. Borde: `AdminTranslationKeysTest` y `KeyIndicatorsWidgetTest` pasan tras borrar las claves.

**writeScope:**

- `docs/architecture/modules/admin.md` (modificar)
- `lang/en/admin/dashboard.php` (modificar)
- `lang/es/admin/dashboard.php` (modificar)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php`

### TASK-035: Gates finales de los indicadores

Correr los mismos gates que TASK-030: Rector (caché limpia, dry y aplicar), Pint, `composer phpstan`, `npm run build`, la suite completa y `composer doctor` al final.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-034

**Acceptance Criteria:**

1. Todos los gates pasan; lo que proponga Rector se revisa y se aplica.
2. Falla: si un gate falla, se arregla en la tarea dueña del archivo antes de `composer doctor`.

**writeScope:**


**validateCommand:** `composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run build && php artisan test --compact && composer doctor`

## Failure Modes

| Riesgo | Mitigación |
| --- | --- |
| Quedan huecos cuando un administrador no puede ver la pareja de un widget | `FillsDashboardRows` devuelve `'full'`, y TASK-019 lo prueba con un lector solo del dashboard. |
| N+1 en las tablas o en "Necesita atención" | Carga anticipada y `withCount`, con criterios de consultas en TASK-013, TASK-014, TASK-015 y TASK-019. |
| El fallo del almacenamiento de copias rompe el dashboard | Cada pieza de copias atrapa el error, lo reporta y muestra "No disponible" (TASK-007 y TASK-014). |
| Se borran textos o clases que aún se usan | Las clases se borran después de sus reemplazos (TASK-017 depende de TASK-007 y TASK-014), y las claves al final (TASK-018), comprobando con `rg` y las pruebas de Admin/Filament. |
| La página de Usuarios pierde su resumen al sacarlo del dashboard | Solo se usa `$isDiscovered = false`, y `UsersAccountOverviewTest` corre en TASK-019. |
| La página `Dashboard` propia queda registrada dos veces o sin ruta | TASK-004 comprueba que hay una sola ruta y que la página registrada es la propia. |

## Ship Cut

Si la ejecución para a mitad: con TASK-001, TASK-003, TASK-004, TASK-005 y TASK-007, la primera fila ya muestra datos en vez de navegación (el primer criterio de aceptación). TASK-008 a TASK-012 suman las tendencias. TASK-013 a TASK-016 suman la actividad y la fila 5. TASK-017 a TASK-019 limpian y comprueban la composición, y TASK-020 y TASK-021 cierran la tarea.

## Test Coverage Map

| Área | Pruebas |
| --- | --- |
| Página y composición | DashboardTest (nuevo), RegistrationDashboardTest, AdminPanelConfigurationTest |
| Concerns | ReadsDashboardBackupSummaryTest (nuevo), BuildsChartDateRangesTest (nuevo), FillsDashboardRowsTest (nuevo) |
| Widgets nuevos | KeyIndicatorsWidgetTest, ContentActivityChartTest, AccountStatusChartTest, RecentActivityTableTest, NeedsAttentionWidgetTest, RunningAnnouncementsTableTest |
| Widgets cambiados | RegistrationSummaryWidgetTest, UsersAccountOverviewTest, RegistrationsChartTest, FriendshipsOverviewWidgetTest |
| Textos | AdminTranslationKeysTest, AdminHardcodedTextTest |
| Copias | RunBackupCleanupTest, RunDatabaseBackupTest |

## Execution Summary

- **Tareas:** 35
- **Ruta crítica:** TASK-003 → TASK-007 → TASK-017 → TASK-018 → TASK-020 → TASK-021 → TASK-022 → TASK-023 → TASK-029 → TASK-030 → TASK-031 → TASK-033 → TASK-034 → TASK-035
- **Capas:**
  - L0: TASK-001, TASK-003, TASK-005, TASK-011
  - L1: TASK-002, TASK-004, TASK-006, TASK-007, TASK-008, TASK-010, TASK-013, TASK-014, TASK-015, TASK-016
  - L2: TASK-009, TASK-012, TASK-017
  - L3: TASK-018, TASK-019
  - L4: TASK-020
  - L5: TASK-021
  - L6: TASK-022, TASK-024, TASK-025
  - L7: TASK-023, TASK-026, TASK-027, TASK-028
  - L8: TASK-029
  - L9: TASK-030
  - L10: TASK-031, TASK-032
  - L11: TASK-033
  - L12: TASK-034
  - L13: TASK-035

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | — |
| TASK-004 | TASK-001 |
| TASK-005 | — |
| TASK-006 | TASK-003 |
| TASK-007 | TASK-003, TASK-005 |
| TASK-008 | TASK-003 |
| TASK-009 | TASK-003, TASK-008 |
| TASK-010 | TASK-003, TASK-011 |
| TASK-011 | — |
| TASK-012 | TASK-008, TASK-010, TASK-011 |
| TASK-013 | TASK-003, TASK-011 |
| TASK-014 | TASK-003, TASK-005, TASK-011 |
| TASK-015 | TASK-003, TASK-011 |
| TASK-016 | TASK-011 |
| TASK-017 | TASK-005, TASK-007, TASK-014 |
| TASK-018 | TASK-001, TASK-006, TASK-008, TASK-017 |
| TASK-019 | TASK-004, TASK-006, TASK-007, TASK-009, TASK-010, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017 |
| TASK-020 | TASK-018, TASK-019 |
| TASK-021 | TASK-002, TASK-020 |
| TASK-022 | TASK-021 |
| TASK-023 | TASK-022 |
| TASK-024 | TASK-021 |
| TASK-025 | TASK-021 |
| TASK-026 | TASK-025 |
| TASK-027 | TASK-025 |
| TASK-028 | TASK-022, TASK-024, TASK-025 |
| TASK-029 | TASK-023, TASK-026, TASK-027, TASK-028 |
| TASK-030 | TASK-029 |
| TASK-031 | TASK-030 |
| TASK-032 | TASK-030 |
| TASK-033 | TASK-031, TASK-032 |
| TASK-034 | TASK-033 |
| TASK-035 | TASK-034 |
