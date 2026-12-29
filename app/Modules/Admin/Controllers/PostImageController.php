<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Post\Models\Post;
use App\Support\MediaLibrary\PrivateMediaResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostImageController extends Controller
{
    /**
     * Send the image of a post to an administrator who may see the posts in the panel.
     */
    public function __invoke(Request $request, Post $post): StreamedResponse
    {
        Gate::forUser($request->user('admin'))->authorize('view', $post);

        $image = $post->getFirstMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION);

        abort_unless($image instanceof Media, 404);

        return PrivateMediaResponse::make($request, $image);
    }
}
