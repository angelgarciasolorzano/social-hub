<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

it('creates a post with the keyboard, keeps the text after an error and returns the focus', function (PreferredLocale $preferredLocale): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->actingAs(createUserPreferring($preferredLocale));

    $openButton = 'button[aria-label="'.translatedTextIn($preferredLocale, 'post/form.dialog.open').'"]';
    $publishButton = '[role=dialog] button[type=submit]';

    $webpage = visit(route('home', absolute: false))
        ->keys($openButton, 'Enter')
        ->assertSeeIn('[role=dialog] h2, [role=dialog] [data-slot=dialog-title]', translatedTextIn($preferredLocale, 'post/form.dialog.title'))
        ->assertSee(translatedTextIn($preferredLocale, 'post/form.dialog.description'))
        ->assertSee(translatedTextIn($preferredLocale, 'post/form.fields.image'))
        ->fill('#post-content', '  short     ')
        ->click($publishButton)
        ->assertSee(str_replace(':min', '10', translatedTextIn($preferredLocale, 'post/form.validation.content_min')))
        ->assertValue('#post-content', '  short     ');

    expect(Post::query()->count())->toBe(0);

    $webpage->fill('#post-content', 'A post written with the keyboard')
        ->click($publishButton)
        ->assertMissing('[role=dialog]')
        ->assertSee('A post written with the keyboard')
        ->assertScript('document.activeElement.matches('.json_encode($openButton, JSON_THROW_ON_ERROR).')')
        ->assertNoJavaScriptErrors();

    expect(Post::query()->sole()->content)->toBe('A post written with the keyboard');
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);
