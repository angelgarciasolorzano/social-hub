<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Database\Factories;

use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<AnnouncementDismissal>
 */
class AnnouncementDismissalFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<AnnouncementDismissal>
     */
    #[Override]
    protected $model = AnnouncementDismissal::class;

    /**
     * Define a dismissal made now.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<AnnouncementDismissal>, mixed>
     */
    public function definition(): array
    {
        return [
            'announcement_id' => Announcement::factory(),
            'user_id' => User::factory(),
            'created_at' => now(),
        ];
    }
}
