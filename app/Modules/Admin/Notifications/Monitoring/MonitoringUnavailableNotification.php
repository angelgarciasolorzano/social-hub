<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Monitoring;

use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackAttachment;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;

/**
 * The notice that the monitoring cannot use the database, where its incidents live. Its text is fixed: the error
 * may hold connection data and is only in the application log. It goes through the channels of the critical
 * incidents, reads nothing from the database and is not queued.
 */
class MonitoringUnavailableNotification extends Notification
{
    /**
     * @return list<string>
     */
    public function via(): array
    {
        $channels = Config::array('module.admin_monitoring.incidents.channels.'.MonitoringSeverity::Critical->value);

        return array_values(array_filter($channels, is_string(...)));
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->from(Config::string('health.notifications.mail.from.address'), Config::string('health.notifications.mail.from.name'))
            ->subject($this->subject())
            ->markdown('admin::email.monitoringIncident')
            ->greeting(TranslatedText::of('admin/monitoring.incidents.notifications.greeting'))
            ->line($this->body());
    }

    public function toSlack(): SlackMessage
    {
        return (new SlackMessage)
            ->error()
            ->content($this->subject())
            ->attachment(function (SlackAttachment $slackAttachment): void {
                $slackAttachment->content($this->body());
            });
    }

    private function subject(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.notifications.unavailable.subject', ['app' => Config::string('app.name')]);
    }

    private function body(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.notifications.unavailable.body');
    }
}
