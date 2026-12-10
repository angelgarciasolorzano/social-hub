<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;

/**
 * Count, by class, the overflow and underflow exceptions that reach the reporters, without writing
 * them to the log. Each test reports one of these classes so it can count them apart from any other.
 *
 * @return ArrayObject<string, int>
 */
function countReportedProbeExceptions(): ArrayObject
{
    /** @var ArrayObject<string, int> $reportedCounts */
    $reportedCounts = new ArrayObject;

    Exceptions::reportable(static function (OverflowException|UnderflowException $exception) use ($reportedCounts): false {
        $reportedCounts[$exception::class] = ($reportedCounts[$exception::class] ?? 0) + 1;

        return false;
    });

    return $reportedCounts;
}

it('reports the same exception instance only once', function (): void {
    $reportedCounts = countReportedProbeExceptions();
    $exception = new OverflowException('Reported twice.');

    report($exception);
    report($exception);

    expect($reportedCounts[OverflowException::class] ?? 0)->toBe(1);
});

it('reports at most thirty exceptions of a class per minute', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 35) as $attempt) {
        report(new OverflowException("Attempt {$attempt}."));
    }

    expect($reportedCounts[OverflowException::class] ?? 0)->toBe(30);
});

it('keeps a separate limit for each exception class', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 30) as $attempt) {
        report(new OverflowException("Attempt {$attempt}."));
    }

    report(new UnderflowException('Another class.'));

    expect($reportedCounts[UnderflowException::class] ?? 0)->toBe(1);
});

it('reports the class again once the minute has passed', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 31) as $attempt) {
        report(new OverflowException("Attempt {$attempt}."));
    }

    $this->travel(61)->seconds();
    report(new OverflowException('After the minute.'));

    expect($reportedCounts[OverflowException::class] ?? 0)->toBe(31);
});
