<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The HTML of a gauge of the disk with the given value in GB, limit and projection.
 *
 * @param  array{number: int|float, text: string}|null  $limit
 * @param  array{text: string, number?: int|float|null}|null  $projection
 */
function gaugeHtml(int $value, ?array $limit = null, ?array $projection = null): string
{
    return Blade::render(
        '<x-admin::monitoring.gauge label="Disco" :current="$current" :limit="$limit" :projection="$projection" />',
        ['current' => ['number' => $value, 'text' => $value.' GB'], 'limit' => $limit, 'projection' => $projection],
    );
}

it('exposes the value, the limit and the projection to everyone, also as text', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);
    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/monitoring.components.gauge.'.$key);

    $html = gaugeHtml(60, ['number' => 80, 'text' => '80 GB'], ['number' => 70, 'text' => '70 GB en 30 días']);

    expect($html)
        ->toContain('role="meter"', 'aria-label="Disco"', 'aria-valuemin="0"', 'aria-valuemax="80"', 'aria-valuenow="60"', 'aria-valuetext="60 GB"')
        ->toContain('width: 75.0%', 'width: 87.5%')
        ->not->toContain($text('over_limit'))
        ->and(trim((string) preg_replace('/\s+/', ' ', strip_tags($html))))
        ->toBe("Disco {$text('current')} 60 GB {$text('limit')} 80 GB {$text('projection')} 70 GB en 30 días");
})->with(PreferredLocale::cases());

it('fills the bar and says so over the limit', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);
    $overLimit = translatedTextIn($preferredLocale, 'admin/monitoring.components.gauge.over_limit');

    expect(gaugeHtml(100, ['number' => 80, 'text' => '80 GB']))
        ->toContain('width: 100.0%', 'aria-valuenow="80"', "aria-valuetext=\"100 GB. {$overLimit}\"")
        ->and(strip_tags(gaugeHtml(100, ['number' => 80, 'text' => '80 GB'])))->toContain($overLimit);
})->with(PreferredLocale::cases());

it('leaves out the bar without a limit to compare with, and the parts without data', function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);

    expect(gaugeHtml(60))
        ->toContain('60 GB')
        ->not->toContain('role="meter"', 'Límite', 'Proyección')
        ->and(gaugeHtml(0, ['number' => 0, 'text' => '0 GB']))
        ->toContain('Límite')
        ->not->toContain('role="meter"', 'Por encima del límite');
});
