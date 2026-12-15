<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Mail\AdminInvitationMail;
use App\Modules\Admin\Models\AdminInvitation;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use Filament\Notifications\Notification;
use Filament\Tables\Testing\TestsFilters;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * @return Testable<ListUsers>
 */
function listUsersPageForTesting(): Testable
{
    return Livewire::test(ListUsers::class)->call('loadTable');
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('allows admins with the users reader role to list and search users by name and email', function (): void {
    $authenticatedUser = createUser();

    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $user = createUser();

    $user->forceFill([
        'name' => 'Searchable Name Sentinel',
        'email' => 'name-match@example.test',
    ])->save();

    $emailMatch = createUser();

    $emailMatch->forceFill([
        'name' => 'Email Match User',
        'email' => 'searchable-email@example.test',
    ])->save();

    $nonMatch = createUser();

    $nonMatch->forceFill([
        'name' => 'Unrelated User',
        'email' => 'unrelated@example.test',
    ])->save();

    $this->actingAs($authenticatedUser, 'admin');

    listUsersPageForTesting()
        ->assertSuccessful()
        ->assertSee($user->name)
        ->assertSee($emailMatch->email)
        ->assertSee($nonMatch->email);

    listUsersPageForTesting()
        ->set('tableSearch', 'Searchable Name Sentinel')
        ->assertSee($user->name)
        ->assertDontSee($emailMatch->email)
        ->assertDontSee($nonMatch->email);

    listUsersPageForTesting()
        ->set('tableSearch', 'searchable-email@example.test')
        ->assertSee($emailMatch->email)
        ->assertDontSee($user->name)
        ->assertDontSee($nonMatch->email);
});

it('renders the last login fallback in the active application locale', function (): void {
    $authenticatedUser = createUser();

    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $targetUser = createUser();
    $targetUser->forceFill(['last_login_at' => null])->save();

    $this->actingAs($authenticatedUser, 'admin');

    $originalLocale = app()->getLocale();

    try {
        app()->setLocale('en');

        listUsersPageForTesting()
            ->assertSee($targetUser->name)
            ->assertSee('Never');

        app()->setLocale('es');

        listUsersPageForTesting()
            ->assertSee($targetUser->name)
            ->assertSee('Nunca');
    } finally {
        app()->setLocale($originalLocale);
    }
});

it('shows the users list, its columns and filters in Spanish', function (): void {
    app()->setLocale('es');

    $authenticatedUser = createUser();
    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $targetUser = createUser();

    $this->actingAs($authenticatedUser, 'admin');

    listUsersPageForTesting()
        ->assertSee('Usuarios')
        ->assertSee('Foto de perfil')
        ->assertSee('Nombre')
        ->assertSee('Correo electrónico')
        ->assertSee('Estado')
        ->assertSee('Correo verificado el')
        ->assertSee('Creado el')
        ->assertSee('Último inicio de sesión')
        ->assertSee('Estado de la cuenta')
        ->assertSee('Verificación del correo')
        ->assertSee('Desde')
        ->assertSee('Hasta')
        ->assertSee('Todos los usuarios')
        ->assertSeeHtml('alt="Foto de perfil de '.e($targetUser->name).'"')
        ->assertDontSee('Post presence');

    expect(UserResource::getNavigationLabel())->toBe('Usuarios')
        ->and(UserResource::getModelLabel())->toBe('usuario')
        ->and(UserResource::getPluralModelLabel())->toBe('usuarios');
});

it('renders a users profile picture with descriptive alt text', function (): void {
    Storage::fake((string) config('media-library.disk_name'));

    $authenticatedUser = createUser();
    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $targetUser = createUser();
    $targetUser->addMedia(UploadedFile::fake()->image('profile-picture.jpg'))
        ->toMediaCollection(UserImageType::PROFILE_PICTURE->value());

    $profilePictureUrl = url($targetUser->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value()));

    $this->actingAs($authenticatedUser, 'admin');

    listUsersPageForTesting()
        ->assertSee($targetUser->name)
        ->assertSeeHtml('src="'.$profilePictureUrl.'"')
        ->assertSeeHtml('alt="Profile picture of '.e($targetUser->name).'"');
});

it('uses the configured profile picture fallback with descriptive alt text', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $targetUser = createUser();

    $this->actingAs($authenticatedUser, 'admin');

    listUsersPageForTesting()
        ->assertSee($targetUser->name)
        ->assertSeeHtml('src="'.url(User::DEFAULT_PROFILE_PICTURE_PATH).'"')
        ->assertSeeHtml('alt="Profile picture of '.e($targetUser->name).'"');
});

it('eager loads profile media in one query regardless of the user page size', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $targetUser = createUser();
    $mediaQueries = [];

    $this->actingAs($authenticatedUser, 'admin');

    DB::listen(static function (QueryExecuted $queryExecuted) use (&$mediaQueries): void {
        $querySql = strtolower($queryExecuted->sql);

        if (str_contains($querySql, 'media')) {
            $mediaQueries[] = $queryExecuted->sql;
        }
    });

    listUsersPageForTesting()->assertSee($targetUser->name);
    $smallPageMediaQueries = $mediaQueries;
    $mediaQueries = [];

    for ($index = 0; $index < 8; $index++) {
        createUser();
    }

    listUsersPageForTesting()->assertSee($targetUser->name);
    $fullPageMediaQueries = $mediaQueries;

    expect($smallPageMediaQueries)
        ->toHaveCount(1)
        ->and($fullPageMediaQueries)->toHaveCount(1);
});

it('defers loading the users table and displays a loading skeleton', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersReader,
    );

    $componentTest = listUsersPageForTesting();
    $listUsers = $componentTest->instance();
    $table = $listUsers->getTable();

    expect($table->hasLoadingSkeleton())->toBeTrue()
        ->and($table->isLazyLoaded())->toBeTrue();
});

it('filters users by verification status registration date and post presence alone and together', function (): void {
    $authenticatedUser = UserFactory::new()->unverified()->createOne();
    $authenticatedUser->forceFill(['created_at' => '2025-12-31 23:59:59'])->save();

    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $user = createUser();
    $user->forceFill(['created_at' => '2026-01-15 23:59:59'])->save();
    createPost($user);

    $verifiedWithoutPost = createUser();
    $verifiedWithoutPost->forceFill(['created_at' => '2026-01-20 23:59:59'])->save();

    $verifiedOutsideDateRangeWithPost = createUser();
    $verifiedOutsideDateRangeWithPost->forceFill(['created_at' => '2026-02-01 00:00:00'])->save();
    createPost($verifiedOutsideDateRangeWithPost);

    $unverifiedWithPost = UserFactory::new()->unverified()->createOne();
    $unverifiedWithPost->forceFill(['created_at' => '2026-01-18 12:00:00'])->save();
    createPost($unverifiedWithPost);

    $this->actingAs($authenticatedUser, 'admin');

    $dateRange = [
        'from' => '2026-01-15',
        'until' => '2026-01-20',
    ];

    listUsersPageForTesting()
        ->set('tableFilters.email_verified_at', ['value' => true])
        ->assertSee([
            $user->name,
            $verifiedWithoutPost->name,
            $verifiedOutsideDateRangeWithPost->name,
        ])
        ->assertDontSee([$authenticatedUser->name, $unverifiedWithPost->name]);

    $testable = listUsersPageForTesting();

    $filterTable = (new TestsFilters)->filterTable();
    $filterTable->call($testable, 'registration_date', $dateRange);

    $testable
        ->assertSee([
            $user->name,
            $verifiedWithoutPost->name,
            $unverifiedWithPost->name,
        ])
        ->assertDontSee([$authenticatedUser->name, $verifiedOutsideDateRangeWithPost->name]);

    listUsersPageForTesting()
        ->set('tableFilters.has_posts', ['value' => true])
        ->assertSee([
            $user->name,
            $verifiedOutsideDateRangeWithPost->name,
            $unverifiedWithPost->name,
        ])
        ->assertDontSee([$authenticatedUser->name, $verifiedWithoutPost->name]);

    listUsersPageForTesting()
        ->set('tableFilters.email_verified_at', ['value' => true])
        ->set('tableFilters.registration_date.from', $dateRange['from'])
        ->set('tableFilters.registration_date.until', $dateRange['until'])
        ->set('tableFilters.has_posts', ['value' => true])
        ->assertSee($user->name)
        ->assertDontSee([
            $authenticatedUser->name,
            $verifiedWithoutPost->name,
            $verifiedOutsideDateRangeWithPost->name,
            $unverifiedWithPost->name,
        ]);

    listUsersPageForTesting()
        ->set('tableFilters.email_verified_at', ['value' => true])
        ->set('tableFilters.registration_date.from', '2026-03-01')
        ->set('tableFilters.registration_date.until', '2026-03-02')
        ->set('tableFilters.has_posts', ['value' => true])
        ->assertDontSee([
            $authenticatedUser->name,
            $user->name,
            $verifiedWithoutPost->name,
            $verifiedOutsideDateRangeWithPost->name,
            $unverifiedWithPost->name,
        ]);
});

it('preserves search sorting and pagination when user filters are active', function (): void {
    $authenticatedUser = UserFactory::new()->unverified()->createOne();

    $authenticatedUser->assignRole([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]);

    $users = collect([createUser()]);

    $firstUser = $users->first();

    throw_unless($firstUser instanceof User, LogicException::class, 'The first filtered user fixture must exist.');

    /** @var User $firstUser */
    $firstUser->forceFill([
        'name' => 'Filtered User 11',
        'email' => 'filtered-user-11@example.test',
    ])->save();

    for ($index = 10; $index >= 1; $index--) {
        $user = createUser();

        $user->forceFill([
            'name' => sprintf('Filtered User %02d', $index),
            'email' => sprintf('filtered-user-%02d@example.test', $index),
        ])->save();

        $users->push($user);
    }

    $unverifiedUserWithPost = UserFactory::new()->unverified()->createOne();

    createPost($unverifiedUserWithPost);

    $this->actingAs($authenticatedUser, 'admin');

    $sortedUsers = $users->sortBy('name')->values();
    $lastUser = $sortedUsers->last();

    throw_unless($lastUser instanceof User, LogicException::class, 'The filtered user fixture must exist.');

    /** @var User $lastUser */
    listUsersPageForTesting()
        ->set('tableFilters.email_verified_at', ['value' => true])
        ->set('tableFilters.has_posts', ['value' => false])
        ->call('sortTable', 'name', 'asc')
        ->assertSee($sortedUsers->take(10)->pluck('name')->all())
        ->assertDontSee([$lastUser->name, $unverifiedUserWithPost->name])
        ->assertSeeHtmlInOrder($sortedUsers->take(10)->pluck('name')->all())
        ->call('setPage', 2)
        ->assertSee($lastUser->name)
        ->assertDontSee($sortedUsers->take(10)->pluck('name')->all())
        ->set('tableSearch', $lastUser->name)
        ->assertSee($lastUser->name)
        ->assertDontSee($sortedUsers->take(10)->pluck('name')->all())
        ->set('tableSearch', $lastUser->email)
        ->assertSee($lastUser->name)
        ->assertDontSee($sortedUsers->take(10)->pluck('name')->all());
});

it('denies the users list when the admin lacks users view any permission', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole(AdminRole::Admin->value);
    $authenticatedUser->givePermissionTo(AdminPermission::AdminUsersView->value);

    $this->actingAs($authenticatedUser, 'admin');

    Livewire::test(ListUsers::class)
        ->assertForbidden();
});

it('shows the invitation action only to users with the provisioner permission', function (): void {
    Mail::fake();

    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersProvisioner,
    );

    listUsersPageForTesting()
        ->assertSee('Invite administrator');

    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersReader,
    );

    listUsersPageForTesting()
        ->assertDontSee('Invite administrator')
        ->call('mountAction', 'inviteAdmin')
        ->call('callMountedAction');

    expect(AdminInvitation::query()->exists())->toBeFalse();

    Mail::assertNothingOutgoing();
});

it('shows the invitation action, its modal and notification in Spanish', function (): void {
    app()->setLocale('es');
    Mail::fake();

    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersProvisioner,
    );

    $testable = listUsersPageForTesting()
        ->assertSee('Invitar administrador')
        ->call('mountAction', 'inviteAdmin');

    $testable->__call('assertMountedActionModalSee', [[
        'Invitar administrador',
        'Correo electrónico',
        'Busca por nombre o correo.',
        'Enviar invitación',
    ]]);

    $testable
        ->set('mountedActions.0.data.email', 'nuevo-admin@example.test')
        ->call('callMountedAction');

    Notification::assertNotified('Correo de invitación en cola');
});

it('offers to invite a new email address in Spanish', function (): void {
    app()->setLocale('es');

    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersProvisioner,
    );

    $listUsers = listUsersPageForTesting()->instance();
    $searchResults = new ReflectionMethod(ListUsers::class, 'getInvitationUserSearchResults')
        ->invoke($listUsers, 'nuevo-admin@example.test');

    expect($searchResults)->toBe([
        'nuevo-admin@example.test' => 'Invitar al correo nuevo: nuevo-admin@example.test',
    ]);
});

it('invites a selected existing user without changing their credentials or roles', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersProvisioner,
    );
    $targetUser = createUser();
    $targetUser->assignRole(AdminRole::AdminPostsReader->value);

    $originalPassword = $targetUser->password;
    Mail::fake();

    listUsersPageForTesting()
        ->call('mountAction', 'inviteAdmin')
        ->set('mountedActions.0.data.email', $targetUser->email)
        ->call('callMountedAction');

    $adminInvitation = AdminInvitation::query()
        ->where('email', $targetUser->email)
        ->firstOrFail();
    $targetUser->refresh();

    expect($adminInvitation->target_user_id)
        ->toBe($targetUser->getKey())
        ->and($targetUser->password)
        ->toBe($originalPassword)
        ->and($targetUser->hasRole(AdminRole::AdminPostsReader->value, 'admin'))
        ->toBeTrue()
        ->and($targetUser->hasRole(AdminRole::Admin->value, 'admin'))
        ->toBeFalse();

    Mail::assertQueued(
        AdminInvitationMail::class,
        static fn (AdminInvitationMail $adminInvitationMail): bool => $adminInvitationMail->hasTo($targetUser->email),
    );
});

it('invites a new email without creating its user account', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminUsersProvisioner,
    );
    $newEmail = 'new-admin@example.test';
    Mail::fake();

    listUsersPageForTesting()
        ->call('mountAction', 'inviteAdmin')
        ->set('mountedActions.0.data.email', $newEmail)
        ->call('callMountedAction');

    $adminInvitation = AdminInvitation::query()
        ->where('email', $newEmail)
        ->firstOrFail();

    expect($adminInvitation->target_user_id)->toBeNull()
        ->and(User::query()->where('email', $newEmail)->exists())->toBeFalse();

    Mail::assertQueued(
        AdminInvitationMail::class,
        static fn (AdminInvitationMail $adminInvitationMail): bool => $adminInvitationMail->hasTo($newEmail),
    );
});
