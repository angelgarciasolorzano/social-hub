<?php

declare(strict_types=1);

use Filament\Support\Icons\Heroicon;

/**
 * The HTML of the indicator card for an indicator without a link, a trend line or an action, with the given changes.
 *
 * @param  array<string, mixed>  $changes
 */
function indicatorCardHtml(array $changes = []): string
{
    return view('admin::filament.widgets.partials.indicator-card', [
        'indicator' => [
            'key' => 'next_task',
            'label' => 'Tareas monitoreadas',
            'icon' => Heroicon::OutlinedClock,
            'value' => '13',
            'caption' => 'Registradas en el programador',
            'url' => null,
            'trend' => null,
            'trendPoints' => null,
            'footer' => ['text' => 'Todas al día', 'tone' => 'success', 'icon' => null],
            'actionLabel' => null,
            ...$changes,
        ],
        'trendViewBox' => '0 0 100 32',
        'trendLabel' => 'Tendencia',
    ])->render();
}

it('shows every text whole, without cutting it', function (): void {
    expect(indicatorCardHtml(['value' => 'en 3 minutos']))
        ->toContain('Tareas monitoreadas', 'Registradas en el programador', 'en 3 minutos', 'Todas al día')
        ->not->toContain('truncate');
});

it('uses a smaller size for a long value than for a number', function (string $value, string $expectedSize, string $otherSize): void {
    expect(indicatorCardHtml(['value' => $value]))
        ->toContain($expectedSize)
        ->not->toContain($otherSize);
})->with([
    'a number' => ['12.345', 'text-3xl', 'text-xl'],
    'a relative time' => ['en 3 minutos', 'text-xl', 'text-3xl'],
]);

it('breaks a value without spaces instead of letting it overflow the card', function (): void {
    expect(indicatorCardHtml(['value' => str_repeat('9', 60)]))
        ->toMatch('/<p\s+class="[^"]*min-w-0[^"]*wrap-anywhere[^"]*"\s*>\s*9{60}/');
});

it('links the whole card only when the indicator has a URL', function (): void {
    expect(indicatorCardHtml(['url' => '/admin/queue', 'actionLabel' => 'Ver la cola']))
        ->toContain('href="/admin/queue"', 'Ver la cola')
        ->and(indicatorCardHtml())->not->toContain('<a', 'href=');
});

it('draws the trend line only when the indicator has one', function (): void {
    expect(indicatorCardHtml(['trendPoints' => '0,31 100,1']))
        ->toContain('points="0,31 100,1"', 'aria-label="Tendencia"')
        ->and(indicatorCardHtml())->not->toContain('<polyline');
});
