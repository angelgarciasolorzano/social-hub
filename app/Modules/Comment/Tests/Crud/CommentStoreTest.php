<?php

declare(strict_types=1);

use App\Modules\Comment\Enums\CommentType;
use App\Modules\Comment\Models\Comment;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Enums\UserImageType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('redirects guests to the login page', function (): void {
    $post = createPost();

    $this->post(route('comments.store'), [
        'content' => 'Un comentario',
        'commentable_type' => Post::MORPH_NAME,
        'commentable_id' => $post->id,
    ])->assertRedirect(route('login'));

    expect(Comment::query()->count())->toBe(0);
});

it('comments on a post as the authenticated user and flashes a success message', function (): void {
    $post = createPost();
    $user = createViewerOf($post);

    $testResponse = $this->actingAs($user)->post(route('comments.store'), [
        'content' => 'Un comentario',
        'commentable_type' => Post::MORPH_NAME,
        'commentable_id' => $post->id,
    ]);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');

    $comment = Comment::query()->sole();

    expect($comment->user_id)->toBe($user->id)
        ->and($comment->content)->toBe('Un comentario')
        ->and($comment->commentable_id)->toBe($post->id)
        ->and($comment->commentable_type->value)->toBe(Post::MORPH_NAME);
});

it('replies to another comment', function (): void {
    $comment = createComment();
    $user = createViewerOf($comment);

    $this->actingAs($user)
        ->post(route('comments.store'), [
            'content' => 'Una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $comment->id,
        ])
        ->assertRedirect();

    $reply = Comment::query()->whereKeyNot($comment->id)->sole();

    expect($reply->commentable_id)->toBe($comment->id)
        ->and($reply->commentable_type->value)->toBe(Comment::MORPH_NAME)
        ->and($reply->user_id)->toBe($user->id)
        ->and($comment->comments()->count())->toBe(1);
});

it('does not mention anyone when commenting on a post or replying to a root comment', function (): void {
    $comment = createComment();
    $user = createViewerOf($comment);

    $this->actingAs($user)->post(route('comments.store'), [
        'content' => 'Un comentario',
        'commentable_type' => Post::MORPH_NAME,
        'commentable_id' => $comment->commentable_id,
    ]);
    $this->actingAs($user)->post(route('comments.store'), [
        'content' => 'Una respuesta',
        'commentable_type' => Comment::MORPH_NAME,
        'commentable_id' => $comment->id,
    ]);

    expect(Comment::query()->whereKeyNot($comment->id)->pluck('replied_to_user_id')->all())->toBe([null, null]);
});

it('attaches a reply to a reply to the parent comment and mentions its author', function (): void {
    $comment = createComment();
    $replierUser = createViewerOf($comment);
    $replyAuthorUser = createUser();
    $reply = createCommentOn($comment, $replyAuthorUser);

    $this->actingAs($replierUser)
        ->post(route('comments.store'), [
            'content' => 'Una respuesta a una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $reply->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $newReply = Comment::query()->whereNotIn('id', [$comment->id, $reply->id])->sole();

    expect($newReply->commentable_id)->toBe($comment->id)
        ->and($newReply->commentable_type)->toBe(CommentType::COMMENT)
        ->and($newReply->user_id)->toBe($replierUser->id)
        ->and($newReply->replied_to_user_id)->toBe($replyAuthorUser->id)
        ->and($reply->repliesCount())->toBe(0)
        ->and($comment->repliesCount())->toBe(2);
});

it('returns 404 and creates nothing when the parent of the replied comment no longer exists', function (): void {
    $comment = createComment();
    $reply = createCommentOn($comment);
    $comment->forceDelete();

    $this->actingAs(createUser())
        ->post(route('comments.store'), [
            'content' => 'Una respuesta a una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $reply->id,
        ])
        ->assertNotFound();

    expect(Comment::query()->count())->toBe(1);
});

it('requires the content of the comment', function (): void {
    $post = createPost();

    $this->actingAs(createViewerOf($post))
        ->post(route('comments.store'), [
            'content' => '',
            'commentable_type' => Post::MORPH_NAME,
            'commentable_id' => $post->id,
        ])
        ->assertSessionHasErrors('content')
        ->assertInertiaFlashMissing('comment');

    expect(Comment::query()->count())->toBe(0);
});

it('returns 404 and creates nothing when the commentable does not exist', function (string $commentableType): void {
    $this->actingAs(createUser())
        ->post(route('comments.store'), [
            'content' => 'Un comentario',
            'commentable_type' => $commentableType,
            'commentable_id' => 999999,
        ])
        ->assertNotFound();

    expect(Comment::query()->count())->toBe(0);
})->with([Post::MORPH_NAME, Comment::MORPH_NAME]);

it('returns 404 and creates nothing when commenting directly on a deleted comment', function (): void {
    $deletedComment = createComment(null, ['deleted_at' => now()]);
    createCommentOn($deletedComment);

    $this->actingAs(createViewerOf($deletedComment))
        ->post(route('comments.store'), [
            'content' => 'Una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $deletedComment->id,
        ])
        ->assertNotFound();

    expect(Comment::query()->count())->toBe(1);
});

it('replies to a reply of a deleted comment keeping the thread under the deleted root', function (): void {
    $deletedComment = createComment(null, ['deleted_at' => now()]);
    $replyAuthor = createUser();
    $comment = createCommentOn($deletedComment, $replyAuthor);
    $user = createViewerOf($comment);

    $this->actingAs($user)
        ->post(route('comments.store'), [
            'content' => 'Otra respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $comment->id,
        ])
        ->assertRedirect();

    $newReply = Comment::query()->whereKeyNot($comment->id)->sole();

    expect($newReply->commentable_id)->toBe($deletedComment->id)
        ->and($newReply->user_id)->toBe($user->id)
        ->and($newReply->replied_to_user_id)->toBe($replyAuthor->id);
});

it('comments on a comment that is not deleted exactly as before', function (): void {
    $comment = createComment();

    $this->actingAs(createViewerOf($comment))
        ->post(route('comments.store'), [
            'content' => 'Una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $comment->id,
        ])
        ->assertRedirect();

    expect($comment->comments()->count())->toBe(1);
});

it('confirms the new comment in the language of the person', function (PreferredLocale $preferredLocale): void {
    $user = createUserPreferring($preferredLocale);

    $this->actingAs($user)
        ->post(route('comments.store'), [
            'content' => 'Un comentario',
            'commentable_type' => Post::MORPH_NAME,
            'commentable_id' => createPost($user)->id,
        ])
        ->assertInertiaFlash('message', translatedTextIn($preferredLocale, 'comment/thread.messages.created'));
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('returns the new comment with its author, ready to be added to the list', function (): void {
    Storage::fake('public');

    $post = createPost();
    $user = createViewerOf($post);
    $user->addMedia(UploadedFile::fake()->image('author.jpg'))->toMediaCollection(UserImageType::PROFILE_PICTURE->value());

    $testResponse = $this->actingAs($user)->post(route('comments.store'), [
        'content' => 'Un comentario',
        'commentable_type' => Post::MORPH_NAME,
        'commentable_id' => $post->id,
    ]);

    $comment = Comment::query()->sole();

    $testResponse
        ->assertInertiaFlash('comment.id', $comment->id)
        ->assertInertiaFlash('comment.content', 'Un comentario')
        ->assertInertiaFlash('comment.isMine', true)
        ->assertInertiaFlash('comment.isDeleted', false)
        ->assertInertiaFlash('comment.createdAt', $comment->created_at?->toIso8601String())
        ->assertInertiaFlash('comment.repliedTo', null)
        ->assertInertiaFlash('comment.repliesInfo', ['hasReplies' => false, 'repliesCount' => 0])
        ->assertInertiaFlash('comment.likesInfo', ['count' => 0, 'likedByMe' => false])
        ->assertInertiaFlash('comment.user', [
            'id' => $user->id,
            'name' => $user->name,
            'profilePicture' => $user->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value()),
        ]);
});

it('returns whom the new reply mentions when it answers another reply', function (): void {
    $replyAuthor = createUser();
    $reply = createCommentOn(createComment(), $replyAuthor);

    $this->actingAs(createViewerOf($reply))
        ->post(route('comments.store'), [
            'content' => 'Una respuesta a una respuesta',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $reply->id,
        ])
        ->assertInertiaFlash('comment.repliedTo', ['id' => $replyAuthor->id, 'name' => $replyAuthor->name]);
});
