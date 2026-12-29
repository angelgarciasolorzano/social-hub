<?php

declare(strict_types=1);

use App\Modules\User\Enums\PreferredLocale;
use Inertia\Testing\AssertableInertia as Assert;

it('has the same keys in Spanish and English', function (string $file): void {
    $englishKeys = array_keys(translationFileTexts('en', $file));
    $spanishKeys = array_keys(translationFileTexts('es', $file));

    expect(array_values(array_diff($englishKeys, $spanishKeys)))
        ->toBe([], "lang/es/{$file}.php is missing keys")
        ->and(array_values(array_diff($spanishKeys, $englishKeys)))
        ->toBe([], "lang/es/{$file}.php has keys that lang/en/{$file}.php does not");
})->with(translationFilesIn('post'));

it('has no empty texts and the same placeholders in both languages', function (string $file): void {
    $spanishTexts = translationFileTexts('es', $file);

    foreach (translationFileTexts('en', $file) as $key => $englishText) {
        $spanishText = $spanishTexts[$key] ?? '';

        expect(trim($englishText))->not->toBe('', "lang/en/{$file}.php: '{$key}' is empty")
            ->and(trim($spanishText))->not->toBe('', "lang/es/{$file}.php: '{$key}' is empty")
            ->and(translationPlaceholders($spanishText))
            ->toBe(translationPlaceholders($englishText), "{$file}.{$key}: the placeholders differ between en and es");
    }
})->with(translationFilesIn('post'));

it('has the same post catalogs in both languages', function (): void {
    $catalogNames = static function (string $locale): array {
        $paths = glob(lang_path("{$locale}/post/*.php"));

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
})->with(translationFilesIn('post'));

it('shares the texts to create a post on every page, in the language of the person', function (): void {
    $user = createUser();
    $user->update(['preferred_locale' => PreferredLocale::ENGLISH]);

    $this->actingAs($user)
        ->get(route('friendships.search'))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('translations.post/form.dialog.title', translatedTextIn(PreferredLocale::ENGLISH, 'post/form.dialog.title')));

    $user->update(['preferred_locale' => PreferredLocale::SPANISH]);

    $this->get(route('friendships.search'))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('translations.post/form.dialog.title', translatedTextIn(PreferredLocale::SPANISH, 'post/form.dialog.title')));
});
