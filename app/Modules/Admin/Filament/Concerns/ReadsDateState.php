<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Reads the date a form field or a table filter holds, whether it is a date object or the text the picker sends.
 */
trait ReadsDateState
{
    /**
     * The chosen date, or null when the state holds none.
     */
    protected static function dateFrom(mixed $state): ?CarbonImmutable
    {
        if ($state instanceof DateTimeInterface) {
            return CarbonImmutable::instance($state);
        }

        return \is_string($state) && $state !== '' ? CarbonImmutable::parse($state) : null;
    }
}
