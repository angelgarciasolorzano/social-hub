# Plan: SOC-105: Componentes de monitoreo y rediseño de Tareas programadas

Issue: [SOC-105](https://linear.app/social-hub-ang/issue/SOC-105/improvement-design-the-monitoring-mockups-build-the-shared-components) (subtarea de SOC-104) · Modo: **EXPANSION** · Revisión por defecto: **claude**

## Overview

Tareas programadas pasa a leerse como una agenda: un resumen por estado, una línea del día con lo que corrió, lo que faltó y lo que viene, y una tabla con los problemas primero. El detalle de una tarea gana una cabecera única con el problema y su acción, una tira de ejecuciones y un solo selector de período. Los siete componentes compartidos de SOC-104 quedan listos para SOC-106 y SOC-107.

Un solo PR. Una tarea a la vez; al terminar cada una se resumen los cambios y las validaciones, y se pausa para revisión (.ai/rules/linear.md). En las que cambian una página se incluyen capturas en claro, oscuro y móvil: ahí se aprueba el diseño o se piden cambios. Un ajuste de estilo se hace dentro de la misma tarea, antes de seguir. Gates por tarea PHP: Pint en los archivos propios, Rector (clear-cache, dry, apply), PHPStan en todo el proyecto con código de salida 0 y sin las variables de agente, y la prueba de la tarea.

## Scope Challenge

- Modo EXPANSION y revisión claude, elegidos por el usuario: se crean los siete componentes de SOC-104, también el medidor, que esta página no usa.
- Sin bocetos, decidido por el usuario el 2026-12-18: el diseño se aprueba sobre la página real, tarea por tarea. Esto reemplaza la sección 1 de SOC-105 y sus criterios sobre bocetos.
- «Comprobación» como término único en español, elegido por el usuario.
- Ya existe: el estado de cada tarea, las próximas ejecuciones, las estadísticas, las gráficas, las acciones y una línea de tiempo en el historial lateral. Es nuevo: saber qué ejecuciones no corrieron, la agenda y los componentes.
- Propuesto en el plan: la tarjeta de indicador se corrige en su archivo actual, sin crear otra, para que Escritorio, Salud y Cola reciban el arreglo.
- Propuesto en el plan: las tareas con más de 12 ejecuciones al día se agrupan por hora en la agenda.

## Prerequisites

- SOC-96 y sus subtareas (SOC-97 a SOC-101) están en `main`.
- Rama `soc-105-improvement-design-the-monitoring-mockups-build-the`, creada desde `main` con GitButler.
- Chromium de Playwright instalado para TASK-026.
- Tareas registradas con `schedule-monitor:sync` para revisar las páginas en local.

## Non-Goals

- Bocetos.
- El rediseño de Salud, Cola, Incidentes, Sistema, Reportes y los bloques del Escritorio (SOC-106 y SOC-107). Solo reciben el término nuevo, la tarjeta corregida y, en el detalle de una comprobación, los avisos compactos.
- Cambiar la página «Respaldos» o los PDF, salvo las ejecuciones que no ocurrieron en el de una tarea (TASK-036).
- Datos guardados, migraciones, permisos, avisos o dependencias nuevas.

## Contracts

- Componentes: Blade anónimos en `UI/Views/components/monitoring/`, usados como `<x-admin::monitoring.nombre>`. `AdminServiceProvider` ya registra el espacio de vistas `admin` y el tema ya compila esa carpeta, así que no hace falta registrar nada.
- Los componentes reciben datos listos y no consultan la base ni deciden permisos. Declaran sus propiedades con `@props` y las documentan en el comentario inicial.
- Estado: siempre texto e icono, además del color. Verde bien, rojo falló, ámbar atrasada o no corrió, azul en curso, gris sin datos u omitida.
- Solo `ScheduledTaskRunSlots` decide si una ejecución no corrió; la tira y la agenda lo leen de ahí. `ScheduledTaskMonitor::status()` sigue decidiendo el estado de la tarea.
- Historial: `schedule-monitor` guarda 30 días. Antes de eso no se afirma que una ejecución faltó.
- Período: `days` vive en la página y baja a los widgets con `getWidgetData()` y `#[Reactive]`. Solo se aceptan 7 y 30.
- Permisos y auditoría no cambian: `admin.monitoring.view` para ver y `admin.monitoring.runChecks` para actuar.
- Registro: Filament descubre la página; TASK-016 registra la agenda, que vive fuera de `Filament/Widgets/` para que el Escritorio no la descubra.

## Existing Code Leverage

- `ScheduledTaskMonitor`: `status()`, `isLate()`, `nextRunsAt()` y `summary()`.
- `ScheduledTaskStatistics`: cifras, ejecuciones por día y serie de duración.
- `ScheduledTasksTable`: nombre, descripción, icono, horario en palabras y duración de una tarea.
- `ManagesMonitoringTarget`: gravedad, silencio e incidentes activos.
- `scheduled-task-history.blade.php`: base de la línea de tiempo.
- `Tests/Support/MonitoringFactories` y las pruebas actuales de Tareas programadas.

## Tasks

### TASK-001: Usar «comprobación» en todos los textos del monitoreo en español

Cambiar «check» y «chequeo» por «comprobación» en los valores de los tres archivos de idioma, con su género («esta comprobación», «las comprobaciones»). No cambian las claves, los nombres guardados de las comprobaciones ni el inglés. Incluye los textos de Salud, Incidentes, Reportes y Escritorio, para no tener dos términos mientras se hacen SOC-106 y SOC-107. Excepción al límite de 3 archivos: se sumaron los permisos (`roles.php`) y cuatro pruebas que copian esos textos; cambiarlos por separado dejaría pruebas rotas.

**Type:** chore · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `lang/es/admin/monitoring.php`
- `lang/es/admin/dashboard.php`
- `lang/es/admin/roles.php`
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php`
- `app/Modules/Admin/Tests/Jobs/GenerateMonitoringReportTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php`

**Acceptance Criteria:**

- Ningún valor visible de los tres archivos dice «check» ni «chequeo».
- Borde: los plurales y los marcadores como `:check` y `:count` siguen funcionando, y pasan las pruebas de paridad.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations app/Modules/Admin/Tests/Filament/Widgets/SystemHealthWidgetTest.php app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php app/Modules/Admin/Tests/Jobs/GenerateMonitoringReportTest.php app/Modules/Admin/Tests/Filament/Pages/MonitoringNavigationBadgesTest.php`

### TASK-002: Textos nuevos de los componentes y de Tareas programadas

Claves para la cabecera de estado, los resultados de la tira (bien, falló, no corrió, omitida, en curso, sin datos), la agenda del día, la próxima ejecución, el resumen por estado, el medidor, la línea de tiempo, el bloque técnico y las columnas agrupadas. Si una tarea posterior necesita otra clave, la agrega a los dos idiomas y lo dice en su resumen.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-001

**writeScope:**

- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`

**Acceptance Criteria:**

- Cada clave nueva existe en los dos idiomas y los conteos usan plural.
- Borde: pasan las pruebas de paridad y de textos fijos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations`

### TASK-003: Formato único de números y tamaños

Trait `FormatsLocalizedNumbers` con métodos estáticos para número, porcentaje y tamaño de archivo en el idioma del panel. Hace falta porque `Number::fileSize()` no recibe idioma y escribe «71.8 MB» junto a «0,3 s». Aquí solo se crea; lo adoptan las tareas que tocan cada tabla o widget.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/FormatsLocalizedNumbers.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Concerns/FormatsLocalizedNumbersTest.php` (nuevo)

**Acceptance Criteria:**

- En español sale «71,8 MB» y en inglés «71.8 MB».
- Borde: cero, valores menores que 1 KB y mayores que 1 GB usan la unidad correcta.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Concerns/FormatsLocalizedNumbersTest.php`

### TASK-004: Tarjeta de indicador que nunca corta el valor

Cambiar el parcial que comparten Escritorio, Salud, Cola y Tareas programadas: título, descripción y pie pasan de línea en vez de cortarse, y un valor largo usa una letra más pequeña. Se conserva el archivo y la forma `Indicator`, así que sus cinco vistas no cambian.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Components/Monitoring/IndicatorCardTest.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/widgets/partials/indicator-card.blade.php`

**Acceptance Criteria:**

- El parcial no usa `truncate` y muestra completo «en 3 minutos» y «Tareas monitoreadas».
- Regresión: siguen el enlace, la línea de tendencia, los tonos del pie y las pruebas del Escritorio.
- Borde: un valor sin espacios más ancho que la tarjeta se parte en vez de salirse.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/IndicatorCardTest.php app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php`

### TASK-005: Componente: cabecera de estado

`<x-admin::monitoring.status-header>`: icono, estado con texto e icono, descripción, problema activo (título, desde cuándo, detalle y enlace) y un espacio para una acción. No repite el nombre, que ya es el título de la página.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/status-header.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/StatusHeaderTest.php` (nuevo)

**Acceptance Criteria:**

- Con problema, muestra el mensaje y su enlace; sin problema, no deja un hueco.
- El estado se entiende sin color: siempre lleva texto e icono.
- Seguridad: un mensaje de error con HTML sale escapado.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/StatusHeaderTest.php`

### TASK-006: Componente: tira de ejecuciones

`<x-admin::monitoring.run-strip>`: una marca por ejecución, de la más vieja a la más nueva, con una forma distinta por resultado y una leyenda. SOC-106 la usará para la disponibilidad por día.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/run-strip.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/RunStripTest.php` (nuevo)

**Acceptance Criteria:**

- Cada marca tiene un nombre accesible con su fecha y resultado, y se alcanza con el teclado si lleva enlace.
- Borde: sin ejecuciones muestra un estado vacío; con 30 marcas cabe en móvil sin desplazar la página.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/RunStripTest.php`

### TASK-007: Componente: línea de próximas ejecuciones

`<x-admin::monitoring.next-runs>`: las próximas ejecuciones en una línea, con la siguiente destacada. En móvil pasa a vertical.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/next-runs.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/NextRunsTest.php` (nuevo)

**Acceptance Criteria:**

- La primera se distingue con texto, no solo con color, y las demás muestran fecha y cuánto falta.
- Borde: una tarea sin próximas ejecuciones muestra el texto «sin programar».

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/NextRunsTest.php`

### TASK-008: Componente: línea de tiempo

`<x-admin::monitoring.timeline>`: entradas con icono, tono, título, fecha y detalle opcional. Reemplaza el marcado propio del panel lateral «Historial», que ya dibuja una línea de tiempo.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/timeline.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/TimelineTest.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-task-history.blade.php`

**Acceptance Criteria:**

- El historial muestra lo mismo que antes: resultado, hora, duración, memoria, código, error y la marca de manual.
- Borde: sin entradas muestra el estado vacío, y un error largo no ensancha el panel.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/TimelineTest.php app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskHistoryTest.php`

### TASK-009: Componente: resumen por estado

`<x-admin::monitoring.status-summary>`: una fila con cuántos elementos hay en cada estado. Los problemas van primero y con más peso; los estados en cero quedan discretos.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/status-summary.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/StatusSummaryTest.php` (nuevo)

**Acceptance Criteria:**

- Muestra el número, el nombre y el icono de cada estado, en el orden recibido.
- Borde: con todo en cero o sin elementos se ve un mensaje claro, no una fila de ceros.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/StatusSummaryTest.php`

### TASK-010: Componente: medidor

`<x-admin::monitoring.gauge>`: valor actual, límite y proyección en una barra SVG o CSS, sin dependencias. Tareas programadas no lo usa; se adelanta por el modo EXPANSION y lo estrena SOC-106.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/components/monitoring/gauge.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php` (nuevo)

**Acceptance Criteria:**

- Expone `role="meter"` con su valor, mínimo y máximo, y muestra los tres datos como texto.
- Borde: un valor por encima del límite llena la barra y lo dice; sin límite o sin proyección, esa parte no aparece.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Components/Monitoring/GaugeTest.php`

### TASK-011: Servicio: qué ejecuciones tocaban y cuáles faltaron

`ScheduledTaskRunSlots` compara los horarios del cron con el historial y devuelve las últimas ejecuciones previstas (`ScheduledTaskRunSlotData`) con su resultado: bien, falló, omitida, en curso, pendiente, no corrió o sin datos. Usa la regla de `ScheduledTaskMonitor::isLate()`: no corrió si venció la tolerancia sin un inicio ni una omisión antes del siguiente horario. Lee el historial con una consulta por tarea.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskRunSlots.php` (nuevo)
- `app/Modules/Admin/Data/ScheduledTaskRunSlotData.php` (nuevo)
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php` (nuevo)

**Acceptance Criteria:**

- Distingue una ejecución que falló de una que no corrió.
- Borde: lo anterior al registro de la tarea o a los 30 días que dura el historial sale como «sin datos», nunca como «no corrió».
- Borde: dentro de la tolerancia sale «pendiente»; un cron inválido devuelve una lista vacía; se respeta la zona horaria de la tarea.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php`

### TASK-012: Servicio: agenda del día

`ScheduledTaskDayPlan` arma el día de hoy, de 00:00 a 24:00 en la hora de la aplicación, para todas las tareas: lo que corrió, lo que faltó y lo que viene. Las tareas con más de 12 ejecuciones al día (hoy seis: cuatro de cada minuto, una de cada 5 minutos y una por hora) se agrupan por hora en vez de dibujar hasta 1440 marcas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-011

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskDayPlan.php` (nuevo)
- `app/Modules/Admin/Data/ScheduledTaskDayPlanData.php` (nuevo)
- `app/Modules/Admin/Tests/Services/ScheduledTaskDayPlanTest.php` (nuevo)

**Acceptance Criteria:**

- Una tarea diaria da una marca; una de cada minuto da como máximo 24 tramos.
- El número de consultas no crece con el número de tareas.
- Borde: la tarea semanal no aparece en un día que no le toca, y una hora sin actividad de una tarea frecuente sale como «no corrió».

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskDayPlanTest.php`

### TASK-013: Conteo de tareas por estado en el resumen

Agregar a `ScheduledTasksSummaryData` cuántas tareas hay en cada estado de `ScheduledTaskMonitor::STATUSES`, sin consultas nuevas.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** —

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskMonitor.php`
- `app/Modules/Admin/Data/ScheduledTasksSummaryData.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`

**Acceptance Criteria:**

- La suma de los estados es igual al total de tareas.
- Borde: sin tareas, todos los estados dan cero y el número de consultas no cambia.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`

### TASK-014: Listado: cambiar las cinco tarjetas por el resumen

`ScheduledTasksOverview` muestra el resumen por estado y una línea corta con la próxima tarea, las ejecuciones de 24 horas y los fallos de 7 días.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-009, TASK-013

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks-overview.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksOverviewTest.php`

**Acceptance Criteria:**

- Se conservan los datos de las tarjetas anteriores y ninguno se corta.
- Borde: sin tareas no aparece una próxima ejecución.
- Sin `admin.monitoring.view` sigue oculto.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksOverviewTest.php`

### TASK-015: Listado: widget de la agenda del día

Pieza principal de la página, propia de ella: una fila por tarea sobre las 24 horas, con la línea de «ahora», y las tareas frecuentes en un grupo aparte. Cada fila enlaza al detalle. En móvil se convierte en una lista por hora. Se actualiza cada minuto.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-012

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksAgenda.php` (nuevo)
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks-agenda.blade.php` (nuevo)
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksAgendaTest.php` (nuevo)

**Acceptance Criteria:**

- Se distingue lo que corrió, lo que faltó y lo que viene sin depender del color.
- Cada marca tiene un nombre accesible y la misma información existe como texto.
- Borde: sin tareas muestra un estado vacío; sin `admin.monitoring.view` no se muestra.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksAgendaTest.php`

### TASK-016: Listado: poner la agenda en la página

Registrar `ScheduledTasksAgenda` en `getHeaderWidgets()`, debajo del resumen y sobre la tabla.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-014, TASK-015

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

**Acceptance Criteria:**

- La página muestra resumen, agenda y tabla, en ese orden.
- Borde: sigue prohibida sin `admin.monitoring.view`, y la agenda no aparece en el Escritorio.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

### TASK-017: Listado: tabla sin desplazamiento y con los problemas primero

Agrupar la última ejecución con su duración y la próxima con su horario; ocultar «Tipo» por defecto; quitar el tooltip del cron; ordenar por defecto fallidas, atrasadas y luego el resto por nombre.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-003, TASK-016

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`

**Acceptance Criteria:**

- Las fallidas y atrasadas salen primero, y se puede seguir ordenando por nombre.
- Ningún tooltip contiene la expresión cron.
- Regresión: filtro por estado, búsqueda, «Historial» y «Ejecutar ahora» funcionan igual.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTaskHistoryTest.php`

### TASK-018: Avisos: destacar solo lo que importa

El parcial compartido deja de ser una sección: una línea con la gravedad, y un aviso destacado solo si está silenciado o tiene un incidente activo. También lo usa el detalle de una comprobación, que recibe el cambio desde ahora.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028

**writeScope:**

- `app/Modules/Admin/UI/Views/filament/monitoring/target-settings.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

**Acceptance Criteria:**

- Sin silencio ni incidentes solo se ve la línea de gravedad.
- Borde: silenciado y con incidente a la vez, se ven el motivo, hasta cuándo, quién lo silenció y el enlace al incidente.
- El menú «Avisos» funciona igual en las dos páginas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php app/Modules/Admin/Tests/Filament/Pages/Health/Pages/ViewHealthCheckTest.php`

### TASK-019: Detalle: cabecera única con el problema y su acción

Usar `status-header` en lugar de la sección actual. La página prepara el problema activo (falló o está atrasada, desde cuándo y el mensaje) y absorbe «Relacionado»: el enlace a la comprobación va con el problema y el de respaldos, como dato aparte.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-005, TASK-018

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

**Acceptance Criteria:**

- El nombre sale una sola vez y el problema no se repite en dos secciones.
- Regresión: el enlace a Respaldos respeta su permiso y dice «no disponible» si el almacenamiento falla.
- Borde: una tarea que nunca corrió y una sana no muestran problema.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

### TASK-020: Detalle: tira, próximas ejecuciones y bloque técnico

Debajo de la cabecera, la tira con las últimas 30 ejecuciones previstas y la línea de próximas. Comando, cron, zona horaria, tolerancia y el aviso de que un trabajo no guarda salida pasan a un bloque técnico plegado.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-006, TASK-007, TASK-011, TASK-019

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

**Acceptance Criteria:**

- La tira marca las que fallaron y las que no corrieron.
- El bloque técnico empieza plegado y se abre con el teclado.
- Borde: una tarea que nunca corrió, una frecuente y una con cron inválido se ven bien.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

### TASK-021: Detalle: indicadores con el período de la página

`ScheduledTaskStatisticsOverview` recibe `days` como propiedad `#[Reactive]`, con 7 por defecto, y pierde su selector. Usa el formato único de números.

**Type:** refactor · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-003, TASK-004

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-task-statistics.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverviewTest.php`

**Acceptance Criteria:**

- Muestra las cifras de 7 o 30 días según el valor recibido.
- Borde: otro valor usa 7 días, y un período sin ejecuciones muestra «—».

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverviewTest.php`

### TASK-022: Detalle: gráfica de duración

El trait de las gráficas recibe `days` como propiedad `#[Reactive]` y quita el filtro de las dos. En la de duración: fechas cortas, unidad en el eje y un hueco cuando pasa un día completo sin ejecuciones terminadas.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-028, TASK-021

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Concerns/DrawsScheduledTaskCharts.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRuntimeChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskChartsTest.php`

**Acceptance Criteria:**

- Las etiquetas son cortas y el eje dice la unidad en el idioma del panel.
- Borde: un hueco no se une con una línea, y una tarea semanal muestra puntos sueltos visibles.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskChartsTest.php`

### TASK-023: Detalle: gráfica de ejecuciones por día

Fechas cortas, título del eje y días sin ejecuciones visibles como vacíos. Quitar la propiedad `$filter`, que ya no se usa.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-022

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsChart.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskChartsTest.php`

**Acceptance Criteria:**

- Los días sin ejecuciones conservan su lugar en el eje.
- Borde: sin ejecuciones en el período muestra el estado vacío.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskChartsTest.php`

### TASK-024: Detalle: un solo selector de período

La página guarda `days`, dibuja el selector de 7 y 30 días sobre los indicadores y lo pasa a los widgets con `getWidgetData()`. Entre TASK-021 y esta tarea no hay selector: los widgets usan 7 días.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-020, TASK-021, TASK-022, TASK-023

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`

**Acceptance Criteria:**

- Cambiar el período actualiza a la vez los indicadores y las dos gráficas.
- Borde: un valor que no sea 7 ni 30 usa 7.
- Queda un solo selector en la página.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets`

### TASK-025: Detalle: historial más compacto

El error deja de ser una columna y sale bajo el resultado solo cuando existe. La memoria usa el formato único y el origen queda más discreto.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-003

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTableTest.php`

**Acceptance Criteria:**

- Una ejecución correcta no muestra un espacio de error.
- Regresión: filtros, paginación, quién la ejecutó y «Salida» funcionan igual.
- Seguridad: el error y la salida siguen escapados.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTableTest.php`

### TASK-026: Prueba en navegador del diseño

Prueba Pest Browser de listado y detalle, en español e inglés, modo claro y oscuro, a 1400 px y en móvil.

**Type:** test · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P2 · **Review:** claude

**Depends on:** TASK-017, TASK-024, TASK-025

**writeScope:**

- `app/Modules/Admin/Tests/Browser/ScheduledTasksLayoutTest.php` (nuevo)

**Acceptance Criteria:**

- A 1400 px la tabla no tiene desplazamiento horizontal.
- En una tarea fallida, el estado, el problema y su acción se ven sin desplazarse.
- Borde: en móvil la página no se desborda y no hay errores de JavaScript.

**validateCommand:** `npm run build && php artisan test --compact app/Modules/Admin/Tests/Browser/ScheduledTasksLayoutTest.php`

### TASK-027: Documentación y cierre

Actualizar en `admin.md` los componentes (nombre, propiedades y cuándo usarlos), los dos servicios nuevos, la agenda y el detalle. Describir también las reglas comunes que seguirán SOC-106 y SOC-107. Al final, ejecutar los gates completos y `composer doctor`.

**Type:** docs · **Effort:** S · **Agent:** general-purpose · **Priority:** P3 · **Review:** claude

**Depends on:** TASK-008, TASK-010, TASK-024, TASK-026

**writeScope:**

- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Cada componente nuevo está descrito y no quedan menciones de las cinco tarjetas ni de los tres selectores.
- Borde: se indica que el medidor aún no tiene página que lo use.

**validateCommand:** `composer doctor`

### TASK-028: Un archivo de textos por sección de monitoreo

Pedido por el usuario el 2026-12-18 y hecho antes de TASK-003. `monitoring.php` tenía 1058 líneas con seis páginas: cada una pasa a su archivo (`health`, `scheduled-tasks`, `queue`, `incidents`, `reports`, `system-info`) y `monitoring.php` conserva lo común. Las claves se acortan (`admin/monitoring.scheduled_tasks.title` es `admin/scheduled-tasks.title`) y se actualizan unas 495 referencias en 92 archivos, documentación incluida. Excepción al límite de 3 archivos: es un reemplazo mecánico que no se puede dejar a medias.

**Type:** refactor · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P0 · **Review:** claude

**Depends on:** TASK-002

**writeScope:**

- `lang/en/admin/health.php` (nuevo)
- `lang/en/admin/scheduled-tasks.php` (nuevo)
- `lang/en/admin/queue.php` (nuevo)
- `lang/en/admin/incidents.php` (nuevo)
- `lang/en/admin/reports.php` (nuevo)
- `lang/en/admin/system-info.php` (nuevo)
- `lang/es/admin/health.php` (nuevo)
- `lang/es/admin/scheduled-tasks.php` (nuevo)
- `lang/es/admin/queue.php` (nuevo)
- `lang/es/admin/incidents.php` (nuevo)
- `lang/es/admin/reports.php` (nuevo)
- `lang/es/admin/system-info.php` (nuevo)
- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`

**Acceptance Criteria:**

- Los 757 textos de cada idioma son idénticos a los anteriores.
- Borde: no queda ninguna referencia a las claves viejas y toda clave escrita en el código existe en los dos idiomas.

**validateCommand:** `composer test`

### TASK-029: Listado: resumen con aviso, barra de estados y tres bloques

Pedido por el usuario el 2026-12-18 al ver la página. El resumen empieza con un aviso por cada problema (fallidas y atrasadas), con la tarea que lleva más tiempo así y un enlace que filtra la tabla; sin problemas lo dice en una línea. Una barra con la proporción de cada estado reemplaza las seis tarjetas, y tres bloques iguales muestran la próxima ejecución, las ejecuciones con su porcentaje de éxito y los fallos con el último. Excepción al límite de 3 archivos: los datos, el componente y la tarjeta cambian juntos.

**Type:** feature · **Effort:** L · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-014, TASK-017

**writeScope:**

- `app/Modules/Admin/Data/ScheduledTasksSummaryData.php`
- `app/Modules/Admin/Services/ScheduledTaskMonitor.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php`
- `app/Modules/Admin/UI/Views/components/monitoring/status-summary.blade.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks-overview.blade.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks.blade.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/StatusSummaryTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`
- `lang/en/admin/scheduled-tasks.php`
- `lang/es/admin/scheduled-tasks.php`
- `lang/en/admin/monitoring.php`
- `lang/es/admin/monitoring.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Con tareas atrasadas o fallidas, un aviso dice cuántas, cuál lleva más tiempo así y enlaza a la tabla ya filtrada.
- La barra y su leyenda muestran los estados con tareas, y los que están en cero quedan juntos.
- Borde: sin ejecuciones no se muestra un porcentaje de éxito, y un solo fallo nunca se redondea a 100 %.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php app/Modules/Admin/Tests/Filament`

### TASK-030: Listado: tabla sin iconos y con el motivo del estado

Pedido por el usuario el 2026-12-18. La columna de la tarea queda sin icono y sin el nombre interno, que sigue en la ayuda al pasar el cursor, en la búsqueda y en el detalle. El estado lleva su icono y, debajo, el motivo: a qué hora debía ejecutarse o el inicio del error.

**Type:** feature · **Effort:** M · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-029

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Tables/ScheduledTasksTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/ScheduledTasksPageTest.php`
- `lang/en/admin/scheduled-tasks.php`
- `lang/es/admin/scheduled-tasks.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Una tarea atrasada muestra la hora en que debía ejecutarse y una fallida el inicio de su error.
- Borde: buscar por el nombre interno sigue encontrando la tarea, y una tarea sin problemas no muestra ningún motivo.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks`

### TASK-031: Listado: agenda sin iconos de tarea ni textos repetidos

Pedido por el usuario el 2026-12-18. La agenda «Hoy» quita el icono de cada tarea y deja junto a cada marca solo la hora; el resultado está en la leyenda y en el texto para lectores de pantalla.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-015

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksAgenda.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/scheduled-tasks-agenda.blade.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/partials/agenda-mark.blade.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/partials/agenda-task.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksAgendaTest.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Cada marca muestra su icono y su hora, sin repetir el resultado a la vista.
- Borde: un lector de pantalla sigue oyendo la hora y el resultado de cada marca.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks`

### TASK-032: Detalle: descripción de la página y «Últimas ejecuciones» con resumen

Pedido por el usuario el 2026-12-18. Lo que hace la tarea pasa bajo el título y la tarjeta del estado dice cuándo fue la última ejecución. «Últimas ejecuciones» quita los «Sin datos» del principio y gana un resumen, marcas más grandes, sus fechas y la cantidad de cada resultado.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-019

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php`
- `app/Modules/Admin/Filament/Concerns/HasPageDescription.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/UI/Views/components/monitoring/run-strip.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/RunStripTest.php`
- `lang/es/admin/scheduled-tasks.php`
- `lang/en/admin/scheduled-tasks.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- El resumen cuenta las ejecuciones terminadas sobre las que ya tienen resultado y avisa cuando las últimas fallaron o no se ejecutaron.
- Borde: los «Sin datos» del principio no se muestran, pero uno en medio sí; sin ningún dato se dice que aún no hay ejecuciones.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages app/Modules/Admin/Tests/Filament/Components/Monitoring`

### TASK-033: Detalle: «Próximas ejecuciones» y «Detalles técnicos» lado a lado

Pedido por el usuario el 2026-12-18. La siguiente ejecución se destaca con el tiempo que falta y las demás van en una lista. Los detalles técnicos quedan siempre visibles a su lado, con el tipo, la tolerancia explicada y un botón para copiar el nombre y la expresión cron.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-032

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`
- `app/Modules/Admin/UI/Views/components/monitoring/next-runs.blade.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/NextRunsTest.php`
- `lang/es/admin/scheduled-tasks.php`
- `lang/en/admin/scheduled-tasks.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Las dos tarjetas van lado a lado en escritorio y una debajo de la otra en el teléfono, sin desplazamiento horizontal.
- Borde: una tarea con un horario que no es válido lo dice y sigue mostrando sus detalles técnicos.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages app/Modules/Admin/Tests/Filament/Components/Monitoring`

### TASK-034: Detalle: más filtros en el historial e información al pasar el cursor por una ejecución

Pedido por el usuario el 2026-12-18. El historial se filtra también por duración, salida y fecha. Cada marca de «Últimas ejecuciones» muestra al pasar el cursor cuándo empezó, cuánto tardó y su error, o por qué no hubo ejecución.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-033

**writeScope:**

- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTableTest.php`
- `app/Modules/Admin/Data/ScheduledTaskRunSlotData.php`
- `app/Modules/Admin/Services/ScheduledTaskRunSlots.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php`
- `app/Modules/Admin/UI/Views/components/monitoring/run-strip.blade.php`
- `app/Modules/Admin/Tests/Filament/Components/Monitoring/RunStripTest.php`
- `lang/es/admin/scheduled-tasks.php`
- `lang/en/admin/scheduled-tasks.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- Cada duración cae en un solo rango del filtro, y las dos fechas del filtro se incluyen.
- Borde: con filtros sin resultados se dice que ninguna ejecución coincide, no que la tarea no se ha ejecutado.
- Borde: el mensaje de error se muestra como texto, sin ejecutar su HTML.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks app/Modules/Admin/Tests/Filament/Components/Monitoring app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php`

### TASK-035: Detalle: las ejecuciones que no ocurrieron en la gráfica por día y en los indicadores

Pedido por el usuario el 2026-12-18. «Ejecuciones por día» dibuja en ámbar las veces que la tarea debía ejecutarse y no lo hizo, y las tarjetas «Ejecuciones» y «Tasa de éxito» avisan de cuántas fueron. La tasa sigue midiendo solo las ejecuciones que ocurrieron.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-034

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskMonitor.php`
- `app/Modules/Admin/Services/ScheduledTaskRunSlots.php`
- `app/Modules/Admin/Services/ScheduledTaskStatistics.php`
- `app/Modules/Admin/Data/ScheduledTaskPeriodStatisticsData.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsChart.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php`
- `app/Modules/Admin/Tests/Services/ScheduledTaskStatisticsTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskChartsTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverviewTest.php`
- `lang/es/admin/scheduled-tasks.php`
- `lang/en/admin/scheduled-tasks.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- La gráfica y los indicadores cuentan las mismas ejecuciones perdidas que las marcas de «Últimas ejecuciones».
- Borde: una omitida, una que aún está en su tolerancia o una anterior al registro de la tarea no cuentan como perdidas.

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Widgets app/Modules/Admin/Tests/Services`

### TASK-036: PDF de una tarea: las ejecuciones que no ocurrieron

Pedido por el usuario el 2026-12-18. El PDF de una tarea programada cuenta en sus cifras las veces que debía ejecutarse y no lo hizo, y las dibuja en gris en «Ejecuciones por día», con los mismos números que la página.

**Type:** feature · **Effort:** S · **Agent:** laravel-senior-engineer · **Priority:** P1 · **Review:** claude

**Depends on:** TASK-035

**writeScope:**

- `app/Modules/Admin/Services/ScheduledTaskReportBuilder.php`
- `app/Modules/Admin/Data/ReportChartData.php`
- `resources/js/reports/charts.ts`
- `app/Modules/Admin/Tests/Services/ScheduledTaskReportBuilderTest.php`
- `lang/es/admin/reports.php`
- `lang/en/admin/reports.php`
- `docs/architecture/modules/admin.md`

**Acceptance Criteria:**

- El PDF muestra cuántas ejecuciones no ocurrieron y las dibuja por día, con su nombre en la leyenda.
- Borde: una tarea que nunca ha corrido, pero debía hacerlo, tiene gráfica en lugar de «sin datos».

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/ScheduledTaskReportBuilderTest.php`

## Failure Modes

- Una ejecución sana aparece como «no corrió»: la tolerancia, la fecha de registro y los 30 días de historial se prueban en TASK-011.
- La agenda es lenta por las tareas de cada minuto: se agrupan por hora y TASK-012 fija el número de consultas.
- Un cambio de la tarjeta o de los avisos daña otra página: TASK-004 y TASK-018 ejecutan las pruebas del Escritorio y de Salud.
- El período no llega a un widget: TASK-024 comprueba los indicadores y las dos gráficas a la vez.
- El diseño no gusta al verlo: se corrige en la misma tarea. Un cambio de estructura se agrega como tarea nueva a este plan.
- El medidor no encaja cuando SOC-106 lo use: queda como pieza aislada y se puede cambiar sin tocar otra página.

## Ship Cut

- Tras TASK-004: textos con un solo término y tarjetas que no se cortan.
- Tras TASK-017: el listado completo.
- Tras TASK-020: la cabecera, la tira y las próximas ejecuciones del detalle. No cortar entre TASK-021 y TASK-024, porque falta el selector de período.
- Tras TASK-025: el detalle completo. TASK-026 y TASK-027 cierran pruebas y documentación.

## Test Coverage Map

- Textos e idiomas: TASK-001 y TASK-002.
- Formatos: TASK-003.
- Componentes: TASK-004 a TASK-010.
- Ejecuciones que faltaron y agenda: TASK-011, TASK-012 y TASK-015.
- Listado: TASK-013 a TASK-017.
- Detalle: TASK-018 a TASK-025.
- Diseño en navegador: TASK-026.
- Cambios pedidos al revisar el listado: TASK-029 a TASK-031.
- Cambios pedidos al revisar el detalle: TASK-032 a TASK-036.

## Execution Summary

- Tareas: 36
- Ruta crítica: TASK-001 → TASK-002 → TASK-028 → TASK-009 → TASK-014 → TASK-016 → TASK-017 → TASK-026 → TASK-027
- Orden sugerido: TASK-001, TASK-002, TASK-028, TASK-003, TASK-004, TASK-009, TASK-013, TASK-014, TASK-011, TASK-012, TASK-015, TASK-016, TASK-017, TASK-005, TASK-018, TASK-019, TASK-006, TASK-007, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-025, TASK-008, TASK-010, TASK-026, TASK-027, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035, TASK-036
- Capa 1: TASK-001, TASK-003, TASK-004, TASK-011, TASK-013
- Capa 2: TASK-002, TASK-012, TASK-021, TASK-025
- Capa 3: TASK-028
- Capa 4: TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-015, TASK-018, TASK-022
- Capa 5: TASK-014, TASK-019, TASK-023, TASK-031
- Capa 6: TASK-016, TASK-020, TASK-032
- Capa 7: TASK-017, TASK-024, TASK-033
- Capa 8: TASK-026, TASK-029, TASK-034
- Capa 9: TASK-027, TASK-030, TASK-035, TASK-036

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [
    "TASK-001"
  ],
  "TASK-003": [],
  "TASK-004": [],
  "TASK-005": [
    "TASK-028"
  ],
  "TASK-006": [
    "TASK-028"
  ],
  "TASK-007": [
    "TASK-028"
  ],
  "TASK-008": [
    "TASK-028"
  ],
  "TASK-009": [
    "TASK-028"
  ],
  "TASK-010": [
    "TASK-028"
  ],
  "TASK-011": [],
  "TASK-012": [
    "TASK-011"
  ],
  "TASK-013": [],
  "TASK-014": [
    "TASK-028",
    "TASK-009",
    "TASK-013"
  ],
  "TASK-015": [
    "TASK-028",
    "TASK-012"
  ],
  "TASK-016": [
    "TASK-014",
    "TASK-015"
  ],
  "TASK-017": [
    "TASK-028",
    "TASK-003",
    "TASK-016"
  ],
  "TASK-018": [
    "TASK-028"
  ],
  "TASK-019": [
    "TASK-005",
    "TASK-018"
  ],
  "TASK-020": [
    "TASK-006",
    "TASK-007",
    "TASK-011",
    "TASK-019"
  ],
  "TASK-021": [
    "TASK-003",
    "TASK-004"
  ],
  "TASK-022": [
    "TASK-028",
    "TASK-021"
  ],
  "TASK-023": [
    "TASK-022"
  ],
  "TASK-024": [
    "TASK-020",
    "TASK-021",
    "TASK-022",
    "TASK-023"
  ],
  "TASK-025": [
    "TASK-003"
  ],
  "TASK-026": [
    "TASK-017",
    "TASK-024",
    "TASK-025"
  ],
  "TASK-027": [
    "TASK-008",
    "TASK-010",
    "TASK-024",
    "TASK-026"
  ],
  "TASK-028": [
    "TASK-002"
  ],
  "TASK-029": [
    "TASK-014",
    "TASK-017"
  ],
  "TASK-030": [
    "TASK-029"
  ],
  "TASK-031": [
    "TASK-015"
  ],
  "TASK-032": [
    "TASK-019"
  ],
  "TASK-033": [
    "TASK-032"
  ],
  "TASK-034": [
    "TASK-033"
  ],
  "TASK-035": [
    "TASK-034"
  ],
  "TASK-036": [
    "TASK-035"
  ]
}
```
