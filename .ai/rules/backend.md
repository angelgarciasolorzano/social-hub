---
paths:
  - 'app/**/*.php'
  - 'database/migrations/**'
---

# Backend

## Keep module UI view directories lowercase
Name every directory below a module's `UI/Views/` root in lowercase, and keep namespaced Blade view references consistent with the directory names. Do not rely on macOS case-insensitive filesystem behavior: Linux CI resolves these paths case-sensitively.

## Import classes in Blade views with @use
In Blade views, import the classes, functions and constants a view references with the `@use` directive (for example `@use('App\Modules\Announcement\Models\Announcement')`, or grouped `@use('App\Models\{Flight, Airport}')`) placed at the top of the file, and refer to them by their short name. Do not write fully qualified names such as `\App\...\Announcement::CONSTANT` inside `@php` blocks or echo statements.

## PHP closures follow the no-single-letter rule
PHP closures, arrow functions, and `array_*` callbacks inherit the **no single-letter variable names** rule from `.ai/rules/app.md`. Variables in closures (`$candidate`, `$deviceFilter`, `$index`, etc.) must be full descriptive words — never `$v`, `$i`, `$e`, `$x`. The numeric `for` loop counter (`for ($i = 0; ...)`) is the only acceptable exception, and `foreach` is preferred over indexed `for` whenever possible.

## Method docblock prose stays short
Keep the prose summary inside a method docblock to **3 lines max**. Multi-line `@return`, `@param`, array-shape generics, and similar PHPDoc annotations are fine — the constraint applies only to the descriptive prose above them, not to the type annotations.

## Document service methods
Document every public and private method in service classes except constructors, whose purpose is self-evident. Keep summaries short and understandable, within the existing three-line maximum; retain type annotations such as `@return` where needed.

## Use Data for typed non-model structures
Use spatie/laravel-data for typed request filters, input objects, and internal non-model data structures. When an input flow uses a FormRequest, keep request authorization and FluentRule validation in that FormRequest, then build the Data object from its validated data. Data classes may own type-safe input-to-model mapping and normalization, but must not define or return FluentRule rules.

## Keep model factories complete with persisted model fields
When adding or changing a model factory, compare its default state with the model and backing migration/schema. Define realistic values or explicit nulls for every persisted field that should be represented by the factory; omit only fields Eloquent manages automatically (such as the primary key and timestamps). Update the factory whenever the model or schema changes.

## Use Resources for model serialization
Use Laravel JsonResource classes to serialize Eloquent models for Inertia or API output. Do not duplicate the same model transformation in a laravel-data class.

## Keep published package migrations global
When a third-party package migration must be published or copied into the application, keep it in the global database/migrations/ directory rather than inside a domain module. The package integration and feature code remain in their owning application module.

## Keep FluentRule definitions in FormRequests
When an input flow uses sandermuller/laravel-fluent-validation, define its FluentRule chains in the FormRequest rules() method with HasFluentRules. A Laravel Data class may provide typed properties and input-to-model mapping, but must not define or return FluentRule rules; it should be built from the already validated FormRequest data.

## Type backed enums in Data objects
For finite domain values represented by a backed enum, type Laravel Data properties as that enum instead of string/int. Build from validated request data and keep request validation in the FormRequest; map the enum to its backing scalar with ->value at persistence or serialization boundaries that expect a primitive.

## Preserve Filament resource directory conventions
For code under app/Modules/Admin/Filament, keep Filament's generated resource layout beneath the module root: place each resource in a directory named for its plural model (for example, Resources/Users/UserResource.php) and keep resource pages under that directory's Pages folder. When using Filament generators with custom namespaces, preserve this per-resource hierarchy.

## Mirror the resource layout in a custom Filament page
A section that is not a resource stays a custom page in its own folder under `app/Modules/Admin/Filament/Pages/<Section>/`, with the page class at the folder root. Its other pages and parts follow the resource layout and Filament's names inside that folder: extra pages in `Pages/` named like resource pages (`ViewScheduledTask`, not `ScheduledTaskDetail`), the table in `Tables/`, row or header actions in `Actions/` and its widgets in `Widgets/`. Its Blade views take the page's name in kebab case (`UI/Views/filament/scheduled-tasks/view-scheduled-task.blade.php`) and its tests mirror the folder (`Tests/Filament/Pages/<Section>/Pages/ViewScheduledTaskTest.php`, like `Tests/Filament/Resources/Users/Pages/ViewUserTest.php`). Do not turn such a section into a resource only to get this layout.

Correct: `Pages/ScheduledTasks/ScheduledTasks.php` with `Pages/ScheduledTasks/Pages/ViewScheduledTask.php`.
Wrong: `Pages/ScheduledTasks/ScheduledTaskDetail.php` next to the list page, or a detail page in another section's folder.

## Place a Filament concern by who uses it
A trait that only one Filament resource's classes use (its table, form, infolist, pages, actions or widgets) lives in that resource's `Resources/<PluralModel>/Concerns/`, namespaced with it. A trait used by several resources lives in `app/Modules/Admin/Filament/Concerns/`. When a second resource starts using a resource's trait, move it to the shared folder in the same change.

Correct: `Resources/Announcements/Concerns/DescribesAnnouncementPresentation.php`, `Filament/Concerns/ReadsDateState.php` (announcements, roles and users).
Wrong: `Filament/Concerns/DescribesAnnouncementPresentation.php` for a trait only the announcement resource uses, or a copy of the same private method in the table and the form.

## Keep Filament component declarations in native methods
Across all Filament classes, keep concise component declarations in the framework-provided method so Filament's native structure stays visible. For example, declare StatsOverviewWidget Stat::make() entries directly in getStats(). Extract substantial or reusable queries and calculations into private methods; avoid one wrapper method per individual component.

## Keep backend tests focused
Each backend test should verify one behavior or invariant. Whenever possible, write several small tests instead of one test that covers many cases, and split tests that cover unrelated responsibilities into smaller, clearly named cases so setup and assertions stay easy to understand. Use a dataset when the same behavior is checked with different inputs. Share only concise helpers that reduce duplication without hiding what each test verifies.

## Tests change model data through Eloquent, not DB::table
In tests, do not use DB::table(...)->update(...) to modify data that belongs to a model. Use the model instead, e.g. User::query()->findOrFail($user->id)->forceFill([...])->save(). Loading a second instance also keeps the original in-memory model stale, which is how tests simulate another request changing the row.

## Test helper functions go at the top of the test file
In backend test files, declare helper functions and constants at the top of the file, before the first test, not in the middle or at the end. This keeps the file readable: the reader meets the helpers before the tests that use them.

## Write every admin panel text through a translation key
Every visible text of the Filament admin panel lives in `lang/en/admin/<section>.php` and `lang/es/admin/<section>.php` under a named key, with both languages added together. In PHP read it with `App\Support\Translation\TranslatedText::of('admin/<section>.<key>', $replace)`, which returns a `string` for PHPStan; in Blade use `__('admin/<section>.<key>')`. Never pass a literal or use the English text as the key. Use `trans_choice` for counts and placeholders such as `:name` for values, never string concatenation. Text properties such as `$title`, `$heading` or `$navigationLabel` cannot call a function, so override the getter (`getTitle()`, `getHeading()`, `getNavigationLabel()`...) instead. A badge's color or icon must depend on the record or on a key, never on its translated label.

Correct: `->label(TranslatedText::of('admin/users.table.status'))`, `trans_choice('admin/backups.retention.days', $days)`.
Wrong: `->label('Status')`, `->label(__('Status'))`, `"{$count} days"`, `->color(fn (string $state) => $state === 'Verified' ? 'success' : 'warning')`.

## Write every application text of a translated page through a translation key
Flashes, validation messages and any other text the backend sends to a translated React page (today the settings pages) live in `lang/en/<group>.php` and `lang/es/<group>.php` under a named key, added to both languages together, and are read with `App\Support\Translation\TranslatedText::of('setting/<page>.<key>', $replace)`. In a FormRequest, pass it as `message:`; for a limit, leave `:max` (or the rule's own placeholder) in the text so the validator fills it from the rule. An enum that names its cases for the user (`TrustedDeviceAction::label()`, `TrustedDeviceOperationResult::message()`) reads its key from the case. A controller that renders a translated page registers its groups with `FrontendTranslations::use(...)` before `Inertia::render()`. Never cache text already translated into one language (relabel it on read), and never force a locale in `__()`: the request's language comes from `SetApplicationLocale`. Tests compare with `translatedTextIn(PreferredLocale::X, $key)`, never with a copied text.

Correct: `->required(message: TranslatedText::of('setting/trusted-devices.validation.name_required'))`, `Inertia::flash('success', TranslatedText::of('setting/two-factor.messages.disabled'))`.
Wrong: `->required(message: 'El nombre es obligatorio.')`, `__('passwords.reset', [], 'es')`, `->assertSessionHasErrors(['code' => 'El código…'])`.
