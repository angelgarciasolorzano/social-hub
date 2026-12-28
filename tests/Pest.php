<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Roles\Pages\PermissionHolders;
use App\Modules\Admin\Filament\Resources\Roles\Pages\ViewRole;
use App\Modules\Admin\Models\AdminInvitation;
use App\Modules\Admin\Models\Role as AdminGuardRole;
use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;
use App\Modules\Auth\Modules\TrustedDevice\Services\TrustedDeviceDashboardCache;
use App\Modules\Comment\Models\Comment;
use App\Modules\Friendship\Database\Factories\FriendshipFactory;
use App\Modules\Friendship\Models\Friendship;
use App\Modules\Like\Models\Like;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Pest\Browser\Playwright\Playwright;
use Pest\Browser\ServerManager;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(
        'Feature',
        __DIR__.'/../app/Modules/*/Tests',
        __DIR__.'/../app/Modules/*/Modules/*/Tests',
    );

pest()->group('browser')
    ->beforeEach(function (): void {
        $this->withVite();

        Vite::useHotFile(storage_path('framework/testing-vite.hot'));
    })
    ->afterEach(function (): void {
        // The browser plugin closes the pages of a test only for files under `tests/`. Without this, the pages of
        // every module test stay open and keep sending requests to the single process that serves the next tests.
        ServerManager::instance()->http()->flush();
        Playwright::reset();
    })
    ->in(
        __DIR__.'/../app/Modules/*/Tests/Browser',
        __DIR__.'/../app/Modules/*/Modules/*/Tests/Browser',
    );

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A realistic desktop Chrome/Windows User-Agent, for tests that need a
 * deterministic device fingerprint (e.g. TrustedDevice matching).
 */
function chromeWindowsUserAgent(): string
{
    return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        .'(KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
}

/**
 * Create a persisted User. `User` resolves its factory via the #[UseFactory]
 * attribute, which Larastan doesn't infer on its own, so `User::factory()`
 * alone type-checks as mixed (see App\Modules\User\Database\Seeders\UserSeeder for the same
 * `Factory<User>` workaround in application code).
 */
function createUser(): User
{
    /** @var Factory<User> $factory */
    $factory = User::factory();

    return $factory->createOne();
}

/**
 * Create a persisted User with the given name.
 */
function createUserNamed(string $name): User
{
    $user = createUser();
    $user->forceFill(['name' => $name])->save();

    return $user;
}

/**
 * Create a persisted Post, same #[UseFactory] workaround as createUser().
 * Pass `$user` to attach it to an existing owner, or omit it to let the
 * factory create its own.
 *
 * @param  array<string, mixed>  $attributes
 */
function createPost(?User $user = null, array $attributes = []): Post
{
    /** @var Factory<Post> $factory */
    $factory = Post::factory();

    if ($user instanceof User) {
        $factory = $factory->for($user);
    }

    return $factory->createOne($attributes);
}

/**
 * Create a persisted Comment, same #[UseFactory] workaround as createUser().
 * Pass `$user` to attach it to an existing author, or omit it to let the
 * factory create its own. By default it comments on a new Post.
 *
 * @param  array<string, mixed>  $attributes
 */
function createComment(?User $user = null, array $attributes = []): Comment
{
    /** @var Factory<Comment> $factory */
    $factory = Comment::factory();

    if ($user instanceof User) {
        $factory = $factory->for($user);
    }

    return $factory->createOne($attributes);
}

/**
 * Create a persisted Comment on the given Post, or a reply when given another Comment.
 * Pass `$user` to attach it to an existing author, or omit it to let the factory create its own.
 *
 * @param  array<string, mixed>  $attributes
 */
function createCommentOn(Post|Comment $commentable, ?User $user = null, array $attributes = []): Comment
{
    return createComment($user, [
        ...$attributes,
        'commentable_id' => $commentable->id,
        'commentable_type' => $commentable->getMorphClass(),
    ]);
}

/**
 * Create the given number of comments on a Post, or replies when given another Comment.
 *
 * @return list<Comment>
 */
function createCommentsOn(Post|Comment $commentable, int $total, ?User $user = null): array
{
    return array_map(
        static fn (int $position): Comment => createCommentOn($commentable, $user),
        range(1, $total),
    );
}

/**
 * Create a persisted Like by the given user (or a new one) on the given Post or Comment.
 * Omit `$likeable` to like a new Post.
 */
function createLike(?User $user = null, Post|Comment|null $likeable = null): Like
{
    /** @var Factory<Like> $factory */
    $factory = Like::factory();

    if ($user instanceof User) {
        $factory = $factory->for($user);
    }

    if ($likeable !== null) {
        $factory = $factory->for($likeable, 'likeable');
    }

    return $factory->createOne();
}

/**
 * Create a pending friend request from the requester to the receiver, new users when omitted.
 */
function createFriendRequest(?User $requester = null, ?User $receiver = null): Friendship
{
    /** @var FriendshipFactory $factory */
    $factory = Friendship::factory();

    return $factory
        ->between($requester ?? createUser(), $receiver ?? createUser())
        ->pending()
        ->createOne();
}

/**
 * Create an accepted friendship between both users, new users when omitted; the first one sent the request.
 */
function createFriendship(?User $first = null, ?User $second = null): Friendship
{
    /** @var FriendshipFactory $factory */
    $factory = Friendship::factory();

    return $factory
        ->between($first ?? createUser(), $second ?? createUser())
        ->accepted()
        ->createOne();
}

/**
 * Create a user who can see the given post, or the post of the given comment or reply, as a friend of its author.
 */
function createViewerOf(Post|Comment $content): User
{
    $post = $content instanceof Post ? $content : $content->rootPost();

    throw_unless($post?->user instanceof User, LogicException::class, 'The content has no post with an author to be a friend of.');

    $viewer = createUser();
    createFriendship($post->user, $viewer);

    return $viewer;
}

/**
 * Create an author that has the given relation with the viewer.
 */
function authorRelatedTo(User $viewer, string $relation): User
{
    if ($relation === 'the viewer') {
        return $viewer;
    }

    $author = $relation === 'suspended friend' ? createSuspendedUser() : createUser();

    match ($relation) {
        'friend who received the request', 'suspended friend' => createFriendship($viewer, $author),
        'friend who sent the request' => createFriendship($author, $viewer),
        'sent request' => createFriendRequest($viewer, $author),
        'received request' => createFriendRequest($author, $viewer),
        'removed friend' => createFriendship($viewer, $author)->delete(),
        default => null,
    };

    return $author;
}

/**
 * Headers of an Inertia partial reload that asks a page only for the given prop.
 * The caller must already be acting as a user, since the version is read from the home page.
 *
 * @return array<string, string>
 */
function inertiaPartialHeaders(TestCase $testCase, string $component, string $prop): array
{
    /** @var array{version: string} $page */
    $page = $testCase->get(route('home'))->inertiaPage();

    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $page['version'],
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $prop,
    ];
}

/**
 * Follow a full Inertia visit with the request the browser sends for its deferred props, adding the
 * given props that are not deferred, and return that response. Any answer other than a page (a
 * redirect, an error) is returned as it is.
 *
 * @param  TestResponse<Response>  $testResponse
 * @param  list<string>  $props
 * @return TestResponse<Response>
 */
function loadInertiaDeferredProps(TestCase $testCase, TestResponse $testResponse, array $props = []): TestResponse
{
    if ($testResponse->getStatusCode() !== Response::HTTP_OK) {
        return $testResponse;
    }

    /** @var array{component: string, url: string, version: string, deferredProps?: array<string, list<string>>} $page */
    $page = $testResponse->viewData('page');

    $deferredProps = array_merge(...array_values($page['deferredProps'] ?? []));

    return $testCase->get($page['url'], [
        'X-Inertia-Version' => $page['version'],
        'X-Inertia-Partial-Component' => $page['component'],
        'X-Inertia-Partial-Data' => implode(',', [...$deferredProps, ...$props]),
    ]);
}

/**
 * Create a persisted TrustedDevice, same #[UseFactory] workaround as
 * createUser(). Pass `$user` to attach it to an existing owner, or omit it
 * to let the factory create its own.
 *
 * @param  array<string, mixed>  $attributes
 */
function createTrustedDevice(?User $user = null, array $attributes = []): TrustedDevice
{
    /** @var Factory<TrustedDevice> $factory */
    $factory = TrustedDevice::factory();

    if ($user instanceof User) {
        $factory = $factory->for($user);
    }

    return $factory->createOne($attributes);
}

/**
 * Create a persisted TrustedDeviceEvent, same #[UseFactory] workaround as
 * createUser(). `created_at` is force-filled after creation, since it isn't
 * mass-assignable (see the model's #[Fillable] list), so date-filter tests
 * can backdate an event deterministically.
 *
 * @param  array<string, mixed>  $attributes
 */
function createTrustedDeviceEvent(?User $user = null, array $attributes = []): TrustedDeviceEvent
{
    /** @var Factory<TrustedDeviceEvent> $factory */
    $factory = TrustedDeviceEvent::factory();

    if ($user instanceof User) {
        $factory = $factory->for($user);
    }

    $createdAt = $attributes['created_at'] ?? null;
    unset($attributes['created_at']);

    $trustedDeviceEvent = $factory->createOne($attributes);

    if ($createdAt !== null) {
        $trustedDeviceEvent->forceFill(['created_at' => $createdAt])->save();
    }

    return $trustedDeviceEvent;
}

/**
 * Create a persisted User whose account an administrator suspended.
 */
function createSuspendedUser(): User
{
    /** @var Factory<User> $factory */
    $factory = User::factory();

    return $factory->suspended()->createOne();
}

/**
 * Create a persisted User whose preferred language is the given one, which the
 * SetApplicationLocale middleware applies to every request of that user.
 */
function createUserPreferring(PreferredLocale $preferredLocale): User
{
    $user = createUser();
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    return $user;
}

/**
 * The texts of a translation file of `lang/`, such as `admin/users` or `dates`, flattened to dotted keys.
 *
 * @return array<string, string>
 */
function translationFileTexts(string $locale, string $file): array
{
    $path = lang_path("{$locale}/{$file}.php");

    expect($path)->toBeFile("lang/{$locale}/{$file}.php is missing");

    $translations = require $path;

    expect($translations)->toBeArray("lang/{$locale}/{$file}.php must return an array");

    /** @var array<array-key, mixed> $translations */
    return flattenTranslations($translations, "lang/{$locale}/{$file}.php");
}

/**
 * @param  array<array-key, mixed>  $translations
 * @return array<string, string>
 */
function flattenTranslations(array $translations, string $file, string $prefix = ''): array
{
    $texts = [];

    foreach ($translations as $key => $value) {
        $dottedKey = $prefix.$key;

        if (is_array($value)) {
            $texts = [...$texts, ...flattenTranslations($value, $file, $dottedKey.'.')];

            continue;
        }

        expect($value)->toBeString("{$file}: '{$dottedKey}' must be a text");

        /** @var string $value */
        $texts[$dottedKey] = $value;
    }

    return $texts;
}

/**
 * The `:name` placeholders of a text, sorted and lowercased, since Laravel fills `:name`, `:Name` and
 * `:NAME` with the same value (only changing its case).
 *
 * @return list<string>
 */
function translationPlaceholders(string $text): array
{
    preg_match_all('/:([a-z_]+)/i', $text, $matches);

    $placeholders = array_values(array_unique(array_map(strtolower(...), $matches[1])));
    sort($placeholders);

    return $placeholders;
}

/**
 * Every translation file of a folder of `lang/en/`, as a dataset keyed by its name relative to `lang/en/`
 * (`admin/users`). Pest builds datasets before the application boots, so `lang_path()` is not available.
 *
 * @return array<string, array{string}>
 */
function translationFilesIn(string $directory): array
{
    $files = [];

    $paths = glob(dirname(__DIR__)."/lang/en/{$directory}/*.php");

    foreach ($paths === false ? [] : $paths as $path) {
        $file = $directory.'/'.basename($path, '.php');
        $files[$file] = [$file];
    }

    return $files;
}

/**
 * The text of a translation key in the given language, to compare a flash or a validation
 * message with the catalog instead of copying the text into the test.
 */
function translatedTextIn(PreferredLocale $preferredLocale, string $key): string
{
    $text = __($key, [], $preferredLocale->value);

    throw_unless(is_string($text) && $text !== $key, LogicException::class, "The translation key [{$key}] has no text.");

    return $text;
}

/**
 * Create a persisted User with confirmed two-factor authentication, using the
 * factory state: a real TOTP secret and Fortify-format recovery codes, so
 * tests can compute a genuinely valid code with validOtpFor().
 */
function createUserWithTwoFactor(): User
{
    /** @var Factory<User> $factory */
    $factory = User::factory();

    return $factory->twoFactorConfirmed()->createOne();
}

/**
 * Create a persisted User with two-factor authentication enabled and exactly
 * the given recovery codes stored.
 */
function createUserWithRecoveryCodes(string ...$recoveryCodes): User
{
    $user = createUserWithTwoFactor();

    $user->forceFill([
        'two_factor_recovery_codes' => encrypt(json_encode(array_values($recoveryCodes))),
    ])->save();

    return $user;
}

/**
 * Compute the current valid TOTP code for a user created via
 * createUserWithTwoFactor().
 */
function validOtpFor(User $user): string
{
    /** @var string $encryptedSecret */
    $encryptedSecret = $user->two_factor_secret;

    /** @var Google2FA $google2fa */
    $google2fa = resolve(Google2FA::class);

    return $google2fa->getCurrentOtp(decrypt($encryptedSecret));
}

/**
 * Let the user's TOTP code be accepted again within its window; Fortify otherwise
 * rejects a replayed code. The key is the one of Fortify's `TwoFactorAuthenticationProvider`,
 * which remembers the last code used with each secret.
 */
function allowOtpReuse(User $user): void
{
    /** @var string $encryptedSecret */
    $encryptedSecret = $user->two_factor_secret;

    Cache::forget('fortify.2fa_timestep.'.hash_hmac('sha256', decrypt($encryptedSecret), config()->string('app.key')));
}

/**
 * A six-digit code that the user's authenticator would not accept right now: it differs
 * from every code of Fortify's verification window plus one period on each side, so a
 * test that sends a wrong code can never send the valid one by chance (as '000000' could).
 */
function invalidOtpFor(User $user): string
{
    /** @var string $encryptedSecret */
    $encryptedSecret = $user->two_factor_secret;
    $secret = decrypt($encryptedSecret);

    /** @var Google2FA $google2fa */
    $google2fa = resolve(Google2FA::class);

    $margin = $google2fa->getWindow() + 1;
    $currentTimestamp = $google2fa->getTimestamp();
    $acceptedCodes = array_map(
        fn (int $offset): string => $google2fa->oathTotp($secret, $currentTimestamp + $offset),
        range(-$margin, $margin),
    );

    $candidate = 0;

    while (in_array(str_pad((string) $candidate, 6, '0', STR_PAD_LEFT), $acceptedCodes, true)) {
        $candidate++;
    }

    return str_pad((string) $candidate, 6, '0', STR_PAD_LEFT);
}

/**
 * Cache key under which TrustedDeviceDashboardCache stores a user's stats.
 */
function trustedDeviceStatsCacheKey(User $user): string
{
    return \sprintf('trusted-device:dashboard:%s:stats', $user->id);
}

/**
 * Cache key under which TrustedDeviceDashboardCache stores a user's recent activity.
 */
function trustedDeviceRecentActivityCacheKey(User $user): string
{
    return \sprintf('trusted-device:dashboard:%s:recent-activity', $user->id);
}

/**
 * Drop the dashboard stats and recent activity cache entries of the given users.
 */
function forgetTrustedDeviceDashboardCache(User ...$users): void
{
    foreach ($users as $user) {
        Cache::forget(trustedDeviceStatsCacheKey($user));
        Cache::forget(trustedDeviceRecentActivityCacheKey($user));
    }
}

/**
 * Populate the user's dashboard stats cache and assert it is warm.
 */
function warmTrustedDeviceStatsCache(User $user): void
{
    resolve(TrustedDeviceDashboardCache::class)->stats($user);

    expect(Cache::has(trustedDeviceStatsCacheKey($user)))->toBeTrue();
}

/**
 * A request carrying the IP and User-Agent that TrustedDeviceEvent::record() snapshots.
 */
function trustedDeviceAuditRequest(): Request
{
    return Request::create('/', 'POST', server: [
        'REMOTE_ADDR' => trustedDeviceFingerprint()['ip'],
        'HTTP_USER_AGENT' => trustedDeviceFingerprint()['user_agent'],
    ]);
}

/**
 * Fingerprint attributes (user agent, OS and IP) that identify the same device.
 *
 * @return array{user_agent: string, os_name: string, ip: string}
 */
function trustedDeviceFingerprint(): array
{
    return [
        'user_agent' => chromeWindowsUserAgent(),
        'os_name' => 'Windows',
        'ip' => '203.0.113.10',
    ];
}

/**
 * Count the audit events of one action recorded for the given user.
 */
function countTrustedDeviceEvents(User $user, TrustedDeviceAction $trustedDeviceAction): int
{
    return TrustedDeviceEvent::query()
        ->where('user_id', $user->id)
        ->where('action', $trustedDeviceAction)
        ->count();
}

/**
 * Create a verified administrator to pass as `--actor` to the Admin console commands.
 * The Admin authorization catalog must be seeded first.
 */
function createAdminCommandActor(): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    return $user;
}

/**
 * Run the callback with app_path() redirected to a temporary directory holding one fake
 * image in the directory of each seeding glob, then restore it. The real seeding images
 * are not versioned, so factory tests cannot rely on them.
 *
 * @param  list<string>  $globPaths  Seeding globs relative to app_path(), e.g. Post::TEST_IMAGES_GLOB_PATH.
 * @param  Closure(): void  $callback
 */
function withTemporarySeedingImages(array $globPaths, Closure $callback): void
{
    $application = app();
    $originalAppPath = $application->path();
    $root = sys_get_temp_dir().'/seeding-images-'.uniqid('', true);
    $file = UploadedFile::fake()->image('seed.jpg');

    foreach ($globPaths as $globPath) {
        $directory = $root.'/'.dirname($globPath);

        File::makeDirectory($directory, 0755, true, true);
        File::put($directory.'/seed.jpg', $file->getContent());
    }

    $application->useAppPath($root);

    try {
        $callback();
    } finally {
        $application->useAppPath($originalAppPath);
        File::deleteDirectory($root);
    }
}

/**
 * Give the user a single Admin permission through a throwaway role on the admin guard,
 * so a test can grant one ability without the bundles of the catalog roles.
 * The Admin authorization catalog must be seeded first.
 */
function grantAdminPermissionThroughTestRole(User $user, AdminPermission $adminPermission): void
{
    $role = Role::query()->create([
        'name' => 'test-permission-'.$adminPermission->value,
        'guard_name' => 'admin',
    ]);

    $role->givePermissionTo(Permission::findByName($adminPermission->value, 'admin'));

    $user->assignRole($role);
}

/**
 * The stored role of the `admin` guard for a catalog case. The Admin authorization catalog must be
 * seeded first.
 */
function adminCatalogRole(AdminRole $adminRole): AdminGuardRole
{
    return AdminGuardRole::query()->where('guard_name', AdminGuardRole::GUARD_NAME)->where('name', $adminRole->value)->firstOrFail();
}

/**
 * Create a persisted User holding the given roles of the `admin` guard.
 */
function createUserHoldingRoles(AdminGuardRole ...$roles): User
{
    $user = createUser();
    $user->assignRole($roles);

    return $user;
}

/**
 * The page mounted with a permission in the URL, as a link from another screen opens it.
 *
 * @return Testable<Component>
 */
function permissionHoldersPageFor(?string $permission): Testable
{
    return Livewire::withQueryParams($permission === null ? [] : ['permission' => $permission])->test(PermissionHolders::class);
}

/**
 * The names of the permissions the role holds now, read back from the database and sorted.
 *
 * @return list<string>
 */
function rolePermissionNames(AdminGuardRole $adminGuardRole): array
{
    /** @var list<string> $permissionNames */
    $permissionNames = $adminGuardRole->refresh()->permissions->pluck('name')->sort()->values()->all();

    return $permissionNames;
}

/**
 * The detail page of a role, as opening it from the roles list does.
 *
 * @return Testable<ViewRole>
 */
function viewRolePageFor(AdminGuardRole $adminGuardRole): Testable
{
    return Livewire::test(ViewRole::class, ['record' => $adminGuardRole->getKey()]);
}

/**
 * Store a backup archive in the configured destination of the `backups` disk and set
 * its modification time (now by default), returning its path on the disk.
 */
function storeBackupArchive(string $filename, string $contents, ?CarbonInterface $modifiedAt = null): string
{
    $path = config('backup.backup.name').'/'.$filename;

    Storage::disk('backups')->put($path, $contents);
    touch(Storage::disk('backups')->path($path), ($modifiedAt ?? now())->getTimestamp());

    return $path;
}

/**
 * Store a run of a health check in the health check history at the given time, as `health:check` does.
 *
 * @param  array<string, mixed>  $meta
 */
function storeHealthHistoryRun(string $checkName, string $status, array $meta, string $createdAt, string $message = ''): HealthCheckResultHistoryItem
{
    $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
    $healthCheckResultHistoryItem->forceFill([
        'check_name' => $checkName,
        'check_label' => $checkName,
        'status' => $status,
        'notification_message' => $message,
        'short_summary' => '',
        'meta' => $meta,
        'ended_at' => $createdAt,
        'batch' => (string) Str::uuid(),
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ])->save();

    return $healthCheckResultHistoryItem;
}

/**
 * Create a pending Admin invitation and return it with its plain token, the value the
 * invitation link carries (only its hash is stored). The invitation goes to the given
 * email, or to the target user's email when none is given.
 *
 * @return array{invitation: AdminInvitation, token: string}
 */
function createAdminInvitationWithToken(?User $targetUser = null, ?string $email = null): array
{
    $plainToken = bin2hex(random_bytes(32));

    /** @var Factory<AdminInvitation> $factory */
    $factory = AdminInvitation::factory();

    $adminInvitation = $factory->createOne([
        'email' => $email ?? $targetUser?->email ?? fake()->unique()->safeEmail(),
        'target_user_id' => $targetUser?->getKey(),
        'token_hash' => hash('sha256', $plainToken),
    ]);

    return [
        'invitation' => $adminInvitation,
        'token' => $plainToken,
    ];
}

/**
 * Evaluate a config file (e.g. 'filesystems') with the given environment variables set,
 * or removed when the value is null, and restore them afterwards. config() is already
 * loaded when a test runs, so this is how a test checks what a config file reads from env.
 *
 * @param  array<string, string|null>  $variables
 * @return array<string, mixed>
 */
function configWithEnvironment(string $configFile, array $variables): array
{
    $serverBefore = $_SERVER;
    $environmentBefore = $_ENV;
    $variableNames = array_keys($variables);
    $getenvBefore = array_combine($variableNames, array_map(getenv(...), $variableNames));

    $removedVariables = array_filter($variables, static fn (?string $value): bool => $value === null);
    $assignedVariables = array_filter($variables, static fn (?string $value): bool => $value !== null);

    try {
        $_SERVER = [...array_diff_key($_SERVER, $removedVariables), ...$assignedVariables];
        $_ENV = [...array_diff_key($_ENV, $removedVariables), ...$assignedVariables];

        foreach ($variables as $name => $value) {
            putenv($value === null ? $name : "{$name}={$value}");
        }

        /** @var array<string, mixed> $config */
        $config = require config_path($configFile.'.php');

        return $config;
    } finally {
        $_SERVER = $serverBefore;
        $_ENV = $environmentBefore;

        foreach ($getenvBefore as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }
}

/**
 * The configuration of one filesystem disk as config/filesystems.php builds it
 * with the given environment variables (see configWithEnvironment()).
 *
 * @param  array<string, string|null>  $variables
 * @return array<string, mixed>
 */
function filesystemDiskWithEnvironment(string $disk, array $variables): array
{
    $disks = configWithEnvironment('filesystems', $variables)['disks'] ?? null;

    throw_unless(is_array($disks) && is_array($disks[$disk] ?? null), LogicException::class, "The filesystem disk '{$disk}' is not configured.");

    /** @var array<string, mixed> $diskConfiguration */
    $diskConfiguration = $disks[$disk];

    return $diskConfiguration;
}
