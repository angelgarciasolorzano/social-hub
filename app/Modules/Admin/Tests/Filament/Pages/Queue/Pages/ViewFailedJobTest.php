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
 *
 * @param  array<mixed>  $payloadChanges  the payload keys to change, such as `attempts` or `retryUntil`
 */
function failedJobWithSecrets(array $payloadChanges = [], ?string $exception = null): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    $failedJob = $failedJobFactory->createOne([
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
            ...$payloadChanges,
        ], JSON_THROW_ON_ERROR),
    ]);

    if ($exception !== null) {
        $failedJob->forceFill(['exception' => $exception])->save();
    }

    return $failedJob;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    config(['app.timezone' => 'UTC']);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:30:00'));
    Queue::fake();
});

it('opens with what failed, where and what to do, then the job data in groups and the folded trace', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets();

    $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertSeeTextInOrder(['RunDatabaseBackup', 'Why this job failed, where in the code and what you can do with it.', 'What failed', 'RuntimeException', 'The backup could not be written to the disk.', 'Where', 'app/Modules/Admin/Jobs/RunDatabaseBackup.php:42', "First point in the application's code", 'What to do', 'It used all 3 attempts.', 'Retrying puts it back on the backups queue.', 'Job data', 'Execution', 'Queue', 'backups', 'Connection', 'redis', 'Failed', 'Dec 14, 2026 10:30:00', '2 hours ago', 'Attempts', 'Used', '3 of 3', 'Maximum exceptions', 'Not set', 'Timeout', '120 s', 'Wait between tries', '10, 30 s', 'Identifier', RunDatabaseBackup::class, $failedJob->uuid, 'Full trace', '#0 /var/www/vendor/laravel/framework'])
        ->assertSeeHtml('app/<wbr>Modules/<wbr>Admin/<wbr>Jobs/<wbr>RunDatabaseBackup.php:42');
});

it('draws the attempts as a bar that turns red once they are used up', function (array $payloadChanges, ?string $exhausted, ?string $width): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets($payloadChanges);

    $testResponse = $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))->assertOk();

    $exhausted === null
        ? $testResponse->assertDontSeeHtml('role="progressbar"')
        : $testResponse->assertSeeHtml(['role="progressbar"', 'data-attempts-exhausted="'.$exhausted.'"', 'style="width: '.$width.'"']);
})->with([
    'used up' => [[], 'true', '100%'],
    'attempts left' => [['attempts' => 1], 'false', '33%'],
    'no maximum' => [['maxTries' => null], null, null],
]);

it('gives every group of the job data its icon and color, and the trace a colored icon', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets();

    $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertSeeHtmlInOrder(['data-failed-job-group="info"', 'text-info-500', 'data-failed-job-group="warning"', 'text-warning-500', 'data-failed-job-group="violet"', 'text-violet-500'])
        ->assertSeeHtml('aria-label="Attempts used: 3 of 3"')
        ->assertSeeHtmlInOrder(['fi-color-info', 'Job data', 'fi-color-info', 'Full trace']);
});

it('shows an unknown place and the trace when the error cannot be read, escaping its text', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets(exception: "<script>alert('failed')</script>\nwithout a stack trace");

    $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertSeeTextInOrder(['Unknown exception', "<script>alert('failed')</script>", 'Unknown place', 'Full trace', 'without a stack trace'])
        ->assertDontSeeHtml("<script>alert('failed')</script>");
});

it('says whether retrying can still help', function (array $payloadChanges, string $outlook, bool $offersRetry): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $failedJob = failedJobWithSecrets($payloadChanges);

    $testResponse = $this->get(ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false))
        ->assertOk()
        ->assertSeeText($outlook);

    $offersRetry
        ? $testResponse->assertSeeText('Retrying puts it back on the backups queue.')
        : $testResponse->assertDontSeeText('Retrying puts it back');
})->with([
    'failed before its last attempt' => [['attempts' => 1], 'It failed on attempt 1 of 3.', true],
    'its only attempt' => [['attempts' => 1, 'maxTries' => 1], 'It used its only attempt.', true],
    'retry deadline passed' => [['retryUntil' => 1797247800], 'Its retry deadline passed on Dec 14, 2026 11:30:00 (1 hour ago): if you retry it, it will fail again.', false],
]);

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
