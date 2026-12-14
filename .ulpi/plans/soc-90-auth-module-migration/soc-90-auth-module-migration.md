# Plan: SOC-90: Migrar Auth a app/Modules y actualizar integraciones frontend/backend

## Overview

Migrar el backend Auth completo desde app/Auth a app/Modules/Auth, preservar rutas y flujos, actualizar consumidores backend, configuración de pruebas y 18 imports Wayfinder, retirar la ubicación vieja y sincronizar arquitectura. La migración se prepara en paralelo sin activar el provider nuevo; un cutover explícito cambia el registro después de tener listos los consumidores.

**Issue:** [SOC-90](https://linear.app/social-hub-ang/issue/SOC-90/refactor-move-auth-into-appmodules-and-update-frontend-imports) — Backlog.  
**Planning mode:** EXPANSION.  
**Review default:** codex.  
Trabajar sobre la rama/workspace GitButler existente sin crear worktree. Ejecutar una tarea atómica por vez; después presentar sus cambios y validación, y pausar para revisión del usuario según .ai/rules/linear.md. Review técnico por defecto: Codex.

## Scope Challenge

- **Mode:** EXPANSION (confirmed by user).
- **Review default:** codex.
- **Decision:** Completar todo el alcance de SOC-90 y ampliar la cobertura con una prueba de regresión para la resolución de rutas Auth. Incluir auditoría explícita de las integraciones con Fortify, User, ActivityLog y Admin; no introducir cambios funcionales.
- **Implementation approval:** Pendiente de aprobación explícita del plan antes de implementar.

## Prerequisites

- SOC-90 está en Backlog y SOC-31/SOC-32 ya completaron la organización de submódulos Auth; SOC-38 estableció app/Modules/<Domain>.
- El inventario real contiene 97 archivos bajo app/Auth (64 de producción y 33 pruebas), 22 consumidores backend de App\\Auth y 18 TSX que importan acciones App/Auth.
- phpunit.xml declara las suites Login, Register, Email, TrustedDevice y Password bajo app/Auth; tests/Pest.php registra sus paths y LoginBrowserTest.
- phpstan.neon lista app/Auth/config; vite.config.ts genera Wayfinder en resources/js/shared/wayfinder con formVariants.
- composer.json ya asigna App\\ => app/, así que App\\Modules\\Auth no requiere cambiar el autoload ni dependencias.
- Las migraciones Auth existentes deben conservar su basename al cambiar de carpeta; AuthServiceProvider carga rutas, listeners, config, migraciones y purge schedule.
- El usuario confirmó que ya existe la rama GitButler del workspace y pidió expresamente no crear worktree; el status observado al planificar estaba limpio.
- Antes de actualizar documentos compartidos o ejecutar gates globales que mutan archivos, revisar el status vigente del workspace y coordinar cambios concurrentes de Announcement; no formatear ni stagear archivos ajenos a SOC-90.

## Non-Goals

- Cambiar autenticación, rate limits, seguridad, URI, nombres de ruta, middleware, redirects, props/component IDs Inertia o textos visibles.
- Reorganizar las páginas React de Auth: ya viven bajo resources/js/modules/auth y app.tsx resuelve auth/* con AuthCardLayout.
- Cambiar dependencies, Composer PSR-4, o editar a mano los archivos generados de Wayfinder.
- Tocar el módulo Announcement; los gates globales pueden ver su estado si cambia en paralelo, pero los fallos ajenos a SOC-90 se reportan por separado.
- Crear o cambiar worktrees, cambiar la rama del workspace, mover SOC-90 de estado, crear un PR o publicar un comentario durante esta fase de planificación.

## Contracts

- Namespaces y destino: App\\Auth\\... pasa a App\\Modules\\Auth\\... bajo app/Modules/Auth; se conserva la separación Login, Register, Email, Password y TrustedDevice.
- Estabilidad HTTP: conservar rutas login/login.store/logout, register/register.store, verification.*, password.*, setting.password.update y user.trusted-devices.*, con sus URI, middleware, firmas, throttles y route names actuales.
- Estabilidad Inertia: mantener auth/login/Login, auth/register/Register, auth/VerifyEmail, auth/password/* y auth/TwoFactorChallenge, con sus props existentes; app.tsx/AuthCardLayout no cambia.
- Integraciones: mantener binding Fortify de TwoFactorLoginRequest, User trustedDevices, ActivityLog events/listeners, Admin relation manager, TrustedDevicePurge y horario diario 03:00.
- Persistencia: trasladar migraciones/factories/seeders del módulo conservando basenames y tablas; loadMigrationsFrom usa el nuevo path y no reejecuta migraciones ya registradas.
- Wayfinder: al cambiar el namespace del controller, las acciones se generan bajo actions/App/Modules/Auth; rutas por nombre conservan el árbol de helpers.
- Manejo seguro de cutover: crear primero el destino nuevo; mantener los originales hasta que providers, consumidores y runners apunten al nuevo namespace; retirar app/Auth después del cutover.

## Existing Code Leverage

- app/Auth ya separa Login, Register, Email, Password y TrustedDevice; mover esa estructura evita rediseñar responsabilidades.
- SOC-31 y SOC-32 tienen suites co-ubicadas y SOC-38 es el precedente de ubicación app/Modules.
- La configuración de Auth ya registra rutas, eventos, migraciones, TrustedDevicePurge y el schedule desde AuthServiceProvider.
- Los tests existentes cubren login/2FA/trusted-device, password/device revocation, registro, email verification, trusted-device lifecycle, services, policies, factories y seeders.
- ActivityLog tiene pruebas de TrustedDeviceActivityMirror y User/Admin tienen suites de integración que consumen Auth.
- docs/architecture/frontend.md ya especifica actions/App/Modules/<Domain> para módulos migrados; se mantiene sin cambios.

## Tasks

### TASK-001: Preparar archivos backend de Auth en la arquitectura nueva: Core 1/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php`
- `app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php`
- `app/Modules/Auth/Database/Migrations/2026_07_13_221739_create_trusted_devices_table.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php && rtk php -l app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php && rtk php -l app/Modules/Auth/Database/Migrations/2026_07_13_221739_create_trusted_devices_table.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-002: Preparar archivos backend de Auth en la arquitectura nueva: Core 2/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Database/Migrations/2026_08_11_000000_add_recovery_codes_regenerated_at_to_users_table.php`
- `app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php`
- `app/Modules/Auth/Models/TrustedDevice.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Database/Migrations/2026_08_11_000000_add_recovery_codes_regenerated_at_to_users_table.php && rtk php -l app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php && rtk php -l app/Modules/Auth/Models/TrustedDevice.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-003: Preparar archivos backend de Auth en la arquitectura nueva: Core 3/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Models/TrustedDeviceEvent.php`
- `app/Modules/Auth/Providers/AuthEventServiceProvider.php`
- `app/Modules/Auth/Providers/AuthRouteServiceProvider.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Models/TrustedDeviceEvent.php && rtk php -l app/Modules/Auth/Providers/AuthEventServiceProvider.php && rtk php -l app/Modules/Auth/Providers/AuthRouteServiceProvider.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-004: Preparar archivos backend de Auth en la arquitectura nueva: Core 4/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Providers/AuthServiceProvider.php`
- `app/Modules/Auth/config/trusted-devices.php`
- `app/Modules/Auth/routes/email.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Providers/AuthServiceProvider.php && rtk php -l app/Modules/Auth/config/trusted-devices.php && rtk php -l app/Modules/Auth/routes/email.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-005: Preparar archivos backend de Auth en la arquitectura nueva: Core 5/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/routes/login.php`
- `app/Modules/Auth/routes/password.php`
- `app/Modules/Auth/routes/passwordGuest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/routes/login.php && rtk php -l app/Modules/Auth/routes/password.php && rtk php -l app/Modules/Auth/routes/passwordGuest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-006: Preparar archivos backend de Auth en la arquitectura nueva: Core 6/6

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/routes/register.php`
- `app/Modules/Auth/routes/routes.php`
- `app/Modules/Auth/routes/trustedDevice.php`

**validateCommand:** `rtk php -l app/Modules/Auth/routes/register.php && rtk php -l app/Modules/Auth/routes/routes.php && rtk php -l app/Modules/Auth/routes/trustedDevice.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-007: Preparar archivos backend de Auth en la arquitectura nueva: Login 1/1

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Login/Controllers/LoginSessionController.php`
- `app/Modules/Auth/Modules/Login/Requests/LoginRequest.php`
- `app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Login/Controllers/LoginSessionController.php && rtk php -l app/Modules/Auth/Modules/Login/Requests/LoginRequest.php && rtk php -l app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-008: Preparar archivos backend de Auth en la arquitectura nueva: Register 1/1

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 2 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php`
- `app/Modules/Auth/Modules/Register/Requests/RegisterRequest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php && rtk php -l app/Modules/Auth/Modules/Register/Requests/RegisterRequest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-009: Preparar archivos backend de Auth en la arquitectura nueva: Email 1/1

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php`
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php`
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php && rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php && rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-010: Preparar archivos backend de Auth en la arquitectura nueva: Password 1/3

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Controllers/PasswordController.php`
- `app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php`
- `app/Modules/Auth/Modules/Password/Controllers/PasswordResetLinkController.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Password/Controllers/PasswordController.php && rtk php -l app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php && rtk php -l app/Modules/Auth/Modules/Password/Controllers/PasswordResetLinkController.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-011: Preparar archivos backend de Auth en la arquitectura nueva: Password 2/3

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php`
- `app/Modules/Auth/Modules/Password/Requests/PasswordNewRequest.php`
- `app/Modules/Auth/Modules/Password/Requests/PasswordRequest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php && rtk php -l app/Modules/Auth/Modules/Password/Requests/PasswordNewRequest.php && rtk php -l app/Modules/Auth/Modules/Password/Requests/PasswordRequest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-012: Preparar archivos backend de Auth en la arquitectura nueva: Password 3/3

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 2 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php`
- `app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php && rtk php -l app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-013: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 1/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/HasPasswordConfirmation.php`
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/InfersDeviceMetadata.php`
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/MintsTrustedDeviceToken.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/HasPasswordConfirmation.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/InfersDeviceMetadata.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/MintsTrustedDeviceToken.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-014: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 2/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/ParsesMultiFilters.php`
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php`
- `app/Modules/Auth/Modules/TrustedDevice/Console/Commands/TrustedDevicePurge.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/ParsesMultiFilters.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Console/Commands/TrustedDevicePurge.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-015: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 3/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php`
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php`
- `app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceActivityFiltersData.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceActivityFiltersData.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-016: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 4/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceDashboardStatsData.php`
- `app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceFiltersData.php`
- `app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceAction.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceDashboardStatsData.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceFiltersData.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceAction.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-017: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 5/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceOperationResult.php`
- `app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php`
- `app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceOperationResult.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-018: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 6/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceRemember.php`
- `app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php`
- `app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceRemember.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-019: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 7/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyAllRequest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyForceRequest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyRequest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyAllRequest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyForceRequest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyRequest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-020: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 8/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceReactivateRequest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceRenewRequest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceStoreRequest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceReactivateRequest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceRenewRequest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceStoreRequest.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-021: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 9/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceUpdateRequest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceEventResource.php`
- `app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceResource.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceUpdateRequest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceEventResource.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceResource.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-022: Preparar archivos backend de Auth en la arquitectura nueva: TrustedDevice 10/10

Crear en paralelo la versión final de los archivos Auth de este lote bajo app/Modules/Auth, cambiando los namespaces e imports propios de Auth a App\\Modules\\Auth\\... y conservando su comportamiento. Mantener los originales de app/Auth activos hasta el cutover. Para migraciones, conservar el nombre original del archivo; para providers, rutas y configuración, conservar las referencias relativas al nuevo módulo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** None  
**Acceptance Criteria:**
- [ ] Los 3 archivos del lote existen en sus destinos bajo app/Modules/Auth y usan el namespace nuevo donde corresponde.
- [ ] Los archivos PHP copiados pasan lint de sintaxis y conservan rutas relativas, nombres de migración y contratos existentes.
- [ ] Caso límite: los originales siguen siendo la única fuente registrada hasta el cutover; el lote no registra providers o rutas duplicados.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php`
- `app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php`
- `app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php && rtk php artisan route:list --name=login --except-vendor`

**Notes:** No registrar el provider nuevo ni retirar archivos del origen en este paso.

### TASK-023: Preparar pruebas de Auth bajo app/Modules/Auth: Login 1/2

Copiar las pruebas existentes de Login al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php`
- `app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php`
- `app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-024: Preparar pruebas de Auth bajo app/Modules/Auth: Login 2/2

Copiar las pruebas existentes de Login al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php`
- `app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-025: Preparar pruebas de Auth bajo app/Modules/Auth: Register 1/1

Copiar las pruebas existentes de Register al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-026: Preparar pruebas de Auth bajo app/Modules/Auth: Email 1/1

Copiar las pruebas existentes de Email al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Email/Tests/EmailVerificationNotificationTest.php`
- `app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Email/Tests/EmailVerificationNotificationTest.php && rtk php -l app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-027: Preparar pruebas de Auth bajo app/Modules/Auth: Password 1/2

Copiar las pruebas existentes de Password al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Tests/PasswordConfirmationTest.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordConfirmationTest.php && rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php && rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-028: Preparar pruebas de Auth bajo app/Modules/Auth: Password 2/2

Copiar las pruebas existentes de Password al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-029: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 1/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Commands/TrustedDevicePurgeTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Commands/TrustedDevicePurgeTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-030: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 2/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-031: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 3/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceEventFactoryTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceFactoryTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceEventFactoryTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceFactoryTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-032: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 4/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-033: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 5/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Policies/TrustedDevicePolicyTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceActivityTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Policies/TrustedDevicePolicyTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceActivityTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-034: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 6/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceIndexTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceIndexTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-035: Preparar pruebas de Auth bajo app/Modules/Auth: TrustedDevice 7/7

Copiar las pruebas existentes de TrustedDevice al destino nuevo, actualizar sus imports de Auth a App\\Modules\\Auth\\... y conservar sus escenarios y nombres. No añadir los nuevos paths a phpunit.xml o tests/Pest.php hasta que todo el lote esté creado.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Las pruebas de este lote existen en app/Modules/Auth y apuntan a las clases migradas.
- [ ] Cada archivo de prueba pasa lint de sintaxis sin modificar los escenarios existentes.
- [ ] Caso límite: phpunit.xml y tests/Pest.php aún no descubren simultáneamente las copias y los originales.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Translations/TrustedDeviceTranslatedMessagesTest.php`

**validateCommand:** `rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Translations/TrustedDeviceTranslatedMessagesTest.php`

**Notes:** Las suites se registran después de preparar todas las copias para evitar pruebas duplicadas.

### TASK-036: Actualizar consumidores backend de Auth: 1

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php`
- `app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php`
- `app/Modules/ActivityLog/Listeners/TrustedDeviceActivityMirror.php`

**validateCommand:** `rtk php -l app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php && rtk php -l app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php && rtk php -l app/Modules/ActivityLog/Listeners/TrustedDeviceActivityMirror.php && ! rtk rg -n -F 'App\Auth' app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php app/Modules/ActivityLog/Listeners/TrustedDeviceActivityMirror.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-037: Actualizar consumidores backend de Auth: 2

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/Modules/ActivityLog/Providers/ActivityLogServiceProvider.php`
- `app/Modules/ActivityLog/Tests/Listeners/TrustedDeviceActivityMirrorTest.php`
- `app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php`

**validateCommand:** `rtk php -l app/Modules/ActivityLog/Providers/ActivityLogServiceProvider.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/TrustedDeviceActivityMirrorTest.php && rtk php -l app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php && ! rtk rg -n -F 'App\Auth' app/Modules/ActivityLog/Providers/ActivityLogServiceProvider.php app/Modules/ActivityLog/Tests/Listeners/TrustedDeviceActivityMirrorTest.php app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-038: Actualizar consumidores backend de Auth: 3

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php`
- `app/Providers/AppServiceProvider.php`
- `app/Providers/FortifyServiceProvider.php`

**validateCommand:** `rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php && rtk php -l app/Providers/AppServiceProvider.php && rtk php -l app/Providers/FortifyServiceProvider.php && ! rtk rg -n -F 'App\Auth' app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php app/Providers/AppServiceProvider.php app/Providers/FortifyServiceProvider.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-039: Actualizar consumidores backend de Auth: 4

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/User/Database/Seeders/AccountStatusSeeder.php`
- `app/User/Models/User.php`
- `app/User/Modules/AccountStatus/Services/AccountStatusService.php`

**validateCommand:** `rtk php -l app/User/Database/Seeders/AccountStatusSeeder.php && rtk php -l app/User/Models/User.php && rtk php -l app/User/Modules/AccountStatus/Services/AccountStatusService.php && ! rtk rg -n -F 'App\Auth' app/User/Database/Seeders/AccountStatusSeeder.php app/User/Models/User.php app/User/Modules/AccountStatus/Services/AccountStatusService.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-040: Actualizar consumidores backend de Auth: 5

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php`

**validateCommand:** `rtk php -l app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php && rtk php -l app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php && rtk php -l app/User/Modules/TwoFactor/Controllers/TwoFactorController.php && ! rtk rg -n -F 'App\Auth' app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php app/User/Modules/TwoFactor/Controllers/TwoFactorController.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-041: Actualizar consumidores backend de Auth: 6

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`
- `app/User/routes/security.php`

**validateCommand:** `rtk php -l app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php && rtk php -l app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php && rtk php -l app/User/routes/security.php && ! rtk rg -n -F 'App\Auth' app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php app/User/routes/security.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-042: Actualizar consumidores backend de Auth: 7

Actualizar los imports del namespace viejo a App\\Modules\\Auth\\... en los archivos de este lote. Incluye consumidores de User, ActivityLog, Admin, Fortify, seeders y sus pruebas; conservar las integraciones y el comportamiento actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] Cada consumidor del lote referencia el namespace App\\Modules\\Auth\\ correspondiente.
- [ ] Cada archivo PHP modificado pasa lint y mantiene intactas las firmas, eventos y relaciones que consume.
- [ ] Caso límite: no queda App\\Auth\\ en los archivos del lote y los namespaces no se reemplazan dentro de nombres de rutas o claves de configuración.

**writeScope:**
- `database/seeders/DatabaseSeeder.php`
- `tests/Feature/Http/HandleInertiaRequestsLocaleTest.php`

**validateCommand:** `rtk php -l database/seeders/DatabaseSeeder.php && rtk php -l tests/Feature/Http/HandleInertiaRequestsLocaleTest.php && ! rtk rg -n -F 'App\Auth' database/seeders/DatabaseSeeder.php tests/Feature/Http/HandleInertiaRequestsLocaleTest.php`

**Notes:** El provider central de Auth se activa después de actualizar todos los consumidores.

### TASK-043: Actualizar descubrimiento de suites Auth y prueba de navegador

Cambiar phpunit.xml y tests/Pest.php para apuntar a las cinco carpetas de pruebas en app/Modules/Auth/Modules/{Login,Register,Email,Password,TrustedDevice}/Tests. Actualizar el path de LoginBrowserTest y los imports de Auth usados por los helpers de Pest.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-023, TASK-024, TASK-025, TASK-026, TASK-027, TASK-028, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035  
**Acceptance Criteria:**
- [ ] Las suites Login, Register, Email, Password y TrustedDevice apuntan a sus nuevas carpetas y el caso browser de Login sigue registrado.
- [ ] tests/Pest.php carga los helpers con los modelos y enums del namespace App\\Modules\\Auth.
- [ ] Caso límite: las rutas antiguas app/Auth/Modules no siguen registradas ni se ejecutan en paralelo con los destinos nuevos.

**writeScope:**
- `phpunit.xml`
- `tests/Pest.php`

**validateCommand:** `rtk php -l tests/Pest.php && rtk rg -n 'app/Modules/Auth/Modules/(Login\|Register\|Email\|Password\|TrustedDevice)/Tests' phpunit.xml tests/Pest.php`

### TASK-044: Actualizar PHPStan para el config de Auth migrado

Cambiar phpstan.neon para que configDirectories incluya app/Modules/Auth/config en lugar de app/Auth/config; Composer ya mapea App\\ a app/ y no necesita cambios.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022  
**Acceptance Criteria:**
- [ ] phpstan.neon analiza app/Modules/Auth/config como directorio de configuración del módulo.
- [ ] Composer PSR-4 permanece sin cambios y el namespace App\\Modules\\Auth resuelve desde el mapeo App\\ => app/ ya existente.
- [ ] Caso límite: phpstan.neon no conserva app/Auth/config, que desaparecerá después del cutover.

**writeScope:**
- `phpstan.neon`

**validateCommand:** `rtk rg -n -F 'app/Modules/Auth/config' phpstan.neon`

### TASK-045: Hacer el cutover del provider central de Auth

Cambiar bootstrap/providers.php para registrar App\\Modules\\Auth\\Providers\\AuthServiceProvider. Este es el único cambio que activa los providers nuevos; para llegar aquí ya deben existir los archivos nuevos, estar actualizados los consumidores y suites, y apuntar PHPStan al config nuevo.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-025, TASK-026, TASK-027, TASK-028, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035, TASK-036, TASK-037, TASK-038, TASK-039, TASK-040, TASK-041, TASK-042, TASK-043, TASK-044  
**Acceptance Criteria:**
- [ ] bootstrap/providers.php registra el AuthServiceProvider de App\\Modules\\Auth una sola vez y ya no registra el provider de App\\Auth.
- [ ] Laravel arranca y route:list conserva las rutas Auth existentes y sus acciones bajo App\\Modules\\Auth.
- [ ] Caso límite: la purga trusted-devices:purge, sus migraciones y listeners siguen registrados sin duplicar nombres de rutas ni schedule.

**writeScope:**
- `bootstrap/providers.php`

**validateCommand:** `rtk php artisan route:list --except-vendor && rtk php artisan schedule:list`

**Notes:** La secuencia conserva los originales hasta que todas las referencias apuntan al módulo nuevo.

### TASK-046: Añadir regresión de resolución de rutas Auth

Ampliar AuthenticationTest con una comprobación explícita de que login y logout resuelven a los controladores de App\\Modules\\Auth y conservan URI, nombres y middleware. Es la expansión de cobertura del plan: detecta un cutover parcial aun cuando los nombres de ruta todavía existan.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045, TASK-043, TASK-023  
**Acceptance Criteria:**
- [ ] La prueba confirma que la acción de la ruta login usa el LoginSessionController migrado y mantiene route name login.
- [ ] La comprobación incluye logout y falla si una ruta todavía resuelve a App\\Auth o pierde su middleware esperado.
- [ ] La prueba agregada pasa de forma aislada sin cambiar la lógica de autenticación.

**writeScope:**
- `app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php`

**validateCommand:** `rtk php artisan test --compact app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php`

### TASK-047: Regenerar las acciones Wayfinder de Auth

Después del cutover, regenerar las acciones desde los namespaces de controladores nuevos. El plugin Wayfinder de vite.config.ts escribe en resources/js/shared/wayfinder con formVariants; esa salida es generada y está ignorada por Git, así que no se edita manualmente.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] El comando genera las acciones de Auth bajo actions/App/Modules/Auth y conserva las variantes .form() usadas por los formularios.
- [ ] Los helpers por nombre de ruta continúan apuntando a los mismos route names.
- [ ] Caso límite: ninguna acción generada se edita a mano ni queda como artefacto versionado.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction && rtk rg --files resources/js/shared/wayfinder/actions/App/Modules/Auth`

**Notes:** El writeScope está vacío porque la salida generada está ignorada; el capability provider es Laravel Wayfinder configurado en vite.config.ts.

### TASK-048: Actualizar imports frontend de acciones Auth: 1/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/auth/VerifyEmail.tsx`
- `resources/js/modules/auth/login/Login.tsx`
- `resources/js/modules/auth/password/ForgotPassword.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/auth/VerifyEmail.tsx resources/js/modules/auth/login/Login.tsx resources/js/modules/auth/password/ForgotPassword.tsx && rtk npx eslint resources/js/modules/auth/VerifyEmail.tsx resources/js/modules/auth/login/Login.tsx resources/js/modules/auth/password/ForgotPassword.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/auth/VerifyEmail.tsx resources/js/modules/auth/login/Login.tsx resources/js/modules/auth/password/ForgotPassword.tsx`

### TASK-049: Actualizar imports frontend de acciones Auth: 2/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/auth/password/ResetPassword.tsx`
- `resources/js/modules/auth/register/Register.tsx`
- `resources/js/modules/setting/modules/accountSettings/components/AccountSettingsPasswordDialog.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/auth/password/ResetPassword.tsx resources/js/modules/auth/register/Register.tsx resources/js/modules/setting/modules/accountSettings/components/AccountSettingsPasswordDialog.tsx && rtk npx eslint resources/js/modules/auth/password/ResetPassword.tsx resources/js/modules/auth/register/Register.tsx resources/js/modules/setting/modules/accountSettings/components/AccountSettingsPasswordDialog.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/auth/password/ResetPassword.tsx resources/js/modules/auth/register/Register.tsx resources/js/modules/setting/modules/accountSettings/components/AccountSettingsPasswordDialog.tsx`

### TASK-050: Actualizar imports frontend de acciones Auth: 3/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAddDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAlreadyRegisteredDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceExpiredDialog.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAddDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAlreadyRegisteredDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceExpiredDialog.tsx && rtk npx eslint resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAddDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAlreadyRegisteredDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceExpiredDialog.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAddDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceAlreadyRegisteredDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceExpiredDialog.tsx`

### TASK-051: Actualizar imports frontend de acciones Auth: 4/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceForceDestroyDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceReactivationDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceForceDestroyDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceReactivationDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx && rtk npx eslint resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceForceDestroyDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceReactivationDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceForceDestroyDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceReactivationDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenameDialog.tsx`

### TASK-052: Actualizar imports frontend de acciones Auth: 5/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenewTrustDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeAllDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeDialog.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenewTrustDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeAllDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeDialog.tsx && rtk npx eslint resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenewTrustDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeAllDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeDialog.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRenewTrustDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeAllDialog.tsx resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokeDialog.tsx`

### TASK-053: Actualizar imports frontend de acciones Auth: 6/6

Actualizar los imports Wayfinder del lote a actions/App/Modules/Auth/... después de regenerar Wayfinder. Mantener los page IDs, nombres de componentes y comportamiento visual actuales.

**Type:** refactor  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-047  
**Acceptance Criteria:**
- [ ] Los archivos del lote importan acciones desde actions/App/Modules/Auth y no desde actions/App/Auth.
- [ ] Prettier y ESLint pasan sobre los archivos del lote y los imports resuelven contra la salida generada.
- [ ] Caso límite: el resolver resources/js/app/app.tsx y AuthCardLayout siguen cargando las páginas con los mismos nombres Inertia.

**writeScope:**
- `resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokedDialog.tsx`
- `resources/js/modules/setting/modules/trustedDevice/hooks/useTrustedDeviceFilters.ts`
- `resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx`

**validateCommand:** `rtk npx prettier --check resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokedDialog.tsx resources/js/modules/setting/modules/trustedDevice/hooks/useTrustedDeviceFilters.ts resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx && rtk npx eslint resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokedDialog.tsx resources/js/modules/setting/modules/trustedDevice/hooks/useTrustedDeviceFilters.ts resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js/modules/setting/modules/trustedDevice/components/dialog/actions/TrustedDeviceRevokedDialog.tsx resources/js/modules/setting/modules/trustedDevice/hooks/useTrustedDeviceFilters.ts resources/js/modules/setting/modules/twoFactor/components/dialog/twoFactorEnable/TwoFactorActivationDetailsDialog.tsx`

### TASK-054: Sincronizar documentación de arquitectura Auth: 1/3

Actualizar las referencias actuales a Auth en este lote para mostrar app/Modules/Auth y App\\Modules\\Auth, incluyendo el estado de migración, los consumers de User/ActivityLog y configDirectories. Mantener los ejemplos históricos solo cuando estén rotulados como arquitectura anterior.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] La ubicación y namespace actuales de Auth se documentan como app/Modules/Auth y App\\Modules\\Auth.
- [ ] Las referencias de User, ActivityLog, PHPStan y Wayfinder afectadas coinciden con el código migrado.
- [ ] Caso límite: no quedan ejemplos que presenten app/Auth como ubicación actual de Auth.

**writeScope:**
- `CLAUDE.md`
- `docs/architecture/backend.md`
- `docs/architecture/modules/auth.md`

**validateCommand:** `rtk rg -n -F 'app/Modules/Auth' CLAUDE.md docs/architecture/backend.md docs/architecture/modules/auth.md && ! rtk rg -n -F 'app/Auth' CLAUDE.md docs/architecture/backend.md docs/architecture/modules/auth.md`

**Notes:** docs/architecture/frontend.md ya describe que los módulos migrados usan actions/App/Modules/<Domain>; no requiere cambio. Preservar cambios concurrentes de Announcement si aparecen en estos documentos compartidos; no sobrescribir ni stagear archivos fuera de SOC-90.

### TASK-055: Sincronizar documentación de arquitectura Auth: 2/3

Actualizar las referencias actuales a Auth en este lote para mostrar app/Modules/Auth y App\\Modules\\Auth, incluyendo el estado de migración, los consumers de User/ActivityLog y configDirectories. Mantener los ejemplos históricos solo cuando estén rotulados como arquitectura anterior.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] La ubicación y namespace actuales de Auth se documentan como app/Modules/Auth y App\\Modules\\Auth.
- [ ] Las referencias de User, ActivityLog, PHPStan y Wayfinder afectadas coinciden con el código migrado.
- [ ] Caso límite: no quedan ejemplos que presenten app/Auth como ubicación actual de Auth.

**writeScope:**
- `docs/architecture/modules/user.md`
- `docs/architecture/modules/activity-log.md`
- `docs/architecture/infrastructure.md`

**validateCommand:** `rtk rg -n -F 'app/Modules/Auth' docs/architecture/modules/user.md docs/architecture/modules/activity-log.md docs/architecture/infrastructure.md && ! rtk rg -n -F 'app/Auth' docs/architecture/modules/user.md docs/architecture/modules/activity-log.md docs/architecture/infrastructure.md`

**Notes:** docs/architecture/frontend.md ya describe que los módulos migrados usan actions/App/Modules/<Domain>; no requiere cambio. Preservar cambios concurrentes de Announcement si aparecen en estos documentos compartidos; no sobrescribir ni stagear archivos fuera de SOC-90.

### TASK-056: Sincronizar documentación de arquitectura Auth: 3/3

Actualizar las referencias actuales a Auth en este lote para mostrar app/Modules/Auth y App\\Modules\\Auth, incluyendo el estado de migración, los consumers de User/ActivityLog y configDirectories. Mantener los ejemplos históricos solo cuando estén rotulados como arquitectura anterior.

**Type:** docs  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] La ubicación y namespace actuales de Auth se documentan como app/Modules/Auth y App\\Modules\\Auth.
- [ ] Las referencias de User, ActivityLog, PHPStan y Wayfinder afectadas coinciden con el código migrado.
- [ ] Caso límite: no quedan ejemplos que presenten app/Auth como ubicación actual de Auth.

**writeScope:**
- `.claude/skills/social-hub-conventions/SKILL.md`

**validateCommand:** `rtk rg -n -F 'app/Modules/Auth' .claude/skills/social-hub-conventions/SKILL.md && ! rtk rg -n -F 'app/Auth' .claude/skills/social-hub-conventions/SKILL.md`

**Notes:** docs/architecture/frontend.md ya describe que los módulos migrados usan actions/App/Modules/<Domain>; no requiere cambio. Preservar cambios concurrentes de Announcement si aparecen en estos documentos compartidos; no sobrescribir ni stagear archivos fuera de SOC-90.

### TASK-057: Retirar archivos legacy de app/Auth: lote 1/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Database/Factories/TrustedDeviceEventFactory.php`
- `delete app/Auth/Database/Factories/TrustedDeviceFactory.php`
- `delete app/Auth/Database/Migrations/2026_07_13_221739_create_trusted_devices_table.php`

**validateCommand:** `! rtk ls app/Auth/Database/Factories/TrustedDeviceEventFactory.php && rtk ls app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php && ! rtk ls app/Auth/Database/Factories/TrustedDeviceFactory.php && rtk ls app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php && ! rtk ls app/Auth/Database/Migrations/2026_07_13_221739_create_trusted_devices_table.php && rtk ls app/Modules/Auth/Database/Migrations/2026_07_13_221739_create_trusted_devices_table.php`

### TASK-058: Retirar archivos legacy de app/Auth: lote 2/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Database/Migrations/2026_08_11_000000_add_recovery_codes_regenerated_at_to_users_table.php`
- `delete app/Auth/Database/Seeders/TrustedDeviceSeeder.php`
- `delete app/Auth/Models/TrustedDevice.php`

**validateCommand:** `! rtk ls app/Auth/Database/Migrations/2026_08_11_000000_add_recovery_codes_regenerated_at_to_users_table.php && rtk ls app/Modules/Auth/Database/Migrations/2026_08_11_000000_add_recovery_codes_regenerated_at_to_users_table.php && ! rtk ls app/Auth/Database/Seeders/TrustedDeviceSeeder.php && rtk ls app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php && ! rtk ls app/Auth/Models/TrustedDevice.php && rtk ls app/Modules/Auth/Models/TrustedDevice.php`

### TASK-059: Retirar archivos legacy de app/Auth: lote 3/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Models/TrustedDeviceEvent.php`
- `delete app/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php`
- `delete app/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php`

**validateCommand:** `! rtk ls app/Auth/Models/TrustedDeviceEvent.php && rtk ls app/Modules/Auth/Models/TrustedDeviceEvent.php && ! rtk ls app/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php && rtk ls app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php && ! rtk ls app/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php && rtk ls app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php`

### TASK-060: Retirar archivos legacy de app/Auth: lote 4/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Email/Controllers/EmailVerifyController.php`
- `delete app/Auth/Modules/Email/Tests/EmailVerificationNotificationTest.php`
- `delete app/Auth/Modules/Email/Tests/EmailVerificationTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Email/Controllers/EmailVerifyController.php && rtk ls app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php && ! rtk ls app/Auth/Modules/Email/Tests/EmailVerificationNotificationTest.php && rtk ls app/Modules/Auth/Modules/Email/Tests/EmailVerificationNotificationTest.php && ! rtk ls app/Auth/Modules/Email/Tests/EmailVerificationTest.php && rtk ls app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php`

### TASK-061: Retirar archivos legacy de app/Auth: lote 5/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Login/Controllers/LoginSessionController.php`
- `delete app/Auth/Modules/Login/Requests/LoginRequest.php`
- `delete app/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Login/Controllers/LoginSessionController.php && rtk ls app/Modules/Auth/Modules/Login/Controllers/LoginSessionController.php && ! rtk ls app/Auth/Modules/Login/Requests/LoginRequest.php && rtk ls app/Modules/Auth/Modules/Login/Requests/LoginRequest.php && ! rtk ls app/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php && rtk ls app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php`

### TASK-062: Retirar archivos legacy de app/Auth: lote 6/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Login/Tests/AuthenticationTest.php`
- `delete app/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php`
- `delete app/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Login/Tests/AuthenticationTest.php && rtk ls app/Modules/Auth/Modules/Login/Tests/AuthenticationTest.php && ! rtk ls app/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php && rtk ls app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php && ! rtk ls app/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php && rtk ls app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php`

### TASK-063: Retirar archivos legacy de app/Auth: lote 7/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php`
- `delete app/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php`
- `delete app/Auth/Modules/Password/Controllers/PasswordController.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php && rtk ls app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php && ! rtk ls app/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php && rtk ls app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php && ! rtk ls app/Auth/Modules/Password/Controllers/PasswordController.php && rtk ls app/Modules/Auth/Modules/Password/Controllers/PasswordController.php`

### TASK-064: Retirar archivos legacy de app/Auth: lote 8/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Password/Controllers/PasswordNewController.php`
- `delete app/Auth/Modules/Password/Controllers/PasswordResetLinkController.php`
- `delete app/Auth/Modules/Password/Events/PasswordUpdated.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Password/Controllers/PasswordNewController.php && rtk ls app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php && ! rtk ls app/Auth/Modules/Password/Controllers/PasswordResetLinkController.php && rtk ls app/Modules/Auth/Modules/Password/Controllers/PasswordResetLinkController.php && ! rtk ls app/Auth/Modules/Password/Events/PasswordUpdated.php && rtk ls app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php`

### TASK-065: Retirar archivos legacy de app/Auth: lote 9/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Password/Requests/PasswordNewRequest.php`
- `delete app/Auth/Modules/Password/Requests/PasswordRequest.php`
- `delete app/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Password/Requests/PasswordNewRequest.php && rtk ls app/Modules/Auth/Modules/Password/Requests/PasswordNewRequest.php && ! rtk ls app/Auth/Modules/Password/Requests/PasswordRequest.php && rtk ls app/Modules/Auth/Modules/Password/Requests/PasswordRequest.php && ! rtk ls app/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php && rtk ls app/Modules/Auth/Modules/Password/Requests/PasswordResetLinkRequest.php`

### TASK-066: Retirar archivos legacy de app/Auth: lote 10/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php`
- `delete app/Auth/Modules/Password/Tests/PasswordConfirmationTest.php`
- `delete app/Auth/Modules/Password/Tests/PasswordResetTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php && rtk ls app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php && ! rtk ls app/Auth/Modules/Password/Tests/PasswordConfirmationTest.php && rtk ls app/Modules/Auth/Modules/Password/Tests/PasswordConfirmationTest.php && ! rtk ls app/Auth/Modules/Password/Tests/PasswordResetTest.php && rtk ls app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`

### TASK-067: Retirar archivos legacy de app/Auth: lote 11/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`
- `delete app/Auth/Modules/Password/Tests/PasswordUpdateTest.php`
- `delete app/Auth/Modules/Register/Controllers/RegisterUserController.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php && rtk ls app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php && ! rtk ls app/Auth/Modules/Password/Tests/PasswordUpdateTest.php && rtk ls app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php && ! rtk ls app/Auth/Modules/Register/Controllers/RegisterUserController.php && rtk ls app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php`

### TASK-068: Retirar archivos legacy de app/Auth: lote 12/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/Register/Requests/RegisterRequest.php`
- `delete app/Auth/Modules/Register/Tests/RegistrationTest.php`
- `delete app/Auth/Modules/TrustedDevice/Concerns/HasPasswordConfirmation.php`

**validateCommand:** `! rtk ls app/Auth/Modules/Register/Requests/RegisterRequest.php && rtk ls app/Modules/Auth/Modules/Register/Requests/RegisterRequest.php && ! rtk ls app/Auth/Modules/Register/Tests/RegistrationTest.php && rtk ls app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Concerns/HasPasswordConfirmation.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Concerns/HasPasswordConfirmation.php`

### TASK-069: Retirar archivos legacy de app/Auth: lote 13/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Concerns/InfersDeviceMetadata.php`
- `delete app/Auth/Modules/TrustedDevice/Concerns/MintsTrustedDeviceToken.php`
- `delete app/Auth/Modules/TrustedDevice/Concerns/ParsesMultiFilters.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Concerns/InfersDeviceMetadata.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Concerns/InfersDeviceMetadata.php && ! rtk ls app/Auth/Modules/TrustedDevice/Concerns/MintsTrustedDeviceToken.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Concerns/MintsTrustedDeviceToken.php && ! rtk ls app/Auth/Modules/TrustedDevice/Concerns/ParsesMultiFilters.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Concerns/ParsesMultiFilters.php`

### TASK-070: Retirar archivos legacy de app/Auth: lote 14/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php`
- `delete app/Auth/Modules/TrustedDevice/Console/Commands/TrustedDevicePurge.php`
- `delete app/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php && ! rtk ls app/Auth/Modules/TrustedDevice/Console/Commands/TrustedDevicePurge.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Console/Commands/TrustedDevicePurge.php && ! rtk ls app/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php`

### TASK-071: Retirar archivos legacy de app/Auth: lote 15/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php`
- `delete app/Auth/Modules/TrustedDevice/Data/TrustedDeviceActivityFiltersData.php`
- `delete app/Auth/Modules/TrustedDevice/Data/TrustedDeviceDashboardStatsData.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php && ! rtk ls app/Auth/Modules/TrustedDevice/Data/TrustedDeviceActivityFiltersData.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceActivityFiltersData.php && ! rtk ls app/Auth/Modules/TrustedDevice/Data/TrustedDeviceDashboardStatsData.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceDashboardStatsData.php`

### TASK-072: Retirar archivos legacy de app/Auth: lote 16/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Data/TrustedDeviceFiltersData.php`
- `delete app/Auth/Modules/TrustedDevice/Enums/TrustedDeviceAction.php`
- `delete app/Auth/Modules/TrustedDevice/Enums/TrustedDeviceOperationResult.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Data/TrustedDeviceFiltersData.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Data/TrustedDeviceFiltersData.php && ! rtk ls app/Auth/Modules/TrustedDevice/Enums/TrustedDeviceAction.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceAction.php && ! rtk ls app/Auth/Modules/TrustedDevice/Enums/TrustedDeviceOperationResult.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Enums/TrustedDeviceOperationResult.php`

### TASK-073: Retirar archivos legacy de app/Auth: lote 17/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php`
- `delete app/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php`
- `delete app/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceRemember.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php && ! rtk ls app/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php && ! rtk ls app/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceRemember.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceRemember.php`

### TASK-074: Retirar archivos legacy de app/Auth: lote 18/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php`
- `delete app/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php`
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyAllRequest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php && ! rtk ls app/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php && ! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyAllRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyAllRequest.php`

### TASK-075: Retirar archivos legacy de app/Auth: lote 19/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyForceRequest.php`
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyRequest.php`
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceReactivateRequest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyForceRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyForceRequest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceDestroyRequest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceReactivateRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceReactivateRequest.php`

### TASK-076: Retirar archivos legacy de app/Auth: lote 20/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceRenewRequest.php`
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceStoreRequest.php`
- `delete app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceUpdateRequest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceRenewRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceRenewRequest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceStoreRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceStoreRequest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Requests/TrustedDeviceUpdateRequest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Requests/TrustedDeviceUpdateRequest.php`

### TASK-077: Retirar archivos legacy de app/Auth: lote 21/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Resources/TrustedDeviceEventResource.php`
- `delete app/Auth/Modules/TrustedDevice/Resources/TrustedDeviceResource.php`
- `delete app/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Resources/TrustedDeviceEventResource.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceEventResource.php && ! rtk ls app/Auth/Modules/TrustedDevice/Resources/TrustedDeviceResource.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Resources/TrustedDeviceResource.php && ! rtk ls app/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php`

### TASK-078: Retirar archivos legacy de app/Auth: lote 22/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php`
- `delete app/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Commands/TrustedDevicePurgeTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php && ! rtk ls app/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Commands/TrustedDevicePurgeTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Commands/TrustedDevicePurgeTest.php`

### TASK-079: Retirar archivos legacy de app/Auth: lote 23/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`

### TASK-080: Retirar archivos legacy de app/Auth: lote 24/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceEventFactoryTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceEventFactoryTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceEventFactoryTest.php`

### TASK-081: Retirar archivos legacy de app/Auth: lote 25/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceFactoryTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceFactoryTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Factories/TrustedDeviceFactoryTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php`

### TASK-082: Retirar archivos legacy de app/Auth: lote 26/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php`

### TASK-083: Retirar archivos legacy de app/Auth: lote 27/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Policies/TrustedDevicePolicyTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceActivityTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Policies/TrustedDevicePolicyTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Policies/TrustedDevicePolicyTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceActivityTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceActivityTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php`

### TASK-084: Retirar archivos legacy de app/Auth: lote 28/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceIndexTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceIndexTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceIndexTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php`

### TASK-085: Retirar archivos legacy de app/Auth: lote 29/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php`
- `delete app/Auth/Modules/TrustedDevice/Tests/Translations/TrustedDeviceTranslatedMessagesTest.php`
- `delete app/Auth/Providers/AuthEventServiceProvider.php`

**validateCommand:** `! rtk ls app/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php && ! rtk ls app/Auth/Modules/TrustedDevice/Tests/Translations/TrustedDeviceTranslatedMessagesTest.php && rtk ls app/Modules/Auth/Modules/TrustedDevice/Tests/Translations/TrustedDeviceTranslatedMessagesTest.php && ! rtk ls app/Auth/Providers/AuthEventServiceProvider.php && rtk ls app/Modules/Auth/Providers/AuthEventServiceProvider.php`

### TASK-086: Retirar archivos legacy de app/Auth: lote 30/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/Providers/AuthRouteServiceProvider.php`
- `delete app/Auth/Providers/AuthServiceProvider.php`
- `delete app/Auth/config/trusted-devices.php`

**validateCommand:** `! rtk ls app/Auth/Providers/AuthRouteServiceProvider.php && rtk ls app/Modules/Auth/Providers/AuthRouteServiceProvider.php && ! rtk ls app/Auth/Providers/AuthServiceProvider.php && rtk ls app/Modules/Auth/Providers/AuthServiceProvider.php && ! rtk ls app/Auth/config/trusted-devices.php && rtk ls app/Modules/Auth/config/trusted-devices.php`

### TASK-087: Retirar archivos legacy de app/Auth: lote 31/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/routes/email.php`
- `delete app/Auth/routes/login.php`
- `delete app/Auth/routes/password.php`

**validateCommand:** `! rtk ls app/Auth/routes/email.php && rtk ls app/Modules/Auth/routes/email.php && ! rtk ls app/Auth/routes/login.php && rtk ls app/Modules/Auth/routes/login.php && ! rtk ls app/Auth/routes/password.php && rtk ls app/Modules/Auth/routes/password.php`

### TASK-088: Retirar archivos legacy de app/Auth: lote 32/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 3 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/routes/passwordGuest.php`
- `delete app/Auth/routes/register.php`
- `delete app/Auth/routes/routes.php`

**validateCommand:** `! rtk ls app/Auth/routes/passwordGuest.php && rtk ls app/Modules/Auth/routes/passwordGuest.php && ! rtk ls app/Auth/routes/register.php && rtk ls app/Modules/Auth/routes/register.php && ! rtk ls app/Auth/routes/routes.php && rtk ls app/Modules/Auth/routes/routes.php`

### TASK-089: Retirar archivos legacy de app/Auth: lote 33/33

Después del cutover, retirar los originales de este lote en app/Auth. Los destinos finales ya existen bajo app/Modules/Auth; no borrar datos ni editar migrations existentes fuera de su ubicación.

**Type:** refactor  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-045  
**Acceptance Criteria:**
- [ ] Los 1 paths legacy del lote desaparecen y sus destinos bajo app/Modules/Auth permanecen.
- [ ] No queda ningún consumidor de producción o test que importe estas clases desde App\\Auth.
- [ ] Caso límite: la ruta o suite nueva no depende por accidente del archivo legacy eliminado.

**writeScope:**
- `delete app/Auth/routes/trustedDevice.php`

**validateCommand:** `! rtk ls app/Auth/routes/trustedDevice.php && rtk ls app/Modules/Auth/routes/trustedDevice.php`

### TASK-090: Auditar referencias legacy después de la migración

Hacer un barrido final de código y documentación para confirmar que no quedan referencias activas al namespace App\\Auth, paths app/Auth, ni imports Wayfinder actions/App/Auth. Registrar las excepciones solo si son historia explícita de la arquitectura anterior.

**Type:** chore  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P2  
**Depends on:** TASK-057, TASK-058, TASK-059, TASK-060, TASK-061, TASK-062, TASK-063, TASK-064, TASK-065, TASK-066, TASK-067, TASK-068, TASK-069, TASK-070, TASK-071, TASK-072, TASK-073, TASK-074, TASK-075, TASK-076, TASK-077, TASK-078, TASK-079, TASK-080, TASK-081, TASK-082, TASK-083, TASK-084, TASK-085, TASK-086, TASK-087, TASK-088, TASK-089, TASK-048, TASK-049, TASK-050, TASK-051, TASK-052, TASK-053, TASK-054, TASK-055, TASK-056, TASK-044  
**Acceptance Criteria:**
- [ ] app/Auth ya no existe y no quedan imports activos App\\Auth, app/Auth o actions/App/Auth en código, config ni tests.
- [ ] Los documentos describen la ubicación actual bajo app/Modules/Auth; la documentación frontend conserva el patrón Wayfinder correcto.
- [ ] Caso límite: composer.json y el mapeo PSR-4 siguen intactos porque App\\ ya cubre app/Modules/Auth.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `! rtk ls app/Auth && ! rtk rg -n -F 'App\Auth' app bootstrap config database routes tests resources/js phpunit.xml && ! rtk rg -n -F 'app/Auth' CLAUDE.md AGENTS.md docs .claude/skills/social-hub-conventions/SKILL.md .ai/rules && ! rtk rg -n -F '@/shared/wayfinder/actions/App/Auth' resources/js`

**Notes:** La salida generada de Wayfinder no se versiona ni se edita manualmente.

### TASK-091: Ejecutar Pint, PHPStan y Rector para el cutover backend

Ejecutar los gates backend obligatorios del proyecto en el orden requerido. Primero Pint y PHPStan; luego limpiar caché de Rector, revisar el dry run y aplicar automáticamente los cambios de Rector. Si Rector modifica archivos fuera de Auth, revisar el diff antes de continuar para no pisar el trabajo concurrente de Announcement.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-090  
**Acceptance Criteria:**
- [ ] Pint y PHPStan pasan sobre el proyecto y el config Auth nuevo queda incluido.
- [ ] Rector se ejecuta en el orden clear-cache, dry y apply; no quedan cambios Rector pendientes.
- [ ] Caso límite: cualquier cambio mecánico fuera de Auth se identifica en el diff y se coordina con Announcement antes de continuar.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk vendor/bin/pint --dirty --format agent && rtk composer phpstan && rtk composer rector-clear-cache && rtk composer rector-dry && rtk composer rector`

**Notes:** Antes de ejecutar Pint --dirty o Rector global, revisar el diff vigente; el repo exige ejecutar ambos gates completos, pero no se deben sobrescribir cambios concurrentes de Announcement.

### TASK-092: Ejecutar suites de Auth migradas

Después de los gates de código, correr las suites co-ubicadas bajo el módulo nuevo y la prueba ampliada de registro de rutas.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-091, TASK-046  
**Acceptance Criteria:**
- [ ] Pasan las pruebas de Login, Register, Email, Password y TrustedDevice bajo app/Modules/Auth.
- [ ] La prueba de resolución de rutas confirma controladores nuevos y nombres/middleware existentes.
- [ ] Caso límite: fallos atribuibles a las modificaciones de Announcement se reportan por separado y no se silencian.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk php artisan test --compact app/Modules/Auth/Modules`

### TASK-093: Verificar integraciones Auth con User

Ejecutar las suites de TwoFactor y AccountStatus que consumen Auth, incluido el challenge Fortify y la revocación de dispositivos confiables.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-091, TASK-092  
**Acceptance Criteria:**
- [ ] Pasan las suites TwoFactor y AccountStatus después del cambio de namespaces.
- [ ] La request personalizada del challenge 2FA y la relación de dispositivos de User resuelven el módulo nuevo.
- [ ] Caso límite: no se consume un código ni se cambia la política de cuenta suspendida por un import viejo.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk php artisan test --compact TwoFactor && rtk php artisan test --compact AccountStatus`

### TASK-094: Verificar integraciones Auth con ActivityLog y Admin

Ejecutar las suites que consumen los eventos de Auth/TrustedDevice y la relación de dispositivos confiables del panel Admin.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-091, TASK-092  
**Acceptance Criteria:**
- [ ] Pasan las suites ActivityLog y Admin con los eventos y modelos del namespace nuevo.
- [ ] El espejo de actividad y el relation manager siguen encontrando los dispositivos y eventos.
- [ ] Caso límite: no se duplican eventos al coexistir los listeners de la clase vieja y la nueva.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk php artisan test --compact ActivityLog && rtk php artisan test --compact Admin`

### TASK-095: Ejecutar gates frontend y compilar SSR

Ejecutar los gates frontend completos después de actualizar las 18 importaciones Wayfinder; las páginas conservan sus componentes y layout.

**Type:** chore  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-048, TASK-049, TASK-050, TASK-051, TASK-052, TASK-053  
**Acceptance Criteria:**
- [ ] Format, lint y TypeScript pasan con los helpers generados nuevos.
- [ ] Build normal y build SSR completan y resuelven las acciones nuevas.
- [ ] Caso límite: no quedan imports al path antiguo en recursos frontend ni errores de resolver/layout auth/*.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `npm run format:check && npm run lint:check && npm run types && npm run build && npm run build:ssr`

**Notes:** Los comandos globales pueden observar cambios concurrentes de Announcement; separar cualquier fallo ajeno al alcance.

### TASK-096: Ejecutar suite completa y pruebas de navegador

Completar la validación global de comportamiento y el browser group después de las suites de Auth, integraciones backend y gates frontend.

**Type:** test  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-092, TASK-093, TASK-094, TASK-095  
**Acceptance Criteria:**
- [ ] Pasa php artisan test --compact para la suite completa.
- [ ] Pasa composer test:browser con Chromium disponible y el LoginBrowserTest migrado.
- [ ] Caso límite: fallos preexistentes o de Announcement se documentan por separado sin ampliar el alcance de SOC-90.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk php artisan test --compact && rtk composer test:browser`

**Notes:** Las pruebas completas pueden incluir cambios concurrentes de Announcement; separar y reportar cualquier fallo que no pertenezca a SOC-90.

### TASK-097: Ejecutar Composer Doctor como último gate local

Después de completar todos los gates backend, frontend y pruebas, ejecutar composer doctor. No correr otros checks locales después de este comando.

**Type:** chore  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-096, TASK-091, TASK-095  
**Acceptance Criteria:**
- [ ] composer doctor termina sin errores.
- [ ] Los diagnósticos restantes se reportan y tienen responsable antes de marcar SOC-90 Done.
- [ ] Caso límite: no se ejecutan checks locales adicionales después de Composer Doctor.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `rtk composer doctor`

### TASK-098: Preparar cierre SOC-90 con PR y resumen Linear

Cuando el usuario autorice el cierre, preparar el PR con la plantilla del proyecto desde la rama GitButler existente y publicar el resumen de cambios/gates en SOC-90. Esta tarea no autoriza crear el PR ni comentar en Linear por sí sola.

**Type:** chore  
**Effort:** S  
**Agent:** general-purpose  
**Priority:** P3  
**Depends on:** TASK-097  
**Acceptance Criteria:**
- [ ] El PR usa la plantilla del proyecto, enlaza SOC-90 y resume cambios y pruebas.
- [ ] El comentario Linear registra contexto, decisiones y criterios cumplidos.
- [ ] Caso límite: sin autorización explícita del usuario, el PR y el comentario no se publican y SOC-90 no se mueve a Done.

**writeScope:**
- Read-only / generated side effect only.

**validateCommand:** `Validación manual después de la autorización explícita del usuario.`

**Notes:** Gate de salida condicionado por autorización; no forma parte de esta acción de planificación.

## Failure Modes

- Activar el provider nuevo antes de mover rutas o consumidores puede causar rutas no registradas o controladores ausentes; TASK cutover depende de todo el staging.
- Dejar providers viejos y nuevos registrados a la vez duplica rutas, listeners o schedule; solo bootstrap/providers.php cambia el punto de entrada y luego se eliminan los originales.
- Una migración con nombre nuevo puede ejecutarse sobre bases existentes; conservar exactamente los filenames registrados.
- phpstan.neon puede dejar de tratar el config nuevo como config si se conserva app/Auth/config; el plan actualiza su configDirectories.
- El binding del challenge 2FA o los eventos de ActivityLog pueden seguir importando App\\Auth aunque los tests de Auth pasen; los tests de integración User/ActivityLog/Admin detectan ese borde.
- Wayfinder puede generar bien y dejar imports viejos en páginas/settings; las 18 importaciones se migran en lotes y el sweep final busca actions/App/Auth.
- Los gates globales podrían observar cambios de Announcement del usuario; no se modifica esa área y se separan sus fallos antes de aplicar fixes fuera de Auth.

## Ship Cut

Antes del cutover, App\\Auth sigue siendo la fuente registrada mientras app/Modules/Auth se prepara. El cutover solo ocurre después de migrar código, suites, consumidores y config. Después, App\\Modules\\Auth queda activo aunque queden archivos legacy aún no borrados; estos pueden retirarse en lotes. Si la ejecución se interrumpe, no revertir la ubicación nueva por reflejo: identificar primero si bootstrap ya cambió; el rollback seguro antes del cutover es dejar el provider viejo activo, y después del cutover es mantener el nuevo activo y completar el cleanup.

## Test Coverage Map

| Surface | Owner |
| --- | --- |
| Auth propio: Login, Register, Email, Password y TrustedDevice | Auth suites bajo app/Modules/Auth/Modules |
| Rutas/acciones Auth resuelven a controladores nuevos y conservan route names/middleware | TASK-046 |
| Challenge Fortify, 2FA y estado de cuenta | TASK-093 |
| TrustedDevice events, ActivityLog mirror y Admin relation manager | TASK-094 |
| Wayfinder actions y formularios desde 18 páginas/consumidores React | 18 imports frontend; validación frontend completa |
| Descubrimiento de suites y browser Login | TASK-043 |
| Suite completa y browser group | TASK-096 |

## Execution Summary

- **Task count:** 98
- **Critical path length:** 13
- **Critical path:** TASK-001 → TASK-023 → TASK-043 → TASK-045 → TASK-047 → TASK-048 → TASK-090 → TASK-091 → TASK-092 → TASK-093 → TASK-096 → TASK-097 → TASK-098

Layers are derived from the canonical dependency graph in the JSON.

## Task Dependencies

- TASK-001 ← —
- TASK-002 ← —
- TASK-003 ← —
- TASK-004 ← —
- TASK-005 ← —
- TASK-006 ← —
- TASK-007 ← —
- TASK-008 ← —
- TASK-009 ← —
- TASK-010 ← —
- TASK-011 ← —
- TASK-012 ← —
- TASK-013 ← —
- TASK-014 ← —
- TASK-015 ← —
- TASK-016 ← —
- TASK-017 ← —
- TASK-018 ← —
- TASK-019 ← —
- TASK-020 ← —
- TASK-021 ← —
- TASK-022 ← —
- TASK-023 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-024 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-025 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-026 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-027 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-028 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-029 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-030 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-031 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-032 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-033 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-034 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-035 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-036 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-037 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-038 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-039 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-040 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-041 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-042 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-043 ← TASK-023, TASK-024, TASK-025, TASK-026, TASK-027, TASK-028, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035
- TASK-044 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022
- TASK-045 ← TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024, TASK-025, TASK-026, TASK-027, TASK-028, TASK-029, TASK-030, TASK-031, TASK-032, TASK-033, TASK-034, TASK-035, TASK-036, TASK-037, TASK-038, TASK-039, TASK-040, TASK-041, TASK-042, TASK-043, TASK-044
- TASK-046 ← TASK-045, TASK-043, TASK-023
- TASK-047 ← TASK-045
- TASK-048 ← TASK-047
- TASK-049 ← TASK-047
- TASK-050 ← TASK-047
- TASK-051 ← TASK-047
- TASK-052 ← TASK-047
- TASK-053 ← TASK-047
- TASK-054 ← TASK-045
- TASK-055 ← TASK-045
- TASK-056 ← TASK-045
- TASK-057 ← TASK-045
- TASK-058 ← TASK-045
- TASK-059 ← TASK-045
- TASK-060 ← TASK-045
- TASK-061 ← TASK-045
- TASK-062 ← TASK-045
- TASK-063 ← TASK-045
- TASK-064 ← TASK-045
- TASK-065 ← TASK-045
- TASK-066 ← TASK-045
- TASK-067 ← TASK-045
- TASK-068 ← TASK-045
- TASK-069 ← TASK-045
- TASK-070 ← TASK-045
- TASK-071 ← TASK-045
- TASK-072 ← TASK-045
- TASK-073 ← TASK-045
- TASK-074 ← TASK-045
- TASK-075 ← TASK-045
- TASK-076 ← TASK-045
- TASK-077 ← TASK-045
- TASK-078 ← TASK-045
- TASK-079 ← TASK-045
- TASK-080 ← TASK-045
- TASK-081 ← TASK-045
- TASK-082 ← TASK-045
- TASK-083 ← TASK-045
- TASK-084 ← TASK-045
- TASK-085 ← TASK-045
- TASK-086 ← TASK-045
- TASK-087 ← TASK-045
- TASK-088 ← TASK-045
- TASK-089 ← TASK-045
- TASK-090 ← TASK-057, TASK-058, TASK-059, TASK-060, TASK-061, TASK-062, TASK-063, TASK-064, TASK-065, TASK-066, TASK-067, TASK-068, TASK-069, TASK-070, TASK-071, TASK-072, TASK-073, TASK-074, TASK-075, TASK-076, TASK-077, TASK-078, TASK-079, TASK-080, TASK-081, TASK-082, TASK-083, TASK-084, TASK-085, TASK-086, TASK-087, TASK-088, TASK-089, TASK-048, TASK-049, TASK-050, TASK-051, TASK-052, TASK-053, TASK-054, TASK-055, TASK-056, TASK-044
- TASK-091 ← TASK-090
- TASK-092 ← TASK-091, TASK-046
- TASK-093 ← TASK-091, TASK-092
- TASK-094 ← TASK-091, TASK-092
- TASK-095 ← TASK-048, TASK-049, TASK-050, TASK-051, TASK-052, TASK-053
- TASK-096 ← TASK-092, TASK-093, TASK-094, TASK-095
- TASK-097 ← TASK-096, TASK-091, TASK-095
- TASK-098 ← TASK-097
