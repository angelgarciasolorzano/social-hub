<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\Post\Props\RefreshedPostProps;
use App\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\OptionalProp;
use Inertia\RenderContext;

/**
 * Resolve `refreshedPost` the way a partial reload does, for the given id and viewer.
 */
function refreshedPostFor(User $viewer, mixed $postId): mixed
{
    $request = Request::create('/home', 'GET', [RefreshedPostProps::POST_PARAMETER => $postId]);
    $request->setUserResolver(static fn (): User => $viewer);

    $prop = new RefreshedPostProps($request)->toInertiaProperties(new RenderContext('home/Home', $request))['refreshedPost'];

    throw_unless($prop instanceof OptionalProp, LogicException::class, 'The prop must be read only on request.');

    return $prop();
}

/**
 * Count the queries that serialize the given post for the viewer.
 */
function countRefreshedPostQueries(User $viewer, Post $post): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    refreshedPostFor($viewer, $post->id);

    $queries = count(DB::connection()->getQueryLog());
    DB::disableQueryLog();

    return $queries;
}

it('returns the current counters and like of the post', function (): void {
    $post = createPost();
    $viewer = createViewerOf($post);

    expect(refreshedPostFor($viewer, $post->id))
        ->toMatchArray(['id' => $post->id, 'commentsCount' => 0, 'likesInfo' => ['count' => 0, 'likedByMe' => false]]);

    createCommentOn(createCommentOn($post));
    createLike($viewer, $post);

    expect(refreshedPostFor($viewer, $post->id))
        ->toMatchArray(['commentsCount' => 2, 'likesInfo' => ['count' => 1, 'likedByMe' => true]]);
});

it('uses the same number of queries however much activity the post has', function (): void {
    $post = createPost();
    $viewer = createViewerOf($post);
    $queriesWithoutActivity = countRefreshedPostQueries($viewer, $post);

    foreach (createCommentsOn($post, 5) as $comment) {
        createCommentOn($comment);
        createLike(createUser(), $post);
    }

    expect(countRefreshedPostQueries($viewer, $post))->toBe($queriesWithoutActivity);
});

it('returns null for an id that is not of a post', function (mixed $postId): void {
    expect(refreshedPostFor(createUser(), $postId))->toBeNull();
})->with([
    'missing' => [null],
    'unknown' => [999999],
    'text' => ['abc'],
    'a list' => [['1']],
]);

it('returns null once the viewer cannot see the post', function (string $relation): void {
    $viewer = createUser();

    expect(refreshedPostFor($viewer, createPost(authorRelatedTo($viewer, $relation))->id))->toBeNull();
})->with(['stranger', 'sent request', 'received request', 'removed friend', 'suspended friend']);
