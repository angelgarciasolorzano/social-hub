# Plan: SOC-110: Actualizar dependencias, excluir los correos de Pint y simplificar las rutas de pruebas

Issue: [SOC-110](https://linear.app/social-hub-ang/issue/SOC-110) · Modo: **EXPANSION** · Revisión por defecto: **claude** · Revisión del plan: v10

## Overview

Se actualizan las dependencias directas de Composer y npm por grupos pequeños, para saber qué paquete causa cada fallo. Además, Pint excluye la carpeta de correos completa, `tests/Pest.php` usa comodines y una prueba nueva avisa si un módulo queda fuera de `phpunit.xml`.

**Forma de trabajo:** Un solo PR en la rama soc-110-chore-update-backend-and-frontend-dependencies, dentro de gitbutler/workspace (sin cambiar de rama; el usuario hace los commits). Una tarea a la vez; al terminar se resume y se pausa. La suite completa y `composer doctor` corren únicamente en la última tarea.

## Scope Challenge

- Modo EXPANSION y revisión claude, elegidos por el usuario el 2026-12-23. La ampliación es la prueba de guardia de TASK-003.
- El usuario eligió mantener las suites por módulo en `phpunit.xml`, para conservar `--testsuite=<Módulo>`.
- TypeScript 7 y ESLint 10 quedan como excepciones: otras herramientas del proyecto aún no los admiten.
- Cada salto mayor viable de npm va en su propia tarea, para poder revertirlo solo.
- En Composer no hay saltos mayores: `composer update --dry-run` resolvió sin conflictos el 2026-12-23.

## Prerequisites

- La rama soc-110-chore-update-backend-and-frontend-dependencies aplicada en `gitbutler/workspace`.
- MySQL con la base de datos de pruebas y Chromium de Playwright instalados.
- Acceso a Packagist y npm.

## Non-Goals

- Cambios funcionales.
- TypeScript 7 y ESLint 10.
- Añadir o cambiar de paquetes. Quitar el binario de Rollup solo se hace si el usuario lo aprueba.
- Cambiar los workflows de CI.

## Contracts

- Procedimiento de Composer: leer las notas de versión, `composer update <paquetes> -W --no-scripts`, `composer bump <paquetes>` para subir las restricciones de `composer.json`, y `composer dump-autoload`, que publica los assets de Filament.
- Se usa `--no-scripts` porque `composer update` ejecuta `boost:update` y reescribiría `CLAUDE.md`, `AGENTS.md` y las skills en cada tarea. Eso se hace una sola vez, en TASK-022.
- Procedimiento de npm: `npm install <paquete>@^<versión>` (con `--save-dev` si corresponde), que cambia `package.json` y el lock. Nunca `@latest`. Se revisa que ningún paquete nuevo traiga scripts de instalación inesperados.
- Las versiones citadas son las del 2026-12-23; si hay una más nueva al ejecutar la tarea, se usa y se anota.
- Si una actualización obliga a cambiar código fuera de los archivos de la tarea, se avisa y se añade una tarea al plan; ninguna pasa de 3 archivos sin justificarlo.
- `composer validate` se ejecuta con `--no-check-publish`: el campo `script-descriptions` de `composer.json` da un error que solo importa al publicar un paquete, y ya existía.
- Las tareas que tocan PHP pasan Pint, Rector y PHPStan antes de cerrarse.

## Existing Code Leverage

- El grupo `browser` de `tests/Pest.php` ya usa los dos comodines.
- `tests/Feature/Console/ComposerSetupTest.php`: patrón de prueba sobre archivos de configuración.
- `tests/Feature/Agents/AgentSkillsTest.php`: revisa las skills que regenera Boost.
- Las pruebas de navegador de los módulos: detectan regresiones visuales y de JavaScript.

## Tasks

### TASK-001: Excluir en Pint la carpeta de correos

Cambiar las tres entradas de `notPath` por una expresión regular que excluye `UI/Views/email/` en cualquier módulo o submódulo (ampliado a petición del usuario el 2026-12-23) y corregir los dos textos que piden listar cada correo a mano: la regla «Pint also formats Blade views» y la sección `composer pint-dirty`.

**Type:** chore  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `pint.json` (modificar)
- `.ai/rules/app.md` (modificar)
- `docs/development/backend-commands.md` (modificar)

**Acceptance Criteria:**

- [ ] `pint.json` tiene una sola entrada en `notPath`, válida para la carpeta `email` de cualquier módulo, y `composer pint-ci` pasa.
- [ ] La regla y el documento dicen que un correo nuevo en esa carpeta queda excluido sin tocar `pint.json`.
- [ ] Borde: una vista temporal mal formateada dentro de `email/` de un módulo o submódulo no la marca Pint, y la misma vista en otra carpeta sí. Las dos se borran al terminar.

**validateCommand:**

```bash
python3 -c "import json; assert json.load(open('pint.json'))['notPath'] == ['#^app/Modules/.+/UI/Views/email/#']" && composer pint-ci && git diff --exit-code -- app/Modules/Admin/UI/Views/email
```

### TASK-002: Usar comodines en tests/Pest.php

Sustituir las 18 carpetas por `app/Modules/*/Tests` y `app/Modules/*/Modules/*/Tests`, conservando `'Feature'`. En el grupo `browser`, quitar `LoginBrowserTest.php`, `app/*/Tests/Browser` y `app/*/Modules/*/Tests/Browser`. Contar las pruebas con `--list-tests` justo antes y justo después del cambio.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `tests/Pest.php` (modificar)

**Acceptance Criteria:**

- [ ] El número de pruebas es igual antes y después, con y sin el grupo `browser` (referencia del 2026-12-23: 4331 y 58).
- [ ] `LoginBrowserTest` sigue en el grupo `browser`, y pasan pruebas de un módulo y de un submódulo que usan la base de datos.
- [ ] Borde: ninguna prueba de `Tests/Browser` aparece al excluir el grupo `browser`.

**validateCommand:**

```bash
vendor/bin/pest --group=browser --list-tests | grep -q LoginBrowserTest && ! vendor/bin/pest --exclude-group=browser --list-tests | grep -q 'Tests.Browser' && php artisan test --compact --exclude-group=browser app/Modules/Like/Tests app/Modules/User/Modules/AccountStatus/Tests
```

### TASK-003: Prueba de guardia para las suites de phpunit.xml

Crear una prueba que compare las carpetas `Tests/` de `app/Modules/*` y `app/Modules/*/Modules/*` con los `<directory>` de `phpunit.xml`. Sin ella, un módulo sin registrar no se ejecuta y nadie se entera. `tests/Feature` ya está registrada, así que no hace falta más conexión.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `tests/Feature/Console/TestSuiteRegistrationTest.php` (crear)

**Acceptance Criteria:**

- [ ] La prueba pasa con las 18 carpetas actuales.
- [ ] Falla y nombra la carpeta cuando un módulo con pruebas no está en `phpunit.xml`; se comprueba quitando una suite de forma temporal.
- [ ] Borde: también falla si `phpunit.xml` declara una carpeta que no existe.

**validateCommand:**

```bash
php artisan test --compact tests/Feature/Console/TestSuiteRegistrationTest.php
```

### TASK-004: Actualizar las guías de Boost y backend.md sobre las pruebas

Explicar que una carpeta nueva se registra solo en `phpunit.xml`: `tests/Pest.php` ya la cubre con comodines. `CLAUDE.md` y `AGENTS.md` se generan desde estas guías en TASK-022.

**Type:** docs  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-002  
**Review:** claude

**writeScope:**

- `.ai/guidelines/laravel/core.blade.php` (modificar)
- `.ai/guidelines/pest/core.blade.php` (modificar)
- `docs/architecture/backend.md` (modificar)

**Acceptance Criteria:**

- [ ] Ninguno de los tres pide registrar carpetas en `tests/Pest.php`.
- [ ] Los tres siguen pidiendo registrar la suite en `phpunit.xml`.
- [ ] Borde: se conservan las menciones a `tests/Pest.php` como lugar de los helpers y del grupo `browser`.

**validateCommand:**

```bash
grep -q 'phpunit.xml' .ai/guidelines/laravel/core.blade.php && grep -q 'phpunit.xml' .ai/guidelines/pest/core.blade.php && ! grep -nE 'phpunit.xml`(/| and | \+ )`?tests/Pest.php' .ai/guidelines/pest/core.blade.php docs/architecture/backend.md
```

### TASK-005: Actualizar infrastructure.md y la skill del proyecto

El mismo cambio en los otros dos textos que piden el doble registro. `docs/architecture/modules/user.md` no cambia: lo que dice sigue siendo cierto.

**Type:** docs  
**Effort:** XS  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-002  
**Review:** claude

**writeScope:**

- `docs/architecture/infrastructure.md` (modificar)
- `.claude/skills/social-hub-conventions/SKILL.md` (modificar)

**Acceptance Criteria:**

- [ ] Los dos piden registrar la carpeta solo en `phpunit.xml` y mencionan la prueba de guardia de TASK-003.
- [ ] Borde: `SKILL.md` sigue siendo el archivo original y los enlaces de las otras carpetas de agentes se resuelven.

**validateCommand:**

```bash
! grep -nE 'phpunit.xml` (and|\+) `tests/Pest.php' docs/architecture/infrastructure.md .claude/skills/social-hub-conventions/SKILL.md && test -f .agents/skills/social-hub-conventions/SKILL.md && php artisan test --compact tests/Feature/Agents/AgentSkillsTest.php
```

### TASK-006: Composer: Laravel e Inertia

Actualizar `laravel/framework` (13.49), `inertiajs/inertia-laravel` (3.8), `laravel/wayfinder` (0.1.23) y `laravel/tinker` (3.2). Procedimiento común de Composer: ver Contracts.

**Type:** chore  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas de los cuatro paquetes.
- [ ] Wayfinder regenera los helpers y `npm run types` pasa.
- [ ] Borde: las pruebas de autenticación, inicio y middleware pasan; si una falla por un cambio de versión, se lee su nota de versión antes de corregir.

**validateCommand:**

```bash
composer validate --no-check-publish && php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction && npm run types && php artisan test --compact --exclude-group=browser app/Modules/Auth app/Modules/Home/Tests tests/Feature/Http tests/Feature/Exceptions
```

### TASK-007: Composer: Filament y componentes del panel

Actualizar `filament/filament` y su plugin de MediaLibrary (5.12.7), `bezhansalleh/filament-language-switch` (5.1), `anousss007/blatui` (1.39) y `mallardduck/blade-lucide-icons` (2.0.68). Procedimiento común de Composer: ver Contracts.

**Type:** chore  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006, TASK-024, TASK-025, TASK-026, TASK-027  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas y pasan las pruebas de `Filament`, `Monitoring` y `Translations` del panel.
- [ ] Pasan las pruebas de navegador del panel, que detectan cambios de diseño.
- [ ] Borde: el aviso ignorado de `openspout` se conserva mientras Filament siga pidiendo la versión 4, y se quita si ya no hace falta.

**validateCommand:**

```bash
composer validate --no-check-publish && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Filament app/Modules/Admin/Tests/Monitoring app/Modules/Admin/Tests/Translations && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Admin/Tests/Browser
```

### TASK-008: Composer: paquetes de Spatie

Actualizar activitylog (5.1.8), backup (10.6), data (4.24), health (1.43), medialibrary (11.25.2), permission (8.6), schedule-monitor (4.3.5) y translatable (6.15.2). `permission` sube tres versiones menores: revisar sus notas y si trae migraciones o configuración nueva. Procedimiento común de Composer: ver Contracts.

**Type:** chore  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-007  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas de los ocho paquetes.
- [ ] Pasan las pruebas de permisos, copias de seguridad, actividad, medios y anuncios.
- [ ] Borde: si un paquete trae una migración o configuración nueva, se avisa antes de publicarla y va en una tarea aparte.

**validateCommand:**

```bash
composer validate --no-check-publish && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Backups app/Modules/Admin/Tests/Policies app/Modules/Admin/Tests/Services app/Modules/Admin/Tests/Commands app/Modules/Admin/Tests/Monitoring app/Modules/ActivityLog/Tests app/Modules/Announcement/Tests app/Modules/Post/Tests tests/Feature/MediaLibrary
```

### TASK-009: Composer: validación y detección de dispositivos

Actualizar `sandermuller/laravel-fluent-validation` (1.34 → 1.58, el salto más grande del backend) y `matomo/device-detector` (6.6). Procedimiento común de Composer: ver Contracts.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-008  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas de los dos paquetes.
- [ ] Pasan las pruebas de los módulos con formularios y de dispositivos de confianza.
- [ ] Borde: los datos inválidos siguen dando los mismos errores y mensajes en inglés y español.

**validateCommand:**

```bash
composer validate --no-check-publish && php artisan test --compact --exclude-group=browser app/Modules/Auth app/Modules/User app/Modules/Comment/Tests app/Modules/Post/Tests app/Modules/Friendship/Tests app/Modules/Announcement/Tests
```

### TASK-010: Composer: Pest y herramientas de pruebas

Actualizar `pestphp/pest` (5.5) con sus plugins browser y type-coverage, `nunomaduro/collision` (8.10) y `laravel/pao` (1.1.7). Arrastra PHPUnit 13.4 y paratest 7.29. Procedimiento común de Composer: ver Contracts.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-009  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas y `--list-tests` da el mismo número que antes de la tarea.
- [ ] Una carpeta pasa en paralelo con las opciones de `composer test`, y `LoginBrowserTest` pasa en el navegador.
- [ ] Borde: los comodines de `tests/Pest.php` siguen aplicando `RefreshDatabase` con la versión nueva.

**validateCommand:**

```bash
composer validate --no-check-publish && php artisan test --compact --exclude-group=browser app/Modules/Like/Tests app/Modules/User/Modules/AccountStatus/Tests && LARAVEL_PARALLEL_TESTING=1 php -d memory_limit=2G vendor/bin/pest --parallel --max-processes=5 --exclude-group=browser app/Modules/Like/Tests && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Auth/Modules/Login/Tests/Browser
```

### TASK-011: Composer: PHPStan y Rector

Actualizar larastan (3.16), extension-installer, deprecation-rules, strict-rules (2.1), disallowed-calls, `tomasvotruba/type-coverage` (2.5), `driftingly/rector-laravel` (2.7) y los plugins de Pest para PHPStan y Rector. Arrastra PHPStan 2.4 y Rector 2.9, que pueden marcar código nuevo. Procedimiento común de Composer: ver Contracts. Desde TASK-010 ya están instalados PHPStan 2.4 y type-coverage 2.5: PHPStan marca tres `foreach` sobre un valor que puede ser nulo en `TrustedDeviceIndexController`, `type_coverage.declare` de `phpstan.neon` ya no tiene efecto, y Rector 2.6 falla hasta subir a la 2.9. Son cinco archivos porque las herramientas nuevas no arrancan sin esos ajustes. Si las correcciones pasan de esos dos archivos, se dejan en una tarea nueva y se avisa: no se ocultan con `ignoreErrors` ni un baseline.

**Type:** chore  
**Effort:** L  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-010  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)
- `phpstan.neon` (modificar)
- `rector.php` (modificar)
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php` (modificar)

**Acceptance Criteria:**

- [ ] `composer.json` exige las versiones instaladas de los nueve paquetes.
- [ ] PHPStan y Rector se ejecutan sin avisos de configuración; lo que marcan en el código queda repartido en TASK-029 a TASK-036.
- [ ] Borde: si aparecen errores nuevos, se corrigen en el código y no se bajan el nivel ni la cobertura de tipos.

**validateCommand:**

```bash
composer validate --no-check-publish && composer phpstan-clear-cache && env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT composer phpstan && composer rector-clear-cache && composer rector-dry
```

### TASK-012: Composer: resto de herramientas y cierre del lock

Actualizar Pint (1.33), ide-helper (3.8), debugbar, Boost (2.11), Doctor, Pail, Sail, phpcpd y sloppy; después, `composer update --no-scripts` completo para las dependencias indirectas y `composer bump`. Esto resuelve también el aviso de seguridad de `spomky-labs/pki-framework` (corregido en 1.6.5). Al final, `composer ide-helper` y Pint.

**Type:** chore  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035, TASK-036  
**Review:** claude

**writeScope:**

- `composer.json` (modificar)
- `composer.lock` (modificar)

**Acceptance Criteria:**

- [ ] `composer outdated --direct` queda vacío, o cada excepción queda anotada con su motivo.
- [ ] `composer audit` no muestra avisos activos y `composer bump --dry-run` no propone cambios.
- [ ] Borde: si Pint 1.33 cambia el formato de archivos existentes, esos cambios van en una tarea nueva y ninguna vista de correo cambia.

**validateCommand:**

```bash
composer validate --no-check-publish && composer outdated --direct --strict && composer audit && composer bump --dry-run && composer pint-ci && env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT composer phpstan
```

### TASK-013: npm: React, Inertia, Vite y Tailwind

Actualizar react y react-dom (19.3) con sus tipos, `@inertiajs/react` y `@inertiajs/vite` (3.12), vite (8.4), `@vitejs/plugin-react`, laravel-vite-plugin, `@laravel/vite-plugin-wayfinder`, tailwindcss y `@tailwindcss/vite` (4.3.5). Procedimiento común de npm: ver Contracts.

**Type:** chore  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P0  
**Depends on:** ninguna  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] Los rangos de `package.json` parten de las versiones instaladas.
- [ ] Formato, lint, tipos, `build` y `build:ssr` pasan.
- [ ] Borde: el inicio de sesión y el feed funcionan en el navegador sin errores de JavaScript.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr && vendor/bin/pest --compact --group=browser app/Modules/Auth/Modules/Login/Tests/Browser app/Modules/Post/Tests/Browser
```

### TASK-014: npm: componentes de interfaz y tiempo real

Actualizar los paquetes de Radix, `@base-ui/react` (1.10), lucide-react (1.96), recharts, react-dropzone, input-otp, tailwind-merge, dayjs, zustand, svgl-react, react-table (9.3), react-virtual, laravel-echo y `@laravel/echo-react` (2.6), Alpine y `@floating-ui/dom`. Procedimiento común de npm: ver Contracts.

**Type:** chore  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-013  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] Los rangos de `package.json` parten de las versiones instaladas y pasan formato, lint, tipos y `build`.
- [ ] Pasan las pruebas de navegador de amistades, notificaciones, anuncios y 2FA (diálogos, menús, avisos en tiempo real y código OTP).
- [ ] Borde: ningún icono de `lucide-react` usado en el código desaparece ni cambia de nombre; `npm run types` lo comprueba.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Friendship/Tests/Browser app/Modules/Notification/Tests/Browser app/Modules/Announcement/Tests/Browser app/Modules/User/Modules/TwoFactor/Tests/Browser
```

### TASK-015: npm: herramientas y cierre de las menores

Actualizar typescript-eslint, plugins menores de ESLint, prettier (3.10), globals, `@types/node`, concurrently, playwright (1.65.2: la 1.66 se cierra al arrancar con el plugin de Pest 5.3.0; excepción hasta que publiquen pestphp/pest-plugin-browser#350), las devtools menores de TanStack, shadcn (4.24.1, ya revisada en `agent-skills.md`) y los binarios opcionales de Tailwind y Lightning CSS para Linux; después, `npm update` para las indirectas. Procedimiento común de npm: ver Contracts. Playwright nuevo exige `npx playwright install chromium`.

**Type:** chore  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-014  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] En `npm outdated` solo quedan los saltos mayores y Playwright 1.66.
- [ ] Pasan formato, lint, tipos y `build`, y las pruebas de navegador arrancan con el Chromium nuevo.
- [ ] Borde: si Prettier 3.10 cambia el formato de archivos existentes, esos cambios van en una tarea nueva, sin mezclar otros.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Auth/Modules/Login/Tests/Browser
```

### TASK-016: npm mayor: motion 15

Subir `motion` de 13 a 15 leyendo las notas de la 14 y la 15. Lo usan `GradientText.tsx`, `ShinyText.tsx` y `Landing.tsx`, desde `motion/react`. Si no es viable, se revierte y queda como excepción justificada.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Depends on:** TASK-015  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] `package.json` pide `motion` 15, y pasan tipos, lint y `build`.
- [ ] Las animaciones de la portada se ven igual en el navegador, sin errores en la consola.
- [ ] Borde: `build:ssr` pasa, porque la portada también se puede renderizar en el servidor.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr
```

### TASK-017: npm mayor: TanStack Hotkeys 1

Subir juntos `@tanstack/react-hotkeys` (1.1) y sus devtools (1.0). Los usan los atajos de amigos y de dispositivos de confianza, y `app.tsx`. Si no es viable, se revierte y queda como excepción justificada.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Depends on:** TASK-016  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] `package.json` pide la versión 1 de los dos paquetes, y pasan tipos, lint y `build`.
- [ ] Los atajos de amigos y de dispositivos de confianza funcionan en el navegador, con las mismas etiquetas de teclas.
- [ ] Borde: los atajos no se activan al escribir en un campo de texto.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Friendship/Tests/Browser
```

### TASK-018: npm mayor: @stylistic/eslint-plugin 6

Subir el plugin a la 6, que admite ESLint 9. El proyecto solo usa `lines-between-class-members`. Si no es viable, se revierte y queda como excepción justificada.

**Type:** chore  
**Effort:** XS  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Depends on:** TASK-017  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] `package.json` pide la versión 6 y `npm run lint:check` pasa.
- [ ] Borde: la regla sigue activa; una clase temporal sin línea en blanco entre sus miembros falla.

**validateCommand:**

```bash
npm run lint:check && npm run types
```

### TASK-019: npm mayor: prettier-plugin-sort-imports 7

Subir `@trivago/prettier-plugin-sort-imports` a la 7. Puede cambiar el orden de los imports en muchos archivos. Si no es viable, se revierte y queda como excepción justificada.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P3  
**Depends on:** TASK-018  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] `package.json` pide la versión 7 y `npm run format:check` pasa.
- [ ] El plugin sigue ordenando: un archivo temporal con imports desordenados falla.
- [ ] Borde: si cambia el orden en archivos existentes, se avisa cuántos son y se decide con el usuario antes de reformatearlos.

**validateCommand:**

```bash
npm run format:check && npm run lint:check
```

### TASK-020: npm mayor: @rolldown/plugin-babel 0.3

Subir el plugin que ejecuta React Compiler en `vite.config.ts`. Pide Node 22.12 o posterior; el CI usa la 22. Si no es viable, se revierte y queda como excepción justificada.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P2  
**Depends on:** TASK-019  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] `package.json` pide la versión 0.3, y pasan `build` y `build:ssr`.
- [ ] Borde: React Compiler sigue activo: el resultado del build contiene su runtime de memoización, igual que antes.

**validateCommand:**

```bash
npm run types && npm run build:ssr && vendor/bin/pest --compact --group=browser app/Modules/Auth/Modules/Login/Tests/Browser
```

### TASK-021: npm mayor: binario de Rollup para Linux

`@rollup/rollup-linux-x64-gnu` está fijo en 4.9.5, pero `package-lock.json` no contiene `rollup`: Vite 8 usa Rolldown. Confirmar que nada lo necesita y proponer al usuario quitarlo; si prefiere conservarlo, subirlo a la 5.2.1. No se quita sin su aprobación.

**Type:** chore  
**Effort:** XS  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P3  
**Depends on:** TASK-020  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)

**Acceptance Criteria:**

- [ ] El usuario decidió entre quitarlo o subirlo, y `package.json` y el lock reflejan la decisión.
- [ ] Borde: el lock conserva los binarios de Rolldown, Tailwind y Lightning CSS para Linux, que el CI necesita.

**validateCommand:**

```bash
! grep -q '"node_modules/rollup"' package-lock.json && grep -q 'rolldown/binding-linux-x64-gnu' package-lock.json && npm run build
```

### TASK-022: Actualizar versiones en las guías y regenerar CLAUDE.md y AGENTS.md

Cambiar en `foundation.blade.php` las versiones instaladas y ejecutar `php artisan boost:update`, que genera los bloques de `CLAUDE.md` y `AGENTS.md`. Boost 2.11 puede actualizar también sus skills en las carpetas de agentes: es salida generada que no se puede separar del comando, por eso la tarea admite hasta 30 archivos. Si son más, se avisa y se divide por carpeta.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** TASK-004, TASK-005, TASK-012  
**Review:** claude

**writeScope:**

- `.ai/guidelines/foundation.blade.php` (modificar)
- `CLAUDE.md` (modificar)
- `AGENTS.md` (modificar)

**Acceptance Criteria:**

- [ ] Las versiones de los tres archivos coinciden con `composer show`, y las reglas de pruebas de TASK-004 aparecen en `CLAUDE.md` y `AGENTS.md`.
- [ ] El texto de `CLAUDE.md` anterior al bloque de Boost no cambia.
- [ ] Borde: se lee el diff de cada skill regenerada y `AgentSkillsTest` pasa; si Boost añade una skill, no se acepta sin revisarla.

**validateCommand:**

```bash
grep -q 'filament/filament` v5.12.7' CLAUDE.md && grep -q 'filament/filament` v5.12.7' AGENTS.md && php artisan test --compact tests/Feature/Agents/AgentSkillsTest.php
```

### TASK-023: Comprobación final del plan

Instalar desde cero en una copia temporal con `composer install` y `npm ci`, y pasar en secuencia todos los gates, el grupo `browser`, la suite completa y, al final, `composer doctor`. Preparar en el chat el resumen para la PR y Linear, con las excepciones: TypeScript 7 (`typescript-eslint` exige `<6.1.0`; en la TASK-023 se subió a la 6.0.3) y ESLint 10 (`eslint-plugin-react` y `eslint-plugin-import` llegan hasta la 9).

**Type:** test  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-003, TASK-021, TASK-022, TASK-028, TASK-037, TASK-038  
**Review:** claude

**writeScope:**

- ninguno (solo comprobaciones)

**Acceptance Criteria:**

- [ ] `composer install` y `npm ci` funcionan desde cero, y `npm outdated` solo muestra excepciones justificadas.
- [ ] Pasan todos los gates, `composer test:browser` y `composer test`; el número de pruebas solo crece por TASK-003.
- [ ] Borde: si algo falla, se corrige y se repiten la suite y el doctor; `composer doctor` es siempre la última comprobación.

**validateCommand:**

```bash
composer validate --no-check-publish && composer pint-ci && composer rector-clear-cache && composer rector-dry && env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT composer phpstan && npm run format:check && npm run lint:check && npm run types && npm run build:ssr && composer test:browser && composer test && composer doctor
```

### TASK-024: RateLimiter: cambiar hit() por increment()

Laravel 13.49 marca `RateLimiter::hit()` como obsoleto. `increment()` recibe los mismos argumentos y `hit()` ya lo llamaba por dentro. Añadida el 2026-12-23: TASK-006 hizo que PHPStan marcara 20 puntos en 11 archivos.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Concerns/ConfirmsCurrentPassword.php` (modificar)
- `app/Modules/Admin/Services/BackupManagementService.php` (modificar)
- `app/Modules/Comment/Props/CommentThreadProps.php` (modificar)

**Acceptance Criteria:**

- [ ] Ninguno de los tres usa `hit()` y conservan su clave y su tiempo de espera.
- [ ] Borde: tras superar el límite de intentos, la acción sigue bloqueada.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Filament/Concerns/ConfirmsCurrentPassword.php app/Modules/Admin/Services/BackupManagementService.php app/Modules/Comment/Props/CommentThreadProps.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Filament/Concerns app/Modules/Admin/Tests/Backups app/Modules/Comment/Tests
```

### TASK-025: Login, contraseña y migración de medios

Cambiar `hit()` por `increment()` en el login, `nullableTimestamps()` por `timestamps()` en la migración (crea las mismas columnas) y precisar el tipo de retorno de `PasswordController`. Añadida el 2026-12-23: TASK-006 hizo que PHPStan marcara 20 puntos en 11 archivos.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Auth/Modules/Login/Requests/LoginRequest.php` (modificar)
- `app/Modules/Auth/Modules/Password/Controllers/PasswordController.php` (modificar)
- `database/migrations/2025_09_26_155957_create_media_table.php` (modificar)

**Acceptance Criteria:**

- [ ] Los tres quedan sin avisos y la tabla `media` conserva `created_at` y `updated_at` como nulos permitidos.
- [ ] Borde: el login sigue bloqueado tras demasiados intentos fallidos.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Auth/Modules/Login/Requests/LoginRequest.php app/Modules/Auth/Modules/Password/Controllers/PasswordController.php database/migrations/2025_09_26_155957_create_media_table.php && php artisan test --compact --exclude-group=browser app/Modules/Auth/Modules/Login/Tests app/Modules/Auth/Modules/Password/Tests tests/Feature/MediaLibrary
```

### TASK-026: Tipo de retorno en dispositivos, comentarios y usuarios

Inertia 3.4 devuelve `Illuminate\Http\RedirectResponse` en `back()`; los métodos deben declarar ese tipo y no el de Symfony. Añadida el 2026-12-23: TASK-006 hizo que PHPStan marcara 20 puntos en 11 archivos.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php` (modificar)
- `app/Modules/Comment/Controllers/CommentController.php` (modificar)
- `app/Modules/User/Controllers/UserController.php` (modificar)

**Acceptance Criteria:**

- [ ] Los métodos marcados declaran el tipo de Illuminate y no queda el import de Symfony si nadie lo usa.
- [ ] Borde: las respuestas de cada acción no cambian.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php app/Modules/Comment/Controllers/CommentController.php app/Modules/User/Controllers/UserController.php && php artisan test --compact --exclude-group=browser app/Modules/Auth/Modules/TrustedDevice/Tests app/Modules/Comment/Tests app/Modules/User/Tests
```

### TASK-027: Tipo de retorno en ajustes de cuenta y 2FA

El mismo cambio en los dos controladores restantes. Al terminar, PHPStan vuelve a pasar en todo el proyecto. Añadida el 2026-12-23: TASK-006 hizo que PHPStan marcara 20 puntos en 11 archivos.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-006  
**Review:** claude

**writeScope:**

- `app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php` (modificar)
- `app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php` (modificar)

**Acceptance Criteria:**

- [ ] Los métodos marcados declaran el tipo de Illuminate y `composer phpstan` termina con 0 cuando están hechas las cuatro correcciones.
- [ ] Borde: los errores de validación y de código 2FA siguen volviendo a la página anterior.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php && php artisan test --compact --exclude-group=browser app/Modules/User/Modules/AccountSettings/Tests app/Modules/User/Modules/TwoFactor/Tests
```

### TASK-028: Investigar los bloqueos de las pruebas de navegador

Añadida el 2026-12-23. En ejecuciones completas del grupo `browser`, alguna prueba de páginas React agota los 5 segundos, cada vez una distinta; con un límite de 20 segundos pasan todas, pero algunas tardan entre 12 y 40. Se vio por primera vez en TASK-007, antes de actualizar Pest. Quitar la fuente externa de `app.blade.php` no lo eliminó. Pista (TASK-014): el servidor de pruebas registra una petición sin sesión a una ruta del panel mientras se ejecutan pruebas de otras páginas; puede venir de una página que dejó abierta una prueba anterior y ocupar el servidor. Los archivos pasan siempre cuando se ejecutan solos. **Causa encontrada:** el plugin cierra las páginas de cada prueba solo en `tests/`, no en `app/Modules`; se corrige con un `afterEach` en `tests/Pest.php` (y una línea en `docs/architecture/backend.md`). Plan original: repetir la medición con Playwright 1.65.2 y buscar la causa antes de tocar el límite de tiempo.

**Type:** bug  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-010, TASK-015  
**Review:** claude

**writeScope:**

- `tests/Pest.php` (modificar)

**Acceptance Criteria:**

- [ ] Se conoce la causa, o queda descrita con las mediciones que descartan las demás.
- [ ] El grupo `browser` completo pasa tres veces seguidas.
- [ ] Borde: si la solución es subir el límite, se justifica con datos y no oculta un bloqueo real; si hay que tocar otro archivo, se avisa antes.

**validateCommand:**

```bash
npm run build && vendor/bin/pest --compact --group=browser
```

### TASK-029: Aplicar Rector 2.9

Añadida el 2026-12-23. Rector 2.9 cambia 30 archivos: une `@return` y `@phpstan-return` en 22 factories y quita `authorize()` de 8 requests donde solo devolvía `true`, que es lo que Laravel hace por defecto. Son 30 archivos porque `composer rector` los cambia de una sola pasada.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/ActivityLog/Database/Factories/ActivityLogFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/AdminInvitationFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/FailedJobFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/HealthCheckDailySummaryFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/MonitoringIncidentEventFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/MonitoringIncidentFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/MonitoringReportFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/MonitoringTargetFactory.php` (modificar)
- `app/Modules/Admin/Database/Factories/RoleFactory.php` (modificar)
- `app/Modules/Announcement/Database/Factories/AnnouncementClickFactory.php` (modificar)
- `app/Modules/Announcement/Database/Factories/AnnouncementDismissalFactory.php` (modificar)
- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php` (modificar)
- `app/Modules/Announcement/Database/Factories/AnnouncementReviewFactory.php` (modificar)
- `app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php` (modificar)
- `app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php` (modificar)
- `app/Modules/Auth/Modules/Login/Requests/LoginRequest.php` (modificar)
- `app/Modules/Auth/Modules/Password/Requests/PasswordNewRequest.php` (modificar)
- `app/Modules/Auth/Modules/Password/Requests/PasswordRequest.php` (modificar)
- `app/Modules/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php` (modificar)
- `app/Modules/Auth/Modules/Register/Requests/RegisterRequest.php` (modificar)
- `app/Modules/Comment/Database/Factories/CommentFactory.php` (modificar)
- `app/Modules/Comment/Requests/CommentUpdateRequest.php` (modificar)
- `app/Modules/Friendship/Database/Factories/FriendRequestDeclineFactory.php` (modificar)
- `app/Modules/Friendship/Database/Factories/FriendshipFactory.php` (modificar)
- `app/Modules/Friendship/Requests/FriendshipIndexRequest.php` (modificar)
- `app/Modules/Friendship/Requests/FriendshipSearchRequest.php` (modificar)
- `app/Modules/Like/Database/Factories/LikeFactory.php` (modificar)
- `app/Modules/Post/Database/Factories/PostFactory.php` (modificar)
- `app/Modules/User/Database/Factories/AccountStatusChangeFactory.php` (modificar)
- `app/Modules/User/Database/Factories/UserFactory.php` (modificar)

**Acceptance Criteria:**

- [ ] Rector no deja cambios pendientes con la caché limpia.
- [ ] Pasan las pruebas de los módulos afectados.
- [ ] Borde: ninguna request que comprobaba algo en `authorize()` lo pierde.

**validateCommand:**

```bash
composer rector-clear-cache && env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT vendor/bin/rector process --dry-run && php artisan test --compact --exclude-group=browser app/Modules/Auth app/Modules/Comment/Tests app/Modules/Friendship/Tests app/Modules/Post/Tests
```

### TASK-030: Copias de seguridad y guía de comandos

Comparar `available` con un booleano en `BackupsTable`. Quitar de `backend-commands.md` la cobertura de `declare`, que ahora comprueba Rector, y la regla de nombres que ya no existe. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Filament/Pages/Backups/Tables/BackupsTable.php` (modificar)
- `docs/development/backend-commands.md` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Filament/Pages/Backups/Tables/BackupsTable.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Filament/Pages/Backups
```

### TASK-031: Tipos de factories en pruebas del panel

Usar el tipo de la factory concreta en lugar de `Factory<Modelo>`. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Database/AdminUserSeederRandomAdminsTest.php` (modificar)
- `app/Modules/Admin/Tests/Database/AdminUserSeederTest.php` (modificar)
- `app/Modules/Admin/Tests/Models/AdminInvitationTest.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Tests/Database/AdminUserSeederRandomAdminsTest.php app/Modules/Admin/Tests/Database/AdminUserSeederTest.php app/Modules/Admin/Tests/Models/AdminInvitationTest.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Database app/Modules/Admin/Tests/Models
```

### TASK-032: Tipos de factories en seeders

Usar el tipo de la factory concreta en lugar de `Factory<Modelo>`. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php` (modificar)
- `app/Modules/Comment/Database/Seeders/CommentSeeder.php` (modificar)
- `app/Modules/User/Database/Seeders/AccountStatusSeeder.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php app/Modules/Comment/Database/Seeders/CommentSeeder.php app/Modules/User/Database/Seeders/AccountStatusSeeder.php && php artisan test --compact --exclude-group=browser app/Modules/Auth/Modules/TrustedDevice/Tests app/Modules/Comment/Tests app/Modules/User
```

### TASK-033: Tipos en pruebas de publicaciones, roles y tareas

Usar el tipo de la factory concreta y describir los atributos que reciben `fill()` y `forceFill()`. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Post/Tests/Factories/PostFactoryTest.php` (modificar)
- `app/Modules/Admin/Tests/Models/UserRoleTest.php` (modificar)
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Post/Tests/Factories/PostFactoryTest.php app/Modules/Admin/Tests/Models/UserRoleTest.php app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php && php artisan test --compact --exclude-group=browser app/Modules/Post/Tests/Factories app/Modules/Admin/Tests/Models app/Modules/Admin/Tests/Services/ScheduledTaskRunSlotsTest.php
```

### TASK-034: Tipos de los índices en pruebas de migraciones

Quitar el `@var` de `Schema::getIndexes()`, que ya tiene un tipo más preciso. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Database/HealthHistoryIndexMigrationTest.php` (modificar)
- `app/Modules/Admin/Tests/Database/MonitoringIncidentsMigrationTest.php` (modificar)
- `app/Modules/Admin/Tests/Models/MonitoringReportTest.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Tests/Database/HealthHistoryIndexMigrationTest.php app/Modules/Admin/Tests/Database/MonitoringIncidentsMigrationTest.php app/Modules/Admin/Tests/Models/MonitoringReportTest.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Database app/Modules/Admin/Tests/Models
```

### TASK-035: Atributos de tareas programadas (1)

Describir los atributos que recibe `forceFill()` en las tareas programadas de prueba. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php` (modificar)
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php` (modificar)
- `app/Modules/Admin/Tests/Monitoring/ScheduledTasksCheckTest.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTaskTest.php app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php app/Modules/Admin/Tests/Monitoring/ScheduledTasksCheckTest.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Filament/Pages/ScheduledTasks app/Modules/Admin/Tests/Filament/Widgets app/Modules/Admin/Tests/Monitoring
```

### TASK-036: Atributos de tareas programadas (2)

Describir los atributos que recibe `forceFill()` en las tareas programadas de prueba. Con esta y las anteriores, PHPStan pasa en todo el proyecto. Añadida el 2026-12-23: lo marca PHPStan 2.4 con larastan 3.16.

**Type:** refactor  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-011  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/Tests/Services/MonitoringNavigationCountsTest.php` (modificar)
- `app/Modules/Admin/Tests/Services/MonitoringStateReaderTest.php` (modificar)
- `app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php` (modificar)

**Acceptance Criteria:**

- [ ] PHPStan no marca los archivos de la tarea.
- [ ] Borde: se corrige el tipo; no se usa `ignoreErrors`, `@phpstan-ignore` ni un baseline.

**validateCommand:**

```bash
vendor/bin/phpstan analyse --memory-limit=2G --no-progress app/Modules/Admin/Tests/Services/MonitoringNavigationCountsTest.php app/Modules/Admin/Tests/Services/MonitoringStateReaderTest.php app/Modules/Admin/Tests/Services/ScheduledTaskMonitorTest.php && php artisan test --compact --exclude-group=browser app/Modules/Admin/Tests/Services
```

### TASK-037: Aplicar el formato de Pint 1.33 a tres vistas

Añadida el 2026-12-23. Pint 1.33 ya reconoce la hoja de estilos de Tailwind v4 y reordena las clases de estas vistas; hasta entonces `composer pint-ci` falla.

**Type:** style  
**Effort:** XS  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-012  
**Review:** claude

**writeScope:**

- `app/Modules/Admin/UI/Views/invitations/accept-admin-invitation.blade.php` (modificar)
- `resources/views/components/ui/input.blade.php` (modificar)
- `resources/views/layouts/blatui-livewire.blade.php` (modificar)

**Acceptance Criteria:**

- [ ] `composer pint-ci` termina con 0.
- [ ] Pasan las pruebas de invitaciones.
- [ ] Borde: cada vista conserva exactamente las mismas clases, solo en otro orden, y ninguna vista de correo cambia.

**validateCommand:**

```bash
composer pint-ci && php artisan test --compact --exclude-group=browser --filter=Invitation app/Modules/Admin/Tests
```

### TASK-038: Usar el paquete `cn` de shadcn

Añadida el 2026-12-23 a petición del usuario (shadcn, septiembre de 2026: https://ui.shadcn.com/docs/changelog/2026-09-cn). Instalar `cn` (^0.5.2), quitar `clsx` y `tailwind-merge` de `package.json` y dejar `utils.ts` como `export { cn } from "cn"`. El cambio se hace a mano, sin `shadcn@latest migrate cn`. Los componentes siguen importando desde `@/shared/lib`: no se tocan. Actualizar `frontend.md`. Archivos: `package.json`, `package-lock.json`, `utils.ts` y `frontend.md`.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-015  
**Review:** claude

**writeScope:**

- `package.json` (modificar)
- `package-lock.json` (modificar)
- `resources/js/shared/lib/utils.ts` (modificar)
- `docs/architecture/frontend.md` (modificar)

**Acceptance Criteria:**

- [ ] Ningún archivo de `resources/js` importa `clsx` ni `tailwind-merge`, y los componentes que usan `cn` no cambian.
- [ ] Pasan formato, lint, tipos, `build` y las pruebas de navegador de inicio de sesión y anuncios.
- [ ] Borde: sobre las clases del proyecto, `cn` da el mismo resultado que `tailwind-merge` 3.7.0; las diferencias con la 3.7.3 (`truncate`, `sr-only`) quedan anotadas en el resumen del PR.

**validateCommand:**

```bash
npm run format:check && npm run lint:check && npm run types && npm run build && vendor/bin/pest --compact --group=browser app/Modules/Auth/Modules/Login/Tests/Browser app/Modules/Announcement/Tests/Browser
```

## Failure Modes

- PHPStan 2.4 o Rector 2.9 marcan mucho código: TASK-011 se detiene y las correcciones van en tareas nuevas.
- Pint, Prettier o el orden de imports reformatean muchos archivos: el formato va aparte, para que el diff de dependencias sea legible.
- Un paquete rompe una prueba: se fija la versión anterior de ese paquete y se anota como excepción.
- Un `npm install` en macOS pierde binarios de Linux del lock: TASK-021 comprueba el de Rolldown y el CI confirma el resto.

## Ship Cut

Las TASK-001 a TASK-005 se pueden entregar sin actualizar nada. TASK-012 cierra el backend y TASK-015 las menores del frontend; los saltos mayores (TASK-016 a TASK-021) pueden quedar fuera. TASK-022 y TASK-023 se ejecutan siempre.

## Test Coverage Map

| Área | Cobertura |
| --- | --- |
| Registro de suites | tests/Feature/Console/TestSuiteRegistrationTest.php (TASK-003) |
| Comodines de Pest | número de `--list-tests` antes y después (TASK-002) |
| Paquetes del backend | pruebas de los módulos que los usan (TASK-006 a TASK-012) |
| Paquetes del frontend | formato, lint, tipos, build y pruebas de navegador (TASK-013 a TASK-021) |
| Skills regeneradas | tests/Feature/Agents/AgentSkillsTest.php (TASK-022) |
| Todo el proyecto | `composer test:browser`, `composer test` y `composer doctor` (TASK-023) |

## Execution Summary

- Tareas: 38
- Capa 1: TASK-001, TASK-002, TASK-003, TASK-006, TASK-013
- Capa 2: TASK-004, TASK-005, TASK-014, TASK-024, TASK-025, TASK-026, TASK-027
- Capa 3: TASK-007, TASK-015
- Capa 4: TASK-008, TASK-016, TASK-038
- Capa 5: TASK-009, TASK-017
- Capa 6: TASK-010, TASK-018
- Capa 7: TASK-011, TASK-019, TASK-028
- Capa 8: TASK-020, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035, TASK-036
- Capa 9: TASK-012, TASK-021
- Capa 10: TASK-022, TASK-037
- Capa 11: TASK-023
- Ruta crítica: TASK-006 → TASK-024 → TASK-007 → TASK-008 → TASK-009 → TASK-010 → TASK-011 → TASK-029 → TASK-012 → TASK-022 → TASK-023

## Task Dependencies

```json
{
  "TASK-001": [],
  "TASK-002": [],
  "TASK-003": [],
  "TASK-004": [
    "TASK-002"
  ],
  "TASK-005": [
    "TASK-002"
  ],
  "TASK-006": [],
  "TASK-007": [
    "TASK-006",
    "TASK-024",
    "TASK-025",
    "TASK-026",
    "TASK-027"
  ],
  "TASK-008": [
    "TASK-007"
  ],
  "TASK-009": [
    "TASK-008"
  ],
  "TASK-010": [
    "TASK-009"
  ],
  "TASK-011": [
    "TASK-010"
  ],
  "TASK-012": [
    "TASK-011",
    "TASK-029",
    "TASK-030",
    "TASK-031",
    "TASK-032",
    "TASK-033",
    "TASK-034",
    "TASK-035",
    "TASK-036"
  ],
  "TASK-013": [],
  "TASK-014": [
    "TASK-013"
  ],
  "TASK-015": [
    "TASK-014"
  ],
  "TASK-016": [
    "TASK-015"
  ],
  "TASK-017": [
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
    "TASK-004",
    "TASK-005",
    "TASK-012"
  ],
  "TASK-023": [
    "TASK-001",
    "TASK-003",
    "TASK-021",
    "TASK-022",
    "TASK-028",
    "TASK-037",
    "TASK-038"
  ],
  "TASK-024": [
    "TASK-006"
  ],
  "TASK-025": [
    "TASK-006"
  ],
  "TASK-026": [
    "TASK-006"
  ],
  "TASK-027": [
    "TASK-006"
  ],
  "TASK-028": [
    "TASK-010",
    "TASK-015"
  ],
  "TASK-029": [
    "TASK-011"
  ],
  "TASK-030": [
    "TASK-011"
  ],
  "TASK-031": [
    "TASK-011"
  ],
  "TASK-032": [
    "TASK-011"
  ],
  "TASK-033": [
    "TASK-011"
  ],
  "TASK-034": [
    "TASK-011"
  ],
  "TASK-035": [
    "TASK-011"
  ],
  "TASK-036": [
    "TASK-011"
  ],
  "TASK-037": [
    "TASK-012"
  ],
  "TASK-038": [
    "TASK-015"
  ]
}
```
