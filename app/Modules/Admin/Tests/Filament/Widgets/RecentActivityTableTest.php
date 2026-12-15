<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Database\Factories\ActivityLogFactory;
use App\Modules\ActivityLog\Enums\Events\ActivityLogContentEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Modules\Admin\Filament\Widgets\RecentActivityTable;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Post\Database\Factories\PostFactory;
use App\Modules\User\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

function actingAsRecentActivityAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    if ($adminPermissions !== []) {
        $user->givePermissionTo(array_map(
            static fn (AdminPermission $adminPermission): string => $adminPermission->value,
            $adminPermissions,
        ));
    }

    $testCase->actingAs($user, 'admin');

    return $user;
}

/**
 * Events caused by the given user on posts written by them, oldest first.
 *
 * @return list<ActivityLog>
 */
function createRecentActivityEvents(User $user, int $count): array
{
    $activityLogs = [];

    foreach (range(1, $count) as $position) {
        $activityLogs[] = ActivityLogFactory::new()
            ->forEvent(ActivityLogContentEvent::PostCreated)
            ->causedBy($user)
            ->performedOn(PostFactory::new()->createOne(['user_id' => $user->id]))
            ->createOne(['created_at' => now()->subMinutes(100 - $position)]);
    }

    return $activityLogs;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('lists the ten latest events, newest first, each leading to its detail page', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminActivityViewAny);
    $activityLogs = createRecentActivityEvents($user, 15);
    $latestActivityLogs = array_reverse(array_slice($activityLogs, 5));

    $testable = Livewire::test(RecentActivityTable::class)
        ->assertSee(ActivityLogResource::getUrl('view', ['record' => $latestActivityLogs[0]], panel: 'admin'))
        ->assertSeeText('Post Created');
    $table = FilamentTableRecords::table($testable);
    $viewAllAction = collect($table->getTable()->getHeaderActions())
        ->first(static fn (mixed $action): bool => $action instanceof Action && $action->getName() === 'viewAll');

    expect(FilamentTableRecords::visibleRecordKeys($table, ActivityLog::class))
        ->toBe(array_map(FilamentTableRecords::recordKey(...), $latestActivityLogs))
        ->and($viewAllAction)->toBeInstanceOf(Action::class)
        ->and($viewAllAction instanceof Action ? $viewAllAction->getUrl() : null)
        ->toBe(ActivityLogResource::getUrl('index', panel: 'admin'));
});

it('runs the same number of queries for three events as for ten', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminActivityViewAny);

    $queryCount = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(RecentActivityTable::class);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createRecentActivityEvents($user, 3);
    $queryCount();
    $fewEventsQueryCount = $queryCount();

    createRecentActivityEvents(createUser(), 7);

    expect($queryCount())->toBe($fewEventsQueryCount);
});

it('never shows the content of the post an event was performed on', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminActivityViewAny);
    $post = PostFactory::new()->createOne(['content' => 'A private post body']);
    ActivityLogFactory::new()->causedBy($user)->performedOn($post)->createOne();

    Livewire::test(RecentActivityTable::class)
        ->assertSeeText("Post #{$post->id}")
        ->assertDontSeeText('A private post body');
});

it('describes an event without a causer and on a deleted post', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminActivityViewAny);
    $post = PostFactory::new()->createOne();
    ActivityLogFactory::new()->performedOn($post)->createOne();
    $post->delete();

    Livewire::test(RecentActivityTable::class)
        ->assertSeeText('Anonymous')
        ->assertSeeText("Post #{$post->id} (deleted)");
});

it('shows the empty state when no event was recorded', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminActivityViewAny);
    ActivityLog::query()->delete();

    Livewire::test(RecentActivityTable::class)
        ->assertSeeText('No activity yet')
        ->assertSeeText('Events appear here as they are recorded.');
});

it('forbids the table to an administrator who may not read the activity log', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRecentActivityAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(RecentActivityTable::class)->assertForbidden();
});

it('marks each event with the icon of its log, and an unknown log with a generic one', function (): void {
    expect(RecentActivityTable::logIcon('friendships'))->toBe(Heroicon::OutlinedUserGroup)
        ->and(RecentActivityTable::logIcon('admin'))->toBe(Heroicon::OutlinedShieldCheck)
        ->and(RecentActivityTable::logIcon('retired_log'))->toBe(Heroicon::OutlinedBolt)
        ->and(RecentActivityTable::logIcon(null))->toBe(Heroicon::OutlinedBolt);
});
