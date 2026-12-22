# Plan: SOC-107: Pulido de la interfaz de la Cola

> **Nota:** Este plan existe solo para no corregir el plan original (soc-107-monitoring-pages-redesign), cuya sección de la Cola (TASK-001 a TASK-012) ya está terminada. Sus ids son propios de este plan y no se cruzan con los del original. Se ejecuta antes de TASK-013 (mockup de Incidentes) del plan original.

Issue: SOC-107 (subtarea de SOC-104) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Revisión del plan: v1

## Overview

Pulido de la Cola tras revisarla en el navegador, según el mockup aprobado el 2026-12-22: la tarjeta «Colas» vuelve a la tabla compacta del mockup original también con una sola cola y su barra de espera toma tres tonos; la tabla de trabajos fallidos lleva un ícono rojo; en el detalle de un fallido, «Datos del trabajo» pasa a grupos con ícono y color, filas etiqueta-valor y una barra de intentos, y «Traza completa» deja el ícono gris.

**Forma de trabajo:** En la rama soc-107-improvement-redesign-the-queue-incidents-system-and, dentro de gitbutler/workspace (sin cambiar de rama; el usuario hace los commits). Una tarea a la vez; al terminar se resume y se pausa. Cada tarea PHP pasa Pint, Rector (clear-cache, dry, apply), PHPStan y solo sus propias pruebas, en secuencia. La suite completa y `composer doctor` corren solo en los cierres de cada ronda: TASK-008 (primera ronda, hecha) y TASK-016 (lista de colas).

## Diseño aprobado

- Colas: tabla siempre; barra verde dentro del límite, ámbar por encima del 75 %, roja con alerta al superarlo; 0 s con un mínimo verde visible; sin límite, barra vacía y texto.
- Trabajos fallidos: ícono de alerta en rojo (`danger`) en el encabezado; el resto de la tabla sin cambios.
- Datos del trabajo: ícono `info`; grupos con ícono propio (Ejecución `info`, Intentos `warning`, Identificador `violet`: el color del panel es el mismo ámbar que `warning`, cambio hecho en TASK-007); «Usados 3 de 3» con barra; fechas con «hace…»; «Sin definir» tenue; sin botón de copiar el ID.
- Traza completa: ícono con color (`info`) en vez de gris.
- Segunda ronda (aprobada el 2026-12-22): la tarjeta «Colas» deja la tabla de Filament y pasa a una lista propia; cada cola es una franja con punto de estado (verde, ámbar, rojo o gris sin límite) y nombre, la espera con su texto, el límite a la derecha y la barra a todo su ancho, y tres cifras con su etiqueta debajo y los ceros en gris; las colas van de la más urgente a la menos; sin espera, «Sin espera» en verde; en móvil la franja se apila.

## Non-Goals

- No se cambia el resumen de la Cola, la gráfica ni las acciones de reintentar y descartar.
- No se toca el plan original ni sus tareas pendientes (Incidentes, Sistema, Reportes, Escritorio).
- No se agrega un botón de copiar el ID.

## Existing Code Leverage

- `app/Modules/Admin/Filament/Concerns/HasDashboardHeadingIcon.php`: encabezados con ícono de las tarjetas.
- `app/Modules/Admin/UI/Views/filament/queue/queue-wait.blade.php`: barra de espera de la cola.
- `app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php`: `dataGroups()` con los grupos de datos del trabajo.
- `app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`: escenarios de navegador de la Cola.

## Tasks

### TASK-001: Textos del pulido de la Cola

Agregar a los dos idiomas los textos nuevos del mockup aprobado: la fila «Usados» de los intentos (con su lectura «3 de 3») y la etiqueta de la barra de intentos para lectores de pantalla. No se borra ninguna clave todavía; las que sobren se quitan en TASK-006. Hecho el 2026-12-22: `detail.fields.attempts_used` («Usados» / «Used») y `detail.attempts_bar` («Intentos usados: :attempts de :max») en los dos idiomas; la lectura «3 de 3» reusa `detail.attempts_of`.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] Las claves nuevas existen en `es` y `en` con los mismos nombres.
- [ ] Borde: las pruebas de paridad y de textos fijos siguen pasando.

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-002: Barra de espera en tres tonos

La barra de «Espera / límite» toma el tono del estado de la cola: verde dentro del límite, ámbar cuando la espera pasa el 75 % del límite y rojo con el ícono de alerta y «sobre su límite» cuando lo supera. Una espera de 0 s muestra un mínimo visible en verde, no una barra vacía. Sin límite, la barra queda vacía y el texto lo dice. El umbral del 75 % vive en una constante de `QueueWorkloadTable`. Hecho el 2026-12-22: `waitAgainstLimit()` devuelve también `tone` (within, near, over, none); las constantes `NEAR_WAIT_LIMIT_PERCENT` (75) y `MIN_WAIT_BAR_PERCENT` (3) viven en el widget; la vista pinta la barra en success, warning o danger y marca `data-wait-tone`; dataset de pruebas con 0 s, 75 % exacto, 77 % y sobre el límite, más una cola sin límite.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] Cada estado (dentro, cerca, sobre el límite, sin límite) deja su marca `data-wait-tone` y su color en la celda.
- [ ] Borde: con 0 s de espera la barra tiene un ancho mínimo visible; exactamente en el 75 % sigue en verde y por encima pasa a ámbar.
- [ ] Borde: una cola sin límite no dibuja barra de progreso y no falla al dividir.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-wait.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

### TASK-003: Colas como tabla también con una sola cola

Quitar la tarjeta de cifras grandes de una sola cola: la tarjeta «Colas» muestra siempre la tabla compacta del mockup original, con el nombre de la cola como insignia. Se borra `queue-single.blade.php` y la rama de una sola cola de `QueueWorkloadTable`; el estado vacío y el de Redis sin respuesta no cambian. Hecho el 2026-12-22: se quitaron `SINGLE_QUEUE_VIEW`, `singleQueueCard()` y el `content()` de la tabla; la prueba de una sola cola ahora espera la tabla de una fila con todas sus columnas. La lectura en frase (`inSentence`, `single_wait`) quedó sin uso y se quita en TASK-009 para no pasar de 3 archivos.

**Type:** refactor · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-002

**Acceptance Criteria:**

- [ ] Con una cola se ve la tabla de una fila con sus columnas: cola, pendientes, en proceso, espera / límite y procesos.
- [ ] Borde: sin colas o con Redis sin respuesta se ve el mismo estado vacío de antes.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-single.blade.php` (se borra)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

### TASK-004: Ícono rojo en Trabajos fallidos

`HasDashboardHeadingIcon::dashboardHeading()` acepta un color opcional (por omisión `primary`, como hoy) y la tabla de trabajos fallidos lo usa con un ícono de alerta en `danger`, como el mockup original. Hecho el 2026-12-22: `dashboardHeading()` toma `$color` (`primary` o `danger`) y elige las clases de una constante con los nombres completos, para que Tailwind las encuentre; `FailedJobsTable` usa el trait y expone `heading()` con `OutlinedExclamationTriangle` en `danger`; pruebas del color por omisión y del encabezado de fallidos.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El encabezado de la tabla de fallidos lleva el ícono de alerta con las clases de `danger`.
- [ ] Borde: los encabezados que no pasan color siguen con las clases de `primary`, sin cambios.

**writeScope:** `app/Modules/Admin/Filament/Concerns/HasDashboardHeadingIcon.php`, `app/Modules/Admin/Filament/Pages/Queue/Tables/FailedJobsTable.php`, `app/Modules/Admin/Tests/Filament/Concerns/HasDashboardHeadingIconTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/HasDashboardHeadingIconTest.php app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-005: Datos del trabajo y traza con color

Rediseñar la tarjeta «Datos del trabajo» del detalle de un fallido según el mockup aprobado: ícono del encabezado en `info`; cada grupo (Ejecución en `info`, Intentos en `warning`, Identificador en el color del panel) es una tarjeta con su ícono; filas con la etiqueta a la izquierda y el valor a la derecha (en Identificador, el valor debajo); las fechas con «hace…» en una segunda línea; «Usados 3 de 3» con una barra que se pone roja al agotarse, sin el «Intentos» repetido; «Sin definir» en gris tenue. La tarjeta «Traza completa» deja el ícono gris y toma color (`info`). El ID no lleva botón de copiar. Hecho el 2026-12-22: `dataGroups()` devuelve por grupo su ícono, color e `isStacked`, y por fila `hint`, `isSet` y `progress`; las fechas se separan en `date()` y `ago()` (el diagnóstico sigue usando `moment()`); la barra de intentos es un `progressbar` con `detail.attempts_bar` como etiqueta, en ámbar o en rojo al agotarse; la tarjeta y la traza llevan `icon-color="info"`. Pruebas: orden con «Usados», la barra (agotados, con intentos restantes, sin máximo) y los colores de grupos y secciones.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

- [ ] Los tres grupos salen en orden con su ícono y color, y las fechas muestran la fecha y el «hace…».
- [ ] Borde: con los intentos agotados la barra es roja; con intentos restantes no lo es; sin máximo de intentos la fila no dibuja barra.
- [ ] Borde: los valores siguen escapados y la traza sigue plegada, ahora con ícono de color.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php`, `app/Modules/Admin/UI/Views/filament/queue/view-failed-job.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

### TASK-009: Quitar la lectura en frase de la espera

Agregada el 2026-12-22 al cerrar TASK-003: la tarjeta de una sola cola era la única que leía la espera como frase («30 s de 1 min»). Quitar el parámetro `inSentence` de `QueueWorkloadTable::waitAgainstLimit()` y de `queue-wait.blade.php`, con su relleno condicional, para que la celda tenga una sola forma. La clave `workload.single_wait` se borra en TASK-006. Hecho el 2026-12-22: `waitAgainstLimit()` solo recibe la cola y usa `wait_of_limit`; la vista lee siempre su registro y tiene un relleno fijo.

**Type:** refactor · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-003

**Acceptance Criteria:**

- [ ] Nada en `app/` menciona `inSentence` ni `single_wait`.
- [ ] Borde: la celda sigue mostrando «30 s / 1 min» y sus tonos; las pruebas del widget pasan sin cambios.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-wait.blade.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

### TASK-006: Limpiar textos que quedaron sin uso

Quitar de los dos idiomas las claves que dejaron de usarse con TASK-003 y TASK-005 (la vista de una sola cola y la lectura vieja de intentos), comprobando con grep que nadie las lee. Hecho el 2026-12-22: se quitaron `workload.single_wait` y `detail.fields.attempts`; las demás claves sin uso literal se leen con variables (estados, pasos del recorrido, períodos, grupos y campos) y siguen en uso.

**Type:** chore · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-005, TASK-009

**Acceptance Criteria:**

- [ ] Ninguna clave quitada aparece en `app/` ni en `resources/`.
- [ ] Borde: las pruebas de paridad y de textos fijos siguen pasando.

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-007: Prueba de navegador y documentación del pulido

Ajustar `QueueLayoutTest` a la tabla de una sola cola (ya no la tarjeta) y comprobar que la tabla de fallidos y la tarjeta de datos no desbordan en 375 px y en escritorio. Actualizar la viñeta de la Cola en `admin.md` (tabla siempre, tonos de la barra, ícono rojo, tarjeta de datos y traza con color). Hecho el 2026-12-22: `QUEUE_SINGLE_CARD` pasó a `QUEUE_TABLE_ROWS`; la prueba comprueba además que las barras y el ícono rojo salen pintados por el tema, que la tabla de fallidos no desborda en escritorio y que cada grupo de datos tiene su color. Esa última comprobación encontró que Identificador (`primary`) salía del mismo ámbar que Intentos (`warning`), así que pasó a `violet`, como en el mockup (ajuste en `ViewFailedJob`, su vista y su prueba). 4 pruebas y 328 comprobaciones en navegador.

**Type:** docs · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-003, TASK-004, TASK-005

**Acceptance Criteria:**

- [ ] La prueba de navegador pasa en los escenarios de una cola, varias colas y Horizon detenido.
- [ ] Borde: ningún escenario deja desbordamiento horizontal en 375 px.

**writeScope:** `app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`

### TASK-008: Cierre del pulido

Pasar todas las comprobaciones en secuencia: Pint, Rector (clear-cache, dry, apply), PHPStan, Prettier, ESLint, tipos, `build` y `build:ssr`, la suite completa, la de navegador y al final `composer doctor`. Es el cierre de este plan; TASK-040 del plan original las vuelve a correr al final de todo SOC-107. Hecho el 2026-12-22: Pint dio formato a seis archivos de tareas anteriores (cuatro vistas Blade, el espaciado de una concatenación y el orden de un import); Rector y PHPStan limpios; Prettier y tipos limpios, ESLint sin errores (20 avisos previos en React, fuera de este plan); `build` y `build:ssr` compilan; `composer test` 4173 pruebas y `composer test:browser` 33 pruebas pasan; `composer doctor` termina con 0 (23 pasan, 3 avisos informativos, 0 fallas).

**Type:** test · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-006, TASK-007

**Acceptance Criteria:**

- [ ] `composer test` y `composer test:browser` pasan.
- [ ] `composer doctor` termina con 0 como última comprobación.
- [ ] Borde: si una comprobación falla, el plan no se cierra hasta repetir la suite y el doctor.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `composer test && composer test:browser && composer doctor`

### TASK-010: Textos de la lista de colas

Agregar a los dos idiomas los textos del layout de lista aprobado: «Sin espera», «límite :limit», «sin límite», «sobre su límite» como frase corta, las etiquetas de las cifras en minúscula («pendientes», «en proceso», «procesos») y la etiqueta del punto de estado para lectores de pantalla (dentro, cerca, sobre el límite, sin límite). No se borra ninguna clave todavía; las de la tabla se quitan en TASK-014. Hecho el 2026-12-22: bajo `workload`, `no_wait`, `limit`, `without_limit`, `over_limit_wait`, `figures.{pending,processing,processes}` y `tones.{over,near,within,none}`, en los dos idiomas.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-008

**Acceptance Criteria:**

- [ ] Las claves nuevas existen en `es` y `en` con los mismos nombres.
- [ ] Borde: las pruebas de paridad y de textos fijos siguen pasando.

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-011: Widget QueueWorkloadList con su vista propia

Crear `QueueWorkloadList` (un `Widget` con vista Blade, como `QueueOverview`) que muestra cada cola como una franja: punto de estado y nombre; la espera con su texto, el límite a la derecha y la barra a todo su ancho; y las tres cifras con su etiqueta debajo, los ceros en gris. Las colas van de la más urgente a la menos (sobre el límite, cerca, dentro, sin límite; dentro de cada tono, la mayor espera primero). Sin espera, «Sin espera» en verde con la barra vacía. En móvil la franja se apila. El tono y los umbrales (75 %) pasan de `QueueWorkloadTable` a este widget; el estado vacío y el de Redis sin respuesta se dibujan en la vista. Todavía no se usa en la página (TASK-012). Hecho el 2026-12-22: `getQueues()` arma cada franja (`tone`, `toneLabel`, `waitText`, `hasNoWait`, `limitText`, `percent`, `figures`) y las ordena por tono y luego por espera; `isAvailable()` decide entre la lista y los estados vacíos; la vista dibuja el punto con su tono para lectores de pantalla, la barra solo cuando hubo espera y las cifras con la etiqueta debajo (`flex-col-reverse`). 9 pruebas: orden de urgencia, sin espera y ceros tenues, umbral del 75 % y mínimo del 3 %, dos colas del mismo nombre, estado vacío, Redis sin respuesta y sin permiso.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-010

**Acceptance Criteria:**

- [ ] Cada cola sale con su punto, su tono (`data-queue-tone`), su texto de espera y sus tres cifras, en orden de urgencia.
- [ ] Borde: sin espera no hay barra llena y dice «Sin espera»; sin límite, punto gris y «sin límite»; dos colas con el mismo nombre en dos conexiones siguen siendo dos franjas.
- [ ] Borde: sin colas o con Redis sin respuesta se ven sus estados vacíos, y sin el permiso de monitoreo el widget no se muestra.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadList.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-workload-list.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadListTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadListTest.php`

### TASK-012: La Cola usa la lista de colas

Cambiar `QueueWorkloadTable` por `QueueWorkloadList` en los widgets de `QueueMonitor`, en el mismo lugar, y ajustar las pruebas de la página que leen la tarjeta de colas. Hecho el 2026-12-22: `getHeaderWidgets()` usa `QueueWorkloadList` entre `QueueOverview` y `QueueThroughputChart`; la prueba de orden de la página ya no espera el encabezado «Processes» de la tabla sino la descripción de la tarjeta. 13 pruebas de la página pasan.

**Type:** refactor · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-011

**Acceptance Criteria:**

- [ ] La página muestra la lista de colas en el lugar de la tabla, entre el resumen y la gráfica.
- [ ] Borde: con Redis sin respuesta la página sigue listando los trabajos fallidos.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-013: Borrar la tabla de colas

Borrar `QueueWorkloadTable`, su celda `queue-wait.blade.php` y su prueba, que ya no se usan desde TASK-012, comprobando con grep que nada las nombra. Hecho el 2026-12-22: los tres archivos borrados; solo `admin.md` los nombra todavía y se actualiza en TASK-015. Las 59 pruebas de la Cola pasan, con Rector y PHPStan limpios.

**Type:** chore · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-012

**Acceptance Criteria:**

- [ ] Nada en `app/` ni `resources/` nombra `QueueWorkloadTable` ni `queue-wait`.
- [ ] Borde: las pruebas de la página de la Cola y de la lista siguen pasando.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php` (se borra), `app/Modules/Admin/UI/Views/filament/queue/queue-wait.blade.php` (se borra), `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php` (se borra)

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue`

### TASK-014: Quitar los textos de la tabla

Quitar de los dos idiomas las claves que solo usaba la tabla (encabezados de columnas y lecturas «:wait / :limit»), comprobando con grep que nadie las lee. Hecho el 2026-12-22: se quitaron `workload.processing`, `wait_and_limit`, `wait_of_limit`, `wait_without_limit`, `over_limit` (la búsqueda la daba por usada porque es el comienzo de `over_limit_wait`) y `columns.*`, en los dos idiomas.

**Type:** chore · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-013

**Acceptance Criteria:**

- [ ] Ninguna clave quitada aparece en `app/` ni en `resources/`.
- [ ] Borde: las pruebas de paridad y de textos fijos siguen pasando.

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-015: Prueba de navegador y documentación de la lista

Ajustar `QueueLayoutTest` a la lista: una franja por cola, en orden de urgencia, con su punto y su barra pintados, sin desbordar en 375 px y con la franja apilada en móvil. Actualizar la viñeta de la Cola en `admin.md`. Hecho el 2026-12-22: `QUEUE_LIST_NAMES` comprueba el orden de urgencia por escenario, `QUEUE_UNPAINTED_MARKS` que puntos y barras salgan pintados y `QUEUE_STRIP_IS_STACKED` que la franja se apile solo en móvil; 4 pruebas y 352 comprobaciones. `admin.md` describe la lista en lugar de la tabla y nombra `QueueWorkloadListTest`.

**Type:** docs · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-013

**Acceptance Criteria:**

- [ ] La prueba de navegador pasa en los escenarios de una cola, varias colas y Horizon detenido.
- [ ] Borde: ningún escenario deja desbordamiento horizontal en 375 px.

**writeScope:** `app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`

### TASK-016: Cierre de la lista de colas

Pasar otra vez todas las comprobaciones en secuencia: Pint, Rector (clear-cache, dry, apply), PHPStan, Prettier, ESLint, tipos, `build` y `build:ssr`, la suite completa, la de navegador y al final `composer doctor`. Cierra la segunda ronda; TASK-040 del plan original las vuelve a correr al final de todo SOC-107. Hecho el 2026-12-22: Pint, Rector y PHPStan sin cambios ni errores; Prettier y tipos limpios, ESLint sin errores (los mismos 20 avisos previos en React); `build` y `build:ssr` compilan; `composer test` 4172 pruebas y `composer test:browser` 33 pruebas pasan; `composer doctor` termina con 0 (23 pasan, 3 avisos informativos, 0 fallas).

**Type:** test · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-014, TASK-015

**Acceptance Criteria:**

- [ ] `composer test` y `composer test:browser` pasan.
- [ ] `composer doctor` termina con 0 como última comprobación.
- [ ] Borde: si una comprobación falla, el plan no se cierra hasta repetir la suite y el doctor.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `composer test && composer test:browser && composer doctor`

## Ship Cut

Cada tarea es usable por sí sola: si el trabajo se detiene, la Cola queda con las mejoras hechas y el resto como hoy.

## Execution Summary

- Tareas: 16
- Orden: TASK-001 → TASK-002 → TASK-003 → TASK-004 → TASK-005 → TASK-009 → TASK-006 → TASK-007 → TASK-008 → TASK-010 → TASK-011 → TASK-012 → TASK-013 → TASK-014 → TASK-015 → TASK-016
- Camino crítico: TASK-002 → TASK-003 → TASK-009 → TASK-006 → TASK-008 → TASK-010 → TASK-011 → TASK-012 → TASK-013 → TASK-014 → TASK-016
- Capa 0: TASK-001, TASK-002, TASK-004
- Capa 1: TASK-003, TASK-005
- Capa 2: TASK-009, TASK-007
- Capa 3: TASK-006
- Capa 4: TASK-008
- Capa 5: TASK-010
- Capa 6: TASK-011
- Capa 7: TASK-012
- Capa 8: TASK-013
- Capa 9: TASK-014, TASK-015
- Capa 10: TASK-016

## Task Dependencies

| Task | Depends on |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | TASK-002 |
| TASK-004 | — |
| TASK-005 | TASK-001 |
| TASK-009 | TASK-003 |
| TASK-006 | TASK-005, TASK-009 |
| TASK-007 | TASK-003, TASK-004, TASK-005 |
| TASK-008 | TASK-006, TASK-007 |
| TASK-010 | TASK-008 |
| TASK-011 | TASK-010 |
| TASK-012 | TASK-011 |
| TASK-013 | TASK-012 |
| TASK-014 | TASK-013 |
| TASK-015 | TASK-013 |
| TASK-016 | TASK-014, TASK-015 |
