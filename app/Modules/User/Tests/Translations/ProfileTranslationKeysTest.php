<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;

it('has the same keys in Spanish and English', function (string $file): void {
    $englishKeys = array_keys(translationFileTexts('en', $file));
    $spanishKeys = array_keys(translationFileTexts('es', $file));

    expect(array_values(array_diff($englishKeys, $spanishKeys)))
        ->toBe([], "lang/es/{$file}.php is missing keys")
        ->and(array_values(array_diff($spanishKeys, $englishKeys)))
        ->toBe([], "lang/es/{$file}.php has keys that lang/en/{$file}.php does not");
})->with(translationFilesIn('profile'));

it('has no empty texts and the same placeholders in both languages', function (string $file): void {
    $spanishTexts = translationFileTexts('es', $file);

    foreach (translationFileTexts('en', $file) as $key => $englishText) {
        $spanishText = $spanishTexts[$key] ?? '';

        expect(trim($englishText))->not->toBe('', "lang/en/{$file}.php: '{$key}' is empty")
            ->and(trim($spanishText))->not->toBe('', "lang/es/{$file}.php: '{$key}' is empty")
            ->and(translationPlaceholders($spanishText))
            ->toBe(translationPlaceholders($englishText), "{$file}.{$key}: the placeholders differ between en and es");
    }
})->with(translationFilesIn('profile'));

it('has the same profile catalogs in both languages', function (): void {
    $catalogNames = static function (string $locale): array {
        $paths = glob(lang_path("{$locale}/profile/*.php"));

        return array_map(basename(...), $paths === false ? [] : $paths);
    };

    expect($catalogNames('es'))->toBe($catalogNames('en'));
});

it('uses the approved texts for the hidden content of a profile', function (): void {
    $texts = translationFileTexts('es', 'profile/page');

    expect($texts['hidden.title'])->toBe('El contenido de esta cuenta está oculto')
        ->and($texts['hidden.no_relationship'])->toBe('Solo sus amigos pueden ver sus publicaciones.')
        ->and($texts['hidden.request_sent'])->toBe('Podrás ver sus publicaciones cuando acepte tu solicitud.')
        ->and($texts['hidden.request_received'])->toBe('Acepta su solicitud para ver sus publicaciones.');
});

it('does not hint at a suspension when the posts of a friend are not available in :dataset', function (PreferredLocale $preferredLocale): void {
    expect(mb_strtolower(translatedTextIn($preferredLocale, 'profile/page.hidden.unavailable')))
        ->not->toMatch('/susp|bloque|block|sanci|ban|inactiv|desactiv|disabled|cuenta|account/');
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
