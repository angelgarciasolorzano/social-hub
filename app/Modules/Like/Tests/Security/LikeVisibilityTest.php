<?php

declare(strict_types=1);

use App\Modules\Comment\Models\Comment;
use App\Modules\Like\Events\LikeToggled;
use App\Modules\Like\Models\Like;
use App\Modules\Post\Models\Post;
use Illuminate\Support\Facades\Event;

/**
 * The toggle URL of the post, of a comment on it or of a reply, with the content it likes.
 *
 * @return array{string, Post|Comment}
 */
function likeTargetIn(Post $post, string $target): array
{
    $likeable = match ($target) {
        'comment' => createCommentOn($post),
        'reply' => createCommentOn(createCommentOn($post)),
        default => $post,
    };

    return [route($likeable instanceof Post ? 'posts.like' : 'comments.like', $likeable), $likeable];
}

it('lets a friend of the author like and unlike a :dataset', function (string $target): void {
    $post = createPost();
    $viewer = createViewerOf($post);
    [$url, $likeable] = likeTargetIn($post, $target);

    $this->actingAs($viewer)->postJson($url)->assertOk()->assertExactJson(['liked' => true, 'likesCount' => 1]);
    $this->postJson($url)->assertOk()->assertExactJson(['liked' => false, 'likesCount' => 0]);

    expect($likeable->isLikedBy($viewer))->toBeFalse();
})->with(['post', 'comment', 'reply']);

it('answers 404 without a like or an event to whoever cannot see the post', function (string $relation, string $target): void {
    Event::fake([LikeToggled::class]);

    $viewer = createUser();
    [$url] = likeTargetIn(createPost(authorRelatedTo($viewer, $relation)), $target);

    $this->actingAs($viewer)->postJson($url)->assertNotFound();

    expect(Like::query()->count())->toBe(0);
    Event::assertNotDispatched(LikeToggled::class);
})->with([
    'a stranger' => ['stranger'],
    'a sent request' => ['sent request'],
    'a received request' => ['received request'],
    'a removed friend' => ['removed friend'],
    'a suspended friend' => ['suspended friend'],
])->with(['post', 'comment', 'reply']);

it('keeps the old like of a removed friend', function (): void {
    $viewer = createUser();
    $post = createPost(authorRelatedTo($viewer, 'removed friend'));
    createLike($viewer, $post);

    $this->actingAs($viewer)->postJson(route('posts.like', $post))->assertNotFound();

    expect($post->isLikedBy($viewer))->toBeTrue();
});

it('does not let a friend of the commenter like a comment on the post of a stranger', function (): void {
    $comment = createCommentOn(createPost(), $commenter = createUser());
    $viewer = createUser();
    createFriendship($viewer, $commenter);

    $this->actingAs($viewer)->postJson(route('comments.like', $comment))->assertNotFound();
});

it('answers the same for a hidden :dataset as for an id that does not exist', function (string $target): void {
    config(['app.debug' => false]);
    [$url, $likeable] = likeTargetIn(createPost(), $target);

    $this->actingAs(createUser());
    $hiddenResponse = $this->postJson($url)->assertNotFound();

    $likeable->forceDelete();
    $missingResponse = $this->postJson($url)->assertNotFound();

    expect($hiddenResponse->getContent())->toBe($missingResponse->getContent());
})->with(['post', 'comment', 'reply']);
