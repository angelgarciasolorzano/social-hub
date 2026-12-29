# Plan: SOC-113: Pruebas de navegador en el CI y suite normal sin Node

Issue: [SOC-113](https://linear.app/social-hub-ang/issue/SOC-113) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Revisión del plan: v1

## Overview

Las pruebas de navegador pasan a una suite propia de `phpunit.xml`. Así `composer test` deja de leerlas y su workflow no necesita Node, y un workflow nuevo las ejecuta en cada PR, repartidas en tres jobs.

**Forma de trabajo:** Un solo PR en la rama `soc-113-chore-run-pest-browser-tests-in-ci-and-stop`, dentro de `gitbutler/workspace` (sin cambiar de rama; el usuario hace los commits). Una tarea a la vez: al terminar se resume y se pausa. La suite completa y `composer doctor` corren solo en la última tarea.

## Scope Challenge

- Modo EXPANSION y revisión `claude`, elegidos por el usuario el 2026-12-29. La ampliación es repartir las pruebas en varios jobs desde el principio; en Linear figuraba fuera de alcance.
- Se incluye el fallo intermitente de `ReportsLayoutTest`: en el CI daría errores sueltos.
- Se elige una suite `Browser` y no un segundo archivo de configuración, para no duplicar la lista de suites.
- **Comprobado el 2026-12-29** en una copia limpia de SOC-111, sin `.env` ni `node_modules`: la suite normal pasa sin Node (4508 de 4509; la otra es `TestSuiteRegistrationTest`, que adapta TASK-001). Con npm instalado y una base propia, pasan las 78 de navegador en 2 min 11 s.
- En esa copia, sin las variables de Reverb al compilar fallaron 73 de las 78 («You must pass your app key when you instantiate Pusher»). Por eso TASK-005 las define.

## Prerequisites

- Conviene fusionar antes el PR de SOC-111 (angelgarciasolorzano/social-hub#108): los dos cambian `CLAUDE.md` y `docs/architecture/backend.md`, y las cifras de referencia incluyen sus pruebas.
- La rama de SOC-113 aplicada en `gitbutler/workspace` (ya existe).
- MySQL, `.env.testing` y Chromium de Playwright instalados en local.

## Non-Goals

- Firefox y WebKit.
- Pruebas de navegador nuevas o cambios en la aplicación, salvo lo que exija TASK-003.
- Repartir la suite normal entre varios jobs.
- Repartir por duración con `--update-shards`: se valora si las tres partes salen muy desiguales.
- Cambiar los workflows de la interfaz.

## Contracts

- **Suite:** `Browser` en `phpunit.xml`. El grupo `browser` de `tests/Pest.php` no cambia: sigue preparando Vite.
- **Scripts:** `composer test` (sin navegador), `composer test:browser` (compila y ejecuta todo) y `composer test:browser-run` (solo ejecuta; admite `-- --shard=N/3`).
- **Comprobaciones de GitHub:** `backend-test` conserva su nombre y `backend-browser` es nueva. `main` exige hoy ocho comprobaciones por nombre.
- **`--testsuite=<Módulo>`** deja de incluir las pruebas de navegador del módulo. Se ejecutan por ruta o con `--testsuite=Browser`.

## Existing Code Leverage

- `TestSuiteRegistrationTest`: ya compara las carpetas de los módulos con `phpunit.xml`.
- Los comodines del grupo `browser` en `tests/Pest.php`.
- `backend-code-quality-test.yml`: base del workflow nuevo.
- `--shard` de Pest y `--exclude-testsuite` de PHPUnit, sin dependencias nuevas.

## Tasks

### TASK-001: Separar las pruebas de navegador en su propia suite

Añadir a `phpunit.xml` la suite `Browser`, con los dos comodines que ya usa `tests/Pest.php` (`app/Modules/*/Tests/Browser` y `app/Modules/*/Modules/*/Tests/Browser`), y un `<exclude>` de `<carpeta>/Browser` en cada suite de módulo que tenga esa carpeta. Adaptar `TestSuiteRegistrationTest`: hoy da por inexistente una ruta con comodines y debe avisar si una carpeta `Browser` queda sin excluir. Van juntos porque la prueba falla si solo cambia `phpunit.xml`.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `phpunit.xml` (modificar)
- `tests/Feature/Console/TestSuiteRegistrationTest.php` (modificar)

**Acceptance Criteria:**

- [x] `--testsuite=Browser` lista las mismas pruebas que `--group=browser`, y `--exclude-testsuite=Browser` las mismas que `--exclude-group=browser` (referencia del 2026-12-29 con SOC-111: 78 y 4509).
- [x] Falla: una carpeta `Tests/Browser` de un módulo o submódulo sin `<exclude>` en su suite hace fallar la prueba, con un mensaje que nombra la carpeta y dice qué añadir.
- [x] Borde: una ruta con comodines es válida si coincide con alguna carpeta y se avisa si no coincide con ninguna; los avisos que ya existían siguen funcionando.

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Console/TestSuiteRegistrationTest.php
```

### TASK-002: Que composer test no lea las pruebas de navegador

Añadir `--exclude-testsuite=Browser` al script `test`, conservando `--exclude-group=browser` como segunda barrera. Dividir `test:browser`: compila la interfaz y llama al script nuevo `test:browser-run`, que ejecuta `--testsuite=Browser --fail-on-empty-test-suite`. Hace falta dividirlo porque Composer pasa los argumentos a todos los comandos de un script, y `--shard` llegaría también a `npm run build`. Actualizar `script-descriptions` y cubrir los scripts en `ComposerSetupTest`.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `tests/Feature/Console/ComposerSetupTest.php` (modificar)

**Acceptance Criteria:**

- [x] `composer test:browser` sigue compilando y ejecutando todas las pruebas de navegador, y `composer test:browser-run -- --shard=1/3` ejecuta solo una parte. `test:recreate` hereda el cambio de `test`.
- [x] Una prueba comprueba que `test` excluye la suite `Browser` y que `test:browser` la ejecuta.
- [x] Borde: sin Node en el `PATH`, Pest arranca con las opciones nuevas y pasa las pruebas de un módulo que tiene carpeta `Browser`; hoy termina con «Playwright is not installed».

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Console/ComposerSetupTest.php && PHP_BINARY_PATH="$(command -v php)" && PATH=/usr/bin:/bin "$PHP_BINARY_PATH" -d memory_limit=2G vendor/bin/pest --compact --testsuite=Comment --exclude-testsuite=Browser
```

### TASK-003: Corregir el fallo intermitente de la tabla de informes

`ReportsLayoutTest` falló en una de cinco pasadas con «1400px: 5 is equal to 0 or is less than 0» (español, oscuro): la tabla se pasa 5 px. Sospecha sin confirmar: el nombre aleatorio del usuario que pidió el informe cambia el ancho. En esa pasada otra sesión usaba la misma base de datos, así que también pudo ser eso. Reproducirlo primero con un nombre largo y fijo. Si la tabla no aguanta un nombre largo real, es un fallo del panel y se corrige allí, añadiendo antes al plan el archivo que haga falta; si solo depende del dato, se fija el dato en la prueba.

**Resultado (2026-12-29):** la causa es el nombre de quien pidió el informe, que no se partía: con 28 caracteres cabía y con 32 la tabla se salía 22 px en inglés y 33 en español. Es un fallo del panel, así que la columna ahora parte el nombre. La prueba usa nombres largos fijos y el caso más ancho: un informe propio de 30 días con «Descargar» y «Borrar», y otro pedido hace 40 segundos.

**Type:** bug  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Browser/ReportsLayoutTest.php` (modificar)
- `app/Modules/Admin/Filament/Resources/MonitoringReports/Tables/MonitoringReportsTable.php` (modificar)

**Acceptance Criteria:**

- [x] La causa queda reproducida y anotada en los resultados del plan, no supuesta.
- [x] La prueba usa datos fijos y pasa 5 veces seguidas.
- [x] Falla: no se sube el margen permitido (sigue siendo 0 px) ni se omite ningún caso.

**validateCommand:**

```bash
npm run build && for run in 1 2 3 4 5; do vendor/bin/pest --compact app/Modules/Admin/Tests/Browser/ReportsLayoutTest.php || exit 1; done
```

### TASK-004: Quitar Node del workflow de la suite normal

Quitar de `backend-code-quality-test.yml` los pasos «Setup Node.js» e «Install npm dependencies». El job conserva el nombre `backend-test`, que es una comprobación obligatoria de `main`.

**Type:** chore  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-002  
**Review:** claude

**writeScope:**

- `.github/workflows/backend-code-quality-test.yml` (modificar)

**Acceptance Criteria:**

- [x] El workflow no nombra Node ni npm y sigue ejecutando `composer test`.
- [x] Borde: el job se sigue llamando `backend-test`; con otro nombre, la protección de `main` esperaría una comprobación que nunca llega.

**validateCommand:**

```bash
ruby -ryaml -e 'job = YAML.load_file(".github/workflows/backend-code-quality-test.yml")["jobs"].fetch("backend-test"); abort "composer test" unless job["steps"].last["run"] == "composer test"' && ! grep -qiE 'node|npm' .github/workflows/backend-code-quality-test.yml
```

### TASK-005: Crear el workflow de las pruebas de navegador

Crear `backend-code-quality-browser.yml` con los mismos disparadores que los demás y solo permiso de lectura. Un job con matriz de 3 partes (`fail-fast: false`, límite de 20 minutos) prepara PHP 8.5, MySQL 8.4, Node 24, Composer, npm y `.env.testing`; instala Chromium con `npx --no-install playwright install --with-deps chromium`, que usa la versión de `package-lock.json`; compila y ejecuta `composer test:browser-run -- --shard=N/3`. La compilación necesita `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT` y `VITE_REVERB_SCHEME` con valores ficticios. Si una parte falla, sube `tests/Browser/Screenshots` con `actions/upload-artifact`. Un job final, `backend-browser`, resume las tres partes para poder exigir una sola comprobación.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-002  
**Review:** claude

**writeScope:**

- `.github/workflows/backend-code-quality-browser.yml` (crear)

**Acceptance Criteria:**

- [x] Las tres partes suman todas las pruebas de la suite `Browser`, sin repetir ninguna (referencia: 22 + 25 + 31 = 78).
- [x] Falla: si una parte falla o se cancela, `backend-browser` falla (usa `if: always()` y revisa `needs.*.result`), y la parte fallida guarda sus capturas en un artefacto con su número.
- [x] Borde: el archivo no usa `@latest` ni secretos; las variables de Reverb son valores de prueba escritos en el workflow.

**validateCommand:**

```bash
ruby -ryaml -e 'jobs = YAML.load_file(".github/workflows/backend-code-quality-browser.yml")["jobs"]; abort "backend-browser" unless jobs.key?("backend-browser")' && ! grep -qE '@latest|secrets\.' .github/workflows/backend-code-quality-browser.yml && grep -q VITE_REVERB_APP_KEY .github/workflows/backend-code-quality-browser.yml
```

### TASK-006: Actualizar los documentos de comandos y arquitectura

Explicar en `backend-commands.md` los scripts nuevos, por qué `composer test` ya no necesita Node, cómo repetir en local una parte del CI y el workflow nuevo en la tabla de la sección 4. En `backend.md` e `infrastructure.md`, explicar la suite `Browser` y el `<exclude>` que necesita un módulo con pruebas de navegador.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-004, TASK-005  
**Review:** claude

**writeScope:**

- `docs/development/backend-commands.md` (modificar)
- `docs/architecture/backend.md` (modificar)
- `docs/architecture/infrastructure.md` (modificar)

**Acceptance Criteria:**

- [x] Los tres documentos describen los dos workflows y los scripts tal como quedaron.
- [x] Borde: ninguno sigue diciendo que el CI no ejecuta las pruebas de navegador.

**validateCommand:**

```bash
grep -q 'backend-code-quality-browser.yml' docs/development/backend-commands.md && ! grep -q 'no CI workflow' docs/development/backend-commands.md && grep -q 'exclude-testsuite=Browser' docs/architecture/infrastructure.md
```

### TASK-007: Actualizar las guías de Boost

En `enforce-tests.blade.php`, la sección «Pest Browser» dice que no hay workflow de CI: describir la suite `Browser` y el workflow. En `laravel/core.blade.php`, añadir que un módulo con `Tests/Browser/` también necesita el `<exclude>`.

**Type:** docs  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-004, TASK-005  
**Review:** claude

**writeScope:**

- `.ai/guidelines/enforce-tests.blade.php` (modificar)
- `.ai/guidelines/laravel/core.blade.php` (modificar)

**Acceptance Criteria:**

- [x] Las dos guías explican qué hacer al añadir pruebas de navegador a un módulo.
- [x] Borde: no queda ninguna frase que niegue el workflow de CI.

**validateCommand:**

```bash
! grep -q 'or CI workflow are configured' .ai/guidelines/enforce-tests.blade.php && grep -q 'exclude' .ai/guidelines/laravel/core.blade.php
```

### TASK-008: Regenerar CLAUDE.md y AGENTS.md

Ejecutar `php artisan boost:update` y revisar el diff. Los bloques de Boost nunca se editan a mano. Si el comando cambia skills u otros archivos, no entran en esta tarea: se avisa al usuario antes de descartarlos.

**Type:** docs  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-007  
**Review:** claude

**writeScope:**

- `CLAUDE.md` (modificar)
- `AGENTS.md` (modificar)

**Acceptance Criteria:**

- [x] Los bloques de Boost de los dos archivos contienen los textos de TASK-007.
- [x] Borde: el diff solo toca esos bloques; las secciones propias de `CLAUDE.md` quedan igual.

**validateCommand:**

```bash
! grep -q 'or CI workflow are configured' CLAUDE.md AGENTS.md && php artisan test --compact tests/Feature/Agents
```

### TASK-009: Comprobación final

Pasar todas las comprobaciones sobre el conjunto y anotar los resultados y las casillas en el plan. `composer doctor` va el último. No lanzar pruebas en otra sesión a la vez: comparten la base `social-hub-testing` y se rompen entre ellas.

**Resultado (2026-12-29):** `composer test` pasa 4535 pruebas (las 4527 que había tras fusionar SOC-111 más las 8 de este plan) y `composer test:browser` las mismas 78 de antes. Rector, Pint y PHPStan pasan sin cambios, y `composer doctor` cierra el plan. Queda la parte de GitHub, en «Pull Request Checks».

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-003, TASK-006, TASK-008  
**Review:** claude

**writeScope:**

- `.ulpi/plans/soc-113-browser-tests-ci/soc-113-browser-tests-ci.md` (modificar)
- `.ulpi/plans/soc-113-browser-tests-ci/soc-113-browser-tests-ci.json` (modificar)

**Acceptance Criteria:**

- [x] `composer test` ejecuta las mismas pruebas que antes más las añadidas por este plan, y `composer test:browser` las mismas que antes.
- [x] Rector (caché, dry y apply), Pint y PHPStan pasan sin cambios pendientes.
- [x] Falla: cualquier prueba de navegador que falle se investiga; no se repite hasta que pase ni se omite.

**validateCommand:**

```bash
composer rector-clear-cache && composer rector-dry && composer rector && vendor/bin/pint --format agent && env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT composer phpstan && composer test && composer test:browser && composer doctor
```

## Failure Modes

- Un módulo nuevo olvida el `<exclude>` y la suite normal vuelve a pedir Node: lo detecta la prueba de TASK-001.
- Una prueba que en local pasa agota el tiempo en GitHub: el artefacto trae las capturas y se corrige la causa (ya pasó con las de anuncios en SOC-109).
- Las partes quedan desiguales al crecer la suite: se nota en la duración de cada job.
- Dos sesiones ejecutan pruebas a la vez en local y chocan en la base de datos: no es un fallo del código; se repite con una sola.
- Se cambia el nombre de un job obligatorio y los PR quedan bloqueados: TASK-004 lo comprueba.

## Ship Cut

TASK-001, TASK-002 y TASK-004 ya quitan Node de la suite normal. TASK-003 y TASK-005 añaden las pruebas de navegador al CI. TASK-006 a TASK-009 se ejecutan siempre.

## Test Coverage Map

| Zona | Dónde se comprueba |
| --- | --- |
| Suites y exclusiones | TASK-001 |
| Scripts de Composer | TASK-002 |
| Tabla de informes | TASK-003 |
| Workflows | TASK-004, TASK-005, CI del PR |
| Suite completa | TASK-009 |

## Pull Request Checks

Solo se pueden comprobar en GitHub, con el PR abierto:

- [ ] `backend-test` pasa sin Node y las tres partes de navegador pasan. Anotar cuánto tarda cada una.
- [ ] Comprobar el artefacto de capturas con un fallo provocado en un commit temporal del PR, que se quita antes de fusionar. Solo si el usuario lo aprueba.
- [ ] Con el workflow en verde, el usuario decide si añade `backend-browser` a las comprobaciones obligatorias de `main`.

## Execution Summary

9 tareas. Camino crítico: TASK-001 → TASK-002 → TASK-004 → TASK-007 → TASK-008 → TASK-009.

| Capa | Tareas |
| --- | --- |
| 1 | TASK-001, TASK-003 |
| 2 | TASK-002 |
| 3 | TASK-004, TASK-005 |
| 4 | TASK-006, TASK-007 |
| 5 | TASK-008 |
| 6 | TASK-009 |

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [
    "TASK-001"
  ],
  "TASK-003": [],
  "TASK-004": [
    "TASK-002"
  ],
  "TASK-005": [
    "TASK-002"
  ],
  "TASK-006": [
    "TASK-004",
    "TASK-005"
  ],
  "TASK-007": [
    "TASK-004",
    "TASK-005"
  ],
  "TASK-008": [
    "TASK-007"
  ],
  "TASK-009": [
    "TASK-003",
    "TASK-006",
    "TASK-008"
  ]
}
```
