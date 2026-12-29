<?php

declare(strict_types=1);

namespace App\Modules\Post\Props;

use App\Modules\Post\Models\Post;
use App\Modules\Post\Resources\PostResource;
use App\Modules\User\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

/**
 * One post of a list with its current counters, so a page restored from the history updates that card
 * without loading the list again.
 */
final readonly class RefreshedPostProps implements ProvidesInertiaProperties
{
    public const string POST_PARAMETER = 'refreshed_post';

    public function __construct(private Request $request) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'refreshedPost' => Inertia::optional($this->refreshedPost(...)),
        ];
    }

    /**
     * Serialize the requested post, or null when the id is not valid, the post is gone or the viewer may no longer see it.
     *
     * @return array<array-key, mixed>|null
     */
    private function refreshedPost(): ?array
    {
        $viewer = $this->request->user();

        abort_unless($viewer instanceof User, 401);

        $postId = filter_var($this->request->query(self::POST_PARAMETER), FILTER_VALIDATE_INT);

        if ($postId === false) {
            return null;
        }

        $post = Post::with(['user.media', 'media'])
            ->visibleTo($viewer)
            ->withEngagementFor($viewer)
            ->find($postId);

        return $post instanceof Post ? new PostResource($post)->resolve($this->request) : null;
    }
}
