<?php

declare(strict_types=1);

namespace App\Modules\Admin\Providers;

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Console\Commands\AdminBootstrapCommand;
use App\Modules\Admin\Console\Commands\AdminRolePermissionsCommand;
use App\Modules\Admin\Console\Commands\AdminUserRoleCommand;
use App\Modules\Admin\Console\Commands\DetectMonitoringAnomaliesCommand;
use App\Modules\Admin\Console\Commands\SendWeeklyMonitoringDigestCommand;
use App\Modules\Admin\Console\Commands\SummarizeHealthChecksCommand;
use App\Modules\Admin\Console\Commands\SyncMonitoringIncidentsCommand;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Listeners\FailHealthRouteOnFailingChecks;
use App\Modules\Admin\Listeners\LogBackupProblems;
use App\Modules\Admin\Listeners\StoreAdminPreferredLocale;
use App\Modules\Admin\Listeners\TruncateScheduledTaskRunOutput;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use BezhanSalleh\LanguageSwitch\Enums\Placement;
use BezhanSalleh\LanguageSwitch\Enums\PlacementMode;
use BezhanSalleh\LanguageSwitch\Events\LocaleChanged;
use BezhanSalleh\LanguageSwitch\Http\Middleware\SwitchLanguageLocale;
use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Filament\Facades\Filament;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Console\SnapshotCommand;
use Livewire\Livewire;
use Override;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DatabaseSizeCheck;
use Spatie\Health\Checks\Checks\DatabaseTableSizeCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\RedisMemoryUsageCheck;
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
     * Hours a failed queue job stays in the failed jobs table, and on the queue page, before it is pruned: 30 days.
     */
    public const int FAILED_JOBS_RETENTION_HOURS = 720;

    /**
     * Minutes the scheduler's heartbeat stays fresh for the schedule check. The heartbeat is written once
     * a minute, so a one-minute limit fails whenever a run starts a few seconds late.
     */
    public const int SCHEDULE_HEARTBEAT_MAX_AGE_IN_MINUTES = 2;

    /**
     * The configuration key of the health check thresholds, from the module's `config/monitoring.php`.
     */
    public const string HEALTH_THRESHOLDS = 'module.admin_monitoring.health';

    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/monitoring.php', 'module.admin_monitoring');
    }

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
                DetectMonitoringAnomaliesCommand::class,
                SendWeeklyMonitoringDigestCommand::class,
                SummarizeHealthChecksCommand::class,
                SyncMonitoringIncidentsCommand::class,
            ]);
        }

        $this->registerBackupSchedule();

        $this->registerHealthChecks();

        $this->registerMonitoringSchedule();

        $this->configureLanguageSwitch();

        Livewire::addPersistentMiddleware([SwitchLanguageLocale::class]);

        Event::listen(LocaleChanged::class, StoreAdminPreferredLocale::class);

        Event::listen(DiagnosingHealth::class, FailHealthRouteOnFailingChecks::class);

        MonitoredScheduledTaskLogItem::saving(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): void {
            resolve(TruncateScheduledTaskRunOutput::class)->handle($monitoredScheduledTaskLogItem);
        });

        Event::listen([CleanupHasFailed::class, UnhealthyBackupWasFound::class], LogBackupProblems::class);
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
            ->withoutOverlapping()
            ->storeOutputInDb();
    }

    /**
     * Register the checks that `health:check` runs every minute and the panel's health page shows, with the
     * thresholds of `module.admin_monitoring.health`. The debug mode, environment and cached app checks only
     * make sense in production, where the app must be optimized.
     */
    private function registerHealthChecks(): void
    {
        $productionChecks = $this->app->isProduction()
            ? [DebugModeCheck::new(), EnvironmentCheck::new(), OptimizedAppCheck::new()]
            : [];

        $databaseTableSizeCheck = DatabaseTableSizeCheck::new();

        foreach (Config::array(self::HEALTH_THRESHOLDS.'.table_max_size_mb') as $tableName => $maximumSizeInMb) {
            if (\is_string($tableName) && is_numeric($maximumSizeInMb)) {
                $databaseTableSizeCheck->table($tableName, (int) $maximumSizeInMb);
            }
        }

        Health::checks([
            DatabaseCheck::new(),
            CacheCheck::new(),
            RedisCheck::new(),
            QueueCheck::new(),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(self::SCHEDULE_HEARTBEAT_MAX_AGE_IN_MINUTES),
            HorizonCheck::new(),
            ReverbCheck::new(),
            UsedDiskSpaceCheck::new()
                ->warnWhenUsedSpaceIsAbovePercentage(Config::integer(self::HEALTH_THRESHOLDS.'.disk_warning_percentage'))
                ->failWhenUsedSpaceIsAbovePercentage(Config::integer(self::HEALTH_THRESHOLDS.'.disk_failure_percentage')),
            RedisMemoryUsageCheck::new()
                ->warnWhenAboveMb(Config::integer(self::HEALTH_THRESHOLDS.'.redis_memory_warning_mb'))
                ->failWhenAboveMb(Config::integer(self::HEALTH_THRESHOLDS.'.redis_memory_failure_mb')),
            DatabaseSizeCheck::new()->failWhenSizeAboveGb(Config::float(self::HEALTH_THRESHOLDS.'.database_size_failure_gb')),
            $databaseTableSizeCheck,
            DatabaseBackupsCheck::new()
                ->onBackupDisk('backups', Config::string('backup.backup.name'))
                ->newestBackupWithinHours(Config::integer(self::HEALTH_THRESHOLDS.'.backup_max_age_hours'))
                ->rememberResultForMinutes(Config::integer(self::HEALTH_THRESHOLDS.'.backup_check_cache_minutes')),
            ScheduledTasksCheck::new(),
            ...$productionChecks,
        ]);
    }

    /**
     * Run the health checks every minute, after their heartbeats so the schedule check reads this
     * minute's heartbeat, and sync the incidents right after them so they see this minute's results. Also
     * snapshot Horizon's metrics, look for anomalies every hour (reading the growth of the tables every minute would
     * be expensive), summarize yesterday's health checks, prune the monitoring history, the old
     * incidents and the failed queue jobs older than `FAILED_JOBS_RETENTION_HOURS`. The summary runs before the prune, so the day it reads is still whole in the 7 days of history, and
     * its rows are pruned with the rest after `HealthCheckDailySummary::RETENTION_DAYS`. The weekly digest goes out on
     * Mondays, after the summary of Sunday was made. The every-minute commands
     * are left out of the schedule monitor's log; the others keep their output in it, which the run history of the
     * task's page shows.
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

        Schedule::command(SyncMonitoringIncidentsCommand::class)
            ->everyMinute()
            ->doNotMonitor();

        Schedule::command(SnapshotCommand::class)
            ->everyFiveMinutes()
            ->storeOutputInDb();

        Schedule::command(DetectMonitoringAnomaliesCommand::class)
            ->hourlyAt(10)
            ->withoutOverlapping()
            ->storeOutputInDb();

        Schedule::command(SummarizeHealthChecksCommand::class)
            ->dailyAt('03:40')
            ->withoutOverlapping()
            ->storeOutputInDb();

        Schedule::command(SendWeeklyMonitoringDigestCommand::class)
            ->mondays()
            ->at('08:00')
            ->withoutOverlapping()
            ->storeOutputInDb();

        $event = Schedule::command('model:prune', [
            '--model' => [HealthCheckResultHistoryItem::class, MonitoredScheduledTaskLogItem::class, HealthCheckDailySummary::class, MonitoringIncident::class, MonitoringReport::class],
        ])
            ->dailyAt('03:45');

        $event->monitorName('monitoring-history-prune');

        $event->storeOutputInDb();

        $failedJobsPruneEvent = Schedule::command('queue:prune-failed', ['--hours' => self::FAILED_JOBS_RETENTION_HOURS])
            ->dailyAt('03:50');

        $failedJobsPruneEvent->monitorName('failed-jobs-prune');

        $failedJobsPruneEvent->storeOutputInDb();
    }
}
