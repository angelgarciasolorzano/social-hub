<?php

declare(strict_types=1);

namespace App\Modules\Notification\Notifications;

use App\Modules\Notification\Enums\NotificationType;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class CommentedOnPostNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private int $actorId,
        private string $actorName,
        private int $postId,
        private int $commentId,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $user): array
    {
        return ['database', 'broadcast'];
    }

    public function databaseType(User $user): string
    {
        return NotificationType::CommentOnPost->value;
    }

    public function broadcastType(): string
    {
        return NotificationType::CommentOnPost->value;
    }

    /**
     * @return array{
     *     summary: string,
     *     actors: list<array{id: int, name: string}>,
     *     target: array{postId: int, commentId: int}
     * }
     */
    public function toArray(User $user): array
    {
        return [
            'summary' => TranslatedText::of('notification/center.summaries.comment_on_post', [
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
            ],
        ];
    }
}
