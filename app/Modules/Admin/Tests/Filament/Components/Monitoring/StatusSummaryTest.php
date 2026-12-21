<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The HTML of the summary with the given number of failed, late and finished elements, in that order.
 */
function statusSummaryHtml(int $failed, int $late, int $finished): string
{
    return Blade::render('<x-admin::monitoring.status-summary :statuses="$statuses" />', ['statuses' => [
        ['key' => 'failed', 'label' => 'Fallida', 'count' => $failed, 'icon' => Heroicon::OutlinedXCircle, 'tone' => 'danger'],
        ['key' => 'late', 'label' => 'Atrasada', 'count' => $late, 'icon' => Heroicon::OutlinedClock, 'tone' => 'warning'],
        ['key' => 'finished', 'label' => 'Terminada', 'count' => $finished, 'icon' => Heroicon::OutlinedCheckCircle, 'tone' => 'success'],
    ]]);
}

it('shows the icon, the number and the name of every status, in the given order', function (): void {
    $html = statusSummaryHtml(failed: 2, late: 1, finished: 10);

    expect(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain('2 Fallida 1 Atrasada 10 Terminada')
        ->and(substr_count($html, '<svg'))->toBe(3);
});

it('gives each status with elements its share of the bar and names the others together', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    $html = statusSummaryHtml(failed: 0, late: 7, finished: 0);

    expect($html)
        ->toContain('flex: 7 1 0%', 'data-status="late"')
        ->not->toContain('flex: 0', 'data-status="failed"')
        ->and(strip_tags($html))->toContain(str_replace(':statuses', 'Fallida, Terminada', translatedTextIn($preferredLocale, 'admin/monitoring.components.status_summary.without_elements')));
})->with(PreferredLocale::cases());

it('shows a message instead of a row of zeros when there is nothing to count', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);
    $emptyText = translatedTextIn($preferredLocale, 'admin/monitoring.components.status_summary.empty');

    expect(statusSummaryHtml(failed: 0, late: 0, finished: 0))
        ->toContain($emptyText)
        ->not->toContain('<li')
        ->and(Blade::render('<x-admin::monitoring.status-summary :statuses="[]" />'))->toContain($emptyText);
})->with(PreferredLocale::cases());

it('writes the number in the language of the panel', function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);

    expect(statusSummaryHtml(failed: 0, late: 0, finished: 12_345))->toContain('12.345');
});
