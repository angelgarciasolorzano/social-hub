<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;

/**
 * The concern's methods, through an anonymous class that uses it, with the panel in the given language.
 *
 * @return array{number: Closure(int|float, int=): string, percentage: Closure(int|float, int=): string, fileSize: Closure(int|float, int=): string}
 */
function localizedNumberFormatter(PreferredLocale $preferredLocale): array
{
    App::setLocale($preferredLocale->value);

    $formatter = new class
    {
        use FormatsLocalizedNumbers;
    };

    return [
        'number' => $formatter::formattedNumber(...),
        'percentage' => $formatter::formattedPercentage(...),
        'fileSize' => $formatter::formattedFileSize(...),
    ];
}

it('writes file sizes with the decimal separator of the panel language', function (PreferredLocale $preferredLocale, string $expectedSize): void {
    expect(localizedNumberFormatter($preferredLocale)['fileSize'](75_287_757))->toBe($expectedSize);
})->with([
    'English' => [PreferredLocale::ENGLISH, '71.8 MB'],
    'Spanish' => [PreferredLocale::SPANISH, '71,8 MB'],
]);

it('picks the unit that fits the size', function (int $bytes, string $expectedSize): void {
    expect(localizedNumberFormatter(PreferredLocale::SPANISH)['fileSize']($bytes))->toBe($expectedSize);
})->with([
    'zero' => [0, '0 B'],
    'under one kilobyte' => [500, '500 B'],
    'whole kilobytes' => [2_048, '2 KB'],
    'over one gigabyte' => [1_610_612_736, '1,5 GB'],
]);

it('writes numbers with the separators of the panel language', function (PreferredLocale $preferredLocale, string $expectedNumber): void {
    expect(localizedNumberFormatter($preferredLocale)['number'](12_345.67, 1))->toBe($expectedNumber);
})->with([
    'English' => [PreferredLocale::ENGLISH, '12,345.7'],
    'Spanish' => [PreferredLocale::SPANISH, '12.345,7'],
]);

it('writes percentages with the separator of the panel language', function (PreferredLocale $preferredLocale, string $expectedPercentage): void {
    expect(localizedNumberFormatter($preferredLocale)['percentage'](99.46))->toBe($expectedPercentage);
})->with([
    'English' => [PreferredLocale::ENGLISH, '99.5%'],
    'Spanish' => [PreferredLocale::SPANISH, "99,5\u{A0}%"],
]);

it('leaves the default locale of the number helper as it was', function (): void {
    $defaultLocale = Number::defaultLocale();

    localizedNumberFormatter(PreferredLocale::SPANISH)['fileSize'](2_048);

    expect(Number::defaultLocale())->toBe($defaultLocale);
});
