<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * How often a scheduled task is due, worked out from its cron expression over a week.
 */
enum ScheduledTaskFrequency: string
{
    case SeveralTimesADay = 'several_times_a_day';

    case Daily = 'daily';

    case LessThanDaily = 'less_than_daily';

    public function label(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.frequencies.'.$this->value);
    }
}
