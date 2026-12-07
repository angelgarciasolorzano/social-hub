<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\ReadsDateState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * The date the concern reads from a state. The concern is used by an anonymous class: a named class in a test file
 * would break Composer's PSR-4 autoload map.
 */
function dateReadFromState(mixed $state): ?CarbonImmutable
{
    $probe = new class
    {
        use ReadsDateState;

        public function read(mixed $state): ?CarbonImmutable
        {
            return self::dateFrom($state);
        }
    };

    return $probe->read($state);
}

it('reads the same date from a date object or from the text a picker sends', function (mixed $state): void {
    expect(dateReadFromState($state))
        ->toBeInstanceOf(CarbonImmutable::class)
        ->and(dateReadFromState($state)?->toDateTimeString())->toBe('2026-12-03 10:30:00');
})->with([
    'a native date' => [Date::parse('2026-12-03 10:30:00')->toDateTime()],
    'an immutable Carbon date' => [CarbonImmutable::parse('2026-12-03 10:30:00')],
    'the text of a picker' => ['2026-12-03 10:30:00'],
]);

it('reads no date from a state that holds none', function (mixed $state): void {
    expect(dateReadFromState($state))->toBeNull();
})->with([
    'null' => [null],
    'an empty text' => [''],
    'a number' => [20261203],
    'an array' => [['2026-12-03']],
]);
