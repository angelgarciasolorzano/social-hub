<?php

declare(strict_types=1);

use App\Modules\Comment\Models\Comment;
use App\Modules\Comment\Props\PostCommentsProps;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Inertia\OptionalProp;
use Inertia\RenderContext;
use Inertia\ScrollProp;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Build the comment props of the page of the given post for a request carrying the given query string.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function postCommentsProps(Post $post, array $query, ?User $user): array
{
    $request = Request::create('/posts/'.$post->id, 'GET', $query);
    $request->setUserResolver(static fn (): ?User => $user);

    return new PostCommentsProps($request, $post)->toInertiaProperties(new RenderContext('post/Show', $request));
}

/**
 * Resolve `comments` or `replies` the way the page does and return its paginator.
 *
 * @param  array<string, mixed>  $query
 * @return CursorPaginator<int, array<string, mixed>>
 */
function resolvePostThread(string $prop, Post $post, array $query, ?User $user): CursorPaginator
{
    /** @var OptionalProp|ScrollProp<mixed> $threadProp */
    $threadProp = postCommentsProps($post, $query, $user)[$prop];

    $paginator = $threadProp();

    throw_unless($paginator instanceof CursorPaginator, LogicException::class, 'The prop did not resolve to a cursor paginator.');

    /** @var CursorPaginator<int, array<string, mixed>> $paginator */
    return $paginator;
}

function rootPostOf(Comment $comment): Post
{
    return $comment->rootPost() ?? throw new LogicException('The comment has no post.');
}

/**
 * The ids of every comment of the post, page after page, in the order the page would show them.
 *
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function everyListedCommentId(Post $post, array $query, User $user): array
{
    $ids = [];
    $cursor = null;

    do {
        $page = resolvePostThread('comments', $post, [...$query, PostCommentsProps::COMMENTS_CURSOR => $cursor], $user);

        foreach ($page->items() as $serializedComment) {
            $id = $serializedComment['id'];

            throw_unless(is_int($id), LogicException::class, 'A listed comment has no id.');

            $ids[] = $id;
        }

        $cursor = $page->nextCursor()?->encode();
    } while ($cursor !== null);

    return $ids;
}

it('exposes the comments as a scroll prop and the replies only on request, without queries until they are resolved', function (): void {
    $post = createPost();
    $user = createUser();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $props = postCommentsProps($post, [], $user);

    expect(array_keys($props))->toBe(['comments', 'commentSort', 'linkedComment', 'replies'])
        ->and($props['comments'])->toBeInstanceOf(ScrollProp::class)
        ->and($props['replies'])->toBeInstanceOf(OptionalProp::class)
        ->and($props['commentSort'])->toBe('newest')
        ->and(DB::connection()->getQueryLog())->toBeEmpty();
});

it('lists every comment exactly once in the order :dataset', function (string $sort, bool $isOldestFirst): void {
    $post = createPost();
    $commentIds = array_map(static fn (Comment $comment): int => $comment->id, createCommentsOn($post, 23));

    expect(everyListedCommentId($post, [PostCommentsProps::SORT_PARAMETER => $sort], createUser()))
        ->toBe($isOldestFirst ? $commentIds : array_reverse($commentIds))
        ->and(postCommentsProps($post, [PostCommentsProps::SORT_PARAMETER => $sort], createUser())['commentSort'])->toBe($sort);
})->with([
    'newest' => ['newest', false],
    'oldest' => ['oldest', true],
]);

it('uses the newest order when the sort is not valid', function (mixed $sort): void {
    expect(postCommentsProps(createPost(), [PostCommentsProps::SORT_PARAMETER => $sort], createUser())['commentSort'])->toBe('newest');
})->with([
    'unknown' => ['popular'],
    'empty' => [''],
    'a list' => [['oldest']],
]);

it('lists the comments of a post ten at a time in descending id order with their own cursor', function (): void {
    $post = createPost();
    $otherPost = createPost();

    createCommentsOn($post, 12);
    $otherPostCommentIds = array_map(static fn (Comment $comment): int => $comment->id, createCommentsOn($otherPost, 3));

    $firstPage = resolvePostThread('comments', $post, [], createUser());
    $ids = array_column($firstPage->items(), 'id');
    $descendingIds = $ids;
    rsort($descendingIds);

    expect($ids)->toHaveCount(10)
        ->and($ids)->not->toContain(...$otherPostCommentIds)
        ->and($ids)->toBe($descendingIds)
        ->and($firstPage->getCursorName())->toBe(PostCommentsProps::COMMENTS_CURSOR)
        ->and($firstPage->hasMorePages())->toBeTrue()
        ->and($firstPage->nextCursor()?->encode())->toBeString();
});

it('delivers an empty page for a post without comments', function (): void {
    $comments = resolvePostThread('comments', createPost(), [], createUser());

    expect($comments->items())->toBeEmpty()
        ->and($comments->nextCursor())->toBeNull();
});

it('lists the replies of a comment oldest first and pages them in ascending id order', function (): void {
    $parentComment = createComment();
    $replyIds = array_map(static fn (Comment $comment): int => $comment->id, createCommentsOn($parentComment, 12));
    $user = createUser();

    $firstPage = resolvePostThread('replies', rootPostOf($parentComment), [PostCommentsProps::REPLIES_PARAMETER => $parentComment->id], $user);
    $secondPage = resolvePostThread('replies', rootPostOf($parentComment), [
        PostCommentsProps::REPLIES_PARAMETER => $parentComment->id,
        PostCommentsProps::REPLIES_CURSOR => $firstPage->nextCursor()?->encode(),
    ], $user);

    expect(array_column($firstPage->items(), 'id'))->toBe(array_slice($replyIds, 0, 10))
        ->and(array_column($secondPage->items(), 'id'))->toBe(array_slice($replyIds, 10))
        ->and($secondPage->hasMorePages())->toBeFalse();
});

it('serves the next page from the comments cursor and ends without a further cursor', function (): void {
    $post = createPost();

    createCommentsOn($post, 12);
    $user = createUser();

    $firstPage = resolvePostThread('comments', $post, [], $user);

    $secondPage = resolvePostThread('comments', $post, [
        PostCommentsProps::COMMENTS_CURSOR => $firstPage->nextCursor()?->encode(),
    ], $user);

    $firstPageIds = array_column($firstPage->items(), 'id');
    $secondPageIds = array_column($secondPage->items(), 'id');

    expect($secondPageIds)->toHaveCount(2)
        ->and($firstPageIds)->not->toContain(...$secondPageIds)
        ->and([...$firstPageIds, ...$secondPageIds])->toBe(collect([...$firstPageIds, ...$secondPageIds])->sortDesc()->values()->all())
        ->and($secondPage->hasMorePages())->toBeFalse()
        ->and($secondPage->nextCursor())->toBeNull();
});

it('lists the replies of a comment with the replies cursor and never mixes in other threads', function (): void {
    $post = createPost();

    [$comment, $otherComment] = createCommentsOn($post, 2);

    foreach (range(1, 11) as $position) {
        createCommentOn($comment);
    }

    createCommentOn($otherComment);

    $replies = resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], createUser());

    expect($replies->items())->toHaveCount(10)
        ->and($replies->getCursorName())->toBe(PostCommentsProps::REPLIES_CURSOR)
        ->and($replies->hasMorePages())->toBeTrue();
});

it('serializes each comment with the resource shape and nothing else', function (): void {
    $post = createPost();

    [$comment] = createCommentsOn($post, 1);
    createCommentOn($comment);

    $firstPage = resolvePostThread('comments', $post, [], createUser());
    $serializedComment = $firstPage->items()[0];

    expect(array_keys($serializedComment))->toBe(['id', 'content', 'createdAt', 'editedAt', 'isDeleted', 'isMine', 'user', 'repliedTo', 'repliesInfo', 'likesInfo'])
        ->and($serializedComment['user'])->toHaveKeys(['id', 'name', 'profilePicture'])->toHaveCount(3)
        ->and($serializedComment['repliedTo'])->toBeNull()
        ->and($serializedComment['repliesInfo'])->toBe(['hasReplies' => true, 'repliesCount' => 1])
        ->and($serializedComment['likesInfo'])->toBe(['count' => 0, 'likedByMe' => false]);
});

it('reports the likes of each comment and whether the viewer liked it', function (): void {
    $post = createPost();
    $user = createUser();
    $comment = createCommentOn($post);
    $likedByOthers = createCommentOn($post);
    $unliked = createCommentOn($post);

    createLike($user, $comment);
    createLike(createUser(), $comment);
    createLike(createUser(), $likedByOthers);

    $page = resolvePostThread('comments', $post, [], $user);
    $likesInfo = array_column($page->items(), 'likesInfo', 'id');

    expect($likesInfo[$comment->id])->toBe(['count' => 2, 'likedByMe' => true])
        ->and($likesInfo[$likedByOthers->id])->toBe(['count' => 1, 'likedByMe' => false])
        ->and($likesInfo[$unliked->id])->toBe(['count' => 0, 'likedByMe' => false]);
});

it('reports the likes of each reply and whether the viewer liked it', function (): void {
    $comment = createComment();
    $user = createUser();
    $likedReply = createCommentOn($comment);
    $plainReply = createCommentOn($comment);

    createLike($user, $likedReply);

    $page = resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], $user);
    $likesInfo = array_column($page->items(), 'likesInfo', 'id');

    expect($likesInfo[$likedReply->id])->toBe(['count' => 1, 'likedByMe' => true])
        ->and($likesInfo[$plainReply->id])->toBe(['count' => 0, 'likedByMe' => false]);
});

it('lists a deleted comment as a tombstone in its position without its text or author', function (): void {
    $post = createPost();
    $firstComment = createCommentOn($post);

    $deletedComment = createComment(null, [
        'commentable_id' => $post->id,
        'commentable_type' => Post::MORPH_NAME,
        'content' => 'Texto que debe desaparecer',
        'deleted_at' => now(),
    ]);

    createCommentOn($deletedComment);
    $lastComment = createCommentOn($post);

    $page = resolvePostThread('comments', $post, [], createUser());
    $serializedComments = array_column($page->items(), null, 'id');

    expect(array_column($page->items(), 'id'))->toBe([$lastComment->id, $deletedComment->id, $firstComment->id])
        ->and($serializedComments[$deletedComment->id])->toMatchArray(['isDeleted' => true, 'content' => null, 'user' => null])
        ->and(json_encode($page->items()))->not->toContain('Texto que debe desaparecer');
});

it('lists the replies of a deleted comment instead of answering 404', function (): void {
    $deletedComment = createComment(null, ['deleted_at' => now()]);
    $comment = createCommentOn($deletedComment);

    $page = resolvePostThread('replies', rootPostOf($deletedComment), [PostCommentsProps::REPLIES_PARAMETER => $deletedComment->id], createUser());

    expect(array_column($page->items(), 'id'))->toBe([$comment->id]);
});

it('marks only the comments written by the viewer as mine', function (): void {
    $post = createPost();
    $user = createUser();
    $ownComment = createCommentOn($post, $user);
    $otherComment = createCommentOn($post);

    $page = resolvePostThread('comments', $post, [], $user);
    $ownership = array_column($page->items(), 'isMine', 'id');

    expect($ownership)->toBe([$otherComment->id => false, $ownComment->id => true]);
});

it('serializes the mentioned user of each reply with only its id and name', function (): void {
    $comment = createComment();
    $mentionedUser = createUser();
    $mentioningReply = createCommentOn($comment, attributes: ['replied_to_user_id' => $mentionedUser->id]);
    $plainReply = createCommentOn($comment);

    $replies = resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], createUser());
    $serializedReplies = array_column($replies->items(), null, 'id');

    expect($serializedReplies[$mentioningReply->id]['repliedTo'])->toBe(['id' => $mentionedUser->id, 'name' => $mentionedUser->name])
        ->and($serializedReplies[$plainReply->id]['repliedTo'])->toBeNull();
});

it('lists a reply with a null mention when the mentioned user was deleted', function (): void {
    $comment = createComment();
    $mentionedUser = createUser();
    $reply = createCommentOn($comment, attributes: ['replied_to_user_id' => $mentionedUser->id]);

    User::query()->whereKey($mentionedUser->id)->delete();

    $replies = resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], createUser());

    expect($replies->items())->toHaveCount(1)
        ->and($replies->items()[0]['id'])->toBe($reply->id)
        ->and($replies->items()[0]['repliedTo'])->toBeNull();
});

it('serializes each page as a plain cursor paginator envelope with its own cursor name', function (): void {
    $post = createPost();
    createCommentsOn($post, 11);

    $paginator = resolvePostThread('comments', $post, [], createUser());

    expect(array_keys($paginator->toArray()))->toBe([
        'data', 'path', 'per_page', 'next_cursor', 'next_page_url', 'prev_cursor', 'prev_page_url',
    ])
        ->and($paginator->getCursorName())->toBe(PostCommentsProps::COMMENTS_CURSOR)
        ->and($paginator->nextCursor()?->encode())->toBeString()
        ->and($paginator->previousCursor())->toBeNull();
});

it('answers 404 when the comment of the replies is missing or not a positive integer', function (mixed $commentId): void {
    $query = $commentId === null ? [] : [PostCommentsProps::REPLIES_PARAMETER => $commentId];

    expect(fn (): CursorPaginator => resolvePostThread('replies', createPost(), $query, createUser()))
        ->toThrow(HttpException::class);
})->with([
    'missing' => [null],
    'text' => ['abc'],
    'decimal' => ['1.5'],
    'zero' => ['0'],
    'negative' => ['-3'],
]);

it('answers 404 to the replies of anything but a comment of this post', function (Closure $commentId): void {
    $post = createPost();

    expect(fn (): CursorPaginator => resolvePostThread('replies', $post, [PostCommentsProps::REPLIES_PARAMETER => $commentId($post)], createUser()))
        ->toThrow(ModelNotFoundException::class);
})->with([
    'an unknown comment' => [fn (Post $post): int => 999999],
    'a comment of another post' => [fn (Post $post): int => createComment()->id],
    'a reply' => [fn (Post $post): int => createCommentOn(createCommentOn($post))->id],
]);

it('refuses to resolve the props for a guest', function (): void {
    $post = createPost();

    expect(fn (): CursorPaginator => resolvePostThread('comments', $post, [], null))
        ->toThrow(HttpException::class);
});

it('shares the read budget between comments and replies but keeps it per user', function (): void {
    $post = createPost();

    [$comment] = createCommentsOn($post, 1);

    $user = createUser();
    $bystander = createUser();

    foreach (range(1, 30) as $attempt) {
        resolvePostThread('comments', $post, [], $user);
        resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], $user);
    }

    expect(fn (): CursorPaginator => resolvePostThread('replies', rootPostOf($comment), [PostCommentsProps::REPLIES_PARAMETER => $comment->id], $user))
        ->toThrow(ThrottleRequestsException::class)
        ->and(resolvePostThread('comments', $post, [], $bystander)->items())
        ->toHaveCount(1);
});
