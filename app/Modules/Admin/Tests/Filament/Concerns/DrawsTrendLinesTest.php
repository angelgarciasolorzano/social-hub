<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;

/**
 * The concern's methods, through an anonymous class that uses it.
 *
 * @return array{points: Closure(list<float>): string, viewBox: Closure(): string}
 */
function trendLineDrawer(): array
{
    $drawer = new class
    {
        use DrawsTrendLines;
    };

    return [
        'points' => $drawer::trendPoints(...),
        'viewBox' => $drawer->getTrendViewBox(...),
    ];
}

it('scales the highest day to the top and the others in proportion, oldest on the left', function (): void {
    $drawer = trendLineDrawer();

    expect($drawer['points']([0.0, 2.0, 1.0]))->toBe('0,31 50,1 100,16')
        ->and($drawer['points']([1.0, 1.0, 1.0, 1.0, 1.0, 1.0, 1.0]))->toBe('0,1 16.67,1 33.33,1 50,1 66.67,1 83.33,1 100,1');
});

it('draws a flat line along the bottom when there is no data', function (): void {
    $drawer = trendLineDrawer();

    expect($drawer['points']([0.0, 0.0, 0.0]))->toBe('0,31 50,31 100,31')
        ->and($drawer['points']([0.0]))->toBe('0,31')
        ->and($drawer['points']([]))
        ->toBeEmpty();
});

it('gives the view box of the drawing area', function (): void {
    expect(trendLineDrawer()['viewBox']())->toBe('0 0 100 32');
});
