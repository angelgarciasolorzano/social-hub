<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Widgets\RunningAnnouncementsTable;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\Column;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

function actingAsRunningAnnouncementsAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): void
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
}

/**
 * An approved announcement that started yesterday and ends on the given date, or never.
 */
function runningAnnouncementEnding(?string $endsAt, ?AnnouncementFactory $announcementFactory = null): Announcement
{
    return ($announcementFactory ?? AnnouncementFactory::new())->createOne([
        'starts_at' => CarbonImmutable::now()->subDay(),
        'ends_at' => $endsAt,
    ]);
}

/**
 * @return list<User>
 */
function runningAnnouncementUsers(int $count): array
{
    return array_map(createUser(...), range(1, $count));
}

/**
 * The rows of the table, by announcement id, with the clicks and closes as the table shows them.
 *
 * @return array<int, array{clicks: mixed, dismissals: mixed}>
 */
function runningAnnouncementRows(): array
{
    $hasTable = FilamentTableRecords::table(Livewire::test(RunningAnnouncementsTable::class));
    $table = $hasTable->getTable();
    $clicksColumn = $table->getColumn('clicked_by_count');
    $dismissalsColumn = $table->getColumn('dismissed_by_count');

    throw_unless($clicksColumn instanceof Column && $dismissalsColumn instanceof Column, LogicException::class, 'The count columns must exist.');

    $rows = [];

    foreach (FilamentTableRecords::visibleRecords($hasTable, Announcement::class) as $announcement) {
        $rows[$announcement->id] = [
            'clicks' => $clicksColumn->record($announcement)->getState(),
            'dismissals' => $dismissalsColumn->record($announcement)->getState(),
        ];
    }

    return $rows;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('lists the approved running announcements, ending first at the top, with their clicks and closes', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRunningAnnouncementsAdministrator($testCase, AdminPermission::AdminAnnouncementsViewAny, AdminPermission::AdminAnnouncementsView);
    $announcement = runningAnnouncementEnding(null);
    $endingLater = runningAnnouncementEnding(
        '2026-06-20 12:00:00',
        AnnouncementFactory::new()->withButton()->clickedBy(runningAnnouncementUsers(3))->dismissedBy(runningAnnouncementUsers(2)),
    );
    $endingSoon = runningAnnouncementEnding('2026-06-16 12:00:00');
    runningAnnouncementEnding('2026-06-16 12:00:00', AnnouncementFactory::new()->withStatus(AnnouncementStatus::InReview));
    AnnouncementFactory::new()->expired()->createOne();
    AnnouncementFactory::new()->scheduled()->createOne();

    expect(array_keys(runningAnnouncementRows()))->toBe([$endingSoon->id, $endingLater->id, $announcement->id])
        ->and(runningAnnouncementRows()[$endingLater->id])->toBe(['clicks' => 3, 'dismissals' => 2]);

    Livewire::test(RunningAnnouncementsTable::class)
        ->assertSeeText('No end date')
        ->assertSee(AnnouncementResource::getUrl('view', ['record' => $endingSoon], panel: 'admin'));
});

it('shows no clicks for an announcement without a button nor for the guest banner', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRunningAnnouncementsAdministrator($testCase, AdminPermission::AdminAnnouncementsViewAny);
    $announcement = runningAnnouncementEnding('2026-06-16 12:00:00');
    $banner = runningAnnouncementEnding('2026-06-17 12:00:00', AnnouncementFactory::new()->asBanner()->withButton());

    expect(runningAnnouncementRows())->toBe([
        $announcement->id => ['clicks' => null, 'dismissals' => 0],
        $banner->id => ['clicks' => null, 'dismissals' => 0],
    ]);
});

it('runs the same number of queries for two announcements as for ten', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRunningAnnouncementsAdministrator($testCase, AdminPermission::AdminAnnouncementsViewAny);

    $queryCount = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(RunningAnnouncementsTable::class);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 2) as $day) {
        runningAnnouncementEnding(CarbonImmutable::now()->addDays($day)->toDateTimeString(), AnnouncementFactory::new()->withButton());
    }

    $queryCount();
    $fewAnnouncementsQueryCount = $queryCount();

    foreach (range(3, 10) as $day) {
        runningAnnouncementEnding(CarbonImmutable::now()->addDays($day)->toDateTimeString(), AnnouncementFactory::new()->withButton());
    }

    expect($queryCount())->toBe($fewAnnouncementsQueryCount);
});

it('forbids the table to an administrator who may not list announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsRunningAnnouncementsAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(RunningAnnouncementsTable::class)->assertForbidden();
});
