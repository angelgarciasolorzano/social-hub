<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\UserImageType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('stores post images under posts/{media id}/ of the private disk', function (): void {
    $localFilesystemAdapter = Storage::fake(config()->string('media-library.private_disk_name'));
    $publicFilesystemAdapter = Storage::fake('public');

    $post = createPost();
    $media = $post->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);

    $localFilesystemAdapter->assertExists('posts/'.$media->id.'/photo.jpg');

    expect($publicFilesystemAdapter->allFiles())->toBeEmpty();
});

it('stores user pictures under {media id}/ without a model folder', function (UserImageType $userImageType): void {
    $localFilesystemAdapter = Storage::fake('public');

    $user = createUser();
    $media = $user->addMedia(UploadedFile::fake()->image('photo.jpg'))
        ->toMediaCollection($userImageType->value());

    $localFilesystemAdapter->assertExists($media->id.'/photo.jpg');
    $localFilesystemAdapter->assertMissing('posts/'.$media->id.'/photo.jpg');
})->with([
    'profile picture' => UserImageType::PROFILE_PICTURE,
    'cover image' => UserImageType::COVER_IMAGE,
]);
