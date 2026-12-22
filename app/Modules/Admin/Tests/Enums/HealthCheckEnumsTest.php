<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Providers\AdminServiceProvider;
use App\Modules\User\Enums\PreferredLocale;
use Spatie\Health\Checks\Check;
use Spatie\Health\Enums\Status;
use Spatie\Health\Facades\Health;

it('names every status and area in the current language', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);

    foreach (['statuses' => HealthCheckStatus::cases(), 'areas' => HealthCheckArea::cases()] as $group => $cases) {
        foreach ($cases as $case) {
            expect($case->label())->toBe(translatedTextIn($preferredLocale, "admin/health.{$group}.{$case->value}"));
        }
    }
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('knows every status the package stores', function (): void {
    foreach (array_keys(Status::toArray()) as $storedStatus) {
        expect(HealthCheckStatus::fromStored((string) $storedStatus)->value)->toBe($storedStatus);
    }
});

it('reads an unknown or missing status as no data', function (?string $storedStatus): void {
    expect(HealthCheckStatus::fromStored($storedStatus))->toBe(HealthCheckStatus::NoData);
})->with(['unknown' => ['exploded'], 'empty' => [''], 'missing' => [null]]);

it('gives each status an icon of its own', function (): void {
    $iconNames = array_map(static fn (HealthCheckStatus $healthCheckStatus): string => $healthCheckStatus->icon()->value, HealthCheckStatus::cases());

    expect(array_unique($iconNames))->toHaveSameSize(HealthCheckStatus::cases());
});

it('puts the statuses that need attention above the others, the warning last', function (): void {
    $statuses = HealthCheckStatus::cases();
    usort($statuses, static fn (HealthCheckStatus $first, HealthCheckStatus $second): int => $second->severity() <=> $first->severity());

    expect(array_values(array_filter($statuses, static fn (HealthCheckStatus $healthCheckStatus): bool => $healthCheckStatus->needsAttention())))
        ->toBe([HealthCheckStatus::Crashed, HealthCheckStatus::Failed, HealthCheckStatus::Warning])
        ->toBe(\array_slice($statuses, 0, 3));
});

it('names every check registered in production in exactly one area', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    Health::clearChecks();
    new ReflectionMethod(AdminServiceProvider::class, 'registerHealthChecks')->invoke(new AdminServiceProvider(app()));

    $registeredCheckNames = Health::registeredChecks()->map(fn (Check $check): string => $check->getName())->all();
    $areaCheckNames = array_merge(...array_map(static fn (HealthCheckArea $healthCheckArea): array => $healthCheckArea->checkNames(), HealthCheckArea::cases()));

    expect($areaCheckNames)->toEqualCanonicalizing($registeredCheckNames);
});

it('finds the area of a check and leaves an unknown one in the application', function (string $checkName, HealthCheckArea $healthCheckArea): void {
    expect(HealthCheckArea::forCheck($checkName))->toBe($healthCheckArea);
})->with([
    'disk' => ['UsedDiskSpace', HealthCheckArea::Storage],
    'queue' => ['Queue', HealthCheckArea::Processes],
    'backups' => ['Backups', HealthCheckArea::Backups],
    'debug mode' => ['DebugMode', HealthCheckArea::Application],
    'unknown' => ['CustomCheck', HealthCheckArea::Application],
]);
