# Plan: SOC-92: Registrar los clics en el botón de los anuncios y mostrarlos en el panel

Issue: [SOC-92](https://linear.app/social-hub-ang/issue/SOC-92/feature-track-clicks-on-the-announcement-button-and-show-them-in-the) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Bloqueada por: SOC-91 (ya en main)

## Overview

Hoy el panel solo sabe cuántos usuarios cerraron un anuncio. Este plan agrega la tabla `announcement_clicks` (un clic por usuario y anuncio) y la ruta JSON `announcements.click` (`auth`, `throttle:20,1`), autorizada por `AnnouncementPolicy::click()`. También hace que `AnnouncementButton` registre el clic sin frenar la navegación. En el panel, los clics aparecen en tres lugares: el widget "Rendimiento del anuncio" (total, gráfica diaria y tasa sobre la audiencia; "no aplica" sin botón), el resumen del listado (clics de la semana y el anuncio con más clics) y una columna nueva en la tabla. El seeder pasa a sembrar cierres y clics coherentes, con estados nuevos en la factory.

Se trabaja en el workspace de GitButler existente. Se ejecuta una tarea atómica a la vez; al terminar, se resumen los cambios y las validaciones y se pausa para revisión, como pide .ai/rules/linear.md. La revisión por defecto la hace Claude.

## Scope Challenge

- **Modo:** EXPANSION (confirmado por el usuario).
- **Alcance:** El alcance completo de SOC-92 (tabla, ruta, botón, widget de rendimiento, resumen del listado, seeder y factory, pruebas y documentación). Por la expansión se agrega una columna de clics, ordenable, en la tabla del listado del panel.
- **Conteo:** Solo se guarda el primer clic de cada usuario por anuncio: `unique(announcement_id, user_id)` con `insertOrIgnore`, igual que los cierres. Así la tasa sobre la audiencia nunca pasa del 100 %.
- **Permiso:** `AnnouncementPolicy::click()` usa `availableTo()`, como `dismiss()`. Ese scope no excluye los anuncios ya cerrados, así que el botón que también cierra no compite con el cierre. Además, el anuncio debe tener botón.
- **Invitados:** Los invitados no se cuentan: la barra tiene su propio botón y no se toca.
- **Registro de actividad:** Los clics no se registran en el registro de actividad: son una métrica.
- **Aprobación:** Falta que el usuario apruebe el plan antes de implementar.

## Prerequisites

- SOC-91 está en main (commit 73c411d0): `AnnouncementContent.tsx` vive en `components/ui/`, y los concerns del recurso están en `Resources/Announcements/Concerns/` (verificado).
- `AnnouncementServiceProvider` ya carga las migraciones de `app/Modules/Announcement/Database/Migrations/` y registra `AnnouncementRouteServiceProvider` (verificado).
- `announcement_dismissals` y `AnnouncementDismissalController` son el modelo para la tabla y el controlador (verificado).
- `composer ide-helper` funciona en local, para la relación nueva (TASK-002).
- Chromium de Playwright está instalado para `composer test:browser` (TASK-013 y TASK-015).

## Non-Goals

- Analítica general de la aplicación o seguimiento de otros enlaces.
- Contar clics de invitados o de la barra de invitados.
- Guardar cada clic repetido: solo cuenta el primero de cada usuario.
- Cambiar el diseño de los anuncios en la aplicación.
- Registrar los clics en el registro de actividad.
- Un modelo Eloquent propio para los clics: como los cierres, se usa la tabla con `DB::table` y la relación `BelongsToMany`.

## Contracts

- **Ruta del clic** — `POST /announcements/{announcement}/click`, nombre `announcements.click`, middleware `auth` y `throttle:20,1,announcements.click`. Responde 200 `{"clicked": true}`, 401 sin sesión, 403 si el anuncio no está disponible o no tiene botón, 404 si no existe y 429 al pasar el límite.
- **Regla de conteo** — Una fila por pareja `(announcement_id, user_id)`; repetir la petición no cambia nada. Borrar el anuncio o el usuario borra sus clics en cascada.
- **Permiso del clic** — `AnnouncementPolicy::click()` = `availableTo($user)` y el anuncio tiene botón. No excluye los anuncios cerrados, así que el orden entre el clic y el cierre no importa.
- **Navegación** — `AnnouncementButton` registra el clic sin `preventDefault` y sin esperar la respuesta. Si falla, no muestra nada: el destino del botón se respeta siempre. La barra de invitados no cambia.
- **Panel** — Un anuncio sin botón muestra '—' con "no aplica" en el widget y en la tabla, nunca 0. La barra de invitados muestra '—' con su propio texto.
- **Sin auditoría** — Ni el controlador ni el seeder escriben en `activity_log`.

## Existing Code Leverage

- `AnnouncementDismissalController` y `AnnouncementDismissTest` son la receta del controlador y de sus pruebas (`#[Authorize]`, `insertOrIgnore`, 401/403/404/429).
- `AnnouncementPolicy::dismiss()` ya resuelve la disponibilidad con `availableTo()`.
- `useAnnouncementDismiss` muestra cómo llamar a una ruta de Wayfinder con `http.getClient().request`.
- `BuildsDailyActivityCharts::getDailyActivityChartData()` acepta un query builder plano, así que sirve para la gráfica de clics.
- `dismissalsStat()` y `reachStat()` del widget de rendimiento, y `dismissalsStat()` del resumen, son el patrón de las estadísticas nuevas.
- `AnnouncementMigrationTest` es el patrón de la prueba de la migración.

## Tasks

### Persistencia

### TASK-001: Tabla `announcement_clicks`

Crear con `php artisan make:migration` (y moverla a `app/Modules/Announcement/Database/Migrations/`, que `AnnouncementServiceProvider` ya carga) la tabla `announcement_clicks`, con la misma forma que `announcement_dismissals`: `id`, `announcement_id` y `user_id` con `constrained()->cascadeOnDelete()`, `created_at` nullable y `unique(['announcement_id', 'user_id'])`. Se guarda solo el primer clic de cada usuario. Agregar `AnnouncementClickMigrationTest`, siguiendo el patrón de `AnnouncementMigrationTest`. Esa prueba revierte la migración que crea `announcements`, así que antes debe revertir también la de clics (la clave foránea lo impide).

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. `migrate` crea la tabla con su índice único, y `migrate:rollback` la borra sin tocar `announcements` ni `announcement_dismissals`.
2. Falla: un segundo insert con el mismo anuncio y el mismo usuario lanza `UniqueConstraintViolationException`.
3. Borde: borrar el anuncio o el usuario borra sus clics en cascada.

**writeScope:**

- `app/Modules/Announcement/Database/Migrations/2026_12_07_164716_create_announcement_clicks_table.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementClickMigrationTest.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementMigrationTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Database/Migrations app/Modules/Announcement/Tests/Database/AnnouncementClickMigrationTest.php && php artisan test --compact app/Modules/Announcement/Tests/Database`

### TASK-002: Relación `clickedBy()` en el modelo

Agregar a `Announcement` la relación `clickedBy(): BelongsToMany` hacia `User` sobre `announcement_clicks`, con `withPivot('created_at')` y la misma forma que `dismissedBy()`, más su `@property-read` en el docblock de la clase. Correr `composer ide-helper` y después Pint. Actualizar el docblock de `AnnouncementService::delete()`, que hoy dice que borra la imagen y los cierres, para que mencione también los clics (los borra la cascada de TASK-001). Agregar a `AnnouncementModelTest` un caso para la relación.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

1. `$announcement->clickedBy` devuelve los usuarios que hicieron clic, con `pivot->created_at`, y la prueba nueva lo comprueba.
2. Borde: los clics de otro anuncio no aparecen, y un anuncio sin clics devuelve una colección vacía.

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Models/Announcement.php app/Modules/Announcement/Services/AnnouncementService.php app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Models/Announcement.php app/Modules/Announcement/Services/AnnouncementService.php && php artisan test --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

### Registro del clic

### TASK-003: Permiso `click` en `AnnouncementPolicy`

Agregar `AnnouncementPolicy::click(User, Announcement): bool`. Permite el clic si el anuncio cumple `availableTo($user)`, igual que `dismiss()`: aprobado, vigente, de su audiencia y en una presentación para usuarios con sesión, nunca la barra de invitados. `availableTo()` **no** excluye los anuncios ya cerrados, así que el botón que además cierra (tarjetas y diálogo) no compite con el cierre. Además, el anuncio debe tener botón: `Announcement::hasButton()`, nuevo en el modelo, exige `button_url` y la etiqueta en algún idioma. Lo reutilizan TASK-010 y TASK-012. Actualizar el docblock de la clase. Agregar a `AnnouncementPolicyTest` los casos del permiso.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. Un usuario puede registrar el clic en un anuncio aprobado y vigente con botón que tiene disponible, aunque ya lo haya cerrado.
2. Falla: se niega para un anuncio sin botón, programado, vencido, no aprobado, de otra audiencia o en la barra de invitados.

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Policies/AnnouncementPolicy.php`
- `app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Policies/AnnouncementPolicy.php app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Policies/AnnouncementPolicy.php && php artisan test --compact app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`

### TASK-004: Ruta y controlador `announcements.click`

Crear `AnnouncementClickController::click(Request, Announcement): JsonResponse` con `#[Authorize('click', 'announcement')]`, siguiendo a `AnnouncementDismissalController`. Guarda el clic con `insertOrIgnore` en `announcement_clicks` y responde `{"clicked": true}`. No escribe en el registro de actividad. Registrar en `routes/routes.php` `POST announcements/{announcement}/click`, con nombre `announcements.click` y middleware `['auth', 'throttle:20,1,announcements.click']`. Crear `AnnouncementClickTest` en `Tests/Crud/`, siguiendo a `AnnouncementDismissTest`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003

**Acceptance Criteria:**

1. `POST announcements/{id}/click` de un usuario con sesión responde 200 con `{"clicked": true}` y guarda una sola fila aunque se repita. Un usuario que ya cerró el anuncio también puede registrar el clic.
2. Falla: un invitado recibe 401 sin guardar nada; un anuncio no disponible o sin botón da 403; uno que no existe, 404; el clic 21 dentro del mismo minuto da 429 con `Retry-After`.
3. Borde: el clic no crea ninguna fila en `activity_log`.

**writeScope:**

- `app/Modules/Announcement/Controllers/AnnouncementClickController.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementClickTest.php`
- `app/Modules/Announcement/routes/routes.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Controllers/AnnouncementClickController.php app/Modules/Announcement/routes/routes.php app/Modules/Announcement/Tests/Crud/AnnouncementClickTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Controllers/AnnouncementClickController.php app/Modules/Announcement/routes/routes.php && php artisan route:list --name=announcements.click && php artisan test --compact app/Modules/Announcement/Tests/Crud`

### TASK-005: Regenerar Wayfinder para el clic

Correr `php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction` y revisar el diff: debe aparecer `actions/App/Modules/Announcement/Controllers/AnnouncementClickController` con `click`, y la ruta `announcements.click` con la URI `/announcements/{announcement}/click`. Solo cambian archivos generados; no se editan a mano.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004

**Acceptance Criteria:**

1. `click(id).url` resuelve a `/announcements/{id}/click`, con método `post`.
2. Borde: el diff solo agrega lo del clic. `dismiss` y las demás rutas no cambian.

**writeScope:**

- `resources/js/shared/wayfinder/actions/App/Modules/Announcement/Controllers/AnnouncementClickController.ts (generado)`
- `resources/js/shared/wayfinder/routes/announcements/index.ts (generado)`

**validateCommand:** `php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction && npm run types`

### TASK-006: El botón del anuncio registra el clic

Crear `utils/announcementClick.ts` con `recordAnnouncementClick(announcementId: number): void`. Manda el `POST` a `click(announcementId).url` (Wayfinder) con `http.getClient().request` y `Accept: application/json`, como `useAnnouncementDismiss`. No espera la respuesta y descarta en silencio cualquier error, incluido el 429: no hay toast, porque el usuario no pidió nada. En `AnnouncementButton` (`components/ui/AnnouncementContent.tsx`), el `onClick` del `Link` y del `<a>` llama primero a `recordAnnouncementClick(announcement.id)` y después a `onAction?.()`, sin `preventDefault`. La navegación sigue igual: el `Link` interno es una visita de Inertia, así que la página no se descarga y la petición termina, y el externo abre otra pestaña. La barra de invitados (`banner/AnnouncementBanner.tsx`) tiene su propio botón y no cambia. La util no se exporta en `index.ts`, porque es interna del módulo.

**Type:** feature · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005

**Acceptance Criteria:**

1. Un clic en el botón de la pila, de una tarjeta o del diálogo manda un `POST` a `/announcements/{id}/click` y sigue navegando al destino. En tarjetas y diálogo también se cierra el anuncio, como hoy.
2. Falla: si la petición falla (red, 403 o 429), el usuario llega igual a su destino y no ve ningún error.
3. Borde: la barra de invitados no hace ninguna petición de clic.

**writeScope:**

- `resources/js/modules/announcement/utils/announcementClick.ts`
- `resources/js/modules/announcement/components/ui/AnnouncementContent.tsx`

**validateCommand:** `npx prettier --check resources/js/modules/announcement/utils/announcementClick.ts resources/js/modules/announcement/components/ui/AnnouncementContent.tsx && npx eslint resources/js/modules/announcement/utils/announcementClick.ts resources/js/modules/announcement/components/ui/AnnouncementContent.tsx && npm run types`

### Datos de prueba

### TASK-007: Estados `dismissedBy()` y `clickedBy()` en la factory

Agregar a `AnnouncementFactory` dos estados: `dismissedBy(array $users)` y `clickedBy(array $users)`. Con `afterCreating`, insertan una fila por usuario en `announcement_dismissals` o en `announcement_clicks`, con `created_at` entre `starts_at` y ahora (o `ends_at` si ya terminó). Ninguno de los dos sale de los permisos: son datos de prueba. Agregar a `AnnouncementModelTest` un caso que cubra los dos.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-002

**Acceptance Criteria:**

1. `->clickedBy([$a, $b])->createOne()` deja dos clics y `->dismissedBy([$a])` un cierre, con fechas dentro de la vida del anuncio.
2. Borde: repetir un usuario no rompe nada (se guarda una sola vez), y sin usuarios no se crea ninguna fila.

**writeScope:**

- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Database/Factories/AnnouncementFactory.php app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Database/Factories/AnnouncementFactory.php && php artisan test --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

### TASK-008: El seeder siembra cierres y clics coherentes

Hoy `AnnouncementSeeder` no siembra ningún cierre. Agregar un paso al final de `run()`: para cada anuncio aprobado que ya empezó y que no es la barra de invitados, tomar usuarios no administradores de su audiencia y sembrar cierres y clics con `attach()` sobre `dismissedBy()` y `clickedBy()`: el anuncio ya existe, así que los estados `afterCreating` de TASK-007 no sirven aquí. Reglas de coherencia: (1) solo hay clics si el anuncio tiene botón; (2) en tarjeta de esquina, tarjeta del feed y diálogo, el botón también cierra, así que cada usuario que hizo clic también cerró, con la misma fecha; (3) en la pila de avisos el clic no cierra, así que los clics son independientes; (4) las fechas caen entre el inicio y hoy, o el fin. Si no hay usuarios, el paso no hace nada. Agregar casos a `AnnouncementSeederTest`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-007

**Acceptance Criteria:**

1. Con usuarios sembrados, los anuncios vigentes o vencidos con botón tienen clics, y en las presentaciones donde el botón cierra cada clic tiene su cierre.
2. Borde: los anuncios sin botón, programados, no aprobados o de la barra de invitados no tienen clics, y ninguna fecha cae fuera de la vida del anuncio.
3. Falla: sin usuarios, el seeder no siembra cierres ni clics, y las pruebas actuales del seeder siguen pasando sin cambios. Tampoco escribe en el registro de actividad.

**writeScope:**

- `app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php`
- `app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php && php artisan test --compact app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`

### Panel

### TASK-009: Textos del panel para los clics

Agregar en `lang/en/admin/announcements.php` y `lang/es/admin/announcements.php` las claves que usan TASK-010 a TASK-012: en `widgets.performance`, `clicks`, `clicks_rate` (":rate of its audience clicked" con `:users`/`:audience`), `clicks_empty`, `clicks_no_button` y `clicks_guests`; en `widgets.overview`, `clicks`, `clicks_most_clicked` y `clicks_empty`; y en `table`, `clicks`. Las mismas claves en los dos idiomas.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** —

**Acceptance Criteria:**

1. Cada clave nueva existe en `en` y en `es`, con los mismos placeholders.
2. Falla: la prueba de paridad de Admin falla si falta una clave en uno de los dos idiomas.

**writeScope:**

- `lang/en/admin/announcements.php`
- `lang/es/admin/announcements.php`

**validateCommand:** `vendor/bin/pint --format agent lang/en/admin/announcements.php lang/es/admin/announcements.php && php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-010: Estadística de clics en "Rendimiento del anuncio"

Agregar `clicksStat()` a `AnnouncementPerformanceOverview`, entre los cierres y el alcance. Valor: el total de clics. Gráfica: clics por día, con la misma ventana que los cierres, máximo `MAX_CHART_DAYS`. Descripción: la tasa de clics sobre la audiencia con sesión (`Number::percentage`, como `reachStat`) o `clicks_empty` si no hay clics. Sin botón (`hasButton()`), el valor es '—' con `clicks_no_button`; en la barra de invitados, '—' con `clicks_guests`. Para no repetir lógica, extraer dentro del widget el cálculo de la ventana de días (`chartWindow()`) y el tamaño de la audiencia (`audienceCount()`), que hoy viven dentro de `dismissalsStat()` y `reachStat()`. Agregar los casos a `AnnouncementPerformanceOverviewTest`.

**Type:** feature · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-007, TASK-009

**Acceptance Criteria:**

1. Un anuncio vigente con botón y 2 clics sobre una audiencia de 4 usuarios muestra 2 clics, una tasa del 50 % y una gráfica diaria que solo cuenta sus propios clics.
2. Borde: sin botón muestra '—' con "no aplica"; en la barra de invitados, '—' con su texto; con audiencia vacía, no divide por cero.
3. Los cierres, la visibilidad y el alcance siguen mostrando lo mismo que antes: las pruebas actuales pasan sin cambios.

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php app/Modules/Admin/Tests/Translations`

### TASK-011: Clics de la semana en el resumen del listado

Agregar `clicksStat()` a `AnnouncementsOverview`, después de los cierres: los clics de los últimos 7 días (constante `CLICK_CHART_DAYS = 7`), con gráfica diaria y el anuncio con más clics (`clicks_most_clicked`), con el mismo desempate por id que `dismissalsStat()`. Si no hay clics, `clicks_empty`. Agregar los casos a `AnnouncementsOverviewTest`.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-007, TASK-009

**Acceptance Criteria:**

1. Con clics en la semana, la estadística muestra el total y nombra el anuncio con más clics.
2. Borde: los clics de hace más de 7 días no cuentan, y sin clics se muestra el texto vacío.
3. Las otras estadísticas no cambian, incluida la de revisión, que solo ven los revisores.

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementsOverviewTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementsOverviewTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementsOverviewTest.php`

### TASK-012: Columna de clics en la tabla de anuncios (expansión)

En `AnnouncementsTable`, agregar `withCount('clickedBy')` a `modifyQueryUsing` y una columna `TextColumn::make('clicked_by_count')` con la etiqueta `table.clicks`, ordenable, `toggleable()`, alineada a la derecha y con '—' para los anuncios sin botón (`hasButton()`). Va después de `display`. Agregar a `ListAnnouncementsTest` un caso con el conteo, el orden y el anuncio sin botón.

**Type:** feature · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-002, TASK-007, TASK-009

**Acceptance Criteria:**

1. La columna muestra el número de usuarios que hicieron clic en cada anuncio y se ordena por él.
2. Borde: un anuncio sin botón muestra '—', no 0.
3. Falla: la consulta del listado no hace N+1: el conteo sale de `withCount` en una sola consulta.

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables app/Modules/Admin/Tests/Translations`

### Navegador, documentación y gates

### TASK-013: Prueba de navegador del clic

Agregar a `AnnouncementBrowserTest` dos casos. (1) Un usuario con sesión hace clic en el botón interno de la tarjeta de esquina: llega a la página de destino, la tarjeta se cierra y queda un clic y un cierre en la base. (2) Un invitado hace clic en el botón de la barra: llega a su destino y no queda ningún clic.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-004, TASK-006

**Acceptance Criteria:**

1. El usuario con sesión llega al destino del botón y se registra exactamente un clic.
2. Borde: el clic de un invitado en la barra no registra nada y no lleva a ninguna página de error.

**writeScope:**

- `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php`

**validateCommand:** `vendor/bin/pint --format agent app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php && composer test:browser`

### TASK-014: Documentación del módulo

Actualizar `docs/architecture/modules/announcement.md`: la tabla `announcement_clicks` en Persistence; la ruta `announcements.click`, `AnnouncementPolicy::click()` y que los clics no se auditan en Application; las estadísticas nuevas en Overview y Performance; la columna de la tabla; y `recordAnnouncementClick` en el frontend. En `CLAUDE.md`, sumar los clics a la fila de Announcement del mapa de módulos. En `docs/architecture/modules/admin.md`, sumar `click` a la frase de `AnnouncementPolicy` (hoy dice que agrega el `dismiss` de la aplicación) y la columna de clics a la descripción de `Tables/AnnouncementsTable`.

**Type:** docs · **Effort:** S · **Agent:** `general-purpose` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-006, TASK-008, TASK-010, TASK-011, TASK-012

**Acceptance Criteria:**

1. La documentación nombra la tabla, la ruta con su throttle, el permiso, las estadísticas, la columna y la util del frontend, y dice que el clic no se audita.
2. Borde: ningún texto queda contradiciendo el código (por ejemplo, "four stats" en el resumen ahora son cinco).

**writeScope:**

- `docs/architecture/modules/announcement.md`
- `CLAUDE.md`
- `docs/architecture/modules/admin.md`

**validateCommand:** `rg -n 'announcement_clicks|announcements.click|recordAnnouncementClick' docs/architecture/modules/announcement.md CLAUDE.md`

### TASK-015: Gates finales de calidad

Correr los gates del criterio 4, en orden:
1. `composer rector-clear-cache`, `composer rector-dry` y `composer rector`.
2. `vendor/bin/pint --format agent` y `composer phpstan`.
3. `npm run format:check`, `npm run lint:check`, `npm run types`, `npm run build` y `npm run build:ssr`.
4. Las pruebas de anuncios: `php artisan test --compact` sobre Announcement y Admin/Announcements, y las de navegador (`composer test:browser`).
5. Pedir al usuario que corra la suite completa.
6. `composer doctor`, al final.

Solo escribe si Rector o Pint corrigen algo.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-013, TASK-014

**Acceptance Criteria:**

1. Todos los gates pasan. Si Rector propone algo, se revisa con `rector-dry` y se aplica.
2. Falla: si un gate falla, se arregla en la tarea dueña del archivo y no se pasa a `composer doctor` hasta que todo esté verde. `composer doctor` es lo último que se corre.

**writeScope:**

- (ninguno; solo escribe si Rector o Pint corrigen algo)

**validateCommand:** `composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr && php artisan test --compact app/Modules/Announcement/Tests app/Modules/Admin/Tests/Filament/Resources/Announcements app/Modules/Admin/Tests/Translations && composer test:browser && composer doctor`

### Modelos pivot

### TASK-016: Modelos pivot `AnnouncementClick` y `AnnouncementDismissal`

Crear en `Models/` dos modelos que extienden `Pivot`: `AnnouncementClick` (tabla `announcement_clicks`) y `AnnouncementDismissal` (tabla `announcement_dismissals`), sin `updated_at` (un pivot toma la columna de su modelo padre, así que `setUpdatedAt()` no hace nada), con `created_at` como `immutable_datetime`, relaciones `announcement()` y `user()` y el docblock de propiedades. Rector pone la tabla en `#[Table]` y exige `HasFactory`, así que cada modelo tiene su factory (`AnnouncementClickFactory`, `AnnouncementDismissalFactory`). `clickedBy()` y `dismissedBy()` de `Announcement` reciben la clase del pivot (`belongsToMany(User::class, AnnouncementClick::class)`), que aplica `using()` y lee la tabla del modelo. Regenerar `composer ide-helper` y pasar Pint. Nota: por Rector y las factories, esta tarea acabó tocando más de 3 archivos (modelos, factories, `Announcement`, `AnnouncementFactory` y `AnnouncementModelTest`).

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-015

**Acceptance Criteria:**

1. `$announcement->clickedBy` y `dismissedBy` devuelven los mismos usuarios que antes, y su `pivot` es una instancia del modelo nuevo con `created_at` como `CarbonImmutable`.
2. Borde: las pruebas actuales del modelo, de la migración y del cascade siguen pasando sin cambios.

**writeScope:**

- `app/Modules/Announcement/Models/AnnouncementClick.php`
- `app/Modules/Announcement/Models/AnnouncementDismissal.php`
- `app/Modules/Announcement/Models/Announcement.php`

**validateCommand:** `vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Models && php artisan test --compact app/Modules/Announcement/Tests/Models app/Modules/Announcement/Tests/Database`

### TASK-017: Los controladores guardan con los modelos

`AnnouncementClickController` y `AnnouncementDismissalController` cambian `DB::table(...)->insertOrIgnore` por `AnnouncementClick::query()->insertOrIgnore` y `AnnouncementDismissal::query()->insertOrIgnore`. La regla de una sola fila por usuario sigue en la clave única.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-016

**Acceptance Criteria:**

1. Las pruebas de `Crud/` (clic y cierre) pasan sin cambios: 200, un solo registro al repetir, 401, 403, 404 y 429.
2. Falla: ningún controlador usa ya `DB::table` sobre estas tablas.

**writeScope:**

- `app/Modules/Announcement/Controllers/AnnouncementClickController.php`
- `app/Modules/Announcement/Controllers/AnnouncementDismissalController.php`

**validateCommand:** `php artisan test --compact app/Modules/Announcement/Tests/Crud`

### TASK-018: Los widgets consultan con los modelos

`AnnouncementPerformanceOverview` (`clickQuery()` y `dismissalQuery()`) y `AnnouncementsOverview` (estadísticas y gráficas semanales) usan `AnnouncementClick::query()` y `AnnouncementDismissal::query()`, con `whereBelongsTo($announcement)` donde filtran por anuncio. `BuildsDailyActivityCharts` ya acepta un builder de Eloquent.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-016

**Acceptance Criteria:**

1. Las pruebas de los dos widgets pasan sin cambios: valores, descripciones y gráficas iguales.
2. Falla: ningún widget usa ya `DB::table` sobre estas tablas.

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets`

### TASK-019: Las pruebas y sus ayudas usan los modelos

`AnnouncementSeederTest`, `AnnouncementTestData::recordDismissal()` y `AnnouncementBrowserTest` consultan o escriben con los modelos en vez de `DB::table`. Las pruebas de migraciones siguen con `DB::table`, porque prueban el esquema.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-016

**Acceptance Criteria:**

1. Las pruebas del seeder, del navegador y las que usan `recordDismissal()` pasan con los mismos casos.
2. Borde: las pruebas de migraciones siguen usando `DB::table` y no cambian.

**writeScope:**

- `app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`
- `app/Modules/Announcement/Tests/Support/AnnouncementTestData.php`
- `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Announcement/Tests/Seeders && composer test:browser`

### TASK-020: Documentación y gates de los modelos pivot

Nombrar `AnnouncementClick` y `AnnouncementDismissal` en Persistence de `announcement.md`, y volver a correr los gates de TASK-015, con `composer doctor` al final.

**Type:** docs · **Effort:** S · **Agent:** `general-purpose` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-017, TASK-018, TASK-019

**Acceptance Criteria:**

1. La documentación nombra los dos modelos y dice que las relaciones los usan.
2. Falla: todos los gates pasan y `composer doctor` es lo último que se corre.

**writeScope:**

- `docs/architecture/modules/announcement.md`

**validateCommand:** `composer rector-clear-cache && composer rector-dry && composer phpstan && composer test && composer doctor`

## Failure Modes

- **La visita de Inertia cancela la petición del clic** — Las visitas de Inertia no descargan la página, así que la petición de `http.getClient()` termina. TASK-013 lo comprueba en el navegador.
- **El clic llega después del cierre y se rechaza** — `click()` usa `availableTo()`, que no excluye los anuncios cerrados. TASK-004 tiene un caso con un anuncio ya cerrado.
- **El seeder siembra datos incoherentes (clics sin cierre en presentaciones que cierran, fechas fuera de la vida del anuncio)** — Las reglas de TASK-008 y sus pruebas.
- **La columna de la tabla hace N+1** — `withCount('clickedBy')` en `modifyQueryUsing`, con un criterio de aceptación en TASK-012.
- **Faltan textos en un idioma** — TASK-009 va antes que los widgets y la tabla, y se valida con las pruebas de paridad de Admin.

## Ship Cut

Si la ejecución para a mitad: con TASK-001 a TASK-006 los clics ya se registran, aunque el panel todavía no los muestre. TASK-009 y TASK-010 suman el widget de rendimiento, el núcleo del valor para el administrador. TASK-011 (resumen), TASK-012 (columna, la expansión) y TASK-007 y TASK-008 (datos de prueba) se pueden entregar después. TASK-013 a TASK-015 cierran la tarea.

## Test Coverage Map

| Área | Pruebas |
| --- | --- |
| Migración | AnnouncementClickMigrationTest (nuevo) |
| Modelo y factory | AnnouncementModelTest (casos nuevos) |
| Permiso | AnnouncementPolicyTest (casos nuevos) |
| Ruta del clic | AnnouncementClickTest (nuevo) |
| Seeder | AnnouncementSeederTest (casos nuevos) |
| Panel | AnnouncementPerformanceOverviewTest, AnnouncementsOverviewTest, ListAnnouncementsTest, AdminTranslationKeysTest, AdminHardcodedTextTest |
| Navegador | AnnouncementBrowserTest (casos nuevos) |

## Execution Summary

- **Tareas:** 20
- **Ruta crítica:** TASK-001 → TASK-004 → TASK-005 → TASK-006 → TASK-013 → TASK-015 → TASK-016 → TASK-017 → TASK-020
- **Capas:**
  - L0: TASK-001, TASK-003, TASK-009
  - L1: TASK-002, TASK-004
  - L2: TASK-005, TASK-007
  - L3: TASK-006, TASK-008, TASK-010, TASK-011, TASK-012
  - L4: TASK-013, TASK-014
  - L5: TASK-015
  - L6: TASK-016
  - L7: TASK-017, TASK-018, TASK-019
  - L8: TASK-020

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | — |
| TASK-004 | TASK-001, TASK-003 |
| TASK-005 | TASK-004 |
| TASK-006 | TASK-005 |
| TASK-007 | TASK-002 |
| TASK-008 | TASK-007 |
| TASK-009 | — |
| TASK-010 | TASK-002, TASK-007, TASK-009 |
| TASK-011 | TASK-007, TASK-009 |
| TASK-012 | TASK-002, TASK-007, TASK-009 |
| TASK-013 | TASK-004, TASK-006 |
| TASK-014 | TASK-006, TASK-008, TASK-010, TASK-011, TASK-012 |
| TASK-015 | TASK-013, TASK-014 |
| TASK-016 | TASK-015 |
| TASK-017 | TASK-016 |
| TASK-018 | TASK-016 |
| TASK-019 | TASK-016 |
| TASK-020 | TASK-017, TASK-018, TASK-019 |
