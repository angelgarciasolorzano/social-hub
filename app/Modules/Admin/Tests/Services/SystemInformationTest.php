<?php

declare(strict_types=1);

use App\Modules\Admin\Data\SystemInformationData;
use App\Modules\Admin\Services\HealthCheckHistory;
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
 * @return array<string, array{key: string, label: string, value: string, tone: string, checkedAt: CarbonImmutable|null}>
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

function systemInformationText(string $key): string
{
    return translatedTextIn(PreferredLocale::ENGLISH, "admin/monitoring.system_info.{$key}");
}

beforeEach(function (): void {
    App::setLocale(PreferredLocale::ENGLISH->value);
});

it('gives the groups in order and in the current language', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    $labels = array_column(array_map(
        static fn (SystemInformationData $systemInformationData): array => ['key' => $systemInformationData->key, 'label' => $systemInformationData->label],
        resolve(SystemInformation::class)->groups(),
    ), 'label', 'key');

    expect(array_keys($labels))->toBe(['versions', 'environment', 'drivers', 'optimization', 'services'])
        ->and($labels['versions'])->toBe(translatedTextIn($preferredLocale, 'admin/monitoring.system_info.groups.versions'));
})->with(PreferredLocale::cases());

it('gives the installed versions', function (): void {
    $rows = systemInformationRows('versions');

    expect($rows['php']['value'])->toBe(PHP_VERSION)
        ->and($rows['laravel']['value'])->toBe(App::version())
        ->and($rows['filament']['value'])->toBe(ltrim((string) InstalledVersions::getPrettyVersion('filament/filament'), 'v'));
});

it('says a package is not installed instead of failing', function (): void {
    $systemInformation = new SystemInformation(resolve(HealthCheckHistory::class), ['horizon' => 'social-hub/missing-package']);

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
