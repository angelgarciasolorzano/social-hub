<?php

declare(strict_types=1);

use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\User\Enums\PreferredLocale;
use Inertia\Testing\AssertableInertia as Assert;

it('has the same keys in Spanish and English', function (string $file): void {
    $englishKeys = array_keys(translationFileTexts('en', $file));
    $spanishKeys = array_keys(translationFileTexts('es', $file));

    expect(array_values(array_diff($englishKeys, $spanishKeys)))
        ->toBe([], "lang/es/{$file}.php is missing keys")
        ->and(array_values(array_diff($spanishKeys, $englishKeys)))
        ->toBe([], "lang/es/{$file}.php has keys that lang/en/{$file}.php does not");
})->with(translationFilesIn('announcement'));

it('has no empty texts and the same placeholders in both languages', function (string $file): void {
    $spanishTexts = translationFileTexts('es', $file);

    foreach (translationFileTexts('en', $file) as $key => $englishText) {
        $spanishText = $spanishTexts[$key] ?? '';

        expect(trim($englishText))->not->toBe('', "lang/en/{$file}.php: '{$key}' is empty")
            ->and(trim($spanishText))->not->toBe('', "lang/es/{$file}.php: '{$key}' is empty")
            ->and(translationPlaceholders($spanishText))
            ->toBe(translationPlaceholders($englishText), "{$file}.{$key}: the placeholders differ between en and es");
    }
})->with(translationFilesIn('announcement'));

it('names every announcement category and type in :dataset', function (PreferredLocale $preferredLocale): void {
    $texts = translationFileTexts($preferredLocale->value, 'announcement/system');

    foreach (AnnouncementCategory::cases() as $announcementCategory) {
        expect($texts)->toHaveKey('categories.'.$announcementCategory->value);
    }

    foreach (AnnouncementType::cases() as $announcementType) {
        expect($texts)->toHaveKey('types.'.$announcementType->value);
    }
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('shares the announcement texts on every page in the visitor language', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->has('translations.announcement/system.close_all'));

    $this->actingAs(createUserPreferring(PreferredLocale::SPANISH))
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('translations.announcement/system.close_all', 'Cerrar todos'));
});
