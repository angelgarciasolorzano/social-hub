<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Actions;

use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Concerns\HandlesReportActions;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportManager;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Spatie\Health\Checks\Check;
use Spatie\Health\Facades\Health;

/**
 * Asks for a monitoring report in a modal window. `make()` is the header action of a page that knows what its report
 * is about, so it only asks for the period; `forAnyReport()` is the one of the reports page, which also asks for the
 * type, each option with what it includes, and its check or task. When the request is refused, the window stays open.
 */
class RequestReportAction
{
    use HandlesReportActions;

    /**
     * A period that every type of report accepts.
     */
    private const int DEFAULT_PERIOD_DAYS = 30;

    /**
     * @param  string|null  $targetKey  the stored name of the check or task, for the types that are about one
     */
    public static function make(MonitoringReportType $monitoringReportType, ?string $targetKey = null): Action
    {
        return self::action()
            ->label(TranslatedText::of('admin/reports.request.action'))
            ->color('gray')
            ->schema([
                self::periodField()->options(self::periodOptions($monitoringReportType)),
            ])
            ->action(static fn (Action $action, array $data) => self::request($action, $monitoringReportType, $data['period_days'] ?? null, $targetKey));
    }

    public static function forAnyReport(): Action
    {
        return self::action()
            ->label(TranslatedText::of('admin/reports.request.new_action'))
            ->schema([
                Radio::make('type')
                    ->label(TranslatedText::of('admin/reports.request.type'))
                    ->options(self::typeOptions())
                    ->descriptions(self::typeDescriptions())
                    ->columns(['default' => 1, 'sm' => 2])
                    ->default(MonitoringReportType::System->value)
                    ->required()
                    ->live()
                    ->afterStateUpdated(static function (Set $set): void {
                        $set('target_key', null);
                        $set('period_days', self::DEFAULT_PERIOD_DAYS);
                    }),
                Select::make('target_key')
                    ->label(static fn (Get $get): string => TranslatedText::of('admin/reports.request.'.self::selectedType($get('type'))->value))
                    ->options(static fn (Get $get): array => self::targetOptions(self::selectedType($get('type'))->targetType()))
                    ->visible(static fn (Get $get): bool => self::selectedType($get('type'))->targetType() instanceof MonitoringTargetType)
                    ->searchable()
                    ->required(),
                self::periodField()->options(static fn (Get $get): array => self::periodOptions(self::selectedType($get('type')))),
            ])
            ->action(static function (Action $action, array $data): void {
                $targetKey = $data['target_key'] ?? null;

                self::request($action, self::selectedType($data['type'] ?? null), $data['period_days'] ?? null, \is_string($targetKey) ? $targetKey : null);
            });
    }

    /**
     * What both variants share. The permission is checked in a closure because Filament would put the model of the
     * page first, and ask its policy instead of the one of the reports.
     */
    private static function action(): Action
    {
        return Action::make('requestReport')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->authorize(static fn (): bool => Gate::allows('create', MonitoringReport::class))
            ->modalIcon(Heroicon::OutlinedDocumentArrowDown)
            ->modalHeading(TranslatedText::of('admin/reports.request.heading'))
            ->modalDescription(TranslatedText::of('admin/reports.request.description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/reports.request.confirm'))
            ->modalWidth('lg');
    }

    private static function periodField(): ToggleButtons
    {
        return ToggleButtons::make('period_days')
            ->label(TranslatedText::of('admin/reports.request.period'))
            ->default(self::DEFAULT_PERIOD_DAYS)
            ->inline()
            ->required();
    }

    /**
     * Hand the request to `MonitoringReportManager` and say that it is on its way, or keep the window open.
     */
    private static function request(Action $action, MonitoringReportType $monitoringReportType, mixed $periodDays, ?string $targetKey): void
    {
        $monitoringReport = self::handleReport(static fn (User $user): MonitoringReport => resolve(MonitoringReportManager::class)
            ->request($user, $monitoringReportType, is_numeric($periodDays) ? (int) $periodDays : 0, $targetKey));

        if (! $monitoringReport instanceof MonitoringReport) {
            $action->halt();
        }

        Notification::make()
            ->title(TranslatedText::of('admin/reports.request.done'))
            ->success()
            ->actions([
                Action::make('openReports')
                    ->label(TranslatedText::of('admin/reports.request.open_reports'))
                    ->button()
                    ->url(route('filament.admin.resources.monitoring-reports.index')),
            ])
            ->send();
    }

    /**
     * The chosen type; the form rejects an unknown one, so this only keeps its fields readable meanwhile.
     */
    private static function selectedType(mixed $type): MonitoringReportType
    {
        return \is_string($type)
            ? MonitoringReportType::tryFrom($type) ?? MonitoringReportType::System
            : MonitoringReportType::System;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $options = [];

        foreach (MonitoringReportType::cases() as $monitoringReportType) {
            $options[$monitoringReportType->value] = $monitoringReportType->label();
        }

        return $options;
    }

    /**
     * What each type includes, by its value.
     *
     * @return array<string, string>
     */
    private static function typeDescriptions(): array
    {
        $descriptions = [];

        foreach (MonitoringReportType::cases() as $monitoringReportType) {
            $descriptions[$monitoringReportType->value] = $monitoringReportType->description();
        }

        return $descriptions;
    }

    /**
     * @return array<int, string>
     */
    private static function periodOptions(MonitoringReportType $monitoringReportType): array
    {
        $options = [];

        foreach ($monitoringReportType->periods() as $periodDays) {
            $options[$periodDays] = trans_choice('admin/reports.period_days', $periodDays);
        }

        return $options;
    }

    /**
     * The checks or tasks a report can be about, by their stored name and sorted by their translated one.
     *
     * @return array<string, string>
     */
    private static function targetOptions(?MonitoringTargetType $monitoringTargetType): array
    {
        $targetKeys = match ($monitoringTargetType) {
            MonitoringTargetType::HealthCheck => Health::registeredChecks()->map(static fn (Check $check): string => $check->getName())->all(),
            MonitoringTargetType::ScheduledTask => MonitoredScheduledTask::query()->get(['id', 'name'])->map(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->name)->all(),
            null => [],
        };

        $options = [];

        foreach ($targetKeys as $targetKey) {
            $options[$targetKey] = $monitoringTargetType?->targetLabel($targetKey) ?? $targetKey;
        }

        asort($options);

        return $options;
    }
}
