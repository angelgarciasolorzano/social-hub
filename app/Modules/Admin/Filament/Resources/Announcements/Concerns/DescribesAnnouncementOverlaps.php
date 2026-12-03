<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The pieces of the warnings about announcements that compete for the same presentation, shared by the form, the
 * detail and the approval.
 */
trait DescribesAnnouncementOverlaps
{
    /**
     * The dates an announcement is shown, for the overlap warnings of the form, the detail and the approval.
     */
    public static function overlapDates(Announcement $announcement): string
    {
        $startsAt = $announcement->starts_at->isoFormat('lll');

        return $announcement->ends_at instanceof CarbonImmutable
            ? TranslatedText::of('admin/announcements.overlap.dates', ['start' => $startsAt, 'end' => $announcement->ends_at->isoFormat('lll')])
            : TranslatedText::of('admin/announcements.overlap.dates_open', ['start' => $startsAt]);
    }

    /**
     * The title of a competing announcement, escaped and in bold, ready for a warning's HTML.
     */
    private static function overlapTitle(Announcement $announcement): string
    {
        return '<strong>'.e($announcement->title).'</strong>';
    }

    /**
     * The name of a presentation in lowercase, to read inside a sentence. It is not escaped: whoever builds HTML
     * with it escapes it.
     */
    private static function overlapDisplayName(AnnouncementDisplay $announcementDisplay): string
    {
        return Str::lower($announcementDisplay->label());
    }
}
