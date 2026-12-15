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
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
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
use Spatie\Translatable\Attributes\Translatable;
use Spatie\Translatable\HasTranslations;

/**
 * A system announcement shown in the application between its start and end dates. Its title, body and button label
 * hold one text per language and read in the application's language, falling back to the language it was written in.
 *
 * @property int $id
 * @property PreferredLocale $source_locale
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
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 * @property-read Collection<int, User> $clickedBy
 * @property-read Collection<int, User> $dismissedBy
 * @property-read Collection<int, AnnouncementReview> $reviews
 *
 * @mixin IdeHelperAnnouncement
 */
#[UseFactory(AnnouncementFactory::class)]
#[UsePolicy(AnnouncementPolicy::class)]
#[Translatable(self::TRANSLATABLE_ATTRIBUTES)]
#[Fillable([
    'source_locale',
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
    'created_by',
])]
class Announcement extends Model implements HasMedia
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    use HasTranslations {
        HasTranslations::setAttribute as setTranslatableAttribute;
    }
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
     * The texts that hold one translation per language.
     *
     * @var list<string>
     */
    public const array TRANSLATABLE_ATTRIBUTES = ['title', 'body', 'button_label'];

    /**
     * The maximum length of the title, shared by the migration and the admin form.
     */
    public const int TITLE_MAX_LENGTH = 120;

    /**
     * The maximum length of the button label, shared by the migration and the admin form.
     */
    public const int BUTTON_LABEL_MAX_LENGTH = 40;

    /**
     * The model's default attribute values: a new announcement is written in Spanish unless it says otherwise.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'source_locale' => 'es',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'source_locale' => PreferredLocale::class,
            'type' => AnnouncementType::class,
            'category' => AnnouncementCategory::class,
            'audience' => AnnouncementAudience::class,
            'display' => AnnouncementDisplay::class,
            'status' => AnnouncementStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * Set an attribute. A translatable text without any filled translation is stored as null, so a missing button
     * label stays null instead of becoming an empty translation, a single text is the one in the language the
     * announcement was written in, and an array of translations replaces the stored ones, so a language left out of it
     * is removed.
     *
     * @param  string  $key
     */
    #[Override]
    public function setAttribute($key, mixed $value): mixed
    {
        if (! $this->isTranslatableAttribute($key)) {
            return $this->setTranslatableAttribute($key, $value);
        }

        if (! $this->hasFilledTranslation($value)) {
            $this->attributes[$key] = null;

            return $this;
        }

        if (\is_string($value)) {
            return $this->setTranslation($key, $this->source_locale->value, $value);
        }

        $this->attributes[$key] = null;

        return $this->setTranslatableAttribute($key, $value);
    }

    /**
     * Whether an attribute still holds its stored value. Translated texts compare by their translations, not by their
     * JSON text: the database returns it formatted differently from how it is written, and the same texts in another
     * order are no change.
     *
     * @param  string  $key
     */
    #[Override]
    public function originalIsEquivalent($key): bool
    {
        if (! $this->isTranslatableAttribute($key) || ! \array_key_exists($key, $this->original)) {
            return parent::originalIsEquivalent($key);
        }

        $translations = $this->translationsFromJson($this->attributes[$key] ?? null);
        $originalTranslations = $this->translationsFromJson($this->original[$key]);

        ksort($translations);
        ksort($originalTranslations);

        return $translations === $originalTranslations;
    }

    /**
     * The language a translation falls back to when the requested one is missing: the one the announcement was
     * written in.
     */
    public function getFallbackLocale(): string
    {
        return $this->source_locale->value;
    }

    /**
     * The language the announcement is shown in: the application's language when it has a translation, otherwise
     * the language it was written in.
     */
    public function displayedLocale(): string
    {
        $applicationLocale = $this->getLocale();

        if (\in_array($applicationLocale, $this->getTranslatedLocales('title'), true)) {
            return $applicationLocale;
        }

        return $this->source_locale->value;
    }

    /**
     * The languages of the application the announcement has no title in yet.
     *
     * @return list<PreferredLocale>
     */
    public function missingLocales(): array
    {
        $translatedLocales = $this->getTranslatedLocales('title');

        return array_values(array_filter(
            PreferredLocale::cases(),
            fn (PreferredLocale $preferredLocale): bool => ! \in_array($preferredLocale->value, $translatedLocales, true),
        ));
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
     * Whether the announcement shows a button: a link and a label in at least one language.
     */
    public function hasButton(): bool
    {
        return $this->button_url !== null && $this->getTranslations('button_label') !== [];
    }

    /**
     * The announcements that compete with this one for its presentation, the earliest first; none once this one ended,
     * since it no longer competes with anything. See `overlappingInSlot()`.
     *
     * @return Collection<int, static>
     */
    public function overlappingAnnouncements(): Collection
    {
        if ($this->ends_at instanceof CarbonImmutable && ! $this->ends_at->isAfter(now())) {
            return new Collection;
        }

        return static::query()
            ->overlappingInSlot($this->display, $this->starts_at, $this->ends_at, $this->id)
            ->oldest('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The body as HTML that is safe to render: the rich editor output passed through Filament's
     * renderer, which drops unknown markup and sanitizes scripts, handlers and unsafe links. Without a language it is
     * the body the application shows; with one, the body in exactly that language, empty when it has no translation.
     */
    public function safeBodyHtml(?string $locale = null): string
    {
        $body = $locale === null ? $this->body : $this->getTranslationWithoutFallback('body', $locale);

        return RichContentRenderer::make(\is_string($body) ? $body : '')->toHtml();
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
     * Get the users who clicked the announcement's button; only the first click of each user is kept.
     *
     * @return BelongsToMany<User, $this, AnnouncementClick>
     */
    public function clickedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, AnnouncementClick::class)
            ->withPivot('created_at');
    }

    /**
     * Get the users who dismissed the announcement.
     *
     * @return BelongsToMany<User, $this, AnnouncementDismissal>
     */
    public function dismissedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, AnnouncementDismissal::class)
            ->withPivot('created_at');
    }

    /**
     * Limit the query to the approved announcements, the only ones the application can show.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function approved(Builder $builder): void
    {
        $builder->where('status', AnnouncementStatus::Approved->value);
    }

    /**
     * Limit the query to the announcements waiting for a reviewer's decision.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function inReview(Builder $builder): void
    {
        $builder->where('status', AnnouncementStatus::InReview->value);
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
     * Limit the query to the announcements that compete with the given schedule for a presentation that shows a
     * single announcement at a time: the same presentation, a schedule that crosses the given one (a missing end runs
     * forever), not ended yet, and approved or in review, since drafts and rejected announcements are never shown.
     * A presentation that shows several announcements at once, like the notice stack, never overlaps. Audiences are
     * not compared: every pair of audiences of one presentation shares viewers, since a signed-in user sees the
     * announcements for everyone, for signed-in users and, without two-factor authentication, for users without it.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function overlappingInSlot(
        Builder $builder,
        AnnouncementDisplay $announcementDisplay,
        CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        ?int $exceptId = null,
    ): void {
        if ($announcementDisplay->maxVisible() > 1) {
            $builder->whereKey([]);

            return;
        }

        $now = now();

        $builder
            ->where('display', $announcementDisplay->value)
            ->whereIn('status', [AnnouncementStatus::Approved->value, AnnouncementStatus::InReview->value])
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
     * The translations a stored JSON text holds, or none when it is null.
     *
     * @return array<array-key, mixed>
     */
    private function translationsFromJson(mixed $storedValue): array
    {
        if (! \is_string($storedValue)) {
            return [];
        }

        $translations = json_decode($storedValue, true, flags: JSON_THROW_ON_ERROR);

        return \is_array($translations) ? $translations : [];
    }

    /**
     * Whether a value given for a translatable text holds at least one filled text: a string, or an array of
     * translations with a filled one.
     */
    private function hasFilledTranslation(mixed $value): bool
    {
        if (! \is_array($value)) {
            return filled($value);
        }

        return array_filter($value, filled(...)) !== [];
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
