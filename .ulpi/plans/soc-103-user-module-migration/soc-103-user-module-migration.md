# Plan: SOC-103: Migrar User, corregir arquitectura y mejorar Auth

## Overview

Plan para migrar User a app/Modules/User, actualizar consumidores, Wayfinder, tests, documentación activa y README, y hacer mejoras selectivas de deduplicación y Actions en Auth. Esta entrega solo crea el plan; la implementación queda pendiente de autorización.

**Issue:** [SOC-103](https://linear.app/social-hub-ang/issue/SOC-103/refactor-migrate-user-into-appmodules-and-align) — Backlog.  
**Planning mode:** EXPANSION.  
**Review default:** codex.  
**Implementación:** pendiente; esta entrega solo crea el plan.

## Scope Challenge

- **Mode:** EXPANSION.
- **Review default:** codex.
- **File limit:** El usuario autorizó hasta 20 archivos por tarea solo en SOC-103, en lugar del máximo habitual de 3.
- **Decision:** Preparar destino, migrar consumidores en lotes, hacer corte central y retirar originales después; no implementar ahora.

## Prerequisites

- SOC-103 está en Backlog y propone conservar Profile, Preferences, AccountSettings, AccountStatus y TwoFactor como agrupaciones de User.
- El workspace estaba limpio al revisar; volver a revisar git status antes de implementar y preservar cambios concurrentes.
- Inventario observado: 62 archivos en app/User; 437 referencias App\User (58 en app/User, 361 en app/Modules y 18 fuera de ambos).
- Hay 16 helpers Wayfinder bajo actions/App/User y cinco archivos React consumidores; SettingSidebar importa dos acciones.
- Composer ya asigna App\ => app/; no se requiere cambiar dependencias para App\Modules\User.
- phpunit.xml/tests/Pest.php tienen suites User, AccountSettings, AccountStatus y TwoFactor; migrarlas a app/Modules/User.
- Las migraciones User conservan sus basenames y las migraciones iniciales siguen en database/migrations.
- Al implementar, activar las skills Laravel/PHP/testing aplicables y cumplir Rector/Pint locales.

## Non-Goals

- No cambiar comportamiento de negocio, contratos HTTP, rutas, middleware, autorización, props Inertia, UI ni textos.
- No mover Password/TrustedDevice de Auth ni Admin Users; no reorganizar frontend salvo imports generados.
- No mover/renombrar migraciones iniciales, cambiar basenames o dependencias.
- No convertir Services en Actions de forma global ni introducir abstracción común para likes Post/Comment.
- No reescribir planes históricos SOC anteriores.
- No implementar ni ejecutar tests/gates ahora.

## Contracts

- App\User\... migra a App\Modules\User\... bajo app/Modules/User; las agrupaciones de features se conservan bajo Modules/.
- Morph alias user y valores persistidos no cambian; User sigue como modelo del provider de autenticación.
- bootstrap registra solo UserServiceProvider nuevo tras actualizar consumidores; este carga rutas, eventos y migraciones del nuevo path.
- Rutas, URIs, middleware, route names, guards y respuestas de autenticación permanecen idénticos.
- Se conservan los basenames de las tres migraciones propias de User y la ubicación global de las iniciales.
- Suites User/AccountSettings/AccountStatus/TwoFactor y browser tests siguen descubriéndose desde los nuevos paths.
- Wayfinder se regenera con --with-form bajo resources/js/shared/wayfinder; no se editan helpers a mano.
- Actions coordinan un caso de uso/transacción; Services conservan lógica reusable/cohesiva, como TrustedDeviceService y AccountStatusService.
- Update autenticado conserva PasswordUpdated; reset conserva broker, remember_token y PasswordReset.
- TrustedDevice conserva #[Authorize], 401, 404, auditoría y aislamiento entre usuarios.

## Existing Code Leverage

- UserServiceProvider ya registra rutas, eventos y migraciones; el corte cambia ubicación y namespace.
- User ya agrupa AccountSettings, AccountStatus y TwoFactor.
- TrustedDeviceService implementa operaciones de dominio y recibe Request para auditoría en revokeAll.
- PasswordTrustedDeviceRevoker es un wrapper de una llamada, usado por PasswordController y PasswordNewController.
- TrustedDeviceController repite resolución de usuario y abort 401 en siete handlers.
- Los tests existentes cubren password update/reset, revocación/auditoría/aislamiento y TrustedDevice CRUD/lifecycle.
- README, CLAUDE, AGENTS, .ai/guidelines, .claude skill y docs de arquitectura describen paths anteriores.

## Tasks

### TASK-001: Preparar app/Modules/User — lote 1/4

Copiar este lote a su ruta espejo, actualizar namespace/imports a App\Modules\User y conservar originales. Mantener Profile, Preferences, AccountSettings, AccountStatus y TwoFactor. No registrar aún el provider nuevo.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 archivos copiados preservan estructura y comportamiento en app/Modules/User.
- [ ] Las copias usan el namespace nuevo y los originales/provider viejo siguen activos hasta el corte.
- [ ] Caso límite: basenames de migración propios se conservan y migraciones iniciales globales no se mueven.

**File copies:**
- `app/User/Controllers/UserController.php` → `app/Modules/User/Controllers/UserController.php`
- `app/User/Database/Factories/AccountStatusChangeFactory.php` → `app/Modules/User/Database/Factories/AccountStatusChangeFactory.php`
- `app/User/Database/Factories/UserFactory.php` → `app/Modules/User/Database/Factories/UserFactory.php`
- `app/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`
- `app/User/Database/Seeders/AccountStatusSeeder.php` → `app/Modules/User/Database/Seeders/AccountStatusSeeder.php`
- `app/User/Database/Seeders/UserSeeder.php` → `app/Modules/User/Database/Seeders/UserSeeder.php`
- `app/User/Enums/AccountStatus.php` → `app/Modules/User/Enums/AccountStatus.php`
- `app/User/Enums/PreferredLocale.php` → `app/Modules/User/Enums/PreferredLocale.php`
- `app/User/Enums/UserImageType.php` → `app/Modules/User/Enums/UserImageType.php`
- `app/User/Events/AccountDeleted.php` → `app/Modules/User/Events/AccountDeleted.php`
- `app/User/Events/AccountImageUpdated.php` → `app/Modules/User/Events/AccountImageUpdated.php`
- `app/User/Events/AccountUpdated.php` → `app/Modules/User/Events/AccountUpdated.php`
- `app/User/Models/AccountStatusChange.php` → `app/Modules/User/Models/AccountStatusChange.php`
- `app/User/Models/User.php` → `app/Modules/User/Models/User.php`
- `app/User/Modules/AccountSettings/Controllers/AccountSettingsController.php` → `app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`
- `app/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php` → `app/Modules/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`
- `app/User/Modules/AccountSettings/Listeners/TrackLastLogin.php` → `app/Modules/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`
- `app/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php` → `app/Modules/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**writeScope:**
- `app/User/Controllers/UserController.php` → `app/Modules/User/Controllers/UserController.php`
- `app/User/Database/Factories/AccountStatusChangeFactory.php` → `app/Modules/User/Database/Factories/AccountStatusChangeFactory.php`
- `app/User/Database/Factories/UserFactory.php` → `app/Modules/User/Database/Factories/UserFactory.php`
- `app/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php` → `app/Modules/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`
- `app/User/Database/Seeders/AccountStatusSeeder.php` → `app/Modules/User/Database/Seeders/AccountStatusSeeder.php`
- `app/User/Database/Seeders/UserSeeder.php` → `app/Modules/User/Database/Seeders/UserSeeder.php`
- `app/User/Enums/AccountStatus.php` → `app/Modules/User/Enums/AccountStatus.php`
- `app/User/Enums/PreferredLocale.php` → `app/Modules/User/Enums/PreferredLocale.php`
- `app/User/Enums/UserImageType.php` → `app/Modules/User/Enums/UserImageType.php`
- `app/User/Events/AccountDeleted.php` → `app/Modules/User/Events/AccountDeleted.php`
- `app/User/Events/AccountImageUpdated.php` → `app/Modules/User/Events/AccountImageUpdated.php`
- `app/User/Events/AccountUpdated.php` → `app/Modules/User/Events/AccountUpdated.php`
- `app/User/Models/AccountStatusChange.php` → `app/Modules/User/Models/AccountStatusChange.php`
- `app/User/Models/User.php` → `app/Modules/User/Models/User.php`
- `app/User/Modules/AccountSettings/Controllers/AccountSettingsController.php` → `app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`
- `app/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php` → `app/Modules/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`
- `app/User/Modules/AccountSettings/Listeners/TrackLastLogin.php` → `app/Modules/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`
- `app/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php` → `app/Modules/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/User/Controllers/UserController.php && rtk php -l app/Modules/User/Database/Factories/AccountStatusChangeFactory.php && rtk php -l app/Modules/User/Database/Factories/UserFactory.php && rtk php -l app/Modules/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php && rtk php -l app/Modules/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php && rtk php -l app/Modules/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php && rtk php -l app/Modules/User/Database/Seeders/AccountStatusSeeder.php && rtk php -l app/Modules/User/Database/Seeders/UserSeeder.php && rtk php -l app/Modules/User/Enums/AccountStatus.php && rtk php -l app/Modules/User/Enums/PreferredLocale.php && rtk php -l app/Modules/User/Enums/UserImageType.php && rtk php -l app/Modules/User/Events/AccountDeleted.php && rtk php -l app/Modules/User/Events/AccountImageUpdated.php && rtk php -l app/Modules/User/Events/AccountUpdated.php && rtk php -l app/Modules/User/Models/AccountStatusChange.php && rtk php -l app/Modules/User/Models/User.php && rtk php -l app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php && rtk php -l app/Modules/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php && rtk php -l app/Modules/User/Modules/AccountSettings/Listeners/TrackLastLogin.php && rtk php -l app/Modules/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php && ! rtk rg -n -F 'App\User' app/Modules/User/Controllers/UserController.php app/Modules/User/Database/Factories/AccountStatusChangeFactory.php app/Modules/User/Database/Factories/UserFactory.php app/Modules/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php app/Modules/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php app/Modules/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php app/Modules/User/Database/Seeders/AccountStatusSeeder.php app/Modules/User/Database/Seeders/UserSeeder.php app/Modules/User/Enums/AccountStatus.php app/Modules/User/Enums/PreferredLocale.php app/Modules/User/Enums/UserImageType.php app/Modules/User/Events/AccountDeleted.php app/Modules/User/Events/AccountImageUpdated.php app/Modules/User/Events/AccountUpdated.php app/Modules/User/Models/AccountStatusChange.php app/Modules/User/Models/User.php app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php app/Modules/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php app/Modules/User/Modules/AccountSettings/Listeners/TrackLastLogin.php app/Modules/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**Notes:** Preparación reversible; sin registro duplicado de providers, rutas, eventos o migraciones.

### TASK-002: Preparar app/Modules/User — lote 2/4

Copiar este lote a su ruta espejo, actualizar namespace/imports a App\Modules\User y conservar originales. Mantener Profile, Preferences, AccountSettings, AccountStatus y TwoFactor. No registrar aún el provider nuevo.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 archivos copiados preservan estructura y comportamiento en app/Modules/User.
- [ ] Las copias usan el namespace nuevo y los originales/provider viejo siguen activos hasta el corte.
- [ ] Caso límite: basenames de migración propios se conservan y migraciones iniciales globales no se mueven.

**File copies:**
- `app/User/Modules/AccountSettings/Resources/AccountSettingsResource.php` → `app/Modules/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`
- `app/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`
- `app/User/Modules/AccountStatus/Services/AccountStatusService.php` → `app/Modules/User/Modules/AccountStatus/Services/AccountStatusService.php`
- `app/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`
- `app/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`
- `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php` → `app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php`
- `app/User/Modules/TwoFactor/Enums/TwoFactorStatus.php` → `app/Modules/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`
- `app/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php` → `app/Modules/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`
- `app/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`
- `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**writeScope:**
- `app/User/Modules/AccountSettings/Resources/AccountSettingsResource.php` → `app/Modules/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`
- `app/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php` → `app/Modules/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`
- `app/User/Modules/AccountStatus/Services/AccountStatusService.php` → `app/Modules/User/Modules/AccountStatus/Services/AccountStatusService.php`
- `app/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`
- `app/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`
- `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php` → `app/Modules/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php` → `app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php`
- `app/User/Modules/TwoFactor/Enums/TwoFactorStatus.php` → `app/Modules/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`
- `app/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php` → `app/Modules/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRequest.php` → `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`
- `app/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`
- `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/User/Modules/AccountSettings/Resources/AccountSettingsResource.php && rtk php -l app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php && rtk php -l app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php && rtk php -l app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php && rtk php -l app/Modules/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Services/AccountStatusService.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php && rtk php -l app/Modules/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php && rtk php -l app/Modules/User/Modules/TwoFactor/Enums/TwoFactorStatus.php && rtk php -l app/Modules/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php && rtk php -l app/Modules/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRequest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php && ! rtk rg -n -F 'App\User' app/Modules/User/Modules/AccountSettings/Resources/AccountSettingsResource.php app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php app/Modules/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php app/Modules/User/Modules/AccountStatus/Services/AccountStatusService.php app/Modules/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php app/Modules/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php app/Modules/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php app/Modules/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php app/Modules/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php app/Modules/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php app/Modules/User/Modules/TwoFactor/Enums/TwoFactorStatus.php app/Modules/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php app/Modules/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRequest.php app/Modules/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php app/Modules/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**Notes:** Preparación reversible; sin registro duplicado de providers, rutas, eventos o migraciones.

### TASK-003: Preparar app/Modules/User — lote 3/4

Copiar este lote a su ruta espejo, actualizar namespace/imports a App\Modules\User y conservar originales. Mantener Profile, Preferences, AccountSettings, AccountStatus y TwoFactor. No registrar aún el provider nuevo.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 archivos copiados preservan estructura y comportamiento en app/Modules/User.
- [ ] Las copias usan el namespace nuevo y los originales/provider viejo siguen activos hasta el corte.
- [ ] Caso límite: basenames de migración propios se conservan y migraciones iniciales globales no se mueven.

**File copies:**
- `app/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`
- `app/User/Policies/UserPolicy.php` → `app/Modules/User/Policies/UserPolicy.php`
- `app/User/Preferences/Controllers/PreferenceController.php` → `app/Modules/User/Preferences/Controllers/PreferenceController.php`
- `app/User/Profile/Controllers/ProfileController.php` → `app/Modules/User/Profile/Controllers/ProfileController.php`
- `app/User/Providers/UserEventServiceProvider.php` → `app/Modules/User/Providers/UserEventServiceProvider.php`
- `app/User/Providers/UserRouteServiceProvider.php` → `app/Modules/User/Providers/UserRouteServiceProvider.php`
- `app/User/Providers/UserServiceProvider.php` → `app/Modules/User/Providers/UserServiceProvider.php`
- `app/User/Requests/UserImageUpdateRequest.php` → `app/Modules/User/Requests/UserImageUpdateRequest.php`
- `app/User/Requests/UserUpdateRequest.php` → `app/Modules/User/Requests/UserUpdateRequest.php`
- `app/User/Resources/UserResource.php` → `app/Modules/User/Resources/UserResource.php`
- `app/User/Tests/Crud/UserImageUpdateTest.php` → `app/Modules/User/Tests/Crud/UserImageUpdateTest.php`
- `app/User/Tests/Factories/UserFactoryTest.php` → `app/Modules/User/Tests/Factories/UserFactoryTest.php`
- `app/User/Tests/Models/UserSerializationTest.php` → `app/Modules/User/Tests/Models/UserSerializationTest.php`
- `app/User/Tests/Notifications/UserNotificationChannelTest.php` → `app/Modules/User/Tests/Notifications/UserNotificationChannelTest.php`
- `app/User/routes/preference.php` → `app/Modules/User/routes/preference.php`
- `app/User/routes/profile.php` → `app/Modules/User/routes/profile.php`
- `app/User/routes/routes.php` → `app/Modules/User/routes/routes.php`

**writeScope:**
- `app/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php` → `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`
- `app/User/Policies/UserPolicy.php` → `app/Modules/User/Policies/UserPolicy.php`
- `app/User/Preferences/Controllers/PreferenceController.php` → `app/Modules/User/Preferences/Controllers/PreferenceController.php`
- `app/User/Profile/Controllers/ProfileController.php` → `app/Modules/User/Profile/Controllers/ProfileController.php`
- `app/User/Providers/UserEventServiceProvider.php` → `app/Modules/User/Providers/UserEventServiceProvider.php`
- `app/User/Providers/UserRouteServiceProvider.php` → `app/Modules/User/Providers/UserRouteServiceProvider.php`
- `app/User/Providers/UserServiceProvider.php` → `app/Modules/User/Providers/UserServiceProvider.php`
- `app/User/Requests/UserImageUpdateRequest.php` → `app/Modules/User/Requests/UserImageUpdateRequest.php`
- `app/User/Requests/UserUpdateRequest.php` → `app/Modules/User/Requests/UserUpdateRequest.php`
- `app/User/Resources/UserResource.php` → `app/Modules/User/Resources/UserResource.php`
- `app/User/Tests/Crud/UserImageUpdateTest.php` → `app/Modules/User/Tests/Crud/UserImageUpdateTest.php`
- `app/User/Tests/Factories/UserFactoryTest.php` → `app/Modules/User/Tests/Factories/UserFactoryTest.php`
- `app/User/Tests/Models/UserSerializationTest.php` → `app/Modules/User/Tests/Models/UserSerializationTest.php`
- `app/User/Tests/Notifications/UserNotificationChannelTest.php` → `app/Modules/User/Tests/Notifications/UserNotificationChannelTest.php`
- `app/User/routes/preference.php` → `app/Modules/User/routes/preference.php`
- `app/User/routes/profile.php` → `app/Modules/User/routes/profile.php`
- `app/User/routes/routes.php` → `app/Modules/User/routes/routes.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php && rtk php -l app/Modules/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php && rtk php -l app/Modules/User/Policies/UserPolicy.php && rtk php -l app/Modules/User/Preferences/Controllers/PreferenceController.php && rtk php -l app/Modules/User/Profile/Controllers/ProfileController.php && rtk php -l app/Modules/User/Providers/UserEventServiceProvider.php && rtk php -l app/Modules/User/Providers/UserRouteServiceProvider.php && rtk php -l app/Modules/User/Providers/UserServiceProvider.php && rtk php -l app/Modules/User/Requests/UserImageUpdateRequest.php && rtk php -l app/Modules/User/Requests/UserUpdateRequest.php && rtk php -l app/Modules/User/Resources/UserResource.php && rtk php -l app/Modules/User/Tests/Crud/UserImageUpdateTest.php && rtk php -l app/Modules/User/Tests/Factories/UserFactoryTest.php && rtk php -l app/Modules/User/Tests/Models/UserSerializationTest.php && rtk php -l app/Modules/User/Tests/Notifications/UserNotificationChannelTest.php && rtk php -l app/Modules/User/routes/preference.php && rtk php -l app/Modules/User/routes/profile.php && rtk php -l app/Modules/User/routes/routes.php && ! rtk rg -n -F 'App\User' app/Modules/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php app/Modules/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php app/Modules/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php app/Modules/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php app/Modules/User/Policies/UserPolicy.php app/Modules/User/Preferences/Controllers/PreferenceController.php app/Modules/User/Profile/Controllers/ProfileController.php app/Modules/User/Providers/UserEventServiceProvider.php app/Modules/User/Providers/UserRouteServiceProvider.php app/Modules/User/Providers/UserServiceProvider.php app/Modules/User/Requests/UserImageUpdateRequest.php app/Modules/User/Requests/UserUpdateRequest.php app/Modules/User/Resources/UserResource.php app/Modules/User/Tests/Crud/UserImageUpdateTest.php app/Modules/User/Tests/Factories/UserFactoryTest.php app/Modules/User/Tests/Models/UserSerializationTest.php app/Modules/User/Tests/Notifications/UserNotificationChannelTest.php app/Modules/User/routes/preference.php app/Modules/User/routes/profile.php app/Modules/User/routes/routes.php`

**Notes:** Preparación reversible; sin registro duplicado de providers, rutas, eventos o migraciones.

### TASK-004: Preparar app/Modules/User — lote 4/4

Copiar este lote a su ruta espejo, actualizar namespace/imports a App\Modules\User y conservar originales. Mantener Profile, Preferences, AccountSettings, AccountStatus y TwoFactor. No registrar aún el provider nuevo.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** None  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 2 archivos copiados preservan estructura y comportamiento en app/Modules/User.
- [ ] Las copias usan el namespace nuevo y los originales/provider viejo siguen activos hasta el corte.
- [ ] Caso límite: basenames de migración propios se conservan y migraciones iniciales globales no se mueven.

**File copies:**
- `app/User/routes/security.php` → `app/Modules/User/routes/security.php`
- `app/User/routes/user.php` → `app/Modules/User/routes/user.php`

**writeScope:**
- `app/User/routes/security.php` → `app/Modules/User/routes/security.php`
- `app/User/routes/user.php` → `app/Modules/User/routes/user.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/User/routes/security.php && rtk php -l app/Modules/User/routes/user.php && ! rtk rg -n -F 'App\User' app/Modules/User/routes/security.php app/Modules/User/routes/user.php`

**Notes:** Preparación reversible; sin registro duplicado de providers, rutas, eventos o migraciones.

### TASK-005: Actualizar referencias User en módulos — lote 1/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/ActivityLog/Database/Factories/ActivityLogFactory.php`
- `app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php`
- `app/Modules/ActivityLog/Listeners/AccountActivitySubscriber.php`
- `app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php`
- `app/Modules/ActivityLog/Listeners/ContentActivitySubscriber.php`
- `app/Modules/ActivityLog/Listeners/FriendshipActivitySubscriber.php`
- `app/Modules/ActivityLog/Models/ActivityLog.php`
- `app/Modules/ActivityLog/Policies/ActivityLogPolicy.php`
- `app/Modules/ActivityLog/Tests/Listeners/AccountActivitySubscriberTest.php`
- `app/Modules/ActivityLog/Tests/Listeners/AuthActivitySubscriberTest.php`
- `app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php`
- `app/Modules/ActivityLog/Tests/Listeners/FriendshipActivitySubscriberTest.php`
- `app/Modules/ActivityLog/Tests/Listeners/TwoFactorActivityTest.php`
- `app/Modules/ActivityLog/Tests/Policies/ActivityLogPolicyTest.php`
- `app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php`
- `app/Modules/ActivityLog/Tests/Services/ActivityLoggerTest.php`
- `app/Modules/Admin/Console/Commands/AdminBootstrapCommand.php`
- `app/Modules/Admin/Console/Commands/AdminRolePermissionsCommand.php`
- `app/Modules/Admin/Console/Commands/AdminUserRoleCommand.php`
- `app/Modules/Admin/Console/Concerns/InteractsWithAdminCatalog.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/ActivityLog/Database/Factories/ActivityLogFactory.php && rtk php -l app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php && rtk php -l app/Modules/ActivityLog/Listeners/AccountActivitySubscriber.php && rtk php -l app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php && rtk php -l app/Modules/ActivityLog/Listeners/ContentActivitySubscriber.php && rtk php -l app/Modules/ActivityLog/Listeners/FriendshipActivitySubscriber.php && rtk php -l app/Modules/ActivityLog/Models/ActivityLog.php && rtk php -l app/Modules/ActivityLog/Policies/ActivityLogPolicy.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/AccountActivitySubscriberTest.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/AuthActivitySubscriberTest.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/FriendshipActivitySubscriberTest.php && rtk php -l app/Modules/ActivityLog/Tests/Listeners/TwoFactorActivityTest.php && rtk php -l app/Modules/ActivityLog/Tests/Policies/ActivityLogPolicyTest.php && rtk php -l app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php && rtk php -l app/Modules/ActivityLog/Tests/Services/ActivityLoggerTest.php && rtk php -l app/Modules/Admin/Console/Commands/AdminBootstrapCommand.php && rtk php -l app/Modules/Admin/Console/Commands/AdminRolePermissionsCommand.php && rtk php -l app/Modules/Admin/Console/Commands/AdminUserRoleCommand.php && rtk php -l app/Modules/Admin/Console/Concerns/InteractsWithAdminCatalog.php && ! rtk rg -n -F 'App\User' app/Modules/ActivityLog/Database/Factories/ActivityLogFactory.php app/Modules/ActivityLog/Database/Seeders/ActivityLogSeeder.php app/Modules/ActivityLog/Listeners/AccountActivitySubscriber.php app/Modules/ActivityLog/Listeners/AuthActivitySubscriber.php app/Modules/ActivityLog/Listeners/ContentActivitySubscriber.php app/Modules/ActivityLog/Listeners/FriendshipActivitySubscriber.php app/Modules/ActivityLog/Models/ActivityLog.php app/Modules/ActivityLog/Policies/ActivityLogPolicy.php app/Modules/ActivityLog/Tests/Listeners/AccountActivitySubscriberTest.php app/Modules/ActivityLog/Tests/Listeners/AuthActivitySubscriberTest.php app/Modules/ActivityLog/Tests/Listeners/ContentActivitySubscriberTest.php app/Modules/ActivityLog/Tests/Listeners/FriendshipActivitySubscriberTest.php app/Modules/ActivityLog/Tests/Listeners/TwoFactorActivityTest.php app/Modules/ActivityLog/Tests/Policies/ActivityLogPolicyTest.php app/Modules/ActivityLog/Tests/Seeders/ActivityLogSeederTest.php app/Modules/ActivityLog/Tests/Services/ActivityLoggerTest.php app/Modules/Admin/Console/Commands/AdminBootstrapCommand.php app/Modules/Admin/Console/Commands/AdminRolePermissionsCommand.php app/Modules/Admin/Console/Commands/AdminUserRoleCommand.php app/Modules/Admin/Console/Concerns/InteractsWithAdminCatalog.php`

### TASK-006: Actualizar referencias User en módulos — lote 2/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Database/Factories/AdminInvitationFactory.php`
- `app/Modules/Admin/Database/Seeders/AdminCustomRoleSeeder.php`
- `app/Modules/Admin/Database/Seeders/AdminUserSeeder.php`
- `app/Modules/Admin/Filament/Concerns/ConfirmsCurrentPassword.php`
- `app/Modules/Admin/Filament/Concerns/DescribesAccountStatus.php`
- `app/Modules/Admin/Filament/Concerns/DescribesActivityLogParties.php`
- `app/Modules/Admin/Filament/Concerns/DescribesPanelMfa.php`
- `app/Modules/Admin/Filament/Concerns/DescribesRoleActivity.php`
- `app/Modules/Admin/Filament/Concerns/ReadsDashboardBackupSummary.php`
- `app/Modules/Admin/Filament/Pages/Backups/BackupManagement.php`
- `app/Modules/Admin/Filament/Pages/Backups/Widgets/BackupSummaryWidget.php`
- `app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php`
- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php`
- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php`
- `app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php`
- `app/Modules/Admin/Filament/Pages/Queue/Actions/ForgetFailedJobAction.php`
- `app/Modules/Admin/Filament/Pages/Queue/Actions/RetryFailedJobAction.php`
- `app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php`
- `app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php`
- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Database/Factories/AdminInvitationFactory.php && rtk php -l app/Modules/Admin/Database/Seeders/AdminCustomRoleSeeder.php && rtk php -l app/Modules/Admin/Database/Seeders/AdminUserSeeder.php && rtk php -l app/Modules/Admin/Filament/Concerns/ConfirmsCurrentPassword.php && rtk php -l app/Modules/Admin/Filament/Concerns/DescribesAccountStatus.php && rtk php -l app/Modules/Admin/Filament/Concerns/DescribesActivityLogParties.php && rtk php -l app/Modules/Admin/Filament/Concerns/DescribesPanelMfa.php && rtk php -l app/Modules/Admin/Filament/Concerns/DescribesRoleActivity.php && rtk php -l app/Modules/Admin/Filament/Concerns/ReadsDashboardBackupSummary.php && rtk php -l app/Modules/Admin/Filament/Pages/Backups/BackupManagement.php && rtk php -l app/Modules/Admin/Filament/Pages/Backups/Widgets/BackupSummaryWidget.php && rtk php -l app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php && rtk php -l app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php && rtk php -l app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php && rtk php -l app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Actions/ForgetFailedJobAction.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Actions/RetryFailedJobAction.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Database/Factories/AdminInvitationFactory.php app/Modules/Admin/Database/Seeders/AdminCustomRoleSeeder.php app/Modules/Admin/Database/Seeders/AdminUserSeeder.php app/Modules/Admin/Filament/Concerns/ConfirmsCurrentPassword.php app/Modules/Admin/Filament/Concerns/DescribesAccountStatus.php app/Modules/Admin/Filament/Concerns/DescribesActivityLogParties.php app/Modules/Admin/Filament/Concerns/DescribesPanelMfa.php app/Modules/Admin/Filament/Concerns/DescribesRoleActivity.php app/Modules/Admin/Filament/Concerns/ReadsDashboardBackupSummary.php app/Modules/Admin/Filament/Pages/Backups/BackupManagement.php app/Modules/Admin/Filament/Pages/Backups/Widgets/BackupSummaryWidget.php app/Modules/Admin/Filament/Pages/Health/Pages/ViewHealthCheck.php app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckOverview.php app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckStatusTimeline.php app/Modules/Admin/Filament/Pages/Health/Widgets/HealthCheckTrendChart.php app/Modules/Admin/Filament/Pages/Queue/Actions/ForgetFailedJobAction.php app/Modules/Admin/Filament/Pages/Queue/Actions/RetryFailedJobAction.php app/Modules/Admin/Filament/Pages/Queue/Pages/ViewFailedJob.php app/Modules/Admin/Filament/Pages/Queue/QueueMonitor.php app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueOverview.php`

### TASK-007: Actualizar referencias User en módulos — lote 3/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueThroughputChart.php`
- `app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Actions/RunScheduledTaskNowAction.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Concerns/DrawsScheduledTaskCharts.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php`
- `app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php`
- `app/Modules/Admin/Filament/Resources/ActivityLogs/Tables/ActivityLogsTable.php`
- `app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverview.php`
- `app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogSummaryWidget.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementLocales.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Concerns/ResolvesAnnouncementAdministrator.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Concerns/SupportsAnnouncementReviewActions.php`
- `app/Modules/Admin/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php`
- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueThroughputChart.php && rtk php -l app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Actions/RunScheduledTaskNowAction.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Concerns/DrawsScheduledTaskCharts.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php && rtk php -l app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/ActivityLogs/Tables/ActivityLogsTable.php && rtk php -l app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogSummaryWidget.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementLocales.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/ResolvesAnnouncementAdministrator.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Concerns/SupportsAnnouncementReviewActions.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueThroughputChart.php app/Modules/Admin/Filament/Pages/Queue/Widgets/QueueWorkloadTable.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Actions/RunScheduledTaskNowAction.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Concerns/DrawsScheduledTaskCharts.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Pages/ViewScheduledTask.php app/Modules/Admin/Filament/Pages/ScheduledTasks/ScheduledTasks.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskRunsTable.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTaskStatisticsOverview.php app/Modules/Admin/Filament/Pages/ScheduledTasks/Widgets/ScheduledTasksOverview.php app/Modules/Admin/Filament/Resources/ActivityLogs/Tables/ActivityLogsTable.php app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverview.php app/Modules/Admin/Filament/Resources/ActivityLogs/Widgets/ActivityLogSummaryWidget.php app/Modules/Admin/Filament/Resources/Announcements/Concerns/DescribesAnnouncementLocales.php app/Modules/Admin/Filament/Resources/Announcements/Concerns/ResolvesAnnouncementAdministrator.php app/Modules/Admin/Filament/Resources/Announcements/Concerns/SupportsAnnouncementReviewActions.php app/Modules/Admin/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManager.php app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementForm.php app/Modules/Admin/Filament/Resources/Announcements/Schemas/AnnouncementInfolist.php app/Modules/Admin/Filament/Resources/Announcements/Tables/AnnouncementsTable.php app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverview.php`

### TASK-008: Actualizar referencias User en módulos — lote 4/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php`
- `app/Modules/Admin/Filament/Resources/Comments/RelationManagers/RepliesRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Comments/Widgets/CommentActivityOverview.php`
- `app/Modules/Admin/Filament/Resources/Posts/RelationManagers/CommentsRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Posts/Widgets/PostActivityOverview.php`
- `app/Modules/Admin/Filament/Resources/Posts/Widgets/PostsOverview.php`
- `app/Modules/Admin/Filament/Resources/Roles/Pages/CreateRole.php`
- `app/Modules/Admin/Filament/Resources/Roles/Pages/EditRole.php`
- `app/Modules/Admin/Filament/Resources/Roles/Pages/PermissionHolders.php`
- `app/Modules/Admin/Filament/Resources/Roles/Pages/ViewRole.php`
- `app/Modules/Admin/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Roles/Tables/PermissionHoldersTable.php`
- `app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php`
- `app/Modules/Admin/Filament/Resources/Roles/Widgets/RolesOverview.php`
- `app/Modules/Admin/Filament/Resources/Users/Pages/ListUsers.php`
- `app/Modules/Admin/Filament/Resources/Users/Pages/ViewUser.php`
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/PostsRelationManager.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/Comments/RelationManagers/RepliesRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Comments/Widgets/CommentActivityOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/Posts/RelationManagers/CommentsRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Posts/Widgets/PostActivityOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/Posts/Widgets/PostsOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Pages/CreateRole.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Pages/EditRole.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Pages/PermissionHolders.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Pages/ViewRole.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Tables/PermissionHoldersTable.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php && rtk php -l app/Modules/Admin/Filament/Resources/Roles/Widgets/RolesOverview.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/Pages/ListUsers.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/Pages/ViewUser.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/PostsRelationManager.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Filament/Resources/Announcements/Widgets/AnnouncementsOverview.php app/Modules/Admin/Filament/Resources/Comments/RelationManagers/RepliesRelationManager.php app/Modules/Admin/Filament/Resources/Comments/Widgets/CommentActivityOverview.php app/Modules/Admin/Filament/Resources/Posts/RelationManagers/CommentsRelationManager.php app/Modules/Admin/Filament/Resources/Posts/Widgets/PostActivityOverview.php app/Modules/Admin/Filament/Resources/Posts/Widgets/PostsOverview.php app/Modules/Admin/Filament/Resources/Roles/Pages/CreateRole.php app/Modules/Admin/Filament/Resources/Roles/Pages/EditRole.php app/Modules/Admin/Filament/Resources/Roles/Pages/PermissionHolders.php app/Modules/Admin/Filament/Resources/Roles/Pages/ViewRole.php app/Modules/Admin/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManager.php app/Modules/Admin/Filament/Resources/Roles/Tables/PermissionHoldersTable.php app/Modules/Admin/Filament/Resources/Roles/Tables/RoleUsersTable.php app/Modules/Admin/Filament/Resources/Roles/Widgets/RolesOverview.php app/Modules/Admin/Filament/Resources/Users/Pages/ListUsers.php app/Modules/Admin/Filament/Resources/Users/Pages/ViewUser.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManager.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManager.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/FriendshipsRelationManager.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/PostsRelationManager.php`

### TASK-009: Actualizar referencias User en módulos — lote 5/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/RolesRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php`
- `app/Modules/Admin/Filament/Resources/Users/Schemas/UserInfolist.php`
- `app/Modules/Admin/Filament/Resources/Users/Tables/UsersTable.php`
- `app/Modules/Admin/Filament/Resources/Users/UserResource.php`
- `app/Modules/Admin/Filament/Resources/Users/Widgets/UserActivityOverview.php`
- `app/Modules/Admin/Filament/Widgets/AccountStatusChart.php`
- `app/Modules/Admin/Filament/Widgets/ContentActivityChart.php`
- `app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php`
- `app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php`
- `app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php`
- `app/Modules/Admin/Filament/Widgets/RecentActivityTable.php`
- `app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php`
- `app/Modules/Admin/Filament/Widgets/RegistrationsChart.php`
- `app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php`
- `app/Modules/Admin/Filament/Widgets/SystemHealthWidget.php`
- `app/Modules/Admin/Jobs/RunDatabaseBackup.php`
- `app/Modules/Admin/Listeners/StoreAdminPreferredLocale.php`
- `app/Modules/Admin/Livewire/AcceptAdminInvitation.php`
- `app/Modules/Admin/Models/AdminInvitation.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/RolesRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/Schemas/UserInfolist.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/Tables/UsersTable.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/UserResource.php && rtk php -l app/Modules/Admin/Filament/Resources/Users/Widgets/UserActivityOverview.php && rtk php -l app/Modules/Admin/Filament/Widgets/AccountStatusChart.php && rtk php -l app/Modules/Admin/Filament/Widgets/ContentActivityChart.php && rtk php -l app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php && rtk php -l app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php && rtk php -l app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php && rtk php -l app/Modules/Admin/Filament/Widgets/RecentActivityTable.php && rtk php -l app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php && rtk php -l app/Modules/Admin/Filament/Widgets/RegistrationsChart.php && rtk php -l app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php && rtk php -l app/Modules/Admin/Filament/Widgets/SystemHealthWidget.php && rtk php -l app/Modules/Admin/Jobs/RunDatabaseBackup.php && rtk php -l app/Modules/Admin/Listeners/StoreAdminPreferredLocale.php && rtk php -l app/Modules/Admin/Livewire/AcceptAdminInvitation.php && rtk php -l app/Modules/Admin/Models/AdminInvitation.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Filament/Resources/Users/RelationManagers/RolesRelationManager.php app/Modules/Admin/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManager.php app/Modules/Admin/Filament/Resources/Users/Schemas/UserInfolist.php app/Modules/Admin/Filament/Resources/Users/Tables/UsersTable.php app/Modules/Admin/Filament/Resources/Users/UserResource.php app/Modules/Admin/Filament/Resources/Users/Widgets/UserActivityOverview.php app/Modules/Admin/Filament/Widgets/AccountStatusChart.php app/Modules/Admin/Filament/Widgets/ContentActivityChart.php app/Modules/Admin/Filament/Widgets/FriendshipsOverviewWidget.php app/Modules/Admin/Filament/Widgets/KeyIndicatorsWidget.php app/Modules/Admin/Filament/Widgets/NeedsAttentionWidget.php app/Modules/Admin/Filament/Widgets/RecentActivityTable.php app/Modules/Admin/Filament/Widgets/RegistrationSummaryWidget.php app/Modules/Admin/Filament/Widgets/RegistrationsChart.php app/Modules/Admin/Filament/Widgets/RunningAnnouncementsTable.php app/Modules/Admin/Filament/Widgets/SystemHealthWidget.php app/Modules/Admin/Jobs/RunDatabaseBackup.php app/Modules/Admin/Listeners/StoreAdminPreferredLocale.php app/Modules/Admin/Livewire/AcceptAdminInvitation.php app/Modules/Admin/Models/AdminInvitation.php`

### TASK-010: Actualizar referencias User en módulos — lote 6/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Models/Role.php`
- `app/Modules/Admin/Policies/RolePolicy.php`
- `app/Modules/Admin/Providers/AdminPanelProvider.php`
- `app/Modules/Admin/Providers/AdminServiceProvider.php`
- `app/Modules/Admin/Services/AdminAuthorizationService.php`
- `app/Modules/Admin/Services/AdminInvitationService.php`
- `app/Modules/Admin/Services/BackupManagementService.php`
- `app/Modules/Admin/Services/FailedJobManager.php`
- `app/Modules/Admin/Services/ScheduledTaskRunner.php`
- `app/Modules/Admin/Tests/Commands/AdminBootstrapCommandTest.php`
- `app/Modules/Admin/Tests/Commands/AdminRolePermissionsCommandTest.php`
- `app/Modules/Admin/Tests/Commands/AdminUserRoleCommandTest.php`
- `app/Modules/Admin/Tests/Database/AdminCustomRoleSeederTest.php`
- `app/Modules/Admin/Tests/Database/AdminUserSeederRandomAdminsTest.php`
- `app/Modules/Admin/Tests/Database/AdminUserSeederTest.php`
- `app/Modules/Admin/Tests/Filament/Concerns/BuildsDailyActivityChartsTest.php`
- `app/Modules/Admin/Tests/Filament/Concerns/ConfirmsCurrentPasswordTest.php`
- `app/Modules/Admin/Tests/Filament/Concerns/EditsRolePermissionsTest.php`
- `app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php`
- `app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Models/Role.php && rtk php -l app/Modules/Admin/Policies/RolePolicy.php && rtk php -l app/Modules/Admin/Providers/AdminPanelProvider.php && rtk php -l app/Modules/Admin/Providers/AdminServiceProvider.php && rtk php -l app/Modules/Admin/Services/AdminAuthorizationService.php && rtk php -l app/Modules/Admin/Services/AdminInvitationService.php && rtk php -l app/Modules/Admin/Services/BackupManagementService.php && rtk php -l app/Modules/Admin/Services/FailedJobManager.php && rtk php -l app/Modules/Admin/Services/ScheduledTaskRunner.php && rtk php -l app/Modules/Admin/Tests/Commands/AdminBootstrapCommandTest.php && rtk php -l app/Modules/Admin/Tests/Commands/AdminRolePermissionsCommandTest.php && rtk php -l app/Modules/Admin/Tests/Commands/AdminUserRoleCommandTest.php && rtk php -l app/Modules/Admin/Tests/Database/AdminCustomRoleSeederTest.php && rtk php -l app/Modules/Admin/Tests/Database/AdminUserSeederRandomAdminsTest.php && rtk php -l app/Modules/Admin/Tests/Database/AdminUserSeederTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Concerns/BuildsDailyActivityChartsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Concerns/ConfirmsCurrentPasswordTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Concerns/EditsRolePermissionsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Models/Role.php app/Modules/Admin/Policies/RolePolicy.php app/Modules/Admin/Providers/AdminPanelProvider.php app/Modules/Admin/Providers/AdminServiceProvider.php app/Modules/Admin/Services/AdminAuthorizationService.php app/Modules/Admin/Services/AdminInvitationService.php app/Modules/Admin/Services/BackupManagementService.php app/Modules/Admin/Services/FailedJobManager.php app/Modules/Admin/Services/ScheduledTaskRunner.php app/Modules/Admin/Tests/Commands/AdminBootstrapCommandTest.php app/Modules/Admin/Tests/Commands/AdminRolePermissionsCommandTest.php app/Modules/Admin/Tests/Commands/AdminUserRoleCommandTest.php app/Modules/Admin/Tests/Database/AdminCustomRoleSeederTest.php app/Modules/Admin/Tests/Database/AdminUserSeederRandomAdminsTest.php app/Modules/Admin/Tests/Database/AdminUserSeederTest.php app/Modules/Admin/Tests/Filament/Concerns/BuildsDailyActivityChartsTest.php app/Modules/Admin/Tests/Filament/Concerns/ConfirmsCurrentPasswordTest.php app/Modules/Admin/Tests/Filament/Concerns/EditsRolePermissionsTest.php app/Modules/Admin/Tests/Filament/Concerns/ReadsDashboardBackupSummaryTest.php app/Modules/Admin/Tests/Filament/Pages/DashboardTest.php`

### TASK-011: Actualizar referencias User en módulos — lote 7/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ListActivityLogsTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ViewActivityLogTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Comments/Pages/ViewCommentTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Comments/RelationManagers/RepliesRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Comments/Widgets/CommentActivityOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostActivityOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostsOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ListRolesTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersUsersTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/RolePermissionMatrixTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ViewRoleTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ListActivityLogsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ViewActivityLogTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Comments/Pages/ViewCommentTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Comments/RelationManagers/RepliesRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Comments/Widgets/CommentActivityOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostActivityOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostsOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ListRolesTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersUsersTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/RolePermissionMatrixTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ViewRoleTest.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ListActivityLogsTest.php app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Pages/ViewActivityLogTest.php app/Modules/Admin/Tests/Filament/Resources/ActivityLogs/Widgets/ActivityLogOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/CreateAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/EditAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ListAnnouncementsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Pages/ViewAnnouncementTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/RelationManagers/AnnouncementReviewsRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Tables/AnnouncementTableActionsTest.php app/Modules/Admin/Tests/Filament/Resources/Announcements/Widgets/AnnouncementPerformanceOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Comments/Pages/ViewCommentTest.php app/Modules/Admin/Tests/Filament/Resources/Comments/RelationManagers/RepliesRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Comments/Widgets/CommentActivityOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostActivityOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Posts/Widgets/PostsOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ListRolesTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/PermissionHoldersUsersTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/RolePermissionMatrixTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Pages/ViewRoleTest.php`

### TASK-012: Actualizar referencias User en módulos — lote 8/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleActivityLogsRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersBulkRemoveTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersFiltersTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersSummaryTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Tables/RolesTableColumnsTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/RolesOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/UsersPerRoleChartTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersAccountStatusTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersRolesTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserAccountStatusActionsTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserManageRolesActionTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/FriendshipsRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/PostsRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/RolesRelationManagerTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleActivityLogsRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersBulkRemoveTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersFiltersTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersSummaryTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Tables/RolesTableColumnsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/RolesOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/UsersPerRoleChartTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersAccountStatusTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersRolesTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserAccountStatusActionsTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserManageRolesActionTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/FriendshipsRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/PostsRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/RolesRelationManagerTest.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleActivityLogsRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersBulkRemoveTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersFiltersTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/RelationManagers/RoleUsersSummaryTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Tables/RolesTableColumnsTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/RolesOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Roles/Widgets/UsersPerRoleChartTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersAccountStatusTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersRolesTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ListUsersTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/UsersAccountOverviewTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserAccountStatusActionsTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserManageRolesActionTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Pages/ViewUserTest.php app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/AccountStatusChangesRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/ActivityLogsRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/FriendshipsRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/PostsRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/RolesRelationManagerTest.php`

### TASK-013: Actualizar referencias User en módulos — lote 9/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManagerTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/UserResourceTest.php`
- `app/Modules/Admin/Tests/Filament/Resources/Users/Widgets/UserActivityOverviewTest.php`
- `app/Modules/Admin/Tests/Filament/SuspendedAdminSessionTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php`
- `app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php`
- `app/Modules/Admin/Tests/Invitations/AcceptAdminInvitationTest.php`
- `app/Modules/Admin/Tests/Invitations/AdminInvitationRouteTest.php`
- `app/Modules/Admin/Tests/Invitations/AdminInvitationServiceTest.php`
- `app/Modules/Admin/Tests/Models/AdminInvitationTest.php`
- `app/Modules/Admin/Tests/Models/RoleGrantActivityTest.php`
- `app/Modules/Admin/Tests/Models/RoleTest.php`
- `app/Modules/Admin/Tests/Policies/UserPanelAccessTest.php`
- `app/Modules/Admin/Tests/Policies/UserPolicyTest.php`
- `app/Modules/Admin/Tests/Services/AdminAuthorizationServiceSyncTest.php`
- `app/Modules/Admin/Tests/Services/AdminAuthorizationServiceTest.php`
- `app/Modules/Admin/Tests/Services/FailedJobManagerTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManagerTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/UserResourceTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Resources/Users/Widgets/UserActivityOverviewTest.php && rtk php -l app/Modules/Admin/Tests/Filament/SuspendedAdminSessionTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php && rtk php -l app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php && rtk php -l app/Modules/Admin/Tests/Invitations/AcceptAdminInvitationTest.php && rtk php -l app/Modules/Admin/Tests/Invitations/AdminInvitationRouteTest.php && rtk php -l app/Modules/Admin/Tests/Invitations/AdminInvitationServiceTest.php && rtk php -l app/Modules/Admin/Tests/Models/AdminInvitationTest.php && rtk php -l app/Modules/Admin/Tests/Models/RoleGrantActivityTest.php && rtk php -l app/Modules/Admin/Tests/Models/RoleTest.php && rtk php -l app/Modules/Admin/Tests/Policies/UserPanelAccessTest.php && rtk php -l app/Modules/Admin/Tests/Policies/UserPolicyTest.php && rtk php -l app/Modules/Admin/Tests/Services/AdminAuthorizationServiceSyncTest.php && rtk php -l app/Modules/Admin/Tests/Services/AdminAuthorizationServiceTest.php && rtk php -l app/Modules/Admin/Tests/Services/FailedJobManagerTest.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Tests/Filament/Resources/Users/RelationManagers/TrustedDevicesRelationManagerTest.php app/Modules/Admin/Tests/Filament/Resources/Users/UserResourceTest.php app/Modules/Admin/Tests/Filament/Resources/Users/Widgets/UserActivityOverviewTest.php app/Modules/Admin/Tests/Filament/SuspendedAdminSessionTest.php app/Modules/Admin/Tests/Filament/Widgets/AccountStatusChartTest.php app/Modules/Admin/Tests/Filament/Widgets/KeyIndicatorsWidgetTest.php app/Modules/Admin/Tests/Filament/Widgets/NeedsAttentionWidgetTest.php app/Modules/Admin/Tests/Filament/Widgets/RecentActivityTableTest.php app/Modules/Admin/Tests/Filament/Widgets/RunningAnnouncementsTableTest.php app/Modules/Admin/Tests/Invitations/AcceptAdminInvitationTest.php app/Modules/Admin/Tests/Invitations/AdminInvitationRouteTest.php app/Modules/Admin/Tests/Invitations/AdminInvitationServiceTest.php app/Modules/Admin/Tests/Models/AdminInvitationTest.php app/Modules/Admin/Tests/Models/RoleGrantActivityTest.php app/Modules/Admin/Tests/Models/RoleTest.php app/Modules/Admin/Tests/Policies/UserPanelAccessTest.php app/Modules/Admin/Tests/Policies/UserPolicyTest.php app/Modules/Admin/Tests/Services/AdminAuthorizationServiceSyncTest.php app/Modules/Admin/Tests/Services/AdminAuthorizationServiceTest.php app/Modules/Admin/Tests/Services/FailedJobManagerTest.php`

### TASK-014: Actualizar referencias User en módulos — lote 10/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php`
- `app/Modules/Admin/Tests/Support/AdminFilamentTestContext.php`
- `app/Modules/Admin/Tests/Support/RegistrationDashboardTestData.php`
- `app/Modules/Admin/Tests/Support/RoleActivity.php`
- `app/Modules/Admin/Tests/Translations/AdminLanguageSwitchTest.php`
- `app/Modules/Admin/Tests/Translations/AdminPreferredLocaleTest.php`
- `app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php`
- `app/Modules/Admin/UI/Views/filament/announcements/preview.blade.php`
- `app/Modules/Announcement/Controllers/AnnouncementClickController.php`
- `app/Modules/Announcement/Controllers/AnnouncementDismissalController.php`
- `app/Modules/Announcement/Data/AnnouncementData.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementClickFactory.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementDismissalFactory.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementFactory.php`
- `app/Modules/Announcement/Database/Factories/AnnouncementReviewFactory.php`
- `app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php`
- `app/Modules/Announcement/Models/Announcement.php`
- `app/Modules/Announcement/Models/AnnouncementClick.php`
- `app/Modules/Announcement/Models/AnnouncementDismissal.php`
- `app/Modules/Announcement/Models/AnnouncementReview.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php && rtk php -l app/Modules/Admin/Tests/Support/AdminFilamentTestContext.php && rtk php -l app/Modules/Admin/Tests/Support/RegistrationDashboardTestData.php && rtk php -l app/Modules/Admin/Tests/Support/RoleActivity.php && rtk php -l app/Modules/Admin/Tests/Translations/AdminLanguageSwitchTest.php && rtk php -l app/Modules/Admin/Tests/Translations/AdminPreferredLocaleTest.php && rtk php -l app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php && rtk php -l app/Modules/Admin/UI/Views/filament/announcements/preview.blade.php && rtk php -l app/Modules/Announcement/Controllers/AnnouncementClickController.php && rtk php -l app/Modules/Announcement/Controllers/AnnouncementDismissalController.php && rtk php -l app/Modules/Announcement/Data/AnnouncementData.php && rtk php -l app/Modules/Announcement/Database/Factories/AnnouncementClickFactory.php && rtk php -l app/Modules/Announcement/Database/Factories/AnnouncementDismissalFactory.php && rtk php -l app/Modules/Announcement/Database/Factories/AnnouncementFactory.php && rtk php -l app/Modules/Announcement/Database/Factories/AnnouncementReviewFactory.php && rtk php -l app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php && rtk php -l app/Modules/Announcement/Models/Announcement.php && rtk php -l app/Modules/Announcement/Models/AnnouncementClick.php && rtk php -l app/Modules/Announcement/Models/AnnouncementDismissal.php && rtk php -l app/Modules/Announcement/Models/AnnouncementReview.php && ! rtk rg -n -F 'App\User' app/Modules/Admin/Tests/Services/ScheduledTaskRunnerTest.php app/Modules/Admin/Tests/Support/AdminFilamentTestContext.php app/Modules/Admin/Tests/Support/RegistrationDashboardTestData.php app/Modules/Admin/Tests/Support/RoleActivity.php app/Modules/Admin/Tests/Translations/AdminLanguageSwitchTest.php app/Modules/Admin/Tests/Translations/AdminPreferredLocaleTest.php app/Modules/Admin/Tests/Translations/AdminTranslationKeysTest.php app/Modules/Admin/UI/Views/filament/announcements/preview.blade.php app/Modules/Announcement/Controllers/AnnouncementClickController.php app/Modules/Announcement/Controllers/AnnouncementDismissalController.php app/Modules/Announcement/Data/AnnouncementData.php app/Modules/Announcement/Database/Factories/AnnouncementClickFactory.php app/Modules/Announcement/Database/Factories/AnnouncementDismissalFactory.php app/Modules/Announcement/Database/Factories/AnnouncementFactory.php app/Modules/Announcement/Database/Factories/AnnouncementReviewFactory.php app/Modules/Announcement/Database/Seeders/AnnouncementSeeder.php app/Modules/Announcement/Models/Announcement.php app/Modules/Announcement/Models/AnnouncementClick.php app/Modules/Announcement/Models/AnnouncementDismissal.php app/Modules/Announcement/Models/AnnouncementReview.php`

### TASK-015: Actualizar referencias User en módulos — lote 11/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Announcement/Policies/AnnouncementPolicy.php`
- `app/Modules/Announcement/Services/AnnouncementService.php`
- `app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementClickTest.php`
- `app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php`
- `app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementApprovalMigrationTest.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementClickMigrationTest.php`
- `app/Modules/Announcement/Tests/Database/AnnouncementMigrationTest.php`
- `app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php`
- `app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php`
- `app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php`
- `app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php`
- `app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php`
- `app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php`
- `app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php`
- `app/Modules/Announcement/Tests/Support/AnnouncementTestData.php`
- `app/Modules/Announcement/Tests/Translations/AnnouncementTranslationKeysTest.php`
- `app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php`
- `app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Announcement/Policies/AnnouncementPolicy.php && rtk php -l app/Modules/Announcement/Services/AnnouncementService.php && rtk php -l app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php && rtk php -l app/Modules/Announcement/Tests/Crud/AnnouncementClickTest.php && rtk php -l app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php && rtk php -l app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php && rtk php -l app/Modules/Announcement/Tests/Database/AnnouncementApprovalMigrationTest.php && rtk php -l app/Modules/Announcement/Tests/Database/AnnouncementClickMigrationTest.php && rtk php -l app/Modules/Announcement/Tests/Database/AnnouncementMigrationTest.php && rtk php -l app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php && rtk php -l app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php && rtk php -l app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php && rtk php -l app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php && rtk php -l app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php && rtk php -l app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php && rtk php -l app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php && rtk php -l app/Modules/Announcement/Tests/Support/AnnouncementTestData.php && rtk php -l app/Modules/Announcement/Tests/Translations/AnnouncementTranslationKeysTest.php && rtk php -l app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php && rtk php -l app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php && ! rtk rg -n -F 'App\User' app/Modules/Announcement/Policies/AnnouncementPolicy.php app/Modules/Announcement/Services/AnnouncementService.php app/Modules/Announcement/Tests/Browser/AnnouncementBrowserTest.php app/Modules/Announcement/Tests/Crud/AnnouncementClickTest.php app/Modules/Announcement/Tests/Crud/AnnouncementDismissTest.php app/Modules/Announcement/Tests/Data/AnnouncementDataTest.php app/Modules/Announcement/Tests/Database/AnnouncementApprovalMigrationTest.php app/Modules/Announcement/Tests/Database/AnnouncementClickMigrationTest.php app/Modules/Announcement/Tests/Database/AnnouncementMigrationTest.php app/Modules/Announcement/Tests/Models/AnnouncementModelTest.php app/Modules/Announcement/Tests/Policies/AnnouncementPolicyTest.php app/Modules/Announcement/Tests/Props/SharedAnnouncementsTest.php app/Modules/Announcement/Tests/Queries/AnnouncementVisibilityTest.php app/Modules/Announcement/Tests/Resources/AnnouncementBannerResourceTest.php app/Modules/Announcement/Tests/Seeders/AnnouncementSeederTest.php app/Modules/Announcement/Tests/Services/AnnouncementServiceTest.php app/Modules/Announcement/Tests/Support/AnnouncementTestData.php app/Modules/Announcement/Tests/Translations/AnnouncementTranslationKeysTest.php app/Modules/Auth/Database/Factories/TrustedDeviceEventFactory.php app/Modules/Auth/Database/Factories/TrustedDeviceFactory.php`

### TASK-016: Actualizar referencias User en módulos — lote 12/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php`
- `app/Modules/Auth/Models/TrustedDevice.php`
- `app/Modules/Auth/Models/TrustedDeviceEvent.php`
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php`
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php`
- `app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php`
- `app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php`
- `app/Modules/Auth/Modules/Login/Requests/LoginRequest.php`
- `app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php`
- `app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php`
- `app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php`
- `app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php`
- `app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php`
- `app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php`
- `app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php`
- `app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`
- `app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php`
- `app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php && rtk php -l app/Modules/Auth/Models/TrustedDevice.php && rtk php -l app/Modules/Auth/Models/TrustedDeviceEvent.php && rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php && rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php && rtk php -l app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php && rtk php -l app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php && rtk php -l app/Modules/Auth/Modules/Login/Requests/LoginRequest.php && rtk php -l app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php && rtk php -l app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php && rtk php -l app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php && rtk php -l app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php && rtk php -l app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php && rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php && rtk php -l app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php && rtk php -l app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php && rtk php -l app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php && ! rtk rg -n -F 'App\User' app/Modules/Auth/Database/Seeders/TrustedDeviceSeeder.php app/Modules/Auth/Models/TrustedDevice.php app/Modules/Auth/Models/TrustedDeviceEvent.php app/Modules/Auth/Modules/Email/Controllers/EmailVerificationNotificationController.php app/Modules/Auth/Modules/Email/Controllers/EmailVerificationPromptController.php app/Modules/Auth/Modules/Email/Controllers/EmailVerifyController.php app/Modules/Auth/Modules/Email/Tests/EmailVerificationTest.php app/Modules/Auth/Modules/Login/Requests/LoginRequest.php app/Modules/Auth/Modules/Login/Requests/TwoFactorLoginRequest.php app/Modules/Auth/Modules/Login/Tests/Browser/LoginBrowserTest.php app/Modules/Auth/Modules/Login/Tests/SuspendedAccountLoginTest.php app/Modules/Auth/Modules/Login/Tests/SuspendedAccountTwoFactorChallengeTest.php app/Modules/Auth/Modules/Login/Tests/TrustedDeviceOtpBypassTest.php app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php app/Modules/Auth/Modules/Password/Events/PasswordUpdated.php app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php app/Modules/Auth/Modules/Register/Controllers/RegisterUserController.php app/Modules/Auth/Modules/Register/Tests/RegistrationTest.php`

### TASK-017: Actualizar referencias User en módulos — lote 13/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php`
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php`
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php`
- `app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php`
- `app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php`
- `app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php`
- `app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php`
- `app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php`
- `app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php`
- `app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php && rtk php -l app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php && ! rtk rg -n -F 'App\User' app/Modules/Auth/Modules/TrustedDevice/Concerns/RequiresTwoFactorOtp.php app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceIndexController.php app/Modules/Auth/Modules/TrustedDevice/Events/TrustedDeviceEventRecorded.php app/Modules/Auth/Modules/TrustedDevice/Listeners/TrustedDeviceInvalidate.php app/Modules/Auth/Modules/TrustedDevice/Policies/TrustedDevicePolicy.php app/Modules/Auth/Modules/TrustedDevice/Props/TrustedDeviceCurrentProps.php app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceDashboardCache.php app/Modules/Auth/Modules/TrustedDevice/Services/TrustedDeviceService.php app/Modules/Auth/Modules/TrustedDevice/Services/TwoFactorCodeVerifier.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceCodeThrottleTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceInvalidateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Listeners/TrustedDeviceRememberTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Queries/TrustedDeviceDashboardCacheTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Seeders/TrustedDeviceSeederTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TrustedDeviceServiceTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Services/TwoFactorCodeVerifierTest.php`

### TASK-018: Actualizar referencias User en módulos — lote 14/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Comment/Controllers/CommentController.php`
- `app/Modules/Comment/Database/Factories/CommentFactory.php`
- `app/Modules/Comment/Database/Migrations/2025_09_26_143542_create_comments_table.php`
- `app/Modules/Comment/Database/Migrations/2026_10_13_215623_add_replied_to_user_id_to_comments_table.php`
- `app/Modules/Comment/Database/Seeders/CommentSeeder.php`
- `app/Modules/Comment/Events/CommentCreated.php`
- `app/Modules/Comment/Events/CommentDeleted.php`
- `app/Modules/Comment/Events/CommentUpdated.php`
- `app/Modules/Comment/Models/Comment.php`
- `app/Modules/Comment/Policies/CommentPolicy.php`
- `app/Modules/Comment/Props/CommentThreadProps.php`
- `app/Modules/Comment/Resources/CommentResource.php`
- `app/Modules/Comment/Tests/Crud/CommentDestroyTest.php`
- `app/Modules/Comment/Tests/Crud/CommentUpdateTest.php`
- `app/Modules/Comment/Tests/Factories/CommentFactoryTest.php`
- `app/Modules/Comment/Tests/Models/CommentModelTest.php`
- `app/Modules/Comment/Tests/Policies/CommentPolicyTest.php`
- `app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php`
- `app/Modules/Comment/Tests/Resources/CommentResourceTest.php`
- `app/Modules/Comment/Tests/Security/CommentThrottleTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Comment/Controllers/CommentController.php && rtk php -l app/Modules/Comment/Database/Factories/CommentFactory.php && rtk php -l app/Modules/Comment/Database/Migrations/2025_09_26_143542_create_comments_table.php && rtk php -l app/Modules/Comment/Database/Migrations/2026_10_13_215623_add_replied_to_user_id_to_comments_table.php && rtk php -l app/Modules/Comment/Database/Seeders/CommentSeeder.php && rtk php -l app/Modules/Comment/Events/CommentCreated.php && rtk php -l app/Modules/Comment/Events/CommentDeleted.php && rtk php -l app/Modules/Comment/Events/CommentUpdated.php && rtk php -l app/Modules/Comment/Models/Comment.php && rtk php -l app/Modules/Comment/Policies/CommentPolicy.php && rtk php -l app/Modules/Comment/Props/CommentThreadProps.php && rtk php -l app/Modules/Comment/Resources/CommentResource.php && rtk php -l app/Modules/Comment/Tests/Crud/CommentDestroyTest.php && rtk php -l app/Modules/Comment/Tests/Crud/CommentUpdateTest.php && rtk php -l app/Modules/Comment/Tests/Factories/CommentFactoryTest.php && rtk php -l app/Modules/Comment/Tests/Models/CommentModelTest.php && rtk php -l app/Modules/Comment/Tests/Policies/CommentPolicyTest.php && rtk php -l app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php && rtk php -l app/Modules/Comment/Tests/Resources/CommentResourceTest.php && rtk php -l app/Modules/Comment/Tests/Security/CommentThrottleTest.php && ! rtk rg -n -F 'App\User' app/Modules/Comment/Controllers/CommentController.php app/Modules/Comment/Database/Factories/CommentFactory.php app/Modules/Comment/Database/Migrations/2025_09_26_143542_create_comments_table.php app/Modules/Comment/Database/Migrations/2026_10_13_215623_add_replied_to_user_id_to_comments_table.php app/Modules/Comment/Database/Seeders/CommentSeeder.php app/Modules/Comment/Events/CommentCreated.php app/Modules/Comment/Events/CommentDeleted.php app/Modules/Comment/Events/CommentUpdated.php app/Modules/Comment/Models/Comment.php app/Modules/Comment/Policies/CommentPolicy.php app/Modules/Comment/Props/CommentThreadProps.php app/Modules/Comment/Resources/CommentResource.php app/Modules/Comment/Tests/Crud/CommentDestroyTest.php app/Modules/Comment/Tests/Crud/CommentUpdateTest.php app/Modules/Comment/Tests/Factories/CommentFactoryTest.php app/Modules/Comment/Tests/Models/CommentModelTest.php app/Modules/Comment/Tests/Policies/CommentPolicyTest.php app/Modules/Comment/Tests/Props/CommentThreadPropsTest.php app/Modules/Comment/Tests/Resources/CommentResourceTest.php app/Modules/Comment/Tests/Security/CommentThrottleTest.php`

### TASK-019: Actualizar referencias User en módulos — lote 15/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Friendship/Controllers/FriendshipController.php`
- `app/Modules/Friendship/Controllers/FriendshipIndexController.php`
- `app/Modules/Friendship/Controllers/FriendshipSearchController.php`
- `app/Modules/Friendship/Database/Factories/FriendRequestDeclineFactory.php`
- `app/Modules/Friendship/Database/Factories/FriendshipFactory.php`
- `app/Modules/Friendship/Database/Seeders/FriendshipSeeder.php`
- `app/Modules/Friendship/Events/FriendshipEnded.php`
- `app/Modules/Friendship/Models/FriendRequestDecline.php`
- `app/Modules/Friendship/Models/Friendship.php`
- `app/Modules/Friendship/Policies/FriendshipPolicy.php`
- `app/Modules/Friendship/Props/FriendshipProps.php`
- `app/Modules/Friendship/Props/ProfileFriendshipProps.php`
- `app/Modules/Friendship/Queries/MutualFriendsQuery.php`
- `app/Modules/Friendship/Resources/FriendshipListItemResource.php`
- `app/Modules/Friendship/Resources/FriendshipSearchResultResource.php`
- `app/Modules/Friendship/Services/FriendshipService.php`
- `app/Modules/Friendship/Tests/Browser/FriendshipFriendsBrowserTest.php`
- `app/Modules/Friendship/Tests/Browser/FriendshipSearchBrowserTest.php`
- `app/Modules/Friendship/Tests/Crud/FriendshipActionsTest.php`
- `app/Modules/Friendship/Tests/Crud/FriendshipIndexTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Friendship/Controllers/FriendshipController.php && rtk php -l app/Modules/Friendship/Controllers/FriendshipIndexController.php && rtk php -l app/Modules/Friendship/Controllers/FriendshipSearchController.php && rtk php -l app/Modules/Friendship/Database/Factories/FriendRequestDeclineFactory.php && rtk php -l app/Modules/Friendship/Database/Factories/FriendshipFactory.php && rtk php -l app/Modules/Friendship/Database/Seeders/FriendshipSeeder.php && rtk php -l app/Modules/Friendship/Events/FriendshipEnded.php && rtk php -l app/Modules/Friendship/Models/FriendRequestDecline.php && rtk php -l app/Modules/Friendship/Models/Friendship.php && rtk php -l app/Modules/Friendship/Policies/FriendshipPolicy.php && rtk php -l app/Modules/Friendship/Props/FriendshipProps.php && rtk php -l app/Modules/Friendship/Props/ProfileFriendshipProps.php && rtk php -l app/Modules/Friendship/Queries/MutualFriendsQuery.php && rtk php -l app/Modules/Friendship/Resources/FriendshipListItemResource.php && rtk php -l app/Modules/Friendship/Resources/FriendshipSearchResultResource.php && rtk php -l app/Modules/Friendship/Services/FriendshipService.php && rtk php -l app/Modules/Friendship/Tests/Browser/FriendshipFriendsBrowserTest.php && rtk php -l app/Modules/Friendship/Tests/Browser/FriendshipSearchBrowserTest.php && rtk php -l app/Modules/Friendship/Tests/Crud/FriendshipActionsTest.php && rtk php -l app/Modules/Friendship/Tests/Crud/FriendshipIndexTest.php && ! rtk rg -n -F 'App\User' app/Modules/Friendship/Controllers/FriendshipController.php app/Modules/Friendship/Controllers/FriendshipIndexController.php app/Modules/Friendship/Controllers/FriendshipSearchController.php app/Modules/Friendship/Database/Factories/FriendRequestDeclineFactory.php app/Modules/Friendship/Database/Factories/FriendshipFactory.php app/Modules/Friendship/Database/Seeders/FriendshipSeeder.php app/Modules/Friendship/Events/FriendshipEnded.php app/Modules/Friendship/Models/FriendRequestDecline.php app/Modules/Friendship/Models/Friendship.php app/Modules/Friendship/Policies/FriendshipPolicy.php app/Modules/Friendship/Props/FriendshipProps.php app/Modules/Friendship/Props/ProfileFriendshipProps.php app/Modules/Friendship/Queries/MutualFriendsQuery.php app/Modules/Friendship/Resources/FriendshipListItemResource.php app/Modules/Friendship/Resources/FriendshipSearchResultResource.php app/Modules/Friendship/Services/FriendshipService.php app/Modules/Friendship/Tests/Browser/FriendshipFriendsBrowserTest.php app/Modules/Friendship/Tests/Browser/FriendshipSearchBrowserTest.php app/Modules/Friendship/Tests/Crud/FriendshipActionsTest.php app/Modules/Friendship/Tests/Crud/FriendshipIndexTest.php`

### TASK-020: Actualizar referencias User en módulos — lote 16/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Friendship/Tests/Crud/FriendshipSearchTest.php`
- `app/Modules/Friendship/Tests/Models/FriendshipModelTest.php`
- `app/Modules/Friendship/Tests/Models/UserFriendshipRelationsTest.php`
- `app/Modules/Friendship/Tests/Policies/FriendshipPolicyTest.php`
- `app/Modules/Friendship/Tests/Props/ProfileFriendshipPropsTest.php`
- `app/Modules/Friendship/Tests/Queries/MutualFriendsQueryTest.php`
- `app/Modules/Friendship/Tests/Requests/FriendshipIndexRequestTest.php`
- `app/Modules/Friendship/Tests/Security/FriendshipIndexSecurityTest.php`
- `app/Modules/Friendship/Tests/Security/FriendshipSecurityTest.php`
- `app/Modules/Friendship/Tests/Seeders/FriendshipSeederTest.php`
- `app/Modules/Friendship/Tests/Services/FriendshipServiceRespondTest.php`
- `app/Modules/Friendship/Tests/Services/FriendshipServiceSendTest.php`
- `app/Modules/Friendship/Tests/Translations/FriendshipTranslationKeysTest.php`
- `app/Modules/Home/Controllers/HomeController.php`
- `app/Modules/Like/Controllers/LikeController.php`
- `app/Modules/Like/Database/Factories/LikeFactory.php`
- `app/Modules/Like/Database/Migrations/2025_09_26_144232_create_likes_table.php`
- `app/Modules/Like/Database/Seeders/LikeSeeder.php`
- `app/Modules/Like/Events/LikeToggled.php`
- `app/Modules/Like/Models/Like.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Friendship/Tests/Crud/FriendshipSearchTest.php && rtk php -l app/Modules/Friendship/Tests/Models/FriendshipModelTest.php && rtk php -l app/Modules/Friendship/Tests/Models/UserFriendshipRelationsTest.php && rtk php -l app/Modules/Friendship/Tests/Policies/FriendshipPolicyTest.php && rtk php -l app/Modules/Friendship/Tests/Props/ProfileFriendshipPropsTest.php && rtk php -l app/Modules/Friendship/Tests/Queries/MutualFriendsQueryTest.php && rtk php -l app/Modules/Friendship/Tests/Requests/FriendshipIndexRequestTest.php && rtk php -l app/Modules/Friendship/Tests/Security/FriendshipIndexSecurityTest.php && rtk php -l app/Modules/Friendship/Tests/Security/FriendshipSecurityTest.php && rtk php -l app/Modules/Friendship/Tests/Seeders/FriendshipSeederTest.php && rtk php -l app/Modules/Friendship/Tests/Services/FriendshipServiceRespondTest.php && rtk php -l app/Modules/Friendship/Tests/Services/FriendshipServiceSendTest.php && rtk php -l app/Modules/Friendship/Tests/Translations/FriendshipTranslationKeysTest.php && rtk php -l app/Modules/Home/Controllers/HomeController.php && rtk php -l app/Modules/Like/Controllers/LikeController.php && rtk php -l app/Modules/Like/Database/Factories/LikeFactory.php && rtk php -l app/Modules/Like/Database/Migrations/2025_09_26_144232_create_likes_table.php && rtk php -l app/Modules/Like/Database/Seeders/LikeSeeder.php && rtk php -l app/Modules/Like/Events/LikeToggled.php && rtk php -l app/Modules/Like/Models/Like.php && ! rtk rg -n -F 'App\User' app/Modules/Friendship/Tests/Crud/FriendshipSearchTest.php app/Modules/Friendship/Tests/Models/FriendshipModelTest.php app/Modules/Friendship/Tests/Models/UserFriendshipRelationsTest.php app/Modules/Friendship/Tests/Policies/FriendshipPolicyTest.php app/Modules/Friendship/Tests/Props/ProfileFriendshipPropsTest.php app/Modules/Friendship/Tests/Queries/MutualFriendsQueryTest.php app/Modules/Friendship/Tests/Requests/FriendshipIndexRequestTest.php app/Modules/Friendship/Tests/Security/FriendshipIndexSecurityTest.php app/Modules/Friendship/Tests/Security/FriendshipSecurityTest.php app/Modules/Friendship/Tests/Seeders/FriendshipSeederTest.php app/Modules/Friendship/Tests/Services/FriendshipServiceRespondTest.php app/Modules/Friendship/Tests/Services/FriendshipServiceSendTest.php app/Modules/Friendship/Tests/Translations/FriendshipTranslationKeysTest.php app/Modules/Home/Controllers/HomeController.php app/Modules/Like/Controllers/LikeController.php app/Modules/Like/Database/Factories/LikeFactory.php app/Modules/Like/Database/Migrations/2025_09_26_144232_create_likes_table.php app/Modules/Like/Database/Seeders/LikeSeeder.php app/Modules/Like/Events/LikeToggled.php app/Modules/Like/Models/Like.php`

### TASK-021: Actualizar referencias User en módulos — lote 17/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Like/Tests/Crud/LikeCommentToggleTest.php`
- `app/Modules/Like/Tests/Crud/LikePostToggleTest.php`
- `app/Modules/Like/Tests/Security/LikeThrottleTest.php`
- `app/Modules/Like/Tests/Seeders/LikeSeederTest.php`
- `app/Modules/Notification/Controllers/NotificationController.php`
- `app/Modules/Notification/Listeners/CommentNotificationSubscriber.php`
- `app/Modules/Notification/Listeners/FriendshipNotificationSubscriber.php`
- `app/Modules/Notification/Listeners/LikeNotificationSubscriber.php`
- `app/Modules/Notification/Notifications/CommentedOnPostNotification.php`
- `app/Modules/Notification/Notifications/FriendRequestAcceptedNotification.php`
- `app/Modules/Notification/Notifications/FriendRequestReceivedNotification.php`
- `app/Modules/Notification/Notifications/LikeNotification.php`
- `app/Modules/Notification/Notifications/RepliedToCommentNotification.php`
- `app/Modules/Notification/Props/NotificationProps.php`
- `app/Modules/Notification/Services/LikeNotificationGroupService.php`
- `app/Modules/Notification/Tests/Browser/FriendshipNotificationsBrowserTest.php`
- `app/Modules/Notification/Tests/Controllers/NotificationControllerTest.php`
- `app/Modules/Notification/Tests/Listeners/FriendshipNotificationSubscriberTest.php`
- `app/Modules/Notification/Tests/Notifications/CommentNotificationsTest.php`
- `app/Modules/Notification/Tests/Notifications/FriendshipNotificationsTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Like/Tests/Crud/LikeCommentToggleTest.php && rtk php -l app/Modules/Like/Tests/Crud/LikePostToggleTest.php && rtk php -l app/Modules/Like/Tests/Security/LikeThrottleTest.php && rtk php -l app/Modules/Like/Tests/Seeders/LikeSeederTest.php && rtk php -l app/Modules/Notification/Controllers/NotificationController.php && rtk php -l app/Modules/Notification/Listeners/CommentNotificationSubscriber.php && rtk php -l app/Modules/Notification/Listeners/FriendshipNotificationSubscriber.php && rtk php -l app/Modules/Notification/Listeners/LikeNotificationSubscriber.php && rtk php -l app/Modules/Notification/Notifications/CommentedOnPostNotification.php && rtk php -l app/Modules/Notification/Notifications/FriendRequestAcceptedNotification.php && rtk php -l app/Modules/Notification/Notifications/FriendRequestReceivedNotification.php && rtk php -l app/Modules/Notification/Notifications/LikeNotification.php && rtk php -l app/Modules/Notification/Notifications/RepliedToCommentNotification.php && rtk php -l app/Modules/Notification/Props/NotificationProps.php && rtk php -l app/Modules/Notification/Services/LikeNotificationGroupService.php && rtk php -l app/Modules/Notification/Tests/Browser/FriendshipNotificationsBrowserTest.php && rtk php -l app/Modules/Notification/Tests/Controllers/NotificationControllerTest.php && rtk php -l app/Modules/Notification/Tests/Listeners/FriendshipNotificationSubscriberTest.php && rtk php -l app/Modules/Notification/Tests/Notifications/CommentNotificationsTest.php && rtk php -l app/Modules/Notification/Tests/Notifications/FriendshipNotificationsTest.php && ! rtk rg -n -F 'App\User' app/Modules/Like/Tests/Crud/LikeCommentToggleTest.php app/Modules/Like/Tests/Crud/LikePostToggleTest.php app/Modules/Like/Tests/Security/LikeThrottleTest.php app/Modules/Like/Tests/Seeders/LikeSeederTest.php app/Modules/Notification/Controllers/NotificationController.php app/Modules/Notification/Listeners/CommentNotificationSubscriber.php app/Modules/Notification/Listeners/FriendshipNotificationSubscriber.php app/Modules/Notification/Listeners/LikeNotificationSubscriber.php app/Modules/Notification/Notifications/CommentedOnPostNotification.php app/Modules/Notification/Notifications/FriendRequestAcceptedNotification.php app/Modules/Notification/Notifications/FriendRequestReceivedNotification.php app/Modules/Notification/Notifications/LikeNotification.php app/Modules/Notification/Notifications/RepliedToCommentNotification.php app/Modules/Notification/Props/NotificationProps.php app/Modules/Notification/Services/LikeNotificationGroupService.php app/Modules/Notification/Tests/Browser/FriendshipNotificationsBrowserTest.php app/Modules/Notification/Tests/Controllers/NotificationControllerTest.php app/Modules/Notification/Tests/Listeners/FriendshipNotificationSubscriberTest.php app/Modules/Notification/Tests/Notifications/CommentNotificationsTest.php app/Modules/Notification/Tests/Notifications/FriendshipNotificationsTest.php`

### TASK-022: Actualizar referencias User en módulos — lote 18/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Notification/Tests/Props/NotificationPropsTest.php`
- `app/Modules/Notification/Tests/Props/SharedUnreadNotificationsTest.php`
- `app/Modules/Notification/Tests/Services/LikeNotificationGroupServiceTest.php`
- `app/Modules/Notification/Tests/Translations/NotificationTranslationKeysTest.php`
- `app/Modules/Notification/routes/channels.php`
- `app/Modules/Post/Controllers/PostController.php`
- `app/Modules/Post/Database/Factories/PostFactory.php`
- `app/Modules/Post/Database/Migrations/2025_09_25_202237_create_posts_table.php`
- `app/Modules/Post/Database/Seeders/PostSeeder.php`
- `app/Modules/Post/Models/Post.php`
- `app/Modules/Post/Policies/PostPolicy.php`
- `app/Modules/Post/Resources/PostResource.php`
- `app/Modules/Post/Tests/Browser/HomeFeedBrowserTest.php`
- `app/Modules/Post/Tests/Factories/PostFactoryTest.php`
- `app/Modules/Post/Tests/Models/PostFeedScopeTest.php`
- `app/Modules/Post/Tests/Models/PostModelTest.php`
- `app/Modules/Post/Tests/Policies/PostPolicyTest.php`
- `app/Modules/Post/Tests/Queries/HomeFeedTest.php`
- `app/Modules/Post/Tests/Queries/PostListingTest.php`
- `app/Modules/Post/Tests/Resources/PostResourceTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Notification/Tests/Props/NotificationPropsTest.php && rtk php -l app/Modules/Notification/Tests/Props/SharedUnreadNotificationsTest.php && rtk php -l app/Modules/Notification/Tests/Services/LikeNotificationGroupServiceTest.php && rtk php -l app/Modules/Notification/Tests/Translations/NotificationTranslationKeysTest.php && rtk php -l app/Modules/Notification/routes/channels.php && rtk php -l app/Modules/Post/Controllers/PostController.php && rtk php -l app/Modules/Post/Database/Factories/PostFactory.php && rtk php -l app/Modules/Post/Database/Migrations/2025_09_25_202237_create_posts_table.php && rtk php -l app/Modules/Post/Database/Seeders/PostSeeder.php && rtk php -l app/Modules/Post/Models/Post.php && rtk php -l app/Modules/Post/Policies/PostPolicy.php && rtk php -l app/Modules/Post/Resources/PostResource.php && rtk php -l app/Modules/Post/Tests/Browser/HomeFeedBrowserTest.php && rtk php -l app/Modules/Post/Tests/Factories/PostFactoryTest.php && rtk php -l app/Modules/Post/Tests/Models/PostFeedScopeTest.php && rtk php -l app/Modules/Post/Tests/Models/PostModelTest.php && rtk php -l app/Modules/Post/Tests/Policies/PostPolicyTest.php && rtk php -l app/Modules/Post/Tests/Queries/HomeFeedTest.php && rtk php -l app/Modules/Post/Tests/Queries/PostListingTest.php && rtk php -l app/Modules/Post/Tests/Resources/PostResourceTest.php && ! rtk rg -n -F 'App\User' app/Modules/Notification/Tests/Props/NotificationPropsTest.php app/Modules/Notification/Tests/Props/SharedUnreadNotificationsTest.php app/Modules/Notification/Tests/Services/LikeNotificationGroupServiceTest.php app/Modules/Notification/Tests/Translations/NotificationTranslationKeysTest.php app/Modules/Notification/routes/channels.php app/Modules/Post/Controllers/PostController.php app/Modules/Post/Database/Factories/PostFactory.php app/Modules/Post/Database/Migrations/2025_09_25_202237_create_posts_table.php app/Modules/Post/Database/Seeders/PostSeeder.php app/Modules/Post/Models/Post.php app/Modules/Post/Policies/PostPolicy.php app/Modules/Post/Resources/PostResource.php app/Modules/Post/Tests/Browser/HomeFeedBrowserTest.php app/Modules/Post/Tests/Factories/PostFactoryTest.php app/Modules/Post/Tests/Models/PostFeedScopeTest.php app/Modules/Post/Tests/Models/PostModelTest.php app/Modules/Post/Tests/Policies/PostPolicyTest.php app/Modules/Post/Tests/Queries/HomeFeedTest.php app/Modules/Post/Tests/Queries/PostListingTest.php app/Modules/Post/Tests/Resources/PostResourceTest.php`

### TASK-023: Actualizar referencias User en módulos — lote 19/19

Cambiar solo referencias App\User\... a App\Modules\User\... en este lote; conservar APIs y lógica.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004  
**Review:** codex

**Acceptance Criteria:**
- [ ] La búsqueda exacta de App\User no encuentra coincidencias en el lote y las importaciones apuntan al módulo nuevo.
- [ ] Métodos, validaciones, route names, datos persistidos y props Inertia mantienen el contrato.
- [ ] Caso límite: el reemplazo no cambia el morph alias user, URIs, nombres de ruta ni texto de auditoría.

**writeScope:**
- `app/Modules/Post/Tests/Seeders/PostSeederTest.php`

**validateCommand:** `rtk git diff --check && rtk php -l app/Modules/Post/Tests/Seeders/PostSeederTest.php && ! rtk rg -n -F 'App\User' app/Modules/Post/Tests/Seeders/PostSeederTest.php`

### TASK-024: Cortar providers, bindings, morph map y descubrimiento de tests

Tras preparar User y actualizar consumidores de app/Modules, cambiar imports globales, registrar solo App\Modules\User\Providers\UserServiceProvider, y apuntar auth, morph map, seeders, tests e ignore al path nuevo.

**Type:** integration  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P0  
**Depends on:** TASK-001, TASK-002, TASK-003, TASK-004, TASK-005, TASK-006, TASK-007, TASK-008, TASK-009, TASK-010, TASK-011, TASK-012, TASK-013, TASK-014, TASK-015, TASK-016, TASK-017, TASK-018, TASK-019, TASK-020, TASK-021, TASK-022, TASK-023  
**Review:** codex

**Acceptance Criteria:**
- [ ] bootstrap/providers.php registra solo el provider nuevo; auth, Fortify, middleware, seeders y consumidores globales resuelven App\Modules\User.
- [ ] phpunit.xml/tests/Pest.php descubren User, AccountSettings, AccountStatus y TwoFactor bajo app/Modules/User; .gitignore sigue el path de imágenes.
- [ ] Caso límite: morph alias user, nombres de migración, rutas, middleware y sesiones mantienen sus valores y comportamiento.

**writeScope:**
- `app/Events/Test.php`
- `app/Http/Middleware/EnsureAccountIsActive.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Http/Middleware/SetApplicationLocale.php`
- `app/Providers/AppServiceProvider.php`
- `app/Providers/FortifyServiceProvider.php`
- `app/Providers/HorizonServiceProvider.php`
- `bootstrap/providers.php`
- `config/auth.php`
- `database/seeders/DatabaseSeeder.php`
- `tests/Feature/Context/AuthenticatedUserContextTest.php`
- `tests/Feature/Horizon/HorizonAccessTest.php`
- `tests/Feature/Http/HandleInertiaRequestsLocaleTest.php`
- `tests/Feature/Http/SetApplicationLocaleTest.php`
- `tests/Feature/MediaLibrary/MediaLibraryCustomPathGeneratorTest.php`
- `tests/Feature/MediaLibrary/MediaStoragePathTest.php`
- `tests/Feature/Translation/SettingPageTranslationsTest.php`
- `tests/Pest.php`
- `phpunit.xml`
- `.gitignore`

**validateCommand:** `rtk git diff --check && rtk php -l app/Events/Test.php && rtk php -l app/Http/Middleware/EnsureAccountIsActive.php && rtk php -l app/Http/Middleware/HandleInertiaRequests.php && rtk php -l app/Http/Middleware/SetApplicationLocale.php && rtk php -l app/Providers/AppServiceProvider.php && rtk php -l app/Providers/FortifyServiceProvider.php && rtk php -l app/Providers/HorizonServiceProvider.php && rtk php -l bootstrap/providers.php && rtk php -l config/auth.php && rtk php -l database/seeders/DatabaseSeeder.php && rtk php -l tests/Feature/Context/AuthenticatedUserContextTest.php && rtk php -l tests/Feature/Horizon/HorizonAccessTest.php && rtk php -l tests/Feature/Http/HandleInertiaRequestsLocaleTest.php && rtk php -l tests/Feature/Http/SetApplicationLocaleTest.php && rtk php -l tests/Feature/MediaLibrary/MediaLibraryCustomPathGeneratorTest.php && rtk php -l tests/Feature/MediaLibrary/MediaStoragePathTest.php && rtk php -l tests/Feature/Translation/SettingPageTranslationsTest.php && rtk php -l tests/Pest.php && rtk php artisan route:list --except-vendor --path=user && rtk php artisan test --compact --testsuite=User && rtk php artisan test --compact --testsuite=AccountSettings && rtk php artisan test --compact --testsuite=AccountStatus && rtk php artisan test --compact --testsuite=TwoFactor`

**Notes:** Incluye 18 referencias restantes y phpunit.xml/.gitignore; el corte ocurre tras todos los lotes consumidores.

### TASK-025: Retirar app/User anterior — lote 1/4

Eliminar solo los originales cuya copia nueva existe y después del corte global. Mantener database/migrations iniciales.

**Type:** cleanup  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 originales de este lote desaparecen y las copias bajo app/Modules/User permanecen.
- [ ] Providers y rutas continúan cargando desde app/Modules/User.
- [ ] Caso límite: se conservan migraciones iniciales globales y basenames originales de User.

**File copies:**
- Delete `app/User/Controllers/UserController.php`; preserve `app/Modules/User/Controllers/UserController.php`
- Delete `app/User/Database/Factories/AccountStatusChangeFactory.php`; preserve `app/Modules/User/Database/Factories/AccountStatusChangeFactory.php`
- Delete `app/User/Database/Factories/UserFactory.php`; preserve `app/Modules/User/Database/Factories/UserFactory.php`
- Delete `app/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`; preserve `app/Modules/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`
- Delete `app/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`; preserve `app/Modules/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`
- Delete `app/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`; preserve `app/Modules/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`
- Delete `app/User/Database/Seeders/AccountStatusSeeder.php`; preserve `app/Modules/User/Database/Seeders/AccountStatusSeeder.php`
- Delete `app/User/Database/Seeders/UserSeeder.php`; preserve `app/Modules/User/Database/Seeders/UserSeeder.php`
- Delete `app/User/Enums/AccountStatus.php`; preserve `app/Modules/User/Enums/AccountStatus.php`
- Delete `app/User/Enums/PreferredLocale.php`; preserve `app/Modules/User/Enums/PreferredLocale.php`
- Delete `app/User/Enums/UserImageType.php`; preserve `app/Modules/User/Enums/UserImageType.php`
- Delete `app/User/Events/AccountDeleted.php`; preserve `app/Modules/User/Events/AccountDeleted.php`
- Delete `app/User/Events/AccountImageUpdated.php`; preserve `app/Modules/User/Events/AccountImageUpdated.php`
- Delete `app/User/Events/AccountUpdated.php`; preserve `app/Modules/User/Events/AccountUpdated.php`
- Delete `app/User/Models/AccountStatusChange.php`; preserve `app/Modules/User/Models/AccountStatusChange.php`
- Delete `app/User/Models/User.php`; preserve `app/Modules/User/Models/User.php`
- Delete `app/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`; preserve `app/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`
- Delete `app/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`; preserve `app/Modules/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`
- Delete `app/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`; preserve `app/Modules/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`
- Delete `app/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`; preserve `app/Modules/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**Files to delete:**
- `app/User/Controllers/UserController.php`
- `app/User/Database/Factories/AccountStatusChangeFactory.php`
- `app/User/Database/Factories/UserFactory.php`
- `app/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`
- `app/User/Database/Seeders/AccountStatusSeeder.php`
- `app/User/Database/Seeders/UserSeeder.php`
- `app/User/Enums/AccountStatus.php`
- `app/User/Enums/PreferredLocale.php`
- `app/User/Enums/UserImageType.php`
- `app/User/Events/AccountDeleted.php`
- `app/User/Events/AccountImageUpdated.php`
- `app/User/Events/AccountUpdated.php`
- `app/User/Models/AccountStatusChange.php`
- `app/User/Models/User.php`
- `app/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`
- `app/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`
- `app/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`
- `app/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**writeScope:**
- `app/User/Controllers/UserController.php`
- `app/User/Database/Factories/AccountStatusChangeFactory.php`
- `app/User/Database/Factories/UserFactory.php`
- `app/User/Database/Migrations/2026_10_02_190903_add_account_settings_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_11_155052_add_filament_multi_factor_authentication_fields_to_users_table.php`
- `app/User/Database/Migrations/2026_10_23_204636_add_account_status_to_users_table.php`
- `app/User/Database/Seeders/AccountStatusSeeder.php`
- `app/User/Database/Seeders/UserSeeder.php`
- `app/User/Enums/AccountStatus.php`
- `app/User/Enums/PreferredLocale.php`
- `app/User/Enums/UserImageType.php`
- `app/User/Events/AccountDeleted.php`
- `app/User/Events/AccountImageUpdated.php`
- `app/User/Events/AccountUpdated.php`
- `app/User/Models/AccountStatusChange.php`
- `app/User/Models/User.php`
- `app/User/Modules/AccountSettings/Controllers/AccountSettingsController.php`
- `app/User/Modules/AccountSettings/Data/AccountSettingsUpdateData.php`
- `app/User/Modules/AccountSettings/Listeners/TrackLastLogin.php`
- `app/User/Modules/AccountSettings/Requests/AccountSettingsUpdateRequest.php`

**validateCommand:** `rtk git diff --check && rtk php artisan route:list --except-vendor --path=user`

### TASK-026: Retirar app/User anterior — lote 2/4

Eliminar solo los originales cuya copia nueva existe y después del corte global. Mantener database/migrations iniciales.

**Type:** cleanup  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 originales de este lote desaparecen y las copias bajo app/Modules/User permanecen.
- [ ] Providers y rutas continúan cargando desde app/Modules/User.
- [ ] Caso límite: se conservan migraciones iniciales globales y basenames originales de User.

**File copies:**
- Delete `app/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`; preserve `app/Modules/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`
- Delete `app/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`; preserve `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`
- Delete `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`; preserve `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`
- Delete `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`; preserve `app/Modules/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`
- Delete `app/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`; preserve `app/Modules/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`
- Delete `app/User/Modules/AccountStatus/Services/AccountStatusService.php`; preserve `app/Modules/User/Modules/AccountStatus/Services/AccountStatusService.php`
- Delete `app/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`
- Delete `app/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`
- Delete `app/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`
- Delete `app/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`
- Delete `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- Delete `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`; preserve `app/Modules/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- Delete `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php`; preserve `app/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.php`
- Delete `app/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`; preserve `app/Modules/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`
- Delete `app/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`; preserve `app/Modules/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`
- Delete `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`; preserve `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- Delete `app/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`; preserve `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`
- Delete `app/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`; preserve `app/Modules/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`
- Delete `app/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`
- Delete `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**Files to delete:**
- `app/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`
- `app/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`
- `app/User/Modules/AccountStatus/Services/AccountStatusService.php`
- `app/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`
- `app/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`
- `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php`
- `app/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`
- `app/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`
- `app/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`
- `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**writeScope:**
- `app/User/Modules/AccountSettings/Resources/AccountSettingsResource.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountDeletionPostsTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsSummaryTest.php`
- `app/User/Modules/AccountSettings/Tests/Crud/AccountSettingsTest.php`
- `app/User/Modules/AccountSettings/Tests/Listeners/TrackLastLoginTest.php`
- `app/User/Modules/AccountStatus/Services/AccountStatusService.php`
- `app/User/Modules/AccountStatus/Tests/Database/AccountStatusMigrationTest.php`
- `app/User/Modules/AccountStatus/Tests/Middleware/EnsureAccountIsActiveTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/AccountStatusChangeTest.php`
- `app/User/Modules/AccountStatus/Tests/Models/UserAccountStatusTest.php`
- `app/User/Modules/AccountStatus/Tests/Seeders/AccountStatusSeederTest.php`
- `app/User/Modules/AccountStatus/Tests/Services/AccountStatusServiceTest.php`
- `app/User/Modules/TwoFactor/Controllers/TwoFactorController.php`
- `app/User/Modules/TwoFactor/Enums/TwoFactorStatus.php`
- `app/User/Modules/TwoFactor/Listeners/TrackRecoveryCodesRegeneration.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorDisableRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRegenerateRecoveryCodesRequest.php`
- `app/User/Modules/TwoFactor/Requests/TwoFactorRequest.php`
- `app/User/Modules/TwoFactor/Tests/Browser/TwoFactorActivationBrowserTest.php`
- `app/User/Modules/TwoFactor/Tests/Factories/UserFactoryTwoFactorStatesTest.php`

**validateCommand:** `rtk git diff --check && rtk php artisan route:list --except-vendor --path=user`

### TASK-027: Retirar app/User anterior — lote 3/4

Eliminar solo los originales cuya copia nueva existe y después del corte global. Mantener database/migrations iniciales.

**Type:** cleanup  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 20 originales de este lote desaparecen y las copias bajo app/Modules/User permanecen.
- [ ] Providers y rutas continúan cargando desde app/Modules/User.
- [ ] Caso límite: se conservan migraciones iniciales globales y basenames originales de User.

**File copies:**
- Delete `app/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`
- Delete `app/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`
- Delete `app/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`
- Delete `app/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`; preserve `app/Modules/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`
- Delete `app/User/Policies/UserPolicy.php`; preserve `app/Modules/User/Policies/UserPolicy.php`
- Delete `app/User/Preferences/Controllers/PreferenceController.php`; preserve `app/Modules/User/Preferences/Controllers/PreferenceController.php`
- Delete `app/User/Profile/Controllers/ProfileController.php`; preserve `app/Modules/User/Profile/Controllers/ProfileController.php`
- Delete `app/User/Providers/UserEventServiceProvider.php`; preserve `app/Modules/User/Providers/UserEventServiceProvider.php`
- Delete `app/User/Providers/UserRouteServiceProvider.php`; preserve `app/Modules/User/Providers/UserRouteServiceProvider.php`
- Delete `app/User/Providers/UserServiceProvider.php`; preserve `app/Modules/User/Providers/UserServiceProvider.php`
- Delete `app/User/Requests/UserImageUpdateRequest.php`; preserve `app/Modules/User/Requests/UserImageUpdateRequest.php`
- Delete `app/User/Requests/UserUpdateRequest.php`; preserve `app/Modules/User/Requests/UserUpdateRequest.php`
- Delete `app/User/Resources/UserResource.php`; preserve `app/Modules/User/Resources/UserResource.php`
- Delete `app/User/Tests/Crud/UserImageUpdateTest.php`; preserve `app/Modules/User/Tests/Crud/UserImageUpdateTest.php`
- Delete `app/User/Tests/Factories/UserFactoryTest.php`; preserve `app/Modules/User/Tests/Factories/UserFactoryTest.php`
- Delete `app/User/Tests/Models/UserSerializationTest.php`; preserve `app/Modules/User/Tests/Models/UserSerializationTest.php`
- Delete `app/User/Tests/Notifications/UserNotificationChannelTest.php`; preserve `app/Modules/User/Tests/Notifications/UserNotificationChannelTest.php`
- Delete `app/User/routes/preference.php`; preserve `app/Modules/User/routes/preference.php`
- Delete `app/User/routes/profile.php`; preserve `app/Modules/User/routes/profile.php`
- Delete `app/User/routes/routes.php`; preserve `app/Modules/User/routes/routes.php`

**Files to delete:**
- `app/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`
- `app/User/Policies/UserPolicy.php`
- `app/User/Preferences/Controllers/PreferenceController.php`
- `app/User/Profile/Controllers/ProfileController.php`
- `app/User/Providers/UserEventServiceProvider.php`
- `app/User/Providers/UserRouteServiceProvider.php`
- `app/User/Providers/UserServiceProvider.php`
- `app/User/Requests/UserImageUpdateRequest.php`
- `app/User/Requests/UserUpdateRequest.php`
- `app/User/Resources/UserResource.php`
- `app/User/Tests/Crud/UserImageUpdateTest.php`
- `app/User/Tests/Factories/UserFactoryTest.php`
- `app/User/Tests/Models/UserSerializationTest.php`
- `app/User/Tests/Notifications/UserNotificationChannelTest.php`
- `app/User/routes/preference.php`
- `app/User/routes/profile.php`
- `app/User/routes/routes.php`

**writeScope:**
- `app/User/Modules/TwoFactor/Tests/Seeders/UserSeederTwoFactorTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorDisableTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorRecoveryCodesTest.php`
- `app/User/Modules/TwoFactor/Tests/TwoFactorSettingsTest.php`
- `app/User/Policies/UserPolicy.php`
- `app/User/Preferences/Controllers/PreferenceController.php`
- `app/User/Profile/Controllers/ProfileController.php`
- `app/User/Providers/UserEventServiceProvider.php`
- `app/User/Providers/UserRouteServiceProvider.php`
- `app/User/Providers/UserServiceProvider.php`
- `app/User/Requests/UserImageUpdateRequest.php`
- `app/User/Requests/UserUpdateRequest.php`
- `app/User/Resources/UserResource.php`
- `app/User/Tests/Crud/UserImageUpdateTest.php`
- `app/User/Tests/Factories/UserFactoryTest.php`
- `app/User/Tests/Models/UserSerializationTest.php`
- `app/User/Tests/Notifications/UserNotificationChannelTest.php`
- `app/User/routes/preference.php`
- `app/User/routes/profile.php`
- `app/User/routes/routes.php`

**validateCommand:** `rtk git diff --check && rtk php artisan route:list --except-vendor --path=user`

### TASK-028: Retirar app/User anterior — lote 4/4

Eliminar solo los originales cuya copia nueva existe y después del corte global. Mantener database/migrations iniciales.

**Type:** cleanup  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P1  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 2 originales de este lote desaparecen y las copias bajo app/Modules/User permanecen.
- [ ] Providers y rutas continúan cargando desde app/Modules/User.
- [ ] Caso límite: se conservan migraciones iniciales globales y basenames originales de User.

**File copies:**
- Delete `app/User/routes/security.php`; preserve `app/Modules/User/routes/security.php`
- Delete `app/User/routes/user.php`; preserve `app/Modules/User/routes/user.php`

**Files to delete:**
- `app/User/routes/security.php`
- `app/User/routes/user.php`

**writeScope:**
- `app/User/routes/security.php`
- `app/User/routes/user.php`

**validateCommand:** `rtk git diff --check && rtk php artisan route:list --except-vendor --path=user`

### TASK-029: Regenerar acciones Wayfinder para App/Modules/User

Regenerar helpers con la configuración del repo tras el corte de providers; no editar el output manualmente.

**Type:** frontend  
**Effort:** M  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Wayfinder produce los 16 archivos esperados bajo App/Modules/User y actualiza el barrel App/Modules.
- [ ] La generación usa --with-form y resources/js/shared/wayfinder.
- [ ] Caso límite: firmas y formularios de rutas se conservan y no cambia otro módulo.

**writeScope:**
- `resources/js/shared/wayfinder/actions/App/Modules/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Controllers/UserController.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/AccountSettings/Controllers/AccountSettingsController.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/AccountSettings/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/AccountSettings/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/TwoFactor/Controllers/TwoFactorController.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/TwoFactor/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/TwoFactor/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Modules/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Preferences/Controllers/PreferenceController.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Preferences/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Preferences/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Profile/Controllers/ProfileController.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Profile/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/Profile/index.ts`
- `resources/js/shared/wayfinder/actions/App/Modules/User/index.ts`

**validateCommand:** `rtk php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction && rtk git diff --check`

### TASK-030: Actualizar imports React de perfil, inicio y configuración

Apuntar los cinco consumidores React observados a las acciones User regeneradas.

**Type:** frontend  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-029  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los cinco archivos React usan acciones de App/Modules/User.
- [ ] Perfil, cuenta, preferencias e imagen conservan payloads, URLs y comportamiento.
- [ ] Caso límite: ningún import activo apunta a App/User y los formularios siguen tipados.

**writeScope:**
- `resources/js/modules/profile/hooks/useUserImageUpload.ts`
- `resources/js/modules/home/data/homeProfileItems.ts`
- `resources/js/modules/setting/modules/accountSettings/components/AccountSettingsDeleteDialog.tsx`
- `resources/js/modules/setting/modules/accountSettings/components/AccountSettingsProfileForm.tsx`
- `resources/js/modules/setting/shared/components/SettingSidebar.tsx`

**validateCommand:** `! rtk rg -n -F 'actions/App/User/' resources/js/modules/profile/hooks/useUserImageUpload.ts resources/js/modules/home/data/homeProfileItems.ts resources/js/modules/setting/modules/accountSettings/components/AccountSettingsDeleteDialog.tsx resources/js/modules/setting/modules/accountSettings/components/AccountSettingsProfileForm.tsx resources/js/modules/setting/shared/components/SettingSidebar.tsx && rtk git diff --check`

### TASK-031: Eliminar helpers Wayfinder obsoletos de App/User

Después de regenerar helpers nuevos y cambiar React, retirar el árbol generado antiguo sin editar su contenido.

**Type:** cleanup  
**Effort:** S  
**Agent:** react-vite-tailwind-engineer  
**Priority:** P1  
**Depends on:** TASK-030  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los 16 helpers antiguos de App/User ya no existen.
- [ ] Los imports activos usan App/Modules/User y se conservan acciones de perfil, preferencias, cuenta y TwoFactor.
- [ ] Caso límite: no se elimina ningún helper de Auth, Admin, Home u otro módulo.

**Files to delete:**
- `resources/js/shared/wayfinder/actions/App/User/Controllers/UserController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/Controllers/AccountSettingsController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/Controllers/TwoFactorController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/Controllers/PreferenceController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/Controllers/ProfileController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/index.ts`

**writeScope:**
- `resources/js/shared/wayfinder/actions/App/User/Controllers/UserController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/Controllers/AccountSettingsController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/AccountSettings/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/Controllers/TwoFactorController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/TwoFactor/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Modules/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/Controllers/PreferenceController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Preferences/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/Controllers/ProfileController.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/Controllers/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/Profile/index.ts`
- `resources/js/shared/wayfinder/actions/App/User/index.ts`

**validateCommand:** `! rtk rg --files resources/js/shared/wayfinder/actions/App/User && rtk npm run types`

### TASK-032: Extraer cambio autenticado a UpdatePasswordAction

La Action coordina transacción, hash y revocación vía TrustedDeviceService. El controller conserva endpoint/respuesta y PasswordUpdated se emite tras el éxito.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] UpdatePasswordAction es invocada por PasswordController y persiste password + revocación dentro de una transacción.
- [ ] Validación, flash, redirect y PasswordUpdated mantienen el contrato actual.
- [ ] Caso límite: fallo de revocación revierte el password y un request inválido no emite evento.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Actions/UpdatePasswordAction.php`
- `app/Modules/Auth/Modules/Password/Controllers/PasswordController.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`

**validateCommand:** `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`

**Notes:** Laravel resuelve la Action concreta por autowiring; no requiere registrar provider.

### TASK-033: Extraer reset por token a ResetPasswordAction

La Action conserva hash, rotación de remember_token y revocación en una transacción. PasswordNewController conserva Password broker, respuesta y evento PasswordReset.

**Type:** feature  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] ResetPasswordAction corre solo en el callback exitoso de Password::reset y realiza la escritura atómica.
- [ ] PasswordReset, redirect de éxito y errores de token/email inválidos permanecen iguales.
- [ ] Caso límite: token inválido no muta password, remember_token ni trusted devices.

**writeScope:**
- `app/Modules/Auth/Modules/Password/Actions/ResetPasswordAction.php`
- `app/Modules/Auth/Modules/Password/Controllers/PasswordNewController.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`

**validateCommand:** `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`

### TASK-034: Retirar PasswordTrustedDeviceRevoker

Eliminar el wrapper de una sola llamada y ajustar su prueba de integración para cubrir los dos flujos mediante Actions.

**Type:** cleanup  
**Effort:** S  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-032, TASK-033  
**Review:** codex

**Acceptance Criteria:**
- [ ] No quedan referencias a PasswordTrustedDeviceRevoker; ambas Actions llaman TrustedDeviceService.
- [ ] Las pruebas mantienen revocación/auditoría, metadata de request e aislamiento de usuarios.
- [ ] Caso límite: un error transaccional no deja password ni dispositivos parcialmente actualizados.

**Files to delete:**
- `app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php`

**writeScope:**
- `app/Modules/Auth/Modules/Password/Services/PasswordTrustedDeviceRevoker.php`
- `app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`

**validateCommand:** `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`

### TASK-035: Centralizar User autenticado en TrustedDeviceController

Extraer request->user(), validación de User y abort 401 a un helper privado tipado y usarlo en los siete handlers; completar sus pruebas no autenticadas.

**Type:** refactor  
**Effort:** M  
**Agent:** laravel-senior-engineer  
**Priority:** P2  
**Depends on:** TASK-024  
**Review:** codex

**Acceptance Criteria:**
- [ ] Los siete handlers usan el helper común y dejan de repetir resolución/comprobación de usuario.
- [ ] Se conservan #[Authorize], respuestas 404 y llamadas a TrustedDeviceService.
- [ ] Caso límite: las siete rutas responden 401 sin invocar el servicio si no existe User autenticado.

**writeScope:**
- `app/Modules/Auth/Modules/TrustedDevice/Controllers/TrustedDeviceController.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php`
- `app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`

**validateCommand:** `rtk php -d memory_limit=512M vendor/bin/pest --compact app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`

### TASK-036: Actualizar README, reglas y documentación activa de arquitectura

Sincronizar README, mapas, instrucciones de agentes y docs backend/frontend/User/Auth/Content/Infrastructure. Describir app/Modules/User, corregir Home/Friendship y documentar convivencia de Actions y Services.

**Type:** documentation  
**Effort:** M  
**Agent:** general-purpose  
**Priority:** P1  
**Depends on:** TASK-025, TASK-026, TASK-027, TASK-028, TASK-031, TASK-034, TASK-035  
**Review:** codex

**Acceptance Criteria:**
- [ ] README, mapas, reglas y docs identifican app/Modules/User y describen sus submódulos/tests actuales.
- [ ] Docs Auth distinguen Actions de caso de uso y Services cohesionados/reutilizables; TrustedDeviceService y AccountStatusService siguen Services.
- [ ] Caso límite: ningún doc activo dice que User sigue en arquitectura anterior; los planes SOC históricos quedan intactos.

**writeScope:**
- `README.md`
- `CLAUDE.md`
- `AGENTS.md`
- `.ai/guidelines/laravel/core.blade.php`
- `.claude/skills/social-hub-conventions/SKILL.md`
- `docs/architecture/backend.md`
- `docs/architecture/frontend.md`
- `docs/architecture/infrastructure.md`
- `docs/architecture/modules/user.md`
- `docs/architecture/modules/auth.md`
- `docs/architecture/modules/content.md`

**validateCommand:** `! rtk rg -n -F 'app/User/' README.md CLAUDE.md AGENTS.md .ai/guidelines/laravel/core.blade.php .claude/skills/social-hub-conventions/SKILL.md docs/architecture/backend.md docs/architecture/frontend.md docs/architecture/infrastructure.md docs/architecture/modules/user.md docs/architecture/modules/auth.md docs/architecture/modules/content.md && ! rtk rg -n -F 'App\User' README.md CLAUDE.md AGENTS.md .ai/guidelines/laravel/core.blade.php .claude/skills/social-hub-conventions/SKILL.md docs/architecture/backend.md docs/architecture/frontend.md docs/architecture/infrastructure.md docs/architecture/modules/user.md docs/architecture/modules/auth.md docs/architecture/modules/content.md && rtk git diff --check`

### TASK-037: Ejecutar gates finales backend, frontend y browser

Validar el estado completo. Ejecutar Rector en el orden del repo, revisar su diff, formatear PHP, correr tests/PHPStan, chequeos/build frontend y terminar con composer doctor.

**Type:** validation  
**Effort:** L  
**Agent:** general-purpose  
**Priority:** P0  
**Depends on:** TASK-036  
**Review:** codex

**Acceptance Criteria:**
- [ ] Rector clear-cache, dry-run y process completan en orden; el diff se revisa y Pint formatea PHP modificado.
- [ ] Pasan composer test, composer test:browser, composer phpstan, npm lint:check, npm types y npm build.
- [ ] Caso límite: composer doctor corre último; si falla un gate previo, no se cierra ni se ejecuta doctor después.

**writeScope:**
- (sin archivos; validación end-state)

**validateCommand:** `rtk composer rector-clear-cache && rtk composer rector-dry && rtk composer rector && rtk vendor/bin/pint --dirty --format agent && rtk composer test && rtk composer phpstan && rtk npm run lint:check && rtk npm run types && rtk npm run build && rtk composer test:browser && rtk composer doctor`

**Notes:** Validación end-state sin escritura propia; cualquier diff global de Rector/Pint se incorpora en lotes explícitos de hasta 20 archivos.

## Failure Modes

- Registrar ambos UserServiceProvider duplica rutas/eventos; activar el nuevo solo en el corte.
- Cambiar morph alias user rompe relaciones polimórficas; mantenerlo y comprobarlo.
- Renombrar basenames hace que Laravel no reconozca migraciones aplicadas; revisar migrate:status.
- Borrar Wayfinder antiguo antes de regenerar/cambiar imports deja imports rotos; borrar al final.
- Un reset inválido no debe mutar password, remember_token ni devices; mantener broker/eventos.
- Los lotes intermedios no son deployables; no hacer ship cut antes del corte, retiro, docs y gates.
- Rector/Pint pueden generar diffs globales; revisarlos y distribuir cambios en tareas explícitas de hasta 20 archivos.

## Ship Cut

Preparación, lotes namespace y corte forman una sola migración de rama. No integrar durante esos pasos. El primer estado publicable llega tras corte, retiro de app/User/helpers viejos, docs/README, Actions/Auth y gates verdes.

## Test Coverage Map

### User y descubrimiento

- `rtk php artisan route:list --except-vendor --path=user`
- `rtk php artisan test --compact --testsuite=User`
- `rtk php artisan test --compact --testsuite=AccountSettings`
- `rtk php artisan test --compact --testsuite=AccountStatus`
- `rtk php artisan test --compact --testsuite=TwoFactor`
- `rtk composer test:browser`

### Auth password Actions

- `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordUpdateTest.php`
- `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordResetTest.php`
- `rtk php artisan test --compact app/Modules/Auth/Modules/Password/Tests/PasswordTrustedDeviceRevocationTest.php`

### TrustedDevice dedup

- `rtk php -d memory_limit=512M vendor/bin/pest --compact app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceUpdateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceRenewTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceStoreTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceDestroyAllTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Lifecycle/TrustedDeviceReactivateTest.php app/Modules/Auth/Modules/TrustedDevice/Tests/Crud/TrustedDeviceForceDestroyTest.php`

### Frontend/Wayfinder

- `rtk php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction`
- `rtk npm run lint:check`
- `rtk npm run types`
- `rtk npm run build`

### Backend gates

- `rtk composer rector-clear-cache`
- `rtk composer rector-dry`
- `rtk composer rector`
- `rtk vendor/bin/pint --dirty --format agent`
- `rtk composer test`
- `rtk composer phpstan`
- `rtk composer doctor (último gate; sin comprobaciones posteriores)`

## Execution Summary

- **Tasks:** 37.
- **Critical path:** Preparar User en app/Modules/User → Actualizar 361 referencias en 19 lotes → TASK-024 → TASK-029 → TASK-030 → TASK-031 → TASK-036 → TASK-037.
- **Maximum write scope:** 20 files per task, only for SOC-103.
- **Parallel layers:**
  - Cuatro lotes de preparación en paralelo.
  - Diecinueve lotes de consumidores en paralelo tras preparar User.
  - Cuatro lotes de retiro en paralelo después del corte.
  - UpdatePasswordAction, ResetPasswordAction y deduplicación TrustedDevice en paralelo tras el corte.

## Task Dependencies

```mermaid
flowchart TD
  TASK-001["TASK-001: Preparar app/Modules/User — lote 1/4"]
  TASK-002["TASK-002: Preparar app/Modules/User — lote 2/4"]
  TASK-003["TASK-003: Preparar app/Modules/User — lote 3/4"]
  TASK-004["TASK-004: Preparar app/Modules/User — lote 4/4"]
  TASK-005["TASK-005: Actualizar referencias User en módulos — lote 1/19"]
  TASK-006["TASK-006: Actualizar referencias User en módulos — lote 2/19"]
  TASK-007["TASK-007: Actualizar referencias User en módulos — lote 3/19"]
  TASK-008["TASK-008: Actualizar referencias User en módulos — lote 4/19"]
  TASK-009["TASK-009: Actualizar referencias User en módulos — lote 5/19"]
  TASK-010["TASK-010: Actualizar referencias User en módulos — lote 6/19"]
  TASK-011["TASK-011: Actualizar referencias User en módulos — lote 7/19"]
  TASK-012["TASK-012: Actualizar referencias User en módulos — lote 8/19"]
  TASK-013["TASK-013: Actualizar referencias User en módulos — lote 9/19"]
  TASK-014["TASK-014: Actualizar referencias User en módulos — lote 10/19"]
  TASK-015["TASK-015: Actualizar referencias User en módulos — lote 11/19"]
  TASK-016["TASK-016: Actualizar referencias User en módulos — lote 12/19"]
  TASK-017["TASK-017: Actualizar referencias User en módulos — lote 13/19"]
  TASK-018["TASK-018: Actualizar referencias User en módulos — lote 14/19"]
  TASK-019["TASK-019: Actualizar referencias User en módulos — lote 15/19"]
  TASK-020["TASK-020: Actualizar referencias User en módulos — lote 16/19"]
  TASK-021["TASK-021: Actualizar referencias User en módulos — lote 17/19"]
  TASK-022["TASK-022: Actualizar referencias User en módulos — lote 18/19"]
  TASK-023["TASK-023: Actualizar referencias User en módulos — lote 19/19"]
  TASK-024["TASK-024: Cortar providers, bindings, morph map y descubrimiento de tests"]
  TASK-025["TASK-025: Retirar app/User anterior — lote 1/4"]
  TASK-026["TASK-026: Retirar app/User anterior — lote 2/4"]
  TASK-027["TASK-027: Retirar app/User anterior — lote 3/4"]
  TASK-028["TASK-028: Retirar app/User anterior — lote 4/4"]
  TASK-029["TASK-029: Regenerar acciones Wayfinder para App/Modules/User"]
  TASK-030["TASK-030: Actualizar imports React de perfil, inicio y configuración"]
  TASK-031["TASK-031: Eliminar helpers Wayfinder obsoletos de App/User"]
  TASK-032["TASK-032: Extraer cambio autenticado a UpdatePasswordAction"]
  TASK-033["TASK-033: Extraer reset por token a ResetPasswordAction"]
  TASK-034["TASK-034: Retirar PasswordTrustedDeviceRevoker"]
  TASK-035["TASK-035: Centralizar User autenticado en TrustedDeviceController"]
  TASK-036["TASK-036: Actualizar README, reglas y documentación activa de arquitectura"]
  TASK-037["TASK-037: Ejecutar gates finales backend, frontend y browser"]
  TASK-001 --> TASK-005
  TASK-002 --> TASK-005
  TASK-003 --> TASK-005
  TASK-004 --> TASK-005
  TASK-001 --> TASK-006
  TASK-002 --> TASK-006
  TASK-003 --> TASK-006
  TASK-004 --> TASK-006
  TASK-001 --> TASK-007
  TASK-002 --> TASK-007
  TASK-003 --> TASK-007
  TASK-004 --> TASK-007
  TASK-001 --> TASK-008
  TASK-002 --> TASK-008
  TASK-003 --> TASK-008
  TASK-004 --> TASK-008
  TASK-001 --> TASK-009
  TASK-002 --> TASK-009
  TASK-003 --> TASK-009
  TASK-004 --> TASK-009
  TASK-001 --> TASK-010
  TASK-002 --> TASK-010
  TASK-003 --> TASK-010
  TASK-004 --> TASK-010
  TASK-001 --> TASK-011
  TASK-002 --> TASK-011
  TASK-003 --> TASK-011
  TASK-004 --> TASK-011
  TASK-001 --> TASK-012
  TASK-002 --> TASK-012
  TASK-003 --> TASK-012
  TASK-004 --> TASK-012
  TASK-001 --> TASK-013
  TASK-002 --> TASK-013
  TASK-003 --> TASK-013
  TASK-004 --> TASK-013
  TASK-001 --> TASK-014
  TASK-002 --> TASK-014
  TASK-003 --> TASK-014
  TASK-004 --> TASK-014
  TASK-001 --> TASK-015
  TASK-002 --> TASK-015
  TASK-003 --> TASK-015
  TASK-004 --> TASK-015
  TASK-001 --> TASK-016
  TASK-002 --> TASK-016
  TASK-003 --> TASK-016
  TASK-004 --> TASK-016
  TASK-001 --> TASK-017
  TASK-002 --> TASK-017
  TASK-003 --> TASK-017
  TASK-004 --> TASK-017
  TASK-001 --> TASK-018
  TASK-002 --> TASK-018
  TASK-003 --> TASK-018
  TASK-004 --> TASK-018
  TASK-001 --> TASK-019
  TASK-002 --> TASK-019
  TASK-003 --> TASK-019
  TASK-004 --> TASK-019
  TASK-001 --> TASK-020
  TASK-002 --> TASK-020
  TASK-003 --> TASK-020
  TASK-004 --> TASK-020
  TASK-001 --> TASK-021
  TASK-002 --> TASK-021
  TASK-003 --> TASK-021
  TASK-004 --> TASK-021
  TASK-001 --> TASK-022
  TASK-002 --> TASK-022
  TASK-003 --> TASK-022
  TASK-004 --> TASK-022
  TASK-001 --> TASK-023
  TASK-002 --> TASK-023
  TASK-003 --> TASK-023
  TASK-004 --> TASK-023
  TASK-001 --> TASK-024
  TASK-002 --> TASK-024
  TASK-003 --> TASK-024
  TASK-004 --> TASK-024
  TASK-005 --> TASK-024
  TASK-006 --> TASK-024
  TASK-007 --> TASK-024
  TASK-008 --> TASK-024
  TASK-009 --> TASK-024
  TASK-010 --> TASK-024
  TASK-011 --> TASK-024
  TASK-012 --> TASK-024
  TASK-013 --> TASK-024
  TASK-014 --> TASK-024
  TASK-015 --> TASK-024
  TASK-016 --> TASK-024
  TASK-017 --> TASK-024
  TASK-018 --> TASK-024
  TASK-019 --> TASK-024
  TASK-020 --> TASK-024
  TASK-021 --> TASK-024
  TASK-022 --> TASK-024
  TASK-023 --> TASK-024
  TASK-024 --> TASK-025
  TASK-024 --> TASK-026
  TASK-024 --> TASK-027
  TASK-024 --> TASK-028
  TASK-024 --> TASK-029
  TASK-029 --> TASK-030
  TASK-030 --> TASK-031
  TASK-024 --> TASK-032
  TASK-024 --> TASK-033
  TASK-032 --> TASK-034
  TASK-033 --> TASK-034
  TASK-024 --> TASK-035
  TASK-025 --> TASK-036
  TASK-026 --> TASK-036
  TASK-027 --> TASK-036
  TASK-028 --> TASK-036
  TASK-031 --> TASK-036
  TASK-034 --> TASK-036
  TASK-035 --> TASK-036
  TASK-036 --> TASK-037
```

## Dependency Map

```json
{
  "TASK-001": [],
  "TASK-002": [],
  "TASK-003": [],
  "TASK-004": [],
  "TASK-005": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-006": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-007": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-008": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-009": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-010": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-011": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-012": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-013": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-014": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-015": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-016": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-017": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-018": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-019": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-020": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-021": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-022": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-023": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004"
  ],
  "TASK-024": [
    "TASK-001",
    "TASK-002",
    "TASK-003",
    "TASK-004",
    "TASK-005",
    "TASK-006",
    "TASK-007",
    "TASK-008",
    "TASK-009",
    "TASK-010",
    "TASK-011",
    "TASK-012",
    "TASK-013",
    "TASK-014",
    "TASK-015",
    "TASK-016",
    "TASK-017",
    "TASK-018",
    "TASK-019",
    "TASK-020",
    "TASK-021",
    "TASK-022",
    "TASK-023"
  ],
  "TASK-025": [
    "TASK-024"
  ],
  "TASK-026": [
    "TASK-024"
  ],
  "TASK-027": [
    "TASK-024"
  ],
  "TASK-028": [
    "TASK-024"
  ],
  "TASK-029": [
    "TASK-024"
  ],
  "TASK-030": [
    "TASK-029"
  ],
  "TASK-031": [
    "TASK-030"
  ],
  "TASK-032": [
    "TASK-024"
  ],
  "TASK-033": [
    "TASK-024"
  ],
  "TASK-034": [
    "TASK-032",
    "TASK-033"
  ],
  "TASK-035": [
    "TASK-024"
  ],
  "TASK-036": [
    "TASK-025",
    "TASK-026",
    "TASK-027",
    "TASK-028",
    "TASK-031",
    "TASK-034",
    "TASK-035"
  ],
  "TASK-037": [
    "TASK-036"
  ]
}
```
