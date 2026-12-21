<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;

beforeEach(function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);
});

/**
 * The HTML of the header of a failed element with the given problem and, inside the tag, the given slots.
 *
 * @param  array{title: string, since: string|null, detail: string|null, link: array{label: string, url: string}|null}|null  $problem
 */
function statusHeaderHtml(?array $problem, string $slots = ''): string
{
    return Blade::render(
        '<x-admin::monitoring.status-header :icon="$icon" :status="$status" description="Borra lo viejo." :problem="$problem">'.$slots.'</x-admin::monitoring.status-header>',
        [
            'icon' => Heroicon::OutlinedTrash,
            'status' => ['label' => 'Fallida', 'icon' => Heroicon::XCircle, 'tone' => 'danger'],
            'problem' => $problem,
        ],
    );
}

it('shows the active problem with its time, its message and its link', function (): void {
    $html = statusHeaderHtml([
        'title' => 'La última ejecución falló',
        'since' => 'hace 2 horas',
        'detail' => 'El disco no responde',
        'link' => ['label' => 'Abrir incidente', 'url' => 'https://social-hub.test/admin/incidents/1'],
    ]);

    expect(preg_replace('/\s+/', ' ', strip_tags($html)))
        ->toContain('La última ejecución falló Desde hace 2 horas El disco no responde Abrir incidente')
        ->and($html)->toContain('aria-label="Problema activo"', 'href="https://social-hub.test/admin/incidents/1"');
});

it('leaves no gap without a problem, and leaves out the parts a problem does not have', function (): void {
    expect(statusHeaderHtml(null))->not->toContain('Problema activo')
        ->and(statusHeaderHtml(['title' => 'No se ejecutó a su hora', 'since' => null, 'detail' => null, 'link' => null]))
        ->toContain('No se ejecutó a su hora')
        ->not->toContain('Desde')
        ->not->toContain('href=');
});

it('tells the status with a text and an icon of its own', function (): void {
    $html = statusHeaderHtml(null);

    expect(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain('Fallida Borra lo viejo.')
        ->and(substr_count($html, '<svg'))->toBe(2);
});

it('shows the action once, with or without a problem', function (): void {
    $slots = '<x-slot:action><button>Ejecutar ahora</button></x-slot:action>';

    expect(substr_count(statusHeaderHtml(null, $slots), 'Ejecutar ahora'))->toBe(1)
        ->and(substr_count(statusHeaderHtml(['title' => 'Falló', 'since' => null, 'detail' => null, 'link' => null], $slots), 'Ejecutar ahora'))->toBe(1);
});

it('keeps the lines of a long message', function (): void {
    expect(substr_count(statusHeaderHtml(['title' => 'Falló', 'since' => null, 'detail' => "Primera línea\nSegunda línea\n", 'link' => null]), '<span class="block">'))->toBe(2);
});

it('escapes the HTML of an error message', function (): void {
    expect(statusHeaderHtml(['title' => 'Falló', 'since' => null, 'detail' => '<script>alert(1)</script>', 'link' => null]))
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>');
});
