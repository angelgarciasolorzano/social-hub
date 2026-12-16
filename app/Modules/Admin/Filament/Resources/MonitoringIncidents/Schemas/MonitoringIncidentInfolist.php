<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas;

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The detail of an incident: its summary with a link to the check or task, what it last reported and everything
 * that happened to it, oldest first. The stored messages are shown as plain text.
 */
class MonitoringIncidentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $dateFormat = TranslatedText::of('admin/monitoring.incidents.date_format');

        return $schema
            ->columns(1)
            ->components([
                self::summarySection($dateFormat),
                Section::make(TranslatedText::of('admin/monitoring.incidents.detail.message_heading'))
                    ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                    ->schema([
                        TextEntry::make('message')
                            ->hiddenLabel()
                            ->state(static fn (MonitoringIncident $record): ?string => self::messageLabel($record->target_type, $record->message))
                            ->placeholder(TranslatedText::of('admin/monitoring.incidents.detail.no_message')),
                    ]),
                Section::make(TranslatedText::of('admin/monitoring.incidents.timeline.heading'))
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

    private static function summarySection(string $dateFormat): Section
    {
        return Section::make(TranslatedText::of('admin/monitoring.incidents.detail.summary_heading'))
            ->description(static fn (MonitoringIncident $record): ?string => $record->isStillFailing()
                ? TranslatedText::of('admin/monitoring.incidents.detail.still_failing')
                : null)
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->headerActions([self::openTargetAction()])
            ->schema([
                TextEntry::make('target')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.target'))
                    ->state(static fn (MonitoringIncident $record): string => $record->targetLabel())
                    ->weight('medium'),
                TextEntry::make('status')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.status'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringIncidentStatus $state): string => $state->label())
                    ->color(static fn (MonitoringIncidentStatus $state): string => MonitoringIncidentsTable::statusColor($state)),
                TextEntry::make('severity')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.severity'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringSeverity $state): string => $state->label())
                    ->color(static fn (MonitoringSeverity $state): string => MonitoringIncidentsTable::severityColor($state)),
                TextEntry::make('kind')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.kind'))
                    ->formatStateUsing(static fn (MonitoringIncidentKind $state): string => $state->label()),
                TextEntry::make('opened_at')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.opened_at'))
                    ->dateTime($dateFormat),
                TextEntry::make('resolved_at')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.resolved_at'))
                    ->dateTime($dateFormat)
                    ->placeholder(TranslatedText::of('admin/monitoring.incidents.detail.not_yet')),
                TextEntry::make('recovered_at')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.recovered_at'))
                    ->dateTime($dateFormat)
                    ->placeholder(TranslatedText::of('admin/monitoring.incidents.detail.not_yet')),
                TextEntry::make('duration')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.duration'))
                    ->state(static fn (MonitoringIncident $record): string => $record->durationLabel()),
                TextEntry::make('acknowledged_by')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.acknowledged_by'))
                    ->state(static fn (MonitoringIncident $record): ?string => MonitoringIncidentsTable::reviewerLabel($record))
                    ->placeholder(TranslatedText::of('admin/monitoring.incidents.nobody')),
                TextEntry::make('resolved_by')
                    ->label(TranslatedText::of('admin/monitoring.incidents.detail.fields.resolved_by'))
                    ->state(static fn (MonitoringIncident $record): ?string => self::resolverLabel($record))
                    ->placeholder(TranslatedText::of('admin/monitoring.incidents.detail.not_yet')),
            ])
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 5]);
    }

    /**
     * The link to the page of the check or task, hidden when it no longer exists.
     */
    private static function openTargetAction(): Action
    {
        return Action::make('openTarget')
            ->label(static fn (MonitoringIncident $record): string => TranslatedText::of(match ($record->target_type) {
                MonitoringTargetType::HealthCheck => 'admin/monitoring.incidents.detail.open_health_check',
                MonitoringTargetType::ScheduledTask => 'admin/monitoring.incidents.detail.open_scheduled_task',
            }))
            ->icon(Heroicon::OutlinedArrowRight)
            ->color('gray')
            ->url(static fn (MonitoringIncident $record): ?string => $record->target_type->detailUrl($record->target_key))
            ->visible(static fn (MonitoringIncident $record): bool => $record->target_type->detailUrl($record->target_key) !== null);
    }

    /**
     * Who resolved the incident or that it resolved on its own; null while it is not resolved.
     */
    private static function resolverLabel(MonitoringIncident $monitoringIncident): ?string
    {
        if ($monitoringIncident->status !== MonitoringIncidentStatus::Resolved) {
            return null;
        }

        return $monitoringIncident->wasResolvedByHand()
            ? $monitoringIncident->resolvedBy->name ?? TranslatedText::of('admin/common.deleted_user')
            : TranslatedText::of('admin/monitoring.incidents.detail.automatically');
    }

    /**
     * A stored message in the panel's language when it is one of the checks' fixed messages, or as it was stored.
     */
    private static function messageLabel(MonitoringTargetType $monitoringTargetType, ?string $message): ?string
    {
        return $message !== null && $monitoringTargetType === MonitoringTargetType::HealthCheck
            ? HealthCheckResults::translatedText('messages', $message)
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
