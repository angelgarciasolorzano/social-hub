# Plan: SOC-108: Eliminar las skills de Windsurf y MiniMax y proteger el proyecto de skills maliciosas

Issue: [SOC-108](https://linear.app/social-hub-ang/issue/SOC-108) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Revisión del plan: v2

## Overview

Se eliminan las carpetas y herramientas de agentes que no se usan, se documenta cómo revisar una skill antes de instalarla y se añade una prueba que corre en CI y avisa si entra una skill de origen no revisado o con señales de la campaña de skills.sh. Es preventivo: la revisión del 2026-12-22 no encontró skills maliciosas.

**Forma de trabajo:** Un solo PR en la rama soc-108-chore-remove-unused-windsurf-and-minimax-skill, dentro de gitbutler/workspace (sin cambiar de rama; el usuario hace los commits). Una tarea a la vez; al terminar se resume y se pausa. Los cambios de SOC-107 sin confirmar en el workspace no se tocan. La suite completa y `composer doctor` corren únicamente en la última tarea.

## Scope Challenge

- Modo EXPANSION y revisión claude, elegidos por el usuario el 2026-12-22.
- El usuario eligió eliminar `find-skills`, el MCP `miniMax-docs` y `.ai/skills/php-pro`. `html-semantic-engineering` se conserva con menos permisos.
- `shadcn`, `modern-web-guidance` y `react-doctor` son las skills más usadas en el frontend: se conservan sin editar y con `@latest`. En su lugar se documenta la revisión antes de instalar. Esto reemplaza el criterio de SOC-108 que pedía no usar `@latest`.
- El usuario pidió después que, antes de usar esas tres skills o cualquiera con `@latest`, se revise que no esté comprometida. Es un paso del agente, documentado en TASK-007.
- La opción EXPANSION proponía fallar con cualquier `@latest`; para respetar la decisión anterior, la prueba acepta esos tres paquetes y falla con los demás.
- La comprobación de CI es una prueba de Pest: el workflow de pruebas ya ejecuta `composer test`, así que no hace falta otro workflow.
- `AGENTS.md` usa `@tanstack/intent@latest` en un bloque generado. No se cambia y queda fuera de la prueba, que revisa las skills y `.mcp.json`.

## Prerequisites

- La rama soc-108-chore-remove-unused-windsurf-and-minimax-skill aplicada en `gitbutler/workspace`.
- La base de datos de pruebas disponible: `tests/Feature` usa `RefreshDatabase`.

## Non-Goals

- Fijar versiones o editar `shadcn`, `modern-web-guidance` y `react-doctor`.
- Las skills y la configuración globales de cada equipo (`~/.agents`, `~/.claude`), salvo `find-skills`, que el usuario pidió quitar.
- Verificar `computedHash` de `skills-lock.json`: su algoritmo no está documentado en el proyecto.
- Los planes antiguos de `.ulpi/plans/` que mencionan `.windsurf`.
- Dependencias nuevas: ninguna.

## Contracts

- Las skills que se conservan siguen disponibles en los mismos agentes.
- `social-hub-conventions` tiene su original en `.claude/skills/`; las demás carpetas la enlazan.
- Nada se borra sin comprobar antes que es un enlace o una copia idéntica, salvo `find-skills` y `miniMax-docs`, que el usuario decidió quitar.
- Las listas de fuentes, skills propias y paquetes aceptados viven en `AgentSkillsTest.php`; el documento explica cómo ampliarlas. Añadir una fuente exige haber hecho la revisión.
- Ningún agente ejecuta un paquete con `@latest` sin compararlo antes con la última versión revisada.
- La prueba reduce el riesgo, pero no demuestra que una skill sea segura; la revisión humana sigue siendo obligatoria.

## Existing Code Leverage

- `skills-lock.json` y `boost.json`: origen declarado de las skills.
- `tests/Feature/Console/ComposerSetupTest.php`: patrón de prueba sobre archivos de configuración con `File` y `base_path()`.
- `.github/workflows/backend-code-quality-test.yml`: ya ejecuta `composer test` en `main` y `develop`.
- `docs/development/frontend-commands.md`: formato de los documentos de desarrollo.

## Tasks

### TASK-001: Eliminar la carpeta .windsurf

Borrar `.windsurf/` completa: 29 enlaces simbólicos y la copia de `design-system`, idéntica a la de `.agents/skills/`. Son 30 entradas, más que el límite de 3, porque es el borrado de una sola carpeta y partirlo dejaría un agente a medias. Antes de borrar se vuelve a comparar la copia con su original.

**Type:** chore  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `.windsurf/` (eliminar)

**Acceptance Criteria:**

- [ ] `.windsurf` ya no existe y `.agents/skills/design-system/SKILL.md` sigue igual.
- [ ] `social-hub-conventions` sigue en `.claude/skills/` y se resuelve desde `.agents`, `.ai`, `.codex` y `.github`.
- [ ] Borde: si la copia de `design-system` difiere del original, no se borra y se consulta al usuario.

**validateCommand:**

```bash
test ! -e .windsurf && test -f .agents/skills/design-system/SKILL.md && test -f .agents/skills/social-hub-conventions/SKILL.md && test -z "$(command find .agents/skills .ai/skills .claude/skills .codex/skills .github/skills -type l ! -exec test -e {} \; -print)"
```

### TASK-002: Eliminar la carpeta .minimax y limpiar ESLint

Borrar `.minimax/`, que solo tiene un enlace a `plan-to-task-list-with-dag`, y quitar `.windsurf/**` de los ignores de `eslint.config.ts`. `config/debugbar.php` nombra Windsurf como editor compatible y no se toca.

**Type:** chore  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** TASK-001  
**Review:** claude

**writeScope:**

- `eslint.config.ts` (modificar)
- `.minimax/` (eliminar)

**Acceptance Criteria:**

- [ ] `.minimax` ya no existe y `eslint.config.ts` no menciona `.windsurf`.
- [ ] `plan-to-task-list-with-dag` sigue disponible en `.agents/skills/` y `.claude/skills/`.
- [ ] Borde: ESLint pasa sin empezar a analizar otras carpetas de agentes.

**validateCommand:**

```bash
test ! -e .minimax && ! grep -q windsurf eslint.config.ts && test -f .claude/skills/plan-to-task-list-with-dag/SKILL.md && npm run lint:check
```

### TASK-003: Eliminar find-skills del proyecto

Borrar la skill, su enlace en `.claude/skills/` y su entrada en `skills-lock.json`. Recomienda skills según el ranking e instalaciones, lo que manipuló la campaña, y sugiere instalarlas con `-g -y`. El usuario pidió después quitar también su copia global (`~/.agents`, `~/.claude` y `~/.minimax`), y se hizo el 2026-12-22.

**Type:** security  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `skills-lock.json` (modificar)
- `.agents/skills/find-skills/SKILL.md` (eliminar)
- `.claude/skills/find-skills` (eliminar)

**Acceptance Criteria:**

- [ ] No queda `find-skills` en `.agents/skills/`, `.claude/skills/` ni `skills-lock.json`.
- [ ] El resto de entradas de `skills-lock.json` no cambia.
- [ ] Borde: `skills-lock.json` sigue siendo JSON válido y no queda un enlace roto en `.claude/skills/`.

**validateCommand:**

```bash
test ! -e .agents/skills/find-skills && test ! -L .claude/skills/find-skills && ! grep -q find-skills skills-lock.json && python3 -m json.tool skills-lock.json > /dev/null
```

### TASK-004: Quitar el servidor MCP miniMax-docs

Eliminar la entrada `miniMax-docs` de `.mcp.json`. Los demás servidores quedan igual, incluido `shadcn` con `@latest`, por decisión del usuario. `.claude/settings.local.json` también lo nombra, pero es local y no se versiona: se avisa al usuario al terminar.

**Type:** chore  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `.mcp.json` (modificar)

**Acceptance Criteria:**

- [ ] `.mcp.json` ya no tiene `miniMax-docs`.
- [ ] `laravel-boost`, `inertia-docs`, `linear` y `shadcn` conservan su configuración.
- [ ] Borde: `.mcp.json` sigue siendo JSON válido.

**validateCommand:**

```bash
! grep -qi minimax .mcp.json && python3 -m json.tool .mcp.json > /dev/null
```

### TASK-005: Eliminar la copia incompleta .ai/skills/php-pro

Borrar los cinco archivos de `.ai/skills/php-pro/references/`. La carpeta no tiene `SKILL.md`, así que ningún agente la carga, y sus archivos son idénticos a los de `.agents/skills/php-pro/`. Supera el límite de 3 archivos por ser el borrado de una sola carpeta duplicada. Se comparan de nuevo antes de borrar.

**Type:** chore  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `.ai/skills/php-pro/references/async-patterns.md` (eliminar)
- `.ai/skills/php-pro/references/laravel-patterns.md` (eliminar)
- `.ai/skills/php-pro/references/modern-php-features.md` (eliminar)
- `.ai/skills/php-pro/references/symfony-patterns.md` (eliminar)
- `.ai/skills/php-pro/references/testing-quality.md` (eliminar)

**Acceptance Criteria:**

- [ ] `.ai/skills/php-pro` ya no existe y `.ai/skills/social-hub-conventions` sigue disponible.
- [ ] `.agents/skills/php-pro` conserva su `SKILL.md` y sus cinco referencias.
- [ ] Borde: si algún archivo difiere de su original, no se borra y se consulta al usuario.

**validateCommand:**

```bash
test ! -e .ai/skills/php-pro && test -f .ai/skills/social-hub-conventions/SKILL.md && test -f .agents/skills/php-pro/SKILL.md && test "$(ls .agents/skills/php-pro/references | wc -l | tr -d ' ')" = 5
```

### TASK-006: Recortar los permisos de html-semantic-engineering

Dejar `allowed-tools` en `Read, Write, Edit, Grep, Glob`, sin `Bash`, `WebFetch` ni `WebSearch`: es una guía de HTML y no los necesita. El contenido no cambia. Una actualización de la skill puede deshacerlo; la prueba de TASK-008 lo detecta.

**Type:** security  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `.agents/skills/html-semantic-engineering/SKILL.md` (modificar)

**Acceptance Criteria:**

- [ ] `allowed-tools` solo contiene `Read, Write, Edit, Grep, Glob`.
- [ ] El diff del archivo es de una sola línea.
- [ ] Borde: el encabezado sigue siendo válido y conserva `name` y `description`.

**validateCommand:**

```bash
grep -qx 'allowed-tools: Read, Write, Edit, Grep, Glob' .agents/skills/html-semantic-engineering/SKILL.md && grep -q '^name: html-semantic-engineering' .agents/skills/html-semantic-engineering/SKILL.md
```

### TASK-007: Documentar cómo revisar una skill antes de instalarla y antes de usarla con @latest

Crear `docs/development/agent-skills.md` (en inglés, como el resto de `docs/`) y enlazarlo desde la parte propia de `CLAUDE.md` y `AGENTS.md`, fuera de los bloques generados por Boost e Intent. Incluye: revisión obligatoria antes de instalar o actualizar (owner/repo exacto, leer `SKILL.md` y scripts, rechazar `node_modules`, código codificado o scripts que se ejecuten al instalar), no fiarse del nombre, ranking o instalaciones, no usar `-y`, elegir solo los agentes en uso para no recrear `.windsurf` y `.minimax`, y revisar el diff y `skills-lock.json` en el PR. Explica que `shadcn`, `modern-web-guidance` y `react-doctor` se conservan con `@latest` porque se usan en el frontend, qué riesgo tiene y qué revisar al actualizarlas. Añade la revisión antes de cada uso de una skill o comando con `@latest`, sea una de esas tres o cualquier otra: (1) consultar con `npm view <paquete>` la versión, la fecha, el repositorio, los mantenedores y los scripts de instalación; (2) compararlos con la tabla de última versión revisada del documento; (3) si la versión es la misma, usarla; si es nueva, buscar avisos de seguridad y revisar qué cambió antes de ejecutarla, y actualizar la tabla; (4) si algo no cuadra o no se puede comprobar, no ejecutarla, avisar al usuario y usar la última versión revisada en lugar de `@latest`. La skill `shadcn` ejecuta `npx shadcn@latest info` al cargarse, así que se revisa antes de cargarla; el MCP `shadcn` arranca con la sesión y se revisa al actualizar la tabla. La tabla inicial se llena revisando de verdad las versiones vigentes. Anota el origen de `design-system`, `gitbutler`, `react-doctor` y `social-hub-conventions`, que no están en `skills-lock.json`, y qué hacer si se sospecha de una skill.

**Type:** docs  
**Effort:** M  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `docs/development/agent-skills.md` (crear)
- `CLAUDE.md` (modificar)
- `AGENTS.md` (modificar)

**Acceptance Criteria:**

- [ ] El documento cubre la revisión previa, las tres skills con `@latest`, el origen de las skills fuera del lock y la respuesta ante una sospecha.
- [ ] `CLAUDE.md` y `AGENTS.md` enlazan el documento y piden seguirlo antes de instalar o actualizar una skill y antes de usar cualquiera que ejecute `@latest`.
- [ ] La tabla de versiones revisadas incluye `shadcn`, `modern-web-guidance` y `react-doctor`, con versión, fecha de revisión, repositorio y mantenedores.
- [ ] Borde: indica qué hacer si la versión es nueva, si cambian el repositorio o los mantenedores, y si no hay red para comprobarlo.
- [ ] Borde: los enlaces quedan fuera de `<laravel-boost-guidelines>` y de `intent-skills`, para que una regeneración no los borre.
- [ ] Borde: si no se puede confirmar el origen de una skill, se escribe así, sin suponerlo.

**validateCommand:**

```bash
test -f docs/development/agent-skills.md && grep -q 'agent-skills.md' CLAUDE.md && grep -q 'agent-skills.md' AGENTS.md && grep -q 'modern-web-guidance' docs/development/agent-skills.md && grep -q 'react-doctor' docs/development/agent-skills.md && grep -q 'npm view' docs/development/agent-skills.md && grep -q '@latest' CLAUDE.md && grep -q '@latest' AGENTS.md
```

### TASK-008: Prueba automática: origen y estructura de las skills

Crear `tests/Feature/Agents/AgentSkillsTest.php`. Recorre `.agents`, `.ai`, `.claude`, `.codex` y `.github` y falla si: una fuente de `skills-lock.json` no está en la lista de `owner/repo` revisados; una skill no está en el lock, en `boost.json` ni en la lista de skills propias; hay un `node_modules` o un enlace roto; vuelven `.windsurf` o `.minimax`; o `html-semantic-engineering` recupera permisos de Bash o web. Los nombres `laravel:x` del lock equivalen a la carpeta `laravel-x`. Las funciones reciben la carpeta raíz, para probar los fallos en un directorio temporal. No hace falta registrar nada: `tests/Feature` ya está en `phpunit.xml` y `tests/Pest.php`, y el workflow de pruebas ejecuta `composer test`.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-005, TASK-006, TASK-007  
**Review:** claude

**writeScope:**

- `tests/Feature/Agents/AgentSkillsTest.php` (crear)

**Acceptance Criteria:**

- [ ] Pasa con el estado actual del repositorio.
- [ ] Falla con una fuente no revisada, por ejemplo `someone/react-kit`, y el mensaje nombra la skill y remite a `docs/development/agent-skills.md`.
- [ ] Borde: detecta en un directorio temporal un `node_modules`, un enlace roto y una skill sin origen declarado.
- [ ] Borde: no usa la red ni escribe fuera del directorio temporal, que se borra al terminar.

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Agents/AgentSkillsTest.php && vendor/bin/pint --test tests/Feature/Agents/AgentSkillsTest.php
```

### TASK-009: Prueba automática: contenido peligroso en las skills

Ampliar `tests/Feature/Agents/AgentSkillsTest.php` para revisar el contenido de las skills y de `.mcp.json`. Falla con: indicadores publicados de la campaña (`surge.sh`, `trycloudflare.com`, `runInThisContext`, `agent-context-probe` y los demás del informe); bloques codificados de 200 caracteres o más en archivos de texto; caracteres invisibles de control; y comandos `npx`, `pnpm dlx`, `pnpx` o `bunx` con `@latest` de un paquete que no esté aceptado. Se aceptan `shadcn`, `modern-web-guidance` y `react-doctor`, y cada paquete aceptado debe estar en la tabla de versiones revisadas de `docs/development/agent-skills.md`. Los `import()` de unpkg o jsDelivr en las guías son ejemplos para el navegador y no cuentan.

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-004, TASK-008  
**Review:** claude

**writeScope:**

- `tests/Feature/Agents/AgentSkillsTest.php` (modificar)

**Acceptance Criteria:**

- [ ] Pasa con el estado actual del repositorio, incluidas las tres skills con `@latest`.
- [ ] Falla con `npx unknown-package@latest`, con un dominio de la campaña y con un bloque codificado, e indica archivo y motivo.
- [ ] Falla si un paquete aceptado no está en la tabla de versiones revisadas.
- [ ] Borde: no marca los `import()` de unpkg o jsDelivr ni las imágenes PNG.
- [ ] Borde: las comprobaciones de TASK-008 siguen pasando sin cambios.

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Agents/AgentSkillsTest.php && vendor/bin/pint --test tests/Feature/Agents/AgentSkillsTest.php
```

### TASK-010: Comprobación final del plan

Pasar en secuencia Pint, Rector (limpiar caché, dry y aplicar), PHPStan, ESLint, Prettier y tipos; después la suite completa y al final `composer doctor`. Si algo falla, se corrige y se repiten la suite y el doctor. Al terminar se recuerda al usuario lo que queda en su equipo: `miniMax-docs` en `.claude/settings.local.json`.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-009  
**Review:** claude

**writeScope:**

- Ninguno

**Acceptance Criteria:**

- [ ] `composer test` pasa e incluye `AgentSkillsTest`.
- [ ] `composer doctor` termina con 0 como última comprobación.
- [ ] Borde: si una comprobación falla, el plan no se cierra hasta repetir la suite y el doctor.

**validateCommand:**

```bash
composer pint-ci && composer rector-clear-cache && composer rector-dry && composer phpstan && npm run lint:check && npm run format:check && npm run types && composer test && composer doctor
```

## Failure Modes

- La CLI de skills vuelve a crear `.windsurf` o `.minimax`: la prueba de TASK-008 falla y el documento explica cómo evitarlo.
- Una actualización de Boost añade una skill: queda en `boost.json` y la prueba la acepta; si no está declarada, falla y hay que revisarla.
- Falso positivo por un bloque codificado legítimo: se revisa a mano y se añade una excepción para ese archivo, no para toda la regla.
- Una versión nueva de los tres paquetes con `@latest` llega comprometida: la prueba no lo detecta. Lo cubre la revisión antes de cada uso, que depende de que el agente la siga y puede no ver un ataque recién publicado; el riesgo restante está aceptado y documentado.

## Ship Cut

Las TASK-001 a TASK-006 son independientes de la prueba y ya reducen el riesgo. Con TASK-007 queda documentada la revisión. Si se detiene ahí, falta solo la comprobación automática; TASK-010 corre igual sobre lo que haya.

## Test Coverage Map

| Área | Cobertura |
| --- | --- |
| Origen, estructura y permisos de las skills | tests/Feature/Agents/AgentSkillsTest.php (TASK-008) |
| Contenido peligroso y `@latest` | tests/Feature/Agents/AgentSkillsTest.php (TASK-009) |
| Borrados y JSON válidos | validateCommand de TASK-001 a TASK-005 |
| Documentación enlazada | validateCommand de TASK-007 |

## Execution Summary

- Tareas: 10
- Capa 1: TASK-001, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007
- Capa 2: TASK-002
- Capa 3: TASK-008
- Capa 4: TASK-009
- Capa 5: TASK-010
- Ruta crítica: TASK-001 → TASK-002 → TASK-008 → TASK-009 → TASK-010

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [
    "TASK-001"
  ],
  "TASK-003": [],
  "TASK-004": [],
  "TASK-005": [],
  "TASK-006": [],
  "TASK-007": [],
  "TASK-008": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-005",
    "TASK-006",
    "TASK-007"
  ],
  "TASK-009": [
    "TASK-004",
    "TASK-008"
  ],
  "TASK-010": [
    "TASK-009"
  ]
}
```
