<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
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

it('shows an error without a connection, keeps the text and publishes on the next attempt', function (PreferredLocale $preferredLocale): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->actingAs(createUserPreferring($preferredLocale));

    $openButton = 'button[aria-label="'.translatedTextIn($preferredLocale, 'post/form.dialog.open').'"]';
    $publishButton = '[role=dialog] button[type=submit]';
    $networkError = translatedTextIn($preferredLocale, 'post/form.errors.network');

    $webpage = visit(route('home', absolute: false))
        ->click($openButton)
        ->fill('#post-content', 'A post without a connection');

    $webpage->script(<<<'JS'
        (() => {
            window.originalSend = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function () {
                setTimeout(() => this.dispatchEvent(new ProgressEvent('error')), 50);
            };
        })()
        JS);

    $webpage->click($publishButton)
        ->assertSeeIn('[role=dialog] [role=alert]', $networkError)
        ->assertValue('#post-content', 'A post without a connection')
        ->keys('#post-content', 'Escape')
        ->assertMissing('[role=dialog]')
        ->click($openButton)
        ->assertValue('#post-content', 'A post without a connection')
        ->assertDontSee($networkError);

    expect(Post::query()->count())->toBe(0);

    $webpage->script('(() => { XMLHttpRequest.prototype.send = window.originalSend; })()');

    $webpage->click($publishButton)
        ->assertMissing('[role=dialog]')
        ->assertSee('A post without a connection')
        ->assertNoJavaScriptErrors();

    expect(Post::query()->sole()->content)->toBe('A post without a connection');
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('keeps, removes and changes the image with the keyboard, and opens the new post from its notice', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    Storage::fake(config()->string('media-library.private_disk_name'));
    $testCase->actingAs(createUser());

    $directory = storage_path('framework/testing/post-dialog');
    File::ensureDirectoryExists($directory);
    File::put("{$directory}/photo.png", UploadedFile::fake()->image('photo.png', 600, 400)->getContent());
    File::put("{$directory}/notes.txt", 'This is not an image');

    $openButton = 'button[aria-label="'.translatedTextIn(PreferredLocale::ENGLISH, 'post/form.dialog.open').'"]';
    $addButton = '[role=dialog] button[aria-label="'.translatedTextIn(PreferredLocale::ENGLISH, 'post/form.image.add').'"]';
    $changeButton = '[role=dialog] button:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'post/form.image.change').'")';
    $removeButton = '[role=dialog] button:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'post/form.image.remove').'")';
    $isPreviewLoaded = 'document.querySelector("[role=dialog] img")?.naturalWidth === 600';

    $webpage = visit(route('home', absolute: false))
        ->click($openButton)
        ->fill('#post-content', 'A post with an image')
        ->attach('#post-image', "{$directory}/photo.png")
        ->assertScript($isPreviewLoaded)
        ->assertScript('document.activeElement.textContent', translatedTextIn(PreferredLocale::ENGLISH, 'post/form.image.change'))
        ->keys($changeButton, 'Escape')
        ->assertMissing('[role=dialog]')
        ->click($openButton)
        ->assertValue('#post-content', 'A post with an image')
        ->assertScript($isPreviewLoaded)
        ->keys($removeButton, 'Enter')
        ->assertVisible($addButton)
        ->assertScript('document.activeElement.getAttribute("aria-label")', translatedTextIn(PreferredLocale::ENGLISH, 'post/form.image.add'))
        ->attach('#post-image', "{$directory}/notes.txt")
        ->assertSee('notes.txt')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'post/form.validation.image_mimes'));

    expect(Post::query()->count())->toBe(0);

    $webpage->attach('#post-image', "{$directory}/photo.png")
        ->assertDontSee(translatedTextIn(PreferredLocale::ENGLISH, 'post/form.validation.image_mimes'))
        ->assertScript($isPreviewLoaded)
        ->click('[role=dialog] button[type=submit]')
        ->assertMissing('[role=dialog]')
        ->click('[data-sonner-toast] button:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'post/form.messages.view').'")')
        ->assertPathBeginsWith('/posts/')
        ->assertSee('A post with an image')
        ->assertNoJavaScriptErrors();

    $post = Post::query()->sole();

    expect($post->getMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION))->toHaveCount(1);
    $webpage->assertPathIs("/posts/{$post->id}");

    File::deleteDirectory($directory);
});
