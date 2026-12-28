<?php

declare(strict_types=1);

use App\Modules\Notification\Notifications\CommentedOnPostNotification;
use App\Modules\Notification\Notifications\RepliedToCommentNotification;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

it('opens the reply of a notification at the top, inside its thread', function (bool $hasReplyId): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = createUser();
    $friend = createUser();
    createFriendship($user, $friend);

    $post = createPost($user, ['content' => 'The post of the notification']);
    $comment = createCommentOn($post, $user, ['content' => 'The parent comment']);
    $reply = createCommentOn($comment, $friend, ['content' => 'The answer of my friend']);
    createCommentsOn($comment, 12);
    createCommentsOn($post, 12);

    $notification = new RepliedToCommentNotification($friend->id, $friend->name, $post->id, $comment->id);
    $user->notify($hasReplyId ? $notification->forReply($reply->id) : $notification);

    $testCase->actingAs($user);

    visit(route('notifications.index', absolute: false))
        ->click('article a:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'notification/center.actions.open_comment').'")')
        ->assertPathIs("/posts/{$post->id}")
        ->assertQueryStringHas('comment', (string) ($hasReplyId ? $reply->id : $comment->id))
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, $hasReplyId ? 'comment/thread.linked.reply' : 'comment/thread.linked.comment'))
        ->assertSee($hasReplyId ? 'The answer of my friend' : 'The parent comment')
        ->assertScript('document.querySelector("[scroll-region]").textContent.split("The parent comment").length - 1', 1)
        ->assertNoJavaScriptErrors();
})->with(['a new notification' => true, 'one from before the reply was saved' => false]);

it('opens the post with a notice when the comment of the notification was deleted', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = createUser();
    $friend = createUser();
    createFriendship($user, $friend);

    $post = createPost($user, ['content' => 'The post of the notification']);
    $comment = createCommentOn($post, $friend, ['content' => 'A comment that is deleted']);
    $user->notify(new CommentedOnPostNotification($friend->id, $friend->name, $post->id, $comment->id));
    $comment->delete();

    $testCase->actingAs($user);

    visit(route('notifications.index', absolute: false))
        ->click('article a:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'notification/center.actions.open_comment').'")')
        ->assertPathIs("/posts/{$post->id}")
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'comment/thread.linked.missing'))
        ->assertSee('The post of the notification')
        ->assertNoJavaScriptErrors();
});
