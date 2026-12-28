<?php

declare(strict_types=1);

namespace App\Modules\Notification\Notifications;

use App\Modules\Notification\Enums\NotificationType;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class RepliedToCommentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The reply that caused the notification. It keeps its default outside the constructor so a job queued
     * before this property existed is still delivered, with null.
     */
    private ?int $replyId = null;

    public function __construct(
        private int $actorId,
        private string $actorName,
        private int $postId,
        private int $commentId,
    ) {}

    /**
     * Point the notification at the reply that caused it, besides its thread comment.
     */
    public function forReply(int $replyId): self
    {
        $this->replyId = $replyId;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function via(User $user): array
    {
        return ['database', 'broadcast'];
    }

    public function databaseType(User $user): string
    {
        return NotificationType::CommentReply->value;
    }

    public function broadcastType(): string
    {
        return NotificationType::CommentReply->value;
    }

    /**
     * @return array{
     *     summary: string,
     *     actors: list<array{id: int, name: string}>,
     *     target: array{postId: int, commentId: int, replyId: int|null}
     * }
     */
    public function toArray(User $user): array
    {
        return [
            'summary' => TranslatedText::of('notification/center.summaries.reply_to_comment', [
                'actor' => $this->actorName,
            ]),
            'actors' => [
                [
                    'id' => $this->actorId,
                    'name' => $this->actorName,
                ],
            ],
            'target' => [
                'postId' => $this->postId,
                'commentId' => $this->commentId,
                'replyId' => $this->replyId,
            ],
        ];
    }
}
