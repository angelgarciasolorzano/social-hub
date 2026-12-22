<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Resources\MonitoringReports\MonitoringReportResource;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Pages\ListMonitoringReports;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Tables\MonitoringReportsTable;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    Queue::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

function actingAsReportReader(TestCase $testCase): User
{
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');

    return $user;
}

/**
 * The keys of the reports, as the table gives them.
 *
 * @return list<string>
 */
function reportKeys(MonitoringReport ...$monitoringReports): array
{
    return array_values(array_map(FilamentTableRecords::recordKey(...), $monitoringReports));
}

it('lists every report newest first with what it is about, who asked for it and when it is deleted', function (): void {
    actingAsReportReader($this);

    $monitoringReport = MonitoringFactories::report()->ready()->createOne([
        'created_at' => now()->subDays(3),
        'requested_by_user_id' => createUserNamed('Ana López')->id,
    ]);
    $newReport = MonitoringFactories::report()->createOne([
        'type' => MonitoringReportType::HealthCheck,
        'target_key' => 'Redis',
        'period_days' => 30,
        'requested_by_user_id' => null,
    ]);

    expect(FilamentTableRecords::shownKeys(Livewire::test(ListMonitoringReports::class), MonitoringReport::class))
        ->toBe(reportKeys($newReport, $monitoringReport));

    $this->get(MonitoringReportResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeTextInOrder([
            '2 reports',
            'Newest first, with their status, period and when they are deleted. Refreshes itself while one is being generated.',
            'Report', 'Status', 'Period', 'Requested by', 'Requested',
            'Health check: Redis', 'It is being generated. You will be notified when it is ready.', 'Generating', 'Last 30 days', 'Deleted user', '0 seconds ago',
            'System status', '2 KB · Deleted 3 weeks from now', 'Ready', 'Last 7 days', 'Ana López', '3 days ago',
        ])
        ->assertSeeHtml(['admin-heading-with-icon', 'alt="Profile picture of Ana López"', 'alt="Profile picture of Deleted user"']);
});

it('says what to do with a failed report, in the danger color', function (): void {
    $user = actingAsReportReader($this);

    MonitoringFactories::report()->failed()->createOne(['created_at' => now()->subDay(), 'requested_by_user_id' => $user->id]);

    $this->get(MonitoringReportResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['1 report', 'Newest first, with their status, period and when they are deleted.', 'Failed', 'It could not be generated. Delete it and request another; if it fails again, check the job queue.'])
        ->assertSeeHtml('data-report-failed-notice class="text-danger-600 dark:text-danger-400"')
        ->assertDontSeeText(['Refreshes itself while one is being generated', 'KB', 'Deleted 4 weeks from now']);
});

it('links each report to the page it is about while that page exists', function (MonitoringReportType $monitoringReportType, ?string $targetKey, bool $isLinked): void {
    actingAsReportReader($this);
    MonitoredScheduledTask::query()->create(['name' => 'database-backup', 'type' => 'command', 'cron_expression' => '0 3 * * *', 'grace_time_in_minutes' => 5]);

    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['type' => $monitoringReportType, 'target_key' => $targetKey]);
    /** @var array<string, int> $scheduledTaskIds */
    $scheduledTaskIds = MonitoredScheduledTask::query()->pluck('id', 'name')->all();
    $subjectUrl = MonitoringReportsTable::subjectUrl($monitoringReport, $scheduledTaskIds);

    expect($subjectUrl !== null)->toBe($isLinked);

    if ($subjectUrl !== null) {
        $this->get(MonitoringReportResource::getUrl(isAbsolute: false))
            ->assertSeeHtml('href="' . $subjectUrl . '"');
    }
})->with([
    'the system page' => [MonitoringReportType::System, null, true],
    'the incidents' => [MonitoringReportType::Incidents, null, true],
    'a registered check' => [MonitoringReportType::HealthCheck, 'Database', true],
    'a check that is gone' => [MonitoringReportType::HealthCheck, 'GoneCheck', false],
    'a monitored task' => [MonitoringReportType::ScheduledTask, 'database-backup', true],
    'a task that is gone' => [MonitoringReportType::ScheduledTask, 'gone-task', false],
]);

it('links who asked for a report to their profile only for whoever may see users', function (bool $seesUsers): void {
    $adminRoles = $seesUsers
        ? [AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader]
        : [AdminRole::Admin, AdminRole::AdminMonitoringReader];
    AdminFilamentTestContext::actingAsAdminWithRoles($this, ...$adminRoles)->saveAppAuthenticationSecret('filament-test-secret');

    $user = createUserNamed('Ana López');
    MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user->id]);

    $testResponse = $this->get(MonitoringReportResource::getUrl(isAbsolute: false))->assertOk()->assertSeeText('Ana López');
    $profileUrl = UserResource::getUrl('view', ['record' => $user]);

    $seesUsers ? $testResponse->assertSeeHtml('href="'.$profileUrl.'"') : $testResponse->assertDontSeeHtml($profileUrl);
})->with(['a users reader' => true, 'a monitoring reader without the users' => false]);

it('shows only the empty state without reports', function (): void {
    actingAsReportReader($this);

    $this->get(MonitoringReportResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['No reports yet', translatedTextIn(PreferredLocale::ENGLISH, 'admin/reports.empty_description')])
        ->assertDontSeeText(['0 reports', 'Newest first', 'Refreshes itself']);
});

it('narrows the list by type and status', function (string $filter, string $value, string $expectedType): void {
    actingAsReportReader($this);

    MonitoringFactories::report()->ready()->createOne();
    MonitoringFactories::report()->failed()->createOne(['type' => MonitoringReportType::Incidents]);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('filterTable', [$filter, $value]);

    $shownTypes = MonitoringReport::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoringReport::class))
        ->get()
        ->map(static fn (MonitoringReport $monitoringReport): string => $monitoringReport->type->value)
        ->all();

    expect($shownTypes)->toBe([$expectedType]);
})->with([
    'type' => ['type', 'incidents', 'incidents'],
    'status' => ['status', 'ready', 'system'],
]);

it('refreshes itself only while a report is being generated', function (): void {
    actingAsReportReader($this);

    $monitoringReport = MonitoringFactories::report()->createOne();

    Livewire::test(ListMonitoringReports::class)->assertSeeHtml('wire:poll.5s');

    $monitoringReport->update(['status' => MonitoringReportStatus::Ready]);

    Livewire::test(ListMonitoringReports::class)->assertDontSeeHtml('wire:poll');
});

it('requests a report that waits for the queue', function (): void {
    $user = actingAsReportReader($this);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.type', 'incidents')
        ->set('mountedActions.0.data.period_days', 90)
        ->call('callMountedAction')
        ->assertSet('mountedActions', [])
        ->assertHasNoErrors();

    Notification::assertNotified('The report is being generated.');
    expect(MonitoringReport::query()->sole())->toMatchArray([
        'type' => MonitoringReportType::Incidents->value,
        'period_days' => 90,
        'status' => MonitoringReportStatus::Pending->value,
        'requested_by_user_id' => $user->id,
    ]);
    Queue::assertPushed(GenerateMonitoringReport::class);
});

it('explains what each type of report includes', function (): void {
    actingAsReportReader($this);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('mountAction', ['requestReport']);

    $labels = [];
    $descriptions = [];

    foreach (MonitoringReportType::cases() as $monitoringReportType) {
        $labels[$monitoringReportType->value] = $monitoringReportType->label();
        $descriptions[$monitoringReportType->value] = $monitoringReportType->description();
    }

    $testable->__call('assertFormFieldExists', ['type', static fn (Radio $radio): bool => $radio->getOptions() === $labels && $radio->getDescriptions() === $descriptions]);

    expect(array_unique($descriptions))->toHaveSameSize(MonitoringReportType::cases())
        ->and($descriptions['scheduled_task'])->toContain('30');
});

it('asks for a target only for the types that are about one', function (string $type, bool $asksForTarget): void {
    actingAsReportReader($this);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable->set('mountedActions.0.data.type', $type);

    $asksForTarget
        ? $testable->__call('assertFormFieldVisible', ['target_key'])
        : $testable->__call('assertFormFieldHidden', ['target_key']);
})->with([
    'system' => ['system', false],
    'incidents' => ['incidents', false],
    'health check' => ['health_check', true],
    'scheduled task' => ['scheduled_task', true],
]);

it('requests a report about one health check', function (): void {
    $user = actingAsReportReader($this);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.type', 'health_check')
        ->set('mountedActions.0.data.target_key', 'Redis')
        ->set('mountedActions.0.data.period_days', 7)
        ->call('callMountedAction')
        ->assertHasNoErrors();

    expect(MonitoringReport::query()->sole())->toMatchArray([
        'type' => MonitoringReportType::HealthCheck->value,
        'target_key' => 'Redis',
        'period_days' => 7,
        'requested_by_user_id' => $user->id,
    ]);
});

it('downloads a ready report', function (): void {
    actingAsReportReader($this);

    Storage::disk('local')->put('monitoring-reports/report.pdf', '%PDF-1.7');
    $monitoringReport = MonitoringFactories::report()->ready()->createOne();

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('callAction', [TestAction::make('downloadReport')->table($monitoringReport)]);

    $testable->assertFileDownloaded(null, '%PDF-1.7');
});

it('offers each action only where it applies', function (): void {
    $user = actingAsReportReader($this);

    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user->id]);
    $otherReport = MonitoringFactories::report()->ready()->createOne();
    $failedReport = MonitoringFactories::report()->failed()->createOne(['requested_by_user_id' => $user->id]);

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('assertActionVisible', [TestAction::make('deleteReport')->table($monitoringReport)]);
    $testable->__call('assertActionHidden', [TestAction::make('deleteReport')->table($otherReport)]);
    $testable->__call('assertActionVisible', [TestAction::make('downloadReport')->table($otherReport)]);
    $testable->__call('assertActionHidden', [TestAction::make('downloadReport')->table($failedReport)]);
});

it('lets an operator delete the report of somebody else', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    Storage::disk('local')->put('monitoring-reports/report.pdf', '%PDF-1.7');
    $monitoringReport = MonitoringFactories::report()->ready()->createOne();

    $testable = Livewire::test(ListMonitoringReports::class);
    $testable->__call('callAction', [TestAction::make('deleteReport')->table($monitoringReport)]);

    Notification::assertNotified('The report was deleted.');
    expect(MonitoringReport::query()->whereKey($monitoringReport->id)->exists())->toBeFalse();
    Storage::disk('local')->assertMissing('monitoring-reports/report.pdf');
});

it('does not query the database once per report', function (): void {
    actingAsReportReader($this);
    $countQueries = static function (): int {
        DB::flushQueryLog();
        Livewire::test(ListMonitoringReports::class);

        return \count(DB::getQueryLog());
    };

    MonitoringFactories::report()->ready()->createOne();
    DB::enableQueryLog();
    Livewire::test(ListMonitoringReports::class);
    $queriesForOne = $countQueries();

    MonitoringFactories::report()->createOne(['type' => MonitoringReportType::HealthCheck, 'target_key' => 'Redis']);
    MonitoringFactories::report()->failed()->createOne(['type' => MonitoringReportType::ScheduledTask, 'target_key' => 'database-backup']);
    MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => null]);

    expect($countQueries())->toBe($queriesForOne);
});
