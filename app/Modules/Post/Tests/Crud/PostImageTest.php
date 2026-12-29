<?php

declare(strict_types=1);

use App\Modules\Friendship\Models\Friendship;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Create a post with an image on the fake private disk.
 */
function createPostWithImage(?User $author = null): Post
{
    $post = createPost($author);
    $post->addMedia(UploadedFile::fake()->image('photo.jpg'))->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);

    return $post->refresh();
}

beforeEach(function (): void {
    Storage::fake(config()->string('media-library.private_disk_name'));
});

it('sends the image to the author and to a friend', function (bool $isAuthor): void {
    $post = createPostWithImage();
    $viewer = $isAuthor ? User::query()->findOrFail($post->user_id) : createViewerOf($post);
    $image = $post->getFirstMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION);

    $testResponse = $this->actingAs($viewer)->get(route('posts.image', $post))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($testResponse->streamedContent())->toBe(file_get_contents((string) $image?->getPath()));
})->with(['the author' => true, 'a friend' => false]);

it('answers a stranger like a post that does not exist', function (): void {
    $this->actingAs(createUser())->get(route('posts.image', createPostWithImage()))->assertNotFound();
});

it('stops sending the image to someone who is no longer a friend', function (): void {
    $post = createPostWithImage();
    $viewer = createViewerOf($post);
    $address = route('posts.image', $post);

    $etag = (string) $this->actingAs($viewer)->get($address)->assertOk()->headers->get('ETag');

    Friendship::query()->delete();

    $this->get($address, ['If-None-Match' => $etag])->assertNotFound();
});

it('does not send the image to a friend whose account is suspended', function (): void {
    $post = createPostWithImage();
    $viewer = createViewerOf($post);
    $viewer->forceFill(['status' => AccountStatus::Suspended])->save();

    $this->actingAs($viewer)->get(route('posts.image', $post))->assertForbidden();
});

it('refuses a guest without changing where they go after signing in', function (): void {
    $this->get(route('posts.image', createPostWithImage()))
        ->assertUnauthorized()
        ->assertSessionMissing('url.intended');
});

it('does not save the image as the previous page', function (): void {
    $post = createPostWithImage();

    $this->actingAs(createViewerOf($post))->get(route('home'))->assertOk();
    $this->get(route('posts.image', $post))->assertOk();

    expect(session()->previousUrl())->toBe(route('home'));
});

it('lets only the browser keep the image, and asks again each time', function (): void {
    $post = createPostWithImage();

    $testResponse = $this->actingAs(createViewerOf($post))->get(route('posts.image', $post));

    expect($testResponse->headers->getCacheControlDirective('private'))->toBeTrue()
        ->and($testResponse->headers->getCacheControlDirective('no-cache'))->toBeTrue();

    $this->get(route('posts.image', $post), ['If-None-Match' => (string) $testResponse->headers->get('ETag')])
        ->assertNotModified();
});

it('answers 404 when there is no image to send', function (bool $isFileMissing): void {
    $post = $isFileMissing ? createPostWithImage() : createPost();

    if ($isFileMissing) {
        Storage::disk(config()->string('media-library.private_disk_name'))->deleteDirectory(Post::PATH);
    }

    $this->actingAs(createViewerOf($post))->get(route('posts.image', $post))->assertNotFound();
})->with(['a post without an image' => false, 'a file that is gone' => true]);
