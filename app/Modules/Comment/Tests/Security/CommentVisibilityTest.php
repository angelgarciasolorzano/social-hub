<?php

declare(strict_types=1);

use App\Modules\Comment\Events\CommentCreated;
use App\Modules\Comment\Models\Comment;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Comment on the post, on a comment or on a reply as the given user, asking for JSON to read the error.
 *
 * @return TestResponse<Response>
 */
function publishCommentAs(TestCase $testCase, User $user, Post|Comment $commentable): TestResponse
{
    return $testCase->actingAs($user)->postJson(route('comments.store'), [
        'content' => 'Un comentario',
        'commentable_type' => $commentable->getMorphClass(),
        'commentable_id' => $commentable->id,
    ]);
}

/**
 * The post itself, a comment on it or a reply, by its name in the dataset.
 */
function commentTargetIn(Post $post, string $target): Post|Comment
{
    return match ($target) {
        'comment' => createCommentOn($post),
        'reply' => createCommentOn(createCommentOn($post)),
        default => $post,
    };
}

it('lets a friend of the author publish on a :dataset', function (string $target): void {
    $post = createPost();
    $commentable = commentTargetIn($post, $target);
    $viewer = createViewerOf($post);

    publishCommentAs($this, $viewer, $commentable)->assertRedirect();

    expect(Comment::query()->whereBelongsTo($viewer)->count())->toBe(1);
})->with(['post', 'comment', 'reply']);

it('answers 404 without a comment, an event or a notification to whoever cannot see the post', function (string $relation, string $target): void {
    $viewer = createUser();
    $commentable = commentTargetIn(createPost(authorRelatedTo($viewer, $relation)), $target);
    $commentsBefore = Comment::query()->count();

    Event::fake([CommentCreated::class]);
    Notification::fake();

    publishCommentAs($this, $viewer, $commentable)->assertNotFound();

    expect(Comment::query()->count())->toBe($commentsBefore);
    Event::assertNotDispatched(CommentCreated::class);
    Notification::assertNothingSent();
})->with([
    'a stranger' => ['stranger'],
    'a sent request' => ['sent request'],
    'a received request' => ['received request'],
    'a removed friend' => ['removed friend'],
    'a suspended friend' => ['suspended friend'],
])->with(['post', 'comment', 'reply']);

it('answers the same for a hidden :dataset as for an id that does not exist', function (string $target): void {
    config(['app.debug' => false]);
    $viewer = createUser();
    $commentable = commentTargetIn(createPost(), $target);

    $hiddenResponse = publishCommentAs($this, $viewer, $commentable)->assertNotFound();

    $commentable->forceDelete();
    $missingResponse = publishCommentAs($this, $viewer, $commentable)->assertNotFound();

    expect($hiddenResponse->getContent())->toBe($missingResponse->getContent());
})->with(['post', 'comment', 'reply']);

it('lets a removed friend still edit and delete their own comment', function (): void {
    $viewer = createUser();
    $comment = createCommentOn(createPost(authorRelatedTo($viewer, 'removed friend')), $viewer);

    $this->actingAs($viewer)->patch(route('comments.update', $comment), ['content' => 'Texto corregido'])->assertRedirect();
    expect($comment->refresh()->content)->toBe('Texto corregido');

    $this->delete(route('comments.destroy', $comment))->assertRedirect();
    $this->assertModelMissing($comment);
});
