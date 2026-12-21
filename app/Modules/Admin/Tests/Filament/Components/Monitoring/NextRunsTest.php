<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

it('says which run is the next one, and the date of each with how long until it', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);
    $nextText = translatedTextIn($preferredLocale, 'admin/monitoring.components.next_runs.next');

    $html = Blade::render('<x-admin::monitoring.next-runs :runs="$runs" />', ['runs' => [
        ['at' => '11 dic. 2026, 03:00', 'ago' => 'en 15 horas'],
        ['at' => '12 dic. 2026, 03:00', 'ago' => 'en 1 día'],
    ]]);

    expect(trim((string) preg_replace('/\s+/', ' ', strip_tags($html))))
        ->toBe($nextText.' en 15 horas 11 dic. 2026, 03:00 12 dic. 2026, 03:00 en 1 día');
})->with(PreferredLocale::cases());

it('says it is not scheduled without next runs', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    expect(Blade::render('<x-admin::monitoring.next-runs :runs="[]" />'))
        ->toContain(translatedTextIn($preferredLocale, 'admin/monitoring.components.next_runs.empty'))
        ->not->toContain('<li');
})->with(PreferredLocale::cases());
