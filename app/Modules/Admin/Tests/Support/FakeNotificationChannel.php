<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use App\Modules\Admin\Notifications\Monitoring\MonitoringIncidentNotification;
use App\Modules\Admin\Notifications\Monitoring\MonitoringUnavailableNotification;
use App\Modules\Admin\Notifications\Monitoring\WeeklyMonitoringDigestNotification;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Stands in for the mail or Slack channel: it keeps the monitoring notices it was given, with the language they were
 * sent in, or fails like a channel that is down.
 */
final class FakeNotificationChannel
{
    public ?string $failure = null;

    /**
     * The moment and the language of each notice sent, in order.
     *
     * @var list<array{notice: string, locale: string}>
     */
    public array $sent = [];

    public static function replace(string $channel): self
    {
        $fakeNotificationChannel = new self;

        // The manager binds the closure to itself, where `self` would be its own class.
        Notification::extend($channel, static fn (): object => $fakeNotificationChannel);

        return $fakeNotificationChannel;
    }

    public function send(object $notifiable, MonitoringIncidentNotification|MonitoringUnavailableNotification|WeeklyMonitoringDigestNotification $notification): void
    {
        throw_if($this->failure !== null, RuntimeException::class, $this->failure ?? '');

        $this->sent[] = [
            'notice' => match (true) {
                $notification instanceof MonitoringIncidentNotification => $notification->monitoringIncidentNotice->value,
                $notification instanceof WeeklyMonitoringDigestNotification => 'weekly digest',
                default => 'unavailable',
            },
            'locale' => app()->getLocale(),
        ];
    }

    /**
     * The moments of the notices sent, in order.
     *
     * @return list<string>
     */
    public function notices(): array
    {
        return array_column($this->sent, 'notice');
    }
}
