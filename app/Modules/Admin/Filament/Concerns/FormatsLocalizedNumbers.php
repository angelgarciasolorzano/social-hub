<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;

/**
 * Writes numbers, percentages and file sizes in the panel's language, so a page uses one decimal separator
 * everywhere. File sizes need it the most: `Number::fileSize()` takes no locale and always writes them in English.
 */
trait FormatsLocalizedNumbers
{
    public static function formattedNumber(int|float $number, int $maxPrecision = 0): string
    {
        return (string) Number::format($number, maxPrecision: $maxPrecision, locale: App::getLocale());
    }

    /**
     * The percentage with its sign, from a value between 0 and 100.
     */
    public static function formattedPercentage(int|float $percentage, int $maxPrecision = 1): string
    {
        return (string) Number::percentage($percentage, maxPrecision: $maxPrecision, locale: App::getLocale());
    }

    /**
     * The size in the largest unit that fits it, from a number of bytes.
     */
    public static function formattedFileSize(int|float $bytes, int $maxPrecision = 1): string
    {
        return Number::withLocale(
            App::getLocale(),
            static fn (): string => Number::fileSize($bytes, maxPrecision: $maxPrecision),
        );
    }
}
