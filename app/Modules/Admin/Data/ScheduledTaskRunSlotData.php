<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use Spatie\LaravelData\Data;

/**
 * One time a scheduled task was due, in the application time, and what happened to it.
 */
final class ScheduledTaskRunSlotData extends Data
{
    public function __construct(
        public string $dueAt,
        public ScheduledTaskRunSlotStatus $status,
    ) {}
}
