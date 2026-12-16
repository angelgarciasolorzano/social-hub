<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * The state of one health check or scheduled task. `message` is what its last run reported and `since` when the
 * problem started; both are null when it has no problem, and `message` also when the run reported none. `subject`
 * is what the problem is about when a target can have several at once (a table's name).
 */
final class MonitoringStateData extends Data
{
    public function __construct(
        public MonitoringTargetType $targetType,
        public string $targetKey,
        public MonitoringState $state,
        public ?string $message = null,
        public ?CarbonImmutable $since = null,
        public ?string $subject = null,
    ) {}
}
