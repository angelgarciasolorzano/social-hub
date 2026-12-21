<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

/**
 * The HTML of the strip with a finished, a failed and another finished run, all with the given link.
 */
function runStripHtml(?string $url = null): string
{
    $finished = ['label' => 'Terminada', 'icon' => Heroicon::CheckCircle, 'tone' => 'success'];
    $failed = ['label' => 'Fallida', 'icon' => Heroicon::XCircle, 'tone' => 'danger'];

    return Blade::render('<x-admin::monitoring.run-strip :runs="$runs" />', ['runs' => [
        ['date' => '8 dic. 2026, 03:00', 'result' => $finished, 'url' => $url],
        ['date' => '9 dic. 2026, 03:00', 'result' => $failed, 'url' => $url],
        ['date' => '10 dic. 2026, 03:00', 'result' => $finished, 'url' => $url],
    ]]);
}

it('says the date and the result of every run in order, then counts each result in use', function (): void {
    expect(preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('/<template.*?<\/template>/s', '', runStripHtml()))))
        ->toContain('8 dic. 2026, 03:00: Terminada 9 dic. 2026, 03:00: Fallida 10 dic. 2026, 03:00: Terminada 8 dic. 2026, 03:00 10 dic. 2026, 03:00 Terminada: 2 Fallida: 1')
        ->and(substr_count(runStripHtml(), '<svg'))->toBe(5);
});

it('shows the details of a mark when pointing at it, also to a screen reader, as escaped text', function (): void {
    $html = Blade::render('<x-admin::monitoring.run-strip :runs="$runs" />', ['runs' => [[
        'date' => '9 dic. 2026, 03:00',
        'result' => ['label' => 'Fallida', 'icon' => Heroicon::XCircle, 'tone' => 'danger'],
        'details' => ['Tardó 4 s.', '<script>alert(1)</script>'],
    ]]]);

    expect($html)
        ->toContain('x-tooltip=', '9 dic. 2026, 03:00: Fallida Tardó 4 s. &lt;script&gt;')
        ->not->toContain('<script>')
        ->and(substr_count($html, 'Tardó 4 s.'))->toBe(2);
});

it('turns the marks into links with an accessible name when they have an address', function (): void {
    expect(runStripHtml('https://social-hub.test/admin/incidents/1'))
        ->toContain('href="https://social-hub.test/admin/incidents/1"', 'aria-label="9 dic. 2026, 03:00: Fallida"')
        ->and(runStripHtml())->not->toContain('<a');
});

it('shows a message without runs', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    expect(Blade::render('<x-admin::monitoring.run-strip :runs="[]" />'))
        ->toContain(translatedTextIn($preferredLocale, 'admin/monitoring.components.run_strip.empty'))
        ->not->toContain('<li');
})->with(PreferredLocale::cases());
