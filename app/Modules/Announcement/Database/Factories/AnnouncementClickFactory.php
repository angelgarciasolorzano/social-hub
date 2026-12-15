<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Database\Factories;

use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<AnnouncementClick>
 */
class AnnouncementClickFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<AnnouncementClick>
     */
    #[Override]
    protected $model = AnnouncementClick::class;

    /**
     * Define a click made now on the button of an announcement that has one.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<AnnouncementClick>, mixed>
     */
    public function definition(): array
    {
        /** @var AnnouncementFactory $announcementFactory */
        $announcementFactory = Announcement::factory();

        return [
            'announcement_id' => $announcementFactory->withButton(),
            'user_id' => User::factory(),
            'created_at' => now(),
        ];
    }
}
