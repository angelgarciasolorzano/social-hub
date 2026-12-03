<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;

/**
 * How an announcement's type, status and presentation look in the panel: the badge colors, labels and icons the
 * table, the detail, the preview and the widgets share.
 */
trait DescribesAnnouncementPresentation
{
    /**
     * The badge color of each announcement type, matching how severe it is.
     */
    public static function typeColor(AnnouncementType $announcementType): string
    {
        return match ($announcementType) {
            AnnouncementType::Info => 'info',
            AnnouncementType::Warning => 'warning',
            AnnouncementType::Critical => 'danger',
        };
    }

    /**
     * Resolve an announcement's raw status without casting an unknown database value.
     */
    public static function statusForRecord(Announcement $announcement): ?AnnouncementStatus
    {
        $rawStatus = $announcement->getRawOriginal('status');

        return \is_string($rawStatus) ? AnnouncementStatus::tryFrom($rawStatus) : null;
    }

    /**
     * Translate a valid announcement status for its badge.
     */
    public static function statusLabel(?AnnouncementStatus $announcementStatus): ?string
    {
        if (! $announcementStatus instanceof AnnouncementStatus) {
            return null;
        }

        return self::statusText($announcementStatus);
    }

    /**
     * Select the badge tone from the status enum case.
     */
    public static function statusColor(?AnnouncementStatus $announcementStatus): string
    {
        return match ($announcementStatus) {
            null, AnnouncementStatus::Draft => 'gray',
            AnnouncementStatus::InReview => 'warning',
            AnnouncementStatus::Approved => 'success',
            AnnouncementStatus::Rejected => 'danger',
        };
    }

    /**
     * The icon shown next to each presentation.
     */
    public static function displayIcon(AnnouncementDisplay $announcementDisplay): Heroicon
    {
        return match ($announcementDisplay) {
            AnnouncementDisplay::Toast => Heroicon::OutlinedChatBubbleBottomCenterText,
            AnnouncementDisplay::Card => Heroicon::OutlinedSparkles,
            AnnouncementDisplay::Feed => Heroicon::OutlinedNewspaper,
            AnnouncementDisplay::Dialog => Heroicon::OutlinedWindow,
            AnnouncementDisplay::Banner => Heroicon::OutlinedMegaphone,
        };
    }

    /**
     * Every status keyed by its stored value, for the status filter.
     *
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $statusOptions = [];

        foreach (AnnouncementStatus::cases() as $announcementStatus) {
            $statusOptions[$announcementStatus->value] = self::statusText($announcementStatus);
        }

        return $statusOptions;
    }

    /**
     * The translated name of a status.
     */
    private static function statusText(AnnouncementStatus $announcementStatus): string
    {
        return TranslatedText::of('admin/announcements.options.status.'.$announcementStatus->value);
    }
}
