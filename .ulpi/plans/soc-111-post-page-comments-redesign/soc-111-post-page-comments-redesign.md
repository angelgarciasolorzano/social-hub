# Plan: SOC-111: Comentarios en la página de la publicación y tarjetas nuevas

Issue: [SOC-111](https://linear.app/social-hub-ang/issue/SOC-111/improvement-move-post-comments-from-a-dialog-to-the-post-page-and) · [Mockups](https://claude.ai/artifact/Mb6ZEuPNrNu7SMDiXzeHgo) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Los comentarios dejan el diálogo y pasan a la página de la publicación, con carga al bajar, respuestas bajo demanda y tarjetas nuevas (vista A y tarjeta A). Solo el autor y sus amigos ven, comentan o dan me gusta a una publicación, y el perfil de quien no es tu amigo muestra el aviso de contenido oculto. Los textos quedan en español e inglés.

**Forma de trabajo:** Un solo PR dentro de `gitbutler/workspace`, sin cambiar de rama; el usuario hace los commits. Una tarea a la vez: al terminar se resume y se pausa. Cada tarea PHP pasa Rector (clear-cache, dry, apply), Pint, PHPStan y solo sus pruebas, en secuencia. La suite completa y `composer doctor` corren solo en la última tarea.

## Scope Challenge

- **Modo** EXPANSION y revisión `claude`, elegidos por el usuario el 2026-12-28.
- **Enlace de notificación:** el comentario se fija arriba con su hilo abierto (usuario). Las notificaciones nuevas guardan el id de la respuesta; las antiguas abren el hilo principal (usuario).
- **Mejoras elegidas por el usuario:** ordenar los comentarios por fecha, traducir la creación de publicaciones, enlaces al perfil del autor y copiar enlace.
- **Mejoras encontradas en el código** (el usuario pidió añadir las que hubiera): se respetan los saltos de línea; el aviso "Ver publicación" se muestra y lleva a la publicación; límite de peticiones al publicar; botón de crear e imagen accesibles con el teclado; tipos de imagen iguales a los del servidor; varios hilos abiertos a la vez; Ctrl o Cmd + Enter para publicar; imágenes que se cargan al acercarse.
- **Decisiones del plan:** la regla se llama `Post::visibleTo()`; quien pierde el acceso conserva el derecho de editar y eliminar sus propios comentarios; un amigo suspendido muestra un texto neutro para no revelar la suspensión; la primera página de comentarios llega con la vista, sin una segunda petición.
- **Ejecución directa:** no. Toca cinco módulos del servidor y cinco de la interfaz.

## Prerequisites

- SOC-86 está integrada: el scope del inicio y `VirtualInfiniteList`.
- Base `social-hub-testing` y Chromium de Playwright para las pruebas de navegador.
- Sin dependencias ni migraciones nuevas.

## Non-Goals

- Elegir quién ve cada publicación: SOC-112.
- Comentarios en tiempo real en la vista.
- Ordenar por relevancia: solo por fecha.
- Editar o eliminar publicaciones.
- Cambios en la moderación del panel ni en `PostPolicy`.
- Traducir la página de inicio de sesión u otros módulos que siguen en español.

## Contracts

- **Acceso:** `Post::visibleTo(User)` (scope), `Post::canSeePostsOf(User $viewer, User $author): bool`, `Post::isVisibleTo(User): bool`, `Comment::rootPost(): ?Post` y `Comment::isVisibleTo(User): bool`. Sin acceso, siempre 404.
- **GET /posts/{post}:** Props `post`, `comments` (scroll, `comments_cursor`), `replies` (opcional, `replies_comment` y `replies_cursor`), `commentSort` y `linkedComment: {comment, reply|null}|null`. Parámetros `sort=newest|oldest` y `comment=<id>`.
- **Flash al publicar:** `{type, message, comment}`, con `comment` serializado por `CommentResource`. Lo emite `CommentController::store()` y lo lee `CommentComposer`.
- **Inicio y perfil:** `refreshedPost` (opcional, `refreshed_post=<id>`) con un `PostResource` o null. El perfil añade `canSeePosts: bool`.
- **Notificación de respuesta:** `target: {postId, commentId, replyId?}`. `commentId` sigue siendo el comentario principal. Se guarda en la tabla `notifications` existente y sale por la cola y Reverb como hoy.
- **Límites:** Lectura: 60 por minuto y persona, como hoy. Comentar 6, editar 10, eliminar 10 y me gusta 30, sin cambios. Publicar: 10 por minuto, nuevo.
- **Registro de piezas nuevas:** Los props los conectan los controladores (TASK-017, TASK-026 y TASK-027), `post/form` lo comparte `HandleInertiaRequests` y `CommentThread` se exporta en `modules/comment/index.ts`. No hay proveedores, rutas ni suites nuevas.

## Existing Code Leverage

- `Post::withEngagementFor()`, `PostResource`, `CommentResource` y `CommentPolicy`.
- `VirtualInfiniteList`, `useLikeToggle`, `useClipboard`, `useDateTime`, `useTranslation`, `CharacterCounter`, `CommentDeleteDialog` y `CommentLoadStates`.
- `FriendshipButton`, `ProfileFriendshipProps` y `reloadFriendshipDependentProps`.
- `createFriendship`, `inertiaPartialHeaders` y `translationFilesIn` en `tests/Pest.php`.

## Tasks

**Fase 1. Base: scroll, regla de acceso y textos**

### TASK-001: Recuperar la posición del inicio al volver atrás

Es el punto con más riesgo, por eso va primero. El contenedor de `HomeLayout` se marca con `scroll-region` para que Inertia guarde y restaure su posición. `VirtualInfiniteList` conserva las alturas medidas (`takeSnapshot()` e `initialMeasurementsCache`, disponibles en la versión instalada) con `router.remember`, porque con alturas estimadas la lista es más baja y la posición guardada se recorta. La prueba sale del inicio por un enlace del menú y vuelve con el botón del navegador.

**Type:** feature  
**Effort:** L  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Al volver al inicio después de cargar una segunda página se ve la misma publicación que antes de salir, con las páginas ya cargadas.
- [ ] Una página nueva que se abre desde el menú empieza arriba.
- [ ] Borde: si las medidas guardadas no coinciden con la lista (cambió el número de publicaciones), se descartan y la lista se mide de nuevo sin errores en la consola.

**writeScope:**

- crear: `app/Modules/Post/Tests/Browser/FeedScrollRestorationBrowserTest.php`
- modificar: `resources/js/modules/home/layouts/HomeLayout.tsx`
- modificar: `resources/js/shared/components/VirtualInfiniteList.tsx`

**validateCommand:**

```bash
npm run types && npx eslint resources/js/modules/home/layouts/HomeLayout.tsx resources/js/shared/components/VirtualInfiniteList.tsx && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/FeedScrollRestorationBrowserTest.php
```

### TASK-002: Regla única de acceso a las publicaciones

Renombrar el scope `Post::visibleInFeedOf()` a `visibleTo()`, porque deja de ser solo del inicio, y añadir `Post::canSeePostsOf(User $viewer, User $author): bool` e `isVisibleTo(User $viewer): bool`. Los tres usan el mismo método privado que devuelve los autores visibles: la propia persona y sus amigos aceptados con la cuenta activa. `PostPolicy` no cambia: sigue siendo solo del panel. Después, `composer ide-helper` y Pint.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] El autor y un amigo aceptado ven la publicación; un desconocido, una solicitud pendiente en cualquier sentido y un antiguo amigo no.
- [ ] `HomeController` da el mismo resultado y el mismo número de consultas que antes.
- [ ] Borde: la publicación de un amigo suspendido no es visible con ninguno de los tres métodos.

**writeScope:**

- modificar: `app/Modules/Post/Models/Post.php`
- modificar: `app/Modules/Home/Controllers/HomeController.php`
- modificar: `app/Modules/Post/Tests/Models/PostFeedScopeTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Models/PostFeedScopeTest.php app/Modules/Post/Tests/Queries/HomeFeedTest.php
```

### TASK-003: Llegar de un comentario a su publicación

Añadir `Comment::rootPost(): ?Post`, que sube desde una respuesta por su comentario principal aunque esté eliminado, y `Comment::isVisibleTo(User $viewer): bool`, que delega en `Post::isVisibleTo()`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-002  

**Acceptance Criteria:**

- [ ] Un comentario y una respuesta devuelven la misma publicación.
- [ ] Una respuesta de un comentario eliminado con respuestas también la encuentra.
- [ ] Borde: si la publicación o el comentario principal ya no existen, `rootPost()` devuelve null e `isVisibleTo()` false.

**writeScope:**

- modificar: `app/Modules/Comment/Models/Comment.php`
- modificar: `app/Modules/Comment/Tests/Models/CommentModelTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Models/CommentModelTest.php
```

### TASK-004: Preparar las pruebas de me gusta para la regla de acceso

Las pruebas dan me gusta a publicaciones de desconocidos, que con la regla darán 404. Se crea la amistad (`createFriendship`) o se usa una publicación propia. El cambio vale antes y después de la regla, así que la prueba nunca queda en rojo.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Las pruebas pasan sin cambiar código de la aplicación.
- [ ] Cada caso conserva lo que comprobaba.
- [ ] Borde: los casos de invitado y de id inexistente siguen sin amistad.

**writeScope:**

- modificar: `app/Modules/Like/Tests/Crud/LikePostToggleTest.php`
- modificar: `app/Modules/Like/Tests/Crud/LikeCommentToggleTest.php`
- modificar: `app/Modules/Like/Tests/Security/LikeThrottleTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Like/Tests/Crud/LikePostToggleTest.php app/Modules/Like/Tests/Crud/LikeCommentToggleTest.php app/Modules/Like/Tests/Security/LikeThrottleTest.php
```

### TASK-005: Preparar las pruebas de publicar comentarios

Igual que la tarea anterior. Además, las comprobaciones de texto fijo en español pasan a comprobar el campo con error (`content`) o el tipo del aviso, para que la traducción no las rompa. El cambio vale antes y después de la regla, así que la prueba nunca queda en rojo.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Las pruebas pasan sin cambiar código de la aplicación.
- [ ] Ninguna de las tres compara un texto escrito a mano en español.
- [ ] Borde: el caso de más de 6 comentarios por minuto sigue dando 429.

**writeScope:**

- modificar: `app/Modules/Comment/Tests/Crud/CommentStoreTest.php`
- modificar: `app/Modules/Comment/Tests/Security/CommentSecurityAuditTest.php`
- modificar: `app/Modules/Comment/Tests/Security/CommentValidationHardeningTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Crud/CommentStoreTest.php app/Modules/Comment/Tests/Security/CommentSecurityAuditTest.php app/Modules/Comment/Tests/Security/CommentValidationHardeningTest.php
```

### TASK-006: Preparar las pruebas del registro de actividad y del perfil

Las pruebas del registro de actividad comentan y dan me gusta como desconocidos, y `PostListingTest` lista el perfil de un desconocido. En los tres archivos se crea la amistad. El cambio vale antes y después de la regla, así que la prueba nunca queda en rojo.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Las pruebas pasan sin cambiar código de la aplicación.
- [ ] El registro sigue comprobando el mismo autor y la misma publicación.
- [ ] Borde: el intento de me gusta de un invitado sigue sin registrarse.

**writeScope:**

- modificar: `app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php`
- modificar: `app/Modules/ActivityLog/Tests/Listeners/LikeActivitySubscriberTest.php`
- modificar: `app/Modules/Post/Tests/Queries/PostListingTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php app/Modules/ActivityLog/Tests/Listeners/LikeActivitySubscriberTest.php app/Modules/Post/Tests/Queries/PostListingTest.php
```

### TASK-007: Textos de la tarjeta de publicación

Catálogo `post/card` en los dos idiomas: autor eliminado, me gusta, comentarios, "Ver más", volver, menú, copiar enlace, errores y textos accesibles. La prueba de paridad recorre toda la carpeta `lang/*/post/`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Las dos lenguas tienen las mismas claves y los mismos marcadores.
- [ ] Los contadores usan formas de singular y plural.
- [ ] Borde: un texto vacío o una clave que falte en un idioma hace fallar la prueba.

**writeScope:**

- crear: `lang/en/post/card.php`
- crear: `lang/es/post/card.php`
- crear: `app/Modules/Post/Tests/Translations/PostTranslationKeysTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Translations/PostTranslationKeysTest.php
```

### TASK-008: Textos de los comentarios

Catálogo `comment/thread`: lista, orden, respuestas, campo para escribir, editar, eliminar, estados, errores, avisos del servidor (`messages`) y validación (`validation`). Los textos en español que ya existen se conservan.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Las dos lenguas tienen las mismas claves y los mismos marcadores.
- [ ] Incluye los textos de sin comentarios, cargando, error, editado y eliminado.
- [ ] Borde: un texto vacío o una clave que falte en un idioma hace fallar la prueba.

**writeScope:**

- crear: `lang/en/comment/thread.php`
- crear: `lang/es/comment/thread.php`
- crear: `app/Modules/Comment/Tests/Translations/CommentTranslationKeysTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Translations/CommentTranslationKeysTest.php
```

### TASK-009: Textos para crear una publicación

Catálogo `post/form` con el diálogo, el formulario, la imagen, la validación y los avisos del servidor. El botón para crear está en la cabecera de todas las páginas con `HomeLayout`, así que el grupo se añade a los que `HandleInertiaRequests` comparte siempre.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-007  

**Acceptance Criteria:**

- [ ] Cualquier página con `HomeLayout` recibe `post/form` en el idioma de la persona.
- [ ] La prueba de paridad de `lang/*/post/` cubre el catálogo nuevo.
- [ ] Borde: cambiar de idioma cambia el grupo en la petición siguiente.

**writeScope:**

- crear: `lang/en/post/form.php`
- crear: `lang/es/post/form.php`
- modificar: `app/Http/Middleware/HandleInertiaRequests.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Translations/PostTranslationKeysTest.php tests/Feature/Translation/FrontendTranslationsTest.php
```

### TASK-010: Textos del aviso de perfil oculto

Catálogo `profile/page` con el título, las tres descripciones aprobadas (sin relación, solicitud enviada y solicitud recibida), los botones del perfil propio y un cuarto texto neutro, "Sus publicaciones no están disponibles.", para un amigo cuya cuenta está suspendida.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] El título y las tres descripciones en español son exactamente los de SOC-111.
- [ ] Las dos lenguas tienen las mismas claves.
- [ ] Borde: el texto neutro no menciona ni da a entender una suspensión en ningún idioma.

**writeScope:**

- crear: `lang/en/profile/page.php`
- crear: `lang/es/profile/page.php`
- crear: `app/Modules/User/Tests/Translations/ProfileTranslationKeysTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/User/Tests/Translations/ProfileTranslationKeysTest.php
```

**Fase 2. Servidor: acceso, comentarios y notificaciones**

### TASK-011: Exigir acceso para dar me gusta

`LikeController` responde 404 antes de escribir nada si quien pide no ve la publicación o el comentario. El límite de peticiones y la respuesta JSON no cambian.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-003, TASK-004, TASK-006  

**Acceptance Criteria:**

- [ ] Un amigo puede dar y quitar me gusta en publicaciones, comentarios y respuestas.
- [ ] Un desconocido, una solicitud pendiente y un antiguo amigo reciben 404 y no se crea ningún me gusta ni evento.
- [ ] Borde: la respuesta sin acceso es igual a la de un id que no existe.

**writeScope:**

- crear: `app/Modules/Like/Tests/Security/LikeVisibilityTest.php`
- modificar: `app/Modules/Like/Controllers/LikeController.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Like/Tests app/Modules/ActivityLog/Tests/Listeners/LikeActivitySubscriberTest.php
```

### TASK-012: Exigir acceso para comentar y responder

`CommentController::store()` responde 404 si quien comenta no ve la publicación. Editar y eliminar no cambian: cada persona conserva el control de lo que escribió, aunque ya no sea amiga del autor.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-003, TASK-005, TASK-006  

**Acceptance Criteria:**

- [ ] Un amigo puede comentar y responder.
- [ ] Quien no tiene acceso recibe 404 al comentar y al responder, y no se crea comentario, evento ni notificación.
- [ ] Borde: un antiguo amigo todavía puede eliminar su propio comentario.

**writeScope:**

- crear: `app/Modules/Comment/Tests/Security/CommentVisibilityTest.php`
- modificar: `app/Modules/Comment/Controllers/CommentController.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Security/CommentVisibilityTest.php app/Modules/Comment/Tests/Crud app/Modules/Comment/Tests/Security app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php
```

### TASK-013: Cargar la foto de los autores de comentarios

`CommentThreadProps` precarga `user.media` en la misma lectura. La prueba de las páginas comprueba el id y el nombre del autor por separado, para que la foto se pueda añadir después.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] El número de consultas no depende de cuántos comentarios o autores hay.
- [ ] Los datos que recibe la interfaz no cambian todavía.
- [ ] Borde: un comentario eliminado sigue sin mostrar autor.

**writeScope:**

- modificar: `app/Modules/Comment/Props/CommentThreadProps.php`
- modificar: `app/Modules/Comment/Tests/Props/CommentThreadHostPagesTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Props/CommentThreadHostPagesTest.php app/Modules/Comment/Tests/Security/CommentQueryCountTest.php
```

### TASK-014: Enviar la foto del autor del comentario

`CommentResource` añade `user.profilePicture`, igual que `PostResource`. Es el error por el que hoy siempre sale la silueta gris.

**Type:** fix  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-013  

**Acceptance Criteria:**

- [ ] Un autor con foto la recibe en comentarios y respuestas.
- [ ] Nunca se envía el correo.
- [ ] Borde: sin foto el valor es una cadena vacía, y un comentario eliminado sigue con `user` en null.

**writeScope:**

- modificar: `app/Modules/Comment/Resources/CommentResource.php`
- modificar: `app/Modules/Comment/Tests/Resources/CommentResourceTest.php`
- modificar: `app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Resources/CommentResourceTest.php app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php
```

### TASK-015: Comentarios de la vista con Inertia::scroll y orden

Clase nueva `PostCommentsProps`, creada junto a la antigua para no romper el diálogo mientras existe. Expone `comments` (`Inertia::scroll` con cursor `comments_cursor`, 10 por página), `replies` (opcional, con `replies_comment` y `replies_cursor`, de la más antigua a la más nueva) y `commentSort`. El orden sale de `?sort=` con el enum `CommentSort` (`newest` por defecto y `oldest`). Se conserva el límite de 60 lecturas por minuto y persona. La clase antigua se borra en la limpieza, así que aquí se trasladan sus casos de prueba.

**Type:** feature  
**Effort:** L  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-003, TASK-014  

**Acceptance Criteria:**

- [ ] Las páginas no repiten ni saltan comentarios en ninguno de los dos órdenes, y las consultas son constantes.
- [ ] `replies` solo se lee si se pide y solo acepta comentarios de esta publicación; otro id da 404.
- [ ] Borde: un `sort` desconocido usa `newest`, y la lectura 61 del minuto da 429.

**writeScope:**

- crear: `app/Modules/Comment/Props/PostCommentsProps.php`
- crear: `app/Modules/Comment/Enums/CommentSort.php`
- crear: `app/Modules/Comment/Tests/Props/PostCommentsPropsTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Props/PostCommentsPropsTest.php
```

### TASK-016: Comentario enlazado, fijado arriba

`PostCommentsProps` añade `linkedComment` a partir de `?comment=<id>`: el comentario principal y, si el id es de una respuesta, también esa respuesta. El principal se excluye de `comments` para no repetirlo.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-015  

**Acceptance Criteria:**

- [ ] Un comentario fuera de la primera página llega en `linkedComment` y no aparece en ninguna página de la lista.
- [ ] El id de una respuesta devuelve su comentario principal y la respuesta, aunque el principal esté eliminado.
- [ ] Borde: un id eliminado, inexistente, no numérico o de otra publicación da `linkedComment` null y la vista se abre con normalidad.

**writeScope:**

- crear: `app/Modules/Comment/Tests/Props/LinkedCommentPropsTest.php`
- modificar: `app/Modules/Comment/Props/PostCommentsProps.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Props/LinkedCommentPropsTest.php app/Modules/Comment/Tests/Props/PostCommentsPropsTest.php
```

### TASK-017: La página de la publicación exige acceso y trae los comentarios

`PostController::show()` responde 404 si quien mira no ve la publicación, usa `PostCommentsProps` y registra `post/card` y `comment/thread`. `post` pasa a ser una closure, para poder pedir solo sus contadores.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-007, TASK-008, TASK-016  

**Acceptance Criteria:**

- [ ] El autor y un amigo reciben la publicación y la primera página de comentarios en la misma respuesta.
- [ ] Una recarga parcial de `post` no lee los comentarios.
- [ ] Borde: sin acceso la respuesta es 404, igual que con un id que no existe, y un invitado va al inicio de sesión.

**writeScope:**

- modificar: `app/Modules/Post/Controllers/PostController.php`
- modificar: `app/Modules/Post/Tests/Crud/PostShowTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Crud/PostShowTest.php
```

### TASK-018: Pasar las pruebas de lectura a la página de la publicación

`CommentQueryCountTest` y `CommentThrottleTest` leen los comentarios desde el inicio, que dejará de exponerlos. Pasan a `posts.show` con las mismas comprobaciones.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-012, TASK-017  

**Acceptance Criteria:**

- [ ] Se conservan todos los casos de consultas constantes y de límite.
- [ ] Ninguna de las dos usa ya el inicio ni `CommentThreadProps`.
- [ ] Borde: el límite de lectura y el de publicar siguen separados.

**writeScope:**

- modificar: `app/Modules/Comment/Tests/Security/CommentQueryCountTest.php`
- modificar: `app/Modules/Comment/Tests/Security/CommentThrottleTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Security/CommentQueryCountTest.php app/Modules/Comment/Tests/Security/CommentThrottleTest.php
```

### TASK-019: Validación traducida al publicar un comentario

`CommentStoreRequest` lee sus mensajes de `comment/thread.validation` con `TranslatedText::of()`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-005, TASK-008  

**Acceptance Criteria:**

- [ ] El mensaje sale en el idioma de la persona.
- [ ] La prueba compara con la clave, no con un texto copiado.
- [ ] Borde: un contenido de solo espacios o caracteres de control sigue siendo rechazado.

**writeScope:**

- modificar: `app/Modules/Comment/Requests/CommentStoreRequest.php`
- modificar: `app/Modules/Comment/Tests/Requests/CommentStoreRequestTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Requests/CommentStoreRequestTest.php
```

### TASK-020: Validación traducida al editar un comentario

Lo mismo para `CommentUpdateRequest`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-008  

**Acceptance Criteria:**

- [ ] El mensaje sale en el idioma de la persona.
- [ ] La prueba compara con la clave, no con un texto copiado.
- [ ] Borde: 1001 caracteres se rechazan y 1000 se aceptan.

**writeScope:**

- modificar: `app/Modules/Comment/Requests/CommentUpdateRequest.php`
- modificar: `app/Modules/Comment/Tests/Requests/CommentUpdateRequestTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Requests/CommentUpdateRequestTest.php
```

### TASK-021: Devolver el comentario recién publicado

Al publicar, `store()` envía en el flash el aviso traducido y `comment`, serializado con `CommentResource`. Así la interfaz lo añade a la lista sin volver a la primera página.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-012, TASK-014, TASK-019  

**Acceptance Criteria:**

- [ ] El flash incluye el comentario con autor, foto y `isMine` en true.
- [ ] Una respuesta a otra respuesta incluye a quién menciona.
- [ ] Borde: si la validación falla no hay `comment` en el flash.

**writeScope:**

- modificar: `app/Modules/Comment/Controllers/CommentController.php`
- modificar: `app/Modules/Comment/Tests/Crud/CommentStoreTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Crud/CommentStoreTest.php
```

### TASK-022: Avisos traducidos al editar y eliminar

`update()` y `destroy()` leen sus avisos de `comment/thread.messages`. `destroy()` añade al flash si el comentario se borró del todo o quedó como eliminado con respuestas.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-021  

**Acceptance Criteria:**

- [ ] Los avisos salen en el idioma de la persona.
- [ ] El flash distingue el borrado definitivo del comentario eliminado que conserva respuestas.
- [ ] Borde: otra persona sigue recibiendo 403 y nada cambia.

**writeScope:**

- modificar: `app/Modules/Comment/Controllers/CommentController.php`
- modificar: `app/Modules/Comment/Tests/Crud/CommentUpdateTest.php`
- modificar: `app/Modules/Comment/Tests/Crud/CommentDestroyTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Crud/CommentUpdateTest.php app/Modules/Comment/Tests/Crud/CommentDestroyTest.php
```

### TASK-023: Validación traducida al crear una publicación

`PostRequest` lee sus mensajes de `post/form.validation`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-009  

**Acceptance Criteria:**

- [ ] Los cuatro mensajes salen en el idioma de la persona.
- [ ] Las reglas no cambian: mínimo 10 caracteres y 5 MB.
- [ ] Borde: un tipo de archivo no permitido muestra el mensaje traducido.

**writeScope:**

- modificar: `app/Modules/Post/Requests/PostRequest.php`
- modificar: `app/Modules/Post/Tests/Requests/PostRequestTest.php`
- modificar: `app/Modules/Post/Tests/Crud/PostStoreTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Requests/PostRequestTest.php app/Modules/Post/Tests/Crud/PostStoreTest.php
```

### TASK-024: Publicar lleva a la publicación nueva y tiene límite

`store()` traduce sus avisos y su acción apunta a `posts.show`; hoy apunta al perfil. Se añade `throttle:10,1,posts.store`: es la única ruta de escritura de estos módulos sin límite, y `docs/architecture/backend.md` lo pide.

**Type:** fix  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-017, TASK-023  

**Acceptance Criteria:**

- [ ] La acción del aviso apunta a la publicación creada.
- [ ] Los avisos, también el de fallo al subir la imagen, salen en el idioma de la persona.
- [ ] Borde: la publicación 11 en un minuto da 429 y no se guarda.

**writeScope:**

- modificar: `app/Modules/Post/Controllers/PostController.php`
- modificar: `app/Modules/Post/routes/routes.php`
- modificar: `app/Modules/Post/Tests/Crud/PostStoreTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Crud/PostStoreTest.php
```

### TASK-025: Pedir los datos al día de una publicación abierta

Clase `RefreshedPostProps` con el prop opcional `refreshedPost`, que se pide con `?refreshed_post=<id>`. Devuelve la publicación con sus contadores, o null si ya no existe o ya no se puede ver. Al volver al inicio, la página sale del historial con contadores viejos; con esto se actualiza una sola tarjeta sin perder la posición.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-002  

**Acceptance Criteria:**

- [ ] Solo se lee si se pide y usa un número fijo de consultas.
- [ ] Devuelve los contadores y el me gusta actuales.
- [ ] Borde: un id inexistente, no numérico o sin acceso devuelve null, no un error.

**writeScope:**

- crear: `app/Modules/Post/Props/RefreshedPostProps.php`
- crear: `app/Modules/Post/Tests/Props/RefreshedPostPropsTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Post/Tests/Props/RefreshedPostPropsTest.php
```

### TASK-026: El inicio comparte los textos y la publicación al día

`HomeController` registra `post/card` y `comment/thread` y añade `RefreshedPostProps`. Conserva `CommentThreadProps` hasta la limpieza.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-007, TASK-008, TASK-025  

**Acceptance Criteria:**

- [ ] El inicio recibe los dos grupos en el idioma de la persona.
- [ ] Una recarga parcial de `refreshedPost` no vuelve a leer la lista.
- [ ] Borde: una visita normal no incluye `refreshedPost`.

**writeScope:**

- modificar: `app/Modules/Home/Controllers/HomeController.php`
- modificar: `app/Modules/Home/Tests/Queries/HomePageTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Home/Tests/Queries/HomePageTest.php
```

### TASK-027: El perfil solo envía publicaciones a quien puede verlas

`ProfileController::show()` aplica `Post::visibleTo()` y envía `canSeePosts`, calculado con `Post::canSeePostsOf()`. Las dos acciones registran `post/card`, `comment/thread` y `profile/page`, y añaden `RefreshedPostProps`.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-006, TASK-007, TASK-008, TASK-010, TASK-025  

**Acceptance Criteria:**

- [ ] El propio perfil y el de un amigo reciben sus publicaciones y `canSeePosts` en true.
- [ ] Sin amistad, `posts` llega vacío y `canSeePosts` en false; nombre, fotos y contadores de amigos siguen llegando.
- [ ] Borde: el perfil de un amigo suspendido llega sin publicaciones y con `canSeePosts` en false.

**writeScope:**

- crear: `app/Modules/User/Tests/Crud/ProfilePostVisibilityTest.php`
- modificar: `app/Modules/User/Profile/Controllers/ProfileController.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/User/Tests/Crud/ProfilePostVisibilityTest.php app/Modules/Post/Tests/Queries/PostListingTest.php app/Modules/Friendship/Tests/Props/ProfileFriendshipPropsTest.php
```

### TASK-028: Guardar la respuesta en su notificación

`RepliedToCommentNotification` guarda también `target.replyId`. La propiedad es opcional y tiene null como valor por defecto fuera del constructor, para que un trabajo que ya esté en la cola al desplegar se procese bien.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Una respuesta nueva guarda el comentario principal y el id de la respuesta.
- [ ] El aviso en tiempo real lleva el mismo destino.
- [ ] Borde: un trabajo serializado sin `replyId` se envía con null y sin error.

**writeScope:**

- modificar: `app/Modules/Notification/Notifications/RepliedToCommentNotification.php`
- modificar: `app/Modules/Notification/Listeners/CommentNotificationSubscriber.php`
- modificar: `app/Modules/Notification/Tests/Notifications/CommentNotificationsTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Notification/Tests/Notifications/CommentNotificationsTest.php app/Modules/Notification/Tests/Listeners/CommentNotificationSubscriberTest.php
```

### TASK-029: Exponer la respuesta en el centro de notificaciones

`NotificationResource` incluye `replyId` en el destino solo cuando es un entero, así las demás notificaciones conservan su forma.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-028  

**Acceptance Criteria:**

- [ ] Una respuesta nueva llega con `replyId`.
- [ ] Las de amistad, me gusta y comentario no cambian.
- [ ] Borde: un valor que no sea entero se descarta.

**writeScope:**

- modificar: `app/Modules/Notification/Resources/NotificationResource.php`
- modificar: `app/Modules/Notification/Tests/Resources/NotificationResourceTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Notification/Tests/Resources/NotificationResourceTest.php app/Modules/Notification/Tests/Notifications app/Modules/Notification/Tests/Controllers
```

**Fase 3. Interfaz: comentarios**

### TASK-030: Foto y nombre que llevan al perfil

Componente compartido `UserProfileLink` con la foto y el nombre, para publicaciones y comentarios. Usa la ruta `profile.show` de Wayfinder.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-007  

**Acceptance Criteria:**

- [ ] La foto y el nombre llevan al perfil con el ratón y con el teclado.
- [ ] Un lector de pantalla anuncia un solo enlace con el nombre, no dos iguales.
- [ ] Borde: un autor eliminado sale como texto, sin enlace.

**writeScope:**

- crear: `resources/js/shared/components/UserProfileLink.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/components/UserProfileLink.tsx && npx eslint resources/js/shared/components/UserProfileLink.tsx && npm run types
```

### TASK-031: Me gusta traducido y siempre al día

`useLikeToggle` devuelve un código de error (`throttled` o `failed`) que cada botón traduce, y se sincroniza cuando llegan valores nuevos del servidor; hoy solo lee los iniciales. Los dos botones pasan al diseño compacto aprobado.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-017, TASK-026, TASK-027  

**Acceptance Criteria:**

- [ ] El número y el corazón cambian al instante y se corrigen con la respuesta del servidor.
- [ ] Si llegan contadores nuevos mientras no hay petición en curso, el botón los muestra.
- [ ] Borde: un 429 y un fallo de red dejan el estado anterior y muestran su mensaje traducido.

**writeScope:**

- modificar: `resources/js/shared/hooks/useLikeToggle.ts`
- modificar: `resources/js/modules/post/components/PostLikeButton.tsx`
- modificar: `resources/js/modules/comment/components/CommentLikeButton.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/hooks/useLikeToggle.ts resources/js/modules/post/components/PostLikeButton.tsx resources/js/modules/comment/components/CommentLikeButton.tsx && npx eslint resources/js/shared/hooks/useLikeToggle.ts resources/js/modules/post/components/PostLikeButton.tsx resources/js/modules/comment/components/CommentLikeButton.tsx && npm run types
```

### TASK-032: Actualizar la lista de comentarios sin recargarla

Funciones puras en `utils/commentList.ts` para añadir, editar, eliminar y sumar respuestas, y el hook `usePostComments`, que las aplica con `router.replaceProp`. El tipo `Comment` gana la foto del autor, el orden y el comentario enlazado.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-016, TASK-022  

**Acceptance Criteria:**

- [ ] Añadir respeta el orden: arriba en `newest`; en `oldest`, al final si ya se cargó todo.
- [ ] Editar y eliminar conservan las páginas cargadas y la posición.
- [ ] Borde: un comentario que llega dos veces no se repite, y uno eliminado con respuestas queda como eliminado.

**writeScope:**

- crear: `resources/js/modules/comment/utils/commentList.ts`
- crear: `resources/js/modules/comment/hooks/usePostComments.ts`
- modificar: `resources/js/modules/comment/types/comment.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/utils/commentList.ts resources/js/modules/comment/hooks/usePostComments.ts resources/js/modules/comment/types/comment.ts && npx eslint resources/js/modules/comment/utils/commentList.ts resources/js/modules/comment/hooks/usePostComments.ts resources/js/modules/comment/types/comment.ts && npm run types
```

### TASK-033: Cargar las respuestas bajo demanda

Hook `useCommentReplies(commentId)`: pide `replies` con una recarga parcial, guarda las páginas en el componente y permite cargar más, reintentar y añadir la respuesta recién publicada. Sustituye a `useCommentPaginated`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-032  

**Acceptance Criteria:**

- [ ] Las respuestas van de la más antigua a la más nueva, 10 por carga.
- [ ] Abrir dos hilos seguidos no mezcla sus respuestas ni cancela la primera carga.
- [ ] Borde: si falla la carga queda lo ya cargado y se puede reintentar.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/useCommentReplies.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/useCommentReplies.ts && npx eslint resources/js/modules/comment/hooks/useCommentReplies.ts && npm run types
```

### TASK-034: Un solo campo para comentar, responder y editar

`CommentComposer` en el mismo lugar, sin diálogo. Crece con el texto, muestra el contador, publica con Ctrl o Cmd + Enter y cancela con Escape. `CharacterCounter` acepta el texto traducido. Pide solo `post`, así los contadores se actualizan sin recargar la lista.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-031, TASK-032  

**Acceptance Criteria:**

- [ ] Sirve para comentar, responder y editar, y el foco vuelve al botón que lo abrió al cancelar.
- [ ] No se puede enviar vacío, por encima de 1000 caracteres ni dos veces seguidas.
- [ ] Borde: con un 429, un error de validación o un fallo de red el texto escrito no se pierde.

**writeScope:**

- crear: `resources/js/modules/comment/components/forms/CommentComposer.tsx`
- modificar: `resources/js/shared/components/form/CharacterCounter.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/forms/CommentComposer.tsx resources/js/shared/components/form/CharacterCounter.tsx && npx eslint resources/js/modules/comment/components/forms/CommentComposer.tsx resources/js/shared/components/form/CharacterCounter.tsx && npm run types
```

### TASK-035: Tarjeta de comentario

`CommentCard` con el diseño A: foto real, nombre con enlace, fecha, "editado", mención con enlace al perfil, texto con sus saltos de línea y acciones compactas. `CommentCardMenu` reúne copiar enlace, editar y eliminar; editar cambia el texto por el campo en el mismo lugar. El diálogo de eliminar se conserva y se traduce.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-030, TASK-034  

**Acceptance Criteria:**

- [ ] Copiar enlace está en todos los comentarios; editar y eliminar, solo en los propios.
- [ ] El enlace copiado abre la vista con ese comentario fijado.
- [ ] Borde: un comentario eliminado con respuestas muestra solo su aviso, sin autor ni acciones, y copiar sin permiso del navegador muestra un error.

**writeScope:**

- crear: `resources/js/modules/comment/components/CommentCard.tsx`
- crear: `resources/js/modules/comment/components/CommentCardMenu.tsx`
- modificar: `resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentCardMenu.tsx resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx && npx eslint resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentCardMenu.tsx resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx && npm run types
```

### TASK-036: Respuestas unidas por una línea

`CommentReplies` dibuja las respuestas bajo su comentario con la línea del diseño, "Ver más respuestas" y el campo para responder. Se traducen los estados de carga y error de `CommentLoadStates`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-033, TASK-035  

**Acceptance Criteria:**

- [ ] Varios hilos pueden estar abiertos a la vez; hoy abrir uno cierra el otro.
- [ ] Al responder, la respuesta nueva se ve sin recargar y el contador sube.
- [ ] Borde: el error de carga ofrece reintentar y no oculta las respuestas ya cargadas.

**writeScope:**

- crear: `resources/js/modules/comment/components/CommentReplies.tsx`
- modificar: `resources/js/modules/comment/components/CommentCard.tsx`
- modificar: `resources/js/modules/comment/components/CommentLoadStates.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/CommentReplies.tsx resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentLoadStates.tsx && npx eslint resources/js/modules/comment/components/CommentReplies.tsx resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentLoadStates.tsx && npm run types
```

### TASK-037: Lista de comentarios con carga al bajar

`CommentThread` une el campo, la lista con `<InfiniteScroll onlyNext preserveUrl>` y sus estados, y se exporta desde el índice del módulo. `InfiniteScroll` no ofrece un aviso de error, así que el fallo se detecta al terminar una carga que no avanzó y se ofrece reintentar con `fetchNext`.

**Type:** feature  
**Effort:** L  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-036  

**Acceptance Criteria:**

- [ ] Al bajar se cargan más comentarios sin repetir ninguno, y la dirección no cambia.
- [ ] Se ven los estados sin comentarios, cargando, fin de la lista y error.
- [ ] Borde: un 429 al bajar no abre el diálogo de error de Inertia ni repite la petición sin fin.

**writeScope:**

- crear: `resources/js/modules/comment/components/CommentThread.tsx`
- modificar: `resources/js/modules/comment/index.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/index.ts && npx eslint resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/index.ts && npm run types
```

### TASK-038: Elegir el orden de los comentarios

Selector "Más recientes / Más antiguos" sobre la lista. Cambia `?sort=` con `replace`, pide solo `comments` y `commentSort` y reinicia la lista, así el botón de volver no pasa por cada cambio.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-037  

**Acceptance Criteria:**

- [ ] El orden se mantiene al recargar la página y al compartir la dirección.
- [ ] Mientras carga, la lista muestra su estado y el selector no admite otro cambio.
- [ ] Borde: con uno o ningún comentario el selector no aparece.

**writeScope:**

- crear: `resources/js/modules/comment/components/CommentSortSelect.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/CommentSortSelect.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/CommentSortSelect.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-039: Mostrar el comentario enlazado

`LinkedComment` muestra arriba el comentario de `linkedComment`, resaltado y con su hilo abierto. Si el enlace es de una respuesta, se resalta la respuesta. Recibe el foco y el resaltado respeta la preferencia de menos movimiento.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-038  

**Acceptance Criteria:**

- [ ] Un comentario antiguo se ve sin bajar y no se repite en la lista.
- [ ] Editar o eliminar el comentario fijado se refleja en el mismo lugar.
- [ ] Borde: si ya no existe, un aviso breve lo dice y la lista se muestra completa.

**writeScope:**

- crear: `resources/js/modules/comment/components/LinkedComment.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

**Fase 4. Interfaz: publicación, inicio y perfil**

### TASK-040: Vista de la publicación

`post/Show` muestra la publicación y `CommentThread` en una sola columna, con título de página. En esta tarea la tarjeta es todavía la antigua, para que los comentarios nunca dejen de ser accesibles.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-038, TASK-039  

**Acceptance Criteria:**

- [ ] La publicación y los comentarios se ven con una sola barra de desplazamiento.
- [ ] El contador de la publicación cambia al comentar, responder y eliminar.
- [ ] Borde: una publicación sin comentarios muestra el campo y el estado vacío.

**writeScope:**

- modificar: `resources/js/modules/post/Show.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/Show.tsx && npx eslint resources/js/modules/post/Show.tsx && npm run types
```

### TASK-041: Tarjeta de publicación compacta

`PostCard` pasa al diseño A con dos modos: resumen en el inicio y el perfil, y completo en la vista. `PostText` conserva los saltos de línea y recorta los textos largos con "Ver más". `PostCardMenu` copia el enlace. El botón de comentarios lleva a la vista, y las imágenes se cargan al acercarse.

**Type:** feature  
**Effort:** L  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-030, TASK-031, TASK-040  

**Acceptance Criteria:**

- [ ] No quedan "agregó una publicación", contadores repetidos ni el diálogo.
- [ ] "Ver más" aparece solo si el texto se recorta y lleva a la vista; en la vista se ve entero.
- [ ] Borde: sin imagen, con la imagen rota y con el autor eliminado la tarjeta se ve bien.

**writeScope:**

- crear: `resources/js/modules/post/components/PostText.tsx`
- crear: `resources/js/modules/post/components/PostCardMenu.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/PostText.tsx resources/js/modules/post/components/PostCardMenu.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/PostText.tsx resources/js/modules/post/components/PostCardMenu.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-042: Botón para volver

Hook `useOpenedPost`: guarda en `sessionStorage` la publicación que se abrió desde una tarjeta. Si coincide con la vista, "Volver" usa el historial y recupera la posición; si se llegó por un enlace, lleva al inicio.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-001, TASK-041  

**Acceptance Criteria:**

- [ ] Desde el inicio y desde un perfil se vuelve a la página y posición de origen.
- [ ] Cambiar el orden o comentar no añade pasos al volver.
- [ ] Borde: al abrir la vista desde una notificación o en una pestaña nueva, "Volver" lleva al inicio.

**writeScope:**

- crear: `resources/js/modules/post/hooks/useOpenedPost.ts`
- modificar: `resources/js/modules/post/Show.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/hooks/useOpenedPost.ts resources/js/modules/post/Show.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/hooks/useOpenedPost.ts resources/js/modules/post/Show.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-043: Contadores al día al volver

Hook `useRefreshOpenedPost`: al volver al inicio o al perfil pide `refreshedPost` y reemplaza solo esa publicación con `router.replaceProp`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-026, TASK-027, TASK-042  

**Acceptance Criteria:**

- [ ] Los me gusta y comentarios hechos en la vista se ven al volver, sin saltos en la lista.
- [ ] Si no se abrió ninguna publicación no hay petición extra.
- [ ] Borde: si la publicación ya no existe o ya no se puede ver, desaparece de la lista; si la petición falla, la lista queda como estaba.

**writeScope:**

- crear: `resources/js/modules/post/hooks/useRefreshOpenedPost.ts`
- modificar: `resources/js/modules/home/Home.tsx`
- modificar: `resources/js/modules/profile/Profile.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/hooks/useRefreshOpenedPost.ts resources/js/modules/home/Home.tsx resources/js/modules/profile/Profile.tsx && npx eslint resources/js/modules/post/hooks/useRefreshOpenedPost.ts resources/js/modules/home/Home.tsx resources/js/modules/profile/Profile.tsx && npm run types
```

### TASK-044: Aviso de contenido oculto en el perfil

`ProfileHiddenContent` con el aviso centrado aprobado: candado, título y la descripción según la amistad. El botón de amistad sigue bajo el nombre. Se traducen los textos de `Profile.tsx`.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-043  

**Acceptance Criteria:**

- [ ] Sale en lugar de las publicaciones cuando `canSeePosts` es false, con la descripción que corresponde.
- [ ] En el perfil propio y en el de un amigo no aparece.
- [ ] Borde: con un amigo suspendido muestra el texto neutro.

**writeScope:**

- crear: `resources/js/modules/profile/components/ProfileHiddenContent.tsx`
- modificar: `resources/js/modules/profile/Profile.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/profile/components/ProfileHiddenContent.tsx resources/js/modules/profile/Profile.tsx && npx eslint resources/js/modules/profile/components/ProfileHiddenContent.tsx resources/js/modules/profile/Profile.tsx && npm run types
```

### TASK-045: El perfil cambia al momento con la amistad

Al aceptar o eliminar desde el botón, y cuando llega el aviso en tiempo real, se recargan también `canSeePosts` y `posts`, reiniciando la lista. Hoy `Profile.tsx` y `reloadFriendshipDependentProps` solo recargan los datos de amistad.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-044  

**Acceptance Criteria:**

- [ ] Al aceptar una solicitud aparecen las publicaciones, y al eliminar al amigo vuelve el aviso, sin recargar a mano.
- [ ] Si la otra persona acepta mientras miras su perfil, aparecen sus publicaciones.
- [ ] Borde: enviar o cancelar una solicitud cambia la descripción y no pide de más.

**writeScope:**

- modificar: `resources/js/modules/profile/Profile.tsx`
- modificar: `resources/js/modules/friendship/utils/reloadFriendshipDependentProps.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/profile/Profile.tsx resources/js/modules/friendship/utils/reloadFriendshipDependentProps.ts && npx eslint resources/js/modules/profile/Profile.tsx resources/js/modules/friendship/utils/reloadFriendshipDependentProps.ts && npm run types
```

### TASK-046: Las notificaciones llevan al comentario exacto

`getNotificationLink` usa `?comment=<replyId o commentId>`. El tipo del destino gana `replyId` opcional, y la comparación del almacén de notificaciones también lo tiene en cuenta.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-029, TASK-040  

**Acceptance Criteria:**

- [ ] Un comentario, una respuesta y un me gusta en un comentario abren la vista con lo suyo fijado.
- [ ] Las notificaciones de amistad y de me gusta en una publicación no cambian de destino.
- [ ] Borde: una notificación antigua, sin `replyId`, abre el hilo del comentario principal.

**writeScope:**

- modificar: `resources/js/modules/notification/utils/notificationUrl.ts`
- modificar: `resources/js/modules/notification/types/notification.ts`
- modificar: `resources/js/modules/notification/stores/notificationStore.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/notification/utils/notificationUrl.ts resources/js/modules/notification/types/notification.ts resources/js/modules/notification/stores/notificationStore.ts && npx eslint resources/js/modules/notification/utils/notificationUrl.ts resources/js/modules/notification/types/notification.ts resources/js/modules/notification/stores/notificationStore.ts && npm run types
```

### TASK-047: Crear una publicación: textos y botón accesible

`PostDialog`, `PostForm` y `HomePostHeader` leen `post/form`. El icono para crear pasa a ser un botón de verdad; hoy es un dibujo que el teclado no alcanza.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-009  

**Acceptance Criteria:**

- [ ] El diálogo y el formulario salen en el idioma de la persona.
- [ ] El botón se alcanza con el teclado y un lector de pantalla lo anuncia.
- [ ] Borde: con un error de validación el diálogo sigue abierto con el texto escrito.

**writeScope:**

- modificar: `resources/js/modules/post/components/PostDialog.tsx`
- modificar: `resources/js/modules/post/components/forms/PostForm.tsx`
- modificar: `resources/js/modules/home/components/header/HomePostHeader.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/PostDialog.tsx resources/js/modules/post/components/forms/PostForm.tsx resources/js/modules/home/components/header/HomePostHeader.tsx && npx eslint resources/js/modules/post/components/PostDialog.tsx resources/js/modules/post/components/forms/PostForm.tsx resources/js/modules/home/components/header/HomePostHeader.tsx && npm run types
```

### TASK-048: Crear una publicación: elegir la imagen

`PostImageCard` lee `post/form`, se puede usar con Enter y Espacio, y solo ofrece los tipos que acepta el servidor (png, jpg y webp).

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] Se puede elegir, cambiar y quitar la imagen solo con el teclado.
- [ ] Los textos salen en el idioma de la persona.
- [ ] Borde: un archivo arrastrado de otro tipo muestra el error traducido del servidor.

**writeScope:**

- modificar: `resources/js/modules/post/components/forms/PostImageCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/forms/PostImageCard.tsx && npx eslint resources/js/modules/post/components/forms/PostImageCard.tsx && npm run types
```

### TASK-049: Mostrar el botón "Ver publicación" del aviso

El servidor ya envía una acción con el aviso de publicación creada, pero `FlashToaster` no la muestra. Se añade como botón, solo para direcciones de la propia aplicación.

**Type:** fix  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-024  

**Acceptance Criteria:**

- [ ] Al publicar, el aviso muestra "Ver publicación" y abre la publicación nueva.
- [ ] Los avisos sin acción se ven igual que antes.
- [ ] Borde: una acción incompleta o hacia otro sitio se ignora y el mensaje se muestra.

**writeScope:**

- modificar: `resources/js/shared/components/FlashToaster.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/components/FlashToaster.tsx && npx eslint resources/js/shared/components/FlashToaster.tsx && npm run types
```

**Fase 5. Limpieza**

### TASK-050: El inicio y el perfil dejan de exponer comentarios

Se quita `CommentThreadProps` de los dos controladores. `CommentThreadHostPagesTest` comprobaba que esas páginas sí los entregaban, así que se elimina: sus casos ya viven en las pruebas de la página de la publicación. Aprobar este plan aprueba esa eliminación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-018, TASK-041  

**Acceptance Criteria:**

- [ ] Pedir `comments` o `replies` al inicio o al perfil no devuelve nada.
- [ ] Las pruebas del inicio y del perfil siguen pasando.
- [ ] Borde: un `comments_post` de una publicación ajena en el inicio no revela ningún comentario.

**writeScope:**

- modificar: `app/Modules/Home/Controllers/HomeController.php`
- modificar: `app/Modules/User/Profile/Controllers/ProfileController.php`
- eliminar: `app/Modules/Comment/Tests/Props/CommentThreadHostPagesTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact app/Modules/Home/Tests/Queries/HomePageTest.php app/Modules/Post/Tests/Queries app/Modules/User/Tests/Crud/ProfilePostVisibilityTest.php
```

### TASK-051: Eliminar CommentThreadProps

Se borra la clase antigua con su prueba. Antes se comprueba, caso por caso, que `PostCommentsPropsTest` y `LinkedCommentPropsTest` cubren lo mismo. Aprobar este plan aprueba esa eliminación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-050  

**Acceptance Criteria:**

- [ ] No queda ninguna referencia a `CommentThreadProps` en `app`, `tests` ni `resources`.
- [ ] La lista de casos antiguos y su equivalente queda en el resumen de la tarea.
- [ ] Borde: si falta un caso, se traslada antes de borrar.

**writeScope:**

- eliminar: `app/Modules/Comment/Props/CommentThreadProps.php`
- eliminar: `app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php`

**validateCommand:**

```bash
! grep -rn CommentThreadProps app tests resources/js && composer phpstan && php artisan test --compact app/Modules/Comment/Tests/Props
```

### TASK-052: Eliminar el diálogo de comentarios

Se borran `CommentDialog` y `CommentList`, y el índice deja de exportar el diálogo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-041  

**Acceptance Criteria:**

- [ ] No queda ninguna importación de los dos archivos.
- [ ] `npm run types` y ESLint pasan.
- [ ] Borde: el índice sigue exportando `CommentThread`.

**writeScope:**

- modificar: `resources/js/modules/comment/index.ts`
- eliminar: `resources/js/modules/comment/components/dialog/CommentDialog.tsx`
- eliminar: `resources/js/modules/comment/components/CommentList.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/index.ts && npx eslint resources/js/modules/comment/index.ts && npm run types
```

### TASK-053: Eliminar la tarjeta de comentario antigua

Se borran `CommentItem`, `CommentRepliesList` y `CommentActionsMenu`, que ya solo se usaban entre sí.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-052  

**Acceptance Criteria:**

- [ ] No queda ninguna importación de los tres archivos.
- [ ] `npm run types` pasa.
- [ ] Borde: el diálogo de eliminar se conserva, porque lo usa la tarjeta nueva.

**writeScope:**

- eliminar: `resources/js/modules/comment/components/CommentItem.tsx`
- eliminar: `resources/js/modules/comment/components/CommentRepliesList.tsx`
- eliminar: `resources/js/modules/comment/components/CommentActionsMenu.tsx`

**validateCommand:**

```bash
npm run types && npx eslint resources/js/modules/comment/
```

### TASK-054: Eliminar los formularios en diálogo

Se borran `CommentInputDialog`, `CommentEditDialog` y `CommentForm`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-053  

**Acceptance Criteria:**

- [ ] No queda ninguna importación de los tres archivos.
- [ ] `npm run types` pasa.
- [ ] Borde: comentar, responder y editar siguen funcionando con el campo nuevo.

**writeScope:**

- eliminar: `resources/js/modules/comment/components/dialog/CommentInputDialog.tsx`
- eliminar: `resources/js/modules/comment/components/dialog/CommentEditDialog.tsx`
- eliminar: `resources/js/modules/comment/components/forms/CommentForm.tsx`

**validateCommand:**

```bash
npm run types && npx eslint resources/js/modules/comment/
```

### TASK-055: Eliminar los hooks del diálogo

Se borran `useCommentPaginated` y `useCommentScrollAreaViewport`, y los tipos que solo usaban ellos y el diálogo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-054  

**Acceptance Criteria:**

- [ ] No queda ninguna importación de los dos hooks.
- [ ] Los tipos sin uso desaparecen de `types/comment.ts`.
- [ ] Borde: los tipos de la lista nueva no cambian.

**writeScope:**

- modificar: `resources/js/modules/comment/types/comment.ts`
- eliminar: `resources/js/modules/comment/hooks/useCommentPaginated.ts`
- eliminar: `resources/js/modules/comment/hooks/useCommentScrollAreaViewport.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/types/comment.ts && npx eslint resources/js/modules/comment/types/comment.ts && npm run types
```

### TASK-056: Eliminar PostDetail

`PostDetail` solo se usaba en el diálogo; la vista usa `PostCard`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-052  

**Acceptance Criteria:**

- [ ] No queda ninguna importación de `PostDetail`.
- [ ] `npm run types` pasa.
- [ ] Borde: el índice sigue exportando `PostCard`, `PostDialog` y los tipos.

**writeScope:**

- modificar: `resources/js/modules/post/index.ts`
- eliminar: `resources/js/modules/post/components/PostDetail.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/index.ts && npx eslint resources/js/modules/post/index.ts && npm run types
```

**Fase 6. Pruebas finales y documentación**

### TASK-057: Vigilar los textos y las claves

Las pruebas de claves y de textos escritos a mano cubren también `post`, `comment` y `profile`, además de los ajustes.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-045, TASK-048, TASK-049, TASK-055, TASK-056  

**Acceptance Criteria:**

- [ ] Una clave mal escrita en esos módulos hace fallar la prueba.
- [ ] Un texto escrito a mano en ellos hace fallar la prueba.
- [ ] Borde: los literales que deben quedarse están en la lista permitida con su motivo.

**writeScope:**

- modificar: `tests/Feature/Translation/FrontendTranslationKeysTest.php`
- modificar: `tests/Feature/Translation/SettingHardcodedTextTest.php`

**validateCommand:**

```bash
vendor/bin/pint --dirty --format agent && composer phpstan && php artisan test --compact tests/Feature/Translation/FrontendTranslationKeysTest.php tests/Feature/Translation/SettingHardcodedTextTest.php
```

### TASK-058: Prueba de navegador: comentar y volver

Recorrido inicio → publicación → comentar → responder → editar → eliminar → volver, y la carga de más comentarios al bajar.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-043, TASK-055  

**Acceptance Criteria:**

- [ ] Al volver se conserva la posición y se ven los contadores nuevos.
- [ ] Comentar con una segunda página cargada no la pierde.
- [ ] Borde: no hay errores de JavaScript y funciona a 390 px de ancho.

**writeScope:**

- crear: `app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php`

**validateCommand:**

```bash
npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-059: Prueba de navegador: notificación al comentario exacto

Desde el centro de notificaciones se abre una respuesta que está fuera de la primera página.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-046, TASK-055  

**Acceptance Criteria:**

- [ ] La respuesta se ve resaltada, dentro de su hilo, sin bajar.
- [ ] El comentario principal aparece una sola vez.
- [ ] Borde: con el comentario ya eliminado, la vista se abre con el aviso y sin errores.

**writeScope:**

- crear: `app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php`

**validateCommand:**

```bash
npm run build && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-060: Prueba de navegador: perfil oculto

Un perfil sin amistad muestra el aviso; al aceptar su solicitud aparecen las publicaciones, y al eliminar al amigo vuelve el aviso.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-045, TASK-050  

**Acceptance Criteria:**

- [ ] Las tres situaciones cambian sin recargar la página.
- [ ] Cada relación muestra su descripción.
- [ ] Borde: el contenido de las publicaciones ocultas no está en la página.

**writeScope:**

- crear: `app/Modules/User/Tests/Browser/ProfileHiddenContentBrowserTest.php`

**validateCommand:**

```bash
npm run build && vendor/bin/pest --compact app/Modules/User/Tests/Browser/ProfileHiddenContentBrowserTest.php
```

### TASK-061: Documentar el módulo de contenido

Actualizar `content.md` (vista, acceso, props, componentes y lo eliminado), `notification.md` (`replyId` y enlaces) y el mapa de `CLAUDE.md`, que nombra `visibleInFeedOf()`.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P3  
**Review:** claude  
**Depends on:** TASK-046, TASK-051, TASK-055, TASK-056  

**Acceptance Criteria:**

- [ ] Los tres describen el código final.
- [ ] No nombran clases ni componentes eliminados como si existieran.
- [ ] Borde: el bloque generado de Boost en `CLAUDE.md` no se toca.

**writeScope:**

- modificar: `docs/architecture/modules/content.md`
- modificar: `docs/architecture/modules/notification.md`
- modificar: `CLAUDE.md`

**validateCommand:**

```bash
git diff --check -- docs CLAUDE.md && ! grep -n 'visibleInFeedOf' CLAUDE.md
```

### TASK-062: Documentar los patrones de backend, frontend e idiomas

`backend.md` y `frontend.md` usan el diálogo y `CommentThreadProps` como ejemplos, e `i18n.md` dice que publicaciones y comentarios no se traducen.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P3  
**Review:** claude  
**Depends on:** TASK-051, TASK-055, TASK-057  

**Acceptance Criteria:**

- [ ] Los ejemplos apuntan a código que existe.
- [ ] `i18n.md` incluye los grupos nuevos y quita esos módulos de lo pendiente.
- [ ] Borde: ningún documento enlaza a un archivo eliminado.

**writeScope:**

- modificar: `docs/architecture/backend.md`
- modificar: `docs/architecture/frontend.md`
- modificar: `docs/architecture/i18n.md`

**validateCommand:**

```bash
git diff --check -- docs && ! grep -rnE 'CommentDialog|CommentThreadProps' docs/architecture/backend.md docs/architecture/frontend.md
```

### TASK-063: Documentar el perfil y la amistad

`user.md` recoge `canSeePosts` y el aviso; `friendship.md`, qué recarga el perfil al cambiar la amistad.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P3  
**Review:** claude  
**Depends on:** TASK-045  

**Acceptance Criteria:**

- [ ] Los dos describen el código final.
- [ ] Se explica por qué un amigo suspendido tiene un texto neutro.
- [ ] Borde: no se repite la regla de acceso, se enlaza a `content.md`.

**writeScope:**

- modificar: `docs/architecture/modules/user.md`
- modificar: `docs/architecture/modules/friendship.md`

**validateCommand:**

```bash
git diff --check -- docs
```

### TASK-064: Comprobación final

Todas las puertas, la suite completa, las pruebas de navegador y, al final, `composer doctor`. Se comparan la vista, las tarjetas y el perfil con los mockups en claro, oscuro y móvil. Los resultados se anotan en este plan.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P3  
**Review:** claude  
**Depends on:** TASK-011, TASK-020, TASK-058, TASK-059, TASK-060, TASK-061, TASK-062, TASK-063  

**Acceptance Criteria:**

- [x] Pint, Rector (caché, dry y apply), PHPStan, Prettier, ESLint, tipos y las dos compilaciones pasan.
- [x] `composer test` y `composer test:browser` pasan.
- [x] Borde: `composer doctor` es lo último que se ejecuta y termina sin fallos.

**writeScope:**

- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-page-comments-redesign.md`
- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-page-comments-redesign.json`

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build:ssr && composer test && composer test:browser && composer doctor
```

## Failure Modes

- **La posición no se recupera** con la lista virtual: TASK-001 lo prueba antes que nada. Si guardar las medidas no basta, se para y se consulta.
- **Publicar pierde las páginas cargadas:** la petición pide solo `post` y el comentario llega en el flash; una respuesta completa reemplazaría la lista.
- **`InfiniteScroll` no avisa de errores:** se detecta la carga que no avanzó; un 429 no debe repetirse sin fin.
- **Una regla en varios sitios:** todos los accesos usan los métodos de `Post`; las pruebas de visibilidad cubren cada ruta.
- **Trabajos en cola al desplegar:** `replyId` tiene valor por defecto.
- **Contadores viejos al volver:** la página sale del historial, por eso se pide la publicación abierta.

## Ship Cut

Si hay que parar antes, el corte seguro es después de TASK-029, con toda la parte del servidor aplicada: las escrituras, la vista y el perfil quedan protegidos y el diálogo sigue funcionando. Las tareas P2 y P3 se pueden aplazar sin romper el resto. El diálogo solo se borra cuando la vista y la tarjeta nuevas ya funcionan. Una reserva: el inicio y el perfil dejan de poder entregar comentarios ajenos en TASK-050; si se corta antes, `CommentThreadProps` necesita la misma comprobación.

## Test Coverage Map

| Área | Pruebas |
| --- | --- |
| Acceso | PostFeedScopeTest, LikeVisibilityTest, CommentVisibilityTest, PostShowTest, ProfilePostVisibilityTest |
| Carga y orden | PostCommentsPropsTest, LinkedCommentPropsTest, CommentQueryCountTest, CommentThrottleTest |
| Notificaciones | CommentNotificationsTest, NotificationResourceTest, LinkedCommentBrowserTest |
| Volver y contadores | FeedScrollRestorationBrowserTest, RefreshedPostPropsTest, PostThreadBrowserTest |
| Perfil | ProfilePostVisibilityTest, ProfileHiddenContentBrowserTest |
| Traducción | Post, Comment y ProfileTranslationKeysTest; FrontendTranslationKeysTest; SettingHardcodedTextTest |

## Execution Summary

- Tareas: 64
- Ruta crítica: TASK-002 → TASK-003 → TASK-015 → TASK-016 → TASK-017 → TASK-031 → TASK-034 → TASK-035 → TASK-036 → TASK-037 → TASK-038 → TASK-039 → TASK-040 → TASK-041 → TASK-042 → TASK-043 → TASK-044 → TASK-045 → TASK-057 → TASK-062 → TASK-064
- Capa 1: TASK-001, TASK-002, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-010, TASK-013, TASK-028
- Capa 2: TASK-003, TASK-009, TASK-014, TASK-019, TASK-020, TASK-025, TASK-029, TASK-030
- Capa 3: TASK-011, TASK-012, TASK-015, TASK-023, TASK-026, TASK-027, TASK-047
- Capa 4: TASK-016, TASK-021, TASK-048
- Capa 5: TASK-017, TASK-022
- Capa 6: TASK-018, TASK-024, TASK-031, TASK-032
- Capa 7: TASK-033, TASK-034, TASK-049
- Capa 8: TASK-035
- Capa 9: TASK-036
- Capa 10: TASK-037
- Capa 11: TASK-038
- Capa 12: TASK-039
- Capa 13: TASK-040
- Capa 14: TASK-041, TASK-046
- Capa 15: TASK-042, TASK-050, TASK-052
- Capa 16: TASK-043, TASK-051, TASK-053, TASK-056
- Capa 17: TASK-044, TASK-054
- Capa 18: TASK-045, TASK-055
- Capa 19: TASK-057, TASK-058, TASK-059, TASK-060, TASK-061, TASK-063
- Capa 20: TASK-062
- Capa 21: TASK-064

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [],
  "TASK-003": [
    "TASK-002"
  ],
  "TASK-004": [],
  "TASK-005": [],
  "TASK-006": [],
  "TASK-007": [],
  "TASK-008": [],
  "TASK-009": [
    "TASK-007"
  ],
  "TASK-010": [],
  "TASK-011": [
    "TASK-003",
    "TASK-004",
    "TASK-006"
  ],
  "TASK-012": [
    "TASK-003",
    "TASK-005",
    "TASK-006"
  ],
  "TASK-013": [],
  "TASK-014": [
    "TASK-013"
  ],
  "TASK-015": [
    "TASK-003",
    "TASK-014"
  ],
  "TASK-016": [
    "TASK-015"
  ],
  "TASK-017": [
    "TASK-007",
    "TASK-008",
    "TASK-016"
  ],
  "TASK-018": [
    "TASK-012",
    "TASK-017"
  ],
  "TASK-019": [
    "TASK-005",
    "TASK-008"
  ],
  "TASK-020": [
    "TASK-008"
  ],
  "TASK-021": [
    "TASK-012",
    "TASK-014",
    "TASK-019"
  ],
  "TASK-022": [
    "TASK-021"
  ],
  "TASK-023": [
    "TASK-009"
  ],
  "TASK-024": [
    "TASK-017",
    "TASK-023"
  ],
  "TASK-025": [
    "TASK-002"
  ],
  "TASK-026": [
    "TASK-007",
    "TASK-008",
    "TASK-025"
  ],
  "TASK-027": [
    "TASK-006",
    "TASK-007",
    "TASK-008",
    "TASK-010",
    "TASK-025"
  ],
  "TASK-028": [],
  "TASK-029": [
    "TASK-028"
  ],
  "TASK-030": [
    "TASK-007"
  ],
  "TASK-031": [
    "TASK-017",
    "TASK-026",
    "TASK-027"
  ],
  "TASK-032": [
    "TASK-016",
    "TASK-022"
  ],
  "TASK-033": [
    "TASK-032"
  ],
  "TASK-034": [
    "TASK-031",
    "TASK-032"
  ],
  "TASK-035": [
    "TASK-030",
    "TASK-034"
  ],
  "TASK-036": [
    "TASK-033",
    "TASK-035"
  ],
  "TASK-037": [
    "TASK-036"
  ],
  "TASK-038": [
    "TASK-037"
  ],
  "TASK-039": [
    "TASK-038"
  ],
  "TASK-040": [
    "TASK-038",
    "TASK-039"
  ],
  "TASK-041": [
    "TASK-030",
    "TASK-031",
    "TASK-040"
  ],
  "TASK-042": [
    "TASK-001",
    "TASK-041"
  ],
  "TASK-043": [
    "TASK-026",
    "TASK-027",
    "TASK-042"
  ],
  "TASK-044": [
    "TASK-043"
  ],
  "TASK-045": [
    "TASK-044"
  ],
  "TASK-046": [
    "TASK-029",
    "TASK-040"
  ],
  "TASK-047": [
    "TASK-009"
  ],
  "TASK-048": [
    "TASK-047"
  ],
  "TASK-049": [
    "TASK-024"
  ],
  "TASK-050": [
    "TASK-018",
    "TASK-041"
  ],
  "TASK-051": [
    "TASK-050"
  ],
  "TASK-052": [
    "TASK-041"
  ],
  "TASK-053": [
    "TASK-052"
  ],
  "TASK-054": [
    "TASK-053"
  ],
  "TASK-055": [
    "TASK-054"
  ],
  "TASK-056": [
    "TASK-052"
  ],
  "TASK-057": [
    "TASK-045",
    "TASK-048",
    "TASK-049",
    "TASK-055",
    "TASK-056"
  ],
  "TASK-058": [
    "TASK-043",
    "TASK-055"
  ],
  "TASK-059": [
    "TASK-046",
    "TASK-055"
  ],
  "TASK-060": [
    "TASK-045",
    "TASK-050"
  ],
  "TASK-061": [
    "TASK-046",
    "TASK-051",
    "TASK-055",
    "TASK-056"
  ],
  "TASK-062": [
    "TASK-051",
    "TASK-055",
    "TASK-057"
  ],
  "TASK-063": [
    "TASK-045"
  ],
  "TASK-064": [
    "TASK-011",
    "TASK-020",
    "TASK-058",
    "TASK-059",
    "TASK-060",
    "TASK-061",
    "TASK-062",
    "TASK-063"
  ]
}
```

## Results

Comprobación final del 2026-12-28.

- Rector (caché, dry y apply), Pint, PHPStan, Prettier y tipos: sin fallos ni cambios.
- ESLint: 0 errores y 18 avisos.
- `npm run build:ssr` (las dos compilaciones): correcto.
- `composer test`: 4509 pruebas pasan.
- `composer test:browser`: 74 de 74 pruebas pasan.
- `composer doctor`: termina sin fallos. La primera vez falló por 9 avisos de seguridad en dependencias; con la aprobación del usuario se actualizaron `egulias/email-validator` 4.0.7, `fruitcake/laravel-debugbar` 4.4.6, `kirschbaum-development/eloquent-power-joins` 4.4.1, `league/commonmark` 2.12.0, `nesbot/carbon` 3.17.0, `nette/php-generator` 4.2.6 y `nette/utils` 4.1.7, y se repitieron Rector, Pint, PHPStan y las dos suites.

Comparación con los mockups:

- Comprobado en el navegador: la publicación y sus comentarios en escritorio claro, escritorio oscuro, móvil claro y, solo los comentarios, móvil oscuro; el inicio en claro, en escritorio y móvil; el perfil sin amistad en escritorio oscuro y móvil claro. En móvil, la página de la publicación y el perfil no tienen desplazamiento horizontal.
- Coincide: volver y título, orden de la tarjeta, comentarios con línea de hilo, respuestas bajo demanda y aviso de contenido oculto.
- Diferencia: las tarjetas van en recuadros separados con borde; el mockup usa una columna continua con líneas divisorias.
- Diferencia: el inicio no tiene el campo «¿Qué quieres compartir?»; se publica con el botón «+» de la cabecera.
- Diferencia: en móvil el botón «Comentar» va debajo del campo, y la cabecera de la aplicación sigue visible sobre «Publicación».
- Añadido sobre el mockup: título «Comentarios» con el selector de orden, y menú para copiar el enlace.
