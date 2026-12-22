<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas;

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Support\Translation\TranslatedText;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The detail of an incident: a header with its status, what that means now and only the facts that apply, with a
 * link to the check or task; what it last reported, when it reported something; and everything that happened to it,
 * oldest first. The stored messages are shown as plain text.
 *
 * @phpstan-type IncidentHeader array{icon: Heroicon, status: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'}, description: string, severity: array{label: string, color: string}, context: string, facts: list<array{label: string, value: string}>, stillFailing: string|null, target: array{label: string, url: string}|null}
 */
class MonitoringIncidentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $dateFormat = TranslatedText::of('admin/incidents.date_format');

        return $schema
            ->columns(1)
            ->components([
                View::make('admin::filament.incidents.incident-header'),
                Section::make(TranslatedText::of('admin/incidents.detail.message_heading'))
                    ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                    ->visible(static fn (MonitoringIncident $record): bool => $record->message !== null)
                    ->schema([
                        TextEntry::make('message')
                            ->hiddenLabel()
                            ->state(static fn (MonitoringIncident $record): ?string => self::messageLabel($record->target_type, $record->message))
                            ->placeholder(TranslatedText::of('admin/incidents.detail.no_message')),
                    ]),
                Section::make(TranslatedText::of('admin/incidents.timeline.heading'))
                    ->icon(Heroicon::OutlinedListBullet)
                    ->schema([
                        RepeatableEntry::make('timeline')
                            ->hiddenLabel()
                            ->state(static fn (MonitoringIncident $record): Collection => $record->events()->with(['user', 'monitoringIncident'])->get())
                            ->schema([
                                TextEntry::make('description')
                                    ->hiddenLabel()
                                    ->state(static fn (MonitoringIncidentEvent $record): string => $record->description())
                                    ->icon(static fn (MonitoringIncidentEvent $record): Heroicon => self::eventIcon($record->type))
                                    ->iconColor(static fn (MonitoringIncidentEvent $record): string => self::eventColor($record->type))
                                    ->weight('medium'),
                                TextEntry::make('created_at')
                                    ->hiddenLabel()
                                    ->dateTime($dateFormat)
                                    ->color('gray'),
                                TextEntry::make('message')
                                    ->hiddenLabel()
                                    ->state(static fn (MonitoringIncidentEvent $record): ?string => self::messageLabel($record->monitoringIncident->target_type, $record->message))
                                    ->visible(static fn (MonitoringIncidentEvent $record): bool => $record->message !== null)
                                    ->color('gray')
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'sm' => 2]),
                    ]),
            ]);
    }

    /**
     * What the header of the detail shows: the status with what it means now, the severity, the type and problem,
     * only the facts that apply (when it started, how long it lasted, when someone resolved it and when it recovered),
     * the notice of a problem still there after someone resolved it, and the link to its check or task.
     *
     * @return IncidentHeader
     */
    public static function header(MonitoringIncident $monitoringIncident): array
    {
        $dateFormat = TranslatedText::of('admin/incidents.date_format');
        $targetUrl = $monitoringIncident->target_type->detailUrl($monitoringIncident->target_key);

        return [
            'icon' => self::statusIcon($monitoringIncident),
            'status' => [
                'label' => $monitoringIncident->status->label(),
                'icon' => self::statusIcon($monitoringIncident),
                'tone' => match ($monitoringIncident->status) {
                    MonitoringIncidentStatus::Open => 'danger',
                    MonitoringIncidentStatus::Acknowledged => 'warning',
                    MonitoringIncidentStatus::Resolved => 'success',
                },
            ],
            'description' => self::statusSentence($monitoringIncident, $dateFormat),
            'severity' => [
                'label' => $monitoringIncident->severity->label(),
                'color' => MonitoringIncidentsTable::severityColor($monitoringIncident->severity),
            ],
            'context' => $monitoringIncident->target_type->label().' · '.$monitoringIncident->kind->label(),
            'facts' => self::facts($monitoringIncident, $dateFormat),
            'stillFailing' => $monitoringIncident->isStillFailing()
                ? TranslatedText::of('admin/incidents.detail.header.still_failing.'.$monitoringIncident->target_type->value)
                : null,
            'target' => $targetUrl === null ? null : [
                'label' => TranslatedText::of(match ($monitoringIncident->target_type) {
                    MonitoringTargetType::HealthCheck => 'admin/incidents.detail.open_health_check',
                    MonitoringTargetType::ScheduledTask => 'admin/incidents.detail.open_scheduled_task',
                }),
                'url' => $targetUrl,
            ],
        ];
    }

    private static function statusIcon(MonitoringIncident $monitoringIncident): Heroicon
    {
        return match ($monitoringIncident->status) {
            MonitoringIncidentStatus::Open => Heroicon::OutlinedBellAlert,
            MonitoringIncidentStatus::Acknowledged => Heroicon::OutlinedEye,
            MonitoringIncidentStatus::Resolved => $monitoringIncident->wasResolvedByHand() ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedArrowUturnLeft,
        };
    }

    /**
     * What the status means now: how long nobody took it, who reviews it and since when, or how it ended.
     */
    private static function statusSentence(MonitoringIncident $monitoringIncident, string $dateFormat): string
    {
        $duration = $monitoringIncident->durationLabel();

        if ($monitoringIncident->status === MonitoringIncidentStatus::Open) {
            return TranslatedText::of('admin/incidents.detail.header.waiting', ['duration' => $duration]);
        }

        if ($monitoringIncident->status === MonitoringIncidentStatus::Acknowledged) {
            $since = $monitoringIncident->acknowledged_at?->diffForHumans() ?? '';

            return $monitoringIncident->acknowledgedBy === null
                ? TranslatedText::of('admin/incidents.inbox.reviewed_by_deleted_user', ['since' => $since])
                : TranslatedText::of('admin/incidents.inbox.reviewed_by', ['name' => $monitoringIncident->acknowledgedBy->name, 'since' => $since]);
        }

        if (! $monitoringIncident->wasResolvedByHand()) {
            return TranslatedText::of('admin/incidents.detail.header.recovered', [
                'date' => $monitoringIncident->recovered_at?->translatedFormat($dateFormat) ?? '',
                'duration' => $duration,
            ]);
        }

        return $monitoringIncident->resolvedBy === null
            ? TranslatedText::of('admin/incidents.detail.header.resolved_by_deleted_user', ['duration' => $duration])
            : TranslatedText::of('admin/incidents.detail.header.resolved', ['name' => $monitoringIncident->resolvedBy->name, 'duration' => $duration]);
    }

    /**
     * When it started and how long it lasted, plus when someone resolved it and when it recovered, once they happened.
     *
     * @return list<array{label: string, value: string}>
     */
    private static function facts(MonitoringIncident $monitoringIncident, string $dateFormat): array
    {
        $facts = [
            ['label' => TranslatedText::of('admin/incidents.detail.header.facts.started'), 'value' => $monitoringIncident->opened_at->translatedFormat($dateFormat)],
            ['label' => TranslatedText::of('admin/incidents.detail.header.facts.duration'), 'value' => $monitoringIncident->durationLabel()],
        ];

        if ($monitoringIncident->wasResolvedByHand() && $monitoringIncident->resolved_at !== null) {
            $facts[] = ['label' => TranslatedText::of('admin/incidents.detail.fields.resolved_at'), 'value' => $monitoringIncident->resolved_at->translatedFormat($dateFormat)];

            if ($monitoringIncident->recovered_at !== null) {
                $facts[] = ['label' => TranslatedText::of('admin/incidents.detail.fields.recovered_at'), 'value' => $monitoringIncident->recovered_at->translatedFormat($dateFormat)];
            }
        }

        return $facts;
    }

    /**
     * The stored message of a health check in the panel's language, with its numbers, when `HealthCheckTexts` knows
     * it; a scheduled task's message, which is the task's own output, and any other stays as it was stored.
     */
    private static function messageLabel(MonitoringTargetType $monitoringTargetType, ?string $message): ?string
    {
        return $message !== null && $monitoringTargetType === MonitoringTargetType::HealthCheck
            ? resolve(HealthCheckTexts::class)->message($message)
            : $message;
    }

    private static function eventIcon(MonitoringIncidentEventType $monitoringIncidentEventType): Heroicon
    {
        return match ($monitoringIncidentEventType) {
            MonitoringIncidentEventType::Opened => Heroicon::OutlinedExclamationTriangle,
            MonitoringIncidentEventType::Escalated => Heroicon::OutlinedArrowTrendingUp,
            MonitoringIncidentEventType::Acknowledged => Heroicon::OutlinedHandRaised,
            MonitoringIncidentEventType::Resolved => Heroicon::OutlinedCheckCircle,
            MonitoringIncidentEventType::Recovered => Heroicon::OutlinedHeart,
            MonitoringIncidentEventType::TargetRemoved => Heroicon::OutlinedTrash,
        };
    }

    private static function eventColor(MonitoringIncidentEventType $monitoringIncidentEventType): string
    {
        return match ($monitoringIncidentEventType) {
            MonitoringIncidentEventType::Opened, MonitoringIncidentEventType::Escalated => 'danger',
            MonitoringIncidentEventType::Acknowledged => 'info',
            MonitoringIncidentEventType::Resolved, MonitoringIncidentEventType::Recovered => 'success',
            MonitoringIncidentEventType::TargetRemoved => 'gray',
        };
    }
}
