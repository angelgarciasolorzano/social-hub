# Plan: SOC-91: Limpiar el módulo de anuncios (duplicación en Filament, concerns del recurso y carpetas del frontend)

Issue: [SOC-91](https://linear.app/social-hub-ang/issue/SOC-91/refactor-clean-up-the-announcements-module-admin-duplication-module) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Bloquea: SOC-92

## Overview

SOC-89 dejó lógica repetida en el recurso de anuncios de Filament: opciones de enums, lectura de fechas, permisos de revisión, cómo se obtiene al administrador, el aviso de choques, idiomas, los badges de presentación y el try/catch de las acciones de revisión. Además, tres traits que solo usa este recurso viven en los concerns globales. El plan da a cada lógica un único dueño en `Resources/Announcements/Concerns/` (seis traits), en el enum y en el modelo de Announcement (`submissionValues()`, `inReview()`), o en un concern global cuando lo comparten varios recursos (`ReadsDateState`). También quita las funciones repetidas de las pruebas con dos clases de apoyo y reordena el frontend en carpetas, `enums/`, `utils/` y un barrel `index.ts`, sin cambiar nada visible.

Se trabaja en el workspace de GitButler existente. Se ejecuta una tarea atómica a la vez; al terminar, se resumen los cambios y las validaciones y se pausa para revisión, como pide .ai/rules/linear.md. La revisión por defecto la hace Claude.

## Scope Challenge

- **Modo:** EXPANSION (confirmado por el usuario).
- **Alcance:** El foco es la duplicación del recurso de anuncios en Filament. Se incluyen las repeticiones extra que encontré (acciones de revisión, la lista de envíos y el estado 'en revisión', idiomas y textos en inglés escritos a mano), cualquier otra repetición que aparezca en el recurso y las funciones repetidas de las pruebas de anuncios. Por la expansión también se unifica `filterDate()` con Roles y Users en un concern global. En el frontend solo se reordena.
- **Administrador:** Un trait con dos métodos: `administrator()` lanza LogicException con el texto traducido y `reviewAdministrator()` responde 403. No cambia nada visible.
- **Aprobación:** Falta que el usuario apruebe el plan antes de implementar.

## Prerequisites

- La rama de trabajo contiene SOC-89 tal como está en main (commit 0815514a): el recurso de anuncios con la aprobación, el widget de rendimiento, los filtros y las acciones extraídas.
- Las claves `admin/announcements.actions.administrator_only` y `admin/announcements.review_actions.{submitted,approved,rejected,resubmitted}` existen en en y es (verificado).
- `composer ide-helper` funciona en local, para el scope nuevo (TASK-002).
- Chromium de Playwright está instalado para `composer test:browser` (TASK-036).

## Non-Goals

- Cambios de comportamiento o de diseño visibles para el usuario o el administrador.
- Unificar la columna de foto de perfil del creador y del revisor con la de Users: `.ai/rules/backend.md` pide declarar los componentes de Filament en su método nativo y no envolver cada componente en un método.
- Los concerns que solo usa Roles (`EditsRolePermissions`, `DescribesPanelMfa`, `NotifiesAdminAuthorizationFailure`): son otra tarea, como dice SOC-91.
- Repeticiones de pruebas fuera de anuncios, como el conteo inline de `ActivityLog` en las pruebas de Roles.
- Quitar repetición en el frontend (por ejemplo, el `Translate` de `shared/hooks/useTranslation.ts`, que no se exporta): en el frontend solo se reordena.
- El conteo de clics del botón del anuncio (SOC-92), que depende de esta tarea.

## Contracts

- **Superficie pública de AnnouncementsTable** — `AnnouncementsTable::typeColor()`, `statusForRecord()`, `statusLabel()`, `statusColor()` y `displayIcon()` siguen resolviendo, porque la tabla usa `DescribesAnnouncementPresentation`. `AnnouncementStatusTableTest` los llama así y no cambia.
- **Administrador sin sesión** — `ResolvesAnnouncementAdministrator::administrator()` lanza LogicException con el texto traducido `administrator_only`, y `reviewAdministrator()` aborta con 403. Las acciones de revisión siguen respondiendo 403.
- **Envíos a revisión** — `AnnouncementReviewAction::submissionValues()` es el único dueño de la lista `[submitted, resubmitted]`. `EditAnnouncement::latestSubmissionReviewId()` conserva su orden por id y su `lockForUpdate()`; `ConstrainsAnnouncementSubmissionReview` conserva `latest()->orderByDesc('id')->limit(1)`.
- **Escapado del aviso de choques** — Los títulos que van al HTML se escapan con `e()` dentro de `overlapTitle()`. El nombre de la forma lo escapa quien arma el HTML, nunca la vista Blade.
- **Barrel del frontend** — Fuera de `resources/js/modules/announcement/` solo se importa `@/modules/announcement`. Los re-exports temporales (TASK-027, TASK-028 y TASK-030) se borran en TASK-034.
- **Pruebas sin cambio de expectativas** — Las tareas de pruebas solo cambian de dónde salen los helpers. Mantienen el mismo número de casos y las mismas aserciones.

## Existing Code Leverage

- `app/Modules/Admin/Tests/Support/WidgetStats.php` ya lee las tarjetas de un widget; se le agrega `byLabel()` en lugar de reimplementarlo.
- `app/Modules/Admin/Tests/Support/FilamentTableRecords::recordKey()` ya se usa para montar acciones de fila.
- `Filament/Concerns/DescribesAccountStatus.php` es el patrón para un trait con labels y colores de badges.
- `resources/js/modules/post/index.ts` y `notification/index.ts` son el patrón del barrel; `comment/enums/commentType.ts`, el de un enum por archivo; `friendship/components/ui/`, el de las piezas compartidas.
- `AdminHardcodedTextTest` escanea `Resources/Announcements` completo, así que los traits movidos quedan cubiertos solos.

## Tasks

### Dominio de anuncios

### TASK-001: Un solo dueño para las acciones de envío a revisión

Agregar `AnnouncementReviewAction::submissionValues(): list<string>` con los valores de Submitted y Resubmitted, con su docblock (los cases siguen sin docblock). Es el dueño único de la lista `[Submitted, Resubmitted]` que hoy se repite en cinco lugares. Agregar a `AnnouncementEnumsTest` un caso que fija los dos valores y su orden.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `app/Modules/Announcement/Enums/AnnouncementReviewAction.php`, `app/Modules/Announcement/Tests/Enums/AnnouncementEnumsTest.php`

**Acceptance Criteria:**

1. `AnnouncementReviewAction::submissionValues()` devuelve exactamente `['submitted', 'resubmitted']`, y la prueba nueva lo comprueba.
2. Caso límite: la lista no incluye `approved` ni `rejected`. La prueba falla si alguien agrega otra acción a la lista.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Announcement/Enums/AnnouncementReviewAction.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Enums/AnnouncementReviewAction.php && php artisan test --compact app/Modules/Announcement/Tests/Enums/AnnouncementEnumsTest.php
```

### TASK-002: Scope `inReview()` en el modelo Announcement

Agregar el scope `#[Scope] inReview()` junto a `approved()`. Filtra `status = in_review` y sustituye las cuatro copias de `where('status', AnnouncementStatus::InReview->value)` del panel. Agregar un caso a `AnnouncementModelTest`. Después, `composer ide-helper` y Pint, para que `_ide_helper_models.php` conozca el scope.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `app/Modules/Announcement/Models/Announcement.php`, `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`, `_ide_helper_models.php`

**Acceptance Criteria:**

1. `Announcement::query()->inReview()` devuelve solo los anuncios en revisión, y la prueba lo comprueba con un anuncio de cada estado.
2. Caso límite: un anuncio aprobado o rechazado no aparece, y `approved()` sigue igual.
3. `_ide_helper_models.php` se regenera con `composer ide-helper` y no se edita a mano.

**validateCommand:**

```bash
composer ide-helper && vendor/bin/pint --format agent app/Modules/Announcement/Models/Announcement.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Models/Announcement.php && php artisan test --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php
```

### TASK-003: La política y el servicio usan `submissionValues()`

Cambiar el `whereIn('action', [Submitted, Resubmitted])` de `AnnouncementPolicy` y de `AnnouncementService` por `AnnouncementReviewAction::submissionValues()`. Nada más cambia.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001

**writeScope:** `app/Modules/Announcement/Policies/AnnouncementPolicy.php`, `app/Modules/Announcement/Services/AnnouncementService.php`

**Acceptance Criteria:**

1. Ninguno de los dos archivos escribe a mano la lista `[Submitted, Resubmitted]`.
2. Las pruebas de la política y del servicio pasan sin cambios, incluidos los casos de reenvío tras un rechazo.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Announcement/Policies/AnnouncementPolicy.php app/Modules/Announcement/Services/AnnouncementService.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Policies/AnnouncementPolicy.php app/Modules/Announcement/Services/AnnouncementService.php && php artisan test --compact app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php
```

### Concern global (expansión)

### TASK-004: Concern global `ReadsDateState` para leer fechas del formulario

Crear `Filament/Concerns/ReadsDateState.php` con `dateFrom(mixed $state): ?CarbonImmutable`: convierte un `DateTimeInterface` o un texto no vacío, y devuelve null en lo demás. Es el mismo cuerpo que hoy repiten cinco archivos de tres recursos (`AnnouncementForm::dateFrom`, `AnnouncementsTable::filterDate`, `RolesTable`, `RoleUsersTable` y `FriendshipsRelationManager`). Va en los concerns globales porque lo usan varios recursos. Su prueba vive en `Tests/Filament/Concerns/`, como la de los demás concerns globales.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `app/Modules/Admin/Filament/Concerns/ReadsDateState.php`, `app/Modules/Admin/Tests/Filament/Concerns/ReadsDateStateTest.php`

**Acceptance Criteria:**

1. Un `DateTime`, un `CarbonImmutable` y un texto de fecha válido dan el mismo `CarbonImmutable`.
2. Caso de fallo: null, un texto vacío, un número o un array dan null y no lanzan excepción.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Concerns/ReadsDateState.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Concerns/ReadsDateState.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/ReadsDateStateTest.php
```

### TASK-005: Roles y Users usan `ReadsDateState`

Quitar el `filterDate()` privado de `RolesTable`, `RoleUsersTable` y `FriendshipsRelationManager`, usar el trait y llamar a `dateFrom()`. En el relation manager el método era de instancia; el trait lo da estático, así que `self::dateFrom()` funciona igual.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004

**writeScope:** `app/Modules/Admin/Filament/Resources/Roles/Tables/RolesTable.php`, `app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php`, `app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php`

**Acceptance Criteria:**

1. `grep -rn 'function filterDate' app/Modules/Admin/Filament/Resources/Roles app/Modules/Admin/Filament/Resources/Users` no encuentra nada.
2. Los filtros de fecha de roles, usuarios de un rol y amistades filtran igual que antes: sus pruebas pasan sin cambios, incluidos los filtros vacíos.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Roles/Tables/RolesTable.php app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Roles/Tables/RolesTable.php app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Roles app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/FriendshipsRelationManagerTest.php
```

### Concerns del recurso: mover y unificar al administrador

### TASK-006: Crear los tres concerns de anuncios dentro del recurso

Crear en `Resources/Announcements/Concerns/` (namespace `...\Resources\Announcements\Concerns`) los tres traits que hoy están en `Filament/Concerns/`:
- `ConstrainsAnnouncementSubmissionReview`: igual que hoy, pero usa `submissionValues()`.
- `ResolvesAnnouncementAdministrator`: un solo dueño con dos comportamientos. `administrator()` lanza `LogicException` con el texto traducido `administrator_only`; `reviewAdministrator()` responde 403 (antes vivía en `SupportsAnnouncementReviewActions`). Suma `canReviewAnnouncements(): bool`, que hoy se repite en `ListAnnouncements` y en `AnnouncementsOverview`.
- `SupportsAnnouncementReviewActions`: usa los otros dos traits. Suma `runReviewTransition(Action $action, Announcement $record, Closure $transition)`, que es el try/catch con refresh, failure y success que repiten Aprobar, Rechazar y Enviar. Suma también el campo oculto `expected_submission_review_id` y el campo de comentario de 1000 caracteres, porque Aprobar y Rechazar los declaran igual.

Los traits viejos siguen en su sitio hasta TASK-011; nadie usa todavía los nuevos.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Concerns/ConstrainsAnnouncementSubmissionReview.php`, `app/Modules/Admin/Filament/Resources/Announcements/Concerns/ResolvesAnnouncementAdministrator.php`, `app/Modules/Admin/Filament/Resources/Announcements/Concerns/SupportsAnnouncementReviewActions.php`

**Acceptance Criteria:**

1. El namespace de cada archivo coincide con su ruta, y `SupportsAnnouncementReviewActions` ya no define `reviewAdministrator()`, porque lo recibe de `ResolvesAnnouncementAdministrator`.
2. Sin sesión, `administrator()` lanza `LogicException` con el texto de `admin/announcements.actions.administrator_only` y `reviewAdministrator()` aborta con 403. Se conservan los dos comportamientos de hoy.
3. Los textos visibles de los campos compartidos salen de las mismas claves de hoy, y no se agregan claves nuevas.

**validateCommand:**

```bash
php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/ConstrainsAnnouncementSubmissionReview.php && php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/ResolvesAnnouncementAdministrator.php && php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/SupportsAnnouncementReviewActions.php && vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Concerns
```

> PHPStan no analiza un trait que nadie usa, así que el análisis completo de estos traits llega en TASK-007 y TASK-008, cuando ya tienen consumidores.

### TASK-007: Aprobar, Rechazar y Enviar usan el trait del recurso

Cambiar el import de `SupportsAnnouncementReviewActions` al namespace nuevo en las tres acciones de revisión. Sustituir su try/catch por `runReviewTransition()`, y los campos repetidos de Aprobar y Rechazar por los del trait. El aviso de choques de Aprobar se queda como está; lo mueve TASK-015.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Actions/ApproveAnnouncementAction.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/RejectAnnouncementAction.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/SubmitAnnouncementForReviewAction.php`

**Acceptance Criteria:**

1. Ninguna de las tres acciones contiene un `try { ... } catch (LogicException)` propio ni declara a mano el campo `expected_submission_review_id`.
2. Caso de fallo: si la revisión cambió mientras el modal estaba abierto, la acción sigue mostrando la notificación de fallo y no escribe. Las pruebas de acciones de revisión pasan sin cambios.
3. Rechazar sigue exigiendo el comentario y Aprobar lo sigue dejando opcional.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Actions app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Actions app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php
```

### TASK-008: Duplicar, Desactivar y la tabla usan los traits del recurso

Cambiar los imports de `ResolvesAnnouncementAdministrator` y `ConstrainsAnnouncementSubmissionReview` al namespace nuevo en `DuplicateAnnouncementAction`, `UnpublishAnnouncementAction` y `AnnouncementsTable`.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Actions/DuplicateAnnouncementAction.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/UnpublishAnnouncementAction.php`, `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos importa `App\Modules\Admin\Filament\Concerns\*Announcement*`.
2. Duplicar, Desactivar y la acción masiva funcionan igual, incluido el caso en que el anuncio ya no está corriendo. Las pruebas de acciones de la tabla pasan sin cambios.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Actions app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Actions app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php
```

### TASK-009: Las páginas de crear, editar y listar dejan de repetir lógica

- `CreateAnnouncement` y `EditAnnouncement` obtienen al administrador con `ResolvesAnnouncementAdministrator::administrator()`. Esto reemplaza los dos `throw_unless` con mensaje en inglés.
- `EditAnnouncement` concentra en un solo método las cuatro comprobaciones de 'Only announcements can be edited here.'. Su `latestSubmissionReviewId()` usa `submissionValues()` y conserva su orden por id y su `lockForUpdate()`.
- `ListAnnouncements` usa `canReviewAnnouncements()` del trait y el scope `inReview()` en la pestaña y su badge. La consulta de diálogos activos queda en `onlyRunningDialogs()`, que también usa el badge.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-002, TASK-006

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Pages/CreateAnnouncement.php`, `app/Modules/Admin/Filament/Resources/Announcements/Pages/EditAnnouncement.php`, `app/Modules/Admin/Filament/Resources/Announcements/Pages/ListAnnouncements.php`

**Acceptance Criteria:**

1. Ninguna página define su propio `administrator()` ni `canReviewAnnouncements()`, y `EditAnnouncement` tiene un solo `throw_unless` para el tipo de registro.
2. Las pestañas y sus badges cuentan lo mismo que antes: la de revisión solo aparece para quien puede revisar, y la de diálogos activos cuenta solo los aprobados que están corriendo. Las pruebas de crear, editar y listar pasan sin cambios.
3. Caso límite: cambiar la imagen de un anuncio en revisión lo sigue reenviando una sola vez. Se conserva el bloqueo de la fila al guardar.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Pages app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Pages app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php
```

### TASK-010: El widget general y el historial de revisiones dejan de repetir lógica

- `AnnouncementsOverview` usa `canReviewAnnouncements()` del trait, el scope `inReview()` (dos veces) y `submissionValues()`.
- `AnnouncementReviewsRelationManager` reemplaza el `match` de cuatro ramas por `'admin/announcements.review_actions.'.$state->value`, porque las claves coinciden con los valores del enum.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-002, TASK-006

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php`, `app/Modules/Admin/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManager.php`

**Acceptance Criteria:**

1. El widget muestra la tarjeta de pendientes solo a quien puede revisar, y con las mismas cifras: sus pruebas pasan sin cambios.
2. El historial muestra el mismo texto para las cuatro acciones en inglés y en español, y las pruebas de traducción y del relation manager pasan.
3. Caso de fallo: una clave de acción que falte en un idioma sigue fallando en `AnnouncementWorkflowTranslationsTest`.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php app/Modules/Admin/Filament/Resources/Announcements/RelationManagers app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php app/Modules/Admin/Filament/Resources/Announcements/RelationManagers app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementsOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers app/Modules/Admin/Tests/Translations/AnnouncementWorkflowTranslationsTest.php
```

### TASK-011: Borrar los tres concerns viejos de `Filament/Concerns/`

Cuando nadie los usa ya, borrar los tres archivos viejos. Ese es el último paso del movimiento: primero se creó el archivo nuevo, después se cambiaron sus consumidores y al final se borra el viejo.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-007, TASK-008

**writeScope:** `app/Modules/Admin/Filament/Concerns/ConstrainsAnnouncementSubmissionReview.php`, `app/Modules/Admin/Filament/Concerns/ResolvesAnnouncementAdministrator.php`, `app/Modules/Admin/Filament/Concerns/SupportsAnnouncementReviewActions.php`

**Borra:** `app/Modules/Admin/Filament/Concerns/ConstrainsAnnouncementSubmissionReview.php`, `app/Modules/Admin/Filament/Concerns/ResolvesAnnouncementAdministrator.php`, `app/Modules/Admin/Filament/Concerns/SupportsAnnouncementReviewActions.php`

**Acceptance Criteria:**

1. `grep -rn 'Filament\\Concerns\\\(Constrains\|Resolves\|Supports\)Announcement' app tests` no encuentra nada, y en `Filament/Concerns/` no queda ningún trait que use solo anuncios.
2. PHPStan sobre todo `app/Modules/Admin/Filament` pasa sin errores de clase o trait inexistente.

**validateCommand:**

```bash
! grep -rn 'Admin\\Filament\\Concerns\\\(Constrains\|Resolves\|Supports\)Announcement' app tests && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements
```

### Concerns del recurso: presentación, opciones, idiomas y choques

### TASK-012: Trait `DescribesAnnouncementPresentation` para los badges

Mover de `AnnouncementsTable` a `Concerns/DescribesAnnouncementPresentation.php` los helpers públicos `typeColor()`, `statusForRecord()`, `statusLabel()`, `statusColor()` y `displayIcon()`. La tabla usa el trait, así que `AnnouncementsTable::statusColor()` y los demás siguen resolviendo para quien los llama hoy. Sigue el patrón de `DescribesAccountStatus`.

**Type:** refactor · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-008

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementPresentation.php`, `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`

**Acceptance Criteria:**

1. `AnnouncementsTable` ya no define ninguno de los cinco métodos, y los recibe del trait.
2. Caso límite: un estado desconocido en la base de datos sigue dando etiqueta null y color `gray`. `AnnouncementStatusTableTest` pasa sin cambios.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementStatusTableTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php
```

### TASK-013: Trait `DescribesAnnouncementOptions` para las opciones de los enums

Crear `Concerns/DescribesAnnouncementOptions.php` con `typeOptions()`, `categoryOptions()`, `displayOptions()`, `displayDescriptions()`, `audienceOptions()` y `statusOptions()`. Las etiquetas de estado salen de `statusLabel()`, del trait de presentación. Quitar las copias de `AnnouncementForm` y `AnnouncementsTable`. De paso, la tabla cambia `filterDate()` por `ReadsDateState::dateFrom()`.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-012

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementOptions.php`, `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`, `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`

**Acceptance Criteria:**

1. Ni el formulario ni la tabla definen `*Options()` ni `filterDate()`. Cada opción tiene un solo dueño.
2. Los selects del formulario y los filtros de la tabla ofrecen las mismas opciones, en el mismo orden y con las mismas etiquetas, en inglés y en español.
3. Caso límite: el filtro 'Visible entre' con un solo lado o sin fechas filtra igual que antes.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables
```

### TASK-014: Trait `DescribesAnnouncementLocales` para los idiomas

Crear `Concerns/DescribesAnnouncementLocales.php` con:
- `localeValues()`, la lista de códigos que la tabla arma tres veces;
- `localeLabel(string $locale)`, la clave `admin/announcements.options.locale.*`;
- `localeOptions()`;
- `localesWithSourceFirst(PreferredLocale)`, que hoy está en el formulario y copiado a mano en el infolist.

El formulario y la tabla usan el trait. El infolist cambia en TASK-016.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-013

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementLocales.php`, `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`, `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`

**Acceptance Criteria:**

1. La tabla no repite `array_map(... PreferredLocale::cases())`, y el formulario ya no define `localeOptions()` ni `localesWithSourceFirst()`.
2. Las pestañas de idioma del formulario siguen con el idioma original primero, y el orden por título sigue usando el idioma del panel y después los demás, en el orden del enum.
3. Caso límite: la búsqueda por título sigue encontrando un anuncio por su título en cualquier idioma.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php
```

### TASK-015: Trait `DescribesAnnouncementOverlaps` para el aviso de choques

Crear `Concerns/DescribesAnnouncementOverlaps.php` con:
- `overlapDates()`, que sale del formulario;
- `overlapTitle(Announcement)`, el título escapado en `<strong>`;
- `overlapDisplayName(AnnouncementDisplay)`, el nombre de la forma en minúsculas, sin escapar; quien arma HTML lo escapa.

El formulario (`overlappingSlotWarning`, y además `dateFrom` pasa a `ReadsDateState`) y la acción Aprobar (`overlapWarning`) los usan. `AnnouncementForm::overlapDates()` sigue resolviendo por el trait hasta que el infolist cambie en TASK-016.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004, TASK-007, TASK-014

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementOverlaps.php`, `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/ApproveAnnouncementAction.php`

**Acceptance Criteria:**

1. El formulario y Aprobar ya no arman a mano `'<strong>'.e(...).'</strong>'` ni `Str::lower(...->label())`, y el formulario ya no define `dateFrom()`.
2. Caso de seguridad: un título con `<script>` sigue saliendo escapado en el aviso del formulario y en el de Aprobar.
3. Los avisos dicen el mismo texto, en los dos idiomas, para un choque o para varios.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Actions/ApproveAnnouncementAction.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Actions/ApproveAnnouncementAction.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php
```

### TASK-016: El infolist, el widget de rendimiento y la vista previa usan los traits

- `AnnouncementInfolist` usa `DescribesAnnouncementPresentation`, `DescribesAnnouncementLocales` (`localesWithSourceFirst`, `localeLabel`) y `DescribesAnnouncementOverlaps` (`overlapDates`, `overlapDisplayName`), en lugar de llamar a `AnnouncementsTable::` y `AnnouncementForm::`.
- `AnnouncementPerformanceOverview` y `PreviewAnnouncementAction` usan el trait de presentación.

Con esto, ninguna clase del recurso llama a los helpers de otra.

**Type:** refactor · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-012, TASK-014, TASK-015

**writeScope:** `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php`, `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`, `app/Modules/Admin/Filament/Resources/Announcements/Actions/PreviewAnnouncementAction.php`

**Acceptance Criteria:**

1. `grep -rn 'AnnouncementsTable::\|AnnouncementForm::' app/Modules/Admin/Filament` solo encuentra `AnnouncementResource` (el `configure()`).
2. El detalle, la vista previa y el widget de rendimiento muestran los mismos badges, colores, iconos y avisos de choque. Sus pruebas pasan sin cambios.
3. Caso límite: un anuncio sin traducción en un idioma sigue mostrando 'Sin traducción' en esa pestaña.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php app/Modules/Admin/Filament/Resources/Announcements/Actions/PreviewAnnouncementAction.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php app/Modules/Admin/Filament/Resources/Announcements/Actions/PreviewAnnouncementAction.php app/Modules/Admin/Filament/Resources/Announcements/Concerns && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php
```

### Pruebas: funciones repetidas

### TASK-017: Clase de apoyo `AnnouncementTestData` para las pruebas

Crear `app/Modules/Announcement/Tests/Support/AnnouncementTestData.php` (final, métodos estáticos, como `Admin/Tests/Support`). Reúne:
- `factory()` y `reviewFactory()`, las factories tipadas que hoy se copian en 18 archivos con nombres distintos;
- `inReviewSubmittedBy(User $author, User $submitter)`, repetido en `AnnouncementReviewActionsTest` y `AnnouncementPolicyTest`;
- `recordSubmission(...)`;
- `recordDismissal(Announcement, User, CarbonImmutable)`;
- `adminActivities(ActivityLogAdminEvent)`, que hoy tiene cuatro variantes.

Es una clase y no funciones globales: Pest carga todas las pruebas en el mismo proceso, y `announcementFactory()` ya existe como función global en `AnnouncementModelTest`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `app/Modules/Announcement/Tests/Support/AnnouncementTestData.php`

**Acceptance Criteria:**

1. La clase se autocarga por PSR-4 (`App\Modules\Announcement\Tests\Support`), Pest no la toma como archivo de pruebas y PHPStan la analiza sin errores.
2. Cada método devuelve un tipo concreto (`AnnouncementFactory`, `AnnouncementReviewFactory`, `Announcement`, `list<ActivityLog>`) sin `@var` en quien lo llama.

**validateCommand:**

```bash
vendor/bin/pint --format agent app/Modules/Announcement/Tests/Support && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Tests/Support
```

### TASK-018: `WidgetStats::byLabel()` y las pruebas de los widgets de anuncios

`Admin/Tests/Support/WidgetStats` ya lee las tarjetas de un widget, pero las dos pruebas de widgets de anuncios lo reimplementan con reflexión, porque necesitan las tarjetas por etiqueta y pasarle el `record`. Agregar `WidgetStats::byLabel(string $widgetClass, array $parameters = []): array<string, Stat>` sin cambiar `of()`. Las dos pruebas usan `byLabel()` y `AnnouncementTestData`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017

**writeScope:** `app/Modules/Admin/Tests/Support/WidgetStats.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementsOverviewTest.php`

**Acceptance Criteria:**

1. Ninguna de las dos pruebas usa `ReflectionMethod` ni define su propia factory o su propio registro de cierres.
2. Caso de fallo: `byLabel()` lanza `LogicException` si una tarjeta no es un `Stat` o no tiene etiqueta de texto, igual que los helpers que reemplaza.
3. Las pruebas comprueban lo mismo de antes, y las otras pruebas que usan `WidgetStats::of()` siguen pasando.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets app/Modules/Admin/Tests/Filament/Widgets app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets
```

### TASK-019: Clase de apoyo `AnnouncementPanelPages` y las pruebas de acciones

Crear `Admin/Tests/Support/AnnouncementPanelPages.php` con:
- `list(string $activeTab)`;
- `mountRowAction(string $action, Announcement, string $activeTab = 'all')`, que está repetido en dos archivos;
- `detail(Announcement)` y `mountDetailAction(...)`;
- `edit(Announcement)`;
- `hasMountedAction(Testable)`, que está repetido en dos archivos.

`AnnouncementTableActionsTest` y `AnnouncementReviewActionsTest` usan esta clase y `AnnouncementTestData`.

**Type:** test · **Effort:** M · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017

**writeScope:** `app/Modules/Admin/Tests/Support/AnnouncementPanelPages.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php`

**Acceptance Criteria:**

1. Los dos archivos ya no definen `*Factory()`, `mount*Action`, `*IsMounted`/`*HasMountedAction` ni el conteo de eventos.
2. Las dos pruebas tienen el mismo número de casos y las mismas expectativas, incluidos los casos en que la acción no debe montarse.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Actions/AnnouncementReviewActionsTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Admin/Tests/Support
```

### TASK-020: Las pruebas de editar, ver y listar usan las clases de apoyo

`EditAnnouncementTest`, `ViewAnnouncementTest` y `ListAnnouncementsTest` reemplazan sus factories, sus páginas y sus helpers de actividad por `AnnouncementTestData` y `AnnouncementPanelPages`. Se quedan los helpers propios de un solo archivo, como `countAnnouncementsListQueries()` y `attachEditAnnouncementImage()`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-019

**writeScope:** `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos define una factory tipada ni una función que monte la página de lista, de detalle o de edición.
2. El mismo número de casos pasa, con las mismas expectativas, incluido el conteo de consultas de la lista.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php
```

### TASK-021: Las pruebas de estado, flujo y del historial usan las clases de apoyo

`AnnouncementStatusTableTest`, `AnnouncementWorkflowFieldsTest` y `AnnouncementReviewsRelationManagerTest` reemplazan sus factories (de anuncio y de revisión) y sus páginas por `AnnouncementTestData` y `AnnouncementPanelPages`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-019

**writeScope:** `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementStatusTableTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/AnnouncementWorkflowFieldsTest.php`, `app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManagerTest.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos define `*Factory()` ni monta la página de edición o de detalle por su cuenta.
2. `AnnouncementStatusTableTest` sigue llamando a `AnnouncementsTable::statusColor()` y los demás, que siguen resolviendo por el trait. Pasa sin cambiar sus expectativas.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementStatusTableTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/AnnouncementWorkflowFieldsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers
```

### TASK-022: Las pruebas del modelo, la política y el servicio usan `AnnouncementTestData`

- `AnnouncementModelTest` borra sus funciones globales `announcementFactory()` y `announcementReviewFactory()`.
- `AnnouncementPolicyTest` usa `inReviewSubmittedBy()`.
- `AnnouncementServiceTest` usa la factory y `adminActivities()`.

Los helpers propios del servicio, como `submitAnnouncementForService()`, se quedan.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-002, TASK-017

**writeScope:** `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`, `app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`, `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos define una factory tipada ni un anuncio en revisión armado a mano.
2. El mismo número de casos pasa, incluido el caso nuevo del scope `inReview()` de TASK-002.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php
```

### TASK-023: Las pruebas de props, recurso y choques usan `AnnouncementTestData`

`SharedAnnouncementsTest`, `AnnouncementBannerResourceTest` y `AnnouncementSlotOverlapTest` cambian su factory tipada por `AnnouncementTestData::factory()`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017

**writeScope:** `app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`, `app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`, `app/Modules/Announcement/Tests/Queries/AnnouncementSlotOverlapTest.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos define una función `*Factory(): AnnouncementFactory`.
2. Las tres pruebas pasan sin cambiar sus expectativas, incluido el conteo de consultas de la home.

**validateCommand:**

```bash
php artisan test --compact app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php app/Modules/Announcement/Tests/Queries/AnnouncementSlotOverlapTest.php
```

### TASK-024: Las pruebas de visibilidad, cierre y navegador usan `AnnouncementTestData`

`AnnouncementVisibilityTest`, `AnnouncementDismissTest` y `AnnouncementBrowserTest` cambian su factory tipada por `AnnouncementTestData::factory()`.

**Type:** test · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017

**writeScope:** `app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php`, `app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php`, `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php`

**Acceptance Criteria:**

1. Ninguno de los tres archivos define una función `*Factory(): AnnouncementFactory`.
2. Las pruebas de visibilidad y de cierre pasan sin cambios. La de navegador sigue cargando y pasa en `composer test:browser` (TASK-036).

**validateCommand:**

```bash
php artisan test --compact app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php && vendor/bin/phpstan analyse --memory-limit=2G app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php
```

### Frontend: solo reordenar

### TASK-025: Barrel `index.ts` del módulo de anuncios y el shell de la app

Crear `resources/js/modules/announcement/index.ts`, que exporta lo que usan otros módulos: `SystemAnnouncements`, `AnnouncementBanner`, `AnnouncementFeedCard`, `useAnnouncementDismiss`, `isAuthenticatedPage` y los tipos. Al principio apunta a las rutas actuales. `app/app.tsx` y `shared/types/index.d.ts` importan desde `@/modules/announcement`.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `resources/js/modules/announcement/index.ts`, `resources/js/app/app.tsx`, `resources/js/shared/types/index.d.ts`

**Acceptance Criteria:**

1. `app.tsx` e `index.d.ts` ya no importan rutas internas de `modules/announcement/`.
2. `npm run types` pasa. Un import de un nombre que el barrel no exporta falla en tsc, y así se comprueba que el barrel es el contrato.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/index.ts resources/js/app/app.tsx resources/js/shared/types/index.d.ts && npx eslint resources/js/modules/announcement/index.ts resources/js/app/app.tsx resources/js/shared/types/index.d.ts && npm run types
```

### TASK-026: Home y Landing importan anuncios desde el barrel

`modules/home/Home.tsx` y `modules/static/Landing.tsx` importan `AnnouncementFeedCard`, `useAnnouncementDismiss` y `AnnouncementBanner` desde `@/modules/announcement`.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-025

**writeScope:** `resources/js/modules/home/Home.tsx`, `resources/js/modules/static/Landing.tsx`

**Acceptance Criteria:**

1. `grep -rln 'modules/announcement/' resources/js | grep -v 'resources/js/modules/announcement/'` no encuentra nada.
2. tsc, ESLint y Prettier pasan, y las dos páginas renderizan lo mismo.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/home/Home.tsx resources/js/modules/static/Landing.tsx && npx eslint resources/js/modules/home/Home.tsx resources/js/modules/static/Landing.tsx && npm run types
```

### TASK-027: Enums `announcementType` y `announcementCategory` en `enums/`

Crear `enums/announcementType.ts` y `enums/announcementCategory.ts`, con el patrón const-as-keys y un archivo por enum, como `comment/enums/commentType.ts`. `types/announcement.ts` borra esas dos constantes y las vuelve a exportar desde `enums/`. Ese re-export es temporal y lo quita TASK-034.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:** `resources/js/modules/announcement/enums/announcementType.ts`, `resources/js/modules/announcement/enums/announcementCategory.ts`, `resources/js/modules/announcement/types/announcement.ts`

**Acceptance Criteria:**

1. Los valores y los nombres de las constantes y de los tipos `*Values` son los mismos de antes.
2. `types/announcement.ts` ya no declara las constantes; solo las re-exporta, y está marcado para borrar en TASK-034. tsc pasa sin tocar a quien las usa.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/enums resources/js/modules/announcement/types/announcement.ts && npx eslint resources/js/modules/announcement/enums resources/js/modules/announcement/types/announcement.ts && npm run types
```

### TASK-028: Enum `announcementDisplay` y el tipo `Translate` en `types/`

Crear `enums/announcementDisplay.ts` y quitar `AnnouncementDisplay` de `types/announcement.ts`. `useAnnouncementDismiss` lo importa desde `enums/`, así que no hace falta re-exportarlo. El tipo `Translate`, que hoy declara el hook, pasa a `types/announcement.ts`. El hook lo vuelve a exportar de forma temporal hasta TASK-034, porque Dialog, CornerCard, FeedCard y Stack lo importan del hook.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-027

**writeScope:** `resources/js/modules/announcement/enums/announcementDisplay.ts`, `resources/js/modules/announcement/types/announcement.ts`, `resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts`

**Acceptance Criteria:**

1. `types/announcement.ts` declara `Announcement` y `Translate` y ninguna constante de enum.
2. tsc pasa, y el hook agrupa los anuncios por forma de mostrarse con los mismos valores.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/enums resources/js/modules/announcement/types/announcement.ts resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts && npx eslint resources/js/modules/announcement/enums resources/js/modules/announcement/types/announcement.ts resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts && npm run types
```

### TASK-029: Lectores de props de página en `utils/announcementPageProps.ts`

Mover `sharedAnnouncementsOf()` e `isAuthenticatedPage()` del hook a `utils/announcementPageProps.ts`: son funciones puras que leen props, no parte del hook. El hook las importa de ahí. `index.ts` exporta `isAuthenticatedPage` desde `utils/`, así que `app.tsx` no cambia.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-025, TASK-028

**writeScope:** `resources/js/modules/announcement/utils/announcementPageProps.ts`, `resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts`, `resources/js/modules/announcement/index.ts`

**Acceptance Criteria:**

1. El hook ya no exporta `sharedAnnouncementsOf` ni `isAuthenticatedPage`.
2. Caso límite: con `auth` nulo, sin `user` o con `user: null`, `isAuthenticatedPage` sigue dando false. Con `announcements` que no es un array, `sharedAnnouncementsOf` sigue dando `[]`.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/utils resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts resources/js/modules/announcement/index.ts && npx eslint resources/js/modules/announcement/utils resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts resources/js/modules/announcement/index.ts && npm run types
```

### TASK-030: Mover `AnnouncementContent` a `components/ui/`

Mover con `git mv` `components/AnnouncementContent.tsx` a `components/ui/AnnouncementContent.tsx` (`ui/` es la carpeta de piezas compartidas, como en friendship). Su import de `AnnouncementType` pasa a `enums/`. En la ruta vieja queda un re-export temporal, que borra TASK-034, para que quien lo usa siga compilando.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-027

**writeScope:** `resources/js/modules/announcement/components/AnnouncementContent.tsx`, `resources/js/modules/announcement/components/AnnouncementContent.tsx → resources/js/modules/announcement/components/ui/AnnouncementContent.tsx`

**Mueve (`git mv`, cuenta como un archivo):** `resources/js/modules/announcement/components/AnnouncementContent.tsx` → `resources/js/modules/announcement/components/ui/AnnouncementContent.tsx`

**Acceptance Criteria:**

1. El componente vive en `components/ui/` con el historial de git conservado, y su contenido solo cambia en los imports.
2. La ruta vieja contiene solo el re-export temporal, y tsc pasa.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/components && npx eslint resources/js/modules/announcement/components && npm run types
```

### TASK-031: Mover el diálogo y el stack a sus carpetas

Mover con `git mv` `AnnouncementDialog` a `components/dialog/` y `AnnouncementStack` a `components/stack/`. Sus imports pasan a las rutas finales: `ui/AnnouncementContent`, `types` para `Translate` y `enums` para `AnnouncementType`. `SystemAnnouncements` actualiza sus dos imports.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-030

**writeScope:** `resources/js/modules/announcement/components/SystemAnnouncements.tsx`, `resources/js/modules/announcement/components/AnnouncementDialog.tsx → resources/js/modules/announcement/components/dialog/AnnouncementDialog.tsx`, `resources/js/modules/announcement/components/AnnouncementStack.tsx → resources/js/modules/announcement/components/stack/AnnouncementStack.tsx`

**Mueve (`git mv`, cuenta como un archivo):** `resources/js/modules/announcement/components/AnnouncementDialog.tsx` → `resources/js/modules/announcement/components/dialog/AnnouncementDialog.tsx`, `resources/js/modules/announcement/components/AnnouncementStack.tsx` → `resources/js/modules/announcement/components/stack/AnnouncementStack.tsx`

**Acceptance Criteria:**

1. Los dos componentes ya no importan el re-export temporal de `components/AnnouncementContent` ni el `Translate` del hook.
2. tsc pasa, y el diálogo y el stack se ven y se cierran igual, como confirma la prueba de navegador en TASK-036.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/components && npx eslint resources/js/modules/announcement/components && npm run types
```

### TASK-032: Mover la tarjeta de esquina a `components/card/`

Mover con `git mv` `AnnouncementCornerCard` a `components/card/`, con imports finales. `SystemAnnouncements` actualiza su import.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-031

**writeScope:** `resources/js/modules/announcement/components/SystemAnnouncements.tsx`, `resources/js/modules/announcement/components/AnnouncementCornerCard.tsx → resources/js/modules/announcement/components/card/AnnouncementCornerCard.tsx`

**Mueve (`git mv`, cuenta como un archivo):** `resources/js/modules/announcement/components/AnnouncementCornerCard.tsx` → `resources/js/modules/announcement/components/card/AnnouncementCornerCard.tsx`

**Acceptance Criteria:**

1. `components/` raíz ya no tiene `AnnouncementCornerCard.tsx`.
2. tsc, ESLint y Prettier pasan, y `SystemAnnouncements` sigue mostrando la tarjeta de esquina.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/components && npx eslint resources/js/modules/announcement/components && npm run types
```

### TASK-033: Mover la tarjeta del feed y el banner a sus carpetas

Mover con `git mv` `AnnouncementFeedCard` a `components/card/` y `AnnouncementBanner` a `components/banner/`, con imports finales. `index.ts` apunta a las rutas nuevas, y Home y Landing no cambian porque importan del barrel.

**Type:** refactor · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-026, TASK-029, TASK-030

**writeScope:** `resources/js/modules/announcement/index.ts`, `resources/js/modules/announcement/components/AnnouncementFeedCard.tsx → resources/js/modules/announcement/components/card/AnnouncementFeedCard.tsx`, `resources/js/modules/announcement/components/AnnouncementBanner.tsx → resources/js/modules/announcement/components/banner/AnnouncementBanner.tsx`

**Mueve (`git mv`, cuenta como un archivo):** `resources/js/modules/announcement/components/AnnouncementFeedCard.tsx` → `resources/js/modules/announcement/components/card/AnnouncementFeedCard.tsx`, `resources/js/modules/announcement/components/AnnouncementBanner.tsx` → `resources/js/modules/announcement/components/banner/AnnouncementBanner.tsx`

**Acceptance Criteria:**

1. `components/` raíz solo conserva `SystemAnnouncements.tsx` y el re-export temporal.
2. tsc pasa sin tocar `Home.tsx` ni `Landing.tsx`: es la prueba de que el barrel aísla las rutas internas.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement/components resources/js/modules/announcement/index.ts && npx eslint resources/js/modules/announcement/components resources/js/modules/announcement/index.ts && npm run types
```

### TASK-034: Quitar los re-exports temporales del frontend

Borrar `components/AnnouncementContent.tsx`, que es el re-export temporal. Quitar los re-exports de enums de `types/announcement.ts` y el de `Translate` de `useAnnouncementDismiss.ts`. Con esto cada símbolo tiene una sola ruta.

**Type:** chore · **Effort:** S · **Agent:** `react-vite-tailwind-engineer` · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-029, TASK-031, TASK-032, TASK-033

**writeScope:** `resources/js/modules/announcement/types/announcement.ts`, `resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts`, `resources/js/modules/announcement/components/AnnouncementContent.tsx`

**Borra:** `resources/js/modules/announcement/components/AnnouncementContent.tsx`

**Acceptance Criteria:**

1. El módulo queda así: `index.ts`, `components/{SystemAnnouncements.tsx,banner,card,dialog,stack,ui}`, `enums/` (3), `hooks/`, `types/` y `utils/` (2).
2. Caso de fallo: si algún archivo sigue importando una ruta temporal, `npm run types` falla. Debe pasar, junto con `npm run build` y `npm run build:ssr`.

**validateCommand:**

```bash
npx prettier --check resources/js/modules/announcement && npx eslint resources/js/modules/announcement && npm run types && npm run build && npm run build:ssr
```

### Documentación y gates

### TASK-035: Documentación y regla de concerns por recurso

- `docs/architecture/modules/announcement.md`: la viñeta "Actions" y la estructura del frontend, con carpetas, `enums/`, `index.ts` y `utils/announcementPageProps.ts`.
- `docs/architecture/modules/admin.md`: `Resources/Announcements/Concerns/` con sus seis traits, el concern global `ReadsDateState`, las clases de apoyo de pruebas y el cambio de `AnnouncementsTable::displayIcon()` al trait.
- `.ai/rules/backend.md`: la regla de que un concern que usa un solo recurso vive en `Resources/<Plural>/Concerns/`, y uno que usan varios en `Filament/Concerns/`.

**Type:** docs · **Effort:** S · **Agent:** `general-purpose` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-003, TASK-005, TASK-009, TASK-010, TASK-011, TASK-016, TASK-018, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-034

**writeScope:** `docs/architecture/modules/announcement.md`, `docs/architecture/modules/admin.md`, `.ai/rules/backend.md`

**Acceptance Criteria:**

1. Las rutas que nombran los documentos existen. Ninguno nombra `Filament/Concerns/*Announcement*` ni `modules/announcement/components/Announcement*.tsx` en la raíz.
2. La regla nueva de `backend.md` sigue el formato de las demás: título `##`, texto corto y un ejemplo correcto y otro incorrecto.

**validateCommand:**

```bash
! grep -rn 'Filament/Concerns/\(Constrains\|Resolves\|Supports\)Announcement' docs .ai && ! grep -rn 'modules/announcement/components/Announcement[A-Za-z]*\.tsx' docs
```

### TASK-036: Gates finales de calidad

Correr los gates del criterio 5, en orden:
1. `composer rector-clear-cache`, `composer rector-dry` y `composer rector`.
2. `vendor/bin/pint --format agent` y `composer phpstan`.
3. `npm run format:check`, `npm run lint:check`, `npm run types`, `npm run build` y `npm run build:ssr`.
4. Las pruebas de anuncios: `php artisan test --compact` sobre Admin/Announcements, Announcement y Filament/Concerns, y las de navegador de anuncios (`composer test:browser`).
5. Pedir al usuario que corra la suite completa.
6. `composer doctor`, al final.

Solo escribe si Rector o Pint corrigen algo.

**Type:** chore · **Effort:** S · **Agent:** `laravel-senior-engineer` · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-035

**writeScope:** —

**Acceptance Criteria:**

1. Todos los gates pasan. Si Rector propone algo, se revisa con `rector-dry` y se aplica.
2. La suite completa pasa sin que ninguna prueba cambie lo que comprueba, y `composer doctor` es lo último que se corre.

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr && php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Announcements app/Modules/Announcement/Tests app/Modules/Admin/Tests/Filament/Concerns && composer test:browser && composer doctor
```

## Failure Modes

- **PHPStan no analiza un trait que nadie usa** — TASK-006 se valida con `php -l` y Pint. El análisis completo llega en TASK-007 y TASK-008, en cuanto el trait tiene consumidores.
- **Dos traits definen el mismo método en una clase** — Cada método tiene un solo trait dueño, y `SupportsAnnouncementReviewActions` deja de definir `reviewAdministrator()`. PHPStan y PHP fallan si hay colisión.
- **Nombres globales de Pest que chocan** — Los helpers compartidos son métodos estáticos de clases en `Tests/Support`, no funciones globales. TASK-022 borra las funciones globales `announcementFactory()` y `announcementReviewFactory()` de `AnnouncementModelTest`.
- **Cambia sin querer la consulta de la última revisión** — El contrato fija el orden y el bloqueo de cada consulta. Las pruebas de editar y de las acciones de revisión cubren el reenvío y la carrera del modal.
- **Se mueve un archivo del frontend y falla el SSR** — TASK-034 corre `build` y `build:ssr`, y TASK-036 corre la prueba de navegador de anuncios.

## Ship Cut

Si la ejecución para a mitad: TASK-001 a TASK-011 se pueden entregar solas (enum, scope, concern global y concerns movidos, sin carpetas viejas). TASK-012 a TASK-016 suman la limpieza de opciones, presentación, idiomas y choques, y cada una deja el recurso verde. Las pruebas (TASK-017 a TASK-024) son independientes del backend. En el frontend, cada tarea deja tsc verde, pero los re-exports temporales solo desaparecen en TASK-034: no conviene entregar el frontend antes de esa tarea.

## Test Coverage Map

| Área | Pruebas |
| --- | --- |
| Enum y scope nuevos | AnnouncementEnumsTest (caso nuevo), AnnouncementModelTest (caso nuevo) |
| Concern global ReadsDateState | Tests/Filament/Concerns/ReadsDateStateTest (nuevo), pruebas de Roles y de FriendshipsRelationManager |
| Concerns del recurso | AnnouncementReviewActionsTest, AnnouncementTableActionsTest, Create/Edit/List/ViewAnnouncementTest, AnnouncementStatusTableTest, widgets y relation manager |
| Textos | AdminHardcodedTextTest, AnnouncementWorkflowTranslationsTest, AdminTranslationKeysTest |
| Frontend | npm run types/lint:check/format:check, build y build:ssr, AnnouncementBrowserTest (composer test:browser) |

## Execution Summary

- **Tareas:** 36
- **Ruta crítica (10 tareas):** TASK-001 → TASK-006 → TASK-008 → TASK-012 → TASK-013 → TASK-014 → TASK-015 → TASK-016 → TASK-035 → TASK-036
- **P0:** TASK-001, TASK-002, TASK-004, TASK-006, TASK-025, TASK-027
- **P1:** TASK-003, TASK-005, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-026, TASK-028, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033
- **P2:** TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-034
- **P3:** TASK-035, TASK-036

| Capa | Tareas en paralelo |
| --- | --- |
| L0 | TASK-001, TASK-002, TASK-004, TASK-017, TASK-025, TASK-027 |
| L1 | TASK-003, TASK-005, TASK-006, TASK-018, TASK-019, TASK-022, TASK-023, TASK-024, TASK-026, TASK-028, TASK-030 |
| L2 | TASK-007, TASK-008, TASK-009, TASK-010, TASK-020, TASK-021, TASK-029, TASK-031 |
| L3 | TASK-011, TASK-012, TASK-032, TASK-033 |
| L4 | TASK-013, TASK-034 |
| L5 | TASK-014 |
| L6 | TASK-015 |
| L7 | TASK-016 |
| L8 | TASK-035 |
| L9 | TASK-036 |

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | TASK-001 |
| TASK-004 | — |
| TASK-005 | TASK-004 |
| TASK-006 | TASK-001 |
| TASK-007 | TASK-006 |
| TASK-008 | TASK-006 |
| TASK-009 | TASK-001, TASK-002, TASK-006 |
| TASK-010 | TASK-001, TASK-002, TASK-006 |
| TASK-011 | TASK-007, TASK-008 |
| TASK-012 | TASK-008 |
| TASK-013 | TASK-004, TASK-012 |
| TASK-014 | TASK-013 |
| TASK-015 | TASK-004, TASK-007, TASK-014 |
| TASK-016 | TASK-012, TASK-014, TASK-015 |
| TASK-017 | — |
| TASK-018 | TASK-017 |
| TASK-019 | TASK-017 |
| TASK-020 | TASK-019 |
| TASK-021 | TASK-019 |
| TASK-022 | TASK-002, TASK-017 |
| TASK-023 | TASK-017 |
| TASK-024 | TASK-017 |
| TASK-025 | — |
| TASK-026 | TASK-025 |
| TASK-027 | — |
| TASK-028 | TASK-027 |
| TASK-029 | TASK-025, TASK-028 |
| TASK-030 | TASK-027 |
| TASK-031 | TASK-028, TASK-030 |
| TASK-032 | TASK-031 |
| TASK-033 | TASK-026, TASK-029, TASK-030 |
| TASK-034 | TASK-029, TASK-031, TASK-032, TASK-033 |
| TASK-035 | TASK-003, TASK-005, TASK-009, TASK-010, TASK-011, TASK-016, TASK-018, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-034 |
| TASK-036 | TASK-035 |
