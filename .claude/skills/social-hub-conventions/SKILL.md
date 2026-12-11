---
name: social-hub-conventions
description: "Activate when creating, editing, or reviewing files under app/, resources/js/, database/, tests/, or when running backend/frontend QA commands, and when closing or moving a Linear task to Done. Enforces the project conventions from CLAUDE.md and AGENTS.md: modular domain structure, naming, strict typing, Pint + PHPStan + Rector + PHPUnit gates, Prettier + ESLint + tsc gates, and the Definition of Done (update CLAUDE.md/AGENTS.md/docs, open PR with template, leave summary comment on the Linear issue). Use this skill for any non-trivial code change in social-hub, not just when the user asks for it."
license: MIT
metadata:
  author: social-hub
---

# Social Hub Conventions

This skill is the **actionable index** for the conventions that already live in `CLAUDE.md`, `AGENTS.md`, and `docs/`. Those files are the source of truth; this skill only reminds you of what to do and where to look. Do not duplicate content here.

When you read this skill, the project conventions are already in effect. Treat them as hard rules, not suggestions.

## 1. Structure & naming

### Backend

- **Module architecture (SOC-38, SOC-40, SOC-42).** Domain modules live under `app/Modules/<Domain>/` (namespace `App\Modules\<Domain>\…`). Everything **outside** `app/Modules/` (`app/Providers/`, `app/Http/`, `app/Events/`, `app/Console/`, `app/Support/`, global listeners, policies, middleware) is a global application file. The migration is incremental: **Auth** moved to `app/Modules/Auth/` in SOC-90 (namespace `App\Modules\Auth\…`); **Post**, **Comment**, **Like**, **Friendship**, **Announcement**, **Notification** and **ActivityLog** also live under `app/Modules/<Domain>/` (Friendship was rebuilt in SOC-83); **Admin** is a system module (see the module map in [`CLAUDE.md`](../../../CLAUDE.md)). **Home** and **User** remain at `app/<Domain>/` (the *old architecture*). New domains go under `app/Modules/`.
- **Global infrastructure (SOC-42).** Code that serves several domains or the framework and has no models, routes or business logic of its own is not a module: Artisan commands go in `app/Console/Commands/` (auto-discovered, no provider needed; name `{Purpose}Command` like `MediaLibraryCleanFoldersCommand`), and shared classes that belong to no domain go in `app/Support/` (e.g. `app/Support/MediaLibrary/MediaLibraryCustomPathGenerator.php`, wired in `config/media-library.php`). `app/Support/` was approved as a base folder in SOC-42; any other new base folder still needs explicit approval. Destructive commands use `Illuminate\Console\Prohibitable` and are prohibited in production from `AppServiceProvider::boot()`. Tests for global code live in `tests/Feature/<Area>/`, not in `app/Modules/`; tests that touch the filesystem must redirect `storage_path()`/`public_path()` with `useStoragePath()`/`usePublicPath()` to a temporary directory.
- Each domain owns its controllers, models, requests, resources, routes, providers, factories, seeders, enums, listeners. Paths below written as `app/<Domain>/` apply to the old architecture; a migrated module uses the same layout under `app/Modules/<Domain>/`.
- Each domain registers two providers in `bootstrap/providers.php`:
  - `<Domain>ServiceProvider` — registers the route + event providers.
  - `<Domain>RouteServiceProvider` — extends `Illuminate\Foundation\Support\Providers\RouteServiceProvider`, loads routes from `app/<Domain>/routes/routes.php` under the `web` middleware group.
  - Auth splits routes per concern (`app/Modules/Auth/routes/login.php`, `register.php`, etc.) aggregated by `AuthRouteServiceProvider` in `app/Modules/Auth/Providers/AuthRouteServiceProvider.php`.
- File naming inside a domain:
  - Controllers → `XxxController.php`
  - Form Requests → `XxxRequest.php` (with `HasFluentRules` + `FluentRule::*`)
  - Models in singular under `Models/` (e.g. `app/Modules/Post/Models/Post.php`)
  - Enums under `Enums/`
  - Listeners under any of: `<Domain>/Modules/<Feature>/Listeners/`, `<Domain>/<Feature>/Listeners/`, or `<Domain>/Listeners/`. Confirm via `grep -r "extends Listener" app/` when uncertain.
  - Migrations, factories and seeders under `Database/Migrations/`, `Database/Factories/` and `Database/Seeders/` (Post follows this: `app/Modules/Post/Database/{Factories,Seeders}/`)
  - Module tests under `Tests/` inside the module (`app/Modules/Post/Tests/`, `app/Modules/Comment/Tests/`, `app/Modules/Like/Tests/` for migrated modules), grouped by responsibility (`Crud/`, `Models/`, `Requests/`, `Resources/`, `Database/`, `Security/`, …) and registered in `phpunit.xml` + `tests/Pest.php`
- PSR-4 namespace must match the path. Every PHP file starts with `declare(strict_types=1);`.
- Typed class constants: `private const string NAME = '...';` (see `FortifyServiceProvider`).
- **No single-letter variable names** in PHP or TypeScript. Use a full descriptive word (`$candidate`, `$device`, `$browserFilter`, `deviceTypeFilter`). Single-letter closure parameters like `$v`, `$i`, `$e` are forbidden — they force the reader to decode intent from context. The only acceptable exception is a numeric `for` loop counter. Mirrors the Laravel Boost foundation rule but is enforced more strictly because the rule was being violated in practice.
- Create files with the appropriate `php artisan make:*` command (`--no-interaction`). Don't hand-author migrations, models, requests, controllers, or tests when a generator exists.
- **Submodule convention — old architecture** (`app/<Domain>/Modules/<Feature>/`) — established in SOC-14. Do not confuse it with the top-level `app/Modules/`: User still uses this layout; Auth moved to `app/Modules/Auth/` and keeps its feature submodules under `app/Modules/Auth/Modules/<Feature>/` (for example, `TrustedDevice/`). The current old-architecture example is `app/User/Modules/TwoFactor/`. A feature submodule mirrors the parent module feature-side layout (`Controllers/`, `Requests/`, `Listeners/`, `Resources/`, `Concerns/`) but **does not duplicate providers, models, routes, migrations, or factories** — those stay shared at the parent. Extraction rule of thumb: the feature owns its own event listeners, or has 3+ controllers/requests of its own.
- **Route and input hardening (SOC-40).** The route placeholder must match the controller's typed parameter name when using implicit enum/model binding (`{commentType}` ↔ `CommentType $commentType`; Rector renames parameters to match their type, so fix the route, not the parameter). Routes that write data get `throttle`; when a module has several throttled routes pass a prefix as the third argument (`throttle:6,1,comments.store`) because unnamed throttles are keyed by user only. Normalize free-text input in the FormRequest's `prepareForValidation()`. Preload relation counters with `withCount()` and reuse `{relation}_count` in model accessors so listings cost a constant number of queries. Back each fix with a regression test under the module's `Tests/Security/`. Comment threads have a single level with a mention (SOC-41): replying to a reply is flattened to the thread's parent and the replied author is stored server-side in `replied_to_user_id`; never take that user from the request, and preload `repliedToUser:id,name` in listings. **Several actions on one resource (SOC-52):** a module groups them in a single resource-style controller with one method per action (`CommentController::store/update/destroy`, routes declared with `Route::controller(...)->prefix(...)->name(...)` like `app/Modules/Auth/routes/trustedDevice.php`); single-action controllers stay invokable. Changes to a user's own record are authorized with a policy registered via `#[UsePolicy]` and applied with `#[Authorize('<ability>', '<routeParameter>')]` on the method, so a stranger gets 403 before validation. Deleting a record that has dependants is decided explicitly (soft delete with a tombstone when it has replies, hard delete with its likes otherwise, all inside `DB::transaction`) because `likes` has no foreign key; adding `SoftDeletes` changes the default queries of every module and of the Admin panel, so run the full suite (`php -d memory_limit=2G vendor/bin/pest`) and update tests that used `delete()` as a hard delete. Resource flags that depend on the viewer (`isMine`, `likedByMe`) are computed from loaded attributes, never with a Gate query per row. **Engagement counters (SOC-50):** a listing that shows counts or "liked by me" loads them in the same query (`Post::withEngagementFor($user)` with correlated subqueries, `withCount`, `withExists`) and has a constant-query-count test; a max length shared with the frontend lives in a model constant (`Comment::CONTENT_MAX_LENGTH`) mirrored in `modules/comment/constants/commentContent.ts`, so change both; a toggle that serves several likeables is one controller with one method per likeable (`LikeController::toggleComment/togglePost`) and the frontend reuses `shared/hooks/useLikeToggle` and `shared/components/form/CharacterCounter`.
- See [`CLAUDE.md`](../../../CLAUDE.md) "Conventions" (module wiring) and "Invariants and traps" for the canonical references, and the module's own document in [`docs/architecture/modules/`](../../../docs/architecture/modules/) for its models and relations.

### Frontend

- `resources/js/modules/<domain>/` mirrors the PHP domains. The shape varies per domain but the common pattern is: a barrel `index.ts` re-exporting the domain's page components, types, hooks, and assets; plus per-domain folders like `components/`, `types/`, `hooks/`, `assets/`, `enums/`. Some domains split by feature into subfolders (e.g. `modules/auth/{login,password,register,layouts}/`, plus top-level page files like `TwoFactorChallenge.tsx` and `VerifyEmail.tsx`). Example: `app/Modules/Post/` ↔ `resources/js/modules/post/`.
- Shared code under `resources/js/shared/`:
  - `components/shadcn/ui/` — shadcn primitives (style `new-york`, base `neutral`, see `components.json`)
  - `components/`, `hooks/`, `lib/`, `types/`, `assets/`, `enums/`, `utils/`, `pages/`
  - `wayfinder/` — **auto-generated** by the Vite plugin (`@laravel/vite-plugin-wayfinder`, output path in `vite.config.ts`). Never edit by hand; gitignored, so it only exists after the first `npm run dev` / `npm run build` or `php artisan wayfinder:generate --with-form --path=resources/js/shared/wayfinder`. Generated paths mirror the PHP namespace: migrated modules appear under `actions/App/Modules/<Domain>/…`, old-architecture domains under `actions/App/<Domain>/…`; after moving a module, regenerate and update the imports.
- Naming:
  - Components & pages `.tsx` → `PascalCase.tsx`
  - Types, hooks, utils `.ts` → `camelCase.ts`
  - shadcn primitives under `shared/components/shadcn/ui/` → `kebab-case.tsx`
- Aliases: `@/` → `resources/js/` (configured in `tsconfig.json`).
- Routes: import from `@/shared/wayfinder/actions/` (controllers) and `@/shared/wayfinder/routes/` (named routes) — these are the canonical output paths set by `@laravel/vite-plugin-wayfinder` in `vite.config.ts` and confirmed by the `importOrder` in `.prettierrc`. Never hardcode URLs.
- Import order is enforced by `.prettierrc` via `@trivago/prettier-plugin-sort-imports` — `react`, `@inertiajs/react`, `react-icons` first, then `@/modules`, then `@/shared/...`, then relative. Don't reorder manually.

## 2. Backend QA gates (run in this order)

Always prefix shell commands with `rtk` per [`.github/copilot-instructions.md`](../../../.github/copilot-instructions.md) (the hook lives in `.github/hooks/rtk-rewrite.json`).

```bash
# 1. Format changed files
vendor/bin/pint --dirty --format agent

# 2. Static analysis (level max + type_coverage 100)
composer phpstan

# 3. Rector preview (always required after PHP changes). Clear its cache first and run on the whole project (no paths)
composer rector-clear-cache
composer rector-dry

# 4. Apply Rector changes from the mandatory gate
composer rector

# 5. Run affected tests
php artisan test --compact --filter=testName
# Full suite before closing the PR:
php artisan test --compact
```

Details and rationale for each command: [`docs/development/backend-commands.md`](../../../docs/development/backend-commands.md).

Hard rules:

- AI agents must always run `composer rector-clear-cache`, then `composer rector-dry` and then `composer rector` after modifying PHP, even when the change is not a large refactor. Rector is an automatic mandatory gate and does not require explicit user approval. Rector's local cache (`storage/rector`) can report a clean run while CI (`backend-rector`) still flags files, and a run limited to some paths can miss renames that need types from other files (SOC-41); so always clear the cache first and run it over the whole project.

- Tests are written in Pest. Create with `php artisan make:test --pest {Name}` (add `--unit` for unit tests). Existing PHPUnit-class tests keep working side by side; write new tests in Pest.
- Validation uses `HasFluentRules` + `FluentRule::*` chains. Never string rules, never `Rule::*` when a `FluentRule::` equivalent exists. The `fluent-validation` / `fluent-validation-optimize` skills have the method reference.
- After every meaningful backend change, regenerate Wayfinder (it re-reads routes during `npm run dev` / `npm run build`) and review the diff under `resources/js/shared/wayfinder/`.

## 3. Frontend QA gates (run in this order)

```bash
# 1. Format check (auto-fix with `npm run format`)
npm run format:check

# 2. Lint check (auto-fix with `npm run lint`)
npm run lint:check

# 3. Type check
npm run types
```

Details: [`docs/development/frontend-commands.md`](../../../docs/development/frontend-commands.md).

Hard rules:

- TypeScript errors don't auto-fix — fix them by hand before declaring the change done.
- Both `npm run build` and `npm run build:ssr` must compile before opening the PR.
- Inertia v3 + React 19 + Tailwind v4: prefer server-side data via `Inertia::render()` and typed prop shape definitions in PHPDoc.
- shadcn primitives come from `npx shadcn@latest add <name>`, never copy-pasted from docs.

## 4. Definition of Done — closing a Linear task

Before moving an issue to `Done`, every one of these must be true:

1. **Gates green**: `vendor/bin/pint --dirty --format agent`, `composer phpstan`, `composer rector-clear-cache` (first), `composer rector-dry` (preview), `composer rector` (apply), `php artisan test --compact`, `npm run format:check`, `npm run lint:check`, `npm run types`, `npm run build`, `npm run build:ssr`. CI (SOC-7 backend, SOC-11 frontend) must be green too. Rector is split into two steps on purpose: always preview first, then apply the suggested changes automatically.
2. **Doc sync** — update the docs that the change actually touched:
   - [`CLAUDE.md`](../../../CLAUDE.md) when the change touches: domain structure (the module map), the morph map, package versions, the Wayfinder layout, the project's tooling/conventions, or a non-obvious invariant. Keep it short: no per-task detail.
   - The module's document in [`docs/architecture/modules/`](../../../docs/architecture/modules/) (or [`i18n.md`](../../../docs/architecture/i18n.md) / [`infrastructure.md`](../../../docs/architecture/infrastructure.md)) for the detail of what the task built or changed.
   - [`AGENTS.md`](../../../AGENTS.md) when the change touches: package-specific rules (Inertia, Fortify, Wayfinder, MediaLibrary, FluentValidation, Pint, PHPUnit) or Laravel/React conventions.
   - [`docs/architecture/backend.md`](../../../docs/architecture/backend.md) / [`docs/architecture/frontend.md`](../../../docs/architecture/frontend.md) for architectural changes.
   - [`docs/development/backend-commands.md`](../../../docs/development/backend-commands.md) / [`docs/development/frontend-commands.md`](../../../docs/development/frontend-commands.md) when commands, scripts, or gates change.
3. **PR template**: open the PR using [`../../.github/PULL_REQUEST_TEMPLATE/pull_request_template.md`](../../../.github/PULL_REQUEST_TEMPLATE/pull_request_template.md) (Summary + Changes + Notes sections). Use `but pr new <branch> -F pr_body.md` to attach the filled template in one step — `but pr new -m "..."` only sets the title. Do not skip the linked-issue line, the change summary, or the test plan.
4. **Linear summary**: post a closing comment on the issue mirroring the SOC-13 style — context, decisions (with a small table when applicable), implementation summary, criteria cumplidos (checkbox list), link to the PR. The comment is what reviewers read first; treat it as the deliverable's front page.

If any item above is missing, the change is **not done**. Don't move the issue to `Done` — leave it in `In Progress` and finish the missing step.

## 5. Conventional Commits

This skill (and the commits in this repo) follows [Conventional Commits v1.0.0](https://www.conventionalcommits.org/en/v1.0.0/). Structure:

```
<type>[optional scope]: <description>

[optional body]

[optional footer(s)]
```

**Types used in this repo:**

- `feat` — new feature (ej: `feat(SOC-7): add CI deployment pipeline with GitHub Actions`)
- `fix` — bug fix
- `chore` — maintenance without functional change (ej: `chore(SOC-17): update frontend dependencies npm`)
- `refactor` — internal change without behavior change
- `docs` — docs only
- `style` — formatting only, no code change
- `test` — tests only

**Scope** (optional): Linear ticket ID of the issue being worked on, ej: `SOC-18`, `SOC-13`, `SOC-7`. Section names like `deps` or `skill` are not the convention here — every commit in this repo's history uses the ticket ID.

**Breaking changes**: mark with `!` before the colon or with a `BREAKING CHANGE: <desc>` footer.

Examples of real commits in this repo:

- `chore(SOC-17): update frontend dependencies npm`
- `feat(SOC-7): add CI deployment pipeline with GitHub Actions`
- `refactor(SOC-10): standardize twofactor component names and update`

When the user asks you to commit, **write the commit message yourself** following this format. Don't ask the user to write it — that's the agent's job.

## Out of scope for this skill

- Editing `skills-lock.json` — applies to external skills only; this skill is local.
- Adding new hooks in `.github/hooks/` (a separate issue if needed).
- Rewriting `CLAUDE.md` or `AGENTS.md` beyond the minimal registration line that links to this skill.
