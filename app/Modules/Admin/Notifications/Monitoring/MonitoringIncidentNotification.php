<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Monitoring;

use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackAttachment;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;

/**
 * The mail and Slack notice of an incident that opened, got worse, is under review or was resolved: what is
 * affected, how severe it is, since when and, once resolved, how long it lasted, with a link to the panel.
 *
 * It never carries the message of the check or task, which may hold internal data, nor the email of who reviews
 * the incident. It is not queued, because the queue may be what failed.
 */
class MonitoringIncidentNotification extends Notification
{
    public function __construct(
        public MonitoringIncident $monitoringIncident,
        public MonitoringIncidentNotice $monitoringIncidentNotice,
    ) {}

    /**
     * The channels configured for the incident's severity.
     *
     * @return list<string>
     */
    public function via(): array
    {
        $channels = Config::array('module.admin_monitoring.incidents.channels.'.$this->monitoringIncident->severity->value);

        return array_values(array_filter($channels, is_string(...)));
    }

    public function toMail(): MailMessage
    {
        $mailMessage = (new MailMessage)
            ->from(Config::string('health.notifications.mail.from.address'), Config::string('health.notifications.mail.from.name'))
            ->subject($this->text('subject'))
            ->markdown('admin::email.monitoringIncident')
            ->greeting(TranslatedText::of('admin/monitoring.incidents.notifications.greeting'))
            ->line($this->text('body'));

        match ($this->monitoringIncidentNotice) {
            MonitoringIncidentNotice::Opened, MonitoringIncidentNotice::Escalated => $mailMessage->error(),
            MonitoringIncidentNotice::Resolved => $mailMessage->success(),
            MonitoringIncidentNotice::Acknowledged => $mailMessage,
        };

        foreach ($this->facts() as $fact) {
            $mailMessage->line('- '.$fact);
        }

        $mailMessage->line(TranslatedText::of('admin/monitoring.incidents.notifications.details_in_panel'));

        $panelUrl = $this->panelUrl();

        return $panelUrl === null ? $mailMessage : $mailMessage->action($this->actionLabel(), $panelUrl);
    }

    /**
     * The message uses the channel and the name of the webhook itself.
     */
    public function toSlack(): SlackMessage
    {
        $slackMessage = (new SlackMessage)->content($this->escapedForSlack($this->text('subject')));

        match ($this->monitoringIncidentNotice) {
            MonitoringIncidentNotice::Opened, MonitoringIncidentNotice::Escalated => $slackMessage->error(),
            MonitoringIncidentNotice::Resolved => $slackMessage->success(),
            MonitoringIncidentNotice::Acknowledged => $slackMessage->warning(),
        };

        return $slackMessage->attachment(function (SlackAttachment $slackAttachment): void {
            $panelUrl = $this->panelUrl();

            $slackAttachment->content($this->escapedForSlack(implode("\n", $this->facts())));

            if ($panelUrl !== null) {
                $slackAttachment->title($this->actionLabel(), $panelUrl);
            }
        });
    }

    /**
     * The subject or the body of the notice in the current language.
     *
     * @param  'subject'|'body'  $part
     */
    private function text(string $part): string
    {
        return TranslatedText::of("admin/monitoring.incidents.notifications.{$this->monitoringIncidentNotice->value}.{$part}", [
            'app' => Config::string('app.name'),
            'severity' => $this->monitoringIncident->severity->label(),
            'target' => $this->monitoringIncident->targetLabel(),
            'name' => $this->monitoringIncident->acknowledgedBy->name ?? '',
        ]);
    }

    /**
     * What is known about the incident, one line each.
     *
     * @return list<string>
     */
    private function facts(): array
    {
        $facts = [
            TranslatedText::of('admin/monitoring.incidents.notifications.severity', ['severity' => $this->monitoringIncident->severity->label()]),
            TranslatedText::of('admin/monitoring.incidents.notifications.kind', ['kind' => $this->monitoringIncident->kind->label()]),
            TranslatedText::of('admin/monitoring.incidents.notifications.opened_at', [
                'date' => $this->monitoringIncident->opened_at->translatedFormat(TranslatedText::of('admin/monitoring.incidents.date_format').' T'),
            ]),
        ];

        if ($this->monitoringIncidentNotice === MonitoringIncidentNotice::Resolved) {
            $facts[] = TranslatedText::of('admin/monitoring.incidents.notifications.duration', ['duration' => $this->monitoringIncident->durationLabel()]);

            if ($this->monitoringIncident->isStillFailing()) {
                $facts[] = TranslatedText::of('admin/monitoring.incidents.detail.still_failing');
            }
        }

        return $facts;
    }

    /**
     * The panel page of the check or task, or null when it no longer exists.
     */
    private function panelUrl(): ?string
    {
        return $this->monitoringIncident->target_type->detailUrl($this->monitoringIncident->target_key);
    }

    private function actionLabel(): string
    {
        return TranslatedText::of(match ($this->monitoringIncident->target_type) {
            MonitoringTargetType::HealthCheck => 'admin/monitoring.incidents.detail.open_health_check',
            MonitoringTargetType::ScheduledTask => 'admin/monitoring.incidents.detail.open_scheduled_task',
        });
    }

    /**
     * Slack reads `<...>` as links and mentions, so an administrator's name could otherwise call a whole channel.
     */
    private function escapedForSlack(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
