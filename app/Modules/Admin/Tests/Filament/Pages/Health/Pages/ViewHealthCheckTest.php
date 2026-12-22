<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\Admin\Services\MonitoringTargetSettings;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Tests\TestCase;

function viewHealthCheckPageUrl(string $checkName): string
{
    return ViewHealthCheck::getUrl(['check' => $checkName], isAbsolute: false);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
    ]);
});

it('shows the status, the problem since when, the last run and the measurement against its limits from the stored history', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 08:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 71], '2026-12-14 09:00:00', 'The disk is almost full (71% used).');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 72], '2026-12-14 11:00:00', 'The disk is almost full (72% used).');
    $storedRuns = HealthCheckResultHistoryItem::query()->count();

    $this->get(viewHealthCheckPageUrl('UsedDiskSpace'))
        ->assertOk()
        ->assertSeeText([
            'Disk space',
            'Warning',
            'Measures how full the server disk is',
            'Last run: Dec 14, 2026 11:00 (1 hour ago)',
            'This check has a warning',
            'Dec 14, 2026 09:00 (3 hours ago)',
            'The disk is almost full: 72 % used.',
            'Current measurement',
            'Disk used',
            '72 %',
            'Warning',
            '70 %',
            'Limit',
            '90 %',
        ])
        ->assertDontSeeText(['Measurements', 'Warning at 70 %']);

    expect(HealthCheckResultHistoryItem::query()->count())->toBe($storedRuns);
});

it('says under the title what the check does and how often it runs, only once', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthHistoryRun('Queue', 'ok', [], '2026-12-14 11:00:00');
    $description = TranslatedText::of('admin/health.detail.descriptions.queue');

    $html = Livewire::test(ViewHealthCheck::class, ['check' => 'Queue'])
        ->assertSeeText($description.' '.TranslatedText::of('admin/health.detail.frequency'))
        ->html();

    expect(substr_count($html, e($description)))->toBe(1);
});

it('says the generic description under the title of a check without one of its own', function (): void {
    expect(ViewHealthCheck::checkDescription('SomeOtherCheck'))->toBe(TranslatedText::of('admin/health.detail.descriptions.generic'));
});

it('shows since when a healthy check is well, without a problem', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 08:00:00', 'Down');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 09:00:00');

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->assertSeeText(['Healthy', 'Since 3 hours ago', 'Last run:'])
        ->assertDontSeeText('This check is failing');
});

it('says that a check could not be run, without repeating its status when nothing explains it', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');
    storeHealthHistoryRun('Backups', 'crashed', [], '2026-12-14 11:00:00')->forceFill(['short_summary' => 'Crashed'])->save();

    $component = Livewire::test(ViewHealthCheck::class, ['check' => 'Backups'])
        ->assertSeeText('Esta comprobación no se pudo revisar')
        ->instance();
    assert($component instanceof ViewHealthCheck);

    expect($component->header()['problem'])->toMatchArray(['title' => 'Esta comprobación no se pudo revisar', 'detail' => null]);
});

it('links the incident of the problem next to it and leaves only the others below', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 11:00:00', 'Redis is down');
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $html = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis'])
        ->assertSeeText(['This check is failing', 'Redis is down', 'View the incident'])
        ->assertDontSeeText('active incident')
        ->html();

    expect(substr_count($html, MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident])))->toBe(1);
});

it('describes a check without results with the empty state and no measurements', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewHealthCheckPageUrl('Database'))
        ->assertOk()
        ->assertSeeText(['Database', 'Checks that the application can connect to its database.', 'No data', 'This check has no stored results yet.'])
        ->assertDontSeeText(['Measurements', 'Current measurement']);
});

it('forbids the page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewHealthCheckPageUrl('Database'))->assertForbidden();
});

it('responds with not found for a check that is not registered', function (string $checkName): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun($checkName, 'ok', [], '2026-12-14 11:00:00');

    $this->get('/admin/health/'.$checkName)->assertNotFound();
})->with(['unknown name' => ['Mailgun'], 'other case' => ['database']]);

it('lives at the check path and stays out of the navigation', function (): void {
    expect(viewHealthCheckPageUrl('UsedDiskSpace'))->toBe('/admin/health/UsedDiskSpace')
        ->and(ViewHealthCheck::shouldRegisterNavigation())->toBeFalse();
});

it('offers run the checks to a monitoring operator only', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->with(RunHealthChecksCommand::class)->andReturn(0);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->__call('callAction', [TestAction::make('runChecks')])
        ->__call('assertNotified', ['The health checks ran.']);

    expect(Activity::query()->sole()->properties?->only(['source', 'check'])->all())->toEqual(['source' => 'detail', 'check' => 'Database']);

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->__call('assertActionHidden', [TestAction::make('runChecks')]);
});

it('links the backups check to Backups only with the backups view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Backups'])
        ->assertSeeText('Open backups');

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->assertDontSeeText('Open backups');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Backups'])
        ->assertDontSeeText('Open backups');
});

it('links the scheduler checks to the scheduled tasks', function (string $checkName): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => $checkName])
        ->assertSeeText('Open scheduled tasks');
})->with(['Schedule', 'ScheduledTasks']);

it('keeps the check locked against a change from the browser', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(fn (): mixed => Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])->set('checkName', 'Backups'))
        ->toThrow('Cannot update locked property: [checkName]');
});

it('puts the gauges first, then the growth, the uptime and the status changes of its own check', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 11:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 11:00:00', 'Redis is down');

    $this->get(viewHealthCheckPageUrl('UsedDiskSpace'))
        ->assertOk()
        ->assertSeeTextInOrder(['Current measurement', 'Disk used', 'Growth', 'One mark per day', 'Status changes'])
        ->assertDontSeeText('Redis is down');
});

it('puts the uptime first on a check that measures nothing, without gauges or growth chart', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');

    $this->get(viewHealthCheckPageUrl('Database'))
        ->assertOk()
        ->assertSeeTextInOrder(['One mark per day', 'Uptime (24 h)', 'Uptime (7 days)', 'Status changes'])
        ->assertDontSeeText(['Current measurement', 'Growth']);
});

it('shows one gauge per table of the table size check', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeHealthHistoryRun('DatabaseTableSize', 'ok', [
        'activity_log' => ['name' => 'activity_log', 'actualSize' => 400, 'maxSize' => 1000],
        'jobs' => ['name' => 'jobs', 'actualSize' => 50, 'maxSize' => 500],
    ], '2026-12-14 11:00:00');

    Livewire::test(ViewHealthCheck::class, ['check' => 'DatabaseTableSize'])
        ->assertSeeTextInOrder(['Current measurement', 'activity_log', '400 MB', '1,000 MB', 'jobs', '50 MB', '500 MB']);
});

it('leaves out the gauges and the growth chart when the latest run stored no measurement', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 10:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'crashed', [], '2026-12-14 11:00:00');

    $this->get(viewHealthCheckPageUrl('UsedDiskSpace'))
        ->assertOk()
        ->assertSeeText(['One mark per day', 'Status changes'])
        ->assertDontSeeText(['Current measurement', 'Growth']);
});

it('silences the notices with a reason, still showing the status, and turns them back on', function (): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 11:59:00', 'Could not connect to Redis.');

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis']);
    $testable->__call('callAction', ['silenceNotices', ['until' => '2026-12-15 12:00:00', 'reason' => 'Redis <b>upgrade</b>']]);
    $testable->__call('assertNotified', ['The notices of Redis are silenced.']);

    $testable
        ->assertSee(['Notices silenced until Dec 15, 2026 12:00 UTC', "Silenced by {$user->name}", 'Redis <b>upgrade</b>', 'Could not connect to Redis.'])
        ->__call('assertActionHidden', ['silenceNotices']);

    $testable->__call('callAction', ['unsilenceNotices']);
    $testable->assertDontSee('Notices silenced until')->__call('assertActionHidden', ['unsilenceNotices']);

    expect(resolve(MonitoringTargetSettings::class)->isSilenced(MonitoringTargetType::HealthCheck, 'Redis'))->toBeFalse();
});

it('marks the error of a silence without reason, in the past or too long', function (array $data, string $field, string $message): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis']);
    $testable->__call('callAction', ['silenceNotices', $data]);
    $testable->__call('assertHasFormErrors', [[$field => $message]]);

    expect(MonitoringTarget::query()->count())->toBe(0);
})->with([
    'no date' => [['until' => null, 'reason' => 'Maintenance'], 'until', 'Choose until when to silence the notices.'],
    'past date' => [['until' => '2026-12-14 11:00:00', 'reason' => 'Maintenance'], 'until', 'Choose a date in the future.'],
    'more than 30 days' => [['until' => '2027-01-13 12:01:00', 'reason' => 'Maintenance'], 'until', 'Notices can be silenced for 30 days at most.'],
    'no reason' => [['until' => '2026-12-15 12:00:00', 'reason' => ''], 'reason', 'Write why the notices are silenced.'],
    'blank reason' => [['until' => '2026-12-15 12:00:00', 'reason' => '   '], 'reason', 'Write why the notices are silenced.'],
]);

it('changes the severity and goes back to the default one', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringTargetSettings = resolve(MonitoringTargetSettings::class);

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis']);
    $testable->assertSeeText(['Critical', 'Default']);
    $testable->__call('callAction', ['changeSeverity', ['severity' => 'warning']]);
    $testable->__call('assertNotified', ['The severity of Redis changed.']);

    expect($monitoringTargetSettings->severity(MonitoringTargetType::HealthCheck, 'Redis'))->toBe(MonitoringSeverity::Warning);

    $testable->__call('callAction', ['changeSeverity', ['severity' => 'default']]);

    expect($monitoringTargetSettings->severity(MonitoringTargetType::HealthCheck, 'Redis'))->toBe(MonitoringSeverity::Critical)
        ->and(MonitoringTarget::query()->sole()->severity)->toBeNull();
});

it('shows a reader the silence, the severity and the active incident, without actions', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    MonitoringFactories::target()->silenced()->createOne(['silenced_by_user_id' => null]);
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->resolved()->createOne();

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis'])
        ->assertSeeText(['Warning', 'Notices silenced until', 'Silenced by a deleted account', 'Planned maintenance', 'There is an active incident.'])
        ->assertSeeHtml(MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]));

    foreach (['silenceNotices', 'unsilenceNotices', 'changeSeverity'] as $action) {
        $testable->__call('assertActionHidden', [$action]);
    }
});

it('shows only the severity line without a silence or an active incident', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    MonitoringFactories::incident()->resolved()->createOne();

    Livewire::test(ViewHealthCheck::class, ['check' => 'Redis'])
        ->assertSeeText(['Severity:', 'Critical', 'Default'])
        ->assertDontSeeText('Notices silenced until')
        ->assertDontSeeText('active incident');
});

it('has no notices settings on the scheduled tasks check, since each task has its own', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'ScheduledTasks'])->assertDontSeeText('Severity');

    foreach (['silenceNotices', 'unsilenceNotices', 'changeSeverity'] as $action) {
        $testable->__call('assertActionHidden', [$action]);
    }
});

it('exports the report of its check by its stored name', function (string $checkName): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Queue::fake();

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => $checkName]);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 90)
        ->call('callMountedAction')
        ->assertSet('mountedActions', []);

    expect(MonitoringReport::query()->sole()->toArray())->toMatchArray([
        'type' => 'health_check',
        'target_key' => $checkName,
        'period_days' => 90,
    ]);
    Queue::assertPushed(GenerateMonitoringReport::class, 1);
})->with(['UsedDiskSpace', 'without notices settings' => 'ScheduledTasks']);

it('keeps run the checks and the notices menu next to the export', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    $testable = Livewire::test(ViewHealthCheck::class, ['check' => 'Redis']);

    foreach (['runChecks', 'requestReport', 'silenceNotices', 'changeSeverity'] as $action) {
        $testable->__call('assertActionVisible', [$action]);
    }
});
