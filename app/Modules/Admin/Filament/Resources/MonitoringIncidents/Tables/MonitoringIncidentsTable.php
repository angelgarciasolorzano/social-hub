<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables;

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\AcknowledgeIncidentAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\ResolveIncidentAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ListMonitoringIncidents;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\Admin\Services\MonitoringIncidentManager;
use App\Modules\Admin\Services\MonitoringIncidentPeople;
use App\Modules\Admin\Services\MonitoringIncidentStats;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * The monitoring incidents of one tab of the inbox, each status in its own tab: first the ones nobody resolved and
 * then the rest, each group newest first. Under each target go its type, its problem and its last message and, while
 * it is active and its target is silenced, until when, read in the same query as the incidents. The tab under review
 * says who reviews each one, with since when under the name; the resolved one, how it ended. A target that keeps
 * opening incidents carries how many times it repeated this week, from `MonitoringIncidentStats::repeatCounts()` read
 * once per request, and a filter keeps only those targets. In the tabs of the active incidents, whoever may resolve
 * them can select rows and resolve them together.
 */
class MonitoringIncidentsTable
{
    private const string SILENCED_UNTIL_ATTRIBUTE = 'target_silenced_until';

    public const string REPEATING_FILTER = 'repeating';

    /**
     * How much of the last message fits under the target.
     */
    private const int MESSAGE_PREVIEW_LENGTH = 80;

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
        $dateFormat = TranslatedText::of('admin/incidents.date_format');

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => self::withRelatedData($query))
            ->defaultSort(static fn (Builder $query): Builder => self::sortActiveFirst($query))
            ->columns([
                TextColumn::make('target')
                    ->label(TranslatedText::of('admin/incidents.columns.target'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->targetLabel())
                    ->description(static fn (MonitoringIncident $monitoringIncident): HtmlString => self::description($monitoringIncident, $dateFormat))
                    ->weight('medium')
                    ->wrap(),
                TextColumn::make('severity')
                    ->label(TranslatedText::of('admin/incidents.columns.severity'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringSeverity $state): string => $state->label())
                    ->color(static fn (MonitoringSeverity $state): string => self::severityColor($state)),
                TextColumn::make('opened_at')
                    ->label(TranslatedText::of('admin/incidents.inbox.started'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->sortable(),
                TextColumn::make('duration')
                    ->label(TranslatedText::of('admin/incidents.columns.duration'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->durationLabel()),
                TextColumn::make('acknowledged_by')
                    ->label(TranslatedText::of('admin/incidents.columns.acknowledged_by'))
                    ->state(static fn (MonitoringIncident $monitoringIncident): ?string => self::reviewerLabel($monitoringIncident))
                    ->formatStateUsing(static fn (MonitoringIncident $monitoringIncident): HtmlString => self::reviewer($monitoringIncident))
                    ->html()
                    ->disabledClick()
                    ->tooltip(static fn (MonitoringIncident $monitoringIncident): ?string => $monitoringIncident->acknowledged_at?->translatedFormat($dateFormat))
                    ->visible(static fn (Component $livewire): bool => self::activeTab($livewire) === ListMonitoringIncidents::REVIEWING_TAB),
                TextColumn::make('outcome')
                    ->label(TranslatedText::of('admin/incidents.columns.status'))
                    ->badge()
                    ->state(static fn (MonitoringIncident $monitoringIncident): string => self::outcome($monitoringIncident))
                    ->color(static fn (MonitoringIncident $monitoringIncident): string => self::outcomeColor($monitoringIncident))
                    ->visible(static fn (Component $livewire): bool => self::activeTab($livewire) === ListMonitoringIncidents::RESOLVED_TAB),
            ])
            ->filters([
                SelectFilter::make('severity')
                    ->label(TranslatedText::of('admin/incidents.filters.severity'))
                    ->options(self::options(MonitoringSeverity::cases())),
                SelectFilter::make('target_type')
                    ->label(TranslatedText::of('admin/incidents.filters.target_type'))
                    ->options(self::options(MonitoringTargetType::cases())),
                SelectFilter::make('kind')
                    ->label(TranslatedText::of('admin/incidents.filters.kind'))
                    ->options(self::options(MonitoringIncidentKind::cases())),
                SelectFilter::make('period')
                    ->label(TranslatedText::of('admin/incidents.filters.period'))
                    ->options(array_combine(
                        array_keys(self::PERIOD_HOURS),
                        array_map(
                            static fn (string $period): string => TranslatedText::of("admin/incidents.filters.periods.{$period}"),
                            array_keys(self::PERIOD_HOURS),
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => self::filterByPeriod($query, $data['value'] ?? null)),
                Filter::make(self::REPEATING_FILTER)
                    ->label(TranslatedText::of('admin/incidents.inbox.repeats.filter'))
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => self::onlyRepeating($query)),
            ])
            ->recordActions([
                ActionGroup::make([
                    AcknowledgeIncidentAction::make(),
                    ResolveIncidentAction::make(),
                ]),
            ])
            ->toolbarActions([
                self::resolveManyAction(),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading(static fn (Component $livewire): string => TranslatedText::of('admin/incidents.inbox.empty.'.self::activeTab($livewire).'_heading'))
            ->emptyStateDescription(static fn (Component $livewire): string => self::emptyDescription($livewire));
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
     * Who is reviewing the incident with their profile picture and a link to their profile, and since when.
     */
    private static function reviewer(MonitoringIncident $monitoringIncident): HtmlString
    {
        return new HtmlString(Blade::render(
            '<x-admin::monitoring.person :person="$person" :description="$description" size="md" />',
            [
                'person' => MonitoringIncidentPeople::of($monitoringIncident->acknowledgedBy),
                'description' => $monitoringIncident->acknowledged_at?->diffForHumans(),
            ],
        ));
    }

    /**
     * The tab of the inbox the table is in, the first one when it is in none.
     */
    private static function activeTab(Component $livewire): string
    {
        $activeTab = $livewire instanceof ListMonitoringIncidents ? $livewire->activeTab : null;

        return \is_string($activeTab) && isset(ListMonitoringIncidents::TAB_STATUSES[$activeTab])
            ? $activeTab
            : ListMonitoringIncidents::WAITING_TAB;
    }

    /**
     * Resolves the selected incidents after a confirmation, and says how many were resolved and how many were skipped
     * because someone else had resolved them meanwhile. Only in the tabs of the active incidents, so the resolved tab
     * has no selection, and only for whoever may resolve them.
     */
    private static function resolveManyAction(): BulkAction
    {
        return BulkAction::make('resolveIncidents')
            ->label(TranslatedText::of('admin/incidents.resolve_many.action'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize('resolve')
            ->visible(static fn (Component $livewire): bool => self::activeTab($livewire) !== ListMonitoringIncidents::RESOLVED_TAB)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(static fn (Collection $records): string => trans_choice('admin/incidents.resolve_many.confirmation_heading', $records->count(), ['count' => $records->count()]))
            ->modalDescription(TranslatedText::of('admin/incidents.resolve_many.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/incidents.resolve_many.confirm'))
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records): void {
                $authenticatedUser = Filament::auth()->user();
                $monitoringIncidents = array_values(array_filter(
                    $records->all(),
                    static fn (mixed $record): bool => $record instanceof MonitoringIncident,
                ));

                try {
                    throw_unless($authenticatedUser instanceof User, AuthorizationException::class);
                    $resolvedCount = resolve(MonitoringIncidentManager::class)->resolveMany($authenticatedUser, $monitoringIncidents);
                } catch (AuthorizationException) {
                    Notification::make()->title(TranslatedText::of('admin/incidents.not_allowed'))->danger()->send();

                    return;
                }

                $skippedCount = \count($monitoringIncidents) - $resolvedCount;

                Notification::make()
                    ->title(trans_choice('admin/incidents.resolve_many.done', $resolvedCount, ['count' => $resolvedCount]))
                    ->body($skippedCount > 0 ? trans_choice('admin/incidents.resolve_many.skipped', $skippedCount, ['count' => $skippedCount]) : null)
                    ->status($skippedCount > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    /**
     * How many incidents each target opened this week, by target type and key, only for the targets that repeat. Read
     * once per request.
     *
     * @return array<string, array<string, int>>
     */
    public static function repeatCounts(): array
    {
        return once(static fn (): array => resolve(MonitoringIncidentStats::class)->repeatCounts());
    }

    /**
     * What the empty tab shows: that nothing repeats when only those are shown, else the tab's own text and, in the tab
     * of the ones waiting for someone, how many are still under review.
     */
    private static function emptyDescription(Component $livewire): string
    {
        $repeatingFilter = $livewire instanceof ListMonitoringIncidents ? $livewire->tableFilters[self::REPEATING_FILTER] ?? null : null;

        if (\is_array($repeatingFilter) && ($repeatingFilter['isActive'] ?? false) === true) {
            return TranslatedText::of('admin/incidents.inbox.repeats.empty');
        }

        $activeTab = self::activeTab($livewire);
        $description = TranslatedText::of("admin/incidents.inbox.empty.{$activeTab}_description");
        $reviewingCount = $livewire instanceof ListMonitoringIncidents && $activeTab === ListMonitoringIncidents::WAITING_TAB
            ? $livewire->countOf(ListMonitoringIncidents::REVIEWING_TAB)
            : 0;

        return $reviewingCount === 0
            ? $description
            : $description.' '.trans_choice('admin/incidents.inbox.empty.still_reviewing', $reviewingCount, ['count' => $reviewingCount]);
    }

    /**
     * The summary under the target, escaped, and under it how many times the target repeated this week when it does.
     */
    private static function description(MonitoringIncident $monitoringIncident, string $dateFormat): HtmlString
    {
        $summary = e(self::summary($monitoringIncident, $dateFormat));
        $repeatCount = self::repeatCounts()[$monitoringIncident->target_type->value][$monitoringIncident->target_key] ?? null;

        if ($repeatCount === null) {
            return new HtmlString($summary);
        }

        $badge = Blade::render(
            '<x-filament::badge color="warning" icon="heroicon-m-arrow-path" size="sm" :tooltip="$tooltip" class="mt-1 w-fit" data-repeats>{{ $label }}</x-filament::badge>',
            [
                'label' => trans_choice('admin/incidents.inbox.repeats.label', $repeatCount, ['count' => $repeatCount]),
                'tooltip' => trans_choice('admin/incidents.inbox.repeats.tooltip', $repeatCount, ['count' => $repeatCount, 'days' => MonitoringIncidentStats::REPEAT_WINDOW_DAYS]),
            ],
        );

        return new HtmlString($summary.$badge);
    }

    /**
     * The line under the target: its type, its problem, the start of its last message and, when silenced, until when.
     */
    private static function summary(MonitoringIncident $monitoringIncident, string $dateFormat): string
    {
        return implode(' · ', array_filter([
            $monitoringIncident->target_type->label(),
            $monitoringIncident->kind->label(),
            $monitoringIncident->message === null ? null : Str::limit($monitoringIncident->message, self::MESSAGE_PREVIEW_LENGTH),
            self::silenceNotice($monitoringIncident, $dateFormat),
        ], static fn (?string $part): bool => $part !== null));
    }

    /**
     * How a resolved incident ended: its problem is still there, it recovered on its own, or who resolved it.
     */
    private static function outcome(MonitoringIncident $monitoringIncident): string
    {
        if ($monitoringIncident->isStillFailing()) {
            return TranslatedText::of('admin/incidents.inbox.outcomes.still_failing');
        }

        if (! $monitoringIncident->wasResolvedByHand()) {
            return TranslatedText::of('admin/incidents.inbox.outcomes.recovered');
        }

        return $monitoringIncident->resolvedBy === null
            ? TranslatedText::of('admin/incidents.inbox.resolved_by_deleted_user')
            : TranslatedText::of('admin/incidents.inbox.resolved_by', ['name' => $monitoringIncident->resolvedBy->name]);
    }

    private static function outcomeColor(MonitoringIncident $monitoringIncident): string
    {
        if ($monitoringIncident->isStillFailing()) {
            return 'warning';
        }

        return $monitoringIncident->wasResolvedByHand() ? 'gray' : 'success';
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

        return TranslatedText::of('admin/incidents.silenced_until', ['date' => $silencedUntil->translatedFormat($dateFormat)]);
    }

    /**
     * Load who reviews each incident with their pictures, who resolved it, and until when its target is silenced now.
     *
     * @param  Builder<MonitoringIncident>  $query
     * @return Builder<MonitoringIncident>
     */
    private static function withRelatedData(Builder $query): Builder
    {
        return $query
            ->with(['acknowledgedBy.media', 'resolvedBy'])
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
     * Keep the incidents of the targets that repeat this week; none when no target does.
     *
     * @param  Builder<MonitoringIncident>  $query
     * @return Builder<MonitoringIncident>
     */
    private static function onlyRepeating(Builder $query): Builder
    {
        $repeatCounts = self::repeatCounts();

        if ($repeatCounts === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(static function (Builder $builder) use ($repeatCounts): void {
            foreach ($repeatCounts as $targetType => $targetCounts) {
                $builder->orWhere(static function (Builder $builder) use ($targetType, $targetCounts): void {
                    $builder->where('target_type', $targetType)->whereIn('target_key', array_map(\strval(...), array_keys($targetCounts)));
                });
            }
        });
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
