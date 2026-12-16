<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Notifications\Monitoring\MonitoringUnavailableNotification;
use App\Modules\Admin\Tests\Support\FakeNotificationChannel;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Facades\Health;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
    Exceptions::fake();
    Health::clearChecks()->checks([RedisCheck::new()]);

    config()->set('cache.stores.file', ['driver' => 'array']);
    config()->set('health.notifications.enabled', true);
    config()->set('module.admin_monitoring.incidents.channels', ['critical' => ['mail', 'slack'], 'warning' => ['mail']]);

    $this->mailChannel = FakeNotificationChannel::replace('mail');
    $this->slackChannel = FakeNotificationChannel::replace('slack');
});

/**
 * Store a run of the Redis check with each status, one per minute, and sync the incidents after each one.
 */
function syncIncidentsAfterEach(string ...$statuses): void
{
    foreach ($statuses as $status) {
        storeHealthHistoryRun('Redis', $status, [], now()->toDateTimeString());

        expect(Artisan::call('monitoring:sync-incidents'))->toBe(0);

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
    }
}

/**
 * Make every query fail with the given message from now on.
 */
function breakDatabase(string $message): void
{
    DB::beforeExecuting(static function () use ($message): never {
        throw new PDOException($message);
    });
}

it('leaves one resolved incident and two notices for a failure that lasts several runs', function (): void {
    syncIncidentsAfterEach('ok', 'ok', 'failed', 'failed', 'failed', 'failed', 'ok', 'ok', 'ok');

    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->opened_at->toDateTimeString())->toBe('2026-12-16 12:02:00')
        ->and($this->mailChannel->notices())->toBe(['opened', 'resolved'])
        ->and($this->slackChannel->notices())->toBe(['opened', 'resolved']);
});

it('opens nothing for a failure that lasts one run', function (): void {
    syncIncidentsAfterEach('ok', 'ok', 'failed', 'ok', 'ok');

    expect(MonitoringIncident::query()->count())->toBe(0)
        ->and($this->mailChannel->notices())
        ->toBeEmpty();
});

it('keeps the incidents up to date without sending anything while the notices are off', function (): void {
    config()->set('health.notifications.enabled', false);

    syncIncidentsAfterEach('failed', 'failed');

    expect(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Open)
        ->and($this->mailChannel->notices())
        ->toBeEmpty()
        ->and($this->slackChannel->notices())
        ->toBeEmpty();
});

it('closes the incident of a removed target without a notice', function (): void {
    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'old:task')
        ->createOne(['notified_severity' => 'critical']);

    syncIncidentsAfterEach('ok');
    $monitoringIncident->refresh();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($this->mailChannel->notices())
        ->toBeEmpty();
});

it('announces once an hour that the database does not answer and fails', function (): void {
    breakDatabase('SQLSTATE[HY000] [2002] Connection refused');

    expect(Artisan::call('monitoring:sync-incidents'))->toBe(1);

    $this->travel(59)->minutes();
    Artisan::call('monitoring:sync-incidents');

    expect($this->mailChannel->notices())->toBe(['unavailable'])
        ->and($this->slackChannel->notices())->toBe(['unavailable']);

    $this->travel(2)->minutes();
    Artisan::call('monitoring:sync-incidents');

    expect($this->mailChannel->notices())->toBe(['unavailable', 'unavailable']);

    Exceptions::assertReported(PDOException::class);
});

it('does not announce the database when two runs block each other', function (): void {
    breakDatabase('SQLSTATE[40001]: Deadlock found when trying to get lock; try restarting transaction');

    expect(Artisan::call('monitoring:sync-incidents'))->toBe(1)
        ->and($this->mailChannel->notices())
        ->toBeEmpty();
});

it('says nothing about the database while the notices are off', function (): void {
    config()->set('health.notifications.enabled', false);
    breakDatabase('SQLSTATE[HY000] [2002] Connection refused');

    expect(Artisan::call('monitoring:sync-incidents'))->toBe(1)
        ->and($this->mailChannel->notices())
        ->toBeEmpty();
});

it('writes the notice about the database in both languages without using it', function (string $locale, string $subject, string $salutation): void {
    app()->setLocale($locale);
    breakDatabase('SQLSTATE[HY000] [2002] Connection refused');

    $mailMessage = new MonitoringUnavailableNotification()->toMail();

    expect($mailMessage->subject)->toContain($subject)
        ->and((string) $mailMessage->render())->toContain($salutation)->not->toContain('SQLSTATE')
        ->and(new MonitoringUnavailableNotification()->toSlack()->content)->toContain($subject);
})->with([
    'English' => ['en', 'The monitoring cannot use the database', 'Regards,'],
    'Spanish' => ['es', 'El monitoreo no puede usar la base de datos', 'Saludos,'],
]);
