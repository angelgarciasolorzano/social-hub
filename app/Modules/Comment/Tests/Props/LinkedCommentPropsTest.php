<?php

declare(strict_types=1);

use App\Modules\Comment\Models\Comment;
use App\Modules\Comment\Props\PostCommentsProps;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Open the page of the post as its author, with the given id as the linked comment, and return its Inertia props.
 *
 * @param  array<string, mixed>  $query
 * @return array{comments: array{data: list<array{id: int}>, next_cursor: string|null}, linkedComment: array{comment: array<string, mixed>, reply: array{id: int, user: array{id: int}}|null}|null}
 */
function postPropsWithLinkedComment(TestCase $testCase, Post $post, mixed $linkedId, array $query = []): array
{
    $author = $post->user;

    throw_unless($author instanceof User, LogicException::class, 'The post has no author.');

    $testResponse = $testCase->actingAs($author)
        ->get(route('posts.show', ['post' => $post, PostCommentsProps::LINKED_COMMENT_PARAMETER => $linkedId, ...$query]))
        ->assertOk();

    /** @var array{props: array{comments: array{data: list<array{id: int}>, next_cursor: string|null}, linkedComment: array{comment: array<string, mixed>, reply: array{id: int, user: array{id: int}}|null}|null}} $page */
    $page = $testResponse->inertiaPage();

    return $page['props'];
}

it('pins a comment that is not on the first page and leaves it out of every page of the list', function (): void {
    $post = createPost();
    $commentIds = array_map(static fn (Comment $comment): int => $comment->id, createCommentsOn($post, 15));
    $linkedId = $commentIds[0];

    $props = postPropsWithLinkedComment($this, $post, $linkedId);

    expect($props['linkedComment']['comment']['id'] ?? null)->toBe($linkedId)
        ->and($props['linkedComment']['reply'] ?? null)->toBeNull()
        ->and($props['comments']['data'])->toHaveCount(10)
        ->and(everyListedCommentIdOnPage($this, $post, $linkedId))->toBe(array_reverse(array_slice($commentIds, 1)));
});

/**
 * The ids of every page of the list while the URL keeps naming the linked comment.
 *
 * @return list<int>
 */
function everyListedCommentIdOnPage(TestCase $testCase, Post $post, int $linkedId): array
{
    $ids = [];
    $cursor = null;

    do {
        $comments = postPropsWithLinkedComment($testCase, $post, $linkedId, [PostCommentsProps::COMMENTS_CURSOR => $cursor])['comments'];
        $ids = [...$ids, ...array_column($comments['data'], 'id')];
        $cursor = $comments['next_cursor'];
    } while ($cursor !== null);

    return $ids;
}

it('pins the thread comment and the reply when the id is of a reply', function (): void {
    $post = createPost();
    $comment = createCommentOn($post);
    $otherComment = createCommentOn($post);
    $reply = createCommentsOn($comment, 12)[11];

    $props = postPropsWithLinkedComment($this, $post, $reply->id);

    expect($props['linkedComment']['comment']['id'] ?? null)->toBe($comment->id)
        ->and($props['linkedComment']['reply']['id'] ?? null)->toBe($reply->id)
        ->and($props['linkedComment']['reply']['user']['id'] ?? null)->toBe($reply->user_id)
        ->and(array_column($props['comments']['data'], 'id'))->toBe([$otherComment->id]);
});

it('pins a reply under a deleted comment, which stays without text or author', function (): void {
    $post = createPost();
    $deletedComment = createCommentOn($post, attributes: ['content' => 'Texto que debe desaparecer', 'deleted_at' => now()]);
    $reply = createCommentOn($deletedComment);

    $props = postPropsWithLinkedComment($this, $post, $reply->id);

    expect($props['linkedComment']['comment'] ?? null)->toMatchArray(['id' => $deletedComment->id, 'isDeleted' => true, 'content' => null, 'user' => null])
        ->and($props['linkedComment']['reply']['id'] ?? null)->toBe($reply->id)
        ->and(json_encode($props))->not->toContain('Texto que debe desaparecer');
});

it('opens the page with the whole list and no pinned comment for :dataset', function (Closure $linkedId): void {
    $post = createPost();
    $comment = createCommentOn($post);

    $props = postPropsWithLinkedComment($this, $post, $linkedId($post));

    expect($props['linkedComment'])->toBeNull()
        ->and(array_column($props['comments']['data'], 'id'))->toContain($comment->id);
})->with([
    'no id' => [fn (Post $post): null => null],
    'an unknown id' => [fn (Post $post): int => 999999],
    'an id that is not a number' => [fn (Post $post): string => 'abc'],
    'a list of ids' => [fn (Post $post): array => ['1']],
    'a comment of another post' => [fn (Post $post): int => createComment()->id],
    'a reply on another post' => [fn (Post $post): int => createCommentOn(createComment())->id],
    'a deleted comment with replies' => [function (Post $post): int {
        $deletedComment = createCommentOn($post, attributes: ['deleted_at' => now()]);
        createCommentOn($deletedComment);

        return $deletedComment->id;
    }],
]);

it('keeps the pinned comment when only it is requested', function (): void {
    $post = createPost();
    $comment = createCommentOn($post);

    $this->actingAs($post->user ?? createUser())
        ->get(route('posts.show', ['post' => $post, PostCommentsProps::LINKED_COMMENT_PARAMETER => $comment->id]))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->reloadOnly('linkedComment', fn (Assert $assert): Assert => $assert
                ->where('linkedComment.comment.id', $comment->id)
                ->missing('comments')));
});
