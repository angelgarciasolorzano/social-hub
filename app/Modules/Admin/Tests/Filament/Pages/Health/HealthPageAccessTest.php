<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Support\Translation\TranslatedText;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Tests\TestCase;

/**
 * Register the given checks, so each one has a detail page, and store one run of them.
 *
 * @param  list<array{string, string, string, string}>  $results  The name, status, summary and message of each check.
 */
function storeHealthBoardRun(array $results, ?string $batch = null): void
{
    Health::clearChecks()->checks(array_map(static fn (array $result): Check => (new class extends Check
    {
        public function run(): Result
        {
            return Result::make()->ok();
        }
    })->name($result[0]), $results));

    foreach ($results as [$checkName, $status, $shortSummary, $notificationMessage]) {
        HealthCheckResultHistoryItem::query()->create([
            'check_name' => $checkName,
            'check_label' => $checkName,
            'status' => $status,
            'notification_message' => $notificationMessage,
            'short_summary' => $shortSummary,
            'meta' => [],
            'ended_at' => now(),
            'batch' => $batch ?? 'health-board-run',
        ]);
    }
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);

    Health::clearChecks()->checks([
        new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->ok();
            }
        },
    ]);
});

it('shows the health page and its navigation to a monitoring reader', function (AdminRole $adminRole): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText('Health');
})->with([AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator]);

it('puts the health page in the administration group in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    expect(HealthCheckResults::getNavigationGroup())->toBe('Administración')
        ->and(HealthCheckResults::getNavigationLabel())->toBe('Salud');
});

it('forbids the health page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))->assertForbidden();
});

it('lets a monitoring operator run the checks from the page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertOk();

    expect(HealthCheckResultHistoryItem::query()->count())->toBe(1);
});

it('forbids a monitoring reader from running the checks', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertForbidden();

    expect(HealthCheckResultHistoryItem::query()->exists())->toBeFalse();
});

it('names the checks in the panel language', function (string $locale, string $expectedLabel): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale($locale);

    expect(HealthCheckResults::checkLabel(new StoredCheckResult(name: 'UsedDiskSpace', label: 'Used Disk Space')))
        ->toBe($expectedLabel);
})->with([
    'English' => ['en', 'Disk space'],
    'Spanish' => ['es', 'Espacio en disco'],
]);

it('keeps the stored label of a check without a translation', function (): void {
    expect(HealthCheckResults::checkLabel(new StoredCheckResult(name: 'CustomCheck', label: 'Custom check')))
        ->toBe('Custom check');
});

it('translates the summaries and messages of the checks', function (string $group, string $storedText, string $expectedText): void {
    app()->setLocale('es');

    /** @var 'summaries'|'messages' $group */
    expect(HealthCheckResults::translatedText($group, $storedText))->toBe($expectedText);
})->with([
    'ok summary' => ['summaries', 'Ok', 'Correcto'],
    'two-word summary' => ['summaries', 'Not running', 'Detenido'],
    'percentage summary' => ['summaries', '20%', '20 %'],
    'fixed message' => ['messages', 'Horizon is running, but the status is paused.', 'Horizon se está ejecutando, pero está en pausa.'],
    'message with numbers' => ['messages', 'The disk is almost full (93% used).', 'El disco está casi lleno: 93 % usado.'],
    'empty message' => ['messages', '', ''],
]);

it('shows the checks that need attention before the healthy ones, with their message in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');
    storeHealthBoardRun([
        ['Database', 'ok', 'Ok', ''],
        ['UsedDiskSpace', 'warning', '93%', 'The disk is almost full (93% used).'],
        ['Horizon', 'failed', 'Not running', 'Horizon is not running.'],
    ]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeTextInOrder([
            '2 comprobaciones necesitan atención',
            'Necesitan atención',
            'Horizon', 'Con fallos', 'Horizon no se está ejecutando.',
            'Espacio en disco', 'Con advertencia', 'El disco está casi lleno: 93 % usado.',
            'Base de datos y almacenamiento', 'Base de datos', 'Correcto',
        ])
        ->assertDontSeeText(['Not running', 'Todo está bien']);
});

it('says that all is well when no check needs attention', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', '']]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText(__('admin/health.board.all_healthy'))
        ->assertDontSeeText(__('admin/health.board.needs_attention'));
});

it('keeps the texts of a check without a translation', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');
    storeHealthBoardRun([['CustomCheck', 'failed', 'Broken', 'Something custom broke.']]);

    Livewire::test(HealthCheckResults::class)->assertSeeText(['CustomCheck', 'Something custom broke.']);
});

it('escapes the message of a check', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['CustomCheck', 'failed', 'Broken', '<script>alert(1)</script>']]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText('<script>alert(1)</script>')
        ->assertDontSeeHtml('<script>alert(1)</script>');
});

it('links each check of the latest run to its detail page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', ''], ['Horizon', 'failed', 'Not running', 'Horizon is not running.']]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Database']).'"')
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Horizon']).'"');
});

it('leaves a check that is no longer registered without a link', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', '']]);
    Health::clearChecks();

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText('Database')
        ->assertDontSeeHtml(ViewHealthCheck::getUrl(['check' => 'Database']));
});

it('shows a saved run without links, date of the run included', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $batch = (string) Str::uuid();
    storeHealthBoardRun([['ScheduledTasks', 'failed', 'Needs attention', 'Late: backup:monitor.']], $batch);
    $this->travel(1)->hours();

    Livewire::withQueryParams(['run' => $batch])
        ->test(HealthCheckResults::class)
        ->assertSeeText(['Scheduled tasks', '1 late task.', 'Saved run'])
        ->assertDontSeeHtml('data-stale')
        ->assertDontSeeHtml(ViewHealthCheck::getUrl(['check' => 'ScheduledTasks']))
        ->assertDontSeeText(__('admin/health.detail.related.scheduled_tasks'));
});

it('also links the scheduled tasks check to the scheduled tasks page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['ScheduledTasks', 'failed', 'Needs attention', 'Late: backup:monitor.']]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtml('href="'.ScheduledTasks::getUrl().'"')
        ->assertSeeText(__('admin/health.detail.related.scheduled_tasks'));
});

it('warns that the results are late only after five minutes', function (int $minutes, bool $isStale): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', '']]);
    $this->travel($minutes)->minutes();

    $testable = Livewire::test(HealthCheckResults::class);

    $isStale ? $testable->assertSeeHtml('data-stale') : $testable->assertDontSeeHtml('data-stale');
})->with(['recent' => [4, false], 'late' => [6, true]]);

it('shows an empty state without results', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(HealthCheckResults::class)->assertSeeText(__('admin/health.board.empty'));
});

it('shows an empty state for a saved run that no longer exists', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', '']]);

    Livewire::withQueryParams(['run' => (string) Str::uuid()])
        ->test(HealthCheckResults::class)
        ->assertSeeText(__('admin/health.board.run_unavailable'))
        ->assertDontSeeHtml('data-check="Database"');
});

it('names the check that has failed the longest in the summary, with its age and a link to its detail', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $this->travelTo(now()->subDays(10));
    storeHealthBoardRun([['Backups', 'failed', 'Failed', 'The backup disk could not be read.']], 'first-run');
    $failingSince = now()->toImmutable();
    $this->travelBack();
    storeHealthBoardRun([['Database', 'ok', 'Ok', ''], ['Backups', 'failed', 'Failed', 'The backup disk could not be read.']]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText([
            '1 check needs attention',
            'Backups, since '.$failingSince->translatedFormat(TranslatedText::of('admin/monitoring.digest.date_format')).' ('.$failingSince->diffForHumans().')',
            __('admin/health.board.summary.view_problem'),
        ])
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Backups']).'"')
        ->assertSeeHtml(['data-fact="uptime"', 'data-fact="closest_measurement"', 'data-fact="open_incidents"'])
        ->assertDontSeeText('At zero');
});

it('lists the checks with problems in the last 24 hours first and counts the others', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([
        ['Database', 'ok', 'Ok', ''],
        ['Cache', 'ok', 'Ok', ''],
        ['UsedDiskSpace', 'warning', '93%', 'The disk is almost full (93% used).'],
        ['Horizon', 'failed', 'Not running', 'Horizon is not running.'],
    ]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtmlInOrder(['data-hours', 'data-hours-check="Horizon"', 'data-hours-check="UsedDiskSpace"'])
        ->assertDontSeeHtml('data-hours-check="Database"')
        ->assertSeeText(trans_choice('admin/health.board.hours.healthy', 2));
});

it('shows neither the figures nor the hours without results', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText(__('admin/health.board.empty'))
        ->assertDontSeeHtml(['data-fact=', 'data-hours', 'data-alert']);
});

it('shows a saved run without the history figures', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $batch = (string) Str::uuid();
    storeHealthBoardRun([['Horizon', 'failed', 'Not running', 'Horizon is not running.']], $batch);

    Livewire::withQueryParams(['run' => $batch])
        ->test(HealthCheckResults::class)
        ->assertSeeHtml('data-alert')
        ->assertSeeText('1 check needs attention')
        ->assertDontSeeHtml(['data-fact=', 'data-hours'])
        ->assertDontSeeText(__('admin/health.board.summary.view_problem'));
});

it('says since when a check fails on its card and links its open incident and the backups page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);
    $this->travelTo(now()->subDays(5));
    storeHealthBoardRun([['Backups', 'failed', 'Failed', 'The backup disk could not be read.']], 'first-run');
    $this->travelBack();
    storeHealthBoardRun([['Database', 'ok', 'Ok', ''], ['Backups', 'failed', 'Failed', 'The backup disk could not be read.']]);
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Backups')->create();

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtml('data-attention-check="Backups"')
        ->assertSeeText(['For 5 days', __('admin/health.detail.problem.open_incident'), __('admin/health.detail.related.backups')])
        ->assertSeeHtml('href="'.MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]).'"')
        ->assertSeeHtml('href="'.BackupManagement::getUrl().'"');
});

it('leaves out the incident link without an open incident and the backups link without access to backups', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Backups', 'failed', 'Failed', 'The backup disk could not be read.']]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Backups')->resolved()->create();

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtml('data-attention-check="Backups"')
        ->assertDontSeeText([__('admin/health.detail.problem.open_incident'), __('admin/health.detail.related.backups')])
        ->assertDontSeeHtml('href="'.BackupManagement::getUrl().'"');
});

it('lists every check by area with a bar against its limit only for the checks that measure something', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', ''], ['UsedDiskSpace', 'ok', '19%', ''], ['Horizon', 'failed', 'Not running', 'Horizon is not running.']]);
    HealthCheckResultHistoryItem::query()->where('check_name', 'UsedDiskSpace')->update(['meta' => ['disk_space_used_percentage' => 19]]);

    $html = Livewire::test(HealthCheckResults::class)
        ->assertSeeText(__('admin/health.board.all_checks.heading'))
        ->assertSeeHtml(['data-check="Database"', 'data-check="Horizon"', 'data-measurement-bar="19"', 'style="width: 19%"'])
        ->html();

    expect(substr_count($html, 'data-measurement-bar='))->toBe(1);
});

it('says in the open incidents figure since when the oldest one is open and links it', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Backups', 'failed', 'Failed', 'The backup disk could not be read.']]);
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Backups')->createOne(['opened_at' => now()->subDays(2)]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText('Opened 2 days ago · None acknowledged')
        ->assertSeeHtml('href="'.MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]).'"');
});

it('says in the open incidents figure when the last one was resolved when none is open', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthBoardRun([['Database', 'ok', 'Ok', '']]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Database')->resolved()->createOne(['resolved_at' => now()->subHours(3)]);

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText('None open · The last one was resolved 3 hours ago')
        ->assertSeeHtml('href="'.MonitoringIncidentResource::getUrl().'"');
});
