<?php

declare(strict_types=1);

use App\Modules\Admin\Data\DashboardBackupSummaryData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The concern's methods, through an object that uses it. It is an anonymous class: a named class in a test file
 * would break Composer's PSR-4 autoload map.
 *
 * @return array{
 *     summary: Closure(User): DashboardBackupSummaryData,
 *     age: Closure(DashboardBackupSummaryData): string,
 *     description: Closure(DashboardBackupSummaryData): string,
 *     color: Closure(DashboardBackupSummaryData): string,
 *     problems: Closure(DashboardBackupSummaryData): list<string>,
 * }
 */
function backupSummaryReader(): array
{
    $reader = new class
    {
        use ReadsDashboardBackupSummary;

        public function summary(User $authenticatedUser): DashboardBackupSummaryData
        {
            return $this->backupSummary($authenticatedUser);
        }

        public function age(DashboardBackupSummaryData $dashboardBackupSummaryData): string
        {
            return $this->formatLatestBackupAge($dashboardBackupSummaryData);
        }

        public function description(DashboardBackupSummaryData $dashboardBackupSummaryData): string
        {
            return $this->formatBackupDescription($dashboardBackupSummaryData);
        }

        public function color(DashboardBackupSummaryData $dashboardBackupSummaryData): string
        {
            return $this->backupSummaryColor($dashboardBackupSummaryData);
        }

        /**
         * @return list<string>
         */
        public function problems(DashboardBackupSummaryData $dashboardBackupSummaryData): array
        {
            return $this->backupProblems($dashboardBackupSummaryData);
        }
    };

    return [
        'summary' => $reader->summary(...),
        'age' => $reader->age(...),
        'description' => $reader->description(...),
        'color' => $reader->color(...),
        'problems' => $reader->problems(...),
    ];
}

function backupReaderAdministrator(): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);
    $user->givePermissionTo(AdminPermission::AdminBackupsView->value);

    return $user;
}

function dashboardBackupSummary(int $availableCount, int $totalCount, ?string $latestCreatedAt, bool $healthy = true): DashboardBackupSummaryData
{
    return new DashboardBackupSummaryData(
        availableCount: $availableCount,
        totalCount: $totalCount,
        latestCreatedAt: $latestCreatedAt,
        healthy: $healthy,
    );
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    config()->set('backup.backup.name', 'social-hub-test');
    config()->set('backup.monitor_backups.0.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('summarizes the available backups and their latest date without filenames', function (): void {
    Storage::fake('backups');
    $olderBackupFilename = (new RunDatabaseBackup)->filename;
    storeBackupArchive($olderBackupFilename, 'older backup', now()->subHours(2));
    $latestBackupFilename = (new RunDatabaseBackup)->filename;
    storeBackupArchive($latestBackupFilename, 'latest backup', now()->subMinutes(30));

    $dashboardBackupSummaryData = backupSummaryReader()['summary'](backupReaderAdministrator());

    expect($dashboardBackupSummaryData->availableCount)->toBe(2)
        ->and($dashboardBackupSummaryData->totalCount)->toBe(2)
        ->and($dashboardBackupSummaryData->latestCreatedAt)->toBe(now()->subMinutes(30)->toIso8601String())
        ->and(serialize(Cache::get(DashboardBackupSummaryCache::KEY)))
        ->not->toContain($olderBackupFilename)
        ->not->toContain($latestBackupFilename);
});

it('keeps the summary cached for five minutes', function (): void {
    Storage::fake('backups');
    $authenticatedUser = backupReaderAdministrator();
    storeBackupArchive((new RunDatabaseBackup)->filename, 'first backup');

    expect(backupSummaryReader()['summary']($authenticatedUser)->totalCount)->toBe(1);

    $this->travel(3)->minutes();
    storeBackupArchive((new RunDatabaseBackup)->filename, 'second backup');

    expect(backupSummaryReader()['summary']($authenticatedUser)->totalCount)->toBe(1);

    $this->travel(3)->minutes();

    expect(backupSummaryReader()['summary']($authenticatedUser)->totalCount)->toBe(2);
});

it('lets the error of the backup storage reach the caller and caches nothing', function (): void {
    config()->set('backup.backup.destination.disks', []);
    Storage::fake('backups');

    expect(fn (): DashboardBackupSummaryData => backupSummaryReader()['summary'](backupReaderAdministrator()))
        ->toThrow(RuntimeException::class, 'The dedicated backup disk is not configured as a backup destination.')
        ->and(Cache::has(DashboardBackupSummaryCache::KEY))->toBeFalse();
});

it('describes the latest backup, the availability and the destination health', function (): void {
    $dashboardBackupSummaryData = dashboardBackupSummary(2, 2, now()->subMinutes(30)->toIso8601String());
    $emptySummary = dashboardBackupSummary(0, 0, null, healthy: false);

    expect(backupSummaryReader()['age']($dashboardBackupSummaryData))->toBe('30 minutes ago')
        ->and(backupSummaryReader()['description']($dashboardBackupSummaryData))->toBe('2/2 available · Destination healthy')
        ->and(backupSummaryReader()['color']($dashboardBackupSummaryData))->toBe('success')
        ->and(backupSummaryReader()['age']($emptySummary))->toBe('Unavailable')
        ->and(backupSummaryReader()['description']($emptySummary))->toBe('No backups found · 0/0 available · Destination needs attention')
        ->and(backupSummaryReader()['color']($emptySummary))->toBe('warning')
        ->and(backupSummaryReader()['color'](dashboardBackupSummary(1, 2, now()->toIso8601String())))->toBe('warning');
});

it('finds no backup problems with a healthy destination and a recent backup', function (): void {
    expect(backupSummaryReader()['problems'](dashboardBackupSummary(2, 2, now()->subHours(2)->toIso8601String())))
        ->toBeEmpty();
});

it('names each backup problem', function (DashboardBackupSummaryData $dashboardBackupSummaryData, array $expectedProblems): void {
    expect(backupSummaryReader()['problems']($dashboardBackupSummaryData))->toBe($expectedProblems);
})->with([
    'an unhealthy destination' => fn (): array => [
        dashboardBackupSummary(1, 1, now()->toIso8601String(), healthy: false),
        ['The backup destination needs attention'],
    ],
    'no backups' => fn (): array => [
        dashboardBackupSummary(0, 0, null),
        ['There are no backups yet'],
    ],
    'backups that are not available' => fn (): array => [
        dashboardBackupSummary(1, 3, now()->toIso8601String()),
        ['2 backups are not available'],
    ],
    'no available backup' => fn (): array => [
        dashboardBackupSummary(0, 1, null),
        ['1 backup is not available'],
    ],
    'a stale latest backup' => fn (): array => [
        dashboardBackupSummary(1, 1, now()->subHours(49)->toIso8601String()),
        ['The latest backup is more than 48 hours old'],
    ],
    'several problems' => fn (): array => [
        dashboardBackupSummary(1, 2, now()->subDays(3)->toIso8601String(), healthy: false),
        [
            'The backup destination needs attention',
            '1 backup is not available',
            'The latest backup is more than 48 hours old',
        ],
    ],
]);

it('does not count a backup made exactly 48 hours ago as stale', function (): void {
    expect(backupSummaryReader()['problems'](dashboardBackupSummary(1, 1, now()->subHours(48)->toIso8601String())))
        ->toBeEmpty();
});
