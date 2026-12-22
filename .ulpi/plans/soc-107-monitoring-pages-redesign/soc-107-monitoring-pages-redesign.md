# Plan: SOC-107: Rediseño de Cola, Incidentes, Sistema, Reportes y los bloques de monitoreo del Escritorio

Issue: [SOC-107](https://linear.app/social-hub-ang/issue/SOC-107/improvement-redesign-the-queue-incidents-system-and-reports-pages-and-the-dashboard-monitoring-blocks) (subtarea de SOC-104) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Revisión del plan: v1

## Overview

Cada página de monitoreo que falta recibe un diseño propio, siguiendo los componentes de SOC-105 y el lenguaje de Salud de SOC-106. La Cola se lee como un flujo en vivo con el recorrido de los trabajos y un detalle de fallido que dice qué falló, dónde y qué hacer. Incidentes se vuelve una bandeja de trabajo con una cronología que separa el inicio del problema de la apertura del incidente. Sistema pasa a una ficha técnica con Servicios arriba. Reportes se muestra como un archivo de documentos y el PDF deja de partir tablas cortas. En el Escritorio, «Necesita atención» acorta los incidentes y «Salud del sistema» se alinea con el diseño nuevo.

**Forma de trabajo:** Un solo PR en la rama soc-107-improvement-redesign-the-queue-incidents-system-and, dentro de gitbutler/workspace (sin cambiar de rama; el usuario hace los commits). Una página a la vez, en el orden de la issue: Cola, Incidentes, Sistema, Reportes y Escritorio. Cada página empieza con su mockup, que el usuario aprueba en el chat antes de implementar. Una tarea a la vez; al terminar se resume y se pausa. Cada tarea PHP pasa Pint, Rector (clear-cache, dry, apply), PHPStan y solo sus propias pruebas, en secuencia. La suite completa y `composer doctor` corren únicamente en la última tarea.

## Scope Challenge

- Modo EXPANSION, revisión claude, mockup por página y orden de la issue, elegidos por el usuario el 2026-12-22.
- SOC-105 reemplazó los bocetos por aprobar sobre la página real; en SOC-107 el usuario pidió volver a un mockup por página antes de implementarla. No se guardan mockups en el repositorio.
- Ya existe y se reutiliza: los componentes `status-header`, `status-summary`, `timeline`, `run-strip`, `gauge` y `next-runs`; `QueueMetrics`, `FailedJobPayloadReader`, `HealthCheckTexts`, `HealthBoardSummary`, `SystemInformation` y el sondeo de Reportes.
- Es nuevo: el recorrido de los trabajos, los cortes de la gráfica, el diagnóstico del fallido, la bandeja con pestañas, la cronología del incidente, la ficha técnica, el formulario descriptivo de reportes y el corte de tablas en el PDF.
- «En proceso» sale de `reservedSize()` de la cola de Redis; Horizon no expone un conteo de trabajos en curso.
- Propuesto en el plan: hueco en la gráfica cuando dos instantáneas se separan más de 10 minutos; tabla corta del PDF hasta 15 filas; hasta 3 incidentes en el Escritorio.

## Prerequisites

- SOC-105 y SOC-106 fusionados en `main` (componentes, `HealthCheckTexts`, `HealthBoardSummary`).
- La rama `soc-107-improvement-redesign-the-queue-incidents-system-and` aplicada en `gitbutler/workspace`.
- Chromium de Playwright instalado para `composer test:browser`.

## Non-Goals

- Horizon por dentro: su panel propio, su configuración y sus alertas no cambian.
- Correos y Slack de incidentes: mismos textos y reglas.
- Rutas y permisos: `/admin/queue`, `/admin/queue/{job}`, `/admin/monitoring-incidents`, `/admin/system-info` y `/admin/monitoring-reports` no cambian.
- Salud y Tareas programadas: ya rediseñadas en SOC-106 y SOC-105.
- Dependencias nuevas: ninguna.

## Contracts

- Las acciones «Lo estoy revisando», «Resolver», «Reintentar», «Olvidar», «Descargar» y «Borrar» mantienen su lógica, su auditoría y sus permisos; solo cambia dónde se muestran.
- Los servicios nuevos (`FailedJobErrorReader`, `MonitoringIncidentTimeline`) los resuelve el contenedor sin registrarlos; los widgets ya están montados por sus páginas.
- Los componentes reciben datos listos y no consultan la base.
- Ver una página nunca escribe: la Cola solo lee Redis y la base; si Redis falla se reporta y se muestra «no disponible».
- El detalle del fallido nunca muestra los datos del trabajo ni rutas absolutas del servidor.
- Todo texto nuevo está en `lang/es` y `lang/en` a la vez y pasa por `TranslatedText::of()` o `__()`.
- Cada página queda completa (código, textos, documentación y prueba de navegador) antes de pasar a la siguiente.

## Existing Code Leverage

- `app/Modules/Admin/Services/QueueMetrics.php` y `app/Modules/Admin/Data/QueueMetricsData.php`: estado, colas, esperas y serie por minuto.
- `app/Modules/Admin/Services/FailedJobPayloadReader.php` y `app/Modules/Admin/Models/FailedJob.php`: datos seguros y mensaje del error.
- `app/Modules/Admin/UI/Views/components/monitoring/*.blade.php`: cabecera de estado, resumen, línea de tiempo y medidor de SOC-105.
- `app/Modules/Admin/Services/HealthBoardSummary.php` y `app/Modules/Admin/Services/HealthCheckTexts.php`: resumen y traducción de Salud (SOC-106).
- `app/Modules/Admin/Services/SystemInformation.php`: grupos y tonos de la página Sistema.
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Tables/MonitoringReportsTable.php`: sondeo mientras hay reportes pendientes.
- `app/Modules/Admin/Tests/Browser/HealthLayoutTest.php` y `app/Modules/Admin/Tests/Support/LayoutScripts.php`: patrón de pruebas de navegador.

## Tasks

<!-- 1. Cola -->

### TASK-001: Mockup de la Cola y del detalle de un trabajo fallido

Preparar un mockup HTML de la Cola y del detalle de un trabajo fallido y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: varias colas, una sola cola, Horizon detenido, Redis sin respuesta, sin trabajos fallidos y un trabajo fallido con y sin reintentos posibles. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes de la página. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (varias colas, una sola cola, Horizon detenido, Redis sin respuesta, sin trabajos fallidos y un trabajo fallido con y sin reintentos posibles) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

**Diseño aprobado:**

- Aprobado por el usuario el 2026-12-22.
- Cabecera: el estado de Horizon una sola vez como insignia (Activo, En pausa, Detenido, Sin conexión) y a su lado el contexto: desde cuándo, procesos y supervisores, y hace cuánto se midió.
- Recorrido en cuatro pasos con flecha: Pendientes (colas y espera máxima), En proceso (de N procesos), Terminados (última hora y por minuto) y Fallidos (última hora, en rojo, enlace a la tabla de la misma página).
- Colas: tabla con Cola, Pendientes, En proceso, Espera / límite (barra contra el límite; al pasarlo, color de advertencia, icono y texto) y Procesos; «sin límite» cuando no tiene.
- Una sola cola: tarjeta con pendientes, espera de su límite y procesos, sin tabla.
- Detenido: cuánto lleva detenido, cuántos esperan y qué hacer (`php artisan horizon` o revisar el supervisor). Sin conexión: Redis no responde, no hay datos de la cola y los fallidos sí se muestran.
- Gráfica: hueco sombreado «Sin datos» donde faltan mediciones y línea punteada con la fecha corta en el cambio de día; eje con unidad «/min».
- Trabajos fallidos: trabajo, mensaje, cola y hace cuánto, los más recientes primero.
- Móvil: el recorrido en cuadrícula de 2 × 2 y el contexto acortado.
- Detalle del fallido: título con la clase del trabajo y acciones Reintentar y Olvidar; tarjeta con borde de peligro y tres columnas (Qué falló: excepción y mensaje; Dónde: primer archivo y línea de la app; Qué hacer: intentos agotados y qué pasa al reintentar); después Datos del trabajo en tres grupos (Ejecución, Intentos, Identificador) y la traza completa plegada.

### TASK-002: Textos nuevos de la Cola

Agregar a los dos idiomas los textos del mockup aprobado: el recorrido (pendientes, en proceso, terminados, fallidos), el estado de Horizon con su contexto, la vista de una sola cola, los cortes de la gráfica (cambio de día, sin datos) y el diagnóstico del trabajo fallido (qué falló, dónde, qué hacer). No se borra ninguna clave todavía; las que sobren se quitan en TASK-011.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

- [ ] Los dos idiomas tienen las mismas claves y los mismos parámetros.
- [ ] Borde: las cantidades distinguen uno y varios («1 trabajo pendiente», «7 trabajos pendientes»).

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-003: Recorrido de los trabajos en las métricas de la Cola

Nuevo `QueueJobFlowData` y `QueueMetrics::jobFlow(QueueMetricsData)`: pendientes (de `current()`), en proceso por cola (`reservedSize()` del contrato de cola, en cada conexión y cola que trabajan los supervisores de Horizon), terminados en la ventana `horizon.trim.completed` (`JobRepository::countCompleted()`) y fallidos de la última hora (base de datos). Se lee aparte de `current()`, para que una página que no lo muestra no consulte Redis y las pruebas que ya simulan Horizon no cambien. Hecho el 2026-12-22: se cambió `QueueMetricsData` por un Data propio.

**Type:** feature · **Priority:** P0 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

- [ ] `jobFlow()` devuelve pendientes, en proceso (total y por cola), terminados con su ventana y fallidos de la última hora; una cola trabajada por varios supervisores cuenta una vez por conexión y dos conexiones con la misma cola se suman.
- [ ] Borde: si las métricas no estaban disponibles devuelve null sin consultar Redis; si Redis falla al leer el recorrido, devuelve null, reporta el error y `current()` sigue disponible.
- [ ] `current()` y `QueueMetricsData` no cambian (las pruebas actuales siguen verdes).

**writeScope:** `app/Modules/Admin/Data/QueueJobFlowData.php`, `app/Modules/Admin/Services/QueueMetrics.php`, `app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

### TASK-004: Cortes de día y huecos en la serie de trabajos por minuto

`QueueMetrics::throughputSeries()` marca cada punto que empieza un día nuevo y cada hueco: dos instantáneas separadas por más del doble de `SNAPSHOT_INTERVAL_MINUTES` ya no se unen; entre ellas va un punto vacío (`jobsPerMinute: null`). El formato de cada punto sigue siendo `{at, jobsPerMinute}` más `startsDay`. Hecho el 2026-12-22: el punto vacío va un intervalo después del último dato, `startsDay` usa `app.timezone` y el tipo de datos de `QueueThroughputChart::getData()` acepta `null` para que PHPStan pase (el resto de la gráfica es de TASK-005).

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-003

**Acceptance Criteria:**

- [ ] Una serie continua no recibe puntos vacíos y conserva sus valores.
- [ ] Un salto de más de 10 minutos agrega un punto con `jobsPerMinute` nulo entre los dos tramos.
- [ ] Borde: el primer punto después de medianoche (zona del panel) lleva `startsDay` verdadero; una serie vacía sigue vacía.

**writeScope:** `app/Modules/Admin/Services/QueueMetrics.php`, `app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/QueueMetricsTest.php`

### TASK-005: Gráfica de trabajos por minuto con cortes visibles

`QueueThroughputChart` deja huecos donde la serie trae puntos vacíos (`spanGaps: false`) y marca el cambio de día en las etiquetas del eje (la fecha solo en el primer punto de cada día), como pide la issue y como ya hacen las gráficas de SOC-105. Hecho el 2026-12-22: el hueco lleva una columna gris «Sin datos» (segundo conjunto en un eje oculto), el primer punto del día muestra hora y fecha corta en dos líneas con una línea de cuadrícula más marcada (Chart.js 4 no permite punteada solo una línea; la descripción dice «más marcada»), el eje muestra «/min» y el tooltip omite valores vacíos.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-002, TASK-004

**Acceptance Criteria:**

- [ ] Los datos de la gráfica llevan `null` en cada hueco y `spanGaps` en falso.
- [ ] La etiqueta del primer punto de cada día muestra la fecha corta; las demás, solo la hora.
- [ ] Borde: sin instantáneas la gráfica muestra su estado vacío, sin error.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueThroughputChart.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueThroughputChartTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueThroughputChartTest.php`

### TASK-006: Cabecera de la Cola: estado de Horizon con contexto y recorrido

`QueueOverview` deja de repetir «Activo»: el estado va una sola vez, con su contexto (desde cuándo, cuántos procesos, qué hacer si está detenido o en pausa), y debajo el recorrido pendientes → en proceso → terminados → fallidos del mockup. Sin Redis, la cabecera lo dice en lugar de mostrar ceros. Hecho el 2026-12-22: Horizon no guarda cuándo arrancó su supervisor maestro, así que el «desde cuándo» no se muestra (la clave `header.since` queda para TASK-011); en inglés el paso «En proceso» pasa a «In progress» para no repetir «Running»; `QueueMonitorPageTest` (de TASK-010) se actualizó aquí con los textos nuevos y los falsos del recorrido para no dejar la suite en rojo.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-002, TASK-003

**Acceptance Criteria:**

- [ ] Con Horizon activo, la palabra del estado aparece una sola vez en la cabecera.
- [ ] Detenido o en pausa muestra el aviso y qué hacer; sin Redis, el aviso de no disponible y ningún cero inventado.
- [ ] Los fallidos del recorrido enlazan a la tabla de trabajos fallidos de la misma página.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-overview.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`

### TASK-007: Vista de colas que se adapta a una o varias

`QueueWorkloadTable` muestra una tarjeta con las cifras de la cola cuando solo hay una, y la tabla cuando hay varias; la espera que supera su límite sigue marcada con icono y texto, no solo color. Hecho el 2026-12-22: la tarjeta va por `->content()` de la tabla de Filament; la barra Espera / límite es su propia vista (`queue-wait.blade.php`, la celda) y la tarjeta otra (`queue-single.blade.php`) que la incluye; excepción aprobada por el usuario: 4 archivos, para que cada vista tenga su HTML completo y legible; la columna Límite de espera se une a la de espera; se agrega la columna En proceso desde `jobFlow()`; en inglés «En proceso» pasa a «In progress».

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-002

**Acceptance Criteria:**

- [ ] Con una cola no se dibuja una tabla de una fila: aparece la tarjeta con pendientes, espera, procesos y límite.
- [ ] Con dos o más colas aparece la tabla con todas, incluidas dos colas del mismo nombre en conexiones distintas.
- [ ] Borde: sin Redis o sin colas se mantiene el estado vacío actual.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-wait.blade.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-single.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueWorkloadTableTest.php`

### TASK-008: Diagnóstico del error de un trabajo fallido

Crear `FailedJobErrorReader` (servicio, Laravel lo resuelve sin registrarlo): a partir del texto guardado en `failed_jobs.exception` devuelve la clase de la excepción, su mensaje, el primer archivo y línea de la aplicación (fuera de `vendor/`) y si el trabajo aún puede reintentarse según sus intentos y `retryUntil`. Solo lee; nunca muestra los datos del trabajo. Hecho el 2026-12-22: devuelve `FailedJobErrorData` (clase, mensaje, archivo, línea y `retryOutlook`: exhausted, failed_early o expired) y recibe los intentos de `FailedJobDetailsData`; con excepciones encadenadas (`Next …`) lee la primera, que es la causa; una ruta de otro servidor se corta en la carpeta de la app, y si hay varios cortes posibles (raíz `/app`) gana el que nombra un archivo de este proyecto.

**Type:** feature · **Priority:** P0 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-001

**Acceptance Criteria:**

- [ ] Una traza con marcos de `vendor/` y de `app/` devuelve el primer marco de `app/` con su ruta relativa y su línea.
- [ ] Borde: una traza sin marcos de la aplicación o un texto sin formato devuelve clase y lugar nulos, sin excepción.
- [ ] Borde: rutas absolutas del servidor no salen en el resultado (se recortan a la raíz del proyecto).

**writeScope:** `app/Modules/Admin/Services/FailedJobErrorReader.php`, `app/Modules/Admin/Data/FailedJobErrorData.php`, `app/Modules/Admin/Tests/Services/FailedJobErrorReaderTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/FailedJobErrorReaderTest.php`

### TASK-009: Detalle del trabajo fallido rediseñado

`ViewFailedJob` sigue el mockup: arriba qué falló (clase y mensaje), dónde (archivo y línea) y qué se puede hacer (reintentar u olvidar, con el motivo si ya no conviene reintentar); después los datos del trabajo agrupados y la traza plegada. «Reintentar» y «Olvidar» siguen igual. Hecho el 2026-12-22: `diagnosis()` da clase (o «Excepción desconocida»), mensaje, lugar relativo (o «Lugar desconocido»), el pronóstico del reintento y la cola a la que vuelve (se omite si venció su plazo); `dataGroups()` agrupa en Ejecución, Intentos («3 de 3», sustituye la fila de intentos máximos) e Identificador; la traza va en una sección plegada. Quedan sin uso `detail.{job_heading, error_heading, message, trace, payload_notice}` y `detail.fields.max_tries`, para TASK-011.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-002, TASK-008

**Acceptance Criteria:**

- [ ] La página muestra clase, mensaje y lugar del error antes que los datos del trabajo.
- [ ] «Reintentar» y «Olvidar» funcionan igual que antes y vuelven a la Cola cuando el trabajo desaparece.
- [ ] Borde: sin lugar conocido se muestra «Lugar desconocido» y la traza; todo texto sigue escapado.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php`, `app/Modules/Admin/UI/Views/filament/queue/view-failed-job.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php app/Modules/Admin/Tests/Filament/Pages/Queue/FailedJobActionsTest.php`

### TASK-010: Página de la Cola armada con el orden del mockup

`QueueMonitor` ordena los widgets como el mockup (cabecera con recorrido, colas, gráfica, trabajos fallidos) y ajusta la descripción de la página. El botón de Horizon conserva su regla (`viewHorizon`). La tabla de trabajos fallidos lleva el ancla `QueueOverview::FAILED_JOBS_ANCHOR` (`#failed-jobs`), a la que enlaza el paso Fallidos de la cabecera. Hecho el 2026-12-22: el orden de los widgets ya venía de TASK-005 a TASK-007; se agregó la descripción (`getSubheading()` con `admin/queue.description`) y el ancla envuelve la tabla en `queue-monitor.blade.php`, con `scroll-mt-24` para que la barra superior no la tape.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-005, TASK-006, TASK-007

**Acceptance Criteria:**

- [ ] La página monta los widgets en el orden del mockup.
- [ ] Borde: un administrador sin `viewHorizon` no ve el botón de Horizon; uno sin `admin.monitoring.view` recibe 403.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`, `app/Modules/Admin/UI/Views/filament/queue/queue-monitor.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-011: Quitar los textos sin uso de la Cola

Borrar de los dos idiomas las claves de la Cola que quedaron sin uso tras TASK-005 a TASK-010, buscando cada una en `app/` antes de quitarla. Hecho el 2026-12-22: se quitaron 39 claves por idioma (`statuses`, `header.{since, supervisors, measured}`, el `overview` viejo salvo `heading`, `workload.{description, no_limit, columns.wait, columns.wait_limit}`, `throughput_chart.description`, `failed_jobs.recent_description`, que ninguna tarea llegó a usar, y las claves viejas del detalle); se buscaron también las claves armadas con variables.

**Type:** chore · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-009, TASK-010

**Acceptance Criteria:**

- [ ] Ninguna clave borrada aparece en `app/` ni en `resources/`.
- [ ] Borde: los dos idiomas siguen con las mismas claves.

**writeScope:** `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-012: Documentar y probar la Cola en navegador

Actualizar la parte de la Cola en `admin.md` (recorrido, una cola, cortes de la gráfica, diagnóstico del fallido) y crear la prueba de navegador de la Cola y del detalle fallido: escritorio y móvil, claro y oscuro, español e inglés, sin desbordes. Hecho el 2026-12-22: `QueueLayoutTest` recorre una cola (tarjeta), tres colas y Horizon detenido con un tramo sin datos en la gráfica, y el detalle de un fallido; comprueba desbordes, que el recorrido y el diagnóstico se ven en escritorio y que la tarjeta aparece solo con una cola. Los repositorios falsos de Horizon funcionan en el navegador porque el servidor de Pest corre en el mismo proceso. La revisión en Chrome encontró que la gráfica no se dibujaba sin huecos (el eje oculto `gaps` sin serie no sabía si era x o y); se corrigió con `axis: y` en `QueueThroughputChart` y la prueba ganó un escenario sin huecos, que falla sin la corrección.

**Type:** test · **Priority:** P2 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-011

**Acceptance Criteria:**

- [ ] La prueba recorre la Cola con una cola, con varias y con Horizon detenido, y el detalle de un fallido de prueba.
- [ ] Borde: en móvil (375 px) ningún elemento desborda el ancho de la página.
- [ ] `admin.md` describe el recorrido, la vista de una cola y el diagnóstico.

**writeScope:** `app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`

<!-- 2. Incidentes -->

### TASK-013: Mockup de Incidentes y del detalle de un incidente

Preparar un mockup HTML de Incidentes y del detalle de un incidente y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: bandeja con incidentes esperando, en revisión y resueltos, bandeja vacía, un incidente abierto, uno en revisión, uno resuelto a mano con el problema aún presente y uno recuperado. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes de la página. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (bandeja con incidentes esperando, en revisión y resueltos, bandeja vacía, un incidente abierto, uno en revisión, uno resuelto a mano con el problema aún presente y uno recuperado) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

**Diseño aprobado:**

- Aprobado por el usuario el 2026-12-22.
- Bandeja con tres pestañas y su contador: «Esperan a alguien» (abiertos; contador en rojo cuando hay alguno), «En revisión» (reconocidos) y «Resueltos»; abre en la primera si tiene incidentes y si no en «En revisión». Dentro de cada pestaña no hay columna ni filtro de estado.
- Cada fila: lo afectado con su ícono y, debajo, tipo · problema · último mensaje y el aviso de silenciado en la misma línea; gravedad como insignia, cuándo empezó, duración y la acción de la pestaña («Lo estoy revisando» o «Resolver»).
- «En revisión» dice quién lo revisa y desde cuándo; «Resueltos» dice cómo terminó: «Se recuperó solo» (verde) o «El problema sigue» (ámbar, `isStillFailing()`).
- Bandeja vacía: escudo verde, «Nada espera a alguien», qué aparecerá ahí y cuántos siguen en revisión.
- Detalle: cabecera con ícono de color según el estado, nombre, gravedad, estado, una frase («lleva 18 min sin que nadie lo revise», «Lo revisa Ana López desde hace 40 min», «Se recuperó solo a las 19:12 · duró 25 min», «Lo resolvió Ana López · duró 52 min») y las acciones (revisar o resolver, ver lo afectado).
- Solo los datos que aplican: Empezó, Duración y Último mensaje (este solo si hay); nada de «Todavía no» ni «Nadie todavía».
- Resuelto a mano con el problema aún presente: aviso ámbar «La comprobación sigue fallando: si empeora, este incidente se vuelve a abrir.» (no se abre otro mientras conserve su `active_key`).
- Cronología con ícono por evento: «Empezó el problema» con su mensaje, «Se abrió el incidente · N min después» (sin la espera si fue en el mismo minuto), subidas de gravedad, revisión, resolución y recuperación, cada una con su hora.
- Móvil: pestañas abreviadas y desplazables, y cada incidente como tarjeta (nombre, gravedad, problema y hace cuánto, acción).

### TASK-014: Textos nuevos de Incidentes

Agregar a los dos idiomas los textos del mockup aprobado: las tres bandejas, la cabecera del detalle (estado, gravedad, duración), la cronología (empezó el problema, se abrió el incidente, revisión, resolución, recuperación) y los vacíos. Las claves sobrantes se quitan en TASK-019. Hecho el 2026-12-22: `inbox.*` (pestañas, contador con `trans_choice`, quién lo revisa o resolvió, cómo terminó, vacíos por pestaña y «siguen en revisión» en singular y plural), `detail.header.*` (frase de cada estado, aviso «sigue fallando» por tipo de objetivo y los datos Empezó, Duración y Último mensaje) y `timeline.events.started` y `opened_after`. «Cronología» como título y el cambio de `timeline.heading` quedan para TASK-018. 69 pruebas de traducciones pasan.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-013

**Acceptance Criteria:**

- [ ] Los dos idiomas tienen las mismas claves y los mismos parámetros.
- [ ] Borde: los contadores de cada bandeja distinguen uno y varios.

**writeScope:** `lang/es/admin/incidents.php`, `lang/en/admin/incidents.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-015: Bandeja de Incidentes: esperando, en revisión y resueltos

`ListMonitoringIncidents` agrega tres pestañas con su contador: «Esperan a alguien» (abiertos sin revisar), «En revisión» (reconocidos) y «Resueltos». La tabla oculta el filtro y la columna de estado dentro de cada pestaña y conserva el orden de activos primero. Las acciones «Lo estoy revisando» y «Resolver» no cambian. Hecho el 2026-12-22: `getTabs()` con `waiting`, `reviewing` y `resolved` (constantes y `TAB_STATUSES` en la página), insignia con el número de cada estado leído en una sola consulta (roja en «Esperan a alguien» si hay alguno) y descripción emergente en singular o plural; `getDefaultActiveTab()` abre en `waiting` si tiene incidentes y si no en `reviewing`. Como ninguna otra tarea cambia las filas, la tabla adopta aquí el diseño aprobado: sin columna ni filtro de estado, tipo · problema · inicio del último mensaje · silenciado bajo el nombre, «Empezó», quién lo revisa y desde cuándo solo en `reviewing`, cómo terminó (`isStillFailing()`, se recuperó solo o quién lo resolvió) solo en `resolved`, y un vacío por pestaña (el de `waiting` dice cuántos siguen en revisión). Cuarto archivo: `IncidentActionsTest` abre la bandeja en la pestaña del incidente (`incidentInbox()`), porque su `validateCommand` ya la corría. Las tarjetas de móvil no se hicieron: Filament convierte las pestañas en un selector en pantallas chicas y la tabla se desplaza; queda para revisar en la prueba de navegador de TASK-020. 39 pruebas de Incidentes y 130 relacionadas pasan.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-014

**Acceptance Criteria:**

- [ ] Cada pestaña muestra solo los incidentes de su estado y su contador coincide.
- [ ] La pestaña inicial es «Esperan a alguien» si tiene incidentes; si no, «En revisión».
- [ ] Borde: los filtros de gravedad, tipo y período siguen funcionando dentro de cada pestaña.

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidents.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Tables/MonitoringIncidentsTable.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

### TASK-016: Cronología de un incidente

Crear `MonitoringIncidentTimeline` (servicio): devuelve las entradas que recibe `<x-admin::monitoring.timeline>`, empezando por «Empezó el problema» (`opened_at`, que viene de `MonitoringStateData::since`) y siguiendo con los eventos guardados; el evento «Se abrió el incidente» indica cuánto después del inicio se abrió. Los mensajes pasan por `HealthCheckTexts` como hoy. Hecho el 2026-12-22: `entries()` devuelve la lista con `key`, `icon`, `tone`, `title`, `date`, `ago`, `badge` y `detail`. La primera entrada es «Empezó el problema» con el mensaje del evento de apertura; ese evento no lo repite y lleva una insignia «N después» solo si pasaron 60 s o más. Siguen los eventos en el orden de la relación `events()` (por id, que es el orden en que se guardan), con su mensaje; un evento de una cuenta borrada dice «Una cuenta eliminada…» como hoy. Tonos: apertura y subida de gravedad en rojo, revisión en ámbar, resolución y recuperación en verde, objetivo borrado en gris. Se agregó `timeline.message` («Mensaje»/«Message») en los dos idiomas para la etiqueta del mensaje. 7 pruebas.

**Type:** feature · **Priority:** P0 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-013

**Acceptance Criteria:**

- [ ] La primera entrada es el inicio del problema y la siguiente, la apertura con la espera entre ambas.
- [ ] Borde: si el incidente se abrió en el mismo minuto en que empezó el problema, no se muestra la espera.
- [ ] Borde: un evento cuyo usuario fue borrado dice «Usuario borrado», sin error.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentTimeline.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`

### TASK-017: Cabecera del detalle del incidente con solo los datos que aplican

El detalle destaca estado, gravedad y duración en una cabecera (`<x-admin::monitoring.status-header>`), y oculta los campos que aún no aplican (revisado por, resuelto, recuperado) en lugar de mostrar «Todavía no» o «Nadie todavía». «Último mensaje» se oculta cuando no hay ninguno. Hecho el 2026-12-22: la sección «Resumen» se reemplazó por `View::make("admin::filament.incidents.incident-header")` (vista nueva, cuarto archivo; TASK-018 puede reutilizar la carpeta), que dibuja `<x-admin::monitoring.status-header>` con los datos de `MonitoringIncidentInfolist::header()`: estado con ícono y tono (abierto en rojo, en revisión en ámbar, resuelto en verde, con la flecha de vuelta si se recuperó solo), la frase de cada estado (cuánto lleva sin revisar, quién lo revisa y desde cuándo, quién lo resolvió o cuándo se recuperó y cuánto duró), gravedad, tipo · problema, los datos Empezó y Duración más Resuelto y Recuperado solo cuando pasaron, el aviso ámbar de `isStillFailing()` por tipo de objetivo y el enlace a la comprobación o tarea. «Último mensaje» se oculta sin mensaje. `ViewMonitoringIncident.php` no necesitó cambios. 14 pruebas del detalle.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-014

**Acceptance Criteria:**

- [ ] Un incidente abierto no muestra «Todavía no» ni «Nadie todavía».
- [ ] Uno en revisión muestra quién lo revisa; uno resuelto, quién y cuándo, y si el problema sigue.
- [ ] Borde: sin mensaje no se dibuja la sección «Último mensaje».

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Schemas/MonitoringIncidentInfolist.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncident.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

### TASK-018: Cronología en el detalle del incidente

Cambiar el `RepeatableEntry` de la cronología por el componente `<x-admin::monitoring.timeline>` con las entradas de `MonitoringIncidentTimeline`, a través de una vista propia del infolist. Hecho el 2026-12-22: la sección de la cronología usa `View::make("admin::filament.incidents.incident-timeline")`, que dibuja `<x-admin::monitoring.timeline>` con `MonitoringIncidentTimeline::entries()`; la vista quedó en `filament/incidents/`, junto a la cabecera de TASK-017, en lugar de `filament/monitoring/`. Se quitaron el `RepeatableEntry`, `eventIcon()` y `eventColor()`, y el título en español pasó a «Cronología» como en el diseño aprobado (en inglés ya era «Timeline»). 15 pruebas del detalle, con una nueva que comprueba el inicio del problema antes de la apertura y su espera; la del HTML comprueba que la cronología lo escapa.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-016, TASK-017

**Acceptance Criteria:**

- [ ] La cronología muestra el inicio del problema antes de la apertura del incidente.
- [ ] Borde: los mensajes con HTML se muestran escapados.

**writeScope:** `app/Modules/Admin/UI/Views/filament/monitoring/incident-timeline.blade.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Schemas/MonitoringIncidentInfolist.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

### TASK-019: Quitar los textos sin uso de Incidentes

Borrar las claves de Incidentes sin uso tras TASK-015 a TASK-018 (por ejemplo `detail.not_yet` si ya nada la usa), buscándolas antes en `app/`. Los textos que usan los correos y Slack no se tocan. Hecho el 2026-12-22: se quitaron 21 claves de los dos idiomas: `columns.{target_type,kind,opened_at}`, `filters.status`, `nobody`, `empty_heading`, `empty_description`, `inbox.tabs.waiting_short` (Filament convierte las pestañas en un selector en móvil), `inbox.lasted`, `detail.summary_heading`, `detail.fields.*` salvo `resolved_at` y `recovered_at`, `detail.header.facts.last_message` (el mensaje sigue en su propia sección), `detail.not_yet` y `detail.automatically`. Se conservan `detail.still_failing` (la usa el aviso por correo y Slack) y `detail.no_message`. 310 pruebas de traducciones, Incidentes, avisos, widgets y reportes pasan.

**Type:** chore · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-015, TASK-018

**Acceptance Criteria:**

- [ ] Ninguna clave borrada aparece en `app/` ni en `resources/`.
- [ ] Borde: las claves de `notifications.*` siguen presentes.

**writeScope:** `lang/es/admin/incidents.php`, `lang/en/admin/incidents.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-020: Documentar y probar Incidentes en navegador

Actualizar la sección de Incidentes en `admin.md` (bandejas, cabecera, cronología) y crear la prueba de navegador de la bandeja y del detalle con un incidente abierto, uno en revisión y uno resuelto. Hecho el 2026-12-22: `IncidentsLayoutTest` abre las tres pestañas (por `?tab=`) y el detalle de un incidente abierto, uno en revisión y uno resuelto a mano con el problema aún presente, en 1400 y 375 px, claro y oscuro, español e inglés: nada desborda la página, las tablas caben en escritorio, la cronología dibuja al menos dos entradas, el aviso «sigue fallando» sale pintado solo en el resuelto y los textos clave quedan a la vista; 4 pruebas y 396 comprobaciones. `admin.md` describe la bandeja, la cabecera y la cronología y nombra la prueba. Visto en la captura y corregido el mismo día: la columna «Lo revisa» repetía «Lo revisa» en cada fila; ahora muestra el nombre (`reviewerLabel()`), debajo hace cuánto y la fecha exacta como descripción emergente.

**Type:** test · **Priority:** P2 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-019, TASK-012

**Acceptance Criteria:**

- [ ] La prueba abre las tres bandejas y los tres detalles en escritorio y móvil, claro y oscuro.
- [ ] Borde: en móvil ningún elemento desborda el ancho.

**writeScope:** `app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`

<!-- 3. Sistema -->

### TASK-021: Mockup de Sistema

Preparar un mockup HTML de Sistema y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: todos los servicios bien, un servicio caído, caché sin generar en producción y entorno local. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes de la página. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (todos los servicios bien, un servicio caído, caché sin generar en producción y entorno local) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

**Diseño aprobado:**

- Aprobado por el usuario el 2026-12-22 (tercera versión: la primera con un borde por grupo de la ficha).
- Cabecera: título, descripción «Servicios, versiones, entorno y drivers con los que corre la aplicación.» y la acción Nuevo reporte.
- Servicios primero, en su propia tarjeta: una línea de resumen con ícono y color («Los 2 servicios funcionan» en verde, «1 de 2 servicios con fallos» en rojo) y debajo qué significa.
- Una tarjeta por servicio (Reverb: notificaciones en tiempo real; Horizon: procesa la cola de trabajos) con su ícono, la insignia con texto (Funciona, Con una advertencia, Con fallos, Sin datos), «Revisado hace…» y el enlace «Ver comprobación» al detalle de su comprobación de salud; en escritorio dos columnas, en móvil una.
- Servicio caído: su tarjeta con borde y fondo de peligro, y el último mensaje de su comprobación con desde cuándo falla.
- Ficha técnica: una tarjeta titulada «Ficha técnica» con los cuatro grupos (Versiones, Entorno, Drivers, Archivos en caché), cada uno en su propio recuadro con borde y esquinas redondeadas, encabezado con ícono en el color primario sobre un fondo suave, y filas etiqueta / valor separadas por líneas; dos columnas en escritorio y una en móvil.
- Las filas y los tonos de cada grupo no cambian: valores neutros como texto y los demás como insignia con texto.
- Caché sin generar en producción: las cuatro filas en ámbar y una nota «En producción conviene generarlos con `php artisan optimize`.» dentro del recuadro de caché.
- Entorno local: «Sin caché» y «Modo debug: Activado» como texto neutro y la marca «Entorno local» junto al título de la ficha.

### TASK-022: Textos nuevos de Sistema

Agregar a los dos idiomas los textos de la ficha técnica del mockup (títulos de la ficha y de Servicios, resumen de servicios). Hecho el 2026-12-22: `services.{all_healthy, all_healthy_description, with_problems, with_problems_description (uno o varios), no_data, no_data_description, descriptions.{reverb,horizon}, problem_since, view_check}` y `sheet.{heading, local_environment, optimize_hint}` (el comando va como parámetro `:command`), en es y en con los mismos parámetros; la descripción de la página ahora nombra los servicios. 118 pruebas de traducciones y Sistema pasan.

**Type:** feature · **Priority:** P0 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-021

**Acceptance Criteria:**

- [ ] Los dos idiomas tienen las mismas claves y los mismos parámetros.
- [ ] Borde: el resumen distingue uno y varios servicios con problemas.

**writeScope:** `lang/es/admin/system-info.php`, `lang/en/admin/system-info.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-023: Servicios primero en la información del sistema

`SystemInformation::groups()` devuelve Servicios primero y suma un resumen de cuántos están bien; versiones, entorno, drivers y archivos en caché siguen con las mismas filas y tonos. Hecho el 2026-12-22: `groups()` da Servicios primero (el reporte del sistema también); `servicesSummary()` cuenta el total, los que funcionan, los nombres de los que tienen advertencia o fallo y si alguno se comprobó, leyendo las filas sin otra consulta; cada servicio con problema suma `problemSince` (racha de advertencia o fallo, `streakSince()`) y `message` solo con `HealthCheckTexts::knownMessage()`, para no mostrar hosts ni rutas de un error crudo. Archivos: `SystemInformation`, `SystemInformationData` (forma de la fila), `SystemInformationTest` y, como cuarto archivo, `SystemReportBuilderTest` por el orden nuevo del reporte. 137 pruebas pasan.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-021

**Acceptance Criteria:**

- [ ] El primer grupo es Servicios y el resumen cuenta los servicios sin problema.
- [ ] Las filas de los demás grupos no cambian de valor ni de tono.
- [ ] Borde: un servicio que no responde cuenta como problema y conserva su fecha de comprobación.

**writeScope:** `app/Modules/Admin/Services/SystemInformation.php`, `app/Modules/Admin/Tests/Services/SystemInformationTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/SystemInformationTest.php`

### TASK-024: Página Sistema como ficha técnica

La vista muestra Servicios arriba, destacados, y el resto en una ficha compacta (versiones, entorno, drivers, caché) como el mockup. Hecho el 2026-12-22: `SystemInfo` lee los grupos una vez por render y da `services()` (línea de resumen con tono e ícono: sin datos, todos bien, o cuántos con problemas en ámbar o rojo, con sus nombres; una tarjeta por servicio con estado, «Última revisión», «mensaje · desde…» y el enlace a su comprobación), `sheet()` (los demás grupos con su ícono), `isLocalEnvironment()` y `suggestsOptimizing()` (producción con algún archivo sin caché); el comando va en `OPTIMIZE_COMMAND`. La vista dibuja los servicios en una sección y la ficha técnica con un recuadro con borde por grupo, la marca «Entorno local» y la nota de `php artisan optimize`. `SystemInformation::SERVICE_CHECKS` pasó a pública para el enlace (cuarto archivo). El plural del resumen se elige por cuántos tienen problemas («1 of 2 services has problems»). 39 pruebas de Sistema y 108 con traducciones pasan; build OK.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-022, TASK-023

**Acceptance Criteria:**

- [ ] Servicios aparece antes que la ficha y con su resumen.
- [ ] Borde: los valores neutros siguen como texto y los demás como insignia con texto, no solo color.

**writeScope:** `app/Modules/Admin/Filament/Pages/SystemInfo/SystemInfo.php`, `app/Modules/Admin/UI/Views/filament/system-info/system-info.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/SystemInfo/SystemInfoTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/SystemInfo/SystemInfoTest.php`

### TASK-025: Documentar Sistema y quitar sus textos sin uso

Quitar las claves de Sistema sin uso y actualizar la página Sistema en `admin.md`. Hecho el 2026-12-22: ninguna clave sobraba; las que no aparecen literalmente se arman con `TEXTS` (`groups.*`, `rows.*`, `values.*`, `services.*`) y `groups.services` la sigue usando el reporte. `admin.md` describe los servicios primero (resumen, tarjetas, mensaje conocido y desde cuándo, enlace) y la ficha técnica (recuadros, entorno local, `php artisan optimize`), y corrige dónde viven los textos (`admin/system-info`, no `admin/monitoring.system_info`). 133 pruebas pasan.

**Type:** chore · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-024, TASK-020

**Acceptance Criteria:**

- [ ] Ninguna clave borrada aparece en `app/`.
- [ ] Borde: los dos idiomas siguen con las mismas claves.

**writeScope:** `lang/es/admin/system-info.php`, `lang/en/admin/system-info.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-026: Probar Sistema en navegador

Crear la prueba de navegador de Sistema en escritorio y móvil, claro y oscuro, español e inglés. Hecho el 2026-12-22: `SystemInfoLayoutTest` abre la página con todo bien y con Horizon caído (mensaje conocido), en 1400 y 375 px, claro y oscuro, español e inglés, con un driver de correo muy largo: nada desborda la página ni los recuadros, los servicios van antes de la ficha, las tarjetas van lado a lado solo en escritorio, la tarjeta del servicio caído sale pintada y muestra su mensaje; 4 pruebas y 184 comprobaciones. El entorno queda en `testing` porque Filament solo acepta ahí las peticiones de Livewire de la prueba; la nota de caché y la marca local las cubre `SystemInfoTest`. La captura mostró que el «desde» faltaba cuando la racha no tenía inicio propio (dos ejecuciones en el mismo segundo): `SystemInformation` ahora toma la fecha de la última ejecución, con su prueba (cuarto y quinto archivo).

**Type:** test · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-025

**Acceptance Criteria:**

- [ ] La ficha y Servicios se ven completos en escritorio y móvil.
- [ ] Borde: los valores largos (versiones, drivers) cortan línea sin desbordar.

**writeScope:** `app/Modules/Admin/Tests/Browser/SystemInfoLayoutTest.php`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/SystemInfoLayoutTest.php`

<!-- 4. Reportes -->

### TASK-027: Mockup de Reportes y del PDF

Preparar un mockup HTML de Reportes y del PDF y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: sin reportes, uno generándose, uno listo, uno fallido, el formulario para pedir cada tipo y un PDF con tablas cortas y largas. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes de la página. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (sin reportes, uno generándose, uno listo, uno fallido, el formulario para pedir cada tipo y un PDF con tablas cortas y largas) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

**Diseño aprobado:**

- Aprobado por el usuario el 2026-12-22.
- Cabecera: «Reportes», «Reportes en PDF del monitoreo. Se borran solos a los 30 días.» y la acción «Nuevo reporte».
- Lista como documentos: cada reporte es una fila con un ícono de hoja según su tipo (sistema, incidentes, comprobación, tarea) y «PDF», el nombre (con su destino: «Comprobación de salud: Redis»), el estado como insignia con texto (Generando en azul con ícono que gira, Listo en verde, Falló en rojo) y una línea con período · tamaño · quién lo pidió y hace cuánto · cuándo se borra.
- Acciones de cada fila: «Descargar» solo en los listos y «Borrar» en listos y fallidos, según la política; sin cambios de comportamiento.
- Generándose: «Se está generando. Te avisamos cuando esté listo.» y, sobre la lista, el aviso de que se actualiza sola mientras uno se genera (el sondeo sigue igual).
- Fallido: mensaje general (no se guarda la causa) «No se pudo generar. Bórralo y pide otro; si vuelve a fallar, revisa la cola de trabajos.»
- Sin reportes: ícono, «Todavía no hay reportes», qué se puede pedir y que se avisa al terminar, y el botón «Nuevo reporte».
- Formulario: los cuatro tipos como opciones con su ícono y la descripción de lo que incluyen (dos columnas en escritorio, una en móvil); el selector de destino solo para comprobación y tarea; el período con botones (la tarea solo 7 y 30 días).
- PDF: la portada no cambia; una tabla de hasta 15 filas no se parte entre páginas (pasa entera a la siguiente); una más larga sigue en la página siguiente repitiendo su encabezado. Las marcas punteadas del mockup no van en el PDF.
- Móvil: las acciones de cada fila bajan debajo del texto, alineadas a la derecha.

### TASK-028: Textos nuevos de Reportes

Agregar a los dos idiomas qué incluye cada tipo de reporte y los textos de la lista como documentos (tipo, período, borrado). Hecho el 2026-12-22: `type_descriptions.{system,incidents,health_check,scheduled_task}` y `list.{count, refreshing, requested_by, requested_by_you, deleted_on, pending_notice, failed_notice}`; el estado vacío ahora dice qué se puede pedir y que se avisa al terminar. Mismas claves y parámetros en es y en; 103 pruebas de traducciones y Reportes pasan.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-027

**Acceptance Criteria:**

- [ ] Cada tipo de `MonitoringReportType` tiene su descripción en los dos idiomas.
- [ ] Borde: los dos idiomas tienen las mismas claves y parámetros.

**writeScope:** `lang/es/admin/reports.php`, `lang/en/admin/reports.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-029: Formulario de reporte que explica cada tipo

`MonitoringReportType` suma `description()`; `RequestReportAction` muestra los tipos como opciones con su descripción (qué incluye cada uno) y conserva los campos de destino y período. Hecho el 2026-12-22: el tipo es un `Radio` con `descriptions()` en dos columnas desde `sm` (una en móvil); destino y período no cambian. Pruebas nuevas: opciones y descripciones del campo (Filament no pinta la ventana en el HTML de la prueba, así que se revisa el campo), destino visible solo para comprobación y tarea, y un pedido de comprobación con destino que guarda tipo, destino, período y quién lo pidió. 190 pruebas de Reportes, páginas con «Exportar» y traducciones pasan.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-028

**Acceptance Criteria:**

- [ ] Cada opción del formulario muestra el nombre y la descripción del tipo.
- [ ] Pedir un reporte crea el mismo registro que antes (tipo, destino, período, quién lo pidió).
- [ ] Borde: un tipo sin destino (Sistema, Incidentes) no muestra el selector de destino.

**writeScope:** `app/Modules/Admin/Enums/MonitoringReportType.php`, `app/Modules/Admin/Filament/Resources/MonitoringReports/Actions/RequestReportAction.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/Pages/ListMonitoringReportsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/Pages/ListMonitoringReportsTest.php app/Modules/Admin/Tests/Enums/MonitoringReportEnumsTest.php`

### TASK-030: Reportes generados como documentos

`MonitoringReportsTable` muestra cada reporte como un documento del mockup: icono del tipo, nombre, período, estado, tamaño y fecha de borrado; «Descargar» y «Borrar» no cambian y la lista se sigue actualizando sola mientras hay reportes pendientes. Hecho el 2026-12-22: una sola columna `Stack` con la vista nueva `UI/Views/filament/reports/report-document.blade.php`, que pinta lo que arma `MonitoringReportsTable::document()` (icono del tipo con «PDF», nombre con destino, insignia con icono que gira mientras se genera, línea «período · tamaño · Pedido por X/ti hace … · Se borra …» y el aviso del pendiente o del fallido). La tabla lleva el contador de reportes como encabezado y, solo con pendientes, la nota «Se actualiza sola…»; sin reportes queda solo el estado vacío. El layout de contenido hace que en móvil las acciones bajen debajo del texto. Tamaño nulo protegido. `ListMonitoringReports.php` no cambió. Pruebas: lista completa, fallido pedido por ti y estado vacío; 111 pruebas pasan; capturas de escritorio oscuro y móvil revisadas sin desborde.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-028, TASK-029

**Acceptance Criteria:**

- [ ] Cada fila muestra tipo, período y fecha de borrado.
- [ ] Con un reporte pendiente la tabla sigue con sondeo; sin pendientes, sin sondeo.
- [ ] Borde: «Descargar» solo aparece en reportes listos y «Borrar» respeta la política.

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringReports/Tables/MonitoringReportsTable.php`, `app/Modules/Admin/Filament/Resources/MonitoringReports/Pages/ListMonitoringReports.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/Pages/ListMonitoringReportsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/Pages/ListMonitoringReportsTest.php`

### TASK-031: PDF sin tablas cortas partidas entre páginas

En `document.blade.php`, una tabla corta (hasta 15 filas) no se parte entre páginas (`break-inside: avoid` en su contenedor) y una larga repite su encabezado en cada página (`thead { display: table-header-group }`). Hecho el 2026-12-22: cada tabla va en un `div data-report-table` con `break-inside-avoid` si tiene 15 filas o menos, y el `thead` lleva `table-header-group`; la cuenta va en un bloque `@php` porque la prueba de textos fijos leía la expresión dentro de la etiqueta como texto. Prueba con 15 y 16 filas en `PdfReportRendererTest`. Revisado en un PDF real de Chrome: una tabla de 85 filas repite sus encabezados en cada página y una de 14 que caía en el cambio de página pasó entera, con su título, a la siguiente. 111 pruebas pasan.

**Type:** fix · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-027

**Acceptance Criteria:**

- [ ] El HTML de una tabla de 15 filas o menos lleva la clase que evita el corte.
- [ ] Borde: una tabla de más de 15 filas no la lleva y repite su encabezado.

**writeScope:** `app/Modules/Admin/UI/Views/reports/document.blade.php`, `app/Modules/Admin/Tests/Services/PdfReportRendererTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/PdfReportRendererTest.php`

### TASK-032: Documentar Reportes y quitar sus textos sin uso

Quitar las claves de Reportes sin uso y actualizar la sección de Reportes en `admin.md` (formulario, documentos, tablas del PDF). Hecho el 2026-12-22: se quitaron `columns.{period,status,size,requested_by,requested_at,deleted_at}` en es y en; el resto se usa, muchas por prefijo (`ReportContent::TEXTS`, estados, tipos, descripciones, notificaciones). En `admin.md`, el título de la sección nombra SOC-107, el punto PDF explica el corte de tablas y el punto Panel tiene los subpuntos Lista, Formulario y Acciones. 117 pruebas pasan.

**Type:** chore · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-030, TASK-031, TASK-025

**Acceptance Criteria:**

- [ ] Ninguna clave borrada aparece en `app/`.
- [ ] Borde: los dos idiomas siguen con las mismas claves.

**writeScope:** `lang/es/admin/reports.php`, `lang/en/admin/reports.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-033: Probar Reportes y el PDF en navegador

Crear la prueba de navegador de Reportes (lista y formulario) y ampliar la del PDF con una tabla corta que no se parte. Hecho el 2026-12-22: `ReportsLayoutTest` recorre es y en, claro y oscuro, a 1400 y 375 px: lista sin desborde de página, tabla ni documentos, contador, nota de actualización, avisos de pendiente y fallido (este con color), acciones debajo del texto solo en móvil; formulario con las cuatro descripciones a la vista, sin desborde, sin destino para Sistema y con destino al elegir Comprobación. `MonitoringReportPdfTest` cuenta los encabezados de tabla por página en el PDF real (fondo gris de la primera celda en el stream de cada página): con 85 + 14 filas da [0, 1, 1, 1, 1]; sin el arreglo da 2 en la cuarta página, comprobado quitándolo un momento. 6 pruebas, 212 comprobaciones. También se nombró la prueba nueva en `admin.md` (tercer archivo).

**Type:** test · **Priority:** P2 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-032

**Acceptance Criteria:**

- [ ] La lista y el formulario se ven completos en escritorio y móvil, claro y oscuro.
- [ ] Borde: en el PDF generado una tabla corta queda en una sola página.

**writeScope:** `app/Modules/Admin/Tests/Browser/ReportsLayoutTest.php`, `app/Modules/Admin/Tests/Browser/MonitoringReportPdfTest.php`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/ReportsLayoutTest.php app/Modules/Admin/Tests/Browser/MonitoringReportPdfTest.php`

<!-- 5. Escritorio -->

### TASK-034: Mockup de los bloques de monitoreo del Escritorio

Preparar un mockup HTML de los bloques de monitoreo del Escritorio y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: sin problemas, varios incidentes abiertos, salud con fallos y advertencias, y sin datos de salud. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes de la página. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** claude

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (sin problemas, varios incidentes abiertos, salud con fallos y advertencias, y sin datos de salud) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

**Diseño aprobado:**

- Aprobado por el usuario el 2026-12-22.
- Los dos bloques no se repiten: «Necesita atención» dice qué hay que resolver y «Salud del sistema» cómo está el sistema.
- «Necesita atención», incidentes: encabezado «Incidentes · N sin resolver»; como máximo 3, una línea cada uno con la gravedad como insignia (Crítico rojo, Advertencia ámbar), el objetivo como enlace (recortado con puntos suspensivos si no cabe) y desde cuándo a la derecha; ya no se muestra quién lo revisa. Debajo «y N más en Incidentes →» si hay más de 3, o «Abrir incidentes →» si no.
- «Necesita atención», resto: anuncios, cuentas suspendidas, respaldos, comprobaciones de salud (con sus conteos de fallos y advertencias), tareas y cola no cambian; sin nada pendiente, «Nada pendiente».
- «Salud del sistema»: icono y color del estado general (correcto verde, advertencias ámbar, fallos rojo) con su frase y «Última comprobación hace …»; dos recuadros: «Disponibilidad, 24 horas» con el porcentaje grande y debajo el de 7 días, y «Por hora» con 24 barras (verde, ámbar o rojo según la disponibilidad de esa hora, como el resumen de Salud); enlaces «Abrir salud →» y «Abrir tareas programadas →». No muestra los conteos de correctas, con advertencia y con fallos. Descripción nueva: «El estado de las comprobaciones de salud.»
- Sin datos de salud: estado vacío «Todavía no hay resultados de salud» con su descripción y el enlace «Abrir salud →».
- Móvil: los bloques uno debajo del otro y los dos recuadros de salud apilados.

### TASK-035: Textos nuevos del Escritorio

Agregar a los dos idiomas los textos de los incidentes cortos de «Necesita atención» y de «Salud del sistema» con el diseño nuevo. Hecho el 2026-12-22: `needs_attention.incidents.{unresolved_short, opened_at, more}` («y :count más en Incidentes», con forma para uno y varios) y `system_health.{uptime, uptime_value, uptime_week, no_runs, hourly, hour, hour_no_runs}`; la descripción de «Salud del sistema» pasa a «El estado de las comprobaciones de salud.». Las claves que dejan de usarse (`statuses`, `scheduled_tasks`, `incidents.since/reviewed_by/nobody`) se quitan en TASK-038. Mismas claves y parámetros en es y en; 94 pruebas de traducciones pasan.

**Type:** feature · **Priority:** P0 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-034

**Acceptance Criteria:**

- [ ] Los dos idiomas tienen las mismas claves y los mismos parámetros.
- [ ] Borde: «y N más» distingue uno y varios.

**writeScope:** `lang/es/admin/dashboard.php`, `lang/en/admin/dashboard.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-036: Incidentes cortos en «Necesita atención»

`NeedsAttentionWidget` muestra como máximo 3 incidentes en una línea cada uno (objetivo, gravedad, desde cuándo) y «y N más» con enlace a Incidentes; las demás secciones no cambian. Hecho el 2026-12-22: `INCIDENT_LIMIT` = 3, la sección da `more` (los que no se muestran) y `openedAt` («Abierto el …» como tooltip) en vez del revisor, y ya no carga `acknowledgedBy`. La vista pone «Incidentes · N sin resolver» y una línea por incidente: insignia de gravedad, el objetivo como enlace simple que se recorta con «…» (el enlace de Filament no se recortaba y en móvil se montaba sobre la hora) y desde cuándo a la derecha; debajo «y N más en Incidentes» o «Abrir incidentes». Pruebas: 5 incidentes muestran 3 y «and 2 more», y 3, 4 y 6 incidentes; el caso sin permiso ya estaba cubierto. 181 pruebas de widgets y traducciones pasan; capturas en escritorio oscuro y móvil revisadas.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-035

**Acceptance Criteria:**

- [ ] Con 5 incidentes abiertos se ven 3 y «y 2 más» enlaza a Incidentes.
- [ ] Borde: con 3 o menos no aparece «y N más»; sin permiso de monitoreo no aparece la sección.

**writeScope:** `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php`, `app/Modules/Admin/UI/Views/filament/widgets/needs-attention.blade.php`, `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`

### TASK-037: «Salud del sistema» alineada con el diseño nuevo

`SystemHealthWidget` usa el mismo lenguaje que Salud (estado general, `HealthBoardSummary` de SOC-106) y no repite los conteos que ya da «Necesita atención»: muestra el estado general, la disponibilidad de 24 h y la última comprobación, con enlaces a Salud y a Tareas programadas. Hecho el 2026-12-22: `getUptime()` lee `HealthBoardSummary::uptime()`, que pasó a público (cuarto archivo, una línea, para no pagar las consultas de incidentes de `forRun()`), y da la disponibilidad de 24 h y 7 días como texto y 24 barras (altura según la disponibilidad, verde al 100 %, ámbar desde 90 %, rojo debajo, gris sin ejecuciones, tooltip «HH:00 · N %»). La vista nueva muestra estado general con «Última comprobación» en `<time>`, los dos recuadros (apilados en móvil) y los enlaces; sin resultados, el estado vacío y solo «Abrir salud». Se quitaron `getScheduledTaskProblemCount()` y los conteos por estado; `latestHealthCheckCounts()` queda para «Necesita atención». Pruebas: disponibilidad y barras con cuatro ejecuciones, «Sin ejecuciones» con una ejecución vieja, enlaces con y sin resultados, y que no salen los conteos. 286 pruebas de widgets, Salud y traducciones pasan; capturas revisadas.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-035

**Acceptance Criteria:**

- [ ] El bloque muestra estado general, disponibilidad de 24 h y última comprobación.
- [ ] Borde: sin resultados de salud muestra su estado vacío; no aparecen los conteos de fallos que ya da «Necesita atención».

**writeScope:** `app/Modules/Admin/Filament/Widgets/SystemHealthWidget.php`, `app/Modules/Admin/UI/Views/filament/widgets/system-health.blade.php`, `app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php`

### TASK-038: Documentar el Escritorio y quitar sus textos sin uso

Quitar las claves del Escritorio sin uso y actualizar la sección del Escritorio en `admin.md`. Hecho el 2026-12-22: se quitaron `needs_attention.incidents.{since,reviewed_by,nobody}`, `system_health.statuses.*` y `system_health.scheduled_tasks.*` en es y en; las demás que la búsqueda daba sin uso se arman por prefijo (indicadores, amistades, gráfico, estados generales, formatos de fecha). En `admin.md`, las filas de `NeedsAttentionWidget` y `SystemHealthWidget` describen el diseño nuevo. 181 pruebas de traducciones y widgets pasan.

**Type:** chore · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-036, TASK-037, TASK-032

**Acceptance Criteria:**

- [ ] Ninguna clave borrada aparece en `app/`.
- [ ] Borde: los dos idiomas siguen con las mismas claves.

**writeScope:** `lang/es/admin/dashboard.php`, `lang/en/admin/dashboard.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-039: Probar el Escritorio en navegador

Crear la prueba de navegador de los bloques de monitoreo del Escritorio en escritorio y móvil, claro y oscuro. Hecho el 2026-12-22: `DashboardMonitoringLayoutTest` recorre es y en, claro y oscuro, a 1400 y 375 px con 5 incidentes (uno de una tarea de nombre largo) y 22 horas de ejecuciones con una hora fallida: sin desborde de la página ni de ningún elemento de los dos bloques, 3 líneas de incidente de 28 px o menos y «y 2 más», el nombre largo cortado sin empujar la hora en móvil, 24 barras pintadas (verdes, rojas y grises) y los dos recuadros de salud lado a lado solo en escritorio. 4 pruebas, 160 comprobaciones. No se tocó `admin.md`: su línea de pruebas del Escritorio se pone al día en el cierre.

**Type:** test · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-038

**Acceptance Criteria:**

- [ ] «Necesita atención» con 5 incidentes ocupa menos alto que antes y «Salud del sistema» se ve completa.
- [ ] Borde: en móvil ningún elemento desborda el ancho.

**writeScope:** `app/Modules/Admin/Tests/Browser/DashboardMonitoringLayoutTest.php`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/DashboardMonitoringLayoutTest.php`

### TASK-041: «Terminados» dice cuándo faltan los trabajos silenciados

Ajuste de la revisión en Chrome: Horizon deja fuera de los terminados los trabajos de `horizon.silenced` y `horizon.silenced_tags`, pero los cuenta por minuto, y la cabecera mostraba «0» terminados con «1/min». Con trabajos silenciados, el paso agrega «sin contar los silenciados». Hecho el 2026-12-22.

**Type:** fix · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-012

**Acceptance Criteria:**

- [ ] Con `horizon.silenced` o `horizon.silenced_tags` el paso Terminados dice «sin contar los silenciados».
- [ ] Borde: sin trabajos silenciados el paso no cambia.

**writeScope:** `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`, `lang/es/admin/queue.php`, `lang/en/admin/queue.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Widgets/QueueOverviewTest.php`

### TASK-042: La columna Error de los fallidos sin la ruta del servidor

Ajuste de la revisión en Chrome: la columna Error mostraba la primera línea con « in /var/www/…:42», que ensanchaba la tabla hasta cortar «Descartar» y enseñaba la ruta del servidor. `FailedJob::exceptionMessage()` quita ese final. Hecho el 2026-12-22.

**Type:** fix · **Priority:** P2 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-012

**Acceptance Criteria:**

- [ ] La columna muestra la clase y el mensaje sin la ruta, y la tabla no se desborda en escritorio.
- [ ] Borde: una primera línea que no termina en «in ruta:línea» queda igual.

**writeScope:** `app/Modules/Admin/Models/FailedJob.php`, `app/Modules/Admin/Tests/Models/FailedJobTest.php`, `docs/architecture/modules/admin.md`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Models/FailedJobTest.php app/Modules/Admin/Tests/Filament/Pages/Queue/QueueMonitorPageTest.php`

### TASK-043: La ruta de «Dónde» se corta en las barras

Ajuste de la revisión en Chrome: la ruta del diagnóstico se partía en medio de una palabra (`.ph` / `p:42`). Cada carpeta se escapa por separado y la línea solo se corta después de una barra (`<wbr>`). Hecho el 2026-12-22.

**Type:** fix · **Priority:** P3 · **Effort:** XS · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-012

**Acceptance Criteria:**

- [ ] La ruta solo se corta después de una barra.
- [ ] Borde: cada parte de la ruta sigue escapada.

**writeScope:** `app/Modules/Admin/UI/Views/filament/queue/view-failed-job.blade.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Queue/Pages/ViewFailedJobTest.php`

<!-- Cierre -->

### TASK-040: Comprobación final del plan

Pasar todas las comprobaciones del proyecto en secuencia: Pint, PHPStan, Rector, Prettier, ESLint, tipos, `build` y `build:ssr`, la suite completa, la de navegador y al final `composer doctor`. Si algo falla, se corrige y se repiten la suite y el doctor. Hecho el 2026-12-22: `admin.md` nombra `DashboardMonitoringLayoutTest`. Pint, Rector (0 cambios) y PHPStan (exit 0) limpios; `composer test`: 4221 pruebas pasan; `composer test:browser`: las dos primeras corridas completas fallaron por tiempo de espera en 4 y luego 3 pruebas de Anuncios, distintas cada vez, con una petición de Livewire al panel sin sesión en el registro; ningún subconjunto lo repite (Admin + Anuncios 41/41, Post + Admin + Anuncios 43/43, todo menos Admin 18/18) y la tercera corrida completa pasó 50/50. Investigado después: Pest cierra los contextos del navegador después de cada prueba, y el «Unauthenticated» es solo una petición de Livewire que una página del panel mandó antes de cerrarse y que el servidor atendió en la prueba siguiente (Anuncios corre justo después de Admin); el servidor la registra y responde con una redirección, sin causar la espera. Seis corridas completas más pasaron 50/50 (tres sin compilar, dos con `composer test:browser` y una justo después de `composer test`), así que los tiempos de espera se atribuyen a carga de la máquina y no se cambió código; Prettier, ESLint, tipos, `build` y `build:ssr` pasan; `composer doctor` al final: 0 fallos, 0 advertencias, 3 avisos informativos.

**Type:** test · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** claude

**Depends on:** TASK-026, TASK-033, TASK-039, TASK-041, TASK-042, TASK-043

**Acceptance Criteria:**

- [ ] `composer test` y `composer test:browser` pasan.
- [ ] `composer doctor` termina con 0 como última comprobación.
- [ ] Borde: si una comprobación falla, el plan no se cierra hasta repetir la suite y el doctor.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `composer test && composer test:browser && composer doctor`

## Failure Modes

- Redis no responde: la Cola muestra «no disponible» sin ceros falsos y el error se reporta (TASK-003, TASK-006).
- Traza sin formato o sin marcos de la aplicación: el diagnóstico queda vacío y la traza completa sigue visible (TASK-008, TASK-009).
- Un usuario borrado en un evento del incidente: «Usuario borrado» (TASK-016).
- Un reporte que falla al generarse: se muestra como fallido y la lista deja de sondear cuando no quedan pendientes (TASK-030).
- Tablas largas en el PDF: se parten y repiten su encabezado (TASK-031).

## Ship Cut

Cada página es un corte usable: si el trabajo se detiene, las páginas terminadas quedan con su rediseño, sus textos, su documentación y su prueba de navegador, y las demás siguen como hoy. TASK-040 corre igual sobre lo que haya.

## Test Coverage Map

- **Cola:** `app/Modules/Admin/Tests/Services/QueueMetricsTest.php`, `app/Modules/Admin/Tests/Services/FailedJobErrorReaderTest.php`, `app/Modules/Admin/Tests/Filament/Pages/Queue/**`, `app/Modules/Admin/Tests/Browser/QueueLayoutTest.php`
- **Incidentes:** `app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/**`, `app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`
- **Sistema:** `app/Modules/Admin/Tests/Services/SystemInformationTest.php`, `app/Modules/Admin/Tests/Filament/Pages/SystemInfo/SystemInfoTest.php`, `app/Modules/Admin/Tests/Browser/SystemInfoLayoutTest.php`
- **Reportes:** `app/Modules/Admin/Tests/Filament/Resources/MonitoringReports/**`, `app/Modules/Admin/Tests/Services/PdfReportRendererTest.php`, `app/Modules/Admin/Tests/Browser/ReportsLayoutTest.php`, `app/Modules/Admin/Tests/Browser/MonitoringReportPdfTest.php`
- **Escritorio:** `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`, `app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php`, `app/Modules/Admin/Tests/Browser/DashboardMonitoringLayoutTest.php`
- **Textos:** `app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`, `app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

## Execution Summary

- Tareas: 43
- Orden: TASK-001 → TASK-002 → TASK-003 → TASK-004 → TASK-005 → TASK-006 → TASK-007 → TASK-008 → TASK-009 → TASK-010 → TASK-011 → TASK-012 → TASK-013 → TASK-014 → TASK-015 → TASK-016 → TASK-017 → TASK-018 → TASK-019 → TASK-020 → TASK-021 → TASK-022 → TASK-023 → TASK-024 → TASK-025 → TASK-026 → TASK-027 → TASK-028 → TASK-029 → TASK-030 → TASK-031 → TASK-032 → TASK-033 → TASK-034 → TASK-035 → TASK-036 → TASK-037 → TASK-038 → TASK-039 → TASK-041 → TASK-042 → TASK-043 → TASK-040
- Camino crítico: TASK-001 → TASK-003 → TASK-004 → TASK-005 → TASK-010 → TASK-011 → TASK-012 → TASK-020 → TASK-025 → TASK-032 → TASK-038 → TASK-039 → TASK-040
- Capa 0: TASK-001, TASK-013, TASK-021, TASK-027, TASK-034
- Capa 1: TASK-002, TASK-003, TASK-008, TASK-014, TASK-016, TASK-022, TASK-023, TASK-028, TASK-031, TASK-035
- Capa 2: TASK-004, TASK-006, TASK-007, TASK-009, TASK-015, TASK-017, TASK-024, TASK-029, TASK-036, TASK-037
- Capa 3: TASK-005, TASK-018, TASK-030
- Capa 4: TASK-010, TASK-019
- Capa 5: TASK-011
- Capa 6: TASK-012
- Capa 7: TASK-020, TASK-041, TASK-042, TASK-043
- Capa 8: TASK-025
- Capa 9: TASK-026, TASK-032
- Capa 10: TASK-033, TASK-038
- Capa 11: TASK-039
- Capa 12: TASK-040

## Task Dependencies

| Task | Depends on |
| --- | --- |
| TASK-001 | — |
| TASK-002 | TASK-001 |
| TASK-003 | TASK-001 |
| TASK-004 | TASK-003 |
| TASK-005 | TASK-002, TASK-004 |
| TASK-006 | TASK-002, TASK-003 |
| TASK-007 | TASK-002 |
| TASK-008 | TASK-001 |
| TASK-009 | TASK-002, TASK-008 |
| TASK-010 | TASK-005, TASK-006, TASK-007 |
| TASK-011 | TASK-009, TASK-010 |
| TASK-012 | TASK-011 |
| TASK-013 | — |
| TASK-014 | TASK-013 |
| TASK-015 | TASK-014 |
| TASK-016 | TASK-013 |
| TASK-017 | TASK-014 |
| TASK-018 | TASK-016, TASK-017 |
| TASK-019 | TASK-015, TASK-018 |
| TASK-020 | TASK-019, TASK-012 |
| TASK-021 | — |
| TASK-022 | TASK-021 |
| TASK-023 | TASK-021 |
| TASK-024 | TASK-022, TASK-023 |
| TASK-025 | TASK-024, TASK-020 |
| TASK-026 | TASK-025 |
| TASK-027 | — |
| TASK-028 | TASK-027 |
| TASK-029 | TASK-028 |
| TASK-030 | TASK-028, TASK-029 |
| TASK-031 | TASK-027 |
| TASK-032 | TASK-030, TASK-031, TASK-025 |
| TASK-033 | TASK-032 |
| TASK-034 | — |
| TASK-035 | TASK-034 |
| TASK-036 | TASK-035 |
| TASK-037 | TASK-035 |
| TASK-038 | TASK-036, TASK-037, TASK-032 |
| TASK-039 | TASK-038 |
| TASK-041 | TASK-012 |
| TASK-042 | TASK-012 |
| TASK-043 | TASK-012 |
| TASK-040 | TASK-026, TASK-033, TASK-039, TASK-041, TASK-042, TASK-043 |
