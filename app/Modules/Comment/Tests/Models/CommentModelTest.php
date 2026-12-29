<?php

declare(strict_types=1);

use App\Modules\Comment\Enums\CommentType;
use App\Modules\Comment\Models\Comment;
use App\Modules\Like\Models\Like;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;

it('belongs to the user who wrote it', function (): void {
    $user = createUser();
    $comment = createComment($user);

    expect($comment->user->is($user))->toBeTrue()
        ->and($user->comments()->pluck('id')->all())->toBe([$comment->id]);
});

it('belongs to the user it replies to', function (): void {
    $mentionedUser = createUser();
    $replyComment = createCommentOn(createComment(), attributes: ['replied_to_user_id' => $mentionedUser->id]);

    expect($replyComment->repliedToUser)->not->toBeNull()
        ->and($replyComment->repliedToUser?->is($mentionedUser))->toBeTrue();
});

it('keeps the comment and clears the mention when the mentioned user is deleted', function (): void {
    $mentionedUser = createUser();
    $replyComment = createCommentOn(createComment(), attributes: ['replied_to_user_id' => $mentionedUser->id]);

    User::query()->whereKey($mentionedUser->id)->delete();

    $freshReply = $replyComment->fresh();

    expect($freshReply)->not->toBeNull()
        ->and($freshReply?->replied_to_user_id)->toBeNull();
});

it('belongs to the post or comment it was written on', function (): void {
    $post = createPost();
    $postComment = createCommentOn($post);
    $comment = createCommentOn($postComment);

    expect($postComment->commentable)->toBeInstanceOf(Post::class)
        ->and($postComment->commentable->getKey())->toBe($post->id)
        ->and($comment->commentable)->toBeInstanceOf(Comment::class)
        ->and($comment->commentable->getKey())->toBe($postComment->id);
});

it('loads its replies with their author', function (): void {
    $comment = createComment();
    $user = createUser();
    $reply = createCommentOn($comment, $user);
    createCommentOn(createComment());

    $replies = $comment->comments()->get();

    expect($replies->pluck('id')->all())->toBe([$reply->id])
        ->and($replies->first()?->relationLoaded('user'))->toBeTrue()
        ->and($replies->first()?->user->is($user))->toBeTrue();
});

it('reports whether it has replies and how many', function (): void {
    $comment = createComment();

    expect($comment->hasReplies())->toBeFalse()
        ->and($comment->repliesCount())->toBe(0);

    createCommentOn($comment);
    createCommentOn($comment);

    expect($comment->hasReplies())->toBeTrue()
        ->and($comment->repliesCount())->toBe(2);
});

it('owns the likes attached to it', function (): void {
    $user = createUser();
    $comment = createComment();

    $like = new Like;
    $like->forceFill(['user_id' => $user->id]);
    $comment->likes()->save($like);

    expect($comment->likes()->pluck('id')->all())->toBe([$like->id]);
});

it('casts the commentable type to the CommentType enum', function (): void {
    $postComment = createComment();
    $comment = createCommentOn($postComment);

    expect($postComment->refresh()->commentable_type)->toBe(CommentType::POST)
        ->and($comment->refresh()->commentable_type)->toBe(CommentType::COMMENT);
});

it('is registered in the morph map under the comment key', function (): void {
    expect(Comment::MORPH_NAME)->toBe('comment')
        ->and(Relation::getMorphedModel('comment'))->toBe(Comment::class)
        ->and((new Comment)->getMorphClass())->toBe('comment');
});

it('casts the edited date to an immutable date', function (): void {
    $comment = createComment();
    $comment->forceFill(['edited_at' => '2026-10-01 10:00:00'])->save();

    expect($comment->fresh()?->edited_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($comment->fresh()?->edited_at?->toDateTimeString())->toBe('2026-10-01 10:00:00');
});

it('keeps a deleted comment out of the default queries', function (): void {
    $post = createPost();
    $comment = createCommentOn($post);

    $comment->delete();

    expect(Comment::query()->whereKey($comment->id)->exists())->toBeFalse()
        ->and($post->comments()->count())->toBe(0);
});

it('finds the post of a comment and of a reply', function (): void {
    $post = createPost();
    $comment = createCommentOn($post);
    $reply = createCommentOn($comment);

    expect($comment->rootPost()?->is($post))->toBeTrue()
        ->and($reply->rootPost()?->is($post))->toBeTrue();
});

it('finds the post of a reply whose thread comment was deleted', function (): void {
    $post = createPost();
    $comment = createCommentOn($post);
    $reply = createCommentOn($comment);

    $comment->delete();

    expect($reply->rootPost()?->is($post))->toBeTrue()
        ->and($comment->rootPost()?->is($post))->toBeTrue();
});

it('has no post and nobody sees it when its post or its thread comment no longer exists', function (string $missing): void {
    $author = createUser();
    $post = createPost($author);
    $comment = createCommentOn($post, $author);
    $reply = createCommentOn($comment, $author);

    match ($missing) {
        'post' => Post::query()->whereKey($post->id)->delete(),
        'thread comment' => Comment::query()->whereKey($comment->id)->forceDelete(),
        default => throw new InvalidArgumentException($missing),
    };

    expect($reply->rootPost())->toBeNull()
        ->and($reply->isVisibleTo($author))->toBeFalse();
})->with(['post', 'thread comment']);

it('is visible to whoever sees its post, not to whoever is a friend of its author', function (): void {
    $postAuthor = createUser();
    $postAuthorFriend = createUser();
    $commentAuthor = createUser();
    $commentAuthorFriend = createUser();
    createFriendship($postAuthor, $postAuthorFriend);
    createFriendship($postAuthor, $commentAuthor);
    createFriendship($commentAuthor, $commentAuthorFriend);

    $comment = createCommentOn(createPost($postAuthor), $commentAuthor);
    $reply = createCommentOn($comment, $commentAuthor);

    foreach ([$comment, $reply] as $visibleComment) {
        expect($visibleComment->isVisibleTo($postAuthor))->toBeTrue()
            ->and($visibleComment->isVisibleTo($postAuthorFriend))->toBeTrue()
            ->and($visibleComment->isVisibleTo($commentAuthorFriend))->toBeFalse();
    }
});
