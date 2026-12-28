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
use App\Support\Translation\FrontendTranslations;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PostController extends Controller
{
    public function store(PostRequest $postRequest): RedirectResponse
    {
        $user = $postRequest->user();

        if ($user === null) {
            return back()->with('notification', [
                'type' => 'error',
                'message' => 'No se pudo crear la publicación, por favor intente de nuevo',
            ]);
        }

        $post = $user->posts()->create([
            'content' => $postRequest->input('content'),
        ]);

        event(new PostCreated($post));

        if ($postRequest->hasFile('image_file')) {
            try {
                $post->addMediaFromRequest('image_file')->toMediaCollection('posts_images');
            } catch (FileDoesNotExist|FileIsTooBig) {
                return back()->with('notification', [
                    'type' => 'error',
                    'message' => 'No fue posible subir la imagen, por favor intente de nuevo',
                ]);
            }
        }

        return Inertia::flash([
            'type' => 'success',
            'message' => 'Publicación creada correctamente',
            'action' => [
                'label' => 'Ver publicación',
                'url' => route('profile.index'),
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
        $viewer = $request->user();

        abort_unless($viewer instanceof User, 401);

        throw_unless($post->isVisibleTo($viewer), new ModelNotFoundException()->setModel(Post::class, [$post->id]));

        $frontendTranslations->use('notification/center', 'post/card', 'comment/thread');

        return Inertia::render('post/Show', [
            'post' => fn (): array => new PostResource(
                Post::with(['user.media', 'media'])->withEngagementFor($viewer)->findOrFail($post->id),
            )->resolve($request),
            new PostCommentsProps($request, $post),
        ]);
    }
}
