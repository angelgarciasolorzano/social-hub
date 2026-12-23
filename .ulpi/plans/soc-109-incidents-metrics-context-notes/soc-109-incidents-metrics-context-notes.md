# Plan: SOC-109: Cifras, repeticiones, contexto del objetivo, avisos y notas en Incidentes

Issue: [SOC-109](https://linear.app/social-hub-ang/issue/SOC-109/improvement-make-the-incidents-inbox-and-detail-more-useful-with) (subtarea de SOC-104) · Modo: **EXPANSION** · Revisión por defecto: **none** · Revisión del plan: v1

## Overview

La bandeja de Incidentes gana un resumen (abiertos, críticos y los tiempos medios hasta tomar y resolver), marca los objetivos que se repiten y permite resolver varios a la vez. El detalle muestra el contexto del objetivo (sus ejecuciones alrededor del incidente, sus incidentes anteriores y su silencio) y la línea de tiempo suma los avisos enviados y las notas del revisor.

**Forma de trabajo:** Un solo PR en la rama soc-109-improvement-make-the-incidents-inbox-and-detail-more, dentro de gitbutler/workspace (sin cambiar de rama; el usuario hace los commits). Primero los dos mockups, que el usuario aprueba en el chat. Una tarea a la vez; al terminar se resume y se pausa. Cada tarea PHP pasa Pint, Rector (clear-cache, dry, apply), PHPStan y solo sus propias pruebas, en secuencia. La suite completa y `composer doctor` corren únicamente en la última tarea.

## Scope Challenge

- Modo EXPANSION, sin revisión automática, fases 1 y 2, elegidos por el usuario el 2026-12-23.
- Avisos: solo se guardaba la hora del aviso de resolución. Se agrega un evento `notified` por aviso enviado (elegido por el usuario); los incidentes anteriores muestran solo el de resolución que ya tiene hora.
- Notas: la issue pedía una tabla nueva; se guardan como eventos `note_added` de la línea de tiempo, que ya tienen autor y mensaje, sin migración (elegido por el usuario). No se editan ni se borran.
- Ya existe y se reutiliza: `run-strip`, `timeline`, `MonitoringIncidentManager`, `MonitoringIncidentTimeline`, `MonitoringTargetSettings`, `HealthCheckHistory`, `ScheduledTaskRunSlots` y el silencio que ya se ve en la fila.
- Propuesto en EXPANSION: el filtro «Solo los que se repiten» (TASK-010) y el aviso de cuántos se saltaron al resolver en grupo (TASK-018).
- Propuesto en el plan: se repite con 3 incidentes en 7 días; contexto de 6 horas antes del inicio y hasta 24 marcas; 5 incidentes anteriores; notas de hasta 1000 caracteres.

## Prerequisites

- SOC-107 fusionado en `main` (bandeja con pestañas, cabecera y línea de tiempo del detalle).
- La rama `soc-109-improvement-make-the-incidents-inbox-and-detail-more` aplicada en `gitbutler/workspace` al hacer el primer commit.
- Chromium de Playwright instalado para `composer test:browser`.

## Non-Goals

- Migraciones y tablas nuevas: ninguna.
- Editar o borrar notas.
- Correos y Slack de incidentes: mismos textos y reglas; solo se anota cuándo se enviaron.
- Tomar varios a la vez: solo «Resolver» en grupo, como pide la issue.
- Reportes PDF de incidentes: no muestran notas ni avisos.
- Dependencias nuevas: ninguna.

## Contracts

- Toda escritura de un incidente pasa por `MonitoringIncidentManager` (tomar, resolver, resolver varios y notas) o por el tracker y el notificador (abrir, escalar, recuperar, avisar).
- Tomar, resolver, resolver varios y agregar notas exigen `admin.monitoring.runChecks` en la política y en el gestor; cada cambio se audita dentro de su transacción.
- La auditoría de una nota nunca guarda su texto (`activity-log.md`, Privacidad).
- Los servicios nuevos (`MonitoringIncidentStats`, `MonitoringIncidentTargetContext`) los resuelve el contenedor sin registrarlos; leer una página nunca escribe.
- Las vistas reciben datos listos y no consultan la base; la lista no hace una consulta por fila.
- Todo texto nuevo está en `lang/es` y `lang/en` a la vez y pasa por `TranslatedText::of()` o `__()`; el texto de una nota se escapa al mostrarse.

## Existing Code Leverage

- `app/Modules/Admin/Services/MonitoringIncidentManager.php`: transacción con bloqueo, evento y auditoría por cambio.
- `app/Modules/Admin/Services/MonitoringIncidentTimeline.php` y `app/Modules/Admin/UI/Views/components/monitoring/timeline.blade.php`: entradas con icono, tono y detalle.
- `app/Modules/Admin/Services/MonitoringIncidentNotifier.php`: el único lugar que sabe si un aviso se envió.
- `app/Modules/Admin/UI/Views/components/monitoring/run-strip.blade.php`, `app/Modules/Admin/Services/HealthCheckHistory.php` y `app/Modules/Admin/Services/ScheduledTaskRunSlots.php`: ejecuciones de checks y tareas.
- `app/Modules/Admin/Models/MonitoringTarget.php` y `app/Modules/Admin/Services/MonitoringTargetSettings.php`: silencio y gravedad del objetivo.
- `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidents.php`: conteos por estado leídos una vez por petición.

## Tasks

<!-- 1. Diseño -->

### TASK-001: Mockup de la bandeja de Incidentes

Preparar un mockup HTML de la bandeja de Incidentes y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: resumen con datos y sin datos en 30 días, filas con y sin «se repite N veces», el filtro de repetidos y la selección de varios incidentes con «Resolver» en la barra. Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (resumen con datos y sin datos en 30 días, filas con y sin «se repite N veces», el filtro de repetidos y la selección de varios incidentes con «Resolver» en la barra) en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

### TASK-002: Mockup de el detalle de un incidente

Preparar un mockup HTML de el detalle de un incidente y mostrarlo en el chat (widget o artifact privado), en claro y oscuro, escritorio y móvil, con los estados: contexto del objetivo de un check y de una tarea (ejecuciones alrededor del incidente, incidentes anteriores, silencio activo o no), objetivo que ya no existe, avisos en la línea de tiempo (enviado, con los avisos apagados o el objetivo silenciado), notas del revisor y el formulario «Agregar nota». Se itera hasta que el usuario lo apruebe; la aprobación fija lo que construyen las tareas siguientes. No se crea ningún archivo en el repositorio.

**Type:** design · **Priority:** P0 · **Effort:** M · **Agent:** general-purpose · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El usuario aprueba el mockup en el chat; los cambios que pida se aplican antes de seguir.
- [ ] Cubre cada estado listado (contexto del objetivo de un check y de una tarea (ejecuciones alrededor del incidente, incidentes anteriores, silencio activo o no), objetivo que ya no existe, avisos en la línea de tiempo (enviado, con los avisos apagados o el objetivo silenciado), notas del revisor y el formulario «Agregar nota») en claro y oscuro, escritorio y móvil.
- [ ] Borde: el mockup queda en el scratchpad o en un artifact privado, nunca como archivo del repositorio.

**writeScope:** ninguno (sin archivos del repositorio)

**validateCommand:** `test -z "$(git ls-files --others --exclude-standard | grep -i mockup)"`

<!-- 2. Base: textos, eventos y auditoría -->

### TASK-003: Textos nuevos de Incidentes

Agregar a los dos idiomas los textos de los dos mockups aprobados: el resumen de la bandeja (abiertos, críticos, tiempo medio hasta que alguien lo toma y hasta que se resuelve, sin datos), las repeticiones («se repitió N veces esta semana») y su filtro, el contexto del objetivo (ejecuciones, incidentes anteriores, silencio, objetivo que ya no existe), los eventos nuevos de la línea de tiempo (`notified` por tipo de aviso, `note_added` y su variante de usuario borrado), la acción «Agregar nota» y «Resolver» en grupo con sus confirmaciones y avisos. No se borra ninguna clave.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-001, TASK-002

**Acceptance Criteria:**

- [ ] Los dos idiomas tienen las mismas claves y los mismos parámetros.
- [ ] Borde: las cantidades distinguen uno y varios («se repitió 1 vez», «se repitió 8 veces»; «1 incidente resuelto», «3 incidentes resueltos»).

**writeScope:** `lang/es/admin/incidents.php`, `lang/en/admin/incidents.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

### TASK-004: Eventos «aviso enviado» y «nota» del incidente

Nuevos casos `Notified` (`notified`) y `NoteAdded` (`note_added`) en `MonitoringIncidentEventType`. `NoteAdded` cuenta como hecho por un administrador (`isDoneByAdministrator()`), así que una nota de un usuario borrado dice «Usuario borrado». `MonitoringIncidentEvent::description()` arma el título de `notified` según el tipo de aviso guardado en `message` (`opened`, `escalated`, `acknowledged`, `resolved`, los valores de `MonitoringIncidentNotice`). La columna `type` ya es texto de 32 caracteres: no hay migración.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-003

**Acceptance Criteria:**

- [ ] La fábrica tiene los estados `notified(MonitoringIncidentNotice)` y `note(string)`, y `description()` da el texto de cada tipo de aviso y de la nota con su autor.
- [ ] Borde: una nota cuyo autor se borró dice «Usuario borrado»; un `notified` con un tipo de aviso desconocido muestra el texto genérico «Se envió un aviso».
- [ ] Los eventos que ya existen dan los mismos textos que antes (las pruebas actuales siguen verdes).

**writeScope:** `app/Modules/Admin/Enums/MonitoringIncidentEventType.php`, `app/Modules/Admin/Models/MonitoringIncidentEvent.php`, `app/Modules/Admin/Database/Factories/MonitoringIncidentEventFactory.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents`

### TASK-005: Auditoría de las notas

Nuevo caso `MonitoringIncidentNoteAdded` (`admin.monitoring_incident_note_added`) en `ActivityLogAdminEvent`, con sus textos en los dos idiomas y su fila en `ActivityLogEventCatalogTest`. Pasa de 3 archivos porque el catálogo exige el caso y sus dos traducciones a la vez; partirlo dejaría la prueba roja entre tareas.

**Type:** feature · **Priority:** P0 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] El catálogo muestra «Monitoring Incident Note Added» y «Nota agregada a un incidente de monitoreo».
- [ ] Borde: el caso nuevo no cambia los valores de los que ya existen.

**writeScope:** `app/Modules/ActivityLog/Enums/Events/ActivityLogAdminEvent.php`, `lang/es/admin/activity-log.php`, `lang/en/admin/activity-log.php`, `app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php`

**validateCommand:** `php artisan test --compact app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php`

<!-- 3. Fase 1: avisos -->

### TASK-006: El notificador anota cada aviso enviado

`MonitoringIncidentNotifier` crea un evento `notified` con el tipo de aviso en `message` y la gravedad del incidente cada vez que al menos un canal envía el aviso: apertura, escalado, «lo están revisando» y resolución. Sin evento cuando el objetivo está silenciado, cuando ningún canal lo envió o cuando el aviso está apagado.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-004

**Acceptance Criteria:**

- [ ] Cada aviso enviado deja un evento `notified` con su tipo, su gravedad y su hora; `notified_severity` y `resolution_notified_at` siguen igual que antes.
- [ ] Borde: un objetivo silenciado, un aviso que ningún canal envió (se reintenta al minuto siguiente) o un incidente resuelto antes de avisarse no dejan evento.
- [ ] Borde: un reintento que por fin se envía deja un solo evento, no uno por intento.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentNotifier.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php`

### TASK-007: Avisos y notas en la línea de tiempo

`MonitoringIncidentTimeline` da a `notified` su icono y su tono (gris, sobre), y a `note_added` el suyo (nota del revisor, con el texto de la nota como detalle y su autor en el título). Un incidente de antes de SOC-109 que no tiene eventos `notified` pero sí `resolution_notified_at` muestra ese aviso de resolución con su hora.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-004

**Acceptance Criteria:**

- [ ] La línea de tiempo muestra cada aviso enviado en su lugar por hora, con el tipo de aviso en el título.
- [ ] Una nota muestra su texto como detalle, escapado, y el nombre de quien la escribió.
- [ ] Borde: sin avisos (apagados o silenciados) no aparece ninguna entrada de aviso; un incidente viejo no repite el aviso de resolución si ya tiene su evento.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentTimeline.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`

<!-- 4. Fase 1: bandeja -->

### TASK-008: Cifras de la bandeja y repeticiones

Nuevo `Services/MonitoringIncidentStats` (sin registro: lo resuelve el contenedor). `summary()`: incidentes sin resolver, cuántos son críticos y, en los últimos 30 días, el tiempo medio hasta que alguien toma uno (`acknowledged_at - opened_at`) y hasta que se resuelve (`resolved_at - opened_at`, a mano o solo), en dos consultas agregadas. `repeatCounts()`: por objetivo (`target_type`, `target_key`), cuántos incidentes abrió en los últimos 7 días, solo los que llegan a `REPEAT_THRESHOLD` = 3, en una consulta.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] Las cifras coinciden con los incidentes guardados, contando solo los de la ventana de 30 días para los tiempos medios.
- [ ] Borde: sin incidentes tomados o resueltos en 30 días el tiempo medio es null (la vista muestra «Sin datos»), no cero.
- [ ] Borde: un objetivo con 2 incidentes en 7 días no se marca; con 3 sí, y uno de hace 8 días no cuenta.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentStats.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentStatsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentStatsTest.php`

### TASK-009: Resumen sobre las pestañas de la bandeja

La lista de incidentes muestra arriba de las pestañas el resumen del mockup aprobado (abiertos, críticos y los dos tiempos medios), con una vista propia en `UI/Views/filament/incidents/`. Se lee una vez por petición.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-003, TASK-008

**Acceptance Criteria:**

- [ ] El resumen muestra las cuatro cifras del mockup con sus textos en el idioma del panel.
- [ ] Borde: sin datos en 30 días cada tiempo medio dice «Sin datos»; sin incidentes abiertos el resumen lo dice sin rojo.
- [ ] Las pestañas, sus conteos y la pestaña por defecto no cambian.

**writeScope:** `app/Modules/Admin/UI/Views/filament/incidents/incident-summary.blade.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidents.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

### TASK-010: Repeticiones en la fila y filtro de repetidos

Cada fila de un objetivo que se repite muestra «se repitió N veces esta semana» según el mockup, leyendo `repeatCounts()` una sola vez por página. Propuesto en EXPANSION: un filtro «Solo los que se repiten» que limita la tabla a esos objetivos.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-009

**Acceptance Criteria:**

- [ ] Una fila de un objetivo con 3 o más incidentes en 7 días muestra cuántas veces; las demás no muestran nada.
- [ ] El filtro deja solo los incidentes de objetivos repetidos y se combina con los otros filtros.
- [ ] Borde: la cantidad de consultas de la lista no crece con las filas.

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Tables/MonitoringIncidentsTable.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`

<!-- 5. Fase 1: contexto del objetivo -->

### TASK-011: Incidentes anteriores y silencio del objetivo

Nuevo `Services/MonitoringIncidentTargetContext::for(MonitoringIncident)`: los últimos 5 incidentes del mismo objetivo antes de este (gravedad, cuándo empezó, cuánto duró, enlace), el total en 30 días, y el silencio del objetivo (`MonitoringTarget`: hasta cuándo, motivo y quién lo puso) o null. Solo lee.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] Devuelve los incidentes anteriores del mismo objetivo, del más nuevo al más viejo, sin incluir el actual ni los de otro objetivo o `subject`.
- [ ] Borde: un silencio vencido cuenta como sin silencio; un silencio de un usuario borrado dice «Usuario borrado».
- [ ] Borde: un objetivo sin incidentes anteriores devuelve una lista vacía.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentTargetContext.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentTargetContextTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTargetContextTest.php`

### TASK-012: Ejecuciones del objetivo alrededor del incidente

`MonitoringIncidentTargetContext` agrega las ejecuciones del objetivo alrededor del incidente en el formato de `<x-admin::monitoring.run-strip>`: para un check, un resultado por hora desde 6 horas antes de que empezara hasta que se recuperó (o ahora), como máximo 24 marcas, con un método nuevo de `HealthCheckHistory` que lee un rango; para una tarea, sus últimos turnos hasta la recuperación con `ScheduledTaskRunSlots`. Un objetivo que ya no está registrado devuelve null y la vista lo dice.

**Type:** feature · **Priority:** P1 · **Effort:** L · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-011

**Acceptance Criteria:**

- [ ] Un check devuelve una marca por hora con el peor resultado de esa hora, y una tarea sus turnos con su resultado, en el formato de la tira.
- [ ] Borde: un check o una tarea que ya no está registrado devuelve null sin error; una hora sin resultados se marca «sin datos».
- [ ] Borde: un incidente de más de 18 horas muestra como máximo 24 marcas, las más cercanas a su inicio y a su fin.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentTargetContext.php`, `app/Modules/Admin/Services/HealthCheckHistory.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentTargetContextTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentTargetContextTest.php app/Modules/Admin/Tests/Services/HealthCheckHistoryTest.php`

### TASK-013: Bloque «Contexto del objetivo» en el detalle

El detalle del incidente muestra, entre la cabecera y la línea de tiempo, el bloque del mockup aprobado: la tira de ejecuciones, los incidentes anteriores con enlace y el silencio, con una vista propia.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-003, TASK-012

**Acceptance Criteria:**

- [ ] El bloque muestra la tira, los incidentes anteriores y el silencio de un check y de una tarea.
- [ ] Borde: un objetivo que ya no existe muestra el aviso del mockup en lugar de la tira; sin incidentes anteriores lo dice.
- [ ] La cabecera, el mensaje, la línea de tiempo y las acciones del detalle no cambian.

**writeScope:** `app/Modules/Admin/UI/Views/filament/incidents/incident-target-context.blade.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Schemas/MonitoringIncidentInfolist.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`

<!-- 6. Fase 2: notas -->

### TASK-014: Permiso para agregar notas

`MonitoringIncidentPolicy::addNote()`: lo puede quien tiene `admin.monitoring.runChecks`, igual que tomar o resolver.

**Type:** feature · **Priority:** P1 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** nada

**Acceptance Criteria:**

- [ ] Un operador de monitoreo puede agregar notas.
- [ ] Borde: un lector de monitoreo (solo `admin.monitoring.view`) no puede.

**writeScope:** `app/Modules/Admin/Policies/MonitoringIncidentPolicy.php`, `app/Modules/Admin/Tests/Policies/MonitoringIncidentPolicyTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Policies/MonitoringIncidentPolicyTest.php`

### TASK-015: Agregar una nota desde el gestor

`MonitoringIncidentManager::addNote(User, MonitoringIncident, string)`: comprueba el permiso, recorta el texto (máximo `MonitoringIncidentEvent::NOTE_MAX_LENGTH` = 1000), crea el evento `note_added` con el usuario y registra `admin.monitoring_incident_note_added` con `incident_id`, `target_type`, `target`, `kind` y `severity`, nunca el texto. Se puede en cualquier estado, también resuelto.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-004, TASK-005, TASK-014

**Acceptance Criteria:**

- [ ] Una nota queda como evento con su autor y su texto, y la auditoría tiene una entrada sin el texto.
- [ ] Borde: sin permiso lanza `AuthorizationException` y no guarda nada; una nota vacía o solo de espacios se rechaza.
- [ ] Borde: una nota en un incidente resuelto se guarda y no cambia su estado.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentManager.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`, `app/Modules/Admin/Models/MonitoringIncidentEvent.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`

### TASK-016: Acción «Agregar nota» en el detalle

Nueva `Actions/AddIncidentNoteAction` en el detalle, con un campo de texto (`FluentRule`, máximo 1000) según el mockup, visible solo con `addNote`. Llama al gestor y avisa con una notificación de Filament.

**Type:** feature · **Priority:** P1 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-003, TASK-015

**Acceptance Criteria:**

- [ ] Un operador agrega una nota y aparece en la línea de tiempo con su nombre.
- [ ] Borde: un lector no ve la acción; una nota vacía o de más de 1000 caracteres muestra el error del campo y no guarda nada.

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Actions/AddIncidentNoteAction.php`, `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncident.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

<!-- 7. Fase 2: resolver varios -->

### TASK-017: Resolver varios incidentes en el gestor

`MonitoringIncidentManager::resolveMany(User, iterable<MonitoringIncident>): int` resuelve cada uno con `resolve()`, cada uno en su transacción y con su auditoría, y devuelve cuántos cambió.

**Type:** feature · **Priority:** P2 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-015

**Acceptance Criteria:**

- [ ] Resolver tres incidentes deja tres resueltos, tres eventos y tres entradas de auditoría.
- [ ] Borde: uno ya resuelto se salta y no cuenta; sin permiso no cambia ninguno.

**writeScope:** `app/Modules/Admin/Services/MonitoringIncidentManager.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`

### TASK-018: «Resolver» en grupo en la bandeja

La tabla permite seleccionar filas en las pestañas «Esperando a alguien» y «En revisión» y resolverlas con una acción de grupo con confirmación, según el mockup; avisa cuántos se resolvieron y cuántos se saltaron. Solo para quien puede resolver.

**Type:** feature · **Priority:** P2 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-003, TASK-010, TASK-017

**Acceptance Criteria:**

- [ ] Seleccionar varios y confirmar los resuelve y los saca de la pestaña.
- [ ] Borde: en «Resueltos» no hay selección; un lector no ve la casilla ni la acción.
- [ ] Las acciones de cada fila siguen iguales.

**writeScope:** `app/Modules/Admin/Filament/Resources/MonitoringIncidents/Tables/MonitoringIncidentsTable.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

**validateCommand:** `php artisan test --compact app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`

<!-- 8. Cierre -->

### TASK-019: Documentación de Incidentes

Actualizar `admin.md` (resumen y repeticiones de la bandeja, contexto del objetivo, avisos y notas en la línea de tiempo, «Resolver» en grupo, los eventos nuevos y por qué no hay migración) y `activity-log.md` (la auditoría de las notas sin su texto).

**Type:** docs · **Priority:** P3 · **Effort:** S · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-007, TASK-010, TASK-013, TASK-016, TASK-018, TASK-006

**Acceptance Criteria:**

- [ ] La sección de incidentes de `admin.md` describe cada pieza nueva con sus clases.
- [ ] Borde: `activity-log.md` dice que la nota no se guarda en la auditoría.

**writeScope:** `docs/architecture/modules/admin.md`, `docs/architecture/modules/activity-log.md`

**validateCommand:** `grep -q "MonitoringIncidentStats" docs/architecture/modules/admin.md && grep -q "monitoring_incident_note_added" docs/architecture/modules/activity-log.md`

### TASK-020: Prueba de navegador de Incidentes

Extender `IncidentsLayoutTest`: el resumen, una fila repetida, el contexto del objetivo y una nota en la línea de tiempo, en escritorio y móvil, claro y oscuro, en los dos idiomas, sin desbordes.

**Type:** test · **Priority:** P2 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-010, TASK-013, TASK-016, TASK-018, TASK-007

**Acceptance Criteria:**

- [ ] Nada se desborda y los textos largos (un nombre de objetivo, una nota de 1000 caracteres) se parten.
- [ ] Borde: un objetivo que ya no existe muestra su aviso en móvil sin romper el bloque.

**writeScope:** `app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`

**validateCommand:** `npm run build && php -d memory_limit=2G vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`

### TASK-021: Comprobación final

Suite completa, pruebas de navegador, puertas de frontend y, al final, `composer doctor`. Se anotan los resultados en el plan.

**Type:** test · **Priority:** P3 · **Effort:** M · **Agent:** laravel-senior-engineer · **Review:** none

**Depends on:** TASK-019, TASK-020

**Acceptance Criteria:**

- [ ] `composer test` y `composer test:browser` pasan.
- [ ] Pint, Rector, PHPStan, `npm run format:check`, `lint:check`, `types`, `build` y `build:ssr` pasan.
- [ ] Borde: `composer doctor` corre al final sin fallos; nada corre después.

**writeScope:** `.ulpi/plans/soc-109-incidents-metrics-context-notes/soc-109-incidents-metrics-context-notes.md`

**validateCommand:** `composer test && composer test:browser && npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr && composer doctor`

## Failure Modes

- Un canal de aviso falla: no queda evento hasta que se envía (TASK-006).
- Un check o tarea que ya no está registrado: el contexto dice que el objetivo ya no existe (TASK-012, TASK-013).
- Un autor de nota borrado: «Usuario borrado» (TASK-004).
- Resolver en grupo con un incidente que otro resolvió antes: se salta y se cuenta aparte (TASK-017, TASK-018).
- Una nota con HTML: se muestra escapada (TASK-007).

## Ship Cut

Cada fase es un corte usable: con solo la fase 1 la bandeja y el detalle ya tienen cifras, repeticiones, contexto y avisos; las notas y «Resolver» en grupo pueden quedar para otro PR. TASK-021 corre igual sobre lo que haya.

## Test Coverage Map

- **Eventos y avisos:** `app/Modules/Admin/Tests/Services/MonitoringIncidentNotifierTest.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentTimelineTest.php`
- **Bandeja:** `app/Modules/Admin/Tests/Services/MonitoringIncidentStatsTest.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ListMonitoringIncidentsTest.php`
- **Contexto:** `app/Modules/Admin/Tests/Services/MonitoringIncidentTargetContextTest.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/Pages/ViewMonitoringIncidentTest.php`
- **Notas y resolver varios:** `app/Modules/Admin/Tests/Policies/MonitoringIncidentPolicyTest.php`, `app/Modules/Admin/Tests/Services/MonitoringIncidentManagerTest.php`, `app/Modules/Admin/Tests/Filament/Resources/MonitoringIncidents/IncidentActionsTest.php`, `app/Modules/ActivityLog/Tests/Support/ActivityLogEventCatalogTest.php`
- **Navegador:** `app/Modules/Admin/Tests/Browser/IncidentsLayoutTest.php`
- **Textos:** `app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`, `app/Modules/Admin/Tests/Translations/AdminHardcodedTextTest.php`

## File Limit Exceptions

- TASK-005: el catálogo de auditoría exige el caso y sus dos traducciones a la vez

## Execution Summary

- Tareas: 21
- Orden: TASK-001 → TASK-002 → TASK-003 → TASK-004 → TASK-005 → TASK-006 → TASK-007 → TASK-008 → TASK-009 → TASK-010 → TASK-011 → TASK-012 → TASK-013 → TASK-014 → TASK-015 → TASK-016 → TASK-017 → TASK-018 → TASK-019 → TASK-020 → TASK-021
- Camino crítico: TASK-001 → TASK-003 → TASK-004 → TASK-015 → TASK-017 → TASK-018 → TASK-019 → TASK-021
- Capa 0: TASK-001, TASK-002, TASK-005, TASK-008, TASK-011, TASK-014
- Capa 1: TASK-003, TASK-012
- Capa 2: TASK-004, TASK-009, TASK-013
- Capa 3: TASK-006, TASK-007, TASK-010, TASK-015
- Capa 4: TASK-016, TASK-017
- Capa 5: TASK-018
- Capa 6: TASK-019, TASK-020
- Capa 7: TASK-021

## Task Dependencies

| Task | Depends on |
| --- | --- |
| TASK-001 | — |
| TASK-002 | — |
| TASK-003 | TASK-001, TASK-002 |
| TASK-004 | TASK-003 |
| TASK-005 | — |
| TASK-006 | TASK-004 |
| TASK-007 | TASK-004 |
| TASK-008 | — |
| TASK-009 | TASK-003, TASK-008 |
| TASK-010 | TASK-009 |
| TASK-011 | — |
| TASK-012 | TASK-011 |
| TASK-013 | TASK-003, TASK-012 |
| TASK-014 | — |
| TASK-015 | TASK-004, TASK-005, TASK-014 |
| TASK-016 | TASK-003, TASK-015 |
| TASK-017 | TASK-015 |
| TASK-018 | TASK-003, TASK-010, TASK-017 |
| TASK-019 | TASK-007, TASK-010, TASK-013, TASK-016, TASK-018, TASK-006 |
| TASK-020 | TASK-010, TASK-013, TASK-016, TASK-018, TASK-007 |
| TASK-021 | TASK-019, TASK-020 |
