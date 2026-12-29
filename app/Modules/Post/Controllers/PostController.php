<?php

declare(strict_types=1);

namespace App\Modules\Post\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comment\Props\PostCommentsProps;
use App\Modules\Post\Events\PostCreated;
use App\Modules\Post\Models\Post;
use App\Modules\Post\Requests\PostRequest;
use App\Modules\Post\Resources\PostResource;
use App\Modules\User\Models\User;
use App\Support\MediaLibrary\PrivateMediaResponse;
use App\Support\Translation\FrontendTranslations;
use App\Support\Translation\TranslatedText;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PostController extends Controller
{
    /**
     * Publish a post. When its image cannot be saved the post stays without it, and the notice says so.
     */
    public function store(PostRequest $postRequest): RedirectResponse
    {
        $user = $postRequest->user();

        abort_unless($user instanceof User, 401);

        $post = $user->posts()->create([
            'content' => $postRequest->input('content'),
        ]);

        event(new PostCreated($post));

        $type = 'success';
        $message = TranslatedText::of('post/form.messages.created');

        if ($postRequest->hasFile('image_file')) {
            try {
                $post->addMediaFromRequest('image_file')->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);
            } catch (FileDoesNotExist|FileIsTooBig) {
                $type = 'error';
                $message = TranslatedText::of('post/form.messages.image_failed');
            }
        }

        return Inertia::flash([
            'type' => $type,
            'message' => $message,
            'action' => [
                'label' => TranslatedText::of('post/form.messages.view'),
                'url' => route('posts.show', $post),
            ],
        ])->back();
    }

    /**
     * Show the post with the first page of its comments to its author and their friends.
     *
     * @throws ModelNotFoundException<Post> when the user may not see the post, with the same answer as an id that does not exist
     */
    public function show(
        Request $request,
        Post $post,
        FrontendTranslations $frontendTranslations,
    ): Response {
        $viewer = $this->viewerOf($request, $post);

        $frontendTranslations->use('notification/center', 'post/card', 'comment/thread');

        return Inertia::render('post/Show', [
            'post' => fn (): array => new PostResource(
                Post::with(['user.media', 'media'])->withEngagementFor($viewer)->findOrFail($post->id),
            )->resolve($request),
            new PostCommentsProps($request, $post),
        ]);
    }

    /**
     * Send the image of the post to its author and their friends.
     *
     * @throws ModelNotFoundException<Post> when the user may not see the post, as in `show()`
     */
    public function image(Request $request, Post $post): StreamedResponse
    {
        $this->viewerOf($request, $post);

        $image = $post->getFirstMedia(Post::POSTS_IMAGES_MEDIA_COLLECTION);

        abort_unless($image instanceof Media, 404);

        return PrivateMediaResponse::make($request, $image);
    }

    /**
     * Get the signed-in user when they may see the post.
     *
     * @throws ModelNotFoundException<Post>
     */
    private function viewerOf(Request $request, Post $post): User
    {
        $viewer = $request->user();

        abort_unless($viewer instanceof User, 401);

        throw_unless($post->isVisibleTo($viewer), new ModelNotFoundException()->setModel(Post::class, [$post->id]));

        return $viewer;
    }
}
