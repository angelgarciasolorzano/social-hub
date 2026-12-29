<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('redirects guests to the login page', function (): void {
    $this->post(route('posts.store'), ['content' => 'Contenido de la publicación'])
        ->assertRedirect(route('login'));

    expect(Post::query()->count())->toBe(0);
});

it('requires the content of the post', function (): void {
    $user = createUser();

    $this->actingAs($user)
        ->post(route('posts.store'), ['content' => ''])
        ->assertSessionHasErrors('content');

    expect(Post::query()->count())->toBe(0);
});

it('creates the post for the authenticated user and flashes a success message', function (): void {
    $user = createUser();

    $testResponse = $this->actingAs($user)
        ->post(route('posts.store'), ['content' => 'Mi primera publicación']);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');

    $post = Post::query()->sole();

    $testResponse->assertInertiaFlash('action.url', route('posts.show', $post));

    expect($post->user_id)->toBe($user->id)
        ->and($post->content)->toBe('Mi primera publicación')
        ->and($post->getMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION))
        ->toBeEmpty();
});

it('stores the uploaded image in the posts_images collection', function (): void {
    Storage::fake(config()->string('media-library.private_disk_name'));

    $user = createUser();

    $testResponse = $this->actingAs($user)
        ->post(route('posts.store'), [
            'content' => 'Publicación con imagen',
            'image_file' => UploadedFile::fake()->image('photo.jpg'),
        ]);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');

    $post = Post::query()->sole();

    expect($post->getMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION))->toHaveCount(1)
        ->and($post->getFirstMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION)?->file_name)->toBe('photo.jpg');
});

it('says that the image failed but keeps the post, in the language of the person', function (PreferredLocale $preferredLocale): void {
    Storage::fake(config()->string('media-library.private_disk_name'));
    config(['media-library.max_file_size' => 1024]);

    $user = createUserPreferring($preferredLocale);

    $testResponse = $this->actingAs($user)
        ->post(route('posts.store'), [
            'content' => 'Publicación con imagen enorme',
            'image_file' => UploadedFile::fake()->image('big.jpg', 600, 600),
        ])
        ->assertRedirect()
        ->assertInertiaFlash('type', 'error')
        ->assertInertiaFlash('message', translatedTextIn($preferredLocale, 'post/form.messages.image_failed'));

    $post = Post::query()->sole();

    $testResponse->assertInertiaFlash('action.url', route('posts.show', $post));

    expect($post->user_id)->toBe($user->id)
        ->and($post->getMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION))
        ->toBeEmpty();
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('confirms the new post and offers to open it in the language of the person', function (PreferredLocale $preferredLocale): void {
    $this->actingAs(createUserPreferring($preferredLocale))
        ->post(route('posts.store'), ['content' => 'Mi primera publicación'])
        ->assertInertiaFlash('message', translatedTextIn($preferredLocale, 'post/form.messages.created'))
        ->assertInertiaFlash('action.label', translatedTextIn($preferredLocale, 'post/form.messages.view'));
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('allows 10 posts per minute and then answers 429 without saving, for each person', function (): void {
    $user = createUser();
    $bystander = createUser();

    foreach (range(1, 10) as $attempt) {
        $this->actingAs($user)->post(route('posts.store'), ['content' => 'Una publicación más'])->assertRedirect();
    }

    $this->post(route('posts.store'), ['content' => 'Una publicación más'])->assertTooManyRequests();

    expect(Post::query()->whereBelongsTo($user)->count())->toBe(10);

    $this->actingAs($bystander)->post(route('posts.store'), ['content' => 'Una publicación más'])->assertRedirect();
    $this->travel(61)->seconds();
    $this->actingAs($user)->post(route('posts.store'), ['content' => 'Una publicación más'])->assertRedirect();
});
