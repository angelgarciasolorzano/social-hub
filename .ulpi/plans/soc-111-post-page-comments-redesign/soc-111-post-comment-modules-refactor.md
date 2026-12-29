# Plan: SOC-111: Orden interno de los módulos de publicaciones y comentarios

Issue: [SOC-111](https://linear.app/social-hub-ang/issue/SOC-111/improvement-move-post-comments-from-a-dialog-to-the-post-page-and) · Continúa: [plan original](soc-111-post-page-comments-redesign.md) · Modo: **HOLD** · Revisión por defecto: **claude**

## Overview

Continúa el plan `soc-111-post-page-comments-redesign`. Es solo refactor de la interfaz: la lógica de los componentes de `modules/post` y `modules/comment` pasa a hooks, los textos y números fijos a `data/` y `constants/`, y los componentes se agrupan por tipo de pieza. Lo que ve y puede hacer la persona no cambia, salvo el error sin conexión al publicar que el usuario añadió al final. La fase 7, añadida después, rediseña la página de la publicación. La fase 8 responde a la revisión del PR: las imágenes de las publicaciones pasan a un disco privado y siguen la regla de amistad.

**Forma de trabajo:** Dentro de `gitbutler/workspace`, sin cambiar de rama; el usuario hace los commits. Se para después de cada tarea, o de cada grupo que el usuario pida junto. Cada tarea pasa Prettier, ESLint, tipos y solo las pruebas de navegador que cubren lo que toca, en secuencia. La suite completa y `composer doctor` corren solo en la última.

## Scope Challenge

- **Modo** HOLD y revisión `claude`, elegidos por el usuario el 2026-12-28.
- **Alcance (usuario):** los dos módulos y lo repetido: un hook para copiar enlace y `useDialogFocusRestoration` en `shared/hooks/`.
- **Carpetas (usuario):** por tipo de pieza, como `friendship` y `announcement`. Los hooks se agrupan solo en comentarios.
- **`data/` y `constants/`:** `data/` guarda listas y textos (claves de traducción); `constants/`, valores sueltos. Las dos carpetas ya existen en el proyecto.
- **Qué no se extrae:** un estado visual de una línea, como la imagen que falló o el menú abierto, se queda en su componente. Un hook por cada `useState` no aclara nada.
- **Mover un archivo** es crear el nuevo, cambiar los imports y borrar el antiguo en la misma tarea. Ningún archivo queda solo para reexportar otro (regla del usuario, en `.ai/rules/frontend.md`).
- **Límite de archivos:** un archivo que se mueve cuenta como uno, así que borrar el antiguo no suma al máximo de 3.
- **Rediseño (usuario, 2026-12-29):** la fase 7 sí cambia lo que ve la persona. Sigue dos mockups aprobados en el chat, con la línea A, tomando como modelo X y la línea de Reddit.

## Prerequisites

- El plan original está terminado, con sus 64 tareas y `composer doctor` sin fallos.
- Antes de TASK-001 se hacen capturas de la publicación, el inicio y el diálogo de crear en claro, oscuro y móvil, fuera del repositorio.
- Base `social-hub-testing` y Chromium de Playwright.
- Sin dependencias nuevas.

## Non-Goals

- Cambiar el diseño, incluidas las diferencias con los mockups anotadas en el plan original.
- Cambiar textos, rutas, props del servidor o el comportamiento.
- Tocar PHP, salvo una prueba que cita rutas de archivos.
- Unir `PostLikeButton` y `CommentLikeButton`: sus tamaños y textos difieren.
- Mover `Show.tsx`: el servidor lo nombra `post/Show`.
- Reordenar otros módulos.

## Contracts

- **Entradas públicas:** `@/modules/post` exporta `PostCard`, `PostDialog`, `useRefreshOpenedPost` y los tipos; `@/modules/comment`, `CommentThread`. No cambian.
- **useCopyLink:** `useCopyLink({ copiedKey, failedKey }): { copyLink(path: string): void }`. Lo crea TASK-001 y lo usan TASK-010, TASK-039.
- **useCommentRequestError:** `useCommentRequestError({ failedKey, throttledKey })` devuelve `{ requestError, clearRequestError, requestErrorHandlers }`, y los manejadores devuelven `false` para que Inertia no abra su diálogo. Lo crea TASK-008 y lo usa también TASK-009.
- **Historial:** Las claves `comment-thread-open-<id>`, `comment-replies-<id>`, `opened-post` y `post-opened-from-list` no cambian.
- **Peticiones:** Publicar, editar y eliminar comentarios siguen pidiendo solo `post`; una respuesta completa perdería las páginas cargadas.
- **Estilo:** Props separadas dentro del componente, una línea en blanco entre hooks, sin comentario encima de los componentes, tipo de retorno interno en cada hook y archivos de tipos sin comentarios.

## Target Structure

**`modules/comment/`**

- `components/card/`: CommentCard, DeletedCommentCard, CommentCardMenu
- `components/dialog/`: CommentDeleteDialog
- `components/forms/`: CommentComposer
- `components/skeleton/`: CommentSkeletonList
- `components/thread/`: CommentThread, CommentReplies, CommentReplyComposer, CommentRepliesActions, CommentListEnd, CommentEmptyState, LinkedComment, MissingLinkedComment
- `components/ui/`: CommentLikeButton, CommentLoadError, CommentRow, CommentSortSelect, CommentThreadLine
- `constants/`: commentContent, commentThread
- `data/`: commentComposerTexts
- `hooks/card/`: useCommentCardMenu
- `hooks/dialog/`: useCommentDelete, useDeletedCommentFocus
- `hooks/forms/`: useCommentComposer, useCommentRequestError
- `hooks/thread/`: useCommentReplies, useCommentReplyThread, useCommentSort, useLinkedCommentFocus, usePostComments
- `types/`: comment, commentComposer
- `utils/`: commentList, linkedCommentUrl

**`modules/post/`**

- `components/card/`: PostCard, PostSummaryCard, FullPostCard, PostCardMenu, PostImage, PostText
- `components/dialog/`: PostDialog
- `components/forms/`: PostForm, PostImageCard, PostImagePreview, PostImageEmptyState
- `components/ui/`: PostLikeButton
- `constants/`: postImage
- `hooks/`: useClampedText, useOpenedPost, usePostForm, usePostImage, useRefreshOpenedPost

## Existing Code Leverage

- `useClipboard`, `useDialog`, `useHistoryState`, `useLikeToggle` y `useTranslation` de `shared/hooks/`.
- `modules/friendship` como modelo de carpetas y `setting/modules/twoFactor/data/` como modelo de datos con claves.
- `PostThreadBrowserTest`, `LinkedCommentBrowserTest`, `PostDialogBrowserTest` y `FeedScrollRestorationBrowserTest` ya cubren el comportamiento que no debe cambiar.

## Tasks

**Fase 1. Piezas compartidas y pruebas**

### TASK-001: Hook compartido para copiar un enlace

Los menús de la publicación y del comentario repiten la misma función. `useCopyLink` envuelve `useClipboard`, convierte la ruta en una dirección completa y muestra el aviso. Recibe las claves de los dos textos, porque cada módulo tiene los suyos.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] `useCopyLink({ copiedKey, failedKey })` devuelve `{ copyLink(path: string): void }` y se exporta en `shared/hooks/index.ts`.
- [ ] `useClipboard` no cambia y sus otros usos tampoco.
- [ ] Borde: si el navegador no permite copiar, sale el aviso de error y ninguna promesa queda sin tratar.

**writeScope:**

- crear: `resources/js/shared/hooks/useCopyLink.ts`
- modificar: `resources/js/shared/hooks/index.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/hooks/useCopyLink.ts resources/js/shared/hooks/index.ts && npx eslint resources/js/shared/hooks/useCopyLink.ts resources/js/shared/hooks/index.ts && npm run types
```

### TASK-002: Llevar `useDialogFocusRestoration` a los hooks compartidos

`PostDialog` lo importa desde `setting/shared`, aunque no es de los ajustes. Se crea en `shared/hooks/` y `PostDialog` pasa a usarlo. Los diálogos de ajustes cambian en las tres tareas siguientes, y la última borra el archivo antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-001  

**Acceptance Criteria:**

- [ ] El hook compartido es igual al actual y se exporta en `shared/hooks/index.ts`.
- [ ] Borde: al cerrar `PostDialog` el foco vuelve al botón que lo abrió.

**writeScope:**

- crear: `resources/js/shared/hooks/useDialogFocusRestoration.ts`
- modificar: `resources/js/shared/hooks/index.ts`
- modificar: `resources/js/modules/post/components/PostDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/hooks/useDialogFocusRestoration.ts resources/js/shared/hooks/index.ts resources/js/modules/post/components/PostDialog.tsx && npx eslint resources/js/shared/hooks/useDialogFocusRestoration.ts resources/js/shared/hooks/index.ts resources/js/modules/post/components/PostDialog.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-003: Usar el hook compartido en los diálogos de 2FA activado

Solo cambia el import de `useDialogFocusRestoration`, que pasa a `@/shared/hooks`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-002  

**Acceptance Criteria:**

- [ ] Los tres archivos importan el hook desde `@/shared/hooks`.
- [ ] Borde: el diff solo toca líneas de import.

**writeScope:**

- modificar: `resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/RegenerateCodesDialog.tsx`
- modificar: `resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx`
- modificar: `resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/DisabledTwoFactorDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/RegenerateCodesDialog.tsx resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/DisabledTwoFactorDialog.tsx && npx eslint resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/RegenerateCodesDialog.tsx resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/DisabledTwoFactorDialog.tsx && npm run types
```

### TASK-004: Usar el hook compartido en los diálogos informativos de dispositivos

Solo cambia el import de `useDialogFocusRestoration`, que pasa a `@/shared/hooks`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-002  

**Acceptance Criteria:**

- [ ] Los tres archivos importan el hook desde `@/shared/hooks`.
- [ ] Borde: el diff solo toca líneas de import.

**writeScope:**

- modificar: `resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceKeyboardShortcutsDialog.tsx`
- modificar: `resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceRecommendationsDialog.tsx`
- modificar: `resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceSummaryDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceKeyboardShortcutsDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceRecommendationsDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceSummaryDialog.tsx && npx eslint resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceKeyboardShortcutsDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceRecommendationsDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/info/TrustedDeviceSummaryDialog.tsx && npm run types
```

### TASK-005: Usar el hook compartido en los demás diálogos de ajustes

Solo cambia el import de `useDialogFocusRestoration`, que pasa a `@/shared/hooks`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-003, TASK-004  

**Acceptance Criteria:**

- [ ] Los tres archivos importan el hook desde `@/shared/hooks`.
- [ ] Borde: el diff solo toca líneas de import.
- [ ] El archivo antiguo de `setting/shared/hooks/` se borra y nada lo importa.

**writeScope:**

- modificar: `resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorDisabled/TwoFactorSetupDialog.tsx`
- modificar: `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx`
- modificar: `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceDetailsDialog.tsx`
- eliminar: `resources/js/modules/setting/shared/hooks/useDialogFocusRestoration.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorDisabled/TwoFactorSetupDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceDetailsDialog.tsx && npx eslint resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorDisabled/TwoFactorSetupDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceDetailsDialog.tsx && npm run types
```

### TASK-006: Que la prueba de textos no dependa de archivos que se mueven

`SettingHardcodedTextTest` comprueba que encuentra `PostCard.tsx` y `CommentCard.tsx` en su carpeta actual. Se cambian por `post/Show.tsx` y `comment/components/forms/CommentComposer.tsx`, que no se mueven. Es el único cambio de PHP del plan.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] La prueba sigue exigiendo un archivo de cada módulo traducido y más de 110 archivos.
- [ ] Borde: si se quita `modules/post` o `modules/comment` de la lista de carpetas, la prueba falla.

**writeScope:**

- modificar: `tests/Feature/Translation/SettingHardcodedTextTest.php`

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --dirty --format agent && php artisan test --compact tests/Feature/Translation/SettingHardcodedTextTest.php
```

**Fase 2. Comentarios: lógica a hooks y datos**

### TASK-007: Textos y tipos de `CommentComposer` en sus carpetas

`COMPOSER_TEXTS` pasa a `data/commentComposerTexts.ts` como `commentComposerTexts`, con claves de traducción, igual que los demás `data/`. Las props de los tres usos (comentar, responder y editar) pasan a `types/commentComposer.ts`, porque las necesitarán el componente y su hook.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Los datos se comprueban con `satisfies`: falta de una clave o de un uso da error de tipos.
- [ ] El archivo de tipos no lleva comentarios.
- [ ] Borde: `FrontendTranslationKeysTest` sigue encontrando todas las claves en los dos idiomas.

**writeScope:**

- crear: `resources/js/modules/comment/data/commentComposerTexts.ts`
- crear: `resources/js/modules/comment/types/commentComposer.ts`
- modificar: `resources/js/modules/comment/components/forms/CommentComposer.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/data/commentComposerTexts.ts resources/js/modules/comment/types/commentComposer.ts resources/js/modules/comment/components/forms/CommentComposer.tsx && npx eslint resources/js/modules/comment/data/commentComposerTexts.ts resources/js/modules/comment/types/commentComposer.ts resources/js/modules/comment/components/forms/CommentComposer.tsx && npm run types && php artisan test --compact tests/Feature/Translation
```

### TASK-008: `CommentComposer` sin lógica

`useCommentComposer(props)` se queda con el formulario, el foco inicial, el recuento, los atajos, el envío y sus errores; el componente solo pinta. El error de una petición (429, otro fallo o red) está repetido en el diálogo de eliminar, así que va a `useCommentRequestError({ failedKey, throttledKey })`, que devuelve el mensaje, cómo limpiarlo y los dos manejadores para Inertia. Se quita el comentario de encima del componente; lo que explica pasa al hook.

**Type:** refactor  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-007  

**Acceptance Criteria:**

- [ ] El componente no tiene `useState`, `useEffect`, `useRef` ni `useForm`.
- [ ] Comentar, responder, editar, Ctrl/Cmd + Enter y Escape hacen lo mismo que hoy, y la petición sigue pidiendo solo `post`.
- [ ] Borde: con un 429, un error de validación o un fallo de red el texto no se pierde, y un doble envío hace una sola petición.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/forms/useCommentRequestError.ts`
- crear: `resources/js/modules/comment/hooks/forms/useCommentComposer.ts`
- modificar: `resources/js/modules/comment/components/forms/CommentComposer.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/forms/useCommentRequestError.ts resources/js/modules/comment/hooks/forms/useCommentComposer.ts resources/js/modules/comment/components/forms/CommentComposer.tsx && npx eslint resources/js/modules/comment/hooks/forms/useCommentRequestError.ts resources/js/modules/comment/hooks/forms/useCommentComposer.ts resources/js/modules/comment/components/forms/CommentComposer.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-009: `CommentDeleteDialog` sin lógica

`useCommentDelete` hace la petición y guarda su error con `useCommentRequestError`. `useDeletedCommentFocus` decide a dónde va el foco cuando el comentario desaparece, y se lleva `findNearbyElements`. No abre ni cierra el diálogo: eso sigue en `useDialog`.

**Type:** refactor  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-008  

**Acceptance Criteria:**

- [ ] El diálogo solo pinta y conecta los dos hooks.
- [ ] Un error no reaparece al volver a abrir el diálogo.
- [ ] Borde: al eliminar, el foco va al elemento más cercano que siga en la página, y con un 429 el diálogo queda abierto con su mensaje.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/dialog/useCommentDelete.ts`
- crear: `resources/js/modules/comment/hooks/dialog/useDeletedCommentFocus.ts`
- modificar: `resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/dialog/useCommentDelete.ts resources/js/modules/comment/hooks/dialog/useDeletedCommentFocus.ts resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx && npx eslint resources/js/modules/comment/hooks/dialog/useCommentDelete.ts resources/js/modules/comment/hooks/dialog/useDeletedCommentFocus.ts resources/js/modules/comment/components/dialog/CommentDeleteDialog.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-010: `CommentCardMenu` sin lógica

`useCommentCardMenu` se queda con copiar enlace (con `useCopyLink`) y con la acción que espera a que se cierre el menú.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-001  

**Acceptance Criteria:**

- [ ] Copiar, editar y eliminar funcionan igual, y el enlace copiado lleva `?comment=<id>`.
- [ ] Borde: el campo de edición y el diálogo se abren cuando el menú ya se cerró, sin perder el foco.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/card/useCommentCardMenu.ts`
- modificar: `resources/js/modules/comment/components/CommentCardMenu.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/card/useCommentCardMenu.ts resources/js/modules/comment/components/CommentCardMenu.tsx && npx eslint resources/js/modules/comment/hooks/card/useCommentCardMenu.ts resources/js/modules/comment/components/CommentCardMenu.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-011: Estado del hilo de respuestas en hooks

`CommentReplies` tiene 304 líneas. `useCommentReplyThread` se queda con abrir y cerrar el hilo, el campo de respuesta abierto y lo que ocurre al publicar o eliminar una respuesta; por dentro usa `useCommentReplies`, que el componente ya no importa. `useLinkedCommentFocus` lleva la vista y el foco al comentario enlazado. Las claves de `useHistoryState` no cambian.

**Type:** refactor  
**Effort:** L  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] El componente no tiene `useState`, `useEffect` ni `useEffectEvent`.
- [ ] Al volver atrás en el historial, el hilo sigue abierto o cerrado como estaba.
- [ ] Borde: un hilo recuperado del historial no salta otra vez al comentario enlazado, y eliminar la última respuesta de un comentario eliminado quita los dos.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts`
- crear: `resources/js/modules/comment/hooks/thread/useLinkedCommentFocus.ts`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts resources/js/modules/comment/hooks/thread/useLinkedCommentFocus.ts resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts resources/js/modules/comment/hooks/thread/useLinkedCommentFocus.ts resources/js/modules/comment/components/CommentReplies.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-012: Dirección del comentario enlazado en `utils/`

`readLinkedCommentParam` y `withoutLinkedCommentParam` son funciones puras de `usePostComments`. Pasan a `utils/linkedCommentUrl.ts` junto con el nombre del parámetro.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  

**Acceptance Criteria:**

- [ ] `usePostComments` solo conserva lógica de React e Inertia.
- [ ] Borde: al eliminar el comentario enlazado se quita `comment` de la dirección y se conservan `sort` y el ancla.

**writeScope:**

- crear: `resources/js/modules/comment/utils/linkedCommentUrl.ts`
- modificar: `resources/js/modules/comment/hooks/usePostComments.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/utils/linkedCommentUrl.ts resources/js/modules/comment/hooks/usePostComments.ts && npx eslint resources/js/modules/comment/utils/linkedCommentUrl.ts resources/js/modules/comment/hooks/usePostComments.ts && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

**Fase 3. Comentarios: componentes en carpetas**

### TASK-013: `CommentThreadLine` en su archivo

La línea del hilo se exporta desde `CommentCard.tsx`, aunque la usan los dos. Pasa a `ui/`, sin el comentario de encima.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-011  

**Acceptance Criteria:**

- [ ] `CommentCard.tsx` solo exporta su componente.
- [ ] Borde: la línea sigue llenando el alto que deja su columna en comentarios, respuestas y comentarios eliminados.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentThreadLine.tsx`
- modificar: `resources/js/modules/comment/components/CommentCard.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentThreadLine.tsx resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/ui/CommentThreadLine.tsx resources/js/modules/comment/components/CommentCard.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types
```

### TASK-014: `DeletedCommentCard` en su archivo

El aviso de comentario eliminado sale de `CommentCard.tsx` a `card/`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-013  

**Acceptance Criteria:**

- [ ] `CommentCard` elige entre los dos y no pinta el aviso.
- [ ] Borde: un comentario con `content` nulo muestra el aviso aunque no venga marcado como eliminado.

**writeScope:**

- crear: `resources/js/modules/comment/components/card/DeletedCommentCard.tsx`
- modificar: `resources/js/modules/comment/components/CommentCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/card/DeletedCommentCard.tsx resources/js/modules/comment/components/CommentCard.tsx && npx eslint resources/js/modules/comment/components/card/DeletedCommentCard.tsx resources/js/modules/comment/components/CommentCard.tsx && npm run types
```

### TASK-015: Mover `CommentCardMenu`

Pasa de `comment/components/` a `comment/components/card/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-010, TASK-014  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/comment/components/card/CommentCardMenu.tsx`
- modificar: `resources/js/modules/comment/components/CommentCard.tsx`
- eliminar: `resources/js/modules/comment/components/CommentCardMenu.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/card/CommentCardMenu.tsx resources/js/modules/comment/components/CommentCard.tsx && npx eslint resources/js/modules/comment/components/card/CommentCardMenu.tsx resources/js/modules/comment/components/CommentCard.tsx && npm run types
```

### TASK-016: Mover `CommentLikeButton`

Pasa de `comment/components/` a `comment/components/ui/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-015  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentLikeButton.tsx`
- modificar: `resources/js/modules/comment/components/CommentCard.tsx`
- eliminar: `resources/js/modules/comment/components/CommentLikeButton.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentLikeButton.tsx resources/js/modules/comment/components/CommentCard.tsx && npx eslint resources/js/modules/comment/components/ui/CommentLikeButton.tsx resources/js/modules/comment/components/CommentCard.tsx && npm run types
```

### TASK-017: Mover `CommentCard`

Pasa de `comment/components/` a `comment/components/card/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-006, TASK-016  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: `SettingHardcodedTextTest` sigue pasando con el archivo en su sitio nuevo.

**writeScope:**

- crear: `resources/js/modules/comment/components/card/CommentCard.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`
- eliminar: `resources/js/modules/comment/components/CommentCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/card/CommentCard.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/card/CommentCard.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-018: `CommentSkeletonList` en `skeleton/`

`CommentLoadStates.tsx` tiene dos componentes con dos fines. El primero pasa a su archivo y los dos componentes que lo usan cambian su import. La definición antigua desaparece en la tarea siguiente, con el resto del archivo: las dos se hacen juntas.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-017  

**Acceptance Criteria:**

- [ ] `CommentThread` y `CommentReplies` importan `CommentSkeletonList` de `skeleton/`.
- [ ] Borde: los esqueletos de la primera carga, de cargar más y de ordenar se ven igual.

**writeScope:**

- crear: `resources/js/modules/comment/components/skeleton/CommentSkeletonList.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/skeleton/CommentSkeletonList.tsx resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/skeleton/CommentSkeletonList.tsx resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types
```

### TASK-019: `CommentLoadError` en `ui/`

Lo que queda de `CommentLoadStates.tsx` es el error con su botón de reintentar: pasa a `ui/CommentLoadError.tsx` y se borra el archivo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-018  

**Acceptance Criteria:**

- [ ] `CommentLoadStates` no aparece en `resources/js`.
- [ ] Borde: tras un error, reintentar vuelve a pedir la misma página.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentLoadError.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`
- eliminar: `resources/js/modules/comment/components/CommentLoadStates.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentLoadError.tsx resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/ui/CommentLoadError.tsx resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types
```

### TASK-020: `CommentRow` en su archivo

La fila que resalta el comentario enlazado sale de `CommentReplies.tsx` a `ui/`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-019  

**Acceptance Criteria:**

- [ ] `CommentReplies.tsx` no define `CommentRow`.
- [ ] Borde: una fila que no está enlazada no añade ningún elemento a la página.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentRow.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentRow.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/ui/CommentRow.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types
```

### TASK-021: Partes de `CommentReplies`

`renderComposer` es una función que devuelve JSX: pasa a ser el componente `CommentReplyComposer`. Los botones de ver, ocultar y cargar más pasan a `CommentRepliesActions`.

**Type:** refactor  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-020  

**Acceptance Criteria:**

- [ ] `CommentReplies` queda por debajo de unas 150 líneas y sin funciones que devuelvan JSX.
- [ ] Borde: responder a otra persona del hilo abre un campo vacío (la `key` sigue siendo el id del comentario), y el botón de cargar más no aparece tras un error.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/CommentReplyComposer.tsx`
- crear: `resources/js/modules/comment/components/thread/CommentRepliesActions.tsx`
- modificar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentReplyComposer.tsx resources/js/modules/comment/components/thread/CommentRepliesActions.tsx resources/js/modules/comment/components/CommentReplies.tsx && npx eslint resources/js/modules/comment/components/thread/CommentReplyComposer.tsx resources/js/modules/comment/components/thread/CommentRepliesActions.tsx resources/js/modules/comment/components/CommentReplies.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-022: Mover `useCommentReplies`

Pasa de `comment/hooks/` a `comment/hooks/thread/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-011  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: la clave del historial `comment-replies-<id>` no cambia.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/thread/useCommentReplies.ts`
- modificar: `resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts`
- eliminar: `resources/js/modules/comment/hooks/useCommentReplies.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/thread/useCommentReplies.ts resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts && npx eslint resources/js/modules/comment/hooks/thread/useCommentReplies.ts resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts && npm run types
```

### TASK-023: Mover `CommentReplies`

Pasa a `thread/`. Se cambian los imports de `LinkedComment` y `CommentThread` y se borra el archivo antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-021, TASK-022  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/CommentReplies.tsx`
- modificar: `resources/js/modules/comment/components/LinkedComment.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- eliminar: `resources/js/modules/comment/components/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentReplies.tsx resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/thread/CommentReplies.tsx resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-024: `MissingLinkedComment` en su archivo

El aviso de comentario que ya no existe sale de `LinkedComment.tsx` a `thread/`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-023  

**Acceptance Criteria:**

- [ ] `LinkedComment.tsx` solo exporta su componente.
- [ ] Borde: con un `?comment=` que no existe sale el aviso y la lista completa.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/MissingLinkedComment.tsx`
- modificar: `resources/js/modules/comment/components/LinkedComment.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/MissingLinkedComment.tsx resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/thread/MissingLinkedComment.tsx resources/js/modules/comment/components/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-025: Mover `LinkedComment`

Pasa de `comment/components/` a `comment/components/thread/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-024  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: una respuesta enlazada se marca dentro de su hilo.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/LinkedComment.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- eliminar: `resources/js/modules/comment/components/LinkedComment.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/thread/LinkedComment.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-026: Mover `CommentSortSelect`

Pasa de `comment/components/` a `comment/components/ui/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-025  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentSortSelect.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- eliminar: `resources/js/modules/comment/components/CommentSortSelect.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentSortSelect.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/ui/CommentSortSelect.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-027: Mover `useCommentSort`

Pasa de `comment/hooks/` a `comment/hooks/thread/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-026  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: el orden por defecto sigue fuera de la dirección.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/thread/useCommentSort.ts`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- eliminar: `resources/js/modules/comment/hooks/useCommentSort.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/thread/useCommentSort.ts resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/hooks/thread/useCommentSort.ts resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-028: Mover `usePostComments`

Pasa de `comment/hooks/` a `comment/hooks/thread/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-012, TASK-027  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no quedan hooks sueltos en `comment/hooks/`.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/thread/usePostComments.ts`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- eliminar: `resources/js/modules/comment/hooks/usePostComments.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/thread/usePostComments.ts resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/hooks/thread/usePostComments.ts resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-029: Números del hilo en `constants/`

`NEXT_PAGE_BUFFER`, los números de esqueletos y `MAX_REPLY_SKELETONS` pasan a `constants/commentThread.ts`. `NEXT_PAGE_REQUEST_OPTIONS` se queda en `CommentThread`, porque son funciones y no un valor.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-028  

**Acceptance Criteria:**

- [ ] Los valores son los mismos: 300, 2, 4 y 3.
- [ ] Borde: ningún componente de comentarios declara un número suelto de esos.

**writeScope:**

- crear: `resources/js/modules/comment/constants/commentThread.ts`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`
- modificar: `resources/js/modules/comment/components/thread/CommentReplies.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/constants/commentThread.ts resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/thread/CommentReplies.tsx && npx eslint resources/js/modules/comment/constants/commentThread.ts resources/js/modules/comment/components/CommentThread.tsx resources/js/modules/comment/components/thread/CommentReplies.tsx && npm run types
```

### TASK-030: `CommentListEnd` en su archivo

El final de la lista sale de `CommentThread.tsx` a `thread/`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-029  

**Acceptance Criteria:**

- [ ] `CommentThread.tsx` no define `CommentListEnd`.
- [ ] Borde: cargando, con error, con más páginas y al terminar se ve lo mismo que hoy.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/CommentListEnd.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentListEnd.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/thread/CommentListEnd.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-031: `CommentEmptyState` en su archivo

El aviso de publicación sin comentarios pasa a `thread/`, y `CommentThread` queda solo como el orden de sus partes.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-030  

**Acceptance Criteria:**

- [ ] `CommentThread.tsx` define un solo componente.
- [ ] Borde: no aparece mientras quede una página por cargar ni con un comentario enlazado.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/CommentEmptyState.tsx`
- modificar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentEmptyState.tsx resources/js/modules/comment/components/CommentThread.tsx && npx eslint resources/js/modules/comment/components/thread/CommentEmptyState.tsx resources/js/modules/comment/components/CommentThread.tsx && npm run types
```

### TASK-032: Mover `CommentThread`

Pasa de `comment/components/` a `comment/components/thread/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-031  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: `@/modules/comment` sigue exportando `CommentThread` y no quedan archivos sueltos en `comment/components/`.

**writeScope:**

- crear: `resources/js/modules/comment/components/thread/CommentThread.tsx`
- modificar: `resources/js/modules/comment/index.ts`
- eliminar: `resources/js/modules/comment/components/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentThread.tsx resources/js/modules/comment/index.ts && npx eslint resources/js/modules/comment/components/thread/CommentThread.tsx resources/js/modules/comment/index.ts && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php && vendor/bin/pest --compact app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

**Fase 4. Publicaciones: lógica a hooks y datos**

### TASK-033: Envío de la publicación en `usePostForm`

El formulario se crea en `PostDialog` y se envía en `PostForm`. `usePostForm` reúne las dos cosas y se usa en `PostDialog`, que sigue montado al cerrar: por eso el borrador se conserva. Se corrigen `PostFormtProps` y los parámetros `e`, que las reglas no permiten.

**Type:** refactor  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-002  

**Acceptance Criteria:**

- [ ] `PostForm` recibe el formulario y `onSubmit`, y ya no conoce la ruta.
- [ ] Al publicar se cierra el diálogo, se vacía el formulario y se recarga la lista, como hoy.
- [ ] Borde: con un error, o al cerrar y volver a abrir, el texto y la imagen siguen ahí.

**writeScope:**

- crear: `resources/js/modules/post/hooks/usePostForm.ts`
- modificar: `resources/js/modules/post/components/forms/PostForm.tsx`
- modificar: `resources/js/modules/post/components/PostDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/hooks/usePostForm.ts resources/js/modules/post/components/forms/PostForm.tsx resources/js/modules/post/components/PostDialog.tsx && npx eslint resources/js/modules/post/hooks/usePostForm.ts resources/js/modules/post/components/forms/PostForm.tsx resources/js/modules/post/components/PostDialog.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-034: Arrastre y tipos de imagen fuera de `PostImageCard`

El estado de arrastrar pasa a `usePostImage` y `ACCEPTED_IMAGE_TYPES` a `constants/postImage.ts`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] `PostImageCard` no tiene estado propio.
- [ ] Borde: al soltar algo que no es un archivo se quita el resaltado y la imagen elegida se conserva.

**writeScope:**

- crear: `resources/js/modules/post/constants/postImage.ts`
- modificar: `resources/js/modules/post/hooks/usePostImage.ts`
- modificar: `resources/js/modules/post/components/forms/PostImageCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/constants/postImage.ts resources/js/modules/post/hooks/usePostImage.ts resources/js/modules/post/components/forms/PostImageCard.tsx && npx eslint resources/js/modules/post/constants/postImage.ts resources/js/modules/post/hooks/usePostImage.ts resources/js/modules/post/components/forms/PostImageCard.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-035: Medida del texto en `useClampedText`

El cálculo de si el texto se corta, con su `ResizeObserver`, sale de `PostText`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  

**Acceptance Criteria:**

- [ ] `PostText` no tiene `useState`, `useRef` ni `useLayoutEffect`.
- [ ] Borde: al cambiar el ancho se vuelve a medir, y un texto corto no muestra «Ver más».

**writeScope:**

- crear: `resources/js/modules/post/hooks/useClampedText.ts`
- modificar: `resources/js/modules/post/components/PostText.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/hooks/useClampedText.ts resources/js/modules/post/components/PostText.tsx && npx eslint resources/js/modules/post/hooks/useClampedText.ts resources/js/modules/post/components/PostText.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

**Fase 5. Publicaciones: componentes en carpetas**

### TASK-036: Partes de `PostImageCard`

`ImagePreview` (con su aviso de carga) e `ImageEmptyState` pasan a `forms/PostImagePreview.tsx` y `forms/PostImageEmptyState.tsx`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-034  

**Acceptance Criteria:**

- [ ] `PostImageCard.tsx` define un solo componente.
- [ ] Borde: una imagen que no se puede mostrar deja su nombre, y las direcciones temporales se liberan al cambiarla.

**writeScope:**

- crear: `resources/js/modules/post/components/forms/PostImagePreview.tsx`
- crear: `resources/js/modules/post/components/forms/PostImageEmptyState.tsx`
- modificar: `resources/js/modules/post/components/forms/PostImageCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/forms/PostImagePreview.tsx resources/js/modules/post/components/forms/PostImageEmptyState.tsx resources/js/modules/post/components/forms/PostImageCard.tsx && npx eslint resources/js/modules/post/components/forms/PostImagePreview.tsx resources/js/modules/post/components/forms/PostImageEmptyState.tsx resources/js/modules/post/components/forms/PostImageCard.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-037: `HomePostHeader` usa la entrada pública

Importa `PostDialog` por su ruta interna; pasa a `@/modules/post`, como pide la guía.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Review:** claude  

**Acceptance Criteria:**

- [ ] Ningún archivo de otro módulo importa rutas internas de `modules/post`.
- [ ] Borde: no aparece un ciclo de imports con `home`: la compilación termina y el inicio carga.

**writeScope:**

- modificar: `resources/js/modules/home/components/header/HomePostHeader.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/home/components/header/HomePostHeader.tsx && npx eslint resources/js/modules/home/components/header/HomePostHeader.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-038: Mover `PostDialog`

Pasa de `post/components/` a `post/components/dialog/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-033, TASK-037  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: al cerrar el diálogo el foco vuelve al botón que lo abrió.

**writeScope:**

- crear: `resources/js/modules/post/components/dialog/PostDialog.tsx`
- modificar: `resources/js/modules/post/index.ts`
- eliminar: `resources/js/modules/post/components/PostDialog.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/dialog/PostDialog.tsx resources/js/modules/post/index.ts && npx eslint resources/js/modules/post/components/dialog/PostDialog.tsx resources/js/modules/post/index.ts && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-039: Mover `PostCardMenu`

Pasa de `post/components/` a `post/components/card/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo. Aquí se cambia además su función de copiar por `useCopyLink`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-001  

**Acceptance Criteria:**

- [ ] Copiar enlace da el mismo resultado y los mismos avisos que hoy.
- [ ] Borde: si no se puede copiar, sale el aviso de error.

**writeScope:**

- crear: `resources/js/modules/post/components/card/PostCardMenu.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`
- eliminar: `resources/js/modules/post/components/PostCardMenu.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/card/PostCardMenu.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/card/PostCardMenu.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-040: Mover `PostText`

Pasa de `post/components/` a `post/components/card/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-035, TASK-039  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/post/components/card/PostText.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`
- eliminar: `resources/js/modules/post/components/PostText.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/card/PostText.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/card/PostText.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-041: Mover `PostLikeButton`

Pasa de `post/components/` a `post/components/ui/`, sin cambiar lo que hace. Se crea el archivo nuevo, se cambia el import y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-040  

**Acceptance Criteria:**

- [ ] Solo cambian la carpeta y las rutas de los imports.
- [ ] Borde: no queda ningún import de la ruta antigua.

**writeScope:**

- crear: `resources/js/modules/post/components/ui/PostLikeButton.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`
- eliminar: `resources/js/modules/post/components/PostLikeButton.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/ui/PostLikeButton.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/ui/PostLikeButton.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-042: `PostImage` en su archivo

La imagen de la publicación, con su aviso si falla, sale de `PostCard.tsx` a `card/`. Conserva su único estado, que es solo visual.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-041  

**Acceptance Criteria:**

- [ ] `PostCard.tsx` no define `PostImage`.
- [ ] Borde: una imagen que no carga deja el aviso con el mismo alto, sin mover la lista.

**writeScope:**

- crear: `resources/js/modules/post/components/card/PostImage.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/card/PostImage.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/card/PostImage.tsx resources/js/modules/post/components/PostCard.tsx && npm run types
```

### TASK-043: `PostSummaryCard` y `FullPostCard` en sus archivos

Las dos formas de la tarjeta pasan a `card/`, y `PostCard` queda como la pieza que elige con `isFullView`.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-042  

**Acceptance Criteria:**

- [ ] `PostCard.tsx` define un solo componente y su API no cambia.
- [ ] Borde: una publicación con el autor eliminado y sin imagen se ve igual en las dos formas.

**writeScope:**

- crear: `resources/js/modules/post/components/card/PostSummaryCard.tsx`
- crear: `resources/js/modules/post/components/card/FullPostCard.tsx`
- modificar: `resources/js/modules/post/components/PostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/card/PostSummaryCard.tsx resources/js/modules/post/components/card/FullPostCard.tsx resources/js/modules/post/components/PostCard.tsx && npx eslint resources/js/modules/post/components/card/PostSummaryCard.tsx resources/js/modules/post/components/card/FullPostCard.tsx resources/js/modules/post/components/PostCard.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php
```

### TASK-044: Mover `PostCard`

Pasa a `card/`. Se cambian los imports de `Show.tsx` y del índice y se borra el archivo antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-006, TASK-038, TASK-043  

**Acceptance Criteria:**

- [ ] `@/modules/post` exporta lo mismo que hoy: `PostCard`, `PostDialog`, `useRefreshOpenedPost` y los tipos.
- [ ] No quedan archivos sueltos en `post/components/`.
- [ ] Borde: la posición del inicio se recupera al volver atrás.

**writeScope:**

- crear: `resources/js/modules/post/components/card/PostCard.tsx`
- modificar: `resources/js/modules/post/index.ts`
- modificar: `resources/js/modules/post/Show.tsx`
- eliminar: `resources/js/modules/post/components/PostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/card/PostCard.tsx resources/js/modules/post/index.ts resources/js/modules/post/Show.tsx && npx eslint resources/js/modules/post/components/card/PostCard.tsx resources/js/modules/post/index.ts resources/js/modules/post/Show.tsx && npm run types && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/FeedScrollRestorationBrowserTest.php
```

**Fase 6. Cierre**

### TASK-045: Error sin conexión al publicar

Añadida por el usuario el 2026-12-29 al revisar la fase 5; es la única tarea que cambia lo que ve la persona. Si se corta la conexión al publicar, el diálogo conservaba el texto sin decir nada. Ahora `usePostForm` guarda el error, `PostDialog` lo muestra encima de los botones y el texto está en `lang/{en,es}/post/form.php`. Al ser un cambio de comportamiento toca más de 3 archivos: los dos idiomas y su prueba van juntos.

**Type:** fix  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-044  

**Acceptance Criteria:**

- [ ] El mensaje sale con `role="alert"` en los dos idiomas y el borrador se conserva.
- [ ] El siguiente intento publica con normalidad.
- [ ] Borde: el mensaje no sigue ahí al cerrar y volver a abrir.

**writeScope:**

- modificar: `resources/js/modules/post/hooks/usePostForm.ts`
- modificar: `resources/js/modules/post/components/dialog/PostDialog.tsx`
- modificar: `lang/en/post/form.php`
- modificar: `lang/es/post/form.php`
- modificar: `app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post && npx eslint resources/js/modules/post && npm run types && vendor/bin/pint --dirty --format agent && php artisan test --compact tests/Feature/Translation && npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostDialogBrowserTest.php
```

### TASK-046: Documentar la estructura nueva

`content.md` recoge las carpetas, los hooks y los datos de los dos módulos. `frontend.md` actualiza el ejemplo del índice, añade `constants/` y las subcarpetas de `components/` (`card`, `dialog`, `forms`, `skeleton`, `thread`, `ui`) y nombra `useCopyLink`.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-005, TASK-032, TASK-045  

**Acceptance Criteria:**

- [ ] Todas las rutas que citan los dos documentos existen.
- [ ] Borde: `CLAUDE.md` y la habilidad del proyecto siguen siendo ciertos; `constants/commentContent.ts` no se mueve.

**writeScope:**

- modificar: `docs/architecture/modules/content.md`
- modificar: `docs/architecture/frontend.md`

**validateCommand:**

```bash
git diff --check -- docs && ! grep -rnE 'CommentLoadStates|components/PostCard"|components/PostDialog"' docs/architecture
```

### TASK-047: Comprobación final

Todas las puertas, la suite completa, las pruebas de navegador y, al final, `composer doctor`. Se comparan en claro, oscuro y móvil la publicación, el inicio y el diálogo de crear con capturas hechas antes de TASK-001: no debe haber diferencias. Los resultados se anotan en este plan.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-009, TASK-036, TASK-046  

**Acceptance Criteria:**

- [x] Pint, Rector (caché, dry y apply), PHPStan, Prettier, ESLint, tipos y las dos compilaciones pasan, y ESLint no da más avisos que los 18 de antes.
- [x] `composer test` y `composer test:browser` pasan sin cambiar ninguna prueba salvo la de TASK-006 y la que añade el error sin conexión, y las capturas son iguales.
- [x] Borde: `composer doctor` es lo último que se ejecuta y termina sin fallos.

**writeScope:**

- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.md`
- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.json`

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build:ssr && composer test && composer test:browser && composer doctor
```

### Fase 7. Rediseño al estilo de X

### TASK-048: Compartir `useClampedText`

La ventana de comentar también recorta un texto largo, así que el hook pasa a `shared/hooks/` y se borra el antiguo.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] `PostText` funciona igual desde el nuevo import.
- [ ] Borde: no queda ningún archivo en la ruta antigua.

**writeScope:**

- crear: `resources/js/shared/hooks/useClampedText.ts`
- modificar: `resources/js/shared/hooks/index.ts`
- modificar: `resources/js/modules/post/components/card/PostText.tsx`
- eliminar: `resources/js/modules/post/hooks/useClampedText.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/shared/hooks/useClampedText.ts resources/js/shared/hooks/index.ts resources/js/modules/post/components/card/PostText.tsx && npx eslint resources/js/shared/hooks/useClampedText.ts resources/js/shared/hooks/index.ts resources/js/modules/post/components/card/PostText.tsx && npm run types
```

### TASK-049: La publicación, sin tarjeta propia

`FullPostCard` pierde el borde y los contadores, y la fecha baja debajo del contenido. Los contadores pasan a `PostActions`: comentarios (un botón que avisa a quien lo usa) y me gusta.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] La fecha va después del texto y de la imagen.
- [ ] Borde: sin comentarios ni me gusta, los botones no muestran un cero, pero su nombre accesible sí dice qué son.

**writeScope:**

- crear: `resources/js/modules/post/components/ui/PostActions.tsx`
- modificar: `resources/js/modules/post/components/card/FullPostCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/components/ui/PostActions.tsx resources/js/modules/post/components/card/FullPostCard.tsx && npx eslint resources/js/modules/post/components/ui/PostActions.tsx resources/js/modules/post/components/card/FullPostCard.tsx && npm run types
```

### TASK-050: Textos nuevos

Nombre accesible de abrir la ventana, su cierre y «Ver más», en los dos idiomas.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] Las pruebas de traducción pasan.
- [ ] Borde: `en` y `es` tienen las mismas claves.

**writeScope:**

- modificar: `lang/en/comment/thread.php`
- modificar: `lang/es/comment/thread.php`

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Translation
```

### TASK-051: Campo sin borde que se abre

El campo de comentar ocupa una línea y, al recibir el foco, se abre y deja debajo el contador y el botón. Se queda abierto al perder el foco, para que la página no se mueva justo cuando se pulsa otra cosa. `CommentField` y `CommentComposerActions` se comparten con la ventana y con la edición.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] Comentar y editar funcionan igual, con sus errores y su contador.
- [ ] El foco se nota por el cursor y el campo no tiene borde ni sombra en claro ni en oscuro.
- [ ] Borde: pasar del límite muestra el contador en rojo y desactiva el botón.

**writeScope:**

- crear: `resources/js/modules/comment/components/forms/CommentField.tsx`
- crear: `resources/js/modules/comment/components/forms/CommentComposerActions.tsx`
- modificar: `resources/js/modules/comment/components/forms/CommentComposer.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/forms/CommentField.tsx resources/js/modules/comment/components/forms/CommentComposerActions.tsx resources/js/modules/comment/components/forms/CommentComposer.tsx && npx eslint resources/js/modules/comment/components/forms/CommentField.tsx resources/js/modules/comment/components/forms/CommentComposerActions.tsx resources/js/modules/comment/components/forms/CommentComposer.tsx && npm run types
```

### TASK-052: El campo sirve para la ventana

`useCommentComposer` acepta un texto inicial al comentar y responder, vacía el campo al publicar y deja el foco inicial de la ventana a quien la abre.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-051  

**Acceptance Criteria:**

- [ ] Editar sigue llevando el foco al campo.
- [ ] Borde: Escape solo cancela la edición; en la ventana lo gestiona el diálogo.

**writeScope:**

- modificar: `resources/js/modules/comment/hooks/forms/useCommentComposer.ts`
- modificar: `resources/js/modules/comment/types/commentComposer.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/forms/useCommentComposer.ts resources/js/modules/comment/types/commentComposer.ts && npx eslint resources/js/modules/comment/hooks/forms/useCommentComposer.ts resources/js/modules/comment/types/commentComposer.ts && npm run types
```

### TASK-053: Ventana de comentar y responder

`CommentComposerDialog` muestra arriba el texto original, una línea hasta la foto propia, «Respondiendo a…» y el campo. `QuotedMessage` recorta el original a 6 líneas con «Ver más». En móvil ocupa toda la pantalla.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-048, TASK-050, TASK-052  

**Acceptance Criteria:**

- [ ] Al abrir, el foco está en el campo; al cerrar, vuelve al botón.
- [ ] Un error conserva el texto y se ve dentro de la ventana.
- [ ] Borde: no se cierra mientras se publica.

**writeScope:**

- crear: `resources/js/modules/comment/components/dialog/CommentComposerDialog.tsx`
- crear: `resources/js/modules/comment/components/dialog/QuotedMessage.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/dialog/CommentComposerDialog.tsx resources/js/modules/comment/components/dialog/QuotedMessage.tsx && npx eslint resources/js/modules/comment/components/dialog/CommentComposerDialog.tsx resources/js/modules/comment/components/dialog/QuotedMessage.tsx && npm run types
```

### TASK-054: Una sola columna

`Show` junta la barra «Publicación», la publicación y los comentarios en un solo recuadro. El selector de orden pasa a la fila de contadores, el título «Comentarios» queda para lectores de pantalla y el icono de comentarios abre la ventana.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-049, TASK-053  

**Acceptance Criteria:**

- [ ] El orden y el comentario enlazado funcionan igual.
- [ ] Borde: sin comentarios, la fila no muestra el selector.

**writeScope:**

- modificar: `resources/js/modules/post/Show.tsx`
- modificar: `resources/js/modules/comment/components/thread/CommentThread.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/post/Show.tsx resources/js/modules/comment/components/thread/CommentThread.tsx && npx eslint resources/js/modules/post/Show.tsx resources/js/modules/comment/components/thread/CommentThread.tsx && npm run types
```

### TASK-055: Línea curva y foto más pequeña

`CommentThreadCurve` une el comentario padre con lo primero que tiene debajo. Las respuestas llevan la foto de 32 px.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-047  

**Acceptance Criteria:**

- [ ] La curva acaba a la altura del centro de la foto.
- [ ] Borde: un comentario eliminado conserva su línea.

**writeScope:**

- crear: `resources/js/modules/comment/components/ui/CommentThreadCurve.tsx`
- modificar: `resources/js/modules/comment/components/card/CommentCard.tsx`
- modificar: `resources/js/modules/comment/components/card/DeletedCommentCard.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/ui/CommentThreadCurve.tsx resources/js/modules/comment/components/card/CommentCard.tsx resources/js/modules/comment/components/card/DeletedCommentCard.tsx && npx eslint resources/js/modules/comment/components/ui/CommentThreadCurve.tsx resources/js/modules/comment/components/card/CommentCard.tsx resources/js/modules/comment/components/card/DeletedCommentCard.tsx && npm run types
```

### TASK-056: Borradores de las respuestas

`useCommentDrafts` guarda lo escrito al cerrar la ventana, por comentario, y `useCommentReplyThread` abre la ventana en vez del campo.

**Type:** feature  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-052  

**Acceptance Criteria:**

- [ ] Cerrar y volver a abrir conserva el texto de cada comentario.
- [ ] Borde: cambiar el orden no pierde los borradores; publicar borra el suyo.

**writeScope:**

- crear: `resources/js/modules/comment/hooks/thread/useCommentDrafts.ts`
- modificar: `resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/hooks/thread/useCommentDrafts.ts resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts && npx eslint resources/js/modules/comment/hooks/thread/useCommentDrafts.ts resources/js/modules/comment/hooks/thread/useCommentReplyThread.ts && npm run types
```

### TASK-057: Respuestas a la derecha, línea A

Las respuestas se alinean con el texto del padre: curva en la primera y línea recta entre las demás. «Mostrar respuestas», la carga y su error usan la curva cuando son lo primero. La ventana sustituye al campo del hilo.

**Type:** feature  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-053, TASK-055, TASK-056  

**Acceptance Criteria:**

- [ ] La última respuesta no deja una línea suelta.
- [ ] Borde: con una sola respuesta solo hay curva.

**writeScope:**

- modificar: `resources/js/modules/comment/components/thread/CommentReplies.tsx`
- modificar: `resources/js/modules/comment/components/thread/CommentRepliesActions.tsx`
- modificar: `resources/js/modules/comment/components/thread/LinkedComment.tsx`
- eliminar: `resources/js/modules/comment/components/thread/CommentReplyComposer.tsx`

**validateCommand:**

```bash
npx prettier --check resources/js/modules/comment/components/thread/CommentReplies.tsx resources/js/modules/comment/components/thread/CommentRepliesActions.tsx resources/js/modules/comment/components/thread/LinkedComment.tsx && npx eslint resources/js/modules/comment/components/thread/CommentReplies.tsx resources/js/modules/comment/components/thread/CommentRepliesActions.tsx resources/js/modules/comment/components/thread/LinkedComment.tsx && npm run types
```

### TASK-058: Pruebas de navegador

`PostThreadBrowserTest` responde desde la ventana y comprueba el icono, el foco y el borrador, en escritorio y móvil.

**Type:** test  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-054, TASK-057  

**Acceptance Criteria:**

- [ ] Pasan en los dos tamaños.
- [ ] Borde: cerrar la ventana con texto y volver a abrirla lo conserva.

**writeScope:**

- modificar: `app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php`

**validateCommand:**

```bash
npm run build && vendor/bin/pest --compact app/Modules/Post/Tests/Browser/PostThreadBrowserTest.php app/Modules/Comment/Tests/Browser/LinkedCommentBrowserTest.php
```

### TASK-059: Documentar el rediseño

`content.md` describe la columna, el campo, la ventana, los borradores y las líneas.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-058  

**Acceptance Criteria:**

- [ ] Las rutas citadas existen.
- [ ] Borde: `CLAUDE.md` sigue siendo cierto.

**writeScope:**

- modificar: `docs/architecture/modules/content.md`

**validateCommand:**

```bash
git diff --check -- docs
```

### TASK-060: Comprobación final del rediseño

Todas las puertas, la suite completa, las pruebas de navegador y, al final, `composer doctor`, con revisión visual en claro, oscuro y móvil. Los resultados se anotan en este plan.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-059  

**Acceptance Criteria:**

- [x] Todas las puertas pasan y ESLint no da más de 18 avisos.
- [x] `composer test` y `composer test:browser` pasan.
- [x] Borde: `composer doctor` es lo último que se ejecuta y termina sin fallos.

**writeScope:**

- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.md`
- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.json`

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build:ssr && composer test && composer test:browser && composer doctor
```

**Fase 8. Imágenes de las publicaciones privadas**

### TASK-061: Disco privado para las imágenes de las publicaciones

La colección `posts_images` se guarda en `media-library.private_disk_name` (`MEDIA_PRIVATE_DISK`, `local` por defecto). `private-media` es un disco S3 privado con su propio bucket.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-060  

**Acceptance Criteria:**

- [x] Una imagen nueva se guarda en `storage/app/private/posts/` y no en el disco público.
- [x] Borde: el bucket privado nunca toma el valor del bucket público.

**writeScope:**

- modificar: `config/filesystems.php`
- modificar: `config/media-library.php`
- modificar: `app/Modules/Post/Models/Post.php`

**validateCommand:**

```bash
php artisan test --compact tests/Feature/MediaLibrary
```

### TASK-062: Respuesta de una imagen privada

`PrivateMediaResponse` envía el archivo con ETag y sin caché compartida; `HandlesSubresource` evita que la petición de una imagen quede como página anterior o como destino tras iniciar sesión.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-061  

**Acceptance Criteria:**

- [x] Una imagen sin cambios responde 304.
- [x] Borde: un archivo que falta en el disco responde 404.

**writeScope:**

- crear: `app/Support/MediaLibrary/PrivateMediaResponse.php`
- crear: `app/Http/Middleware/HandlesSubresource.php`

**validateCommand:**

```bash
php artisan test --compact app/Modules/Post/Tests/Crud/PostImageTest.php
```

### TASK-063: Ruta de la imagen con la regla de amistad

`posts.image` responde solo a quien puede ver la publicación, y `PostResource` envía esa ruta.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Review:** claude  
**Depends on:** TASK-062  

**Acceptance Criteria:**

- [x] El autor y sus amigos activos ven la imagen.
- [x] Borde: quien dejó de ser amigo recibe 404 con la misma dirección.

**writeScope:**

- modificar: `app/Modules/Post/routes/routes.php`
- modificar: `app/Modules/Post/Controllers/PostController.php`
- modificar: `app/Modules/Post/Resources/PostResource.php`

**validateCommand:**

```bash
php artisan test --compact app/Modules/Post/Tests/Crud/PostImageTest.php
```

### TASK-064: Ruta de la imagen en el panel

`filament.admin.posts.image` usa el guard del panel, exige 2FA y pasa por `PostPolicy::view()`.

**Type:** feature  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-062  

**Acceptance Criteria:**

- [x] Quien puede ver publicaciones en el panel ve la imagen.
- [x] Borde: un administrador sin ese permiso recibe 403.

**writeScope:**

- crear: `app/Modules/Admin/Controllers/PostImageController.php`
- crear: `app/Modules/Admin/Filament/Concerns/ReadsPostImageUrl.php`
- modificar: `app/Modules/Admin/Providers/AdminPanelProvider.php`

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Controllers
```

### TASK-065: Las tablas y la ficha del panel usan la ruta nueva

Las tres pantallas leen la dirección de `ReadsPostImageUrl`.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-064  

**Acceptance Criteria:**

- [x] Las tres pantallas muestran la imagen.
- [x] Borde: sin imagen, sigue la imagen por defecto.

**writeScope:**

- modificar: `app/Modules/Admin/Filament/Resources/Posts/Tables/PostsTable.php`
- modificar: `app/Modules/Admin/Filament/Resources/Posts/Schemas/PostInfolist.php`
- modificar: `app/Modules/Admin/Filament/Resources/Users/RelationManagers/PostsRelationManager.php`

**validateCommand:**

```bash
php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/Posts
```

### TASK-066: Limpieza de imágenes locales

`app:clean-media-library-folders` vacía también `storage/app/private/posts`.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-061  

**Acceptance Criteria:**

- [x] Borra las imágenes privadas de las publicaciones.
- [x] Borde: no toca nada más de `storage/app/private`, como los informes.

**writeScope:**

- modificar: `app/Console/Commands/MediaLibraryCleanFoldersCommand.php`
- modificar: `tests/Feature/MediaLibrary/MediaLibraryCleanFoldersCommandTest.php`

**validateCommand:**

```bash
php artisan test --compact tests/Feature/MediaLibrary
```

### TASK-067: Pruebas de acceso a las imágenes

Quién ve la imagen en la aplicación y en el panel, y la configuración del disco. Las pruebas que ya guardan imágenes pasan al disco privado en el mismo cambio.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-063, TASK-065, TASK-066  

**Acceptance Criteria:**

- [x] Cubre autor, amigo, desconocido, amigo suspendido e invitado.
- [x] Borde: la petición de un invitado no cambia el destino tras iniciar sesión.

**writeScope:**

- crear: `app/Modules/Post/Tests/Crud/PostImageTest.php`
- crear: `app/Modules/Admin/Tests/Controllers/PostImageControllerTest.php`
- modificar: `tests/Feature/MediaLibrary/MediaDiskConfigurationTest.php`

**validateCommand:**

```bash
php artisan test --compact app/Modules/Post/Tests/Crud/PostImageTest.php
```

### TASK-068: Documentación de las imágenes privadas

Variables, discos y rutas.

**Type:** docs  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Review:** claude  
**Depends on:** TASK-067  

**Acceptance Criteria:**

- [x] Explica qué imágenes son públicas y cuáles privadas.
- [x] Borde: avisa de que el bucket privado no puede ser el público.

**writeScope:**

- modificar: `.env.example`
- modificar: `docs/development/environment.md`
- modificar: `docs/architecture/infrastructure.md`

**validateCommand:**

```bash
git diff --check -- docs .env.example
```

### TASK-069: Comprobación final de las imágenes privadas

Todas las puertas, las dos suites y, al final, `composer doctor`. Los resultados se anotan en este plan.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Review:** claude  
**Depends on:** TASK-068  

**Acceptance Criteria:**

- [x] Todas las puertas y las dos suites pasan.
- [x] Borde: `composer doctor` es lo último que se ejecuta.

**writeScope:**

- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.md`
- modificar: `.ulpi/plans/soc-111-post-page-comments-redesign/soc-111-post-comment-modules-refactor.json`

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build:ssr && composer test && composer test:browser && composer doctor
```

## Failure Modes

- **Un hook cambia el orden de los efectos:** el foco del comentario enlazado depende de cuándo cargan las respuestas. TASK-011 ejecuta `LinkedCommentBrowserTest`.
- **El borrador de la publicación se pierde:** el formulario debe vivir en `PostDialog`, que no se desmonta al cerrar, y no en `PostForm`.
- **Queda una ruta antigua:** cada mudanza borra su archivo y los tipos fallan si algo lo importa todavía.
- **Las pruebas de navegador usan la compilación:** hay que ejecutar `npm run build` antes, o prueban el código anterior.
- **Ciclo de imports** entre `home` y `post` al usar la entrada pública: TASK-037 lo comprueba.

## Ship Cut

Se puede parar al terminar cualquier tarea, porque todas dejan la aplicación igual. Los cortes más limpios son TASK-012 (los comentarios con su lógica en hooks), TASK-032 (comentarios completo) y TASK-044 (publicaciones completo). Las tareas P2 son las menos urgentes; TASK-018 y TASK-019 van siempre juntas.

## Test Coverage Map

| Área | Pruebas |
| --- | --- |
| Comentar, responder, editar, eliminar y ordenar | PostThreadBrowserTest |
| Comentario enlazado | LinkedCommentBrowserTest |
| Crear publicación e imagen | PostDialogBrowserTest |
| Volver al inicio | FeedScrollRestorationBrowserTest |
| Textos y claves | FrontendTranslationKeysTest, SettingHardcodedTextTest |
| Sin prueba propia, se revisa a mano | Copiar enlace sin permiso, fallo de red y 429 al eliminar, arrastrar una imagen |

## Execution Summary

- Tareas: 69
- Ruta crítica: TASK-011 → TASK-013 → TASK-014 → TASK-015 → TASK-016 → TASK-017 → TASK-018 → TASK-019 → TASK-020 → TASK-021 → TASK-023 → TASK-024 → TASK-025 → TASK-026 → TASK-027 → TASK-028 → TASK-029 → TASK-030 → TASK-031 → TASK-032 → TASK-046 → TASK-047 → TASK-051 → TASK-052 → TASK-053 → TASK-054 → TASK-058 → TASK-059 → TASK-060 → TASK-061 → TASK-062 → TASK-064 → TASK-065 → TASK-067 → TASK-068 → TASK-069
- Capa 1: TASK-001, TASK-006, TASK-007, TASK-011, TASK-012, TASK-034, TASK-035, TASK-037
- Capa 2: TASK-002, TASK-008, TASK-010, TASK-013, TASK-022, TASK-036, TASK-039
- Capa 3: TASK-003, TASK-004, TASK-009, TASK-014, TASK-033, TASK-040
- Capa 4: TASK-005, TASK-015, TASK-038, TASK-041
- Capa 5: TASK-016, TASK-042
- Capa 6: TASK-017, TASK-043
- Capa 7: TASK-018, TASK-044
- Capa 8: TASK-019, TASK-045
- Capa 9: TASK-020
- Capa 10: TASK-021
- Capa 11: TASK-023
- Capa 12: TASK-024
- Capa 13: TASK-025
- Capa 14: TASK-026
- Capa 15: TASK-027
- Capa 16: TASK-028
- Capa 17: TASK-029
- Capa 18: TASK-030
- Capa 19: TASK-031
- Capa 20: TASK-032
- Capa 21: TASK-046
- Capa 22: TASK-047
- Capa 23: TASK-048, TASK-049, TASK-050, TASK-051, TASK-055
- Capa 24: TASK-052
- Capa 25: TASK-053, TASK-056
- Capa 26: TASK-054, TASK-057
- Capa 27: TASK-058
- Capa 28: TASK-059
- Capa 29: TASK-060
- Capa 30: TASK-061
- Capa 31: TASK-062, TASK-066
- Capa 32: TASK-063, TASK-064
- Capa 33: TASK-065
- Capa 34: TASK-067
- Capa 35: TASK-068
- Capa 36: TASK-069

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [
    "TASK-001"
  ],
  "TASK-003": [
    "TASK-002"
  ],
  "TASK-004": [
    "TASK-002"
  ],
  "TASK-005": [
    "TASK-003",
    "TASK-004"
  ],
  "TASK-006": [],
  "TASK-007": [],
  "TASK-008": [
    "TASK-007"
  ],
  "TASK-009": [
    "TASK-008"
  ],
  "TASK-010": [
    "TASK-001"
  ],
  "TASK-011": [],
  "TASK-012": [],
  "TASK-013": [
    "TASK-011"
  ],
  "TASK-014": [
    "TASK-013"
  ],
  "TASK-015": [
    "TASK-010",
    "TASK-014"
  ],
  "TASK-016": [
    "TASK-015"
  ],
  "TASK-017": [
    "TASK-006",
    "TASK-016"
  ],
  "TASK-018": [
    "TASK-017"
  ],
  "TASK-019": [
    "TASK-018"
  ],
  "TASK-020": [
    "TASK-019"
  ],
  "TASK-021": [
    "TASK-020"
  ],
  "TASK-022": [
    "TASK-011"
  ],
  "TASK-023": [
    "TASK-021",
    "TASK-022"
  ],
  "TASK-024": [
    "TASK-023"
  ],
  "TASK-025": [
    "TASK-024"
  ],
  "TASK-026": [
    "TASK-025"
  ],
  "TASK-027": [
    "TASK-026"
  ],
  "TASK-028": [
    "TASK-012",
    "TASK-027"
  ],
  "TASK-029": [
    "TASK-028"
  ],
  "TASK-030": [
    "TASK-029"
  ],
  "TASK-031": [
    "TASK-030"
  ],
  "TASK-032": [
    "TASK-031"
  ],
  "TASK-033": [
    "TASK-002"
  ],
  "TASK-034": [],
  "TASK-035": [],
  "TASK-036": [
    "TASK-034"
  ],
  "TASK-037": [],
  "TASK-038": [
    "TASK-033",
    "TASK-037"
  ],
  "TASK-039": [
    "TASK-001"
  ],
  "TASK-040": [
    "TASK-035",
    "TASK-039"
  ],
  "TASK-041": [
    "TASK-040"
  ],
  "TASK-042": [
    "TASK-041"
  ],
  "TASK-043": [
    "TASK-042"
  ],
  "TASK-044": [
    "TASK-006",
    "TASK-038",
    "TASK-043"
  ],
  "TASK-045": [
    "TASK-044"
  ],
  "TASK-046": [
    "TASK-005",
    "TASK-032",
    "TASK-045"
  ],
  "TASK-047": [
    "TASK-009",
    "TASK-036",
    "TASK-046"
  ],
  "TASK-048": [
    "TASK-047"
  ],
  "TASK-049": [
    "TASK-047"
  ],
  "TASK-050": [
    "TASK-047"
  ],
  "TASK-051": [
    "TASK-047"
  ],
  "TASK-052": [
    "TASK-051"
  ],
  "TASK-053": [
    "TASK-048",
    "TASK-050",
    "TASK-052"
  ],
  "TASK-054": [
    "TASK-049",
    "TASK-053"
  ],
  "TASK-055": [
    "TASK-047"
  ],
  "TASK-056": [
    "TASK-052"
  ],
  "TASK-057": [
    "TASK-053",
    "TASK-055",
    "TASK-056"
  ],
  "TASK-058": [
    "TASK-054",
    "TASK-057"
  ],
  "TASK-059": [
    "TASK-058"
  ],
  "TASK-060": [
    "TASK-059"
  ],
  "TASK-061": [
    "TASK-060"
  ],
  "TASK-062": [
    "TASK-061"
  ],
  "TASK-063": [
    "TASK-062"
  ],
  "TASK-064": [
    "TASK-062"
  ],
  "TASK-065": [
    "TASK-064"
  ],
  "TASK-066": [
    "TASK-061"
  ],
  "TASK-067": [
    "TASK-063",
    "TASK-065",
    "TASK-066"
  ],
  "TASK-068": [
    "TASK-067"
  ],
  "TASK-069": [
    "TASK-068"
  ]
}
```

## Results

Comprobación final del 2026-12-29.

- Rector (caché, dry y apply), Pint, PHPStan, Prettier y tipos: sin fallos ni cambios.
- ESLint: 0 errores y 18 avisos, los mismos que antes.
- `npm run build:ssr` (las dos compilaciones): correcto.
- `composer test`: 4509 pruebas pasan.
- `composer test:browser`: 76 de 76 pruebas pasan (74 de antes y la del error sin conexión en dos idiomas).
- `composer doctor`: termina sin fallos. La primera vez falló por 2 avisos de seguridad en dependencias; con la aprobación del usuario se actualizaron `livewire/livewire` 4.4.14 y `nette/php-generator` 4.2.7, y se repitieron Rector, Pint, PHPStan y las dos suites.

Comparación visual:

- Tras la fase 5, en la sesión del usuario: la publicación en claro y el inicio en claro, iguales a las capturas de antes.
- Tras TASK-045, con datos de prueba porque la sesión había caducado: publicación, inicio y diálogo de crear en claro, oscuro y móvil claro. El aspecto es el mismo; la comparación es visual, no píxel a píxel.
- Única diferencia, buscada: el error sin conexión encima de los botones del diálogo.

Notas:

- TASK-021 pedía `CommentReplies` por debajo de unas 150 líneas y quedó en 176: lo que resta son props y valores del hook.

### Fase 7

Comprobación final del 2026-12-29.

- Rector (caché, dry y apply), Pint, PHPStan, Prettier y tipos: sin fallos ni cambios. ESLint: 0 errores y 18 avisos.
- `npm run build:ssr` (las dos compilaciones): correcto.
- `composer test`: 4509 pruebas pasan.
- `composer test:browser`: 78 de 78 pruebas pasan (2 nuevas: comentar desde el icono y el borrador al cambiar el orden).
- `composer doctor`: termina sin fallos.

Revisión visual:

- Con datos de prueba, en claro, oscuro y móvil: la publicación, el campo cerrado y abierto, las respuestas, el comentario enlazado, las dos ventanas, el error sin conexión y la edición. Coinciden con los mockups.
- La fecha usa el formato largo de la aplicación («29 de diciembre del 2026, 3:52 PM»); el mockup ponía antes la hora.

Notas:

- Las pruebas encontraron un fallo durante el cambio: con `overflow-hidden`, el recuadro se encogía a la altura de la pantalla y cortaba los comentarios. Está corregido y explicado en `content.md`.
- TASK-050 tocó también `lang/{en,es}/post/card.php`, y TASK-053, `types/comment.ts`.
- `CommentReplies` queda en 188 líneas y `CommentThread` en 182.

### Fase 8

- `composer test`: 4527 pruebas pasan. `composer test:browser`: 78 pasan.
- Rector, Pint, PHPStan, Prettier, ESLint (0 errores y los 18 avisos de siempre), tipos y `build:ssr` pasan.
- Después de las suites solo cambió el tipo de retorno de dos controladores, que pidió PHPStan; se repitieron las pruebas de imágenes.
- Las imágenes guardadas antes siguen en el disco público: hacen falta `php artisan app:clean-media-library-folders`, que las borra, y `php artisan migrate:fresh --seed`.
- Doce archivos de pruebas que ya guardaban imágenes de publicaciones, y `bootstrap/app.php` para el orden del middleware, cambiaron además de los archivos previstos.
