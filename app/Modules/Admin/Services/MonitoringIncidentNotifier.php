<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Notifications\Monitoring\MonitoringIncidentNotification;
use App\Modules\Admin\Notifications\Monitoring\MonitoringUnavailableNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Spatie\Health\Notifications\Notifiable;
use Throwable;

/**
 * Sends the notices of the monitoring incidents by mail and to Slack, to the addresses of `config/health.php` and
 * only while `HEALTH_NOTIFICATIONS_ENABLED` is on. What was already announced is stored in each incident, so a
 * notice is sent once: it counts as sent when at least one channel sent it, and is tried again on the next pass
 * when none did. A silenced target sends nothing until its silence ends.
 */
final readonly class MonitoringIncidentNotifier
{
    private const string UNAVAILABLE_CACHE_KEY = 'monitoring:unavailable-notice-sent';

    private const int UNAVAILABLE_NOTICE_INTERVAL_IN_MINUTES = 60;

    public function __construct(
        private MonitoringTargetSettings $monitoringTargetSettings,
    ) {}

    /**
     * Announce the incidents that opened, got worse or were resolved since their last notice. One that was resolved
     * before anybody heard of it is not announced.
     */
    public function notifyPending(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $incidentIds = $this->pendingIncidents()->oldest('opened_at')->orderBy('id')->pluck('id');

        foreach ($incidentIds as $incidentId) {
            // Read again right before sending: the notices sent meanwhile may have taken long.
            $monitoringIncident = $this->pendingIncidents()->find($incidentId);

            if ($monitoringIncident instanceof MonitoringIncident) {
                $this->notifyChange($monitoringIncident);
            }
        }
    }

    /**
     * Announce who is reviewing the incident. It is tried once, and a failed channel never throws.
     */
    public function notifyAcknowledged(MonitoringIncident $monitoringIncident): void
    {
        if ($this->isEnabled()) {
            $this->send($monitoringIncident, MonitoringIncidentNotice::Acknowledged);
        }
    }

    /**
     * Announce, once an hour at most, that the monitoring cannot use the database. When it was sent is kept in a
     * file, because the database is down and Redis may be down with it.
     */
    public function notifyUnavailable(): void
    {
        $repository = Cache::store('file');

        if (! $this->isEnabled() || $repository->has(self::UNAVAILABLE_CACHE_KEY)) {
            return;
        }

        if ($this->deliver(new MonitoringUnavailableNotification, 'the unavailable database')) {
            $repository->put(self::UNAVAILABLE_CACHE_KEY, true, CarbonImmutable::now()->addMinutes(self::UNAVAILABLE_NOTICE_INTERVAL_IN_MINUTES));
        }
    }

    private function isEnabled(): bool
    {
        return Config::boolean('health.notifications.enabled');
    }

    /**
     * The unresolved incidents whose severity was not announced, and the resolved ones that were announced and
     * whose resolution was not. The severity only goes up, so a different one is a higher one.
     *
     * @return Builder<MonitoringIncident>
     */
    private function pendingIncidents(): Builder
    {
        return MonitoringIncident::query()->where(static function (Builder $builder): void {
            $builder
                ->where(static function (Builder $builder): void {
                    $builder
                        ->where('status', '!=', MonitoringIncidentStatus::Resolved)
                        ->where(static function (Builder $builder): void {
                            $builder->whereNull('notified_severity')->orWhereColumn('notified_severity', '!=', 'severity');
                        });
                })
                ->orWhere(static function (Builder $builder): void {
                    $builder
                        ->where('status', MonitoringIncidentStatus::Resolved)
                        ->whereNotNull('notified_severity')
                        ->whereNull('resolution_notified_at');
                });
        });
    }

    /**
     * Send the notice the incident is missing and store that it was sent. The status is checked again when storing
     * it, because the incident may have changed while the notice was on its way.
     */
    private function notifyChange(MonitoringIncident $monitoringIncident): void
    {
        $isResolved = $monitoringIncident->status === MonitoringIncidentStatus::Resolved;

        $wasSent = $this->send($monitoringIncident, match (true) {
            $isResolved => MonitoringIncidentNotice::Resolved,
            $monitoringIncident->notified_severity === null => MonitoringIncidentNotice::Opened,
            default => MonitoringIncidentNotice::Escalated,
        });

        if (! $wasSent) {
            return;
        }

        $builder = MonitoringIncident::query()->whereKey($monitoringIncident->id);

        if ($isResolved) {
            $builder->where('status', MonitoringIncidentStatus::Resolved)->update(['resolution_notified_at' => CarbonImmutable::now()]);
        } else {
            $builder->update(['notified_severity' => $monitoringIncident->severity]);
        }
    }

    /**
     * Send the incident's notice unless its target is silenced. Returns whether at least one channel sent it.
     */
    private function send(MonitoringIncident $monitoringIncident, MonitoringIncidentNotice $monitoringIncidentNotice): bool
    {
        if ($this->monitoringTargetSettings->isSilenced($monitoringIncident->target_type, $monitoringIncident->target_key)) {
            return false;
        }

        return $this->deliver(
            new MonitoringIncidentNotification($monitoringIncident, $monitoringIncidentNotice),
            "the monitoring incident {$monitoringIncident->id}",
        );
    }

    /**
     * Send the notice through each of its channels, one by one, so a channel that fails does not stop the other.
     * Returns whether at least one sent it.
     */
    private function deliver(MonitoringIncidentNotification|MonitoringUnavailableNotification $notification, string $about): bool
    {
        $notification->locale(Config::string('module.admin_monitoring.incidents.locale'));

        $wasSent = false;

        foreach ($notification->via() as $channel) {
            try {
                Notification::sendNow(resolve(Notifiable::class), $notification, [$channel]);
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
