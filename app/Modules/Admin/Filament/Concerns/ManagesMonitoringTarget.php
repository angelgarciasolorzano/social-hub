<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\Admin\Services\MonitoringTargetSettings;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Config;

/**
 * The severity and the incident notices of the health check or scheduled task of a detail page: what the page shows
 * of them (`admin::filament.monitoring.target-settings`) and the actions to change them, only for an administrator
 * who may run the monitoring checks. `MonitoringTargetSettings` checks the permission again and audits each change.
 *
 * @phpstan-type ActiveIncident array{url: string, label: string}
 * @phpstan-type TargetSettings array{
 *     severity: string,
 *     severityColor: string,
 *     usesDefaultSeverity: bool,
 *     silencedUntil: string|null,
 *     silencedBy: string|null,
 *     silenceReason: string|null,
 *     activeIncidents: list<ActiveIncident>,
 * }
 */
trait ManagesMonitoringTarget
{
    /**
     * The option of the severity form that goes back to the configured severity.
     */
    private const string DEFAULT_SEVERITY_OPTION = 'default';

    abstract protected function monitoringTargetType(): MonitoringTargetType;

    /**
     * The stored name of the check or task, or null when it has no incidents of its own.
     */
    abstract protected function monitoringTargetKey(): ?string;

    /**
     * The severity, the silence and the active incidents, ready to print; null when it has no incidents of its own.
     *
     * @return TargetSettings|null
     */
    public function monitoringTargetSettings(): ?array
    {
        $targetKey = $this->monitoringTargetKey();

        if ($targetKey === null) {
            return null;
        }

        $monitoringTarget = $this->monitoringTarget($targetKey);
        $monitoringSeverity = resolve(MonitoringTargetSettings::class)->severity($this->monitoringTargetType(), $targetKey);
        $silencedTarget = $monitoringTarget?->isSilenced() === true ? $monitoringTarget : null;

        return [
            'severity' => $monitoringSeverity->label(),
            'severityColor' => MonitoringIncidentsTable::severityColor($monitoringSeverity),
            'usesDefaultSeverity' => ! $monitoringTarget?->severity instanceof MonitoringSeverity,
            'silencedUntil' => $silencedTarget?->silenced_until?->translatedFormat(TranslatedText::of('admin/monitoring.incidents.date_format').' T'),
            'silencedBy' => $silencedTarget instanceof MonitoringTarget ? self::silencedByLabel($silencedTarget) : null,
            'silenceReason' => $silencedTarget?->silence_reason,
            'activeIncidents' => array_values(MonitoringIncident::query()
                ->unresolved()
                ->forTarget($this->monitoringTargetType(), $targetKey)
                ->latest('opened_at')
                ->get()
                ->map(static fn (MonitoringIncident $monitoringIncident): array => [
                    'url' => MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]),
                    'label' => $monitoringIncident->subject === null
                        ? $monitoringIncident->kind->label()
                        : TranslatedText::of('admin/monitoring.incidents.target_with_subject', ['target' => $monitoringIncident->kind->label(), 'subject' => $monitoringIncident->subject]),
                ])
                ->all()),
        ];
    }

    /**
     * The menu with the actions for the header of the page.
     */
    protected function monitoringTargetActions(): ActionGroup
    {
        return ActionGroup::make([
            $this->silenceNoticesAction(),
            $this->unsilenceNoticesAction(),
            $this->changeSeverityAction(),
        ])
            ->label(TranslatedText::of('admin/monitoring.incidents.target.heading'))
            ->icon(Heroicon::OutlinedBell)
            ->color('gray')
            ->button();
    }

    private function silenceNoticesAction(): Action
    {
        return Action::make('silenceNotices')
            ->label(TranslatedText::of('admin/monitoring.incidents.target.silence.action'))
            ->icon(Heroicon::OutlinedBellSlash)
            ->visible(fn (): bool => $this->canManageMonitoringTarget() && ! $this->isMonitoringTargetSilenced())
            ->modalHeading(fn (): string => TranslatedText::of('admin/monitoring.incidents.target.silence.heading', ['target' => $this->monitoringTargetLabel()]))
            ->modalDescription(TranslatedText::of('admin/monitoring.incidents.target.silence.description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.incidents.target.silence.confirm'))
            ->schema([
                DateTimePicker::make('until')
                    ->label(TranslatedText::of('admin/monitoring.incidents.target.silence.until'))
                    ->seconds(false)
                    ->suffix(Config::string('app.timezone'))
                    ->required()
                    ->minDate(static fn (): CarbonImmutable => CarbonImmutable::now())
                    ->maxDate(static fn (): CarbonImmutable => CarbonImmutable::now()->addDays(MonitoringTargetSettings::MAX_SILENCE_DAYS))
                    ->validationMessages([
                        'required' => TranslatedText::of('admin/monitoring.incidents.target.silence.validation.until_required'),
                        'after_or_equal' => TranslatedText::of('admin/monitoring.incidents.target.silence.validation.until_future'),
                        'before_or_equal' => trans_choice('admin/monitoring.incidents.target.silence.validation.until_max', MonitoringTargetSettings::MAX_SILENCE_DAYS),
                    ]),
                Textarea::make('reason')
                    ->label(TranslatedText::of('admin/monitoring.incidents.target.silence.reason'))
                    ->helperText(TranslatedText::of('admin/monitoring.incidents.target.silence.reason_help'))
                    ->required()
                    ->maxLength(MonitoringTargetSettings::REASON_MAX_LENGTH)
                    ->rows(2)
                    ->validationMessages([
                        'required' => TranslatedText::of('admin/monitoring.incidents.target.silence.validation.reason_required'),
                    ]),
            ])
            ->action(function (array $data): void {
                /** @var array{until: string, reason: string} $data */
                $this->changeMonitoringTarget(
                    fn (MonitoringTargetSettings $monitoringTargetSettings, User $user, string $targetKey) => $monitoringTargetSettings->silence(
                        $user,
                        $this->monitoringTargetType(),
                        $targetKey,
                        CarbonImmutable::parse($data['until']),
                        $data['reason'],
                    ),
                    'silence',
                );
            });
    }

    private function unsilenceNoticesAction(): Action
    {
        return Action::make('unsilenceNotices')
            ->label(TranslatedText::of('admin/monitoring.incidents.target.unsilence.action'))
            ->icon(Heroicon::OutlinedBellAlert)
            ->visible(fn (): bool => $this->canManageMonitoringTarget() && $this->isMonitoringTargetSilenced())
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedBellAlert)
            ->modalHeading(fn (): string => TranslatedText::of('admin/monitoring.incidents.target.unsilence.confirmation_heading', ['target' => $this->monitoringTargetLabel()]))
            ->modalDescription(TranslatedText::of('admin/monitoring.incidents.target.unsilence.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.incidents.target.unsilence.confirm'))
            ->action(function (): void {
                $this->changeMonitoringTarget(
                    fn (MonitoringTargetSettings $monitoringTargetSettings, User $user, string $targetKey) => $monitoringTargetSettings->unsilence(
                        $user,
                        $this->monitoringTargetType(),
                        $targetKey,
                    ),
                    'unsilence',
                );
            });
    }

    private function changeSeverityAction(): Action
    {
        return Action::make('changeSeverity')
            ->label(TranslatedText::of('admin/monitoring.incidents.target.change_severity.action'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->visible(fn (): bool => $this->canManageMonitoringTarget())
            ->modalHeading(fn (): string => TranslatedText::of('admin/monitoring.incidents.target.change_severity.heading', ['target' => $this->monitoringTargetLabel()]))
            ->modalDescription(TranslatedText::of('admin/monitoring.incidents.target.change_severity.description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.incidents.target.change_severity.confirm'))
            ->fillForm(fn (): array => [
                'severity' => $this->monitoringTarget((string) $this->monitoringTargetKey())->severity->value ?? self::DEFAULT_SEVERITY_OPTION,
            ])
            ->schema([
                Select::make('severity')
                    ->label(TranslatedText::of('admin/monitoring.incidents.target.change_severity.severity'))
                    ->options(fn (): array => $this->severityOptions())
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                /** @var array{severity: string} $data */
                $this->changeMonitoringTarget(
                    fn (MonitoringTargetSettings $monitoringTargetSettings, User $user, string $targetKey) => $monitoringTargetSettings->changeSeverity(
                        $user,
                        $this->monitoringTargetType(),
                        $targetKey,
                        MonitoringSeverity::tryFrom($data['severity']),
                    ),
                    'change_severity',
                );
            });
    }

    /**
     * The configured severity first, then every severity.
     *
     * @return array<string, string>
     */
    private function severityOptions(): array
    {
        $defaultSeverity = resolve(MonitoringTargetSettings::class)
            ->defaultSeverity($this->monitoringTargetType(), (string) $this->monitoringTargetKey());

        $options = [
            self::DEFAULT_SEVERITY_OPTION => TranslatedText::of('admin/monitoring.incidents.target.change_severity.use_default', ['severity' => $defaultSeverity->label()]),
        ];

        foreach (MonitoringSeverity::cases() as $monitoringSeverity) {
            $options[$monitoringSeverity->value] = $monitoringSeverity->label();
        }

        return $options;
    }

    /**
     * Change the settings as the signed-in administrator and say how it ended.
     *
     * @param  Closure(MonitoringTargetSettings, User, string): void  $change
     * @param  'silence'|'unsilence'|'change_severity'  $textGroup  the group of texts with the `done` message
     */
    private function changeMonitoringTarget(Closure $change, string $textGroup): void
    {
        $authenticatedUser = Filament::auth()->user();
        $targetKey = $this->monitoringTargetKey();

        try {
            throw_unless($authenticatedUser instanceof User && $targetKey !== null, AuthorizationException::class);
            $change(resolve(MonitoringTargetSettings::class), $authenticatedUser, $targetKey);
        } catch (AuthorizationException) {
            Notification::make()
                ->title(TranslatedText::of('admin/monitoring.incidents.not_allowed'))
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(TranslatedText::of("admin/monitoring.incidents.target.{$textGroup}.done", ['target' => $this->monitoringTargetLabel()]))
            ->success()
            ->send();
    }

    private static function silencedByLabel(MonitoringTarget $monitoringTarget): string
    {
        return $monitoringTarget->silencedBy instanceof User
            ? TranslatedText::of('admin/monitoring.incidents.target.silenced_by', ['name' => $monitoringTarget->silencedBy->name])
            : TranslatedText::of('admin/monitoring.incidents.target.silenced_by_deleted_user');
    }

    private function canManageMonitoringTarget(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $this->monitoringTargetKey() !== null
            && $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    private function isMonitoringTargetSilenced(): bool
    {
        return resolve(MonitoringTargetSettings::class)
            ->isSilenced($this->monitoringTargetType(), (string) $this->monitoringTargetKey());
    }

    private function monitoringTargetLabel(): string
    {
        return $this->monitoringTargetType()->targetLabel((string) $this->monitoringTargetKey());
    }

    /**
     * What an administrator set for the check or task, or null when nobody changed anything.
     */
    private function monitoringTarget(string $targetKey): ?MonitoringTarget
    {
        return MonitoringTarget::query()
            ->with('silencedBy')
            ->where('target_type', $this->monitoringTargetType())
            ->where('target_key', $targetKey)
            ->first();
    }
}
