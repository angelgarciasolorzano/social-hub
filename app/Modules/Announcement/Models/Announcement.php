<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Models;

use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Policies\AnnouncementPolicy;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A system announcement shown as a banner in the application between its start and end dates.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property AnnouncementType $type
 * @property AnnouncementCategory $category
 * @property AnnouncementAudience $audience
 * @property AnnouncementDisplay $display
 * @property AnnouncementStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property string|null $button_label
 * @property string|null $button_url
 * @property bool $is_dismissible
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 * @property-read Collection<int, User> $dismissedBy
 * @property-read Collection<int, AnnouncementReview> $reviews
 *
 * @mixin IdeHelperAnnouncement
 */
#[UseFactory(AnnouncementFactory::class)]
#[UsePolicy(AnnouncementPolicy::class)]
#[Fillable([
    'title',
    'body',
    'type',
    'category',
    'audience',
    'display',
    'starts_at',
    'ends_at',
    'button_label',
    'button_url',
    'is_dismissible',
    'created_by',
])]
class Announcement extends Model implements HasMedia
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    use InteractsWithMedia;

    /**
     * The morph name used for polymorphic relations.
     */
    public const string MORPH_NAME = 'announcement';

    /**
     * The media collection that holds the optional banner image.
     */
    public const string IMAGE_MEDIA_COLLECTION = 'announcement_image';

    /**
     * The maximum length of the title, shared by the migration and the admin form.
     */
    public const int TITLE_MAX_LENGTH = 120;

    /**
     * The maximum length of the button label, shared by the migration and the admin form.
     */
    public const int BUTTON_LABEL_MAX_LENGTH = 40;

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => AnnouncementType::class,
            'category' => AnnouncementCategory::class,
            'audience' => AnnouncementAudience::class,
            'display' => AnnouncementDisplay::class,
            'status' => AnnouncementStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_dismissible' => 'boolean',
        ];
    }

    /**
     * Register the media collections of the announcement.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGE_MEDIA_COLLECTION)->singleFile();
    }

    /**
     * Whether the announcement is running now, the in-memory twin of the `running` scope.
     */
    public function isRunning(): bool
    {
        $now = now();

        return ! $this->starts_at->isAfter($now)
            && ($this->ends_at === null || $this->ends_at->isAfter($now));
    }

    /**
     * The body as HTML that is safe to render: the rich editor output passed through Filament's
     * renderer, which drops unknown markup and sanitizes scripts, handlers and unsafe links.
     */
    public function safeBodyHtml(): string
    {
        return RichContentRenderer::make($this->body)->toHtml();
    }

    /**
     * Get the administrator who created the announcement, null once that account is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the review history in chronological order.
     *
     * @return HasMany<AnnouncementReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(AnnouncementReview::class)
            ->oldest()
            ->orderBy('id');
    }

    /**
     * Get the users who dismissed the announcement.
     *
     * @return BelongsToMany<User, $this>
     */
    public function dismissedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_dismissals')
            ->withPivot('created_at');
    }

    /**
     * Limit the query to the announcements that start in the future.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function scheduled(Builder $builder): void
    {
        $builder->where('starts_at', '>', now());
    }

    /**
     * Limit the query to the announcements running now: started, and without end or ending later.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function running(Builder $query): void
    {
        $now = now();

        $query
            ->where('starts_at', '<=', $now)
            ->where(fn (Builder $builder): Builder => $builder
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', $now));
    }

    /**
     * Limit the query to the announcements whose end date already passed.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function ended(Builder $builder): void
    {
        $builder->where('ends_at', '<=', now());
    }

    /**
     * Limit the query to the announcements shown as a dialog.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function dialogs(Builder $builder): void
    {
        $builder->where('display', AnnouncementDisplay::Dialog);
    }

    /**
     * Limit the query to the dialogs whose schedule crosses the given one (a missing end runs forever), leaving out
     * the ones that already ended and the given announcement. Audiences are not compared: every pair of audiences
     * shares viewers, since a signed-in user sees the announcements for everyone, for signed-in users and, without
     * two-factor authentication, for users without it.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function dialogsOverlapping(
        Builder $builder,
        CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        ?int $exceptId = null,
    ): void {
        $now = now();

        $this->dialogs($builder);

        $builder
            ->where(fn (Builder $builder): Builder => $builder
                ->whereNull('ends_at')
                ->orWhere(fn (Builder $builder): Builder => $builder
                    ->where('ends_at', '>', $startsAt)
                    ->where('ends_at', '>', $now)))
            ->when($endsAt instanceof CarbonImmutable, fn (Builder $builder): Builder => $builder->where('starts_at', '<', $endsAt))
            ->when($exceptId !== null, fn (Builder $builder): Builder => $builder->whereKeyNot($exceptId));
    }

    /**
     * Limit the query to the announcements running now for the given visitor's audience and presentation,
     * whether or not they dismissed them: a guest only gets the presentations meant for guests (the banner),
     * and a signed-in user every other one.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function availableTo(Builder $builder, ?User $user): void
    {
        $this->running($builder);

        $builder
            ->where('status', AnnouncementStatus::Approved->value)
            ->whereIn('audience', array_map(
                fn (AnnouncementAudience $announcementAudience): string => $announcementAudience->value,
                $this->audiencesFor($user),
            ))
            ->whereIn('display', array_map(
                fn (AnnouncementDisplay $announcementDisplay): string => $announcementDisplay->value,
                $this->displaysFor($user),
            ));
    }

    /**
     * Limit the query to the announcements the given user may dismiss: dismissible and available to them.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function dismissibleBy(Builder $builder, User $user): void
    {
        $this->availableTo($builder, $user);

        $builder->where('is_dismissible', true);
    }

    /**
     * Limit the query to the announcements the given visitor should see now, the most severe first:
     * available to them and not dismissed by them.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        $this->availableTo($query, $user);

        if ($user instanceof User) {
            $query->whereDoesntHave('dismissedBy', fn (Builder $builder): Builder => $builder->whereKey($user->getKey()));
        }

        $severityCases = [];
        $severityBindings = [];

        foreach (AnnouncementType::cases() as $announcementType) {
            $severityCases[] = 'when ? then ?';
            $severityBindings[] = $announcementType->value;
            $severityBindings[] = $announcementType->severity();
        }

        $query
            ->orderByRaw('case type '.implode(' ', $severityCases).' else 0 end desc', $severityBindings)
            ->latest('starts_at')
            ->orderByDesc('id');
    }

    /**
     * The announcements the given visitor sees now, the most severe first, with their image loaded: at most
     * `AnnouncementDisplay::maxVisible()` of each presentation, so a long list of toasts never hides the only dialog.
     *
     * @return Collection<int, self>
     */
    public static function shownTo(?User $user): Collection
    {
        $shownPerDisplay = [];

        return self::query()
            ->visibleTo($user)
            ->with('media')
            ->get()
            ->filter(function (self $announcement) use (&$shownPerDisplay): bool {
                $displayValue = $announcement->display->value;
                $shownPerDisplay[$displayValue] = ($shownPerDisplay[$displayValue] ?? 0) + 1;

                return $shownPerDisplay[$displayValue] <= $announcement->display->maxVisible();
            })
            ->values();
    }

    /**
     * The presentations the given visitor can see: the ones for guests when signed out, the rest when signed in.
     *
     * @return list<AnnouncementDisplay>
     */
    private function displaysFor(?User $user): array
    {
        return array_values(array_filter(
            AnnouncementDisplay::cases(),
            fn (AnnouncementDisplay $announcementDisplay): bool => $announcementDisplay->isForGuests() === ! $user instanceof User,
        ));
    }

    /**
     * The audiences that include the given visitor; a guest only belongs to everyone.
     *
     * @return list<AnnouncementAudience>
     */
    private function audiencesFor(?User $user): array
    {
        if (! $user instanceof User) {
            return [AnnouncementAudience::All];
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return [AnnouncementAudience::All, AnnouncementAudience::Authenticated];
        }

        return AnnouncementAudience::cases();
    }
}
