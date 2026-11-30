# Plan: SOC-89 — Refine system announcements (guest banner, dismissible, redesign)

**Linear:** SOC-89 · **Modo:** EXPANSION · **Revisión por defecto:** claude

## Overview

El módulo de anuncios muestra demasiados avisos, algunos parecen volver tras cerrarlos y el diseño no sigue el sistema (shadcn neutral). Este plan aplica el lienzo de Claude Design "Rediseño de anuncios · social-hub":

* **Todos los anuncios se pueden cerrar:** se elimina `is_dismissible`.
* **Invitados:** solo la barra A encima del header de la landing.
* **Usuarios:** el admin elige la forma de cada anuncio:
  * pila con contador (B2) para avisos breves;
  * tarjeta de esquina (B3) para novedades con imagen y categoría, que en el inicio se muestra dentro del feed (D);
  * dialog (C), como máximo uno.
* **Categoría nueva** del anuncio, visible en la tarjeta.
* **Contenido en varios idiomas con `spatie/laravel-translatable`:** `title`, `body` y `button_label` pasan a JSON por idioma, más un `source_locale`. Cada visitante ve el anuncio en su idioma y, si falta la traducción, en el original. Los idiomas salen de `PreferredLocale`, así que agregar uno no requiere cambiar el módulo.
* **Topes por forma** en el servidor, cierre optimista con varios cierres seguidos, textos en i18n y seeder determinista.
* **Panel:** formulario, infolist, tabla y vista previa al día.

## Scope Challenge

**Ya existe:**

- `Announcement::visibleTo()` filtra aprobados, vigentes, audiencia y cerrados, y corta en `MAX_VISIBLE = 3` sin mirar la forma.
- `AnnouncementDisplay` tiene `toast` y `dialog`; el formulario sugiere dialog para el tipo crítico.
- El frontend cierra en el servidor (usuario), en `localStorage` (invitado, sincronizado al iniciar sesión) o en `sessionStorage` (no descartables).
- Los componentes usan fondos sky/amber/red y textos en español escritos a mano.

**Se reutiliza:**

- La consulta `availableTo` y la policy `dismiss` (sin la condición de `is_dismissible`).
- `AnnouncementBannerResource` con `safeBodyHtml()` y la imagen de MediaLibrary.
- `useTranslation()` y `FrontendTranslations` para el grupo nuevo.
- `Dialog`, `Button` y `Badge` de shadcn.

**Es nuevo:**

- Formas `banner` y `card`, el enum `AnnouncementCategory` y la columna `category`.
- `Announcement::shownTo()` con topes por forma.
- La dependencia `spatie/laravel-translatable`, `source_locale`, las columnas de contenido en JSON y las pestañas por idioma del formulario.
- Un store de cierres compartido entre la pila, la tarjeta, el feed, el dialog y la barra.
- Los componentes `AnnouncementBanner`, `AnnouncementStack`, `AnnouncementCornerCard` y `AnnouncementFeedCard`.

## Prerequisites

- Issue SOC-89 en Linear; lienzo "Rediseño de anuncios · social-hub" aprobado (A, B2, B3, C y D).
- Chromium instalado para `composer test:browser`.
- Base local resembrada con `php artisan migrate:fresh --seed` para revisar a mano tras TASK-012.

## Non-Goals

- Anuncios en tiempo real por Reverb: se siguen leyendo en cada visita.
- Programar o segmentar por usuario concreto, o métricas de vistas y clics.
- Mostrar la barra a usuarios con sesión.
- Cambiar el flujo de aprobación (SOC-64) o los permisos del panel.
- Conservar los cierres de invitado al iniciar sesión.
- Traducción automática (IA o servicio externo): el admin escribe cada traducción. Se puede sumar después como un botón "Sugerir traducción" en la pestaña.
- Imagen o URL del botón por idioma: son compartidas.
- Agregar un tercer idioma a la app: el plan solo garantiza que el módulo lo tome sin cambios.
- El plugin `lara-zeus/spatie-translatable`: es de terceros, su README admite limitaciones con campos complejos y no menciona `RichEditor` ni MediaLibrary. Las pestañas se hacen a mano.

## Contracts

### Cuándo usar cada forma

* **Barra (`banner`):** solo invitados, en la landing. Lanzamientos o noticias de una línea. Audiencia fija en "Todos". Tope 1.
* **Pila (`toast`):** avisos breves y operativos, de solo texto y menos de ~140 caracteres: mantenimiento, lentitud, cambios puntuales. Sin imagen. Tope 3, uno a la vez con contador.
* **Tarjeta (`card`):** novedades con imagen, más contexto o una acción: funciones nuevas, campañas, encuestas. Muestra la categoría. Tope 1; en el inicio se ve dentro del feed.
* **Dialog (`dialog`):** solo lo crítico que pide una acción (seguridad, cambios de términos). Tope 1.

### Visibilidad

`visibleTo(null)` → solo `banner`; `visibleTo($user)` → todo menos `banner`. `shownTo(?User)` agrupa por forma y aplica `AnnouncementDisplay::maxVisible()`. `HandleInertiaRequests` comparte `shownTo()`.

### Prop `announcements`

`{id, title, bodyHtml, type, category, display, buttonLabel, buttonUrl, imageUrl}[]`. `display` ∈ `banner|toast|card|dialog`; `category` ∈ `feature|maintenance|security|community`.

### Cierre

* **Usuario:** `POST /announcements/{id}/dismiss` (solo `auth`); la policy acepta todo anuncio de `availableTo`.
* **Invitado:** la barra se guarda en `localStorage` y no se sincroniza.
* **Frontend:** el store oculta al instante y devuelve el id si el servidor falla. Ya no hay `sessionStorage`.

### Idiomas del contenido

* **Paquete:** `spatie/laravel-translatable` ^6.15, con `HasTranslations` y `#[Translatable('title', 'body', 'button_label')]` en `Announcement`.
* **Almacenamiento:** cada campo es una columna JSON `{"es": "...", "en": "..."}`. `source_locale` guarda el idioma original. La imagen y la URL del botón son compartidas.
* **Lectura:** `$announcement->title` devuelve el idioma de la app. `getFallbackLocale()` devuelve `source_locale`, así que una traducción que falta muestra el original. El resource agrega `locale` (`displayedLocale()`) para el atributo `lang`.
* **Escritura:** `AnnouncementData` entrega arrays ordenados según `PreferredLocale::cases()` y el servicio los asigna. Spatie no guarda traducciones vacías porque la data ya las descartó.
* **Idioma nuevo:** se agrega el caso a `PreferredLocale` y los archivos `lang/<locale>/`. Las pestañas, la validación, la columna de idiomas y el respaldo salen del enum, sin tocar el módulo. Los anuncios viejos se ven en su original hasta que alguien los traduzca, y la tabla los marca como incompletos.
* **Revisión:** cambiar una traducción es un cambio de contenido y vuelve a revisión.

### Migración

* TASK-003 agrega `category` (default `feature`). Los valores existentes de `display` no cambian.
* TASK-038 borra `is_dismissible` al final, cuando ya nadie la lee.
* TASK-030 agrega `source_locale` (los existentes quedan en `es`) y convierte `title`, `body` y `button_label` a JSON con `JSON_OBJECT(source_locale, valor)`, sin perder datos y con rollback.

## Existing Code Leverage

- `app/Modules/Announcement/Models/Announcement.php` — scopes `running`, `availableTo`, `visibleTo`.
- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php` — sugerencia de forma y aviso de dialogs que se cruzan.
- `resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts` — cierre optimista con `useHttp`.
- `resources/js/modules/static/Landing.tsx` — `LandingHeader`, donde se monta la barra.

## Tasks

### TASK-001: Add the admin texts for the new displays and categories

En `lang/{en,es}/admin/announcements.php`:

* **`options.display`:** `banner` ("Barra para invitados") y `card` ("Tarjeta de novedad"); `toast` pasa a "Pila de avisos". Cada una con su `_description`, que dice cuándo usarla (ver contrato "Cuándo usar cada forma").
* **`options.category`:** `feature`, `maintenance`, `security` y `community`, más `fields.category`.
* **`form.banner_audience_helper`:** la barra solo la ven invitados, así que la audiencia queda en "Todos".
* **`form.card_image_hint`:** recomienda la tarjeta cuando hay imagen.
* **Idiomas:** `fields.source_locale`, `options.locale.{en,es}`, `sections.translations`, `form.translations_helper` (opcional; si falta, se muestra el idioma original), `form.translation_requires_title_and_body` y `table.languages`.
* `fields.is_dismissible`, `preview.dismissible` y `preview.not_dismissible` **se conservan**: el formulario, el infolist y la vista previa todavía los usan. Se borran en TASK-037.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `lang/en/admin/announcements.php`
- `lang/es/admin/announcements.php`
- `app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

**Acceptance Criteria:**

1. Los dos idiomas tienen las mismas claves; la prueba de paridad pasa.
2. Hay un nombre para cada caso de `PreferredLocale` en `options.locale`; la prueba falla si falta uno.
3. Las claves que el panel todavía usa siguen existiendo, así que ninguna pantalla muestra una clave cruda.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-002: Add the banner and card displays and the category enum

* **`AnnouncementDisplay`:** agrega `Banner = 'banner'` y `Card = 'card'`; `Toast` conserva el valor `toast` (sin migrar datos) y pasa a representar la pila.
  * `maxVisible(): int` → banner 1, toast 3, card 1, dialog 1.
  * `isForGuests(): bool` → solo `Banner`.
* **`AnnouncementCategory` (nuevo):** `Feature`, `Maintenance`, `Security`, `Community`, con `label()` vía `TranslatedText::of('admin/announcements.options.category.*')`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Enums/AnnouncementDisplay.php`
- `app/Modules/Announcement/Tests/Enums/AnnouncementEnumsTest.php`
- `app/Modules/Announcement/Enums/AnnouncementCategory.php` (nuevo)

**Acceptance Criteria:**

1. `maxVisible()` y `isForGuests()` devuelven lo del contrato para los 4 casos.
2. Cada caso de las dos enums tiene etiqueta en `en` y `es`; un valor desconocido con `tryFrom` devuelve null.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Enums/AnnouncementEnumsTest.php`

### TASK-003: Add the category column

Migración nueva en el módulo, generada con `make:migration`: agrega `category` (string 32, default `feature`, no nulo) después de `type`; `down()` la borra.

`is_dismissible` **no** se borra aquí: el modelo, la factory, la policy, el resource, el seeder y el panel todavía la usan, y borrarla dejaría en rojo casi todas las pruebas del módulo. Se borra en TASK-038, cuando ya nadie la lee.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Database/Migrations/2026_11_26_194423_add_category_to_announcements_table.php` (nuevo)
- `app/Modules/Announcement/Tests/Database/AnnouncementCategoryMigrationTest.php` (nuevo)

**Acceptance Criteria:**

1. Un anuncio que existía antes de migrar queda con `category = feature`.
2. El rollback borra solo `category` y conserva los anuncios y `is_dismissible`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Database`

### TASK-004: Add the category to the announcement model and factory

* **Modelo:** agrega `category` a `#[Fillable]`, a los casts (`AnnouncementCategory`) y al PHPDoc.
* **Factory:** `definition()` usa `Feature` (como los anuncios reales tras la migración; así editar sin el campo de categoría, que llega en TASK-013, no cuenta como cambio); nuevos estados `asCard()`, `asBanner()` (también fija la audiencia en `All`) y `ofCategory()`.

`is_dismissible`, el estado `notDismissible()` y el scope `dismissibleBy` **se quedan**: los usan la data, el servicio, la policy, el resource, el seeder, el panel y sus pruebas. Se quitan en TASK-039.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-002, TASK-003  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

**Acceptance Criteria:**

1. Un anuncio de la factory tiene `category` como enum; uno creado sin categoría se lee como `Feature`.
2. Guardar una categoría fuera del enum lanza `ValueError`; `asBanner()` deja la audiencia en `All` aunque antes se pidiera otra.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

### TASK-005: Split what guests and users see and cap each display

En `Announcement`:

* **`availableTo(?User)`:** además de aprobados, vigentes y audiencia, filtra por forma: un invitado solo recibe las formas para invitados (`isForGuests()`, la barra) y un usuario todas las demás. Como la policy usa `availableTo`, un usuario tampoco puede cerrar una barra.
* **`visibleTo(?User)`:** sigue quitando los cerrados y ordenando por gravedad, pero ya no corta en `MAX_VISIBLE`, que se borra.
* **`shownTo(?User): Collection` (estático):** carga `visibleTo` con `media` y toma `display->maxVisible()` de cada forma, conservando el orden.

`SharedAnnouncementsTest` ajusta las expectativas de invitado (ahora solo barras), porque el middleware sigue llamando a `visibleTo` hasta TASK-010.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php`
- `app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`

**Acceptance Criteria:**

1. Un invitado con 2 barras y toasts vigentes recibe solo la barra más grave.
2. Un usuario con 3 dialogs, 5 toasts, 2 tarjetas y una barra recibe 1 dialog, 1 tarjeta y 3 toasts, nunca la barra.
3. Al cerrar el dialog mostrado entra el siguiente dialog; uno cerrado no vuelve en `shownTo`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Queries app/Modules/Announcement/Tests/Props`

### TASK-006: Map the category in the announcement data

`AnnouncementData`: quita `isDismissible`; agrega `category: AnnouncementCategory` (default `Feature` si falta en el estado del formulario). Si `display` es `banner`, `fromFormState()` fuerza `audience = All`.

**Se hizo junto con TASK-007:** sin `isDismissible`, el caso "dismissibility" de la prueba del servicio no compila, y su reemplazo ("category") necesita el cambio de `CONTENT_ATTRIBUTES`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-002  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Data/AnnouncementData.php`
- `app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php`

**Acceptance Criteria:**

1. `toModelAttributes()` incluye `category` y no incluye `is_dismissible`.
2. Un estado con `display = banner` y audiencia `authenticated` sale con audiencia `all`; una categoría inválida lanza `InvalidArgumentException`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php`

### TASK-007: Update the announcement service content attributes

`AnnouncementService::CONTENT_ATTRIBUTES` quita `is_dismissible` y agrega `category`: cambiar la categoría de un anuncio aprobado lo devuelve a revisión. `duplicate()` copia la categoría.

**Hecha junto con TASK-006.**

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004, TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

**Acceptance Criteria:**

1. Cambiar `category` de un anuncio aprobado lo pasa a `in_review` con un `resubmitted`.
2. Cambiar solo las fechas sigue sin pedir revisión; ninguna prueba usa `is_dismissible`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

### TASK-008: Let users dismiss every running announcement

`AnnouncementPolicy::dismiss` permite cerrar cualquier anuncio que esté en `availableTo($user)`, sin mirar `is_dismissible`. Las barras (solo para invitados) no se pueden cerrar en el servidor: un usuario no las ve.

`AnnouncementDismissTest` cambia su caso "not dismissible" (que ahora sí se puede cerrar) por "guest banner" para seguir en verde.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Policies/AnnouncementPolicy.php`
- `app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php`

**Acceptance Criteria:**

1. Un usuario puede cerrar un dialog o una tarjeta vigente de su audiencia.
2. Cerrar una barra, un anuncio terminado o de otra audiencia devuelve `false`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`

### TASK-009: Serialize the category and drop isDismissible

`AnnouncementBannerResource` quita `isDismissible` y agrega `category` (valor del enum; el frontend lo traduce). El PHPDoc del array se actualiza.

Además, fuera de su alcance: `SharedAnnouncementsTest` espera las claves nuevas, y en el frontend el tipo `Announcement` cambia `isDismissible` por `category` y `useAnnouncementDismiss` pierde la rama de `sessionStorage`. Sin eso, al faltar `isDismissible` todos los cierres quedarían solo en la pestaña.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Resources/AnnouncementBannerResource.php`
- `app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`

**Acceptance Criteria:**

1. La salida tiene exactamente `id, title, bodyHtml, type, category, display, buttonLabel, buttonUrl, imageUrl`.
2. El body sigue saneado: un `<script>` no llega a `bodyHtml`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`

### TASK-010: Share the capped announcements on every page

`HandleInertiaRequests::sharedAnnouncements()` usa `Announcement::shownTo()` en lugar de `visibleTo()->limit()`. El texto en el idioma de la petición llega después con el resource (TASK-032), que también prueba esta prop en inglés.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-005, TASK-009  
**Review:** claude

**writeScope:**

- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`

**Acceptance Criteria:**

1. La landing de un invitado recibe a lo sumo 1 barra (antes recibía todas las barras vigentes).
2. Un usuario recibe a lo sumo 1 dialog, 3 toasts y 1 tarjeta, en un número constante de consultas.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`

### TASK-011: Open the dismiss route to unverified users

* **Ruta:** `announcements.dismiss` queda con `auth` (sin `verified`), así un usuario sin verificar puede cerrar lo que ve.
* **Controlador:** `dismiss` usa la policy nueva (TASK-008); no cambia la respuesta `{dismissed: true}`.
* **Prueba:** el caso de barra ya lo agregó TASK-008; aquí se agrega el usuario sin verificar.

**Type:** fix  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-008  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/routes/routes.php`
- `app/Modules/Announcement/Controllers/AnnouncementDismissalController.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php`

**Acceptance Criteria:**

1. Un usuario sin verificar cierra un toast vigente y recibe 200.
2. Cerrar una barra o un anuncio ajeno devuelve 403; cerrar dos veces sigue devolviendo 200.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php`

### TASK-012: Make the announcement seeder deterministic

* Sin `seedDuplicates()` vigentes: las copias quedan en `Draft`, como `AnnouncementService::duplicate()`.
* Sin horarios al azar para lo visible. Vigentes fijos: 1 barra para invitados, 2 toasts breves, 1 tarjeta con categoría (y botón), 1 dialog crítico (verificación en dos pasos). Además, uno programado y uno terminado.
* Los anuncios de ejemplo restantes quedan terminados o en borrador; el tipo crítico ya no fuerza el dialog.
* Ninguno usa `is_dismissible`.
* Las categorías salen de cada ejemplo; los ejemplos del flujo de aprobación también tienen una.

Las traducciones al inglés de lo vigente pasan a TASK-040, porque necesitan TASK-031.

**Type:** fix  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004, TASK-005  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php`
- `app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`

**Acceptance Criteria:**

1. Tras sembrar, `shownTo(null)` devuelve 1 barra y `shownTo($user)` respeta los topes, sin dos anuncios vigentes con el mismo título.
2. Correr el seeder dos veces no crea más anuncios.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`

### TASK-013: Rework the announcement form in the admin panel

En `AnnouncementForm`:

* se borra el toggle `is_dismissible`;
* nuevo `Select` `category`;
* `display` muestra las 4 formas con su descripción de "cuándo usarla";
* con `banner`, la audiencia se fija en "Todos" y se deshabilita, con `banner_audience_helper`;
* sugerencia automática mientras el admin no elija: crítico → dialog; con imagen → tarjeta; si no → pila;
* `shouldWarnAboutResubmission` compara `category` en lugar de `is_dismissible`.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`

**Acceptance Criteria:**

1. Crear un anuncio `banner` con audiencia `authenticated` en el estado guarda audiencia `all`.
2. Subir una imagen sin haber elegido forma sugiere `card`; si el admin ya eligió, no se cambia.
3. Editar la categoría de un aprobado muestra el aviso de nueva revisión.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages`

### TASK-014: Show the category in the admin infolist and table

* **Infolist:** quita `is_dismissible`; agrega `category` como badge junto a `display`.
* **Tabla:** columna y filtro de `category`; el filtro de `display` lista las 4 formas.

Lo de idiomas (columna `languages`, búsqueda con `whereTranslationLike` y pestañas por idioma en el infolist) pasa a TASK-041, porque necesita TASK-031. `ViewAnnouncementTest` cambia la etiqueta esperada de "Users can dismiss it" por "Category".

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-001, TASK-004  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

**Acceptance Criteria:**

1. La lista filtra por categoría y por la forma `card`.
2. Ningún componente del panel lee `is_dismissible`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

### TASK-015: Fix the duplicate action test for the new columns

`AnnouncementTableActionsTest` deja de usar `is_dismissible` y verifica que la acción de duplicar copie `category` y `display`, y deje la copia en borrador.

Las pruebas de la vista previa que todavía usan `is_dismissible` se cambian en TASK-016, junto con la vista; que duplicar copie las traducciones lo prueba el servicio en TASK-034.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-007  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

**Acceptance Criteria:**

1. Duplicar copia `category` y `display`, y la copia queda en `draft`.
2. La copia abre la página de edición y se audita una vez.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables`

### TASK-016: Match the admin preview to the new designs

`preview.blade.php` dibuja la vista previa según `display`, con los estilos neutrales del lienzo: barra (A), pila con contador (B2), tarjeta de esquina con imagen y categoría (B3) y dialog (C). El color del tipo solo va en el icono o la etiqueta. La barra usa la categoría como etiqueta y la tarjeta la muestra en una insignia. La nota "permanece oculto / vuelve en la siguiente sesión" desaparece.

La vista previa por idioma pasa a TASK-042, porque necesita TASK-031.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-002, TASK-013  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/announcements/preview.blade.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

**Acceptance Criteria:**

1. La vista previa de una tarjeta muestra la imagen y la etiqueta de categoría traducida.
2. El body se sigue mostrando con `safeBodyHtml()`; un `<script>` no aparece en el HTML.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`

### TASK-017: Add the frontend announcement texts

Grupo nuevo `announcement/system` en `lang/{en,es}/announcement/system.php`:

* `region`, `close`, `close_named` (`:title`), `close_all`, `counter` (`:current` de `:total`), `previous`, `next`, `not_now`, `understood`, `badge_new`, `learn_more`;
* `categories.*` y `types.*`;
* `errors.dismiss_failed` y `errors.too_many_attempts`.

`HandleInertiaRequests` agrega el grupo a `ALWAYS_SHARED_TRANSLATION_GROUPS`, porque los anuncios se ven en todas las páginas.

Además: `AnnouncementTranslationKeysTest` (nuevo, la paridad de cada módulo vive en el módulo) y `SettingPageTranslationsTest`, que lista los grupos que recibe cada página.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-010  
**Review:** claude

**writeScope:**

- `app/Http/Middleware/HandleInertiaRequests.php`
- `lang/en/announcement/system.php` (nuevo)
- `lang/es/announcement/system.php` (nuevo)

**Acceptance Criteria:**

1. Toda página recibe `translations['announcement/system']` en el idioma del usuario.
2. La prueba de paridad del frontend falla si falta una clave en `es`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Translations tests/Feature/Translation`

### TASK-018: Share the dismissal state across announcement views

* **Tipos:** `AnnouncementDisplay` agrega `BANNER` y `CARD` (`category`, `AnnouncementCategory` y el borrado de `isDismissible` ya los hizo TASK-009).
* **Store:** `announcementDismissalStorage.ts` pasa a ser un store con `subscribe` para `useSyncExternalStore`, con los ids cerrados en la visita y los de invitado en `localStorage`. Se borran las funciones de `sessionStorage` y de sincronización.
* **Hook:** `useAnnouncementDismiss` lee el store, oculta al instante, acepta varios cierres seguidos (una cola en lugar de `if (processing) return`), devuelve el id al store si el servidor falla y muestra errores con `t('announcement/system.errors.*')`. Expone los anuncios agrupados por forma.

Como `SystemAnnouncements` vive fuera del árbol de la página (sin `usePage()`), el hook sigue las props con el evento `navigate`, incluidas las traducciones, y recibe las props iniciales: `SystemAnnouncements` pasa a recibir `initialPageProps` y `app.tsx` le pasa `page.props`. El cierre usa el cliente HTTP de Inertia directamente, sin `useHttp`, para permitir varios a la vez.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-009, TASK-017  
**Review:** claude

**writeScope:**

- `resources/js/modules/announcement/types/announcement.ts`
- `resources/js/modules/announcement/utils/announcementDismissalStorage.ts`
- `resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts`

**Acceptance Criteria:**

1. Cerrar dos avisos seguidos manda dos peticiones y oculta los dos.
2. Si el servidor responde 429 o 500, el aviso vuelve y se muestra el error traducido.
3. Dos componentes que usan el hook ven el mismo cierre sin recargar.

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/types/announcement.ts resources/js/modules/announcement/utils/announcementDismissalStorage.ts resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts && npx prettier --check resources/js/modules/announcement/types/announcement.ts resources/js/modules/announcement/utils/announcementDismissalStorage.ts resources/js/modules/announcement/hooks/useAnnouncementDismiss.ts`

### TASK-019: Show the guest banner above the landing header

* **`AnnouncementBanner.tsx` (nuevo):** barra A del lienzo, con etiqueta "Nuevo", texto, enlace del botón y X de 32 px. Se cierra en `localStorage`.
* **`Landing.tsx`:** la monta encima de `LandingHeader` solo si hay un anuncio `banner`. Empuja el contenido; no flota.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-018  
**Review:** claude

**writeScope:**

- `resources/js/modules/static/Landing.tsx`
- `resources/js/modules/announcement/components/AnnouncementBanner.tsx` (nuevo)

**Acceptance Criteria:**

1. Un invitado ve la barra en la landing y no la vuelve a ver tras cerrarla y recargar.
2. Sin barra vigente, la landing se ve igual que hoy; en móvil el texto hace salto de línea sin tapar la X.

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/components/AnnouncementBanner.tsx resources/js/modules/static/Landing.tsx && npx prettier --check resources/js/modules/announcement/components/AnnouncementBanner.tsx resources/js/modules/static/Landing.tsx`

### TASK-020: Build the announcement stack with a counter

* **`AnnouncementContent.tsx`:** se reemplazan los fondos de color por estilos neutrales (`bg-card`, `border`); el color del tipo queda en el icono de 32 px. Agrega `AnnouncementCategoryBadge` y los textos traducidos.
* **`AnnouncementStack.tsx` (nuevo):** B2 del lienzo, arriba al centro. Muestra un aviso a la vez con "Aviso 1 de 3", flechas, "Cerrar todos", X por aviso y tarjetas asomadas detrás. Ya no usa sonner.
* Se borra `AnnouncementToast.tsx`.

Para compilar sin el toast: `SystemAnnouncements` ya monta la pila (sin sonner) y el dialog deja de usar el fondo de color; el hook exporta el tipo `Translate`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-018  
**Review:** claude

**writeScope:**

- `resources/js/modules/announcement/components/AnnouncementContent.tsx`
- `resources/js/modules/announcement/components/AnnouncementStack.tsx` (nuevo)
- `resources/js/modules/announcement/components/AnnouncementToast.tsx` (se borra)

**Acceptance Criteria:**

1. Con 3 avisos se ve uno con el contador; las flechas recorren y "Cerrar todos" los cierra todos.
2. Con un solo aviso no hay contador ni flechas; el foco del teclado llega a la X y a las flechas.

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/components/AnnouncementContent.tsx resources/js/modules/announcement/components/AnnouncementStack.tsx && npx prettier --check resources/js/modules/announcement/components/AnnouncementContent.tsx resources/js/modules/announcement/components/AnnouncementStack.tsx`

### TASK-021: Build the corner card and the feed card

* **`AnnouncementCornerCard.tsx`:** B3 del lienzo, abajo a la derecha, con imagen opcional, etiqueta de categoría, título, texto, botón principal y "Ahora no".
* **`AnnouncementFeedCard.tsx`:** D del lienzo, la misma tarjeta dentro del feed, con el encabezado "Novedades", flechas si hay más de una y X.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-020  
**Review:** claude

**writeScope:**

- `resources/js/modules/announcement/components/AnnouncementCornerCard.tsx` (nuevo)
- `resources/js/modules/announcement/components/AnnouncementFeedCard.tsx` (nuevo)

**Acceptance Criteria:**

1. Una tarjeta sin imagen no deja hueco; con imagen la recorta a 16:7.
2. "Ahora no" y la X cierran el anuncio en el servidor.

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/components/AnnouncementCornerCard.tsx resources/js/modules/announcement/components/AnnouncementFeedCard.tsx && npx prettier --check resources/js/modules/announcement/components/AnnouncementCornerCard.tsx resources/js/modules/announcement/components/AnnouncementFeedCard.tsx`

### TASK-022: Redesign the announcement dialog

`AnnouncementDialog.tsx` sigue el diseño C del lienzo: imagen arriba, etiqueta del tipo, título, texto y un pie con "Ahora no" y la acción principal (o "Entendido" si no hay botón). Se muestra la X del dialog y todos los textos pasan por `t()`.

`SystemAnnouncements` le pasa `t`, porque el dialog vive fuera del árbol de la página.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-020  
**Review:** claude

**writeScope:**

- `resources/js/modules/announcement/components/AnnouncementDialog.tsx`

**Acceptance Criteria:**

1. Escape, el fondo, la X y "Ahora no" cierran el dialog una sola vez.
2. Sin botón, el pie muestra solo "Entendido".

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/components/AnnouncementDialog.tsx && npx prettier --check resources/js/modules/announcement/components/AnnouncementDialog.tsx`

### TASK-023: Orchestrate the announcements per page

* **`SystemAnnouncements.tsx`:** monta la pila, la tarjeta de esquina (salvo en `home/Home`, donde va en el feed) y como máximo un dialog. La barra la monta la landing. La pila espera mientras hay un dialog abierto.
* **`app.tsx`:** también pasa `page.component`, para saber si la página es el inicio.
* `announcementDismissalStorage.ts` pierde `removeGuestDismissedIds`, que solo usaba la sincronización.
* Se borra `useGuestDismissalSync.ts`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-019, TASK-021, TASK-022  
**Review:** claude

**writeScope:**

- `resources/js/modules/announcement/components/SystemAnnouncements.tsx`
- `resources/js/app/app.tsx`
- `resources/js/modules/announcement/hooks/useGuestDismissalSync.ts` (se borra)

**Acceptance Criteria:**

1. En el inicio la tarjeta aparece en el feed y no en la esquina; en otras páginas, en la esquina.
2. Tras cerrar el dialog no aparece otro en la misma visita.
3. Ningún archivo importa `sync` de Wayfinder.

**validateCommand:** `npm run types && npx eslint resources/js/modules/announcement/components/SystemAnnouncements.tsx resources/js/app/app.tsx && npx prettier --check resources/js/modules/announcement/components/SystemAnnouncements.tsx resources/js/app/app.tsx`

### TASK-024: Remove the guest dismissal sync endpoint

Los cierres de invitado solo aplican a la barra, que un usuario no ve, así que ya no se sincronizan:

* se borra la ruta `announcements.dismissals.sync` y el método `sync` del controlador (con su import);
* se borra `AnnouncementDismissalSyncTest` (borrado de prueba aprobado con este plan);
* se regenera Wayfinder.

El método `dismiss` guarda el cierre directamente, sin el helper que compartía con `sync`. **Se hizo junto con TASK-028.**

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-011, TASK-023  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Controllers/AnnouncementDismissalController.php`
- `app/Modules/Announcement/routes/routes.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementDismissalSyncTest.php` (se borra)

**Acceptance Criteria:**

1. `POST /announcements/dismissals` devuelve 404 o 405.
2. `php artisan route:list --name=announcements` solo muestra `announcements.dismiss`; `npm run types` sigue pasando.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Crud && php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction && npm run types`

### TASK-025: Show the announcement card at the top of the feed

`Home.tsx` monta `AnnouncementFeedCard` encima de la lista de publicaciones cuando hay una tarjeta vigente, también con el feed vacío.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Depends on:** TASK-021  
**Review:** claude

**writeScope:**

- `resources/js/modules/home/Home.tsx`

**Acceptance Criteria:**

1. La tarjeta aparece antes del primer post y se va al cerrarla, sin saltos de scroll.
2. Sin tarjeta vigente, el feed se ve igual que hoy.

**validateCommand:** `npm run types && npx eslint resources/js/modules/home/Home.tsx && npx prettier --check resources/js/modules/home/Home.tsx`

### TASK-026: Cover the announcement flows in the browser

`AnnouncementBrowserTest` (grupo `browser`) con el seeder o factories:

* el invitado ve la barra en la landing, la cierra y no vuelve al recargar; no ve toasts ni dialogs en login;
* el usuario ve la pila con contador, "Cerrar todos" la vacía y no vuelve tras navegar;
* el dialog se cierra con la X y no reaparece;
* la tarjeta del inicio aparece en el feed y en la esquina en otras páginas.

El flujo de un usuario en inglés con traducciones pasa a TASK-040, porque necesita TASK-031.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-012, TASK-023, TASK-024, TASK-025  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php` (nuevo)

**Acceptance Criteria:**

1. Los cuatro flujos pasan en Chromium.
2. La prueba falla si un anuncio cerrado reaparece tras navegar.

**validateCommand:** `composer test:browser`

### TASK-027: Document the refined announcements

* **`docs/architecture/modules/announcement.md`:** formas y cuándo usar cada una, categorías, topes por forma, barra para invitados, todos cerrables, store compartido y el seeder determinista.
* **`CLAUDE.md`:** la fila de Announcement del mapa de módulos.
* **`docs/architecture/i18n.md`:** el contenido de los anuncios ya no queda solo en el idioma del autor; cómo agregar un idioma.
* Pasan todos los gates del DoD.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P3  
**Depends on:** TASK-015, TASK-016, TASK-026, TASK-028, TASK-037, TASK-038, TASK-041, TASK-042  
**Review:** claude

**writeScope:**

- `docs/architecture/modules/announcement.md`
- `CLAUDE.md`
- `docs/architecture/i18n.md`

**Acceptance Criteria:**

1. La doc no menciona `is_dismissible` ni la sincronización de invitados; `CLAUDE.md` lista `spatie/laravel-translatable` entre los paquetes aprobados.
2. `composer doctor` pasa como último gate.

**validateCommand:** `composer doctor`

### TASK-028: Delete the orphaned dismissal sync request

Se borra `AnnouncementDismissalSyncRequest`, que ya nadie usa tras TASK-024. PHPStan y Rector confirman que no quedan referencias. **Hecha junto con TASK-024.**

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P3  
**Depends on:** TASK-024  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Requests/AnnouncementDismissalSyncRequest.php` (se borra)

**Acceptance Criteria:**

1. `grep -r AnnouncementDismissalSyncRequest app` no devuelve nada.
2. `composer phpstan` pasa sin la clase.

**validateCommand:** `composer phpstan`

### TASK-029: Install spatie/laravel-translatable

`composer require spatie/laravel-translatable:^6.15`. Es compatible con PHP ^8.4 y Laravel ^12/^13, y el usuario aprobó la dependencia en SOC-89. No se publica configuración: el respaldo se define por modelo. **No** se instala `lara-zeus/spatie-translatable`.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** none  
**Review:** claude

**writeScope:**

- `composer.json`
- `composer.lock`

**Acceptance Criteria:**

1. `composer show spatie/laravel-translatable` muestra 6.15 o superior como dependencia directa.
2. `composer validate` pasa y no se agrega ningún paquete de Filament.

**validateCommand:** `composer validate --no-check-publish && composer show spatie/laravel-translatable`

### TASK-030: Convert the announcement content columns to translatable JSON

Migración nueva en el módulo:

* agrega `source_locale` (string 5, no nulo). Los anuncios existentes quedan en `es`, el idioma en que se escribieron;
* convierte `title`, `body` y `button_label` a JSON sin perder datos. Crea columnas JSON temporales, copia cada valor como `JSON_OBJECT(source_locale, valor)` (un `button_label` nulo queda nulo), borra las viejas y renombra;
* `down()` hace el camino inverso: extrae el valor de `source_locale` y borra la columna.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-003  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Database/Migrations/2026_11_30_162223_make_announcement_content_translatable.php` (nuevo)
- `app/Modules/Announcement/Tests/Database/AnnouncementTranslatableMigrationTest.php` (nuevo)

**Acceptance Criteria:**

1. Un anuncio con título "Hola" queda como `{"es": "Hola"}` y su `button_label` nulo sigue nulo.
2. Tras el rollback el título vuelve a ser el texto "Hola" y `source_locale` ya no existe.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Database/AnnouncementTranslatableMigrationTest.php`

### TASK-031: Make the announcement content translatable

* **Modelo:** usa `HasTranslations` y `#[Translatable('title', 'body', 'button_label')]`, sin casts propios para esas columnas. `source_locale` tiene cast a `PreferredLocale`.
* **Respaldo:** `getFallbackLocale()` devuelve `source_locale`, así una traducción que falta muestra el original.
* **Métodos:** `safeBodyHtml()` renderiza el body del idioma actual. `displayedLocale(): string` devuelve el idioma que se muestra: el de la app si está en `locales()`, si no el original. `missingLocales(): list<PreferredLocale>` lista los idiomas sin traducción.
* **Factory:** `definition()` escribe arrays `{es: ...}` con `source_locale = es`; agrega los estados `sourceLocale(PreferredLocale)` y `withTranslation(PreferredLocale, array)`.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-005, TASK-029, TASK-030  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

**Acceptance Criteria:**

1. Con la app en `en`, un anuncio en `es` con traducción `en` devuelve el inglés; sin traducción, el español.
2. Con un idioma que no existe (`fr`), devuelve el original sin error y `displayedLocale()` es `es`.
3. `$announcement->title` sigue siendo un string, así que `ActivityLogSeeder` y el panel lo leen sin cambios.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

### TASK-032: Serialize announcements in the viewer language

`AnnouncementBannerResource` toma `title`, `bodyHtml` y `buttonLabel` en el idioma de la app, con el respaldo del modelo. Agrega `locale` (`displayedLocale()`) para el atributo `lang` del frontend. Como las traducciones viven en la misma fila, no hace falta cargar relaciones.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-009, TASK-031  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Resources/AnnouncementBannerResource.php`
- `app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`
- `app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`

**Acceptance Criteria:**

1. Con la app en `en`, la salida trae el título traducido y `locale = en`; un usuario con `preferred_locale = en` lo recibe así en la prop compartida.
2. Sin traducción trae el original con `locale = es`; el body traducido también sale saneado.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`

### TASK-033: Carry the translations in the announcement data

`AnnouncementData`:

* agrega `sourceLocale: PreferredLocale`;
* `title`, `body` y `buttonLabel` pasan a ser `array<string, string>` por idioma;
* `fromFormState()` lee `title.<locale>`, `body.<locale>` y `button_label.<locale>`. El idioma original es obligatorio. Los demás idiomas vacíos se descartan, igual que los que no están en `PreferredLocale`. Un idioma con título sin body (o al revés) lanza `InvalidArgumentException`. Si no hay botón, se descartan todos los `button_label`;
* los arrays salen ordenados según `PreferredLocale::cases()`, así el mismo contenido produce el mismo JSON y no se marca como modificado.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Data/AnnouncementData.php`
- `app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php`

**Acceptance Criteria:**

1. Un estado en `es` con la traducción `en` completa produce `title = [es, en]` en ese orden.
2. Falta el título original → `InvalidArgumentException`. Un idioma `fr`, o vacío, se descarta. Título sin body en `en` → `InvalidArgumentException`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php`

### TASK-034: Treat translations as content in the announcement service

* `CONTENT_ATTRIBUTES` agrega `source_locale`. `title`, `body` y `button_label` ya estaban, y `getDirty()` detecta un cambio en cualquier idioma del JSON, así que una traducción nueva o editada devuelve el anuncio a revisión.
* `duplicate()` copia el JSON con `replicate()`; la prueba lo confirma.
* Guardar los mismos textos no crea revisión: depende del orden estable que da TASK-033.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-007, TASK-031, TASK-033  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

**Acceptance Criteria:**

1. Agregar o editar solo la traducción `en` de un aprobado lo pasa a `in_review`.
2. Guardar los mismos textos no crea revisión ni auditoría.
3. Duplicar copia todas las traducciones y `source_locale`.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`

### TASK-035: Add the language tabs to the announcement form

En `AnnouncementForm`, hecho a mano y sin plugin:

* `Select` `source_locale` con los casos de `PreferredLocale`. Su valor por defecto es el `preferred_locale` del administrador.
* `Tabs` con una pestaña por caso de `PreferredLocale`, generadas desde el enum. Cada una tiene `title.<locale>`, `body.<locale>` (el mismo `RichEditor`) y `button_label.<locale>` (visible si hay botón).
* La pestaña del idioma original es obligatoria y va primero. Las otras son opcionales, pero si se llena una, título y body son obligatorios. El largo se valida con `TITLE_MAX_LENGTH` y `BUTTON_LABEL_MAX_LENGTH`.
* `shouldWarnAboutResubmission` compara las traducciones con `getTranslations()`.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-013, TASK-034  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php`

**Acceptance Criteria:**

1. Crear un anuncio en `es` con la pestaña `en` llena guarda `{es, en}` en título y body.
2. Llenar solo el título de la pestaña `en` muestra el error de validación y no guarda.
3. La prueba recorre `PreferredLocale::cases()` para comprobar las pestañas, sin listar idiomas a mano.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php`

### TASK-036: Fill the edit form with every translation

En `EditAnnouncement`, `mutateFormDataBeforeFill()` reemplaza `title`, `body` y `button_label` (que Filament llenaría como string del idioma actual) por `getTranslations()`, así cada pestaña muestra su idioma. Guardar sigue pasando por `AnnouncementData` y el servicio.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-035  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Pages/EditAnnouncement.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`

**Acceptance Criteria:**

1. Editar un anuncio con `es` y `en` muestra cada texto en su pestaña aunque el panel esté en otro idioma.
2. Borrar la pestaña `en` y guardar elimina esa traducción y lo devuelve a revisión si estaba aprobado.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`

### TASK-037: Remove the obsolete dismissible texts

Cuando ni el formulario (TASK-013), ni el infolist (TASK-014), ni la vista previa (TASK-016) usan `is_dismissible`, se borran `fields.is_dismissible`, `preview.dismissible` y `preview.not_dismissible` de `lang/{en,es}/admin/announcements.php`.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P3  
**Depends on:** TASK-013, TASK-014, TASK-016  
**Review:** claude

**writeScope:**

- `lang/en/admin/announcements.php`
- `lang/es/admin/announcements.php`

**Acceptance Criteria:**

1. `grep -rn "dismissible" app/Modules/Admin lang` no devuelve nada.
2. La prueba de paridad del panel sigue pasando.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Translations`

### TASK-038: Drop the is_dismissible column

Cuando ningún archivo lee `is_dismissible` (modelo, factory, data, servicio, policy, resource, seeder, panel y textos), una migración nueva la borra; `down()` la restaura con default `true`. Las pruebas de las migraciones viejas dejan de afirmar que la columna existe, y `AnnouncementMigrationTest` prueba el borrado y el rollback.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-037, TASK-039  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Tests/Database/AnnouncementMigrationTest.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementDisplayMigrationTest.php`
- `app/Modules/Announcement/Database/Migrations/2026_11_27_000000_drop_is_dismissible_from_announcements_table.php` (nuevo)

**Acceptance Criteria:**

1. Tras migrar, `is_dismissible` no existe y `grep -rn is_dismissible app resources` solo encuentra migraciones.
2. El rollback la restaura con `true` en los anuncios existentes.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests`

### TASK-039: Remove is_dismissible from the model and factory

Cuando la data (TASK-006), el servicio (TASK-007), la policy (TASK-008), el resource (TASK-009), el endpoint (TASK-011, TASK-024), el seeder (TASK-012) y el panel (TASK-013 a TASK-016) ya no usan `is_dismissible`:

* el modelo la quita de `#[Fillable]`, de los casts y del PHPDoc, y borra el scope `dismissibleBy`;
* la factory borra el estado `notDismissible()` y la columna de `definition()`;
* la prueba del modelo deja de usarlos.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-006, TASK-007, TASK-008, TASK-009, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-024  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`

**Acceptance Criteria:**

1. `grep -rn "is_dismissible\|notDismissible\|dismissibleBy" app` solo encuentra migraciones y sus pruebas.
2. Las pruebas del módulo y del panel siguen pasando.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests app/Modules/Admin/Tests/Filament/Resources/Announcements`

### TASK-040: Seed English translations of the running announcements

Con `HasTranslations` en el modelo (TASK-031), el seeder escribe los anuncios en español (`source_locale = es`) y agrega la traducción al inglés de lo vigente: la barra, los toasts, la tarjeta y el dialog. El toast del flujo de aprobación queda sin traducir para ver el respaldo al idioma original.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-012, TASK-031  
**Review:** claude

**writeScope:**

- `app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php`
- `app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`
- `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php`

**Acceptance Criteria:**

1. Con la app en `en`, `shownTo()` devuelve la barra, la tarjeta y el dialog en inglés.
2. El toast sin traducir sale en español con `displayedLocale() = es`.
3. `AnnouncementBrowserTest` agrega el flujo de un usuario en inglés: ve la traducción y, sin ella, el texto original.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Announcement/Tests/Seeders`

### TASK-041: Show the translations in the admin infolist and table

Con `HasTranslations` en el modelo (TASK-031):

* **Tabla:** columna `languages` con un badge por idioma de `PreferredLocale` (gris si falta). La columna `title` busca con `whereTranslationLike('title', ...)` en todos los idiomas y ordena por `title->` del idioma del panel.
* **Infolist:** una pestaña por idioma con `getTranslation()`.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-014, TASK-031  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`

**Acceptance Criteria:**

1. La lista marca qué idiomas faltan y encuentra un anuncio por su título en inglés.
2. Ordenar por título no falla con anuncios sin traducción.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages`

### TASK-042: Preview each language of an announcement in the admin panel

Con `HasTranslations` en el modelo (TASK-031) y las pestañas del formulario (TASK-036), la vista previa del panel muestra una pestaña por idioma: el original y cada traducción, con `getTranslation()`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P3  
**Depends on:** TASK-016, TASK-036  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/announcements/preview.blade.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`

**Acceptance Criteria:**

1. La vista previa de un anuncio en `es` con traducción `en` muestra los dos textos.
2. Sin traducciones, la vista previa se ve igual que hoy.

**validateCommand:** `php -d memory_limit=2G vendor/bin/pest --compact app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables`

## Failure Modes

- **Columna borrada antes que el código:** `is_dismissible` se borra en TASK-038, después de que el modelo, la data, el servicio, la policy, el resource, el seeder y el panel dejen de usarla. Así cada paso deja el módulo en verde.
- **Wayfinder sin `sync`:** TASK-024 borra la ruta después de que TASK-023 quite su único uso, así el build del frontend no se rompe.
- **Dos fuentes de cierres:** si el feed y la esquina usaran estados distintos, el anuncio reaparecería. TASK-018 crea un solo store y TASK-023 decide dónde va la tarjeta.
- **Pérdida de texto al migrar:** cambiar `title`/`body` a JSON directamente fallaría con texto plano. TASK-030 copia a columnas nuevas antes de borrar, y prueba la ida y el rollback.
- **Revisiones falsas:** si el JSON cambiara de orden, `getDirty()` marcaría el anuncio como modificado y lo devolvería a revisión. TASK-033 fija el orden y TASK-034 lo prueba.
- **Edición con el idioma equivocado:** sin `mutateFormDataBeforeFill()`, Filament llenaría las pestañas con el texto del idioma del panel. TASK-036 lo cubre.
- **Traducción a medias:** título sin body mostraría un anuncio roto. Lo bloquean la validación del formulario (TASK-035) y `AnnouncementData` (TASK-033).
- **Pruebas de navegador viejas:** `HomeFeedBrowserTest` puede ver la tarjeta en el feed; TASK-026 corre todo el grupo `browser`.

## Ship Cut

* **Mínimo entregable:** TASK-001 a TASK-012, TASK-017, TASK-018, TASK-020, TASK-022 y TASK-023: todos cerrables, topes, seeder, pila y dialog nuevos.
* **Recortables como bloque:** las traducciones (TASK-029 a TASK-036, más la parte de idiomas de TASK-014 y TASK-016); sin ellas el anuncio se ve en el idioma del autor, como hoy. También la barra para invitados (TASK-019), la tarjeta y el feed (TASK-021, TASK-025), y la vista previa del panel (TASK-016).
* **No recortables:** el borrado del endpoint de sincronización (TASK-024) si la barra entra, la doc y los gates.

## Test Coverage Map

| Cobertura | Tareas |
| --- | --- |
| Paridad de textos del panel y del frontend | TASK-001, TASK-017 |
| Enums, migración, modelo y factory | TASK-002, TASK-003, TASK-004 |
| Visibilidad por invitado/usuario y topes por forma | TASK-005, TASK-010 |
| Data, servicio y vuelta a revisión por categoría | TASK-006, TASK-007 |
| Policy y endpoint de cierre | TASK-008, TASK-011, TASK-024, TASK-028 |
| Traducciones: dependencia, migración JSON, respaldo al original, data, servicio y formulario | TASK-029 a TASK-036 |
| Seeder determinista | TASK-012 |
| Formulario, lista, acciones y vista previa del panel | TASK-013 a TASK-016 |
| Tipos, lint y formato del frontend | TASK-018 a TASK-025 |
| Barra, pila, dialog y feed en el navegador | TASK-026 |

## Execution Summary

- **Tareas:** 42
- **Capa 1:** TASK-001, TASK-003, TASK-029
- **Capa 2:** TASK-002, TASK-030
- **Capa 3:** TASK-004, TASK-006
- **Capa 4:** TASK-005, TASK-007, TASK-008, TASK-009, TASK-013, TASK-014, TASK-033
- **Capa 5:** TASK-010, TASK-011, TASK-012, TASK-015, TASK-016, TASK-031
- **Capa 6:** TASK-017, TASK-032, TASK-034, TASK-037, TASK-040, TASK-041
- **Capa 7:** TASK-018, TASK-035
- **Capa 8:** TASK-019, TASK-020, TASK-036
- **Capa 9:** TASK-021, TASK-022, TASK-042
- **Capa 10:** TASK-023, TASK-025
- **Capa 11:** TASK-024
- **Capa 12:** TASK-026, TASK-028, TASK-039
- **Capa 13:** TASK-038
- **Capa 14:** TASK-027
- **Ruta crítica:** TASK-001 → TASK-002 → TASK-004 → TASK-009 → TASK-010 → TASK-017 → TASK-018 → TASK-020 → TASK-022 → TASK-023 → TASK-024 → TASK-039 → TASK-038 → TASK-027

## Task Dependencies

| Tarea | Depende de |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | — |
| TASK-004 | TASK-002, TASK-003 |
| TASK-005 | TASK-004 |
| TASK-006 | TASK-002 |
| TASK-007 | TASK-004, TASK-006 |
| TASK-008 | TASK-004 |
| TASK-009 | TASK-004 |
| TASK-010 | TASK-005, TASK-009 |
| TASK-011 | TASK-008 |
| TASK-012 | TASK-004, TASK-005 |
| TASK-013 | TASK-001, TASK-006 |
| TASK-014 | TASK-001, TASK-004 |
| TASK-015 | TASK-007 |
| TASK-016 | TASK-002, TASK-013 |
| TASK-017 | TASK-010 |
| TASK-018 | TASK-009, TASK-017 |
| TASK-019 | TASK-018 |
| TASK-020 | TASK-018 |
| TASK-021 | TASK-020 |
| TASK-022 | TASK-020 |
| TASK-023 | TASK-019, TASK-021, TASK-022 |
| TASK-024 | TASK-011, TASK-023 |
| TASK-025 | TASK-021 |
| TASK-026 | TASK-012, TASK-023, TASK-024, TASK-025 |
| TASK-027 | TASK-015, TASK-016, TASK-026, TASK-028, TASK-037, TASK-038, TASK-041, TASK-042 |
| TASK-028 | TASK-024 |
| TASK-029 | — |
| TASK-030 | TASK-003 |
| TASK-031 | TASK-005, TASK-029, TASK-030 |
| TASK-032 | TASK-009, TASK-031 |
| TASK-033 | TASK-006 |
| TASK-034 | TASK-007, TASK-031, TASK-033 |
| TASK-035 | TASK-001, TASK-013, TASK-034 |
| TASK-036 | TASK-035 |
| TASK-037 | TASK-013, TASK-014, TASK-016 |
| TASK-038 | TASK-037, TASK-039 |
| TASK-039 | TASK-006, TASK-007, TASK-008, TASK-009, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-024 |
| TASK-040 | TASK-012, TASK-031 |
| TASK-041 | TASK-014, TASK-031 |
| TASK-042 | TASK-016, TASK-036 |
