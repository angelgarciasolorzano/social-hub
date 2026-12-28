<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * Store one health check run, with one result per given status.
 *
 * @param  list<string>  $statuses
 */
function storeNavigationHealthRun(array $statuses, string $batch, CarbonImmutable $finishedAt): void
{
    foreach ($statuses as $position => $status) {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
        $healthCheckResultHistoryItem->forceFill([
            'check_name' => 'Check'.$position,
            'check_label' => 'Check '.$position,
            'status' => $status,
            'notification_message' => '',
            'short_summary' => '',
            'meta' => [],
            'ended_at' => $finishedAt,
            'created_at' => $finishedAt,
            'batch' => $batch,
        ])->save();
    }
}

/**
 * Store a task due daily at 03:00 that ran today at 03:00 unless told otherwise.
 *
 * @param  array<model-property<MonitoredScheduledTask>, mixed>  $attributes
 */
function storeNavigationTask(string $name, array $attributes = []): void
{
    $ranAt = CarbonImmutable::now()->setTime(3, 0);

    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => $ranAt,
        'last_finished_at' => $ranAt->addMinute(),
        'created_at' => CarbonImmutable::now()->subWeek(),
        ...$attributes,
    ])->save();
}

function storeNavigationFailedJob(CarbonImmutable $failedAt): void
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne(['failed_at' => $failedAt]);
}

/**
 * How to read each count, keyed by its section.
 *
 * @return array<string, array{Closure(MonitoringNavigationCounts): mixed}>
 */
function navigationCountReaders(): array
{
    return [
        'health' => [static fn (MonitoringNavigationCounts $monitoringNavigationCounts): ?int => $monitoringNavigationCounts->failingHealthChecks()],
        'scheduled tasks' => [static fn (MonitoringNavigationCounts $monitoringNavigationCounts): ?int => $monitoringNavigationCounts->problemScheduledTasks()],
        'queue' => [static fn (MonitoringNavigationCounts $monitoringNavigationCounts): ?int => $monitoringNavigationCounts->failedJobs()],
        'incidents' => [static fn (MonitoringNavigationCounts $monitoringNavigationCounts): ?array => $monitoringNavigationCounts->unresolvedIncidents()],
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

it('counts the checks that failed in the latest run, without warnings or older runs', function (): void {
    storeNavigationHealthRun(['failed', 'failed', 'failed', 'failed'], 'older-run', CarbonImmutable::now()->subMinute());
    storeNavigationHealthRun(['ok', 'failed', 'crashed', 'warning'], 'latest-run', CarbonImmutable::now());

    expect(resolve(MonitoringNavigationCounts::class)->failingHealthChecks())->toBe(2);
});

it('counts the late and failed scheduled tasks', function (): void {
    $yesterday = CarbonImmutable::now()->subDay()->setTime(3, 0);

    storeNavigationTask('healthy:task');
    storeNavigationTask('late:task', ['last_started_at' => $yesterday, 'last_finished_at' => $yesterday->addMinute()]);
    storeNavigationTask('failed:task', ['last_finished_at' => null, 'last_failed_at' => CarbonImmutable::now()->setTime(3, 1)]);

    expect(resolve(MonitoringNavigationCounts::class)->problemScheduledTasks())->toBe(2);
});

it('counts the jobs that failed in the last 24 hours without asking Horizon', function (): void {
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->shouldNotReceive('all'));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->shouldNotReceive('get'));

    storeNavigationFailedJob(CarbonImmutable::now()->subHours(2));
    storeNavigationFailedJob(CarbonImmutable::now()->subHours(23));
    storeNavigationFailedJob(CarbonImmutable::now()->subHours(25));

    expect(resolve(MonitoringNavigationCounts::class)->failedJobs())->toBe(2);
});

it('counts the unresolved incidents and gives their highest severity', function (MonitoringSeverity $monitoringSeverity): void {
    MonitoringFactories::incident()->createOne(['severity' => MonitoringSeverity::Warning]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->acknowledged()->createOne(['severity' => $monitoringSeverity]);
    MonitoringFactories::incident()->resolved()->createOne(['severity' => MonitoringSeverity::Critical]);

    expect(resolve(MonitoringNavigationCounts::class)->unresolvedIncidents())
        ->toBe(['count' => 2, 'severity' => $monitoringSeverity]);
})->with(MonitoringSeverity::cases());

it('gives null when nothing needs attention', function (Closure $readCount): void {
    storeNavigationHealthRun(['ok', 'warning', 'skipped'], 'latest-run', CarbonImmutable::now());
    storeNavigationTask('healthy:task');
    storeNavigationFailedJob(CarbonImmutable::now()->subDays(2));
    MonitoringFactories::incident()->resolved()->createOne();

    expect($readCount(resolve(MonitoringNavigationCounts::class)))->toBeNull();
})->with(navigationCountReaders());

it('gives null when nothing was stored yet', function (Closure $readCount): void {
    expect($readCount(resolve(MonitoringNavigationCounts::class)))->toBeNull();
})->with(navigationCountReaders());

it('reads each count once per request, also when there is nothing to show', function (Closure $readCount): void {
    $readCount(resolve(MonitoringNavigationCounts::class));

    DB::enableQueryLog();
    $readCount(resolve(MonitoringNavigationCounts::class));

    expect(DB::getQueryLog())
        ->toBeEmpty();
})->with(navigationCountReaders());

it('reads the counts again in the next request', function (): void {
    expect(resolve(MonitoringNavigationCounts::class)->failedJobs())->toBeNull();

    storeNavigationFailedJob(CarbonImmutable::now()->subHour());
    app()->forgetScopedInstances();

    expect(resolve(MonitoringNavigationCounts::class)->failedJobs())->toBe(1);
});
