<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The HTML of a gauge of the disk with the given value in GB, limit, projection and warning.
 *
 * @param  array{number: int|float, text: string}|null  $limit
 * @param  array{text: string, number?: int|float|null}|null  $projection
 * @param  array{number: int|float, label: string, text: string}|null  $warning
 */
function gaugeHtml(int $value, ?array $limit = null, ?array $projection = null, ?array $warning = null): string
{
    return Blade::render(
        '<x-admin::monitoring.gauge label="Disco" :current="$current" :limit="$limit" :projection="$projection" :warning="$warning" />',
        ['current' => ['number' => $value, 'text' => $value.' GB'], 'limit' => $limit, 'projection' => $projection, 'warning' => $warning],
    );
}

/**
 * The visible text of a gauge, without its tooltip.
 */
function gaugeVisibleText(string $html): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('/<template\b.*?<\/template>/s', '', $html))));
}

it('exposes the value, the limit and the projection to everyone, also as text', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);
    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/monitoring.components.gauge.'.$key);

    $html = gaugeHtml(60, ['number' => 80, 'text' => '80 GB'], ['number' => 70, 'text' => '70 GB en 30 días']);

    expect($html)
        ->toContain('role="meter"', 'aria-label="Disco"', 'aria-valuemin="0"', 'aria-valuemax="80"', 'aria-valuenow="60"', 'aria-valuetext="60 GB"')
        ->toContain('width: 75.0%', 'width: 87.5%')
        ->not->toContain($text('over_limit'))
        ->and(gaugeVisibleText($html))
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

it('marks the warning at its percentage of the limit and also says it as text', function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);

    $html = gaugeHtml(60, ['number' => 80, 'text' => '80 GB'], warning: ['number' => 70, 'label' => 'Advertencia', 'text' => '70 GB']);

    expect($html)
        ->toContain('data-warning-mark', 'inset-inline-start: 87.5%')
        ->and(gaugeVisibleText($html))
        ->toBe('Disco Valor actual 60 GB Advertencia 70 GB Límite 80 GB');
});

it('keeps only the text of the warning without a limit to compare with', function (): void {
    expect(gaugeHtml(60, warning: ['number' => 70, 'label' => 'Advertencia', 'text' => '70 GB']))
        ->toContain('Advertencia', '70 GB')
        ->not->toContain('role="meter"', 'data-warning-mark', 'data-gauge-tooltip');
});

it('has no mark without a warning', function (): void {
    expect(gaugeHtml(60, ['number' => 80, 'text' => '80 GB']))->not->toContain('data-warning-mark');
});

it('shows the value, the warning, the limit and the projection in a tooltip over the bar', function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);

    $html = gaugeHtml(60, ['number' => 80, 'text' => '80 GB'], ['text' => 'Más de un año para llegar al límite'], ['number' => 70, 'label' => 'Advertencia', 'text' => '70 GB']);
    preg_match('/<template x-ref="details">(.*?)<\/template>/s', $html, $tooltip);

    expect($html)->toContain('data-gauge-tooltip', 'x-tooltip=')
        ->and(trim((string) preg_replace('/\s+/', ' ', strip_tags($tooltip[1] ?? ''))))
        ->toBe('Disco Valor actual: 60 GB Advertencia: 70 GB Límite: 80 GB Proyección: Más de un año para llegar al límite');
});

it('escapes the texts of the tooltip', function (): void {
    expect(gaugeHtml(60, ['number' => 80, 'text' => '<b>80 GB</b>']))
        ->toContain('&lt;b&gt;80 GB&lt;/b&gt;')
        ->not->toContain('<b>80 GB</b>');
});
