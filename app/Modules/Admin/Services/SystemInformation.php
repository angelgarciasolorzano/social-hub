<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\SystemInformationData;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Describes what the application runs with: the state of Reverb and Horizon first, then versions, environment,
 * drivers and cached files. That state is the last stored result of their health checks, so nothing here connects to
 * a service. It only names drivers: never a host, a user, a password, a server path or a key, which is why a service
 * shows only the known message of its check (`HealthCheckTexts::knownMessage()`), never the raw error.
 *
 * @phpstan-import-type SystemInformationRow from SystemInformationData
 */
final readonly class SystemInformation
{
    private const string TEXTS = 'admin/system-info';

    /**
     * The Composer package of each version row.
     *
     * @var array<string, string>
     */
    private const array PACKAGES = [
        'laravel' => 'laravel/framework',
        'filament' => 'filament/filament',
        'livewire' => 'livewire/livewire',
        'horizon' => 'laravel/horizon',
        'laravel_health' => 'spatie/laravel-health',
        'schedule_monitor' => 'spatie/laravel-schedule-monitor',
    ];

    /**
     * The stored statuses of a run that count as a problem of the service.
     *
     * @var list<string>
     */
    private const array PROBLEM_STATUSES = ['warning', 'failed', 'crashed'];

    /**
     * The health check that watches each service, keyed by the service; the system page links each one to it.
     *
     * @var array<string, string>
     */
    public const array SERVICE_CHECKS = [
        'reverb' => 'Reverb',
        'horizon' => 'Horizon',
    ];

    /**
     * @param  array<string, string>  $packages
     */
    public function __construct(
        private HealthCheckHistory $healthCheckHistory,
        private HealthCheckTexts $healthCheckTexts,
        private array $packages = self::PACKAGES,
    ) {}

    /**
     * Every group in the order the page and the report show them, the services first.
     *
     * @return list<SystemInformationData>
     */
    public function groups(): array
    {
        return [
            $this->group('services', $this->serviceRows()),
            $this->group('versions', $this->versionRows()),
            $this->group('environment', $this->environmentRows()),
            $this->group('drivers', $this->driverRows()),
            $this->group('optimization', $this->optimizationRows()),
        ];
    }

    /**
     * How the services group stands, read from its rows: how many services there are, how many work, the names of
     * the ones with a warning or failing, and whether any was checked at all. A service whose check never ran is
     * neither working nor a problem.
     *
     * @return array{total: int, healthy: int, withProblems: list<string>, hasData: bool}
     */
    public function servicesSummary(SystemInformationData $systemInformationData): array
    {
        $healthy = 0;
        $withProblems = [];
        $hasData = false;

        foreach ($systemInformationData->rows as $row) {
            $hasData = $hasData || $row['checkedAt'] !== null;

            if ($row['tone'] === SystemInformationData::TONE_SUCCESS) {
                $healthy++;
            } elseif (\in_array($row['tone'], [SystemInformationData::TONE_WARNING, SystemInformationData::TONE_DANGER], true)) {
                $withProblems[] = $row['label'];
            }
        }

        return ['total' => \count($systemInformationData->rows), 'healthy' => $healthy, 'withProblems' => $withProblems, 'hasData' => $hasData];
    }

    /**
     * @param  list<SystemInformationRow>  $rows
     */
    private function group(string $key, array $rows): SystemInformationData
    {
        return new SystemInformationData($key, TranslatedText::of(self::TEXTS.".groups.{$key}"), $rows);
    }

    /**
     * @param  SystemInformationData::TONE_*  $tone
     * @return SystemInformationRow
     */
    private function row(string $key, string $value, string $tone = SystemInformationData::TONE_NEUTRAL, ?CarbonImmutable $checkedAt = null): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of(self::TEXTS.".rows.{$key}"),
            'value' => $value,
            'tone' => $tone,
            'checkedAt' => $checkedAt,
            'problemSince' => null,
            'message' => null,
        ];
    }

    /**
     * The text of one of the fixed values, such as "On" or "Not installed".
     */
    private function valueText(string $key): string
    {
        return TranslatedText::of(self::TEXTS.".values.{$key}");
    }

    /**
     * @return list<SystemInformationRow>
     */
    private function versionRows(): array
    {
        $rows = [$this->row('php', PHP_VERSION)];

        foreach ($this->packages as $key => $package) {
            $rows[] = $this->row($key, $this->installedVersion($package) ?? $this->valueText('not_installed'));
        }

        return $rows;
    }

    /**
     * The installed version of a Composer package without its leading "v", or null when it is not installed.
     */
    private function installedVersion(string $package): ?string
    {
        if (! InstalledVersions::isInstalled($package)) {
            return null;
        }

        $version = InstalledVersions::getPrettyVersion($package);

        return $version === null ? null : ltrim($version, 'v');
    }

    /**
     * @return list<SystemInformationRow>
     */
    private function environmentRows(): array
    {
        $debugMode = Config::boolean('app.debug');

        return [
            $this->row('environment', Config::string('app.env')),
            $this->row('debug_mode', $this->valueText($debugMode ? 'enabled' : 'disabled'), $this->productionTone(! $debugMode)),
            $this->row('timezone', Config::string('app.timezone')),
            $this->row('locale', Config::string('app.locale')),
        ];
    }

    /**
     * @return list<SystemInformationRow>
     */
    private function driverRows(): array
    {
        return [
            $this->row('database', $this->defaultDriver('database.default', 'database.connections', 'driver')),
            $this->row('cache', $this->defaultDriver('cache.default', 'cache.stores', 'driver')),
            $this->row('queue', $this->defaultDriver('queue.default', 'queue.connections', 'driver')),
            $this->row('session', Config::string('session.driver')),
            $this->row('mail', $this->defaultDriver('mail.default', 'mail.mailers', 'transport')),
            $this->row('broadcasting', $this->defaultDriver('broadcasting.default', 'broadcasting.connections', 'driver')),
        ];
    }

    /**
     * The driver of the connection a service uses by default, or "no data" when that connection is not configured.
     */
    private function defaultDriver(string $defaultKey, string $connectionsKey, string $driverKey): string
    {
        $connection = Config::get($defaultKey) ?? 'null';
        $driver = \is_string($connection) ? Config::get("{$connectionsKey}.{$connection}.{$driverKey}") : null;

        return \is_string($driver) ? $driver : $this->valueText('no_data');
    }

    /**
     * @return list<SystemInformationRow>
     */
    private function optimizationRows(): array
    {
        return [
            $this->cacheRow('config_cache', App::configurationIsCached()),
            $this->cacheRow('routes_cache', App::routesAreCached()),
            $this->cacheRow('events_cache', App::eventsAreCached()),
            $this->cacheRow('views_cache', $this->viewsAreCached()),
        ];
    }

    /**
     * @return SystemInformationRow
     */
    private function cacheRow(string $key, bool $isCached): array
    {
        return $this->row($key, $this->valueText($isCached ? 'cached' : 'not_cached'), $this->productionTone($isCached));
    }

    /**
     * Whether there are compiled views, as `php artisan about` decides it.
     */
    private function viewsAreCached(): bool
    {
        $compiledViews = glob(Config::string('view.compiled').'/*.php');

        return $compiledViews !== false && $compiledViews !== [];
    }

    /**
     * How good a setting is when it only matters in production: elsewhere, a wrong value is nothing to warn about.
     *
     * @return SystemInformationData::TONE_*
     */
    private function productionTone(bool $isRight): string
    {
        return match (true) {
            $isRight => SystemInformationData::TONE_SUCCESS,
            App::isProduction() => SystemInformationData::TONE_WARNING,
            default => SystemInformationData::TONE_NEUTRAL,
        };
    }

    /**
     * @return list<SystemInformationRow>
     */
    private function serviceRows(): array
    {
        $rows = [];

        foreach (self::SERVICE_CHECKS as $key => $checkName) {
            $rows[] = $this->serviceRow($key, $checkName);
        }

        return $rows;
    }

    /**
     * The state of a service in the last stored run of its check; a skipped run says nothing about it. While it has
     * a problem, since when and the known message of the check, if it has one.
     *
     * @return SystemInformationRow
     */
    private function serviceRow(string $key, string $checkName): array
    {
        $latestRun = $this->healthCheckHistory->latest($checkName);

        [$value, $tone] = match ($latestRun?->status) {
            'ok' => ['healthy', SystemInformationData::TONE_SUCCESS],
            'warning' => ['warning', SystemInformationData::TONE_WARNING],
            'failed', 'crashed' => ['failing', SystemInformationData::TONE_DANGER],
            default => ['no_data', SystemInformationData::TONE_NEUTRAL],
        };

        $row = $this->row($key, $this->valueText($value), $tone, $latestRun?->created_at->toImmutable());

        if (! $latestRun instanceof HealthCheckResultHistoryItem || ! \in_array($latestRun->status, self::PROBLEM_STATUSES, true)) {
            return $row;
        }

        return [
            ...$row,
            'problemSince' => $this->healthCheckHistory->streakSince($checkName, self::PROBLEM_STATUSES) ?? $latestRun->created_at->toImmutable(),
            'message' => $latestRun->notification_message === '' ? null : $this->healthCheckTexts->knownMessage($latestRun->notification_message),
        ];
    }
}
