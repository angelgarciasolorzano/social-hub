<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * What happened at a time a scheduled task was due. `Missed` is a grace time that ended without a start or a skip and
 * `Pending` one that has not ended yet. `NoData` is what the history cannot tell: the task was not registered yet,
 * the history of that time is already deleted, or the run started and its end was never recorded.
 */
enum ScheduledTaskRunSlotStatus: string
{
    case Finished = 'finished';

    case Failed = 'failed';

    case Missed = 'missed';

    case Skipped = 'skipped';

    case Running = 'running';

    case Pending = 'pending';

    case NoData = 'no_data';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.components.run_strip.results.'.$this->value);
    }
}
