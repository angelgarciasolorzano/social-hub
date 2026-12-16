<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables;

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\AcknowledgeIncidentAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\ResolveIncidentAction;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The monitoring incidents: first the ones nobody resolved and then the rest, each group newest first. An active
 * incident whose target is silenced says until when, read in the same query as the incidents.
 */
class MonitoringIncidentsTable
{
    private const string SILENCED_UNTIL_ATTRIBUTE = 'target_silenced_until';

    /**
     * The periods of the period filter, keyed by their translation, with how far back each one reaches; null for all.
     *
     * @var array<string, int|null>
     */
    private const array PERIOD_HOURS = [
        'day' => 24,
        'week' => 24 * 7,
        'month' => 24 * 30,
        'all' => null,
    ];

    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/monitoring.incidents.date_format');

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => self::withRelatedData($query))
            ->defaultSort(static fn (Builder $query): Builder => self::sortActiveFirst($query))
            ->columns([
                TextColumn::make('target')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.target'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->targetLabel())
                    ->description(static fn (MonitoringIncident $monitoringIncident): ?string => self::silenceNotice($monitoringIncident, $dateFormat))
                    ->weight('medium')
                    ->wrap(),
                TextColumn::make('target_type')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.target_type'))
                    ->formatStateUsing(static fn (MonitoringTargetType $state): string => $state->label())
                    ->toggleable(),
                TextColumn::make('kind')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.kind'))
                    ->formatStateUsing(static fn (MonitoringIncidentKind $state): string => $state->label())
                    ->toggleable(),
                TextColumn::make('severity')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.severity'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringSeverity $state): string => $state->label())
                    ->color(static fn (MonitoringSeverity $state): string => self::severityColor($state)),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.status'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringIncidentStatus $state): string => $state->label())
                    ->color(static fn (MonitoringIncidentStatus $state): string => self::statusColor($state)),
                TextColumn::make('opened_at')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.opened_at'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->sortable(),
                TextColumn::make('duration')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.duration'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->durationLabel()),
                TextColumn::make('acknowledged_by')
                    ->label(TranslatedText::of('admin/monitoring.incidents.columns.acknowledged_by'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): ?string => self::reviewerLabel($monitoringIncident))
                    ->placeholder(TranslatedText::of('admin/monitoring.incidents.nobody')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/monitoring.incidents.filters.status'))
                    ->options(self::options(MonitoringIncidentStatus::cases())),
                SelectFilter::make('severity')
                    ->label(TranslatedText::of('admin/monitoring.incidents.filters.severity'))
                    ->options(self::options(MonitoringSeverity::cases())),
                SelectFilter::make('target_type')
                    ->label(TranslatedText::of('admin/monitoring.incidents.filters.target_type'))
                    ->options(self::options(MonitoringTargetType::cases())),
                SelectFilter::make('kind')
                    ->label(TranslatedText::of('admin/monitoring.incidents.filters.kind'))
                    ->options(self::options(MonitoringIncidentKind::cases())),
                SelectFilter::make('period')
                    ->label(TranslatedText::of('admin/monitoring.incidents.filters.period'))
                    ->options(array_combine(
                        array_keys(self::PERIOD_HOURS),
                        array_map(
                            static fn (string $period): string => TranslatedText::of("admin/monitoring.incidents.filters.periods.{$period}"),
                            array_keys(self::PERIOD_HOURS),
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => self::filterByPeriod($query, $data['value'] ?? null)),
            ])
            ->recordActions([
                ActionGroup::make([
                    AcknowledgeIncidentAction::make(),
                    ResolveIncidentAction::make(),
                ]),
            ])
            ->toolbarActions([])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(TranslatedText::of('admin/monitoring.incidents.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/monitoring.incidents.empty_description'));
    }

    public static function severityColor(MonitoringSeverity $monitoringSeverity): string
    {
        return match ($monitoringSeverity) {
            MonitoringSeverity::Critical => 'danger',
            MonitoringSeverity::Warning => 'warning',
        };
    }

    public static function statusColor(MonitoringIncidentStatus $monitoringIncidentStatus): string
    {
        return match ($monitoringIncidentStatus) {
            MonitoringIncidentStatus::Open => 'danger',
            MonitoringIncidentStatus::Acknowledged => 'info',
            MonitoringIncidentStatus::Resolved => 'success',
        };
    }

    /**
     * Who is reviewing the incident, or null when nobody took it.
     */
    public static function reviewerLabel(MonitoringIncident $monitoringIncident): ?string
    {
        if ($monitoringIncident->acknowledged_at === null) {
            return null;
        }

        return $monitoringIncident->acknowledgedBy->name ?? TranslatedText::of('admin/common.deleted_user');
    }

    /**
     * Until when the notices of an active incident's target are silenced, or null when they are on.
     */
    private static function silenceNotice(MonitoringIncident $monitoringIncident, string $dateFormat): ?string
    {
        $silencedUntil = $monitoringIncident->getAttribute(self::SILENCED_UNTIL_ATTRIBUTE);

        if ($monitoringIncident->status === MonitoringIncidentStatus::Resolved || ! $silencedUntil instanceof CarbonImmutable) {
            return null;
        }

        return TranslatedText::of('admin/monitoring.incidents.silenced_until', ['date' => $silencedUntil->translatedFormat($dateFormat)]);
    }

    /**
     * Load who reviews each incident and until when its target is silenced now.
     *
     * @param  Builder<MonitoringIncident>  $query
     * @return Builder<MonitoringIncident>
     */
    private static function withRelatedData(Builder $query): Builder
    {
        return $query
            ->with('acknowledgedBy')
            ->addSelect([
                self::SILENCED_UNTIL_ATTRIBUTE => MonitoringTarget::query()
                    ->select('silenced_until')
                    ->whereColumn('monitoring_targets.target_type', 'monitoring_incidents.target_type')
                    ->whereColumn('monitoring_targets.target_key', 'monitoring_incidents.target_key')
                    ->where('silenced_until', '>', CarbonImmutable::now())
                    ->limit(1),
            ])
            ->withCasts([self::SILENCED_UNTIL_ATTRIBUTE => 'immutable_datetime']);
    }

    /**
     * @param  Builder<MonitoringIncident>  $query
     * @return Builder<MonitoringIncident>
     */
    private static function sortActiveFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw('status = ?', [MonitoringIncidentStatus::Resolved->value])
            ->latest('opened_at')
            ->orderByDesc('id');
    }

    /**
     * Keep the incidents that started in the selected period; every one for 'all' or any other value.
     *
     * @param  Builder<MonitoringIncident>  $query
     * @return Builder<MonitoringIncident>
     */
    private static function filterByPeriod(Builder $query, mixed $period): Builder
    {
        $hours = \is_string($period) ? self::PERIOD_HOURS[$period] ?? null : null;

        return $hours === null ? $query : $query->where('opened_at', '>=', CarbonImmutable::now()->subHours($hours));
    }

    /**
     * The options of a select filter: the translated name of each case by its value.
     *
     * @param  list<MonitoringIncidentStatus|MonitoringSeverity|MonitoringTargetType|MonitoringIncidentKind>  $cases
     * @return array<string, string>
     */
    private static function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
