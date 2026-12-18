<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One group of facts about the system (its versions, its drivers...) with its rows, already in the current language.
 * `tone` says how good a value is, and `checkedAt` when a service was last checked; it is null for the rest.
 *
 * @phpstan-type SystemInformationRow array{key: string, label: string, value: string, tone: self::TONE_*, checkedAt: CarbonImmutable|null}
 */
final class SystemInformationData extends Data
{
    public const string TONE_NEUTRAL = 'neutral';

    public const string TONE_SUCCESS = 'success';

    public const string TONE_WARNING = 'warning';

    public const string TONE_DANGER = 'danger';

    /**
     * @param  list<SystemInformationRow>  $rows
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $rows,
    ) {}
}
