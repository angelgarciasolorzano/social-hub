<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Enums;

use App\Support\Translation\TranslatedText;

enum AnnouncementDisplay: string
{
    case Toast = 'toast';

    case Card = 'card';

    case Feed = 'feed';

    case Dialog = 'dialog';

    case Banner = 'banner';

    /**
     * Readable name shown in the admin panel, in the panel's current language.
     */
    public function label(): string
    {
        return TranslatedText::of('admin/announcements.options.display.'.$this->value);
    }

    /**
     * When to choose this presentation, shown under each option of the admin form.
     */
    public function description(): string
    {
        return TranslatedText::of('admin/announcements.options.display.'.$this->value.'_description');
    }

    /**
     * How many announcements of this presentation a visitor sees at the same time.
     */
    public function maxVisible(): int
    {
        return match ($this) {
            self::Toast => 3,
            self::Card, self::Feed, self::Dialog, self::Banner => 1,
        };
    }

    /**
     * Whether only guests see this presentation; signed-in users never do.
     */
    public function isForGuests(): bool
    {
        return $this === self::Banner;
    }
}
