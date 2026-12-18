<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use RuntimeException;
use Spatie\Health\Notifications\Notifiable;
use Throwable;

/**
 * Sends the monitoring notices by mail and to Slack, to the addresses of `config/health.php` and in the application's
 * language. They are sent right away, not queued, because the queue may be what failed.
 */
final readonly class MonitoringNoticeSender
{
    /**
     * Whether the notices are on (`HEALTH_NOTIFICATIONS_ENABLED`). Callers ask before building a notice.
     */
    public function isEnabled(): bool
    {
        return Config::boolean('health.notifications.enabled');
    }

    /**
     * Send the notice through each channel, one by one, so a channel that fails is reported and does not stop the
     * other. Returns whether at least one sent it. `$about` names the notice in the report of a failure.
     *
     * @param  list<string>  $channels
     */
    public function send(Notification $notification, array $channels, string $about): bool
    {
        $notification->locale(Config::string('module.admin_monitoring.incidents.locale'));

        $wasSent = false;

        foreach ($channels as $channel) {
            try {
                NotificationFacade::sendNow(resolve(Notifiable::class), $notification, [$channel]);
                $wasSent = true;
            } catch (Throwable $throwable) {
                $this->reportFailure($about, $channel, $throwable);
            }
        }

        return $wasSent;
    }

    /**
     * Report a channel that failed without the Slack webhook's address, which is a secret and is part of the
     * original exception's message.
     */
    private function reportFailure(string $about, string $channel, Throwable $throwable): void
    {
        $webhookUrl = Config::string('health.notifications.slack.webhook_url');
        $reason = $webhookUrl === '' ? $throwable->getMessage() : str_replace($webhookUrl, '[webhook]', $throwable->getMessage());

        report(new RuntimeException("The notice of {$about} could not be sent by {$channel}: {$reason}"));
    }
}
