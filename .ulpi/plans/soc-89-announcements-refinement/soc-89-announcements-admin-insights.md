# Plan: SOC-89 (extra) — Announcement admin insights and shortcuts

**Plan padre:** `soc-89-announcements-refinement` · **Linear:** sin tarea propia · **Modo:** EXPANSION · **Revisión por defecto:** claude

## Overview

Plan extra de SOC-89, sin tarea propia en Linear. Agrega al panel de anuncios seis mejoras para consultar datos y actuar más rápido, más un extra:

1. **Rendimiento en la vista de cada anuncio:** estado de visibilidad, cierres por día y alcance.
2. **Acciones en la vista:** Vista previa, Duplicar y Desactivar ahora, que hoy solo están en la tabla.
3. **Aviso de choques:** para las cuatro formas que muestran un solo anuncio a la vez (esquina, feed, diálogo y barra). Nombra el anuncio con el que choca y aparece en el formulario, en la vista y al aprobar.
4. **Notificaciones con enlace:** las de revisión y decisión llevan un botón que abre el anuncio.
5. **Filtros:** "Visibles entre" y "Creados por mí".
6. **Desactivar en bloque** varios anuncios vigentes.

**Extra (EXPANSION):** se avisa al autor cuando otro administrador desactiva su anuncio.

## Scope Challenge

**Ya existe:**

- `dialogsOverlapping()` y el aviso del formulario `overlappingDialogsHint()`, solo para diálogos y sin nombrar el anuncio.
- Notificaciones en la campana del panel (`databaseNotifications()`) para revisores y para el autor, sin contenido ni enlace.
- Duplicar y desactivar como acciones privadas de `AnnouncementsTable`; la vista solo tiene revisión y Editar.
- `AnnouncementsOverview` y `BuildsDailyActivityCharts`, que ya acepta un query builder.
- Filtros por estado, tipo, categoría, audiencia y forma.

**Se reutiliza:**

- `AnnouncementService::unpublish()` y `duplicate()` (bloqueo, actividad, `LogicException`).
- `PostActivityOverview` como patrón de widget con `$record` en `ViewPost`.
- `PreviewAnnouncementAction` como patrón de acción extraída.

**Es nuevo:**

- Scope `overlappingInSlot()` y `overlappingAnnouncements()`.
- Widget `AnnouncementPerformanceOverview`.
- Acciones `DuplicateAnnouncementAction` y `UnpublishAnnouncementAction`, la acción masiva y dos filtros.
- Botones en las notificaciones y el aviso por desactivación.

**Decisiones:**

- Modo EXPANSION: se permitió un extra (TASK-007).
- Puntos 3 y 4: ampliar lo que existe, no rehacerlo.
- Sin tarea en Linear; el plan vive junto al plan original de SOC-89.

## Prerequisites

- El plan original de SOC-89 está implementado, incluidas la tarjeta del feed y el resumen `AnnouncementsOverview`.
- El panel tiene `databaseNotifications()` activo (ya lo tiene, `AdminPanelProvider`).

## Non-Goals

- **Registrar los clics en el botón del anuncio (punto 7):** queda para otra tarea; necesita una tabla y un endpoint nuevos.
- Bloquear el guardado o la aprobación por un choque: el aviso solo informa.
- Notificaciones en tiempo real o por correo.
- Contar los cierres de invitados (viven en su navegador).
- Cambios en la aplicación React.

## Contracts

### Qué es un choque

Dos anuncios de la **misma** forma con `maxVisible() === 1` (esquina, feed, diálogo, barra) cuyos períodos se cruzan, un fin vacío cuenta como sin fin, ninguno terminado, y el otro aprobado o en revisión. Las audiencias no se comparan, igual que hoy. El aviso nunca bloquea.

### Notificaciones sin contenido

Los botones solo llevan la URL de la vista. El título y el cuerpo del anuncio nunca se guardan en `notifications`. La URL sale de la ruta con nombre del panel, así que el módulo Announcement no importa clases de Admin.

### Alcance

`usuarios distintos que cerraron / usuarios de la audiencia`. `all` y `authenticated`: todos los usuarios. `without_two_factor`: sin `two_factor_confirmed_at`. Barra: no aplica. Audiencia 0: "—".

### Dueños de archivos compartidos

`lang/{en,es}/admin/announcements.php` es de TASK-001; TASK-013 borra la clave que quedó sin uso. `AnnouncementsTable.php` pasa en serie por TASK-008, TASK-011 y TASK-012. `AnnouncementService.php` pasa por TASK-006 y TASK-007. `Announcement.php` pasa por TASK-002 y TASK-003.

## Existing Code Leverage

- `app/Modules/Announcement/Models/Announcement.php` — `dialogsOverlapping()`, `running()`, `scheduled()`, `approved()`, `isRunning()`.
- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php` — `overlappingDialogsHint()`, `dateFrom()`.
- `app/Modules/Announcement/Services/AnnouncementService.php` — `scheduleReviewerSubmissionNotification()`, `scheduleAuthorDecisionNotification()`, `withLocale()`, `unpublish()`.
- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php` — `duplicateAction()`, `unpublishAction()`, filtros.
- `app/Modules/Admin/Filament/Resources/Posts/Widgets/PostActivityOverview.php` — widget con `$record`.
- `app/Modules/Admin/Filament/Concerns/BuildsDailyActivityCharts.php` — gráfica diaria.

## Tasks

### TASK-001: Add the admin texts for the six improvements

En `lang/{en,es}/admin/announcements.php` se agregan todas las claves nuevas de una vez, para que las tareas siguientes no compitan por los mismos archivos:

* **`form.overlapping_slot`:** reemplaza `form.overlapping_dialogs`. Nombra la forma y el anuncio con el que choca: "Coincide con «:title» (:dates). Solo se muestra un anuncio de :display a la vez." y una variante plural "… y :count más".
* **`infolist.overlap`:** etiqueta y texto del aviso en la vista.
* **`actions.approve.overlap_warning`:** el mismo aviso dentro del modal de aprobación.
* **`notifications.*.open`:** textos de los botones "Revisar anuncio" y "Ver anuncio"; y `notifications.unpublished.{title,body}` para el aviso al autor (extra).
* **`widgets.performance.*`:** estado (`visible_until`, `visible_no_end`, `starts_in`, `ended_ago`, `not_approved`), cierres (`dismissals`, `dismissals_empty`), alcance (`reach`, `reach_description`, `reach_guests`).
* **`filters.visible_between`** (con `from`/`until`) y **`filters.created_by_me`**.
* **`actions.bulk_unpublish`** (etiqueta, descripción del modal y resultado con `:count`/`:skipped`).

`form.overlapping_dialogs` se conserva: TASK-003 deja de usarla y TASK-013 la borra.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `lang/en/admin/announcements.php`
- `lang/es/admin/announcements.php`

**Acceptance Criteria:**

1. Los dos idiomas tienen las mismas claves; la prueba de paridad pasa.
2. Los textos con conteo usan `trans_choice` con formas para 1 y para varios; la prueba falla si falta una forma en un idioma.
3. `form.overlapping_dialogs` sigue existiendo, así que el formulario actual no muestra una clave cruda.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-002: Generalize the overlap query to every single-slot display

En `Announcement.php`:

* Nuevo scope `overlappingInSlot(AnnouncementDisplay $display, CarbonImmutable $startsAt, ?CarbonImmutable $endsAt, ?int $exceptId = null)`, con la misma regla de fechas que `dialogsOverlapping()`. Devuelve vacío si `$display->maxVisible() > 1` (la pila admite 3).
* Solo cuenta anuncios **aprobados o en revisión**; borradores y rechazados no se van a mostrar y no generan aviso.
* Nuevo método `overlappingAnnouncements(): Collection`, que aplica el scope al propio anuncio (ordenado por `starts_at`). Lo usan la vista y el modal de aprobación.
* `dialogsOverlapping()` pasa a delegar en el scope nuevo con `AnnouncementDisplay::Dialog`, así el formulario sigue funcionando; TASK-003 lo borra.

La prueba se renombra a `AnnouncementSlotOverlapTest.php` (se crea el nuevo, que también cubre los diálogos, y luego se borra `AnnouncementDialogOverlapTest.php`, según la preferencia del proyecto) y cubre las cuatro formas de un solo lugar.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Tests/Queries/AnnouncementSlotOverlapTest.php`
- `app/Modules/Announcement/Tests/Queries/AnnouncementDialogOverlapTest.php`

**Archivos nuevos:** `app/Modules/Announcement/Tests/Queries/AnnouncementSlotOverlapTest.php`

**Archivos a borrar:** `app/Modules/Announcement/Tests/Queries/AnnouncementDialogOverlapTest.php`

**Acceptance Criteria:**

1. Una tarjeta en la esquina, una del feed, un diálogo y una barra detectan a otra de la **misma** forma cuyas fechas se cruzan; un anuncio de otra forma no cuenta.
2. La pila de avisos nunca devuelve choques, y un borrador o un rechazado con las mismas fechas tampoco.
3. Un anuncio sin fecha de fin choca con cualquiera que empiece después, y uno que ya terminó no choca con nada.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Queries/AnnouncementSlotOverlapTest.php`

### TASK-003: Show the slot overlap warning in the form

En `AnnouncementForm.php`, `overlappingDialogsHint()` pasa a `overlappingSlotHint()`:

* Se aplica a la esquina, el feed, el diálogo y la barra, no solo al diálogo.
* Nombra el primer anuncio que choca con sus fechas y, si hay más, "y :count más" (`form.overlapping_slot`).
* Sigue sin bloquear el guardado.

Se borra `dialogsOverlapping()` del modelo, que ya no usa nadie. La clave `form.overlapping_dialogs` queda sin uso y la borra TASK-013.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`
- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php`

**Acceptance Criteria:**

1. Al elegir "Tarjeta en el feed" con fechas que cruzan otra tarjeta del feed aprobada, el formulario muestra su título y sus fechas.
2. Al editar, el propio anuncio no cuenta como choque, y la pila de avisos nunca muestra el aviso.
3. Guardar con un choque sigue funcionando; el aviso no es un error de validación.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`

### TASK-004: Show the slot overlap warning on the announcement view

En `AnnouncementInfolist.php`, sección "Cómo se muestra": una entrada de aviso (color `warning`, ícono de alerta) visible solo si `overlappingAnnouncements()` no está vacío.

* Lista cada anuncio con sus fechas.
* Enlaza cada uno a su vista cuando el administrador puede verlo (`AnnouncementResource::getUrl('view')`).

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`

**Acceptance Criteria:**

1. La vista de un diálogo que se cruza con otro diálogo aprobado muestra el aviso con el título y el enlace del otro.
2. Sin choques, o en un anuncio de la pila, la entrada no aparece.
3. Un anuncio terminado no muestra aviso, aunque en su momento haya chocado.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`

### TASK-005: Warn about overlaps before approving

En `ApproveAnnouncementAction.php`, la descripción del modal agrega `actions.approve.overlap_warning` con los títulos que chocan, para que quien revisa lo vea antes de aprobar. No bloquea la aprobación.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Actions/ApproveAnnouncementAction.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php`

**Acceptance Criteria:**

1. Al aprobar una barra que se cruza con otra barra aprobada, el modal nombra la otra barra.
2. Sin choques, el modal muestra la descripción de siempre.
3. Aprobar con un choque sigue aprobando el anuncio y registrando la revisión.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php`

### TASK-006: Link the review notifications to the announcement

En `AnnouncementService.php`:

* `scheduleReviewerSubmissionNotification()` recibe el id del anuncio y agrega un botón "Revisar anuncio" que abre su vista en el panel.
* `scheduleAuthorDecisionNotification()` agrega "Ver anuncio".
* Los botones usan `->url(...)` y `->markAsRead()`.
* Las notificaciones siguen **sin contenido** del anuncio: ni título ni cuerpo, solo el enlace. Así no cambia lo que ya decidimos sobre qué datos guarda la tabla `notifications`.

La URL sale de la ruta con nombre del panel (`filament.admin.resources.announcements.view`), no de importar el resource del módulo Admin, para que el módulo Announcement no dependa de Admin.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

**Acceptance Criteria:**

1. Al enviar a revisión, cada revisor recibe una notificación con un botón cuya URL es la vista de ese anuncio en el panel.
2. Al aprobar o rechazar, el autor recibe el botón "Ver anuncio"; el texto del rechazo sigue llevando el comentario.
3. Los datos guardados de la notificación no incluyen el título ni el cuerpo del anuncio.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

### TASK-007: Notify the author when someone else unpublishes their announcement (extra)

**Extra del modo EXPANSION.** En `AnnouncementService::unpublish()`: si quien lo desactiva no es el autor, se agenda tras el commit una notificación al autor en su idioma (`notifications.unpublished`), con el botón "Ver anuncio" de TASK-006 y sin contenido del anuncio.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

**Acceptance Criteria:**

1. Si otro administrador desactiva el anuncio, el autor recibe una notificación con el enlace.
2. Si el autor lo desactiva él mismo, o el anuncio no tiene autor, no se envía nada.
3. Si el anuncio ya no estaba vigente, no se envía nada (la `LogicException` sigue igual).

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

### TASK-008: Extract the duplicate and unpublish actions

`duplicateAction()` y `unpublishAction()` salen de `AnnouncementsTable.php` a `Actions/DuplicateAnnouncementAction.php` y `Actions/UnpublishAnnouncementAction.php`, siguiendo `PreviewAnnouncementAction`. Así la vista puede reutilizarlas.

* La tabla las importa y usa `::make()`.
* `administrator()` se mueve con ellas.
* Esta tarea es dueña del registro de los dos archivos nuevos en la tabla.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Actions/DuplicateAnnouncementAction.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Actions/UnpublishAnnouncementAction.php`

**Archivos nuevos:** `app/Modules/Admin/Filament/Resources/Announcements/Actions/DuplicateAnnouncementAction.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/UnpublishAnnouncementAction.php`

**Acceptance Criteria:**

1. Duplicar y desactivar desde la tabla funcionan igual que antes; las pruebas existentes pasan sin cambios.
2. Desactivar un anuncio que ya no está vigente sigue mostrando la notificación de fallo.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

### TASK-009: Add the performance widget for one announcement

Nuevo `Widgets/AnnouncementPerformanceOverview.php` (`StatsOverviewWidget` con `public ?Model $record`, como `PostActivityOverview`). Tres estadísticas:

* **Estado de visibilidad:**
  * "Visible · termina en 3 días" o "Visible · sin fecha de fin";
  * "Empieza en 2 días";
  * "Terminó hace 1 semana";
  * si no está aprobado: "No se muestra: :status".
* **Cierres:** total y gráfica diaria desde que empezó, con un máximo de los últimos 30 días; reutiliza `BuildsDailyActivityCharts` sobre `announcement_dismissals` filtrado por el anuncio.
* **Alcance:** usuarios distintos que lo cerraron sobre la audiencia con sesión. Para `all` y `authenticated` son todos los usuarios; para `without_two_factor`, los que no tienen `two_factor_confirmed_at`.
  * En la barra para invitados muestra que los invitados cierran en su navegador y no se cuenta.
  * Con audiencia 0 muestra "—" en vez de dividir entre cero.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`

**Archivos nuevos:** `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`

**Acceptance Criteria:**

1. Un anuncio aprobado y vigente con 3 cierres de 2 usuarios, sobre 10 usuarios, muestra "Visible", 3 cierres y 20 %.
2. Un borrador muestra "No se muestra"; una barra para invitados no calcula alcance; con audiencia vacía no hay división entre cero.
3. La gráfica solo cuenta los cierres de este anuncio y pone 0 en los días sin cierres.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`

### TASK-010: Add the widget and the table actions to the announcement view

En `ViewAnnouncement.php`:

* `getHeaderWidgets()` registra `AnnouncementPerformanceOverview` (esta tarea es dueña de su registro).
* `getHeaderActions()` agrega un `ActionGroup` con Vista previa, Duplicar y Desactivar ahora, junto a las acciones de revisión y Editar.
* Tras desactivar, el registro se refresca para que el estado y el widget se actualicen.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-008, TASK-009  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Pages/ViewAnnouncement.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`

**Acceptance Criteria:**

1. La vista muestra el widget y las acciones Vista previa, Duplicar y Desactivar ahora.
2. "Desactivar ahora" solo aparece si el anuncio está vigente, y un administrador sin permiso de editar no la ve.
3. Duplicar desde la vista redirige a editar la copia.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`

### TASK-011: Add the bulk unpublish action

En `AnnouncementsTable.php`, una `BulkAction` "Desactivar ahora" dentro de `toolbarActions`:

* Recorre los seleccionados y llama a `AnnouncementService::unpublish()` solo en los vigentes que el administrador puede editar (`update`).
* Los demás se saltan.
* Al final notifica cuántos se desactivaron y cuántos se saltaron.
* Pide confirmación y deselecciona al terminar.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-001, TASK-008  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

**Acceptance Criteria:**

1. Con dos anuncios vigentes y uno terminado seleccionados, se desactivan los dos vigentes y el resultado dice "2 desactivados, 1 omitido".
2. Un administrador sin permiso de editar anuncios no ve la acción masiva.
3. Cada desactivación queda en el registro de actividad, igual que la acción individual.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

### TASK-012: Add the visible-between and created-by-me filters

En `AnnouncementsTable.php`:

* **`Filter` "Visibles entre":** dos `DatePicker` (desde y hasta). Deja los anuncios cuyo período se cruza con el rango; un fin vacío cuenta como sin fin, y un lado vacío no limita. Muestra indicadores de filtro activos.
* **"Creados por mí":** un `Filter` de casilla con `created_by = ` el administrador actual.

Ambos se combinan con las pestañas y los demás filtros.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-001, TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

**Acceptance Criteria:**

1. "Visibles entre 1 y 7 de diciembre" deja un anuncio del 5 al 10 y uno sin fin que empezó en noviembre, y quita uno que terminó el 30 de noviembre.
2. Con solo "desde" o solo "hasta", el filtro limita por ese lado.
3. "Creados por mí" quita los anuncios de otros administradores y los que no tienen autor.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

### TASK-013: Document the improvements and run the gates

Borra la clave sin uso `form.overlapping_dialogs` de los dos idiomas.

Actualiza `docs/architecture/modules/announcement.md`:

* el scope `overlappingInSlot()` y `overlappingAnnouncements()`, que reemplazan a `dialogsOverlapping()`;
* el aviso de choques en el formulario, la vista y la aprobación;
* los enlaces de las notificaciones y el aviso por desactivación;
* el widget de rendimiento;
* las acciones de la vista;
* la acción masiva y los filtros.

Corre todos los gates del backend. `composer doctor` va al final.

**Type:** docs  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P3  
**Depends on:** TASK-003, TASK-004, TASK-005, TASK-007, TASK-010, TASK-012  
**Review:** claude

**writeScope:**

- `docs/architecture/modules/announcement.md`
- `lang/en/admin/announcements.php`
- `lang/es/admin/announcements.php`

**Acceptance Criteria:**

1. La doc ya no menciona `dialogsOverlapping()` y describe las seis mejoras y el extra.
2. `form.overlapping_dialogs` ya no existe en ningún idioma y ningún archivo la usa (`grep` vacío).
3. Pint, Rector (con la caché limpia), PHPStan, la paridad de textos y la suite completa pasan; si uno falla, la tarea no se cierra.

**validateCommand:** `vendor/bin/pint --dirty --format agent && composer rector-clear-cache && composer rector-dry && composer phpstan && php -d memory_limit=2G vendor/bin/pest --compact`

## Failure Modes

- **Clave borrada antes de tiempo:** `dialogsOverlapping()` se borra en TASK-003, la tarea que deja de usarlo; la clave `form.overlapping_dialogs` se borra al final, en TASK-013.
- **Refactor que cambia el comportamiento:** TASK-008 no toca las pruebas de la tabla; si fallan, la extracción cambió algo.
- **Acoplamiento entre módulos:** si `AnnouncementService` importara `AnnouncementResource`, el módulo Announcement dependería de Admin. Por eso se usa la ruta con nombre.
- **Consultas por fila:** el aviso de choques **no** va en la tabla, solo en el formulario, la vista y el modal, para no hacer una consulta por fila.
- **División entre cero** en el alcance con audiencia vacía: está cubierta por un criterio de TASK-009.

## Ship Cut

* **Mínimo entregable:** TASK-001, TASK-002, TASK-003 y TASK-013 (aviso de choques en el formulario, lo más valioso).
* **Recortables como bloque:** el widget y las acciones de la vista (TASK-008 a TASK-010), las notificaciones (TASK-006 y TASK-007), y la acción masiva y los filtros (TASK-011 y TASK-012).
* **No recortables:** la doc y los gates (TASK-013).

## Test Coverage Map

| Cobertura | Tareas |
| --- | --- |
| Paridad de textos | TASK-001 |
| Choques por forma (consulta) | TASK-002 |
| Aviso en formulario, vista y aprobación | TASK-003, TASK-004, TASK-005 |
| Notificaciones con enlace y por desactivación | TASK-006, TASK-007 |
| Acciones extraídas sin regresión | TASK-008 |
| Widget de rendimiento | TASK-009 |
| Vista con widget y acciones | TASK-010 |
| Acción masiva | TASK-011 |
| Filtros | TASK-012 |
| Suite completa | TASK-013 |

## Execution Summary

- **Tareas:** 13
- **Capa 1:** TASK-001, TASK-002, TASK-008
- **Capa 2:** TASK-003, TASK-004, TASK-005, TASK-006, TASK-009, TASK-011
- **Capa 3:** TASK-007, TASK-010, TASK-012
- **Capa 4:** TASK-013
- **Ruta crítica:** TASK-001 → TASK-006 → TASK-007 → TASK-013

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | TASK-001, TASK-002 |
| TASK-004 | TASK-001, TASK-002 |
| TASK-005 | TASK-001, TASK-002 |
| TASK-006 | TASK-001 |
| TASK-007 | TASK-006 |
| TASK-008 | — |
| TASK-009 | TASK-001 |
| TASK-010 | TASK-008, TASK-009 |
| TASK-011 | TASK-001, TASK-008 |
| TASK-012 | TASK-001, TASK-011 |
| TASK-013 | TASK-003, TASK-004, TASK-005, TASK-007, TASK-010, TASK-012 |
