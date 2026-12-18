<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Monitoring;

use App\Modules\Admin\Data\MonitoringPeriodSummaryData;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Dashboard;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackAttachment;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Number;

/**
 * The weekly summary of the monitoring by mail and to Slack: the checks that were not always OK, the incidents, the
 * tasks that failed, how the database grew and the latest backup, with a link to the panel. Both say the same,
 * because both are written from `sections()`.
 *
 * Like the notices of an incident, it never carries the stored message of a check or task, and it is not queued.
 *
 * @phpstan-type DigestSection array{heading: string, lines: non-empty-list<string>}
 */
class WeeklyMonitoringDigestNotification extends Notification
{
    /**
     * The most incidents listed one by one; the rest are only counted.
     */
    public const int INCIDENTS_LIMIT = 5;

    private const string TEXTS = 'admin/monitoring.digest.';

    public function __construct(public MonitoringPeriodSummaryData $monitoringPeriodSummaryData) {}

    /**
     * The channels configured for the digest.
     *
     * @return list<string>
     */
    public function via(): array
    {
        return array_values(array_filter(Config::array('module.admin_monitoring.digest.channels'), is_string(...)));
    }

    public function toMail(): MailMessage
    {
        $mailMessage = (new MailMessage)
            ->from(Config::string('health.notifications.mail.from.address'), Config::string('health.notifications.mail.from.name'))
            ->subject($this->periodText('subject'))
            ->markdown('admin::email.monitoringIncident')
            ->greeting(TranslatedText::of(self::TEXTS.'greeting'))
            ->line($this->periodText('body'));

        foreach ($this->sections() as $section) {
            $mailMessage->line('## '.$section['heading']);

            foreach ($section['lines'] as $line) {
                $mailMessage->line('- '.$line);
            }
        }

        return $mailMessage->action(TranslatedText::of(self::TEXTS.'action'), $this->panelUrl());
    }

    /**
     * The message uses the channel and the name of the webhook itself.
     */
    public function toSlack(): SlackMessage
    {
        $slackMessage = (new SlackMessage)->content($this->escapedForSlack($this->periodText('subject')));

        foreach ($this->sections() as $section) {
            $slackMessage->attachment(function (SlackAttachment $slackAttachment) use ($section): void {
                $slackAttachment
                    ->title($section['heading'])
                    ->content($this->escapedForSlack(implode("\n", $section['lines'])));
            });
        }

        return $slackMessage->attachment(function (SlackAttachment $slackAttachment): void {
            $slackAttachment->title(TranslatedText::of(self::TEXTS.'action'), $this->panelUrl());
        });
    }

    /**
     * Each part of the digest with its lines, in the current language. A part without data says so.
     *
     * @return list<DigestSection>
     */
    private function sections(): array
    {
        return [
            $this->section('availability', $this->availabilityLines()),
            $this->section('incidents', $this->incidentLines()),
            $this->section('scheduled_tasks', $this->scheduledTaskLines()),
            $this->section('database', [$this->databaseLine()]),
            $this->section('backups', [$this->backupLine()]),
        ];
    }

    /**
     * @param  non-empty-list<string>  $lines
     * @return DigestSection
     */
    private function section(string $key, array $lines): array
    {
        return ['heading' => TranslatedText::of(self::TEXTS."{$key}.heading"), 'lines' => $lines];
    }

    /**
     * The checks that were not OK in every run, the worst one first.
     *
     * @return non-empty-list<string>
     */
    private function availabilityLines(): array
    {
        $availability = $this->monitoringPeriodSummaryData->healthCheckAvailability;

        if ($availability === []) {
            return [TranslatedText::of(self::TEXTS.'availability.no_data')];
        }

        $unhealthyChecks = array_filter($availability, static fn (float $percentage): bool => $percentage < 100.0);
        asort($unhealthyChecks);

        $lines = [];

        foreach ($unhealthyChecks as $checkName => $percentage) {
            $lines[] = TranslatedText::of(self::TEXTS.'availability.check', [
                'check' => MonitoringTargetType::HealthCheck->targetLabel($checkName),
                'percentage' => $this->formattedNumber($percentage, 1),
            ]);
        }

        return $lines === [] ? [TranslatedText::of(self::TEXTS.'availability.all_healthy')] : $lines;
    }

    /**
     * How many incidents there were and how many are unresolved, and then up to `INCIDENTS_LIMIT` of them, the
     * critical ones first.
     *
     * @return non-empty-list<string>
     */
    private function incidentLines(): array
    {
        $incidents = $this->monitoringPeriodSummaryData->incidents;

        if ($incidents === []) {
            return [TranslatedText::of(self::TEXTS.'incidents.none')];
        }

        $lines = [trans_choice(self::TEXTS.'incidents.count', \count($incidents))];
        $unresolvedCount = \count(array_filter(
            $incidents,
            static fn (MonitoringIncident $monitoringIncident): bool => $monitoringIncident->status !== MonitoringIncidentStatus::Resolved,
        ));

        if ($unresolvedCount > 0) {
            $lines[] = trans_choice(self::TEXTS.'incidents.unresolved', $unresolvedCount);
        }

        usort($incidents, static fn (MonitoringIncident $first, MonitoringIncident $second): int => ($second->severity === MonitoringSeverity::Critical) <=> ($first->severity === MonitoringSeverity::Critical));

        foreach (\array_slice($incidents, 0, self::INCIDENTS_LIMIT) as $incident) {
            $lines[] = TranslatedText::of(self::TEXTS.'incidents.incident', [
                'target' => $incident->targetLabel(),
                'severity' => $incident->severity->label(),
                'duration' => $incident->durationLabel(),
            ]);
        }

        $hiddenCount = \count($incidents) - self::INCIDENTS_LIMIT;

        if ($hiddenCount > 0) {
            $lines[] = trans_choice(self::TEXTS.'incidents.more', $hiddenCount);
        }

        return $lines;
    }

    /**
     * @return non-empty-list<string>
     */
    private function scheduledTaskLines(): array
    {
        $lines = [];

        foreach ($this->monitoringPeriodSummaryData->taskFailures as $taskName => $failures) {
            $lines[] = trans_choice(self::TEXTS.'scheduled_tasks.task', $failures, [
                'task' => MonitoringTargetType::ScheduledTask->targetLabel($taskName),
            ]);
        }

        return $lines === [] ? [TranslatedText::of(self::TEXTS.'scheduled_tasks.none')] : $lines;
    }

    private function databaseLine(): string
    {
        $databaseSizes = $this->monitoringPeriodSummaryData->databaseSizes;

        if (\count($databaseSizes) < 2) {
            return TranslatedText::of(self::TEXTS.'database.no_data');
        }

        return TranslatedText::of(self::TEXTS.'database.growth', [
            'from' => $this->formattedSize($databaseSizes[0]['value']),
            'until' => $this->formattedSize($databaseSizes[\count($databaseSizes) - 1]['value']),
        ]);
    }

    private function backupLine(): string
    {
        $newestBackupAt = $this->monitoringPeriodSummaryData->newestBackupAt;

        return $newestBackupAt instanceof CarbonImmutable
            ? TranslatedText::of(self::TEXTS.'backups.newest', ['date' => $this->formattedDate($newestBackupAt)])
            : TranslatedText::of(self::TEXTS.'backups.no_data');
    }

    /**
     * The subject or the body, which name the period.
     *
     * @param  'subject'|'body'  $part
     */
    private function periodText(string $part): string
    {
        return TranslatedText::of(self::TEXTS.$part, [
            'app' => Config::string('app.name'),
            'from' => $this->formattedDate($this->monitoringPeriodSummaryData->firstDay),
            'until' => $this->formattedDate($this->monitoringPeriodSummaryData->lastDay),
        ]);
    }

    private function formattedDate(CarbonImmutable $date): string
    {
        return $date->translatedFormat(TranslatedText::of(self::TEXTS.'date_format'));
    }

    private function formattedSize(float $gigabytes): string
    {
        return TranslatedText::of('admin/monitoring.health.detail.measurements.units.gb', ['value' => $this->formattedNumber($gigabytes, 2)]);
    }

    private function formattedNumber(float $number, int $maxPrecision): string
    {
        return (string) Number::format($number, maxPrecision: $maxPrecision, locale: app()->getLocale());
    }

    private function panelUrl(): string
    {
        return Dashboard::getUrl(panel: 'admin');
    }

    /**
     * Slack reads `<...>` as links and mentions, so a stored name could otherwise call a whole channel.
     */
    private function escapedForSlack(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
