<?php

declare(strict_types=1);

use App\Modules\Comment\Models\Comment;
use App\Modules\Notification\Enums\NotificationType;
use App\Modules\Notification\Notifications\CommentedOnPostNotification;
use App\Modules\Notification\Notifications\RepliedToCommentNotification;
use App\Modules\User\Enums\PreferredLocale;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

it('queues a comment-on-post notification through database and broadcast with a stable type', function (): void {
    Notification::fake();

    $user = createUser();
    $actor = createUser();
    $post = createPost($user);
    $comment = createCommentOn($post, $actor);
    $notification = new CommentedOnPostNotification($actor->id, $actor->name, $post->id, $comment->id);

    $user->notify($notification);

    Notification::assertSentTo(
        $user,
        CommentedOnPostNotification::class,
        fn (CommentedOnPostNotification $commentedOnPostNotification): bool => $commentedOnPostNotification->via($user) === ['database', 'broadcast']
            && $commentedOnPostNotification->databaseType($user) === NotificationType::CommentOnPost->value
            && $commentedOnPostNotification->broadcastType() === NotificationType::CommentOnPost->value,
    );
});

it('queues a comment-reply notification through database and broadcast with a stable type', function (): void {
    Notification::fake();

    $user = createUser();
    $actor = createUser();
    $post = createPost($user);
    $threadComment = createCommentOn($post, $user);
    $notification = new RepliedToCommentNotification($actor->id, $actor->name, $post->id, $threadComment->id);

    $user->notify($notification);

    Notification::assertSentTo(
        $user,
        RepliedToCommentNotification::class,
        fn (RepliedToCommentNotification $repliedToCommentNotification): bool => $repliedToCommentNotification->via($user) === ['database', 'broadcast']
            && $repliedToCommentNotification->databaseType($user) === NotificationType::CommentReply->value
            && $repliedToCommentNotification->broadcastType() === NotificationType::CommentReply->value,
    );
});

it('serializes a minimal localized comment-on-post payload after its comment is deleted', function (PreferredLocale $preferredLocale): void {
    $user = createUser();
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $actor = createUser();
    $post = createPost($user);
    $comment = createCommentOn($post, $actor);
    $notification = new CommentedOnPostNotification($actor->id, $actor->name, $post->id, $comment->id);

    $comment->delete();
    app()->setLocale($user->preferredLocale());

    expect($notification->toArray($user))->toBe([
        'summary' => TranslatedText::of('notification/center.summaries.comment_on_post', [
            'actor' => $actor->name,
        ]),
        'actors' => [
            [
                'id' => $actor->id,
                'name' => $actor->name,
            ],
        ],
        'target' => [
            'postId' => $post->id,
            'commentId' => $comment->id,
        ],
    ]);

    $this->assertSoftDeleted($comment);
})->with([
    'English recipient' => [PreferredLocale::ENGLISH],
    'Spanish recipient' => [PreferredLocale::SPANISH],
]);

it('serializes a minimal localized reply payload after its thread comment is deleted', function (PreferredLocale $preferredLocale): void {
    $user = createUser();
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $actor = createUser();
    $post = createPost($user);
    $threadComment = createCommentOn($post, $user);
    $reply = createCommentOn($threadComment, $actor);
    $notification = new RepliedToCommentNotification($actor->id, $actor->name, $post->id, $threadComment->id)->forReply($reply->id);

    $threadComment->delete();
    app()->setLocale($user->preferredLocale());

    expect($notification->toArray($user))->toBe([
        'summary' => TranslatedText::of('notification/center.summaries.reply_to_comment', [
            'actor' => $actor->name,
        ]),
        'actors' => [
            [
                'id' => $actor->id,
                'name' => $actor->name,
            ],
        ],
        'target' => [
            'postId' => $post->id,
            'commentId' => $threadComment->id,
            'replyId' => $reply->id,
        ],
    ]);

    $this->assertSoftDeleted($threadComment);
})->with([
    'English recipient' => [PreferredLocale::ENGLISH],
    'Spanish recipient' => [PreferredLocale::SPANISH],
]);

it('stores and broadcasts the new reply together with its thread comment', function (bool $answersAnotherReply): void {
    Event::fake([BroadcastNotificationCreated::class]);

    $recipient = createUser();
    $threadComment = createComment($answersAnotherReply ? createUser() : $recipient);
    $answered = $answersAnotherReply ? createCommentOn($threadComment, $recipient) : $threadComment;

    $this->actingAs(createViewerOf($threadComment))
        ->post(route('comments.store'), [
            'content' => 'Una respuesta nueva',
            'commentable_type' => Comment::MORPH_NAME,
            'commentable_id' => $answered->id,
        ])
        ->assertSessionHasNoErrors();

    $target = [
        'postId' => $threadComment->commentable_id,
        'commentId' => $threadComment->id,
        'replyId' => Comment::query()->where('content', 'Una respuesta nueva')->sole()->id,
    ];

    expect($recipient->notifications()->sole()->data['target'])->toEqual($target);

    Event::assertDispatched(
        fn (BroadcastNotificationCreated $broadcastNotificationCreated): bool => $broadcastNotificationCreated->broadcastWith()['target'] === $target,
    );
})->with([
    'a reply to the thread comment' => [false],
    'a reply to another reply' => [true],
]);

it('still delivers a job queued before the notification knew its reply', function (): void {
    $user = createUser();
    $serializedJob = serialize(new RepliedToCommentNotification(5, 'Ana', 10, 20));

    // A null reply is left out of the serialized job, so it has the same shape as one queued by the old class.
    expect($serializedJob)->not->toContain('replyId');

    $notification = unserialize($serializedJob);

    throw_unless($notification instanceof RepliedToCommentNotification, LogicException::class, 'The job was not restored.');

    expect($notification->toArray($user)['target'])->toBe(['postId' => 10, 'commentId' => 20, 'replyId' => null]);
});
