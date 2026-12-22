# Plan: SOC-106: Rediseño de Salud y del detalle de una comprobación

Issue: [SOC-106](https://linear.app/social-hub-ang/issue/SOC-106/improvement-redesign-the-health-page-and-the-health-check-detail-page) (subtarea de SOC-104) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Salud pasa a leerse como un tablero de estado: el estado general arriba, lo que necesita atención primero y lo demás agrupado por área. El detalle se lee como un instrumento: una cabecera única, un medidor con valor, límite y proyección, o la disponibilidad por día si la comprobación no mide nada. Los mensajes guardados en inglés se traducen también en Incidentes y en el PDF.

Ampliación v2 (TASK-020 a TASK-027): la vista principal sigue el patrón de Tareas programadas, con un resumen de cifras, las marcas por hora de las últimas 24 horas, tarjetas de atención con contexto y una lista única por área.

Ampliación v3 (TASK-028 a TASK-036): el detalle suma una descripción bajo el título, una tarjeta de Disponibilidad con tres cifras y su tendencia, una línea de tiempo con el tiempo en cada estado, un filtro y una lista corta, y tooltips en la gráfica y en el medidor.

Ampliación v4 (TASK-037 a TASK-042): «Ejecutar comprobaciones» queda en el Registro de actividad con quién lo pidió y desde dónde, y la página de Salud deja de depender del plugin `shuvroroy/filament-spatie-laravel-health`, que se quita.

Un solo PR. Una tarea a la vez; al terminar cada una se resumen los cambios y las validaciones, y se pausa para revisión. Las tareas que cambian una página incluyen capturas: ahí se aprueba el diseño. Cada tarea PHP pasa Pint en sus archivos, Rector (clear-cache, dry, apply), PHPStan y solo sus propias pruebas, en secuencia. La suite completa y `composer doctor` corren únicamente en la última tarea.

## Scope Challenge

- Modo EXPANSION y revisión claude, elegidos por el usuario el 2026-12-21.
- El panel lateral «Ver detalles» se quita, decidido por el usuario: el detalle queda como único lugar.
- Sin bocetos, como en SOC-105: la referencia es el diseño ya aprobado de Tareas programadas y la descripción de SOC-106.
- La ampliación cubre Incidentes y el PDF. Los correos y Slack quedan fuera: omiten el mensaje a propósito, porque puede traer datos internos.
- Ya existe: los componentes compartidos, el historial, la disponibilidad, las tendencias y los límites. Es nuevo: áreas, tablero, medidores, disponibilidad por día y agrupación de fallos.
- Propuesto en el plan: proyección como advertencia hasta 30 días, «Más de un año» desde 366, y el límite en la gráfica desde la mitad de su valor.
- Propuesto en el plan: fallos iguales con menos de una hora de separación forman un grupo.
- Ampliación v4 pedida por el usuario el 2026-12-21: auditar «Ejecutar comprobaciones» y quitar el plugin de Filament de Salud, ya sin uso real tras el rediseño.

## Prerequisites

- SOC-105 está en `main` (PR 102, 2026-12-21).
- Rama `soc-106-improvement-redesign-the-health-page-and-the-health-check` creada por el usuario al hacer el primer commit; el trabajo sigue en `gitbutler/workspace`.
- Chromium de Playwright instalado para TASK-018.

## Non-Goals

- Cola, Incidentes, Sistema, Reportes y Escritorio: su rediseño es SOC-107. Aquí Incidentes y el PDF solo reciben los mensajes traducidos.
- Agregar mensajes a los correos o a Slack.
- Comprobaciones, límites, permisos, datos guardados, migraciones o dependencias nuevas.
- Cambiar lo que guarda `health:check`: la traducción ocurre al mostrar.
- Ejecutar una sola comprobación desde su detalle: el botón sigue ejecutando todas, como hace `health:check`.
- Quitar `spatie/laravel-health`, que sigue siendo la base de las comprobaciones.

## Contracts

- Traducción: solo `HealthCheckTexts` traduce textos guardados. `HealthCheckResults::labelFor()` y `translatedText()` conservan su firma, porque los usan `MonitoringTargetType`, Incidentes y Reportes.
- Estado e icono: solo `HealthCheckStatus` decide texto, icono, color y orden. Nada depende solo del color.
- Los componentes reciben datos listos y no consultan la base. `gauge` sigue funcionando sin `warning`.
- Los datos salen del historial guardado (7 días) y de los resúmenes diarios (365 días). Ver una página no ejecuta comprobaciones.
- Registro: Laravel resuelve los servicios nuevos sin registrarlos; `AdminPanelProvider` ya usa `HealthCheckResults` y `ViewHealthCheck` ya monta sus widgets.
- Permisos: `admin.monitoring.view` para ver y `admin.monitoring.runChecks` para ejecutar. `checkName` sigue bloqueado.
- Rutas: no cambian `/admin/health-check-results`, `/admin/health/{check}` ni `?run=`.

## Existing Code Leverage

- Componentes de SOC-105: `status-header`, `status-summary`, `gauge`, `run-strip` y `timeline`.
- `HealthCheckHistory`, `HealthCheckAvailability`, `HealthCheckMeasurements` y `HealthCheckTrends`.
- `ViewScheduledTask` y su vista: cabecera con problema, incidente y acción.
- `ScheduledTaskRuntimeChart`: fechas cortas, unidad en el eje y huecos.
- `ManagesMonitoringTarget` y `target-settings.blade.php`: gravedad, silencio e incidentes.
- `Tests/Support/MonitoringFactories` y las pruebas actuales de Salud.

## Tasks

### TASK-001: Textos nuevos de Salud en español e inglés

Agregar a los dos archivos los textos que usan las demás tareas: estado general, áreas, estados, problema activo, disponibilidad por día, medidor, proyección, grupos de la línea de tiempo y los mensajes con números. No se borra ninguna clave todavía; las que sobren se quitan en TASK-017.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**writeScope:**

- `lang/es/admin/health.php`
- `lang/en/admin/health.php`

**Acceptance Criteria:**

- Los dos idiomas tienen las mismas claves y los mismos parámetros.
- Borde: los textos con cantidad distinguen uno y varios («1 tarea atrasada», «7 tareas atrasadas»).

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-002: Traducir los mensajes con números de las comprobaciones

Crear `HealthCheckTexts`, el único lugar que traduce el nombre, el resumen y el mensaje guardados de una comprobación. Además de los textos fijos, reconoce por patrón los que llevan números o nombres: disco, memoria de Redis, base de datos, tablas, programador, modo debug, entorno, Reverb y errores de conexión. «Late: …» y «Failed: …» de Tareas programadas pasan a decir cuántas tareas hay de cada una, sin nombres técnicos. `HealthCheckResults::labelFor()` y `translatedText()` quedan como accesos directos, así que Incidentes y Reportes no cambian su código. Incluye las cuatro pruebas que esperaban esos textos en inglés, en dos archivos más: son 5 archivos en total, aprobado por el usuario el 2026-12-21 para no dejar pruebas en rojo entre tareas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckTexts.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthCheckTextsTest.php` (nuevo)
- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- «3.08 MB used» sale como «3,08 MB usados» en español y con punto en inglés; «18%» no pierde su número.
- El mensaje de siete tareas atrasadas dice la cantidad y no contiene `activity-log:purge`.
- Borde: un texto que ningún patrón reconoce sale igual que se guardó, y el detalle técnico de un error de conexión se conserva.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckTextsTest.php`

### TASK-003: Estados y áreas de las comprobaciones

Crear `HealthCheckStatus` (bien, advertencia, falló, error al revisar, omitida) con su texto, icono, color y orden de gravedad, y `HealthCheckArea` (base y almacenamiento, procesos, respaldos, aplicación) con su texto, icono y las comprobaciones que contiene. Sin docblocks en los casos.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Enums/HealthCheckStatus.php` (nuevo)
- `app/Modules/Admin/Enums/HealthCheckArea.php` (nuevo)
- `app/Modules/Admin/Tests/Enums/HealthCheckEnumsTest.php` (nuevo)

**Acceptance Criteria:**

- Cada comprobación registrada, también las tres que solo corren en producción, tiene un área.
- Borde: una comprobación desconocida cae en «Aplicación» y un estado desconocido no rompe la página.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Enums/HealthCheckEnumsTest.php`

### TASK-004: Preparar los datos del tablero de Salud

Crear `HealthCheckBoard`: recibe la última ejecución guardada y devuelve el estado general, cuántas comprobaciones hay en cada estado, las que necesitan atención de la más grave a la menos grave, y las demás agrupadas por área. No consulta nada por comprobación.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002, TASK-003

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckBoard.php` (nuevo)
- `app/Modules/Admin/Data/HealthCheckResultData.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthCheckBoardTest.php` (nuevo)

**Acceptance Criteria:**

- Error al revisar y falló van antes que advertencia, y ninguna de ellas se repite en su área.
- Un área sin comprobaciones que mostrar no aparece.
- Borde: sin ninguna ejecución guardada devuelve un tablero vacío, no un error.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckBoardTest.php`

### TASK-005: Rediseñar el listado de Salud como tablero de estado

Reescribir la vista propia: arriba el estado general con `status-summary` y la hora de la última ejecución; después las que necesitan atención, grandes y con su mensaje; al final las que están bien, en filas compactas por área. Se quitan el panel lateral «Ver detalles», las pestañas de filtro y los estilos del paquete; cada comprobación abre su página. La de Tareas programadas enlaza además a esa página. Se conservan «Ejecutar comprobaciones», la vista de una ejecución guardada (`?run=`) y el aviso de datos atrasados. Las pruebas del panel lateral se cambian por las del comportamiento nuevo.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-004

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-results.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

**Acceptance Criteria:**

- Una comprobación que falla aparece antes que cualquiera que está bien, con su mensaje traducido.
- Cada comprobación de la última ejecución enlaza a su detalle; las de una ejecución guardada, no.
- Sin `admin.monitoring.runChecks` no se pueden ejecutar las comprobaciones.
- Borde: sin resultados, o con una ejecución guardada que ya no existe, se muestra un estado vacío claro.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

### TASK-006: Mostrar el límite de advertencia en el medidor

Agregar a `gauge` una propiedad opcional `warning` con número, etiqueta y texto: una marca sobre la barra y su valor en la lista. Sin ella, el componente queda igual.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/gauge.blade.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php`

**Acceptance Criteria:**

- La marca queda en su porcentaje del límite y el valor también se lee como texto.
- Borde: sin límite no hay barra ni marca, pero el texto de la advertencia sigue visible.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php`

### TASK-007: Preparar los medidores de una comprobación

Crear `HealthCheckGauges`: para cada medida devuelve valor, advertencia, límite, proyección y color, listos para `gauge`. La proyección solo es advertencia si el límite llega en 30 días o menos; entre 31 y 365 días es un dato neutro, y después dice «Más de un año». Se lee el historial de 30 días una sola vez para todas las medidas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckGauges.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthCheckGaugesTest.php` (nuevo)

**Acceptance Criteria:**

- Una proyección de 2991 días sale como «Más de un año», sin color de advertencia; una de 12 días, sí lo lleva.
- La comprobación de tablas devuelve un medidor por tabla, con el más cercano a su límite primero.
- Borde: una comprobación sin medidas o sin ejecuciones devuelve una lista vacía; una medida que no crece no tiene proyección.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckGaugesTest.php`

### TASK-008: Usar la cabecera compartida en el detalle

Reemplazar la primera sección por `status-header`: estado, desde cuándo, última ejecución y descripción, y solo si falla, el problema con su mensaje, el enlace al incidente y «Ejecutar comprobaciones». El nombre queda solo como título. Los enlaces de «Relacionado» pasan a la cabecera y los avisos de abajo no repiten el incidente del problema, igual que en `ViewScheduledTask`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-003

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/UI/Views/filament/health/view-health-check.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- El nombre y el estado aparecen una sola vez en el contenido de la página.
- Quien solo puede ver no recibe el botón de ejecutar; «Exportar» y «Avisos» siguen igual.
- Borde: una comprobación sin historial muestra la cabecera con «Sin datos» y un texto que explica cuándo habrá.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-009: Calcular la disponibilidad por día

Agregar a `HealthCheckAvailability` un método que devuelve, para una comprobación y un rango de días, cada día con su porcentaje y cuántas ejecuciones hubo en cada estado. Reutiliza los resúmenes diarios y el historial que ya lee la clase.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckAvailability.php`
- `app/Modules/Admin/Tests/Services/HealthCheckAvailabilityTest.php`

**Acceptance Criteria:**

- Hoy sale del historial y los días anteriores de su resumen, sin contarse dos veces.
- Borde: un día sin ejecuciones aparece sin porcentaje, no como 0 %.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckAvailabilityTest.php`

### TASK-010: Convertir las tarjetas en la disponibilidad por día

Reescribir `HealthCheckOverview`: deja las cifras de 24 horas y 7 días y suma una tira de 30 días con `run-strip`, con el porcentaje y los fallos de cada día al señalarlo. Quita las tarjetas de valor actual y proyección, que pasan al medidor.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001, TASK-003, TASK-009

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-overview.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

**Acceptance Criteria:**

- La tira tiene 30 marcas, de la más antigua a hoy, y un día con fallos se distingue por icono y texto.
- Borde: una comprobación nueva muestra «Sin datos» en los días anteriores y no afirma que falló.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

### TASK-011: Poner el medidor o la disponibilidad como pieza principal

En el detalle, mostrar los medidores de TASK-007 justo debajo de la cabecera y quitar la sección «Medidas». Si la comprobación mide algo, el orden es medidores, crecimiento, disponibilidad y cambios de estado; si no mide nada, la disponibilidad va primero.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-007, TASK-008, TASK-010

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/UI/Views/filament/health/view-health-check.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- El valor, el límite y la proyección aparecen en un solo lugar.
- Funciona con una medida (disco), con varias tablas y sin medidas (Redis).
- Borde: si la última ejecución no guardó su medida, no quedan medidores ni gráfica vacíos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-012: Hacer visible el crecimiento en la gráfica

Ajustar el eje a los valores en vez de llegar siempre al límite. La línea del límite usa un color y un trazo propios y solo se dibuja cuando el valor ya pasa de la mitad del límite; si está lejos, la descripción lo dice en texto. Fechas cortas, unidad en el eje, números en el idioma del panel y huecos donde no hay datos, como en `ScheduledTaskRuntimeChart`.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

**Acceptance Criteria:**

- Con un valor lejos del límite, el límite no entra en los datos de la gráfica y su valor aparece en la descripción.
- El límite nunca tiene el color de una medida.
- Borde: una hora o un día sin datos corta la línea; con varias tablas, cada una conserva su límite.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

### TASK-013: Agrupar los fallos que se repiten

Crear `HealthCheckStatusGroups`: a partir de `HealthCheckHistory::statusChanges()` une los períodos con el mismo problema separados por menos de una hora en buen estado, y dice cuántas veces pasó, entre qué horas y cuánto duró en total. Compara los mensajes sin sus números. El límite de entradas se aplica después de agrupar.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckStatusGroups.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthCheckStatusGroupsTest.php` (nuevo)

**Acceptance Criteria:**

- Seis fallos iguales en dos horas dan una entrada con 6 veces y la suma de lo que duraron.
- Dos problemas distintos, o separados por una hora o más, no se unen.
- Borde: un problema que sigue activo queda abierto, sin hora de fin.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckStatusGroupsTest.php`

### TASK-014: Mostrar los cambios de estado con la línea de tiempo compartida

Usar `timeline` en `HealthCheckStatusTimeline` con los grupos de TASK-013: los fallos con su color, icono y mensaje traducido; los períodos buenos, discretos y sin detalle.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-002, TASK-003, TASK-013

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-status-timeline.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

**Acceptance Criteria:**

- Un grupo muestra cuántas veces falló, el rango de horas y el tiempo total.
- Un mensaje con HTML se imprime escapado.
- Borde: sin ejecuciones en 7 días se muestra el estado vacío.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

### TASK-015: Mensajes traducidos en Incidentes

Ampliación elegida por el usuario. El detalle de un incidente ya pasa por `translatedText()`, así que recibe los mensajes con números desde TASK-002; aquí se comprueba y se corrige lo que falte. Los correos y Slack siguen sin incluir el mensaje, a propósito, porque puede traer datos internos.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Schemas/MonitoringIncidentInfolist.php`
- `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

**Acceptance Criteria:**

- Un incidente de disco muestra «El disco está casi lleno» con su porcentaje en español.
- Borde: el mensaje de una tarea programada se muestra como se guardó.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

### TASK-016: Mensaje de cada cambio de estado en el PDF

Ampliación elegida por el usuario. Agregar a la tabla de cambios de estado del PDF de una comprobación una columna con el mensaje traducido. El título de la columna reutiliza `admin/health.detail.header.message`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckReportBuilder.php`
- `app/Modules/Admin/Tests/Services/HealthCheckReportBuilderTest.php`

**Acceptance Criteria:**

- El PDF en español muestra el mensaje traducido junto a cada fallo.
- Borde: un período sin mensaje muestra «—».

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckReportBuilderTest.php`

### TASK-017: Quitar los textos sin uso y documentar Salud

Borrar de los dos idiomas las claves que ya nadie usa, después de buscar cada una en `app`, `resources` y las pruebas. Actualizar en `admin.md` el listado, el detalle, los servicios y enums nuevos, y que `HealthCheckTexts` es el único lugar que traduce textos guardados.

**Type:** docs · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-005, TASK-011, TASK-012, TASK-014, TASK-015, TASK-016

**writeScope:**

- `lang/es/admin/health.php`
- `lang/en/admin/health.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Los dos idiomas siguen con las mismas claves y las pruebas de Salud pasan.
- Borde: no se borra una clave que se arma con una variable, como las de `descriptions` o `units`.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Filament/Pages/Health/`

### TASK-018: Probar Salud en navegador, en escritorio y móvil

Crear una prueba de navegador para el listado y tres detalles (una medida, varias tablas, sin medidas) en claro y oscuro, español e inglés. Mover a `Tests/Support` los scripts que miden desbordes, hoy dentro de `ScheduledTasksLayoutTest`, para usarlos en las dos.

**Type:** test · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017

**writeScope:**

- `app/Modules/Admin/Tests/Browser/HealthLayoutTest.php` (nuevo)
- `app/Modules/Admin/Tests/Support/LayoutScripts.php` (nuevo)
- `app/Modules/Admin/Tests/Browser/ScheduledTasksLayoutTest.php`

**Acceptance Criteria:**

- A 1400 px y a 375 px ninguna página se desplaza hacia los lados.
- A 1400 × 900 se ven sin desplazarse la primera comprobación que falla y, en su detalle, el estado, el problema y la acción.
- Borde: no hay errores de JavaScript en una comprobación sin historial.

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/HealthLayoutTest.php app/Modules/Admin/Tests/Browser/ScheduledTasksLayoutTest.php`

### TASK-019: Comprobación final del plan

Última tarea. Ejecutar en orden y sin paralelo: Pint, Rector, PHPStan, comprobaciones del frontend, pruebas de navegador, `composer test` y, al final de todo, `composer doctor`. No cambia archivos; si algo falla, se corrige en los archivos de la tarea que lo causó y se repite. Si se agregan tareas después, la nueva última repite la suite y el doctor.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-018

**writeScope:**

- Ninguno: solo comprobaciones.

**Acceptance Criteria:**

- La suite completa y `composer doctor` terminan con código 0.
- Borde: si algo falla, el plan no se da por terminado hasta repetir la suite y el doctor.

**validateCommand:** `composer test && composer doctor`

### TASK-020: Marcas por hora de las últimas 24 horas

Ampliación v2, a partir del boceto aprobado. Servicio nuevo que, con un número fijo de consultas agrupadas sobre el historial (índice `check_name, created_at`, como `HealthCheckAvailability`), da para cada comprobación una marca por hora de las últimas 24: el peor estado de esa hora (falla antes que advertencia y que bien; `crashed` cuenta como falla y `skipped` no cuenta), con el formato que toma una fila de marcas (hora, estado con etiqueta, ícono y tono). Una hora sin ejecuciones es `NoData`. Ordena primero las comprobaciones que tuvieron algún problema y dice cuántas estuvieron bien todo el día.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** ninguna

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckHourlyMarks.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthCheckHourlyMarksTest.php` (nuevo)

**Acceptance Criteria:**

- Una comprobación que falló entre las 10:00 y las 10:59 tiene esa marca en falla y las demás horas en bien.
- Carga las 24 horas de todas las comprobaciones con el mismo número de consultas para 3 y para 13 comprobaciones.
- Borde: una hora sin ejecuciones es «Sin datos», y una comprobación sin ejecuciones en 24 horas no rompe el resultado.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckHourlyMarksTest.php`

### TASK-021: Cifras del resumen de Salud

Ampliación v2. Servicio nuevo con las cifras del resumen: el problema más antiguo de las que necesitan atención (comprobación y desde cuándo, con `HealthCheckHistory::statusSince()`), la disponibilidad del conjunto en 24 horas y 7 días (ejecuciones OK sobre las que cuentan, sin las omitidas), la medida de la última ejecución más cerca de su límite de falla (con `HealthCheckMeasurements`; la proyección se queda en el detalle) y los incidentes sin resolver de comprobaciones (cuántos y de cuáles). Lee la ejecución que recibe y el historial; no corre ninguna comprobación.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** ninguna

**writeScope:**

- `app/Modules/Admin/Services/HealthBoardSummary.php` (nuevo)
- `app/Modules/Admin/Tests/Services/HealthBoardSummaryTest.php` (nuevo)

**Acceptance Criteria:**

- Con dos comprobaciones fallando, el problema más antiguo es el que lleva más tiempo en su estado.
- La medida más cerca del límite es la de mayor porcentaje de su límite de falla; una medida sin límite no cuenta.
- Borde: sin ejecuciones, sin medidas o sin incidentes, cada cifra es nula y no hay error.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthBoardSummaryTest.php`

### TASK-022: Textos del resumen nuevo de Salud

Ampliación v2. Agregar en los dos idiomas los textos del rediseño: la descripción de la página; la sección Resumen (título, descripción con el número de comprobaciones y la última ejecución, la alerta del problema más antiguo y las tres cifras); «Últimas 24 horas» (título, descripción, «hace 24 h», «ahora» y cuántas comprobaciones no tuvieron problemas); las tarjetas de atención (desde cuándo, última ejecución, ver incidente) y «Todas las comprobaciones». Los conteos van con `trans_choice`. Las claves viejas que el rediseño deje sin uso se quitan en TASK-025.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** ninguna

**writeScope:**

- `lang/en/admin/health.php`
- `lang/es/admin/health.php`

**Acceptance Criteria:**

- Los dos idiomas tienen las mismas claves y la prueba de paridad pasa.
- Borde: los textos con conteo dicen «1 comprobación» y «2 comprobaciones» en español, y «1 check» y «2 checks» en inglés.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`

### TASK-023: Resumen y «Últimas 24 horas» en la página Salud

Ampliación v2. La página pasa a secciones con ícono, título y descripción, como Tareas programadas, con una descripción bajo el título (`HasPageDescription`) y «Ejecutar comprobaciones» como botón secundario. El resumen muestra la alerta con el problema más antiguo y su enlace al detalle, la barra de estados y tres cifras: la disponibilidad con su línea de las 24 horas, la medida más cerca de su límite y los incidentes abiertos. Se quita la línea «En cero». Debajo, «Últimas 24 horas»: una fila por comprobación con problemas, con su marca por hora (cada marca dice su hora y su estado, sin depender del color), y una línea con cuántas estuvieron bien. Una ejecución guardada (`?run=`) muestra solo el resumen de esa ejecución, sin las cifras del historial. Se revisa con capturas en Chrome.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-020, TASK-021, TASK-022

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-results.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

**Acceptance Criteria:**

- Con Respaldos fallando desde hace 10 días, la alerta lo nombra con su antigüedad y enlaza a su detalle.
- «Últimas 24 horas» muestra primero las comprobaciones con problemas y cuenta las demás.
- Borde: sin ninguna ejecución se ve el aviso vacío, sin cifras, y una ejecución guardada no muestra las cifras del historial.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

### TASK-024: Tarjetas de atención y lista de todas las comprobaciones

Ampliación v2. Las tarjetas de «Necesitan atención» pasan a fondo neutro con una franja del color del estado a la izquierda, y suman desde cuándo, la última ejecución, el enlace a su incidente abierto y el de la página relacionada (Respaldos, Tareas programadas). «El resto, por área» pasa a «Todas las comprobaciones»: una sola lista a lo ancho agrupada por área, sin el hueco de las dos columnas, y las comprobaciones que miden algo llevan una barra contra su límite de falla, ámbar desde el de advertencia. Se revisa con capturas en Chrome.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-023

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-results.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

**Acceptance Criteria:**

- La tarjeta de Respaldos dice desde cuándo falla y enlaza a su incidente y a la página de Respaldos.
- El espacio en disco al 19 % muestra su barra al 19 %, y una comprobación que no mide nada no muestra barra.
- Borde: una comprobación sin incidente abierto no muestra ese enlace, y un administrador sin acceso a Respaldos no ve el enlace a esa página.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

### TASK-025: Quitar los textos viejos del listado y documentar el rediseño

Ampliación v2. Borrar de los dos idiomas las claves del listado que el rediseño dejó sin uso, después de buscar cada una en `app`, `resources` y las pruebas. Actualizar en `admin.md` la descripción de la página Salud: el resumen con sus cifras, «Últimas 24 horas», las tarjetas de atención, la lista por área y los dos servicios nuevos.

**Type:** docs · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-024

**writeScope:**

- `lang/en/admin/health.php`
- `lang/es/admin/health.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Los dos idiomas siguen con las mismas claves y las pruebas de Salud pasan.
- Borde: no se borra una clave que se arma con una variable, como las de `descriptions`, `units` o los nombres de las medidas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Filament/Pages/Health/`

### TASK-026: Probar el rediseño del listado en navegador

Ampliación v2. Ajustar la prueba de navegador de Salud al listado nuevo, con los scripts de `Tests/Support/LayoutScripts`: claro y oscuro, español e inglés, escritorio y móvil.

**Type:** test · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-025

**writeScope:**

- `app/Modules/Admin/Tests/Browser/HealthLayoutTest.php`

**Acceptance Criteria:**

- A 1400 px y a 375 px el listado no se desplaza hacia los lados, tampoco la fila de marcas por hora.
- A 1400 × 900 se ven sin desplazarse la alerta con el problema más antiguo y las tres cifras del resumen.
- Borde: no hay errores de JavaScript con una comprobación sin historial.

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/HealthLayoutTest.php`

### TASK-027: Comprobación final de la ampliación

Última tarea de la ampliación v2: reemplaza a TASK-019 como cierre del plan. Ejecutar en orden y sin paralelo: Pint, Rector, PHPStan, comprobaciones del frontend, pruebas de navegador, `composer test` y, al final de todo, `composer doctor`. No cambia archivos; si algo falla, se corrige en los archivos de la tarea que lo causó y se repite.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-026

**writeScope:**


**Acceptance Criteria:**

- La suite completa y `composer doctor` terminan con código 0.
- Borde: si algo falla, el plan no se da por terminado hasta repetir la suite y el doctor.

**validateCommand:** `composer test && composer doctor`

### TASK-028: Textos del rediseño del detalle

Ampliación v3, a partir del boceto aprobado. Agregar en los dos idiomas los textos nuevos del detalle: la frecuencia que sigue a la descripción bajo el título; en Disponibilidad la descripción larga, la cifra de 30 días, la tendencia contra el periodo anterior (más, menos, igual), las ejecuciones con fallos en 24 horas, los días con fallos y la caída más larga, y las ejecuciones correctas de un día; en Cambios de estado la descripción larga, el tiempo en cada estado, el filtro «Todos / Solo problemas», los títulos «Hoy» y «Ayer» y «Mostrar N más»; el tooltip de la gráfica («% de su límite de falla») y el del medidor. Los conteos van con `trans_choice`.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:**

- `lang/en/admin/health.php`
- `lang/es/admin/health.php`

**Acceptance Criteria:**

- Los dos idiomas tienen las mismas claves y pasan las pruebas de paridad y de textos.
- Borde: los textos con conteo usan formas de singular y plural en los dos idiomas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php tests/Feature/Translation`

### TASK-029: Descripción bajo el título del detalle

Ampliación v3. El detalle muestra bajo el título, con `HasPageDescription`, qué hace la comprobación (`detail.descriptions.*`, o el texto genérico) y cada cuánto se ejecuta. La cabecera deja de repetir esa descripción y queda con el estado, desde cuándo, la última ejecución, los enlaces relacionados y el problema.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/UI/Views/filament/health/view-health-check.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- El detalle de Cola muestra bajo el título qué hace la comprobación y que se ejecuta cada minuto, en el idioma del panel.
- La descripción no aparece dos veces en la página.
- Borde: una comprobación sin descripción propia muestra el texto genérico bajo el título.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-030: Tiempo en cada estado y caída más larga

Ampliación v3. `HealthCheckStatusGroups` suma un resumen de un periodo: cuántos segundos pasó la comprobación en cada estado (desde su primera ejecución del periodo hasta ahora, el periodo en curso incluido) y su caída más larga (el grupo con fallos de más duración, con su inicio). Lee los mismos cambios de estado que la línea de tiempo, sin límite de entradas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** ninguna

**writeScope:**

- `app/Modules/Admin/Services/HealthCheckStatusGroups.php`
- `app/Modules/Admin/Tests/Services/HealthCheckStatusGroupsTest.php`

**Acceptance Criteria:**

- Con 6 días bien y 8 horas con fallos, el resumen da esos segundos a cada estado.
- La caída más larga es el grupo con fallos de más duración, aunque haya otros más recientes.
- Borde: sin ejecuciones en el periodo el resumen está vacío y no hay caída más larga.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/HealthCheckStatusGroupsTest.php`

### TASK-031: Tarjeta de Disponibilidad más completa

Ampliación v3. La tarjeta de Disponibilidad lleva la descripción larga y tres cifras: 24 horas (con cuántas ejecuciones fallaron en ellas), 7 días y 30 días, estas dos con su tendencia contra el periodo anterior (`HealthCheckAvailability::percentage()`). Debajo, los días con fallos de los 30 y la caída más larga de los 7 (TASK-030). El tooltip de cada día suma sus ejecuciones correctas al porcentaje y a las fallidas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-030

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-overview.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

**Acceptance Criteria:**

- Con 98 % en 7 días y 97,6 % la semana anterior, la cifra de 7 días dice que subió 0,4 puntos.
- El tooltip de un día con fallos dice su porcentaje, sus ejecuciones correctas y las fallidas.
- Borde: sin datos del periodo anterior la cifra no muestra tendencia, y sin caídas no muestra la más larga.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckOverviewTest.php`

### TASK-032: Cambios de estado: resumen, filtro y lista corta

Ampliación v3. La línea de tiempo lleva la descripción larga, arriba una barra con el tiempo en cada estado (TASK-030, con el texto de cada parte), un filtro «Todos / Solo problemas» con el conteo de cada uno y las entradas agrupadas por día («Hoy», «Ayer», la fecha). Muestra las 5 más recientes y un botón «Mostrar N más» que suma de a 10, en el componente Livewire del widget; el filtro vuelve a 5.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-030

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php`
- `app/Modules/Admin/UI/Views/filament/health/health-check-status-timeline.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

**Acceptance Criteria:**

- Con 17 cambios se ven 5 y el botón dice «Mostrar 12 más»; al usarlo se ven 15.
- «Solo problemas» deja solo las entradas con fallo o advertencia y su conteo coincide.
- Borde: con 5 entradas o menos no hay botón, y sin entradas se ve el estado vacío sin barra ni filtro.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckStatusTimelineTest.php`

### TASK-033: Tooltip en la línea de la gráfica de medición

Ampliación v3. La gráfica de medición muestra el tooltip al pasar por cualquier punto del eje (modo índice, sin tener que tocar el punto), con una guía vertical, la fecha, el valor con su unidad y qué parte de su límite de falla es. Las líneas de los límites no salen en el tooltip.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

**Acceptance Criteria:**

- Las opciones de la gráfica usan el modo índice sin intersección y dejan fuera del tooltip las líneas de límite.
- El tooltip dice el valor con su unidad y su porcentaje del límite de falla.
- Borde: una medida sin límite de falla muestra solo el valor.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health/Widgets/HealthCheckTrendChartTest.php`

### TASK-034: Tooltip en el medidor

Ampliación v3. El medidor compartido muestra al pasar el cursor un tooltip de Filament (`x-tooltip`) con el valor, la advertencia, el límite y la proyección, los mismos datos que ya dice como texto. Sin límite no hay barra y tampoco tooltip.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/gauge.blade.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php`

**Acceptance Criteria:**

- El medidor con límite lleva el tooltip con el valor, la advertencia, el límite y la proyección.
- El tooltip escapa los textos.
- Borde: un medidor sin límite no lleva tooltip.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php`

### TASK-035: Documentar y probar en navegador el detalle

Ampliación v3. Actualizar en `admin.md` el detalle: la descripción bajo el título, la tarjeta de Disponibilidad, el resumen y la lista corta de Cambios de estado y los tooltips. La prueba de navegador del detalle revisa que «Mostrar más» y el filtro no hagan desplazar la página hacia los lados, en claro y oscuro, español e inglés, escritorio y móvil.

**Type:** test · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-029, TASK-031, TASK-032, TASK-033, TASK-034

**writeScope:**

- `docs/architecture/modules/admin.md`
- `app/Modules/Admin/Tests/Browser/HealthLayoutTest.php`

**Acceptance Criteria:**

- A 1400 px y a 375 px el detalle no se desplaza hacia los lados, tampoco al usar «Mostrar más».
- Borde: no hay errores de JavaScript en el detalle de una comprobación sin historial.

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/HealthLayoutTest.php`

### TASK-036: Comprobación final de la ampliación v3

Última tarea de la ampliación v3: reemplaza a TASK-027 como cierre del plan. Ejecutar en orden y sin paralelo: Pint, Rector, PHPStan, comprobaciones del frontend, pruebas de navegador, `composer test` y, al final de todo, `composer doctor`. No cambia archivos; si algo falla, se corrige en los archivos de la tarea que lo causó y se repite.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-035

**writeScope:**


**Acceptance Criteria:**

- La suite completa y `composer doctor` terminan con código 0.
- Borde: si algo falla, el plan no se da por terminado hasta repetir la suite y el doctor.

**validateCommand:** `composer test && composer doctor`

### TASK-037: Evento de auditoría «Comprobaciones de salud ejecutadas»

Ampliación v4. Agregar el caso `HealthChecksRun = 'admin.health_checks_run'` a `ActivityLogAdminEvent`, junto a `ScheduledTaskRunManually`, con su nombre en el Registro de actividad en inglés y español (`events.admin.health_checks_run`). `ActivityLogEventCatalogTest` ya recorre todos los casos y exige sus textos, así que no necesita cambios. `ActivityLogPrivacyTest` exige que algún servicio registre cada evento del catálogo: queda en rojo para `HealthChecksRun` hasta TASK-038, que lo registra.

**Type:** feature · **Effort:** XS · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php`
- `lang/en/admin/activity-log.php`
- `lang/es/admin/activity-log.php`

**Acceptance Criteria:**

- El caso nuevo usa el log `admin` y el nombre `admin.health_checks_run`.
- Borde: la prueba del catálogo falla si falta el texto en uno de los dos idiomas.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php tests/Feature/Translation`

### TASK-038: Servicio que ejecuta las comprobaciones y deja registro

Ampliación v4. Crear `Services/HealthChecksRunner`, como `ScheduledTaskRunner`: `run(User $user, ?string $checkName)` ejecuta `RunHealthChecksCommand` y registra `HealthChecksRun` con el usuario como causante y las propiedades `source` (`board` o `detail`) y `check` (el nombre de la comprobación desde la que se pidió, o null en el tablero). Comprueba el permiso `admin.monitoring.runChecks`: sin él no ejecuta ni registra. La acción «Ejecutar comprobaciones» del detalle (`ViewHealthCheck::runChecksAction()`) pasa a usarlo.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-037

**writeScope:**

- `app/Modules/Admin/Services/HealthChecksRunner.php`
- `app/Modules/Admin/Tests/Services/HealthChecksRunnerTest.php`
- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`

**Acceptance Criteria:**

- Ejecutar desde el detalle de Database guarda una ejecución nueva en el historial y una actividad `admin.health_checks_run` con el usuario, `source` `detail` y `check` `Database`.
- Borde: un usuario sin `admin.monitoring.runChecks` recibe 403 y no queda ni ejecución nueva ni actividad.
- Borde: si el comando lanza una excepción no se registra la actividad.
- `ActivityLogPrivacyTest` vuelve a pasar: `HealthChecksRunner` es quien registra `HealthChecksRun`.

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Security/ActivityLogPrivacyTest.php app/Modules/Admin/Tests/Services/HealthChecksRunnerTest.php app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-039: Página de Salud sin el plugin de Filament

Ampliación v4. `HealthCheckResults` deja de heredar de la página del plugin `shuvroroy/filament-spatie-laravel-health` y hereda de `Filament\Pages\Page`: define su vista, título, slug `health-check-results`, `canAccess()` con `admin.monitoring.view`, el grupo, el nombre y el ícono del menú, y lee el último resultado de `ResultStore`. «Ejecutar comprobaciones» es una acción gris propia que usa `HealthChecksRunner` con `source` `board` y los textos `admin/health.detail.actions.*`. Se quita el registro del plugin en `AdminPanelProvider`; Filament descubre la página por su carpeta. El modo oculto `?run=` desaparece.

**Type:** refactor · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-038

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Health/HealthCheckResults.php`
- `app/Modules/Admin/Providers/AdminPanelProvider.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/HealthPageAccessTest.php`

**Acceptance Criteria:**

- La página mantiene su URL `/admin/health-check-results`, su lugar en el menú (Administración › Salud, con su contador) y el mismo tablero.
- Ejecutar desde el tablero registra `admin.health_checks_run` con `source` `board` y `check` null.
- Borde: sin `admin.monitoring.view` responde 403, y sin `admin.monitoring.runChecks` el botón no aparece y llamarlo responde 403.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health`

### TASK-040: Quitar el paquete del plugin

Ampliación v4, aprobada por el usuario el 2026-12-21. `composer remove shuvroroy/filament-spatie-laravel-health` (actualiza `composer.json` y `composer.lock`) y quitarlo de la lista de paquetes de `CLAUDE.md`. `spatie/laravel-health` se queda: ejecuta las comprobaciones y guarda el historial. Antes de quitarlo, `grep` confirma que nada en `app/`, `config/`, `lang/`, `resources/` ni `tests/` lo nombra.

**Type:** chore · **Effort:** XS · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-039

**writeScope:**

- `composer.json`
- `composer.lock`
- `CLAUDE.md`

**Acceptance Criteria:**

- `composer show shuvroroy/filament-spatie-laravel-health` falla y la página de Salud sigue respondiendo.
- Borde: `grep -r "ShuvroRoy\|filament-spatie-health" app config lang resources tests` no encuentra nada.

**validateCommand:** `composer validate && php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/Health`

### TASK-041: Documentar la auditoría y la página sin plugin

Ampliación v4. En `admin.md`, Salud deja de describirse como la página del plugin: se describe la página propia, `HealthChecksRunner` y que ejecutar corre todas las comprobaciones. En `activity-log.md`, la auditoría administrativa suma `admin.health_checks_run` con `source` y `check`.

**Type:** docs · **Effort:** XS · **Agent:** laravel-senior-engineer · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-039, TASK-040

**writeScope:**

- `docs/architecture/modules/admin.md`
- `docs/architecture/modules/activity-log.md`

**Acceptance Criteria:**

- Ninguno de los dos documentos menciona el plugin como dependencia en uso.
- Borde: el evento nuevo aparece en `activity-log.md` con sus propiedades, sin datos personales.

**validateCommand:** `grep -c "health_checks_run" docs/architecture/modules/activity-log.md`

### TASK-042: Comprobación final de la ampliación v4

Última tarea del plan: reemplaza a TASK-036 como cierre. En orden y sin paralelo: Pint, Rector, PHPStan, comprobaciones del frontend, pruebas de navegador, `composer test` y al final `composer doctor`. No cambia archivos; si algo falla, se corrige en los archivos de la tarea que lo causó y se repite.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-041

**writeScope:**



**Acceptance Criteria:**

- La suite completa, las pruebas de navegador y `composer doctor` terminan con código 0.
- Borde: si algo falla, el plan no se da por terminado hasta repetir la suite y el doctor.

**validateCommand:** `composer test && composer test:browser && composer doctor`

## Failure Modes

- Un paquete cambia un mensaje y el patrón deja de reconocerlo: sale en inglés, sin error. TASK-002 fija los textos de la versión instalada.
- Un fallo queda escondido al agrupar por área: TASK-004 comprueba el orden y que no se pierda ninguna.
- La página se vuelve lenta por leer 7 días de ejecuciones por minuto: TASK-007 lee una sola vez el historial de proyección.
- La gráfica sin límite da una falsa sensación de urgencia: la unidad va en el eje y el límite, en la descripción y en el medidor.
- El diseño no convence al verlo: se corrige en la misma tarea; un cambio de estructura se agrega como tarea nueva a este plan.
- La consulta de las marcas por hora se vuelve lenta con 24 horas de ejecuciones por minuto de todas las comprobaciones: TASK-020 agrupa en la base de datos con un número fijo de consultas y lo prueba.
- La línea de tiempo crece sin límite con muchos cambios de estado: TASK-032 muestra 5 y suma de a 10, y TASK-030 resume el tiempo de cada estado sin el límite de entradas.

## Ship Cut

- Tras TASK-005: listado completo y textos en español.
- Tras TASK-008: cabecera nueva en el detalle. No cortar entre TASK-010 y TASK-011, porque el valor y la proyección ya no estarían en las tarjetas.
- Tras TASK-014: SOC-106 completo sin la ampliación. TASK-015 y TASK-016 se pueden quitar sin afectar lo demás.
- Tras TASK-023: resumen y «Últimas 24 horas» completos. TASK-024 se puede posponer sin romper la página.
- Tras TASK-032: descripción, Disponibilidad y Cambios de estado completos. TASK-033 y TASK-034 (tooltips) se pueden posponer.
- Tras TASK-038: la ejecución desde el detalle ya queda auditada. TASK-039 y TASK-040 (quitar el plugin) se pueden posponer juntos.

## Test Coverage Map

- Textos e idiomas: TASK-001, TASK-002 y TASK-017.
- Datos: TASK-003, TASK-004, TASK-007, TASK-009 y TASK-013.
- Listado, permisos y ejecución guardada: TASK-005.
- Detalle y widgets: TASK-008, TASK-010, TASK-011, TASK-012 y TASK-014.
- Componente compartido: TASK-006.
- Incidentes y PDF: TASK-015 y TASK-016.
- Diseño en navegador: TASK-018. Suite completa y doctor: TASK-019.
- Ampliación v2: datos en TASK-020 y TASK-021, textos en TASK-022 y TASK-025, página en TASK-023 y TASK-024, navegador en TASK-026, suite y doctor en TASK-027.
- Ampliación v3: textos en TASK-028, datos en TASK-030, detalle en TASK-029, TASK-031 y TASK-032, tooltips en TASK-033 y TASK-034, navegador y documentación en TASK-035, suite y doctor en TASK-036.
- Ampliación v4: evento y textos en TASK-037, servicio y detalle en TASK-038, página sin plugin en TASK-039, paquete en TASK-040, suite, navegador y doctor en TASK-042.

## Execution Summary

- Tareas: 42.
- Orden de ejecución: TASK-001 → TASK-002 → TASK-003 → TASK-004 → TASK-005 → TASK-006 → TASK-007 → TASK-008 → TASK-009 → TASK-010 → TASK-011 → TASK-012 → TASK-013 → TASK-014 → TASK-015 → TASK-016 → TASK-017 → TASK-018 → TASK-019 → TASK-020 → TASK-021 → TASK-022 → TASK-023 → TASK-024 → TASK-025 → TASK-026 → TASK-027 → TASK-028 → TASK-029 → TASK-030 → TASK-031 → TASK-032 → TASK-033 → TASK-034 → TASK-035 → TASK-036 → TASK-037 → TASK-038 → TASK-039 → TASK-040 → TASK-041 → TASK-042.
- Ruta crítica: TASK-001 → TASK-002 → TASK-004 → TASK-005 → TASK-017 → TASK-018 → TASK-019.
- Ruta crítica de la ampliación v2: TASK-020 → TASK-023 → TASK-024 → TASK-025 → TASK-026 → TASK-027.
- Ruta crítica de la ampliación v3: TASK-030 → TASK-031 → TASK-035 → TASK-036.
- Ruta crítica de la ampliación v4: TASK-037 → TASK-038 → TASK-039 → TASK-040 → TASK-041 → TASK-042.
- Capa 1: TASK-001, TASK-006, TASK-009, TASK-013, TASK-020, TASK-021, TASK-022, TASK-028, TASK-030, TASK-037.
- Capa 2: TASK-002, TASK-003, TASK-007, TASK-012, TASK-023, TASK-029, TASK-031, TASK-032, TASK-033, TASK-034, TASK-038.
- Capa 3: TASK-004, TASK-008, TASK-010, TASK-014, TASK-015, TASK-016, TASK-024, TASK-035, TASK-039.
- Capa 4: TASK-005, TASK-011, TASK-025, TASK-036, TASK-040.
- Capa 5: TASK-017, TASK-026, TASK-041.
- Capa 6: TASK-018, TASK-027, TASK-042.
- Capa 7: TASK-019.

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [
    "TASK-001"
  ],
  "TASK-003": [
    "TASK-001"
  ],
  "TASK-004": [
    "TASK-002",
    "TASK-003"
  ],
  "TASK-005": [
    "TASK-004"
  ],
  "TASK-006": [],
  "TASK-007": [
    "TASK-001"
  ],
  "TASK-008": [
    "TASK-002",
    "TASK-003"
  ],
  "TASK-009": [],
  "TASK-010": [
    "TASK-001",
    "TASK-003",
    "TASK-009"
  ],
  "TASK-011": [
    "TASK-006",
    "TASK-007",
    "TASK-008",
    "TASK-010"
  ],
  "TASK-012": [
    "TASK-001"
  ],
  "TASK-013": [],
  "TASK-014": [
    "TASK-002",
    "TASK-003",
    "TASK-013"
  ],
  "TASK-015": [
    "TASK-002"
  ],
  "TASK-016": [
    "TASK-002"
  ],
  "TASK-017": [
    "TASK-005",
    "TASK-011",
    "TASK-012",
    "TASK-014",
    "TASK-015",
    "TASK-016"
  ],
  "TASK-018": [
    "TASK-017"
  ],
  "TASK-019": [
    "TASK-018"
  ],
  "TASK-020": [],
  "TASK-021": [],
  "TASK-022": [],
  "TASK-023": [
    "TASK-020",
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
  "TASK-028": [],
  "TASK-029": [
    "TASK-028"
  ],
  "TASK-030": [],
  "TASK-031": [
    "TASK-028",
    "TASK-030"
  ],
  "TASK-032": [
    "TASK-028",
    "TASK-030"
  ],
  "TASK-033": [
    "TASK-028"
  ],
  "TASK-034": [
    "TASK-028"
  ],
  "TASK-035": [
    "TASK-029",
    "TASK-031",
    "TASK-032",
    "TASK-033",
    "TASK-034"
  ],
  "TASK-036": [
    "TASK-035"
  ],
  "TASK-037": [],
  "TASK-038": [
    "TASK-037"
  ],
  "TASK-039": [
    "TASK-038"
  ],
  "TASK-040": [
    "TASK-039"
  ],
  "TASK-041": [
    "TASK-039",
    "TASK-040"
  ],
  "TASK-042": [
    "TASK-041"
  ]
}
```
