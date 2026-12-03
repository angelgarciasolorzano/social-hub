<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Enums;

enum AnnouncementReviewAction: string
{
    case Submitted = 'submitted';

    case Approved = 'approved';

    case Rejected = 'rejected';

    case Resubmitted = 'resubmitted';

    /**
     * The stored values of the actions that send an announcement to review: the first submission and every resubmission.
     *
     * @return list<string>
     */
    public static function submissionValues(): array
    {
        return [
            self::Submitted->value,
            self::Resubmitted->value,
        ];
    }
}
