<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;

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

    /**
     * The icon of the status, each with a shape of its own so the marks do not depend on the color.
     */
    public function icon(): Heroicon
    {
        return match ($this) {
            self::Finished => Heroicon::CheckCircle,
            self::Failed => Heroicon::XCircle,
            self::Missed => Heroicon::ExclamationTriangle,
            self::Skipped => Heroicon::MinusCircle,
            self::Running => Heroicon::ArrowPath,
            self::Pending => Heroicon::Clock,
            self::NoData => Heroicon::QuestionMarkCircle,
        };
    }

    /**
     * @return 'success'|'danger'|'warning'|'gray'
     */
    public function tone(): string
    {
        return match ($this) {
            self::Finished => 'success',
            self::Failed => 'danger',
            self::Missed => 'warning',
            default => 'gray',
        };
    }
}
