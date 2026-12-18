<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    Storage::fake('local');
});

function pruneMonitoringReports(): void
{
    Artisan::call('model:prune', ['--model' => [MonitoringReport::class]]);
}

it('reads back its type, format, language and status', function (): void {
    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['locale' => PreferredLocale::SPANISH]);
    $monitoringReport->refresh();

    expect($monitoringReport->type)->toBe(MonitoringReportType::System)
        ->and($monitoringReport->format)->toBe(MonitoringReportFormat::Pdf)
        ->and($monitoringReport->locale)->toBe(PreferredLocale::SPANISH)
        ->and($monitoringReport->status)->toBe(MonitoringReportStatus::Ready)
        ->and($monitoringReport->requestedBy)->toBeInstanceOf(User::class);
});

it('keeps the report when the account that asked for it is deleted', function (): void {
    $monitoringReport = MonitoringFactories::report()->ready()->createOne();

    User::query()->whereKey($monitoringReport->requested_by_user_id)->delete();
    $monitoringReport->refresh();

    expect($monitoringReport->requested_by_user_id)->toBeNull()
        ->and($monitoringReport->requestedBy)->toBeNull();
});

it('prunes the reports older than 30 days with their files', function (): void {
    Storage::disk('local')->put('monitoring-reports/old.pdf', 'old');
    Storage::disk('local')->put('monitoring-reports/recent.pdf', 'recent');
    MonitoringFactories::report()->ready('monitoring-reports/old.pdf')->createOne(['created_at' => now()->subDays(31)]);
    MonitoringFactories::report()->failed()->createOne(['created_at' => now()->subDays(31)]);
    $monitoringReport = MonitoringFactories::report()->ready('monitoring-reports/recent.pdf')->createOne(['created_at' => now()->subDays(29)]);

    pruneMonitoringReports();

    expect(MonitoringReport::query()->pluck('id')->all())->toBe([$monitoringReport->id])
        ->and(Storage::disk('local')->allFiles())->toBe(['monitoring-reports/recent.pdf']);
});

it('prunes a report whose file is already gone', function (): void {
    Exceptions::fake();
    MonitoringFactories::report()->ready('monitoring-reports/gone.pdf')->createOne(['created_at' => now()->subDays(31)]);

    pruneMonitoringReports();

    expect(MonitoringReport::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
});

it('keeps a report whose file could not be deleted and prunes the others', function (): void {
    Exceptions::fake();
    Storage::disk('local')->put('monitoring-reports/old.pdf', 'old');

    /** @var FilesystemAdapter&MockInterface $mock */
    $mock = Mockery::mock(FilesystemAdapter::class);
    $mock->shouldReceive('delete')->once()->andReturnFalse();
    Storage::set('broken', $mock);

    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['disk' => 'broken', 'created_at' => now()->subDays(31)]);
    MonitoringFactories::report()->ready('monitoring-reports/old.pdf')->createOne(['created_at' => now()->subDays(31)]);

    pruneMonitoringReports();

    expect(MonitoringReport::query()->pluck('id')->all())->toBe([$monitoringReport->id]);
    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => str_contains($runtimeException->getMessage(), "report {$monitoringReport->id} could not be deleted"));
});

it('indexes the reports by who asked for them and their status, and by date', function (): void {
    /** @var list<array{columns: list<string>}> $indexes */
    $indexes = Schema::getIndexes('monitoring_reports');

    expect(array_column($indexes, 'columns'))
        ->toContain(['requested_by_user_id', 'status'])
        ->toContain(['created_at']);
});

it('drops the table when rolled back', function (): void {
    try {
        Artisan::call('migrate:rollback', [
            '--path' => __DIR__.'/../../Database/Migrations/2026_12_17_000000_create_monitoring_reports_table.php',
            '--realpath' => true,
        ]);

        expect(Schema::hasTable('monitoring_reports'))->toBeFalse()
            ->and(Schema::hasTable('monitoring_incidents'))->toBeTrue();
    } finally {
        Artisan::call('migrate:fresh');
    }
});
