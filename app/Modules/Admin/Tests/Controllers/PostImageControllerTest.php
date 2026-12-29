<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Create a user who enters the panel with the given roles and app-based MFA.
 */
function createPostImageReader(AdminRole ...$roles): User
{
    $user = createUser();
    $user->assignRole(array_column([AdminRole::Admin, ...$roles], 'value'));
    $user->saveAppAuthenticationSecret('filament-test-secret');

    return $user;
}

beforeEach(function (): void {
    AdminFilamentTestContext::configure($this);
    Storage::fake(config()->string('media-library.private_disk_name'));

    $this->post = createPost();
    $this->post->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);
});

it('sends the image to an administrator who may see the posts, friend of the author or not', function (): void {
    $this->actingAs(createPostImageReader(AdminRole::AdminPostsReader), 'admin')
        ->get(route('filament.admin.posts.image', $this->post))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
});

it('refuses an administrator without access to the posts', function (): void {
    $this->actingAs(createPostImageReader(), 'admin')
        ->get(route('filament.admin.posts.image', $this->post))
        ->assertForbidden();
});

it('does not accept the session of the application', function (): void {
    $this->actingAs(createPostImageReader(AdminRole::AdminPostsReader))
        ->get(route('filament.admin.posts.image', $this->post))
        ->assertUnauthorized()
        ->assertSessionMissing('url.intended');
});

it('asks for the app-based MFA before sending the image', function (): void {
    $user = createUser();
    $user->assignRole([AdminRole::Admin->value, AdminRole::AdminPostsReader->value]);

    $this->actingAs($user, 'admin')
        ->get(route('filament.admin.posts.image', $this->post))
        ->assertRedirect();
});
