<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The ids of the posts in the home feed of the given user, oldest first.
 *
 * @return list<int>
 */
function feedPostIdsOf(User $user): array
{
    return array_values(Post::query()->visibleTo($user)->orderBy('id')->get()
        ->map(fn (Post $post): int => $post->id)
        ->all());
}

/**
 * Create an author that has the given relation with the viewer.
 */
function authorRelatedTo(User $viewer, string $relation): User
{
    if ($relation === 'the viewer') {
        return $viewer;
    }

    $author = $relation === 'suspended friend' ? createSuspendedUser() : createUser();

    match ($relation) {
        'friend who received the request', 'suspended friend' => createFriendship($viewer, $author),
        'friend who sent the request' => createFriendship($author, $viewer),
        'sent request' => createFriendRequest($viewer, $author),
        'received request' => createFriendRequest($author, $viewer),
        'removed friend' => createFriendship($viewer, $author)->delete(),
        default => null,
    };

    return $author;
}

it('shows the own posts and the posts of accepted friends from both sides of the pair', function (): void {
    $user = createUser();
    $friendWhoReceived = createUser();
    $friendWhoSent = createUser();
    createFriendship($user, $friendWhoReceived);
    createFriendship($friendWhoSent, $user);

    $ownPost = createPost($user);
    $receivedFriendPost = createPost($friendWhoReceived);
    $sentFriendPost = createPost($friendWhoSent);

    expect(feedPostIdsOf($user))->toBe([$ownPost->id, $receivedFriendPost->id, $sentFriendPost->id]);
});

it('hides the posts of strangers, pending requests in both directions, removed friends and suspended friends', function (): void {
    $user = createUser();
    $sentRequestReceiver = createUser();
    $receivedRequestSender = createUser();
    $removedFriend = createUser();
    $suspendedFriend = createSuspendedUser();
    createFriendRequest($user, $sentRequestReceiver);
    createFriendRequest($receivedRequestSender, $user);
    createFriendship($user, $suspendedFriend);
    createFriendship($user, $removedFriend)->delete();

    createPost();
    createPost($sentRequestReceiver);
    createPost($receivedRequestSender);
    createPost($removedFriend);
    createPost($suspendedFriend);
    $ownPost = createPost($user);

    expect(feedPostIdsOf($user))->toBe([$ownPost->id]);
});

it('does not show a friend the posts of the friends of their friend', function (): void {
    $user = createUser();
    $friend = createUser();
    $friendOfFriend = createUser();
    createFriendship($user, $friend);
    createFriendship($friend, $friendOfFriend);

    $friendPost = createPost($friend);
    createPost($friendOfFriend);

    expect(feedPostIdsOf($user))->toBe([$friendPost->id]);
});

it('reads the friends with a subquery instead of loading their ids', function (): void {
    $user = createUser();
    createFriendship($user, createUser());

    $sql = Post::query()->visibleTo($user)->toSql();

    expect($sql)->toContain('from `friendships`')
        ->and($sql)->toContain('`posts`.`user_id` in (select');
});

it('applies one rule in the scope, for an author and for a post', function (string $relation, bool $isVisible): void {
    $viewer = createUser();
    $author = authorRelatedTo($viewer, $relation);
    $post = createPost($author);

    expect(feedPostIdsOf($viewer))->toBe($isVisible ? [$post->id] : [])
        ->and(Post::canSeePostsOf($viewer, $author))->toBe($isVisible)
        ->and($post->isVisibleTo($viewer))->toBe($isVisible);
})->with([
    ['the viewer', true],
    ['friend who received the request', true],
    ['friend who sent the request', true],
    ['stranger', false],
    ['sent request', false],
    ['received request', false],
    ['removed friend', false],
    ['suspended friend', false],
]);

it('checks a post with one query and an own post with none', function (): void {
    $viewer = createUser();
    $friend = createUser();
    createFriendship($viewer, $friend);
    $ownPost = createPost($viewer);
    $friendPost = createPost($friend);

    DB::enableQueryLog();
    $ownPost->isVisibleTo($viewer);
    $queriesForOwnPost = count(DB::getQueryLog());
    $friendPost->isVisibleTo($viewer);

    expect($queriesForOwnPost)->toBe(0)
        ->and(DB::getQueryLog())->toHaveCount(1);
});
