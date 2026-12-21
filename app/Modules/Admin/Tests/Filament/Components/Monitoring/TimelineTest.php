<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

it('shows the entries in order, each with only the parts it has', function (): void {
    $html = Blade::render('<x-admin::monitoring.timeline :entries="$entries" />', ['entries' => [
        [
            'icon' => Heroicon::OutlinedXCircle,
            'tone' => 'danger',
            'title' => 'Fallida',
            'date' => '10 dic. 2026, 03:00',
            'badge' => ['label' => 'Manual', 'icon' => 'heroicon-m-hand-raised'],
            'facts' => ['Duración' => '2 s'],
            'detail' => ['label' => 'Error', 'text' => '<b>Disco lleno</b>'],
        ],
        ['icon' => Heroicon::OutlinedCheckCircle, 'tone' => 'success', 'title' => 'Terminada', 'date' => '9 dic. 2026, 03:00'],
    ]]);

    expect(trim((string) preg_replace('/\s+/', ' ', strip_tags($html))))
        ->toBe('Fallida Manual 10 dic. 2026, 03:00 Duración 2 s Error &lt;b&gt;Disco lleno&lt;/b&gt; Terminada 9 dic. 2026, 03:00')
        ->and(substr_count($html, '<dl'))->toBe(1);
});

it('says nothing has happened without entries, or the text it is given', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    expect(Blade::render('<x-admin::monitoring.timeline :entries="[]" />'))
        ->toContain(translatedTextIn($preferredLocale, 'admin/monitoring.components.timeline.empty'))
        ->not->toContain('<li')
        ->and(Blade::render('<x-admin::monitoring.timeline :entries="[]" empty="Otro texto" />'))->toContain('Otro texto');
})->with(PreferredLocale::cases());
