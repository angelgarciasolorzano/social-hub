<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Database\Factories;

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Override;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Announcement>
     */
    #[Override]
    protected $model = Announcement::class;

    /**
     * Mark factory announcements as approved so they represent content that can be shown in the application.
     */
    public function configure(): static
    {
        return $this->withStatus(AnnouncementStatus::Approved);
    }

    /**
     * Define the model's default state: an active toast for everyone written in Spanish, without a
     * button.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<Announcement>, mixed>
     */
    public function definition(): array
    {
        return [
            'source_locale' => PreferredLocale::SPANISH,
            'title' => [PreferredLocale::SPANISH->value => fake()->sentence(4)],
            'body' => [PreferredLocale::SPANISH->value => '<p>'.fake()->paragraph().'</p>'],
            'type' => fake()->randomElement(AnnouncementType::cases()),
            'category' => AnnouncementCategory::Feature,
            'audience' => AnnouncementAudience::All,
            'display' => AnnouncementDisplay::Toast,
            'starts_at' => now()->subDays(random_int(1, 5)),
            'ends_at' => now()->addDays(random_int(1, 10)),
            'button_label' => null,
            'button_url' => null,
            'created_by' => User::factory(),
        ];
    }

    /**
     * An announcement that starts in the future.
     */
    public function scheduled(): static
    {
        return $this->state(function (): array {
            $startsAt = now()->addDays(random_int(1, 5));

            return [
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addDays(random_int(1, 10)),
            ];
        });
    }

    /**
     * An announcement that already started and has not ended yet.
     */
    public function active(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays(random_int(1, 5)),
            'ends_at' => now()->addDays(random_int(1, 10)),
        ]);
    }

    /**
     * An announcement whose end date already passed.
     */
    public function expired(): static
    {
        return $this->state(function (): array {
            $endsAt = now()->subDays(random_int(1, 5));

            return [
                'starts_at' => $endsAt->subDays(random_int(1, 10)),
                'ends_at' => $endsAt,
            ];
        });
    }

    /**
     * An announcement with the given type.
     */
    public function ofType(AnnouncementType $announcementType): static
    {
        return $this->state(fn (): array => [
            'type' => $announcementType,
        ]);
    }

    /**
     * An announcement with a call-to-action button whose link passes the admin form rules.
     */
    public function withButton(): static
    {
        return $this->state(fn (): array => [
            'button_label' => [PreferredLocale::SPANISH->value => 'Más información'],
            'button_url' => 'https://'.fake()->domainName().'/'.fake()->slug(),
        ]);
    }

    /**
     * An announcement shown as a dialog instead of a toast.
     */
    public function asDialog(): static
    {
        return $this->state(fn (): array => [
            'display' => AnnouncementDisplay::Dialog,
        ]);
    }

    /**
     * An announcement shown as a card in the bottom corner of every page.
     */
    public function asCard(): static
    {
        return $this->state(fn (): array => [
            'display' => AnnouncementDisplay::Card,
        ]);
    }

    /**
     * An announcement shown as a card at the top of the home feed.
     */
    public function asFeedCard(): static
    {
        return $this->state(fn (): array => [
            'display' => AnnouncementDisplay::Feed,
        ]);
    }

    /**
     * An announcement shown as the guest banner of the landing page, which always targets everyone.
     */
    public function asBanner(): static
    {
        return $this->state(fn (): array => [
            'display' => AnnouncementDisplay::Banner,
            'audience' => AnnouncementAudience::All,
        ]);
    }

    /**
     * An announcement filed under the given category.
     */
    public function ofCategory(AnnouncementCategory $announcementCategory): static
    {
        return $this->state(fn (): array => [
            'category' => $announcementCategory,
        ]);
    }

    /**
     * An announcement written in the given language, with the default texts moved to it.
     */
    public function sourceLocale(PreferredLocale $preferredLocale): static
    {
        return $this->state(fn (array $attributes): array => [
            'source_locale' => $preferredLocale,
            ...array_map(
                fn (mixed $translations): mixed => \is_array($translations) && count($translations) === 1
                    ? [$preferredLocale->value => reset($translations)]
                    : $translations,
                array_intersect_key($attributes, array_flip(['title', 'body', 'button_label'])),
            ),
        ]);
    }

    /**
     * An announcement with a translation into the given language.
     *
     * @param  array{title: string, body: string, button_label?: string}  $texts
     */
    public function withTranslation(PreferredLocale $preferredLocale, array $texts): static
    {
        return $this->afterMaking(function (Announcement $announcement) use ($preferredLocale, $texts): void {
            foreach ($texts as $attribute => $text) {
                $announcement->setTranslation($attribute, $preferredLocale->value, $text);
            }
        });
    }

    /**
     * An announcement shown to the given audience.
     */
    public function forAudience(AnnouncementAudience $announcementAudience): static
    {
        return $this->state(fn (): array => [
            'audience' => $announcementAudience,
        ]);
    }

    /**
     * An announcement created by the given administrator.
     */
    public function createdBy(User $user): static
    {
        return $this->state(fn (): array => [
            'created_by' => $user->id,
        ]);
    }

    /**
     * An announcement with the given approval status.
     */
    public function withStatus(AnnouncementStatus $announcementStatus): static
    {
        return $this->afterMaking(function (Announcement $announcement) use ($announcementStatus): void {
            $announcement->forceFill(['status' => $announcementStatus]);
        });
    }

    /**
     * An announcement dismissed by the given users, each one once, at some moment of its life so far.
     *
     * @param  list<User>  $users
     */
    public function dismissedBy(array $users): static
    {
        return $this->afterCreating(function (Announcement $announcement) use ($users): void {
            $this->recordUsersOn($announcement, $announcement->dismissedBy(), $users);
        });
    }

    /**
     * An announcement whose button was clicked by the given users, each one once, at some moment of its life so far.
     *
     * @param  list<User>  $users
     */
    public function clickedBy(array $users): static
    {
        return $this->afterCreating(function (Announcement $announcement) use ($users): void {
            $this->recordUsersOn($announcement, $announcement->clickedBy(), $users);
        });
    }

    /**
     * Attach each user once to a relation of the announcement, with a date between its start and now, or its end
     * when it already ended.
     *
     * @template TPivot of AnnouncementClick|AnnouncementDismissal
     *
     * @param  BelongsToMany<User, Announcement, TPivot>  $belongsToMany
     * @param  list<User>  $users
     */
    private function recordUsersOn(Announcement $announcement, BelongsToMany $belongsToMany, array $users): void
    {
        $latestMoment = $announcement->ends_at?->isPast() === true ? $announcement->ends_at : CarbonImmutable::now();
        $latestMoment = $latestMoment->max($announcement->starts_at);

        $pivotRows = [];

        foreach ($users as $user) {
            $pivotRows[$user->id] = [
                'created_at' => CarbonImmutable::instance(fake()->dateTimeBetween($announcement->starts_at, $latestMoment)),
            ];
        }

        $belongsToMany->syncWithoutDetaching($pivotRows);
    }
}
