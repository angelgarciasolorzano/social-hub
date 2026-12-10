<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;

final class FirstReportingProbeException extends RuntimeException {}

final class SecondReportingProbeException extends RuntimeException {}

/**
 * Count, by class, the probe exceptions that reach the reporters, without writing them to the log.
 *
 * @return ArrayObject<string, int>
 */
function countReportedProbeExceptions(): ArrayObject
{
    /** @var ArrayObject<string, int> $reportedCounts */
    $reportedCounts = new ArrayObject;

    Exceptions::reportable(static function (FirstReportingProbeException|SecondReportingProbeException $exception) use ($reportedCounts): false {
        $reportedCounts[$exception::class] = ($reportedCounts[$exception::class] ?? 0) + 1;

        return false;
    });

    return $reportedCounts;
}

it('reports the same exception instance only once', function (): void {
    $reportedCounts = countReportedProbeExceptions();
    $exception = new FirstReportingProbeException('Reported twice.');

    report($exception);
    report($exception);

    expect($reportedCounts[FirstReportingProbeException::class] ?? 0)->toBe(1);
});

it('reports at most thirty exceptions of a class per minute', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 35) as $attempt) {
        report(new FirstReportingProbeException("Attempt {$attempt}."));
    }

    expect($reportedCounts[FirstReportingProbeException::class] ?? 0)->toBe(30);
});

it('keeps a separate limit for each exception class', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 30) as $attempt) {
        report(new FirstReportingProbeException("Attempt {$attempt}."));
    }

    report(new SecondReportingProbeException('Another class.'));

    expect($reportedCounts[SecondReportingProbeException::class] ?? 0)->toBe(1);
});

it('reports the class again once the minute has passed', function (): void {
    $reportedCounts = countReportedProbeExceptions();

    foreach (range(1, 31) as $attempt) {
        report(new FirstReportingProbeException("Attempt {$attempt}."));
    }

    $this->travel(61)->seconds();
    report(new FirstReportingProbeException('After the minute.'));

    expect($reportedCounts[FirstReportingProbeException::class] ?? 0)->toBe(31);
});
