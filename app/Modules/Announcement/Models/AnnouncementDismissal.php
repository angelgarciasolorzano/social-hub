<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Models;

use App\Modules\Announcement\Database\Factories\AnnouncementDismissalFactory;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Override;

/**
 * A signed-in user closing an announcement, recorded once per user.
 *
 * @property int $id
 * @property int $announcement_id
 * @property int $user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Announcement $announcement
 * @property-read User $user
 *
 * @mixin IdeHelperAnnouncementDismissal
 */
#[UseFactory(AnnouncementDismissalFactory::class)]
#[Table(name: 'announcement_dismissals')]
class AnnouncementDismissal extends Pivot
{
    /** @use HasFactory<AnnouncementDismissalFactory> */
    use HasFactory;

    /**
     * The row has a creation time but is never updated.
     */
    public const null UPDATED_AT = null;

    /**
     * The table has its own auto-incrementing id.
     *
     * @var bool
     */
    #[Override]
    public $incrementing = true;

    /**
     * Leave `updated_at` unset: the table has no such column, and a pivot would otherwise take the column of its parent
     * model, the announcement.
     *
     * @param  mixed  $value
     */
    #[Override]
    public function setUpdatedAt($value): static
    {
        return $this;
    }

    /**
     * Get the announcement.
     *
     * @return BelongsTo<Announcement, $this>
     */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    /**
     * Get the user.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
