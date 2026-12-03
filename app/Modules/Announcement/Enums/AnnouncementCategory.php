<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Enums;

use App\Support\Translation\TranslatedText;

enum AnnouncementCategory: string
{
    case Feature = 'feature';

    case Maintenance = 'maintenance';

    case Security = 'security';

    case Community = 'community';

    /**
     * Readable name shown in the admin panel, in the panel's current language.
     */
    public function label(): string
    {
        return TranslatedText::of('admin/announcements.options.category.'.$this->value);
    }
}
