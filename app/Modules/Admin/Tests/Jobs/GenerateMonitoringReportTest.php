<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

beforeEach(function (): void {
    app()->setLocale('en');
    config()->set('module.admin_monitoring.reports.disk', 'reports-test');
    Storage::fake('reports-test');
    Pdf::fake();

    if (! Route::has('filament.admin.resources.monitoring-reports.index')) {
        Route::get('/admin/monitoring-reports', static fn (): string => '')->name('filament.admin.resources.monitoring-reports.index');
        Route::getRoutes()->refreshNameLookups();
    }
});

function reportRequester(): User
{
    return UserFactory::new()->createOne(['preferred_locale' => PreferredLocale::SPANISH]);
}

/**
 * The stored data of the only notice of the account.
 *
 * @return array<array-key, mixed>
 */
function reportNotice(User $user): array
{
    return $user->notifications()->sole()->data;
}

it('generates the report and tells who asked for it, in their language and with a link', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->createOne([
        'type' => MonitoringReportType::HealthCheck, 'target_key' => 'Redis', 'requested_by_user_id' => $user,
    ]);

    dispatch_sync(new GenerateMonitoringReport($monitoringReport));

    expect($monitoringReport->refresh()->status)->toBe(MonitoringReportStatus::Ready)
        ->and(reportNotice($user))->toMatchArray([
            'title' => 'Tu reporte está listo', 'body' => 'Check de salud: Redis, PDF', 'status' => 'success',
        ])
        ->and(data_get(reportNotice($user), 'actions.0.url'))->toEndWith('/admin/monitoring-reports')
        ->and(app()->getLocale())->toBe('en');
});

it('marks the report as failed and leaves the exception out of the notice', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->createOne([
        'type' => MonitoringReportType::HealthCheck, 'target_key' => 'gone', 'requested_by_user_id' => $user,
    ]);

    expect(fn (): mixed => dispatch_sync(new GenerateMonitoringReport($monitoringReport)))->toThrow(RuntimeException::class)
        ->and($monitoringReport->refresh()->status)->toBe(MonitoringReportStatus::Failed)
        ->and(reportNotice($user))->toMatchArray(['title' => 'No se pudo generar tu reporte', 'status' => 'danger'])
        ->and(json_encode(reportNotice($user)))->not->toContain('no longer exists');
});

it('generates a failed report that is retried', function (): void {
    $monitoringReport = MonitoringFactories::report()->failed()->createOne();

    dispatch_sync(new GenerateMonitoringReport($monitoringReport));

    expect($monitoringReport->refresh()->status)->toBe(MonitoringReportStatus::Ready);
});

it('keeps a report that was already ready', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->ready('monitoring-reports/kept.pdf')->createOne(['requested_by_user_id' => $user]);
    $generateMonitoringReport = new GenerateMonitoringReport($monitoringReport);

    dispatch_sync($generateMonitoringReport);
    $generateMonitoringReport->failed(null);

    expect($monitoringReport->refresh())
        ->status->toBe(MonitoringReportStatus::Ready)
        ->path->toBe('monitoring-reports/kept.pdf')
        ->and($user->notifications()->count())->toBe(0);
});

it('ends without an error when the report was deleted while it waited', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->createOne(['requested_by_user_id' => $user]);
    config()->set('queue.default', 'database');
    dispatch(new GenerateMonitoringReport($monitoringReport));
    expect(DB::table('jobs')->count())->toBe(1);
    $monitoringReport->delete();

    expect(Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']))->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($user->notifications()->count())->toBe(0);
});

it('tells nothing when the report was deleted before it failed', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->createOne(['requested_by_user_id' => $user]);
    $monitoringReport->delete();

    new GenerateMonitoringReport($monitoringReport)->failed(new RuntimeException('Chrome did not start.'));

    expect($user->notifications()->count())->toBe(0);
});

it('ends without an error when the account was deleted while it waited', function (): void {
    $user = reportRequester();
    $monitoringReport = MonitoringFactories::report()->createOne(['requested_by_user_id' => $user]);
    MonitoringReport::query()->whereKey($monitoringReport->id)->update(['requested_by_user_id' => null]);

    dispatch_sync(new GenerateMonitoringReport($monitoringReport->refresh()));

    expect($monitoringReport->refresh()->status)->toBe(MonitoringReportStatus::Ready);
});

it('takes longer than Chrome with the charts and less than the worker', function (): void {
    $timeout = new ReflectionClass(GenerateMonitoringReport::class)->getAttributes(Timeout::class)[0]->newInstance()->timeout;

    expect($timeout)->toBeLessThan(config()->integer('horizon.defaults.supervisor-1.timeout'))
        ->toBeGreaterThan(config()->integer('laravel-pdf.chrome.startup_timeout') + (config()->integer('laravel-pdf.chrome.timeout') + config()->integer('laravel-pdf.chrome.operation_timeout')) / 1000 + 5);
});
