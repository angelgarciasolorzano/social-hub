<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\User\Database\Factories\AccountStatusChangeFactory;
use App\User\Enums\AccountStatus;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

function actingAsNeedsAttentionAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): User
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
 * An announcement in review, last submitted the given number of days ago.
 */
function createAnnouncementWaitingForReview(int $daysAgo): void
{
    $announcement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
    AnnouncementTestData::recordSubmission($announcement, CarbonImmutable::now()->subDays($daysAgo));
}

/**
 * A suspended account, suspended the given number of days ago.
 */
function createSuspendedAccount(string $name, int $daysAgo): User
{
    $user = createUser();
    $user->forceFill(['name' => $name, 'status' => AccountStatus::Suspended])->save();

    AccountStatusChangeFactory::new()
        ->suspended()
        ->for($user)
        ->createOne(['created_at' => CarbonImmutable::now()->subDays($daysAgo)]);

    return $user;
}

function storeFreshDashboardBackup(): void
{
    storeBackupArchive((new RunDatabaseBackup)->filename, 'dashboard backup', now()->subMinutes(30));
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    config()->set('backup.backup.name', 'social-hub-test');
    config()->set('backup.monitor_backups.0.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);
    Storage::fake('backups');

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('shows the announcements to review, the recent suspensions and the backup problems', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator(
        $testCase,
        AdminPermission::AdminAnnouncementsReview,
        AdminPermission::AdminAnnouncementsViewAny,
        AdminPermission::AdminUsersViewAny,
        AdminPermission::AdminUsersView,
        AdminPermission::AdminBackupsView,
    );
    createAnnouncementWaitingForReview(1);
    createAnnouncementWaitingForReview(3);
    $suspendedUser = createSuspendedAccount('Recently Suspended', 2);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Announcements to review')
        ->assertSeeText('2 announcements are waiting for review')
        ->assertSeeText('1 has waited more than 2 days')
        ->assertSee(AnnouncementResource::getUrl('index', panel: 'admin'))
        ->assertSeeText('Recently suspended accounts')
        ->assertSeeText('Recently Suspended')
        ->assertSeeText('Suspended 2 days ago')
        ->assertSee(UserResource::getUrl('view', ['record' => $suspendedUser], panel: 'admin'))
        ->assertSeeText('There are no backups yet')
        ->assertSee(BackupManagement::getUrl(panel: 'admin'))
        ->assertDontSeeText('Nothing pending');
});

it('leaves out old suspensions and accounts that were reactivated', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    createSuspendedAccount('Suspended Long Ago', 8);
    $reactivatedUser = createSuspendedAccount('Reactivated Since', 1);
    $reactivatedUser->forceFill(['status' => AccountStatus::Active])->save();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertDontSeeText('Suspended Long Ago')
        ->assertDontSeeText('Reactivated Since')
        ->assertSeeText('Nothing pending');
});

it('loads the suspended accounts without a query per row', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny);

    $queryCount = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(NeedsAttentionWidget::class);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createSuspendedAccount('First Suspended', 1);
    $queryCount();
    $oneRowQueryCount = $queryCount();

    foreach (range(2, 5) as $position) {
        createSuspendedAccount("Suspended {$position}", 1);
    }

    expect($queryCount())->toBe($oneRowQueryCount);
});

it('hides the announcements to an administrator who may not review them', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminAnnouncementsViewAny, AdminPermission::AdminUsersViewAny);
    createAnnouncementWaitingForReview(3);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertDontSeeText('Announcements to review')
        ->assertSeeText('Nothing pending');
});

it('says nothing is pending when every allowed section is clear', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator(
        $testCase,
        AdminPermission::AdminAnnouncementsReview,
        AdminPermission::AdminUsersViewAny,
        AdminPermission::AdminBackupsView,
    );
    storeFreshDashboardBackup();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Nothing pending')
        ->assertSeeText('Everything is in order.')
        ->assertDontSeeText('Backups');
});

it('says the backup status is unavailable and keeps the other sections when the backup storage fails', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny, AdminPermission::AdminBackupsView);
    createSuspendedAccount('Recently Suspended', 1);
    config()->set('backup.backup.destination.disks', []);
    Exceptions::fake();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('The backup status could not be loaded')
        ->assertSeeText('Recently Suspended');

    Exceptions::assertReported(RuntimeException::class);
});

it('forbids the widget to an administrator who may see no section', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(NeedsAttentionWidget::class)->assertForbidden();
});
