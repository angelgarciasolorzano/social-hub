<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementType;

/**
 * The options the form's fields and the table's filters offer for each announcement enum, in the order of its cases.
 */
trait DescribesAnnouncementOptions
{
    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        return self::optionsFrom(AnnouncementType::cases());
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        return self::optionsFrom(AnnouncementCategory::cases());
    }

    /**
     * @return array<string, string>
     */
    private static function displayOptions(): array
    {
        return self::optionsFrom(AnnouncementDisplay::cases());
    }

    /**
     * @return array<string, string>
     */
    private static function audienceOptions(): array
    {
        return self::optionsFrom(AnnouncementAudience::cases());
    }

    /**
     * When to choose each presentation, shown under its option in the form.
     *
     * @return array<string, string>
     */
    private static function displayDescriptions(): array
    {
        $displayDescriptions = [];

        foreach (AnnouncementDisplay::cases() as $announcementDisplay) {
            $displayDescriptions[$announcementDisplay->value] = $announcementDisplay->description();
        }

        return $displayDescriptions;
    }

    /**
     * Each case's readable label keyed by its stored value.
     *
     * @param  list<AnnouncementType>|list<AnnouncementCategory>|list<AnnouncementDisplay>|list<AnnouncementAudience>  $cases
     * @return array<string, string>
     */
    private static function optionsFrom(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
