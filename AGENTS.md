<!-- intent-skills:start -->
## Skill Loading

Before editing files for a substantial task:
- Run `npx @tanstack/intent@latest list` from the workspace root to see available local skills.
- If a listed skill matches the task, run `npx @tanstack/intent@latest load <package>#<skill>` before changing files.
- Use the loaded `SKILL.md` guidance while making the change.
- Monorepos: when working across packages, run the skill check from the workspace root and prefer the local skill for the package being changed.
- Multiple matches: prefer the most specific local skill for the package or concern you are changing; load additional skills only when the task spans multiple packages or concerns.
<!-- intent-skills:end -->

## Agent Skill Security

Follow [`docs/development/agent-skills.md`](docs/development/agent-skills.md):

- Before you install or update an agent skill, review its source and its files. Never do it unless the user asked for it.
- Before **each use** of a skill or command that runs a package with `@latest` (`shadcn`, `modern-web-guidance`, `react-doctor`, `@tanstack/intent` or any other), check that the published version is not compromised. If it is new, review it first; if you cannot check it, do not run it and tell the user.
- Check `shadcn` before you load its skill, because loading it already runs `npx shadcn@latest info`.

<laravel-boost-guidelines>
=== .ai/rector/core rules ===

# Rector

- Los agentes de IA DEBEN ejecutar `composer rector-clear-cache`, después `composer rector-dry` y después `composer rector` en toda tarea que modifique archivos PHP, aunque el cambio no sea un refactor grande.
- Limpia la caché de Rector (`composer rector-clear-cache`) antes de `composer rector-dry`: la caché local (`storage/rector`) puede dar un resultado limpio mientras el CI sí marca cambios. Ejecuta Rector sobre todo el proyecto, sin rutas parciales, para que las reglas de renombrado resuelvan los tipos de otros archivos.
- `composer rector` es un gate obligatorio y debe aplicarse automáticamente después de revisar el resultado de `composer rector-dry`; no requiere aprobación adicional del usuario.

=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.5. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

### Data and Resources

- Use `spatie/laravel-data` classes under `app/**/Data/` for typed request filters, input objects, and internal structures that do not represent Eloquent models.
- Use Laravel `JsonResource` classes under `app/**/Resources/` to serialize Eloquent models for Inertia or API output.
- Do not duplicate a model transformation in both a Data class and a Resource.

### Admin: Filament and Spatie Permission

- The current installed packages are `filament/filament` v5.12.7, `filament/spatie-laravel-media-library-plugin` v5.12.7 (approved in SOC-61 for the announcement image fields), `bezhansalleh/filament-language-switch` v5.1.0 (approved in SOC-65 for the panel's language switch), `spatie/laravel-translatable` v6.15.2 (approved in SOC-89 for the announcement translations; its Filament plugin is not installed), `spatie/laravel-permission` v8.6.6, and, approved in SOC-94 for system monitoring, `spatie/laravel-health` v1.43.0 (the health checks behind the panel's own Health page; its Filament plugin was removed in SOC-106), `spatie/laravel-schedule-monitor` v4.3.5 (the Scheduled tasks page), `laravel/horizon` v5.52.0 (the Redis queue, outside the panel), `laravel/nightwatch` v1.30.7 (installed, off until `NIGHTWATCH_ENABLED`) and, approved in SOC-95 for the health check notices to Slack, `laravel/slack-notification-channel` v3.12.0, and, approved in SOC-101 for the monitoring reports in PDF, `spatie/laravel-pdf` v2.14.0 with `chrome-php/chrome` v1.17.1 (its Chrome driver); all are direct Composer dependencies. The charts of those reports use `chart.js` (npm, approved in SOC-101), only in `resources/js/reports/`.
- Admin panel code belongs under `app/Modules/Admin/`. `AdminPanelProvider` is registered in `bootstrap/providers.php` and discovers Filament classes from `app/Modules/Admin/Filament/`; Filament owns the panel routes, so do not add duplicate module routes for them. Follow Filament's per-resource hierarchy (`Filament/Resources/<PluralModel>/` with `Pages/`, `Schemas/`, `Tables/`); a custom page that is not a resource mirrors it in `Filament/Pages/<Section>/` (extra pages in `Pages/` with Filament's names, such as `ViewScheduledTask`), keep shared behavior in `Concerns/` traits, and keep `Console/Commands/` and `Filament/Widgets/` for classes that are registered or discovered (`.ai/rules/backend.md`).
- The `admin` session guard authenticates panel requests through the `users` provider; Spatie's `guard_name` `admin` scopes roles and permissions. They are distinct concepts, and `web` remains the default guard. Panel entry requires a verified, non-suspended account, `admin.access` and app-based MFA; `admin.access` alone grants no section.
- `AdminRole` (system roles) and `AdminPermission` are the canonical catalog; administrators can also create custom roles (SOC-70). Use `App\Modules\Admin\Models\Role`, never Spatie's class. Authorization lives in model policies (resources do not override `can*()`, and a read-only policy must deny every write ability). `AdminAuthorizationService` is the only writer of roles and permissions outside seeders.
- Every write of an announcement goes through `AnnouncementService`, only `Announcement::visibleTo()` decides what the application shows (approved announcements only, SOC-64; `shownTo()` caps it per presentation), and the body is rendered only through `Announcement::safeBodyHtml()`.
- Production bootstrap: `php artisan db:seed --class='App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder'`, then `php artisan admin:bootstrap-admin <verified-email> --actor=<verified-email>`. Later changes go through the panel or `admin:user-role` / `admin:role-permissions`; every Admin command requires `--actor=<email>`. Existing administrators never receive new roles automatically: grant them with `admin:user-role grant`.
- Published third-party package migrations stay in the global `database/migrations/`; Admin's application code, seeders and tests stay in the module.
- Details: [`docs/architecture/modules/admin.md`](docs/architecture/modules/admin.md) (roles table, policies, commands, backups, roles in the panel, custom roles) and [`docs/architecture/modules/announcement.md`](docs/architecture/modules/announcement.md).

### Languages

- The admin panel (SOC-65, SOC-66) and the React settings pages (SOC-67) speak Spanish and English. `lang/{en,es}/` at the project root is the only source of translations for PHP and React (never `resources/lang/`, no i18n package, no catalog under `resources/js`).
- Follow the translation rules in `.ai/rules/backend.md` (panel texts and backend texts of translated pages through `TranslatedText::of()`) and `.ai/rules/frontend.md` (`useTranslation()`, `useDateTime()`, keys in `data/*.ts`). Add every key to `en` and `es` together; the parity and hardcoded-text tests fail otherwise.
- Details: [`docs/architecture/i18n.md`](docs/architecture/i18n.md).

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

### Pest Browser

- Module-owned browser tests live in `Tests/Browser/` and use the shared `browser` Pest group and Vite setup from `tests/Pest.php`. The `Browser` suite of `phpunit.xml` finds them with wildcards. After installing project dependencies, provision only Chromium with `npx playwright install chromium`, then run `composer test:browser`; it builds Vite assets once and runs the whole suite. With the assets already built, `composer test:browser-run -- <path>` runs only some of them. The tests use `.env.testing` with the existing `social-hub-testing` database. `composer test` does not read them, so it needs no Node; no alternate database or other browsers are configured. In CI, `backend-code-quality-browser.yml` runs them in three parallel parts.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- Place new module-specific tests under `app/Modules/{Domain}/Tests/` or the owning feature submodule's `Tests/` directory (for example `app/Modules/User/Tests/` and `app/Modules/User/Modules/TwoFactor/Tests/`). Reserve root `tests/` for cross-module and infrastructure tests.
- Register each new module test directory as a suite in `phpunit.xml`; `TestSuiteRegistrationTest` fails if one is missing. Do not add it to `tests/Pest.php`: its wildcards already give every module and feature submodule the base case and shared traits.
- For browser test placement, this project's module-owned `Tests/Browser/` paths and the locations configured in `tests/Pest.php` take precedence over the generic `tests/Browser` example in Laravel Boost's `testing-best-practices` skill. Put browser tests in the owning module's `Tests/Browser/` subdirectory so Pest assigns them to the `browser` group and applies the shared Vite setup; run them with `composer test:browser`. The first browser test of a module also needs `<exclude>` with its `Tests/Browser` path in the suite of that module in `phpunit.xml`; `TestSuiteRegistrationTest` names the line when it is missing.
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== wayfinder/core rules ===

# Laravel Wayfinder

Before generating route helpers, inspect `wayfinder({ path: ... })` in `vite.config.ts` and use that configured output path. In this repository the generated files live under `resources/js/shared/wayfinder/`; import controller actions from `@/shared/wayfinder/actions/` and named routes from `@/shared/wayfinder/routes/`.

After changing Laravel routes or controllers, regenerate helpers with the configured path and form variants:

```bash
php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder --no-interaction
```

Review the generated diff under `resources/js/shared/wayfinder/`, including the route URI and exported alias. Never edit generated files by hand; change the Laravel route or controller and regenerate instead.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Module-specific tests belong in the owning module's `Tests/` directory; after using `make:test`, move the generated file from root `tests/` and register its module directory in `phpunit.xml` when it is new.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- Do not run the complete suite in each task of a plan: only its last task runs it, with `composer test` (`.ai/rules/linear.md`).

## Pest Coverage with Herd

- Run coverage for the complete Pest suite with `herd coverage ./vendor/bin/pest --coverage`. Do not pass a module path: coverage should run across the project.
- PHPUnit's `<source>` configuration in `phpunit.xml` determines which application files are measured; it currently includes `app`.
- If `herd coverage` fails while resolving PHP before Pest starts, run Pest with Herd's PHP binary directly and ensure that binary loads Xdebug with `XDEBUG_MODE=coverage` (or Herd's Xdebug-enabled debug configuration). Treat a wrapper startup failure separately from a Pest test or coverage failure.

## Laravel Doctor

- Run `composer doctor` only in the last task of the plan, after its implementation and all applicable backend gates are complete; it is the final local gate of the whole plan, not of each task. Do not run further checks after it.
- `composer doctor` runs local diagnostics without applying fixes. `composer doctor-ci` is the backend CI workflow command and emits GitHub annotations; use it as a CI gate, not as an intermediate implementation check.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

=== sandermuller/laravel-fluent-validation/core rules ===

## FluentRule Validation

- This project uses `sandermuller/laravel-fluent-validation` for type-safe validation rules. Use `FluentRule::` instead of string rules or `Rule::` where possible.
- FormRequests MUST use `HasFluentRules` trait. Livewire components MUST use `HasFluentValidation` trait.
- Keep `FluentRule` definitions in the FormRequest `rules()` method. Build Laravel Data input DTOs from `$request->validated()` for typed access and mapping; do not define or return `FluentRule` rules from a Data class.
- Do NOT use `->rule('string_rule')` when a native FluentRule method exists. Check the skill references before using escape hatches.
- Available types: `FluentRule::string()`, `integer()`, `numeric()`, `email()`, `date()`, `dateTime()`, `boolean()`, `array()`, `file()`, `image()`, `password()`, `field()`.
- Convenience shortcuts: `FluentRule::url()`, `uuid()`, `ulid()`, `ip()` — shorthand for `FluentRule::string()->url()`, etc.
- `email()` and `password()` use app defaults (`Email::default()`, `Password::default()`). Pass `defaults: false` to opt out.
- All conditional modifiers (`requiredIf`, `excludeIf`, `prohibitedIf`, etc.) accept both `(string $field, ...$values)` AND `(Closure|bool)` — do NOT wrap in `Rule::requiredIf()`.
- For converting validation rules, activate the `fluent-validation-optimize` skill which has a complete method reference.
- For Livewire-specific guidance, activate the `fluent-validation-livewire` skill.

=== spatie/laravel-medialibrary/core rules ===

## Media Library

- `spatie/laravel-medialibrary` associates files with Eloquent models, with support for collections, conversions, and responsive images.
- Always activate the `medialibrary-development` skill when working with media uploads, conversions, collections, responsive images, or any code that uses the `HasMedia` interface or `InteractsWithMedia` trait.

</laravel-boost-guidelines>
