<?php

declare(strict_types=1);

use App\Modules\Announcement\Data\AnnouncementData;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\User\Enums\PreferredLocale;

/**
 * A complete admin form state, with the given fields replaced.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function announcementFormState(array $overrides = []): array
{
    return [
        'source_locale' => 'es',
        'title' => ['es' => '  Mantenimiento programado  '],
        'body' => ['es' => '<p>El sitio estará en mantenimiento.</p>'],
        'type' => 'warning',
        'category' => 'maintenance',
        'audience' => 'authenticated',
        'display' => 'dialog',
        'starts_at' => '2026-11-01 08:00:00',
        'ends_at' => '2026-11-02 08:00:00',
        'has_button' => true,
        'button_label' => ['es' => ' Ver detalles '],
        'button_url' => 'https://example.com/estado',
        ...$overrides,
    ];
}

it('builds typed data from the form state and maps it to the model columns', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState());

    expect($announcementData->toModelAttributes())->not->toHaveKey('is_dismissible')
        ->toMatchArray([
            'source_locale' => PreferredLocale::SPANISH,
            'title' => ['es' => 'Mantenimiento programado'],
            'body' => ['es' => '<p>El sitio estará en mantenimiento.</p>'],
            'type' => AnnouncementType::Warning,
            'category' => AnnouncementCategory::Maintenance,
            'audience' => AnnouncementAudience::Authenticated,
            'display' => AnnouncementDisplay::Dialog,
            'button_label' => ['es' => 'Ver detalles'],
            'button_url' => 'https://example.com/estado',
        ])
        ->and($announcementData->startsAt->toDateTimeString())->toBe('2026-11-01 08:00:00')
        ->and($announcementData->endsAt?->toDateTimeString())->toBe('2026-11-02 08:00:00');
});

it('accepts enum cases when the form was filled from an existing announcement', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState([
        'type' => AnnouncementType::Critical,
        'audience' => AnnouncementAudience::All,
        'display' => AnnouncementDisplay::Toast,
        'category' => AnnouncementCategory::Security,
    ]));

    expect($announcementData->type)->toBe(AnnouncementType::Critical)
        ->and($announcementData->category)->toBe(AnnouncementCategory::Security)
        ->and($announcementData->audience)->toBe(AnnouncementAudience::All)
        ->and($announcementData->display)->toBe(AnnouncementDisplay::Toast);
});

it('drops the button when has_button is off even if its fields keep a value', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState(['has_button' => false]));

    expect($announcementData->buttonLabel)
        ->toBeEmpty()
        ->and($announcementData->buttonUrl)->toBeNull()
        ->and($announcementData->toModelAttributes()['button_label'])->toBeNull();
});

it('treats a missing end date as an announcement without end', function (): void {
    expect(AnnouncementData::fromFormState(announcementFormState(['ends_at' => null]))->endsAt)->toBeNull();
});

it('treats a missing category as a new feature', function (): void {
    $state = announcementFormState();
    unset($state['category']);

    expect(AnnouncementData::fromFormState($state)->category)->toBe(AnnouncementCategory::Feature);
});

it('always targets everyone with a banner, whatever audience the form sent', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState([
        'display' => 'banner',
        'audience' => 'authenticated',
    ]));

    expect($announcementData->display)->toBe(AnnouncementDisplay::Banner)
        ->and($announcementData->audience)->toBe(AnnouncementAudience::All);
});

it('treats a missing display as a toast', function (): void {
    $state = announcementFormState();
    unset($state['display']);

    expect(AnnouncementData::fromFormState($state)->display)->toBe(AnnouncementDisplay::Toast);
});

it('rejects an unknown type or display, or a missing start date', function (string $field, ?string $value): void {
    expect(fn (): AnnouncementData => AnnouncementData::fromFormState(announcementFormState([$field => $value])))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'unknown type' => ['type', 'danger'],
    'missing start date' => ['starts_at', null],
    'unknown display' => ['display', 'popup'],
    'unknown category' => ['category', 'news'],
]);

it('keeps every complete translation, the original language first', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState([
        'title' => ['en' => 'Scheduled maintenance', 'es' => 'Mantenimiento programado'],
        'body' => ['en' => '<p>Tonight.</p>', 'es' => '<p>Esta noche.</p>'],
        'button_label' => ['en' => 'See details', 'es' => 'Ver detalles'],
    ]));

    expect($announcementData->title)->toBe(['es' => 'Mantenimiento programado', 'en' => 'Scheduled maintenance'])
        ->and(array_keys($announcementData->body))->toBe(['es', 'en'])
        ->and(array_keys($announcementData->buttonLabel))->toBe(['es', 'en']);
});

it('drops an empty translation and a language the application does not have', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState([
        'title' => ['es' => 'Mantenimiento programado', 'en' => '  ', 'fr' => 'Maintenance'],
        'body' => ['es' => '<p>Esta noche.</p>', 'en' => '<p></p>', 'fr' => '<p>Ce soir.</p>'],
    ]));

    expect($announcementData->title)->toBe(['es' => 'Mantenimiento programado'])
        ->and($announcementData->body)->toBe(['es' => '<p>Esta noche.</p>']);
});

it('reads an announcement written in English', function (): void {
    $announcementData = AnnouncementData::fromFormState(announcementFormState([
        'source_locale' => PreferredLocale::ENGLISH,
        'title' => ['en' => 'Scheduled maintenance'],
        'body' => ['en' => '<p>Tonight.</p>'],
    ]));

    expect($announcementData->sourceLocale)->toBe(PreferredLocale::ENGLISH)
        ->and($announcementData->title)->toBe(['en' => 'Scheduled maintenance']);
});

/**
 * A form state that breaks one of the rules of the translated texts.
 *
 * @return array<string, mixed>
 */
function invalidTranslationFormState(string $invalidCase): array
{
    return announcementFormState(match ($invalidCase) {
        'missing original title' => ['title' => ['en' => 'Scheduled maintenance'], 'body' => ['es' => '<p>Esta noche.</p>', 'en' => '<p>Tonight.</p>']],
        'missing original body' => ['body' => ['es' => '']],
        'English title without body' => ['title' => ['es' => 'Mantenimiento', 'en' => 'Maintenance']],
        'English body without title' => ['body' => ['es' => '<p>Esta noche.</p>', 'en' => '<p>Tonight.</p>']],
        default => ['source_locale' => 'fr'],
    });
}

it('rejects a missing original text, a translation with only a title or only a body, or an unknown language', function (string $invalidCase): void {
    expect(fn (): AnnouncementData => AnnouncementData::fromFormState(invalidTranslationFormState($invalidCase)))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'missing original title',
    'missing original body',
    'English title without body',
    'English body without title',
    'unknown source language',
]);
