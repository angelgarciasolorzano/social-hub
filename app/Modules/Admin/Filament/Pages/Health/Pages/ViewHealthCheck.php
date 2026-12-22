<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Pages;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Concerns\ManagesMonitoringTarget;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckOverview;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckTrendChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Services\HealthCheckGauges;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthChecksRunner;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Health\Checks\Check;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * @phpstan-type CheckProblem array{title: string, since: string|null, detail: string|null, link: null}
 * @phpstan-type CheckHeader array{
 *     icon: Heroicon,
 *     status: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'},
 *     since: string|null,
 *     lastRun: string|null,
 *     problem: CheckProblem|null,
 * }
 *
 * @phpstan-import-type HealthGauge from HealthCheckGauges
 *
 * @phpstan-type RelatedLink array{url: string, label: string, icon: string}
 *
 * Page of one health check, at `/admin/health/{check}`: what it does and how often it runs under the title, its status, its last run and, only when it needs
 * attention, its problem with 'Run the checks' next to it, and its measurements as gauges against their limits, then its growth chart, uptime and status
 * changes, with links to the related pages and the severity and silence of its incident notices. Everything comes from the stored history; nothing
 * runs the check to show the page. It is reached from the check's card on the Health page, not from the navigation.
 * The check's name is locked and must be one of the registered checks, so a request cannot point it elsewhere.
 */
class ViewHealthCheck extends Page
{
    use HasPageDescription;
    use ManagesMonitoringTarget;

    /**
     * The checks whose page links to the scheduled tasks, since they report on them.
     *
     * @var list<string>
     */
    private const array SCHEDULE_CHECKS = ['Schedule', 'ScheduledTasks'];

    private const string BACKUPS_CHECK = 'Backups';

    #[Override]
    protected static ?string $slug = 'health/view';

    #[Override]
    protected static bool $shouldRegisterNavigation = false;

    #[Override]
    protected string $view = 'admin::filament.health.view-health-check';

    #[Locked]
    public string $checkName;

    #[Override]
    public static function getRoutePath(Panel $panel): string
    {
        return '/health/{check}';
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * Whether a check with the given name is registered.
     */
    public static function isRegisteredCheck(string $checkName): bool
    {
        return Health::registeredChecks()->contains(static fn (Check $check): bool => $check->getName() === $checkName);
    }

    /**
     * What the check does in plain words, or a generic text for a check with none.
     */
    public static function checkDescription(string $checkName): string
    {
        $descriptionKey = 'admin/health.detail.descriptions.'.Str::snake($checkName);

        return TranslatedText::of(Lang::has($descriptionKey) ? $descriptionKey : 'admin/health.detail.descriptions.generic');
    }

    public function mount(string $check): void
    {
        abort_unless(self::isRegisteredCheck($check), 404);

        $this->checkName = $check;
    }

    #[Override]
    public function getTitle(): string
    {
        return HealthCheckResults::labelFor($this->checkName, $this->checkName);
    }

    /**
     * What the check does and how often it runs.
     */
    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(self::checkDescription($this->checkName).' '.TranslatedText::of('admin/health.detail.frequency'));
    }

    /**
     * @return array<int|string, string>
     */
    #[Override]
    public function getBreadcrumbs(): array
    {
        return [
            HealthCheckResults::getUrl() => TranslatedText::of('admin/health.navigation_label'),
            TranslatedText::of('admin/health.detail.breadcrumb'),
        ];
    }

    /**
     * Everything the header shows, ready to print. The times are null before the first run, and `since` also when the
     * check has a problem, which says it itself.
     *
     * @return CheckHeader
     */
    public function header(): array
    {
        $healthCheckHistory = resolve(HealthCheckHistory::class);
        $latest = $healthCheckHistory->latest($this->checkName);
        $healthCheckStatus = HealthCheckStatus::fromStored($latest?->status);
        $statusSince = $latest instanceof HealthCheckResultHistoryItem ? $healthCheckHistory->statusSince($this->checkName) : null;
        $problem = $latest instanceof HealthCheckResultHistoryItem ? $this->problem($latest, $healthCheckStatus, $statusSince) : null;

        return [
            'icon' => HealthCheckArea::forCheck($this->checkName)->icon(),
            'status' => ['label' => $healthCheckStatus->label(), 'icon' => $healthCheckStatus->icon(), 'tone' => $healthCheckStatus->tone()],
            'since' => $problem === null ? $statusSince?->diffForHumans() : null,
            'lastRun' => $latest instanceof HealthCheckResultHistoryItem ? $this->dateWithAge(CarbonImmutable::instance($latest->created_at)) : null,
            'problem' => $problem,
        ];
    }

    /**
     * Why the check needs attention and since when, or null when it does not. Without a stored message, such as in a
     * check that could not be run, the summary explains it when it says more than the status.
     *
     * @return CheckProblem|null
     */
    private function problem(HealthCheckResultHistoryItem $healthCheckResultHistoryItem, HealthCheckStatus $healthCheckStatus, ?CarbonImmutable $statusSince): ?array
    {
        if (! $healthCheckStatus->needsAttention()) {
            return null;
        }

        $healthCheckTexts = resolve(HealthCheckTexts::class);
        $message = $healthCheckTexts->message($healthCheckResultHistoryItem->notification_message);
        $detail = $message === '' ? $healthCheckTexts->summary($healthCheckResultHistoryItem->short_summary) : $message;

        return [
            'title' => TranslatedText::of('admin/health.detail.problem.'.$healthCheckStatus->value),
            'since' => $statusSince instanceof CarbonImmutable ? $this->dateWithAge($statusSince) : null,
            'detail' => \in_array($detail, ['', $healthCheckStatus->label()], true) ? null : $detail,
            'link' => null,
        ];
    }

    private function dateWithAge(CarbonImmutable $date): string
    {
        return $date->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format')).' ('.$date->diffForHumans().')';
    }

    /**
     * The gauges of the latest run's measurements, the one closest to its limit first; none when the check measures
     * nothing or its latest run stored no measurement.
     *
     * @return list<HealthGauge>
     */
    public function gauges(): array
    {
        return resolve(HealthCheckGauges::class)->forCheck($this->checkName);
    }

    /**
     * The links to the pages related to the check: Backups for the backups check, when the administrator may see
     * backups, and Scheduled tasks for the checks that report on the scheduler.
     *
     * @return list<RelatedLink>
     */
    public function related(): array
    {
        $links = [];

        if ($this->checkName === self::BACKUPS_CHECK && BackupManagement::canAccess()) {
            $links[] = ['url' => BackupManagement::getUrl(), 'label' => TranslatedText::of('admin/health.detail.related.backups'), 'icon' => 'heroicon-o-archive-box'];
        }

        if (\in_array($this->checkName, self::SCHEDULE_CHECKS, true) && ScheduledTasks::canAccess()) {
            $links[] = ['url' => ScheduledTasks::getUrl(), 'label' => TranslatedText::of('admin/health.detail.related.scheduled_tasks'), 'icon' => 'heroicon-o-clock'];
        }

        return $links;
    }

    /**
     * What follows the gauges, over the full width: for a check that measures something, its growth chart, its uptime
     * and its status changes; for one that does not, its uptime first. The chart is left out when the latest run
     * measured nothing, since it would have nothing to draw.
     *
     * @return list<WidgetConfiguration>
     */
    #[Override]
    protected function getFooterWidgets(): array
    {
        $widgetProperties = ['checkName' => $this->checkName];

        return array_values(array_filter([
            $this->gauges() === [] ? null : HealthCheckTrendChart::make($widgetProperties),
            HealthCheckOverview::make($widgetProperties),
            HealthCheckStatusTimeline::make($widgetProperties),
        ]));
    }

    /**
     * A measurement in its unit, with up to two decimals in the panel's language.
     *
     * @param  HealthCheckMeasurementData::UNIT_*  $unit
     */
    public static function formatMeasurementValue(float $value, string $unit): string
    {
        return TranslatedText::of(
            "admin/health.detail.measurements.units.{$unit}",
            ['value' => (string) Number::format($value, maxPrecision: 2, locale: app()->getLocale())],
        );
    }

    /**
     * 'Run the checks', which runs every health check now, like the button of the Health page, for an administrator
     * who may run them. The view puts it in the header, next to the problem.
     */
    public function runChecksAction(): Action
    {
        return Action::make('runChecks')
            ->label(fn (): string => TranslatedText::of('admin/health.detail.actions.run_checks'))
            ->icon('heroicon-m-arrow-path')
            ->authorize(static function (): bool {
                $authenticatedUser = Filament::auth()->user();

                return $authenticatedUser instanceof User
                    && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
            })
            ->action(function (HealthChecksRunner $healthChecksRunner): void {
                $authenticatedUser = Filament::auth()->user();
                throw_unless($authenticatedUser instanceof User, AuthorizationException::class);

                $healthChecksRunner->run($authenticatedUser, $this->checkName);

                Notification::make()
                    ->title(TranslatedText::of('admin/health.detail.actions.checks_ran'))
                    ->success()
                    ->send();
            });
    }

    /**
     * 'Export' for the report of this check, and the menu of its severity and notices.
     *
     * @return list<Action|ActionGroup>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RequestReportAction::make(MonitoringReportType::HealthCheck, $this->checkName),
            $this->monitoringTargetActions(),
        ];
    }

    #[Override]
    protected function monitoringTargetType(): MonitoringTargetType
    {
        return MonitoringTargetType::HealthCheck;
    }

    /**
     * Null for the scheduled tasks check, because each task has its own incidents and settings.
     */
    #[Override]
    protected function monitoringTargetKey(): ?string
    {
        return $this->checkName === ScheduledTasksCheck::new()->getName() ? null : $this->checkName;
    }
}
