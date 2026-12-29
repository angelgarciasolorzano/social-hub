<?php

declare(strict_types=1);

use App\Modules\Post\Requests\PostRequest;
use App\Modules\User\Enums\PreferredLocale;
use App\Support\Translation\TranslatedText;
use Illuminate\Http\UploadedFile;
use SanderMuller\FluentValidation\Testing\FluentRulesTester;

it('is unauthorized for guests', function (): void {
    FluentRulesTester::for(PostRequest::class)
        ->with(['content' => 'Contenido de la publicación'])
        ->assertUnauthorized();
});

it('passes with valid content and no image', function (): void {
    FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with(['content' => 'Contenido de la publicación'])
        ->passes();
});

it('requires the content with a custom message', function (): void {
    $fluentRulesTester = FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with(['content' => ''])
        ->failsOnly('content', 'required');

    expect($fluentRulesTester->errors()->first('content'))->toBe(TranslatedText::of('post/form.validation.content_required'));
});

it('rejects content shorter than 10 characters with a custom message', function (): void {
    $fluentRulesTester = FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with(['content' => 'corto'])
        ->failsOnly('content', 'min');

    expect($fluentRulesTester->errors()->first('content'))->toBe(TranslatedText::of('post/form.validation.content_min', ['min' => 10]));
});

it('accepts png, jpg and webp images', function (string $fileName): void {
    FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with([
            'content' => 'Contenido de la publicación',
            'image_file' => UploadedFile::fake()->image($fileName),
        ])
        ->passes();
})->with(['photo.png', 'photo.jpg', 'photo.webp']);

it('rejects files that are not png, jpg or webp images', function (): void {
    $fluentRulesTester = FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with([
            'content' => 'Contenido de la publicación',
            'image_file' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
        ])
        ->failsOnly('image_file', 'mimes');

    expect($fluentRulesTester->errors()->first('image_file'))->toBe(TranslatedText::of('post/form.validation.image_mimes'));
});

it('rejects images larger than 5MB with a custom message', function (): void {
    $fluentRulesTester = FluentRulesTester::for(PostRequest::class)
        ->actingAs(createUser())
        ->with([
            'content' => 'Contenido de la publicación',
            'image_file' => UploadedFile::fake()->image('photo.jpg')->size(5121),
        ])
        ->failsOnly('image_file', 'max');

    expect($fluentRulesTester->errors()->first('image_file'))->toBe(TranslatedText::of('post/form.validation.image_max'));
});

it('explains why a post is rejected in the language of the person', function (Closure $input, string $field, string $messageKey, PreferredLocale $preferredLocale): void {
    /** @var array<string, mixed> $data */
    $data = $input();
    $message = str_replace(':min', '10', translatedTextIn($preferredLocale, $messageKey));

    $this->actingAs(createUserPreferring($preferredLocale))
        ->post(route('posts.store'), $data)
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'without text' => [fn (): array => ['content' => ''], 'content', 'post/form.validation.content_required'],
    'too short' => [fn (): array => ['content' => 'corto'], 'content', 'post/form.validation.content_min'],
    'another type of file' => [
        fn (): array => ['content' => 'Contenido de la publicación', 'image_file' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf')],
        'image_file',
        'post/form.validation.image_mimes',
    ],
    'an image that is too big' => [
        fn (): array => ['content' => 'Contenido de la publicación', 'image_file' => UploadedFile::fake()->image('photo.jpg')->size(5121)],
        'image_file',
        'post/form.validation.image_max',
    ],
])->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
