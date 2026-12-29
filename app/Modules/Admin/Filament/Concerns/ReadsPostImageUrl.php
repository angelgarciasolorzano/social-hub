<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Modules\Post\Models\Post;

/**
 * Reads the panel's address of the image of a post, which is private.
 */
trait ReadsPostImageUrl
{
    /**
     * The address of the image, or null when the post has none.
     */
    protected static function postImageUrl(Post $post): ?string
    {
        return $post->hasMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION) ? route('filament.admin.posts.image', $post) : null;
    }
}
