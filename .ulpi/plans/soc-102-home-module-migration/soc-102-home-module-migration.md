# Plan: SOC-102: Migrar Home a app/Modules y alinear imports de frontend

## Overview

Migrar únicamente el backend de Home desde app/Home a app/Modules/Home y alinear su acción Wayfinder y la documentación. Se conserva la ruta, el contrato Inertia, el feed, los comentarios, las traducciones y el layout público. Los cambios en Admin/Filament que están en curso quedan fuera del alcance.

**Issue:** [SOC-102](https://linear.app/social-hub-ang/issue/SOC-102/refactor-migrate-home-into-appmodules-and-align-frontend-imports) — In Progress, prioridad Medium, asignada a Angel Garcia.  
**Planning mode:** HOLD.  
**Review default:** codex.  
Una tarea atómica por vez. Tras completar cada tarea, presentar cambios y validación y pausar para revisión del usuario, según .ai/rules/linear.md.

## Scope Challenge

- **Mode:** HOLD (confirmado por el usuario).
- **Review default:** codex.
- **Decision:** Seguir exactamente el alcance y los criterios de aceptación de SOC-102. No ampliar el trabajo al módulo Filament paralelo ni rediseñar responsabilidades de otros dominios.
- **Implementation approval:** Pendiente de revisión del plan. Esta fase crea únicamente los artefactos de planificación.

## Prerequisites

- SOC-102 está In Progress; SOC-38 y SOC-90, referencias de arquitectura, están Done.
- El patrón modular ya existe en app/Modules/Post y app/Modules/Auth: el provider del módulo registra su RouteServiceProvider, que carga routes/routes.php bajo web.
- Home aún vive en app/Home/Controllers/HomeController.php, app/Home/Providers/HomeServiceProvider.php, app/Home/Providers/HomeRouteServiceProvider.php y app/Home/routes/routes.php; app/Modules/Home no existe.
- bootstrap/providers.php registra el provider antiguo. SettingSidebar importa la acción generada App/Home/HomeController desde resources/js/shared/wayfinder.
- Wayfinder está configurado en vite.config.ts para resources/js/shared/wayfinder con formVariants. El directorio generado está ignorado por Git y debe regenerarse, nunca editarse a mano.
- phpunit.xml y tests/Pest.php registran suites modulares existentes; todavía no hay suite app/Modules/Home/Tests.
- El workspace tiene cambios concurrentes en Admin/Filament, lang/en/admin/monitoring.php, lang/es/admin/monitoring.php y pruebas/acciones de FailedJobs. Preservarlos y no incluirlos en cambios ni commits SOC-102.

## Non-Goals

- Cambiar lógica del feed, paginación, contratos de comentarios, traducciones, UI, URI, nombre de ruta, middleware o componente Inertia.
- Mover o reorganizar resources/js/modules/home, HomeLayout o sus consumidores de Profile, Post, Friendship y Notification.
- Trasladar responsabilidades de Post, Comment, Friendship, Notification o Announcement a Home.
- Modificar el trabajo paralelo de app/Modules/Admin/Filament o las traducciones/pruebas relacionadas con monitorización.
- Cambiar dependencias o editar manualmente archivos generados de Wayfinder.
- Publicar comentarios en Linear o crear una PR durante la fase de planificación.

## Contracts

- GET /home conserva el nombre de ruta home y los middlewares auth y verified.
- La respuesta conserva la página Inertia home/Home y las props posts y comentarios producidas por CommentThreadProps.
- HomeController conserva la consulta del feed basada en Post, PostResource, cursorPaginate(10), withEngagementFor y visibleInFeedOf; registra home/feed y notification/center.
- La página React y HomeLayout permanecen en resources/js/modules/home; se conserva la exportación pública y los imports de Profile, Post, Friendship y Notification.
- El namespace App\\Modules\\Home del controlador determina la nueva acción Wayfinder. Generar con php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction.
- La suite propia queda en app/Modules/Home/Tests y se registra tanto en phpunit.xml como en tests/Pest.php.

## Existing Code Leverage

- Copiar el patrón provider/rutas de app/Modules/Post/Providers y app/Modules/Post/routes/routes.php; mantener Home como módulo pequeño sin modelos ni migraciones.
- Conservar el HomeController actual como host del feed; las pruebas de Post y Comment ya cubren lógica del feed y props de comentarios.
- Conservar el barrel resources/js/modules/home/index.ts; otros módulos consumen HomeLayout desde ese export.
- Usar la prueba existente de Home como página anfitriona y las pruebas propias de Post, Comment, Friendship, Notification, Announcement y Auth para validar integraciones sin mover su propiedad.

## Tasks

### TASK-001: Preparar HomeController en el namespace modular

Crear el controlador destino conservando el comportamiento del archivo actual. Mantener el controlador antiguo como fuente activa hasta el corte del provider.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** Ninguna  
**Review:** codex

**Acceptance Criteria:**
- [ ] app/Modules/Home/Controllers/HomeController.php usa App\\Modules\\Home\\Controllers y conserva home/Home, posts, CommentThreadProps y los grupos de traducción actuales.
- [ ] La consulta conserva el orden descendente, cursorPaginate(10), visibleInFeedOf, withEngagementFor y la serialización PostResource.
- [ ] Caso de error: se conserva el abort 401 si Auth::user() no es una instancia de User; el archivo antiguo sigue sirviendo la ruta durante esta preparación.

**writeScope:**
- `app/Modules/Home/Controllers/HomeController.php`

**Files:**
- Crea: `app/Modules/Home/Controllers/HomeController.php`

**validateCommand:** `rtk php -l app/Modules/Home/Controllers/HomeController.php`

### TASK-002: Preparar providers y rutas de Home

Crear los dos providers y routes/routes.php del módulo nuevo siguiendo el patrón de Post. Dejar el nuevo provider sin registrar hasta el corte.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001  
**Review:** codex

**Acceptance Criteria:**
- [ ] HomeServiceProvider registra HomeRouteServiceProvider y HomeRouteServiceProvider carga el archivo de rutas con middleware web.
- [ ] La ruta nueva apunta al controlador modular y define exactamente GET /home, nombre home, auth y verified.
- [ ] Caso de duplicación: el provider nuevo todavía no está en bootstrap/providers.php, por lo que durante la preparación solo queda activa la ruta antigua.

**writeScope:**
- `app/Modules/Home/Providers/HomeServiceProvider.php`
- `app/Modules/Home/Providers/HomeRouteServiceProvider.php`
- `app/Modules/Home/routes/routes.php`

**Files:**
- Crea: `app/Modules/Home/Providers/HomeServiceProvider.php`
- Crea: `app/Modules/Home/Providers/HomeRouteServiceProvider.php`
- Crea: `app/Modules/Home/routes/routes.php`

**validateCommand:**

```bash
rtk php -l app/Modules/Home/Providers/HomeServiceProvider.php &&
rtk php -l app/Modules/Home/Providers/HomeRouteServiceProvider.php &&
rtk php -l app/Modules/Home/routes/routes.php &&
rtk php artisan route:list --path=home --except-vendor
```

### TASK-003: Hacer el corte al provider modular de Home

Cambiar el registro de bootstrap/providers.php al provider nuevo y retirar el provider raíz antiguo. El controlador y las rutas antiguas se retiran en el siguiente paso.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-002  
**Review:** codex

**Acceptance Criteria:**
- [ ] bootstrap/providers.php registra App\\Modules\\Home\\Providers\\HomeServiceProvider y deja de importar/registrar App\\Home\\Providers\\HomeServiceProvider.
- [ ] route:list expone una sola ruta home para GET /home, con auth y verified, servida por App\\Modules\\Home\\Controllers\\HomeController.
- [ ] Caso de regresión: el cambio no registra a la vez ambos providers ni duplica la ruta o su nombre.

**writeScope:**
- `bootstrap/providers.php`
- `app/Home/Providers/HomeServiceProvider.php`

**Files:**
- Modifica: `bootstrap/providers.php`
- Elimina: `app/Home/Providers/HomeServiceProvider.php`

**validateCommand:** `rtk php artisan route:list --path=home --except-vendor`

### TASK-004: Retirar la implementación PHP antigua de Home

Eliminar el controlador, el RouteServiceProvider y routes/routes.php de app/Home una vez que la ruta modular esté activa.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-003  
**Review:** codex

**Acceptance Criteria:**
- [ ] No quedan archivos PHP activos de Home bajo app/Home; el código propio del dominio está bajo app/Modules/Home.
- [ ] La ruta home sigue resolviendo al controlador modular después de retirar los archivos antiguos.
- [ ] Caso de corte: si la verificación de ruta falla tras la eliminación, no se continúa a la migración de Wayfinder ni al cierre documental.

**writeScope:**
- `app/Home/Controllers/HomeController.php`
- `app/Home/Providers/HomeRouteServiceProvider.php`
- `app/Home/routes/routes.php`

**Files:**
- Elimina: `app/Home/Controllers/HomeController.php`
- Elimina: `app/Home/Providers/HomeRouteServiceProvider.php`
- Elimina: `app/Home/routes/routes.php`

**validateCommand:** `rtk php artisan route:list --path=home --except-vendor`

### TASK-005: Añadir pruebas propias y registrar la suite Home

Crear una prueba de contrato para la ruta y la página Inertia de Home, y registrar el directorio del módulo en PHPUnit y Pest. Al implementar, activar testing-best-practices y crear la prueba con php artisan make:test --pest antes de ubicarla en el módulo.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La prueba autenticada/verificada comprueba home, GET /home, home/Home, posts y props de comentarios, y la presencia de traducciones home/feed y notification/center.
- [ ] Las solicitudes guest y de usuario no verificado no renderizan la página Home y siguen el comportamiento de middleware existente.
- [ ] La suite Home queda registrada en phpunit.xml y tests/Pest.php y el comando slice-scoped ejecuta la prueba nueva.

**writeScope:**
- `app/Modules/Home/Tests/Queries/HomePageTest.php`
- `phpunit.xml`
- `tests/Pest.php`

**Files:**
- Crea: `app/Modules/Home/Tests/Queries/HomePageTest.php`
- Modifica: `phpunit.xml`
- Modifica: `tests/Pest.php`

**validateCommand:** `rtk php artisan test --compact app/Modules/Home/Tests/Queries/HomePageTest.php`

### TASK-006: Regenerar Wayfinder y actualizar el consumidor de Settings

Cambiar el import de HomeController en SettingSidebar al namespace generado de Modules/Home y regenerar Wayfinder con la configuración del proyecto. La salida generada está ignorada por Git y no se edita a mano.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-003  
**Review:** codex

**Acceptance Criteria:**
- [ ] SettingSidebar importa HomeController desde actions/App/Modules/Home/Controllers/HomeController.
- [ ] Wayfinder vuelve a generar la acción de GET /home desde el controlador modular en resources/js/shared/wayfinder.
- [ ] Caso de import obsoleto: SettingSidebar ya no referencia actions/App/Home y ESLint/Prettier aceptan el archivo modificado.

**writeScope:**
- `resources/js/modules/setting/shared/components/SettingSidebar.tsx`

**Files:**
- Modifica: `resources/js/modules/setting/shared/components/SettingSidebar.tsx`

**Notas:** resources/js/shared/wayfinder (ignorado por Git; actualizado únicamente por el generador)

**validateCommand:**

```bash
rtk php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction &&
rtk ./node_modules/.bin/eslint resources/js/modules/setting/shared/components/SettingSidebar.tsx &&
rtk ./node_modules/.bin/prettier --check resources/js/modules/setting/shared/components/SettingSidebar.tsx
```

### TASK-007: Actualizar el estado arquitectónico de Home

Editar únicamente la guía backend existente para documentar Home como módulo migrado y conservar las descripciones funcionales de sus integraciones.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-003  
**Review:** codex

**Acceptance Criteria:**
- [ ] docs/architecture/backend.md deja de listar Home entre los dominios que permanecen en la arquitectura antigua y lo identifica bajo app/Modules/Home.
- [ ] La guía mantiene correctos el patrón de providers/rutas, las rutas de Wayfinder y la convención de tests modulares.
- [ ] Caso de documentación obsoleta: buscar el estado de migración ya no presenta a Home como pendiente, sin borrar notas históricas necesarias.

**writeScope:**
- `docs/architecture/backend.md`

**Files:**
- Modifica: `docs/architecture/backend.md`

**validateCommand:**

```bash
rtk git diff --check -- docs/architecture/backend.md &&
rtk rg -n 'Migration status|Home' docs/architecture/backend.md
```

### TASK-008: Verificar integraciones de Home y referencias antiguas

Ejecutar pruebas existentes de los dominios consumidores sin trasladarlas a Home y auditar referencias PHP/frontend activas al namespace y acción antiguos.

**Type:** test  
**Effort:** M  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** TASK-004, TASK-005, TASK-006, TASK-007  
**Review:** codex

**Acceptance Criteria:**
- [ ] Pasan las pruebas enfocadas de Home, HomeFeed de Post, host pages de Comment, props de Friendship y Notification, traducciones de Announcement y redirecciones de Login.
- [ ] No quedan referencias activas App\\Home, app/Home ni actions/App/Home en código, configuración de pruebas o imports frontend.
- [ ] Caso de regresión: la auditoría no interpreta referencias funcionales a home/Home, route('home') o HomeLayout como referencias al namespace PHP retirado.

**writeScope:**
- Sin archivos para escribir; tarea de validación o entrega.

**Files to verify:**
- `app/Modules/Home/Tests/Queries/HomePageTest.php`
- `app/Modules/Post/Tests/Queries/HomeFeedTest.php`
- `app/Modules/Comment/Tests/Props/CommentThreadHostPagesTest.php`
- `app/Modules/Friendship/Tests/Props/FriendshipPropsTest.php`
- `app/Modules/Notification/Tests/Props/NotificationPropsTest.php`
- `app/Modules/Announcement/Tests/Translations/AnnouncementTranslationKeysTest.php`
- `app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php`

**validateCommand:**

```bash
rtk php artisan test --compact app/Modules/Home/Tests/Queries/HomePageTest.php app/Modules/Post/Tests/Queries/HomeFeedTest.php app/Modules/Comment/Tests/Props/CommentThreadHostPagesTest.php app/Modules/Friendship/Tests/Props/FriendshipPropsTest.php app/Modules/Notification/Tests/Props/NotificationPropsTest.php app/Modules/Announcement/Tests/Translations/AnnouncementTranslationKeysTest.php app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php &&
! rtk rg -n 'App\\Home|app/Home|actions/App/Home' app bootstrap config resources/js tests phpunit.xml
```

### TASK-009: Ejecutar todos los gates locales de backend y frontend

Tras la validación de integraciones, ejecutar gates de la tarea y del proyecto en el orden requerido. Registrar status/diff antes de los gates globales y comparar después: el workspace contiene cambios Filament concurrentes que deben preservarse y reportarse por separado. composer doctor es el último gate local; no ejecutar verificaciones después.

**Type:** infra  
**Effort:** L  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** TASK-008  
**Review:** codex

**Acceptance Criteria:**
- [ ] Pasan Pint, PHPStan, Rector en orden clear-cache → dry-run → process, pruebas Pest completas y browser, y los checks format, lint, types, build y build:ssr.
- [ ] composer doctor corre después de los otros gates y es la última verificación local.
- [ ] Caso de cambios concurrentes: cualquier diff de Admin/Filament o lang/admin que ya existía se conserva y se informa separado; no se stagea ni se revierte como parte de SOC-102.

**writeScope:**
- Sin archivos para escribir; tarea de validación o entrega.

**validateCommand:**

```bash
rtk vendor/bin/pint --dirty --format agent &&
rtk composer rector-clear-cache &&
rtk composer rector-dry &&
rtk composer rector &&
rtk composer phpstan &&
rtk php artisan test --compact &&
rtk composer test:browser &&
rtk npm run format:check &&
rtk npm run lint:check &&
rtk npm run types &&
rtk npm run build &&
rtk npm run build:ssr &&
rtk composer doctor
```

### TASK-010: Abrir PR borrador y comprobar CI

Después de aprobación explícita del usuario y con los gates locales verdes, abrir una PR borrador usando .github/PULL_REQUEST_TEMPLATE/pull_request_template.md y asociarla a SOC-102. La PR debe esperar CI verde antes de completar la tarea.

**Type:** chore  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-009  
**Review:** codex

**Acceptance Criteria:**
- [ ] La PR se crea en estado draft con el template del repositorio y una referencia enlazable a SOC-102.
- [ ] La descripción refleja únicamente los cambios de esta tarea y no incorpora los cambios concurrentes de Admin/Filament.
- [ ] Caso de autorización: no se crea PR ni se publica comentario externo sin aprobación explícita del usuario.

**writeScope:**
- Sin archivos para escribir; tarea de validación o entrega.

**validateCommand:** `rtk gh pr view --json url,isDraft,statusCheckRollup`

## Failure Modes

- Registrar el provider nuevo antes de preparar las rutas puede dejar Home sin ruta; registrar ambos providers puede duplicar la ruta o el nombre home.
- Eliminar app/Home antes de confirmar el corte puede romper la carga del feed; la eliminación depende del route:list posterior al cutover.
- No regenerar Wayfinder deja a SettingSidebar importando una acción antigua aunque la URI y el nombre de ruta sigan funcionando.
- Omitir phpunit.xml o tests/Pest.php puede dejar la nueva suite fuera del descubrimiento o sin RefreshDatabase.
- Los gates globales pueden observar los cambios Filament concurrentes; distinguir sus fallos y conservar esos diffs.

## Ship Cut

- Antes de TASK-003, el provider antiguo permanece registrado y la aplicación sigue sirviendo Home desde la ubicación original.
- Después de TASK-003, el provider modular es el único registrado para Home; la implementación nueva sirve la ruta aunque la limpieza y Wayfinder sigan pendientes.
- La interrupción después de TASK-004 deja una migración funcional; TASK-005–TASK-009 completan cobertura, frontend, documentación y gates.
- No abrir PR hasta que los gates locales estén verdes y el usuario autorice esa acción.

## Test Coverage Map

| Surface | Coverage |
| --- | --- |
| Home route/controller | Nueva HomePageTest: middleware, GET /home, nombre home, componente home/Home, props y traducciones. |
| Feed and comment integration | HomeFeedTest de Post y CommentThreadHostPagesTest de Comment; ownership de pruebas permanece en esos módulos. |
| Layout consumers and translation | FriendshipPropsTest, NotificationPropsTest y AnnouncementTranslationKeysTest; HomeLayout conserva su export y ubicación. |
| Authentication redirect | AuthenticationTest de Login conserva el destino route('home'). |
| Browser behavior | composer test:browser cubre el HomeFeedBrowserTest ya existente y el resto de la suite browser. |
| Full project | Pest completo, browser, Pint, PHPStan, Rector, format, lint, types, build, build:ssr y composer doctor. |

## Execution Summary

- **Tasks:** 10
- **Critical path:** TASK-001 → TASK-002 → TASK-003 → TASK-004 → TASK-005 → TASK-008 → TASK-009 → TASK-010 (8 tasks)
- **Layers:**
- Capa 0: TASK-001
- Capa 1: TASK-002
- Capa 2: TASK-003
- Capa 3: TASK-004, TASK-006, TASK-007
- Capa 4: TASK-005
- Capa 5: TASK-008
- Capa 6: TASK-009
- Capa 7: TASK-010

## Task Dependencies

- TASK-001 ← —
- TASK-002 ← TASK-001
- TASK-003 ← TASK-002
- TASK-004 ← TASK-003
- TASK-005 ← TASK-004
- TASK-006 ← TASK-003
- TASK-007 ← TASK-003
- TASK-008 ← TASK-004, TASK-005, TASK-006, TASK-007
- TASK-009 ← TASK-008
- TASK-010 ← TASK-009

