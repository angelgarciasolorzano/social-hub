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
})->with(translationFilesIn('comment'));

it('has no empty texts and the same placeholders in both languages', function (string $file): void {
    $spanishTexts = translationFileTexts('es', $file);

    foreach (translationFileTexts('en', $file) as $key => $englishText) {
        $spanishText = $spanishTexts[$key] ?? '';

        expect(trim($englishText))->not->toBe('', "lang/en/{$file}.php: '{$key}' is empty")
            ->and(trim($spanishText))->not->toBe('', "lang/es/{$file}.php: '{$key}' is empty")
            ->and(translationPlaceholders($spanishText))
            ->toBe(translationPlaceholders($englishText), "{$file}.{$key}: the placeholders differ between en and es");
    }
})->with(translationFilesIn('comment'));

it('has the same comment catalogs in both languages', function (): void {
    $catalogNames = static function (string $locale): array {
        $paths = glob(lang_path("{$locale}/comment/*.php"));

        return array_map(basename(...), $paths === false ? [] : $paths);
    };

    expect($catalogNames('es'))->toBe($catalogNames('en'));
});

it('has a singular and a plural form in every counter', function (string $file): void {
    foreach (PreferredLocale::cases() as $preferredLocale) {
        foreach (translationFileTexts($preferredLocale->value, $file) as $key => $text) {
            if (in_array('count', translationPlaceholders($text), true)) {
                expect($text)->toMatch('/^\{1\} .+\|\[0,\*\] .+$/', "lang/{$preferredLocale->value}/{$file}.php: '{$key}' needs both forms");
            }
        }
    }
})->with(translationFilesIn('comment'));

it('keeps the limit of the validation as a placeholder in :dataset', function (PreferredLocale $preferredLocale): void {
    expect(translatedTextIn($preferredLocale, 'comment/thread.validation.content_max'))->toContain(':max');
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
