<?php

declare(strict_types=1);

use App\Modules\Admin\Data\SystemInformationData;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\Admin\Services\SystemInformation;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;

/**
 * The rows of one group, keyed by their key.
 *
 * @return array<string, array{key: string, label: string, value: string, tone: string, checkedAt: CarbonImmutable|null, problemSince: CarbonImmutable|null, message: string|null}>
 */
function systemInformationRows(string $groupKey, ?SystemInformation $systemInformation = null): array
{
    foreach (($systemInformation ?? resolve(SystemInformation::class))->groups() as $systemInformationData) {
        if ($systemInformationData->key === $groupKey) {
            return array_column($systemInformationData->rows, null, 'key');
        }
    }

    return [];
}

/**
 * The services group, the first one.
 */
function systemInformationServices(): SystemInformationData
{
    return resolve(SystemInformation::class)->groups()[0];
}

function systemInformationText(string $key): string
{
    return translatedTextIn(PreferredLocale::ENGLISH, "admin/system-info.{$key}");
}

beforeEach(function (): void {
    App::setLocale(PreferredLocale::ENGLISH->value);
});

it('gives the services first and then the other groups, in the current language', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    $labels = array_column(array_map(
        static fn (SystemInformationData $systemInformationData): array => ['key' => $systemInformationData->key, 'label' => $systemInformationData->label],
        resolve(SystemInformation::class)->groups(),
    ), 'label', 'key');

    expect(array_keys($labels))->toBe(['services', 'versions', 'environment', 'drivers', 'optimization'])
        ->and($labels['versions'])->toBe(translatedTextIn($preferredLocale, 'admin/system-info.groups.versions'));
})->with(PreferredLocale::cases());

it('gives the installed versions', function (): void {
    $rows = systemInformationRows('versions');

    expect($rows['php']['value'])->toBe(PHP_VERSION)
        ->and($rows['laravel']['value'])->toBe(App::version())
        ->and($rows['filament']['value'])->toBe(ltrim((string) InstalledVersions::getPrettyVersion('filament/filament'), 'v'));
});

it('says a package is not installed instead of failing', function (): void {
    $systemInformation = new SystemInformation(resolve(HealthCheckHistory::class), resolve(HealthCheckTexts::class), ['horizon' => 'social-hub/missing-package']);

    expect(systemInformationRows('versions', $systemInformation)['horizon']['value'])->toBe(systemInformationText('values.not_installed'));
});

it('names the driver of each default connection, not the connection', function (): void {
    config([
        'mail.default' => 'notices',
        'mail.mailers.notices.transport' => 'smtp',
        'queue.default' => 'redis',
        'session.driver' => 'file',
        'broadcasting.default' => null,
    ]);

    $values = array_column(systemInformationRows('drivers'), 'value', 'key');

    expect($values)->toMatchArray([
        'database' => config('database.connections.'.config('database.default').'.driver'),
        'mail' => 'smtp',
        'queue' => 'redis',
        'session' => 'file',
        'broadcasting' => 'null',
    ]);
});

it('has no data for a driver whose connection is not configured', function (): void {
    config(['cache.default' => 'missing']);

    expect(systemInformationRows('drivers')['cache']['value'])->toBe(systemInformationText('values.no_data'));
});

it('warns about debug mode only in production', function (string $environment, string $tone): void {
    config(['app.debug' => true]);
    App::detectEnvironment(static fn (): string => $environment);

    $row = systemInformationRows('environment')['debug_mode'];

    expect($row['value'])->toBe(systemInformationText('values.enabled'))
        ->and($row['tone'])->toBe($tone);
})->with([
    'production' => ['production', SystemInformationData::TONE_WARNING],
    'local' => ['local', SystemInformationData::TONE_NEUTRAL],
]);

it('tells whether there are compiled views', function (): void {
    $directory = storage_path('framework/testing/system-information-'.uniqid());
    File::ensureDirectoryExists($directory);
    config(['view.compiled' => $directory]);

    $withoutViews = systemInformationRows('optimization')['views_cache']['value'];
    File::put($directory.'/compiled.php', '');
    $withViews = systemInformationRows('optimization')['views_cache']['value'];
    File::deleteDirectory($directory);

    expect($withoutViews)->toBe(systemInformationText('values.not_cached'))
        ->and($withViews)->toBe(systemInformationText('values.cached'));
});

it('reads the state of a service from the last stored run of its check', function (string $status, string $value, string $tone): void {
    storeHealthHistoryRun('Reverb', 'ok', [], '2026-12-14 11:00:00');
    storeHealthHistoryRun('Reverb', $status, [], '2026-12-14 12:00:00');

    $row = systemInformationRows('services')['reverb'];

    expect($row['value'])->toBe(systemInformationText("values.{$value}"))
        ->and($row['tone'])->toBe($tone)
        ->and($row['checkedAt']?->toDateTimeString())->toBe('2026-12-14 12:00:00');
})->with([
    'ok' => ['ok', 'healthy', SystemInformationData::TONE_SUCCESS],
    'warning' => ['warning', 'warning', SystemInformationData::TONE_WARNING],
    'failed' => ['failed', 'failing', SystemInformationData::TONE_DANGER],
    'crashed' => ['crashed', 'failing', SystemInformationData::TONE_DANGER],
    'skipped' => ['skipped', 'no_data', SystemInformationData::TONE_NEUTRAL],
]);

it('tells since when a service has a problem and only the known message of its check', function (): void {
    storeHealthHistoryRun('Horizon', 'ok', [], '2026-12-14 10:00:00');
    storeHealthHistoryRun('Horizon', 'warning', [], '2026-12-14 11:00:00');
    storeHealthHistoryRun('Horizon', 'failed', [], '2026-12-14 12:00:00', 'Horizon is not running.');
    storeHealthHistoryRun('Reverb', 'crashed', [], '2026-12-14 12:00:00', 'Connection refused (Connection: reverb, Host: secret-reverb-host, Port: 8080)');

    $rows = systemInformationRows('services');

    expect($rows['horizon']['problemSince']?->toDateTimeString())->toBe('2026-12-14 11:00:00')
        ->and($rows['horizon']['message'])->toBe(translatedTextIn(PreferredLocale::ENGLISH, 'admin/health.messages.horizon_is_not_running'))
        ->and($rows['horizon']['checkedAt']?->toDateTimeString())->toBe('2026-12-14 12:00:00')
        ->and($rows['reverb']['problemSince']?->toDateTimeString())->toBe('2026-12-14 12:00:00')
        ->and($rows['reverb']['message'])->toBeNull()
        ->and(json_encode($rows, JSON_THROW_ON_ERROR))->not->toContain('secret-reverb-host');
});

it('dates the problem from the last run when its streak has no start of its own', function (): void {
    storeHealthHistoryRun('Horizon', 'ok', [], '2026-12-14 12:00:00');
    storeHealthHistoryRun('Horizon', 'failed', [], '2026-12-14 12:00:00');

    expect(systemInformationRows('services')['horizon']['problemSince']?->toDateTimeString())->toBe('2026-12-14 12:00:00');
});

it('leaves the problem details empty for a working service and for every other row', function (): void {
    storeHealthHistoryRun('Reverb', 'failed', [], '2026-12-14 11:00:00', 'Horizon is not running.');
    storeHealthHistoryRun('Reverb', 'ok', [], '2026-12-14 12:00:00', 'Horizon is not running.');

    $reverb = systemInformationRows('services')['reverb'];
    $phpRow = systemInformationRows('versions')['php'];

    expect([$reverb['problemSince'], $reverb['message'], $phpRow['problemSince'], $phpRow['message']])->each->toBeNull();
});

it('sums up the services: how many work, which have problems and whether any was checked', function (string $reverbStatus, ?string $horizonStatus, int $healthy, array $withProblems, bool $hasData): void {
    storeHealthHistoryRun('Reverb', $reverbStatus, [], '2026-12-14 12:00:00');

    if ($horizonStatus !== null) {
        storeHealthHistoryRun('Horizon', $horizonStatus, [], '2026-12-14 12:00:00');
    }

    $summary = resolve(SystemInformation::class)->servicesSummary(systemInformationServices());
    /** @var list<string> $withProblems */
    expect($summary)->toBe([
        'total' => 2,
        'healthy' => $healthy,
        'withProblems' => array_map(static fn (string $key): string => systemInformationText("rows.{$key}"), $withProblems),
        'hasData' => $hasData,
    ]);
})->with([
    'both working' => ['ok', 'ok', 2, [], true],
    'one failing' => ['failed', 'ok', 1, ['reverb'], true],
    'one crashed and one warning' => ['crashed', 'warning', 0, ['reverb', 'horizon'], true],
    'one never checked' => ['ok', null, 1, [], true],
    'only skipped runs' => ['skipped', 'skipped', 0, [], true],
]);

it('sums up no data when no service was checked', function (): void {
    expect(resolve(SystemInformation::class)->servicesSummary(systemInformationServices()))
        ->toBe(['total' => 2, 'healthy' => 0, 'withProblems' => [], 'hasData' => false]);
});

it('has no data for a service whose check never ran', function (string $service): void {
    $row = systemInformationRows('services')[$service];

    expect($row['value'])->toBe(systemInformationText('values.no_data'))
        ->and($row['checkedAt'])->toBeNull();
})->with(['reverb', 'horizon']);

it('never includes hosts, users, passwords, server paths or keys', function (): void {
    $secrets = [
        'app.key' => 'base64:secret-app-key',
        'mail.mailers.smtp.host' => 'secret-mail-host',
        'mail.mailers.smtp.username' => 'secret-mail-user',
        'mail.mailers.smtp.password' => 'secret-mail-password',
        'database.redis.default.host' => 'secret-redis-host',
        'broadcasting.connections.reverb.secret' => 'secret-reverb-secret',
    ];
    config([...$secrets, 'mail.default' => 'smtp', 'broadcasting.default' => 'reverb']);
    $connection = 'database.connections.'.Config::string('database.default');

    $content = json_encode(resolve(SystemInformation::class)->groups(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    expect($content)->not->toContain('secret-')
        ->not->toContain(Config::string("{$connection}.host"))
        ->not->toContain(Config::string("{$connection}.database"))
        ->not->toContain(base_path());
});
