<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Pages\ViewFailedJob;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FakeQueue;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Store a failure of the database backup whose serialized job holds an email and a token.
 */
function failedJobWithSecrets(): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    return $failedJobFactory->createOne([
        'queue' => 'backups',
        'failed_at' => CarbonImmutable::parse('2026-12-14 10:30:00'),
        'payload' => json_encode([
            'uuid' => 'not-shown',
            'displayName' => RunDatabaseBackup::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => 3,
            'maxExceptions' => null,
            'timeout' => 120,
            'backoff' => '10,30',
            'retryUntil' => null,
            'attempts' => 3,
            'data' => [
                'commandName' => RunDatabaseBackup::class,
                'command' => 'O:8:"stdClass":2:{s:5:"email";s:18:"person@example.com";s:5:"token";s:22:"secret-reset-token-123";}',
            ],
        ], JSON_THROW_ON_ERROR),
    ]);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    config(['app.timezone' => 'UTC']);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:30:00'));
    Queue::fake();
});

it('shows the job, where it ran, its attempts, its limits and its error with the stack trace', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets();

    $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['RunDatabaseBackup', 'Queue', 'Failed job', RunDatabaseBackup::class, $failedJob->uuid, 'backups', 'redis'])
        ->assertSeeText(['Attempts', '3', 'Maximum tries', 'Timeout', '120 s', 'Wait between tries', '10, 30 s', 'Maximum exceptions', 'Not set'])
        ->assertSeeText(['Dec 14, 2026 10:30:00 (2 hours ago)'])
        ->assertSeeText(['RuntimeException: The backup could not be written to the disk.', 'Stack trace', '#0 /var/www/vendor/laravel/framework']);
});

it('never shows the job data', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets();

    $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertDontSee('person@example.com')
        ->assertDontSee('secret-reset-token-123')
        ->assertDontSee('stdClass');
});

it('answers 404 for a job that does not exist or is not a uuid', function (string $job): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ViewFailedJob::getUrl(['job' => $job], isAbsolute: false))->assertNotFound();
})->with([
    'unknown uuid' => ['b0a1c6b2-6f53-4a8e-9a43-1d2c3b4a5f60'],
    'not a uuid' => ['1 OR 1=1'],
]);

it('forbids the detail page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ViewFailedJob::getUrl(['job' => failedJobWithSecrets()->uuid], isAbsolute: false))->assertForbidden();
});

it('opens the detail from the row of the failed jobs table', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $failedJob = failedJobWithSecrets();

    Livewire::test(QueueMonitor::class)
        ->assertSee(ViewFailedJob::getUrl(['job' => $failedJob->uuid]), false);
});

it('goes back to the queue after retrying the job', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $failedJob = failedJobWithSecrets();

    $testable = Livewire::test(ViewFailedJob::class, ['job' => $failedJob->uuid]);
    $testable->__call('callAction', ['retryFailedJob']);
    $testable->assertRedirect(QueueMonitor::getUrl());

    Notification::assertNotified('1 job was retried.');

    expect(FailedJob::query()->count())->toBe(0)
        ->and(FakeQueue::rawPushedQueues())->toHaveCount(1);
});

it('goes back to the queue after discarding the job', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $failedJob = failedJobWithSecrets();

    $testable = Livewire::test(ViewFailedJob::class, ['job' => $failedJob->uuid]);
    $testable->__call('callAction', ['forgetFailedJob']);
    $testable->assertRedirect(QueueMonitor::getUrl());

    expect(FailedJob::query()->count())->toBe(0)
        ->and(FakeQueue::rawPushedQueues())->toBeEmpty();
});

it('hides retry and discard from a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $testable = Livewire::test(ViewFailedJob::class, ['job' => failedJobWithSecrets()->uuid]);
    $testable->__call('assertActionHidden', ['retryFailedJob']);
    $testable->__call('assertActionHidden', ['forgetFailedJob']);
});

it('refuses to point the page at another job from the browser', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $failedJob = failedJobWithSecrets();

    expect(fn () => Livewire::test(ViewFailedJob::class, ['job' => $failedJob->uuid])->set('uuid', 'b0a1c6b2-6f53-4a8e-9a43-1d2c3b4a5f60'))
        ->toThrow('Cannot update locked property: [uuid]');
});
