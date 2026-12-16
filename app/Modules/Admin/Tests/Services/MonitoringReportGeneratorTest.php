<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportGenerator;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Drivers\PdfDriver;
use Spatie\LaravelPdf\Drivers\SupportsReadiness;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfOptions;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    app()->setLocale('en');
    config()->set('module.admin_monitoring.reports.disk', 'reports-test');
    Storage::fake('reports-test');
});

/**
 * Replaces Chrome with a driver that runs the closure and returns what it returns as the PDF.
 *
 * @param  Closure(): string  $generate
 */
function fakeReportPdfDriver(Closure $generate): void
{
    app()->instance(PdfDriver::class, new readonly class($generate) implements PdfDriver, SupportsReadiness
    {
        /**
         * @param  Closure(): string  $generate
         */
        public function __construct(private Closure $generate) {}

        public function generatePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): string
        {
            return ($this->generate)();
        }

        public function savePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options, string $path): void {}
    });
}

it('stores the file of every type and marks the report as ready', function (MonitoringReportType $monitoringReportType, ?string $targetKey): void {
    MonitoredScheduledTask::query()->create(['name' => 'database-backup', 'type' => 'job', 'cron_expression' => '0 1 * * *', 'grace_time_in_minutes' => 5]);
    fakeReportPdfDriver(static fn (): string => '%PDF-content');
    $monitoringReport = MonitoringFactories::report()->createOne(['type' => $monitoringReportType, 'target_key' => $targetKey]);

    expect(resolve(MonitoringReportGenerator::class)->generate($monitoringReport))->toBeTrue()
        ->and($monitoringReport)
        ->status->toBe(MonitoringReportStatus::Ready)
        ->disk->toBe('reports-test')
        ->path->toMatch('#^monitoring-reports/[0-9a-f-]{36}\.pdf$#')
        ->size->toBe(strlen('%PDF-content'))
        ->generated_at->toEqual(CarbonImmutable::now())
        ->and(Storage::disk('reports-test')->get((string) $monitoringReport->path))->toBe('%PDF-content');
})->with([
    [MonitoringReportType::System, null],
    [MonitoringReportType::Incidents, null],
    [MonitoringReportType::ScheduledTask, 'database-backup'],
    [MonitoringReportType::HealthCheck, 'Redis'],
]);

it('writes the report in its own language, with its period and who asked for it', function (): void {
    Pdf::fake();
    $monitoringReport = MonitoringFactories::report()->createOne([
        'locale' => PreferredLocale::SPANISH,
        'period_days' => 30,
        'requested_by_user_id' => UserFactory::new()->createOne(['name' => 'Ada Lovelace']),
    ]);

    resolve(MonitoringReportGenerator::class)->generate($monitoringReport);

    Pdf::assertSee(['<html lang="es">', 'Últimos 30 días', 'Generado por Ada Lovelace']);
    expect(app()->getLocale())->toBe('en');
});

it('stores nothing when its task or check no longer exists', function (MonitoringReportType $monitoringReportType, string $message): void {
    $monitoringReport = MonitoringFactories::report()->createOne(['type' => $monitoringReportType, 'target_key' => 'gone', 'locale' => PreferredLocale::SPANISH]);

    expect(fn () => resolve(MonitoringReportGenerator::class)->generate($monitoringReport))
        ->toThrow(RuntimeException::class, $message)
        ->and($monitoringReport->refresh()->status)->toBe(MonitoringReportStatus::Pending)
        ->and(Storage::disk('reports-test')->allFiles())->toBeEmpty()
        ->and(app()->getLocale())->toBe('en');
})->with([
    [MonitoringReportType::ScheduledTask, 'The scheduled task "gone"'],
    [MonitoringReportType::HealthCheck, 'The health check "gone"'],
]);

it('restores the language and stores nothing when the PDF fails', function (): void {
    fakeReportPdfDriver(static fn (): string => throw new RuntimeException('Chrome did not start.'));
    $monitoringReport = MonitoringFactories::report()->createOne(['locale' => PreferredLocale::SPANISH]);

    expect(fn () => resolve(MonitoringReportGenerator::class)->generate($monitoringReport))
        ->toThrow(RuntimeException::class, 'Chrome did not start.')
        ->and(app()->getLocale())->toBe('en')
        ->and(Storage::disk('reports-test')->allFiles())->toBeEmpty();
});

it('does not keep the file of a report that was deleted in the meantime', function (): void {
    $monitoringReport = MonitoringFactories::report()->createOne();
    fakeReportPdfDriver(static function (): string {
        MonitoringReport::query()->delete();

        return '%PDF';
    });

    expect(resolve(MonitoringReportGenerator::class)->generate($monitoringReport))->toBeFalse()
        ->and(Storage::disk('reports-test')->allFiles())->toBeEmpty();
});
