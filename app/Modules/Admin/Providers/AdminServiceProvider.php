<?php

declare(strict_types=1);

namespace App\Modules\Admin\Providers;

use App\Modules\Admin\Console\Commands\AdminBootstrapCommand;
use App\Modules\Admin\Console\Commands\AdminRolePermissionsCommand;
use App\Modules\Admin\Console\Commands\AdminUserRoleCommand;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Listeners\FailHealthRouteOnFailingChecks;
use App\Modules\Admin\Listeners\StoreAdminPreferredLocale;
use App\User\Enums\PreferredLocale;
use App\User\Models\User;
use BezhanSalleh\LanguageSwitch\Enums\Placement;
use BezhanSalleh\LanguageSwitch\Enums\PlacementMode;
use BezhanSalleh\LanguageSwitch\Events\LocaleChanged;
use BezhanSalleh\LanguageSwitch\Http\Middleware\SwitchLanguageLocale;
use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Filament\Facades\Filament;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Console\SnapshotCommand;
use Livewire\Livewire;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ReverbCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Commands\DispatchQueueCheckJobsCommand;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

class AdminServiceProvider extends ServiceProvider
{
    /**
     * Languages offered by the panel's switch. English goes first: for a browser that asks for no
     * offered language, the plugin picks the first one, and that must match `app.locale`.
     *
     * @var list<PreferredLocale>
     */
    public const array SWITCH_LOCALES = [PreferredLocale::ENGLISH, PreferredLocale::SPANISH];

    /**
     * Minutes the scheduler's heartbeat stays fresh for the schedule check. The heartbeat is written once
     * a minute, so a one-minute limit fails whenever a run starts a few seconds late.
     */
    public const int SCHEDULE_HEARTBEAT_MAX_AGE_IN_MINUTES = 2;

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadRoutesFrom(__DIR__.'/../routes/invitations.php');

        $this->loadViewsFrom(__DIR__.'/../UI/Views', 'admin');

        if ($this->app->runningInConsole()) {
            $this->commands([
                AdminBootstrapCommand::class,
                AdminRolePermissionsCommand::class,
                AdminUserRoleCommand::class,
            ]);
        }

        $this->registerBackupSchedule();

        $this->registerHealthChecks();

        $this->registerMonitoringSchedule();

        $this->configureLanguageSwitch();

        Livewire::addPersistentMiddleware([SwitchLanguageLocale::class]);

        Event::listen(LocaleChanged::class, StoreAdminPreferredLocale::class);

        Event::listen(DiagnosingHealth::class, FailHealthRouteOnFailingChecks::class);
    }

    /**
     * Offer Spanish and English in the panel and on its sign-in, MFA set-up and profile pages. The plugin
     * resolves the locale from the session, the `locale` query parameter, the administrator's saved
     * preference, the browser and finally `app.locale`.
     */
    private function configureLanguageSwitch(): void
    {
        LanguageSwitch::configureUsing(static function (LanguageSwitch $languageSwitch): void {
            $languageSwitch
                ->locales(array_map(
                    static fn (PreferredLocale $preferredLocale): string => $preferredLocale->value,
                    self::SWITCH_LOCALES,
                ))
                ->labels([
                    PreferredLocale::ENGLISH->value => 'English',
                    PreferredLocale::SPANISH->value => 'Español',
                ])
                ->visible(insidePanels: true, outsidePanels: true)
                ->outsidePanelRoutes(static function () use ($languageSwitch): array {
                    $panel = $languageSwitch->getCurrentPanel();

                    return [
                        $panel->generateRouteName('auth.login'),
                        $panel->getSetUpRequiredMultiFactorAuthenticationRouteName(),
                        $panel->generateRouteName('auth.profile'),
                    ];
                })
                ->outsidePanelPlacement(Placement::TopEnd, PlacementMode::Pinned)
                ->userPreferredLocale(static function (): ?string {
                    $user = Filament::auth()->user();

                    return $user instanceof User ? $user->preferred_locale->value : null;
                });
        });
    }

    /** Schedule daily backups and independent health checks during low-traffic hours. */
    private function registerBackupSchedule(): void
    {
        Schedule::job(new RunDatabaseBackup)
            ->dailyAt('01:00')
            ->withoutOverlapping()
            ->monitorName('database-backup');

        Schedule::command('backup:monitor')
            ->dailyAt('04:30')
            ->withoutOverlapping();
    }

    /**
     * Register the checks that `health:check` runs and the panel's health page shows. The debug mode and
     * environment checks only make sense in production, where both must be off and `production`.
     */
    private function registerHealthChecks(): void
    {
        $productionChecks = $this->app->isProduction()
            ? [DebugModeCheck::new(), EnvironmentCheck::new()]
            : [];

        Health::checks([
            DatabaseCheck::new(),
            CacheCheck::new(),
            RedisCheck::new(),
            QueueCheck::new(),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(self::SCHEDULE_HEARTBEAT_MAX_AGE_IN_MINUTES),
            HorizonCheck::new(),
            ReverbCheck::new(),
            UsedDiskSpaceCheck::new(),
            ...$productionChecks,
        ]);
    }

    /**
     * Run the health checks every minute, after their heartbeats so the schedule check reads this
     * minute's heartbeat, snapshot Horizon's metrics and prune the monitoring history. The every-minute
     * commands are left out of the schedule monitor's log.
     */
    private function registerMonitoringSchedule(): void
    {
        Schedule::command(ScheduleCheckHeartbeatCommand::class)
            ->everyMinute()
            ->doNotMonitor();

        Schedule::command(DispatchQueueCheckJobsCommand::class)
            ->everyMinute()
            ->doNotMonitor();

        Schedule::command(RunHealthChecksCommand::class)
            ->everyMinute()
            ->withoutOverlapping()
            ->doNotMonitor();

        Schedule::command(SnapshotCommand::class)
            ->everyFiveMinutes();

        Schedule::command('model:prune', [
            '--model' => [HealthCheckResultHistoryItem::class, MonitoredScheduledTaskLogItem::class],
        ])
            ->dailyAt('03:45')
            ->monitorName('monitoring-history-prune');
    }
}
