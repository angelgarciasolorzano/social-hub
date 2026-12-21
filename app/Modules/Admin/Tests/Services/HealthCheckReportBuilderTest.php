<?php

declare(strict_types=1);

use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Services\HealthCheckReportBuilder;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    app()->setLocale('en');
});

function checkReport(string $checkName, int $days = 7, ?string $generatedBy = 'Ada'): ReportDocumentData
{
    return resolve(HealthCheckReportBuilder::class)->build($checkName, $days, $generatedBy);
}

/**
 * The sections of the report keyed by their title.
 *
 * @return array<string, ReportSectionData>
 */
function checkReportSections(string $checkName, int $days = 7): array
{
    return array_column(checkReport($checkName, $days)->sections, null, 'title');
}

it('has its sections in order, in the current language and with the name of the check', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);
    storeHealthHistoryRun('DatabaseSize', 'ok', ['database_size' => 1.5], '2026-12-17 11:00:00');

    expect(checkReport('DatabaseSize')->title)->toBe(implode(': ', [
        translatedTextIn($preferredLocale, 'admin/reports.types.health_check'),
        translatedTextIn($preferredLocale, 'admin/health.checks.database_size'),
    ]))->and(array_keys(checkReportSections('DatabaseSize')))->toBe(array_map(
        static fn (string $key): string => translatedTextIn($preferredLocale, "admin/reports.document.sections.{$key}"),
        ['summary', 'measurements', 'trend', 'status_changes', 'incidents'],
    ));
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('compares the latest measurements with the limits of the check', function (): void {
    config()->set('module.admin_monitoring.health.disk_warning_percentage', 60);
    config()->set('module.admin_monitoring.health.disk_failure_percentage', 80);
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 40], '2026-12-17 10:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 65], '2026-12-17 11:00:00');

    $sections = checkReportSections('UsedDiskSpace');

    expect($sections['Measurements']->tables[0]['rows'])->toHaveCount(1)
        ->and(array_slice($sections['Measurements']->tables[0]['rows'][0], 1))->toBe(['65 %', '60 %', '80 %'])
        ->and(array_column($sections['Summary']->facts, 'value', 'label'))->toMatchArray(['Status' => 'Warning', 'Availability' => '50 %']);
});

it('draws each measurement in its own chart, with a dash for a missing limit', function (): void {
    storeHealthHistoryRun('DatabaseTableSize', 'ok', [
        'jobs' => ['name' => 'jobs', 'actualSize' => 1, 'maxSize' => null],
        'activity_log' => ['name' => 'activity_log', 'actualSize' => 12.5, 'maxSize' => 500],
    ], '2026-12-17 11:00:00');

    $sections = checkReportSections('DatabaseTableSize');

    expect($sections['Trend']->charts)->toHaveCount(2)
        ->and($sections['Trend']->charts[1]->labels)->toBe(['Dec 17 11:00'])
        ->and($sections['Trend']->charts[1]->unit)->toBe('MB')
        ->and($sections['Trend']->charts[1]->series[0]['values'])->toBe([12.5])
        ->and($sections['Measurements']->tables[0]['rows'][0][3])->toBe('—');
});

it('draws one point per day in a period longer than the history', function (): void {
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();
    $healthCheckDailySummaryFactory->createOne([
        'check_name' => 'DatabaseSize',
        'date' => '2026-12-01',
        'measurements' => ['database_size' => ['min' => 1.0, 'max' => 1.0, 'last' => 1.0]],
    ]);
    storeHealthHistoryRun('DatabaseSize', 'ok', ['database_size' => 1.5], '2026-12-17 11:00:00');

    $reportChartData = checkReportSections('DatabaseSize', 30)['Trend']->charts[0];

    expect($reportChartData->labels)->toBe(['Dec 1', 'Dec 17'])
        ->and($reportChartData->series[0]['values'])->toBe([1.0, 1.5]);
});

it('has no measurements nor trend for a check that measures nothing', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-17 11:00:00');

    expect(array_keys(checkReportSections('Redis')))->toBe(['Summary', 'Status changes of the last 7 days', 'Incidents']);
});

it('lists the status changes, newest first, the current one still active', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-17 09:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-17 10:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-17 11:00:00');

    $rows = checkReportSections('Redis')['Status changes of the last 7 days']->tables[0]['rows'];

    expect($rows)->toHaveCount(2)
        ->and(array_slice($rows[0], 1))->toBe(['Dec 17, 2026 10:00', 'Still active', '2 hours', '—'])
        ->and(array_slice($rows[1], 1))->toBe(['Dec 17, 2026 09:00', 'Dec 17, 2026 10:00', '1 hour', '—']);
});

it('shows the known message of each status change in the current language, and a dash for any other', function (): void {
    app()->setLocale('es');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-17 08:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'failed', ['disk_space_used_percentage' => 95], '2026-12-17 09:00:00', 'The disk is almost full (95% used).');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-17 10:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 60], '2026-12-17 11:00:00', 'Something nobody translated.');

    $table = checkReportSections('UsedDiskSpace')['Cambios de estado de los últimos 7 días']->tables[0];

    expect(array_last($table['headings']))->toBe('Mensaje')
        ->and(array_column($table['rows'], 4))->toBe(['—', '—', 'El disco está casi lleno: 95 % usado.', '—']);
});

it('leaves out the technical part of an error', function (): void {
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-17 11:00:00', 'Could not connect to the database: `SQLSTATE[HY000] [2002] db.internal`');

    expect(serialize(checkReport('Database')))->not->toContain('db.internal')
        ->and(checkReportSections('Database')['Status changes of the last 7 days']->tables[0]['rows'][0][4])->toBe('—');
});

it('lists only the incidents of the check', function (): void {
    MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->createOne();

    expect(checkReportSections('Redis')['Incidents']->tables[0]['rows'])->toHaveCount(1);
});

it('has no incidents section for the scheduled tasks check, whose incidents are of each task', function (): void {
    expect(checkReportSections('ScheduledTasks'))->not->toHaveKey('Incidents');
});

it('is a valid document for a check that never ran', function (): void {
    $sections = checkReportSections('Redis');

    expect(array_column($sections['Summary']->facts, 'value', 'label'))->toMatchArray(['Status' => 'Not available', 'Availability' => 'Not available'])
        ->and($sections['Status changes of the last 7 days']->tables)->toBeEmpty()
        ->and(checkReport('Redis', generatedBy: null)->generatedBy)->toBeNull();
});

it('never carries the stored messages', function (): void {
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-17 11:00:00', 'SECRET-MESSAGE');
    MonitoringFactories::incident()->createOne(['message' => 'SECRET-MESSAGE']);

    expect(serialize(checkReport('Redis')))->not->toContain('SECRET-MESSAGE');
});
