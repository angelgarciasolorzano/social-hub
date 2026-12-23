<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\FailedJobDetailsData;
use App\Modules\Admin\Data\FailedJobErrorData;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;

/**
 * Reads the error a job failed with from `failed_jobs.exception`, the text PHP gives an exception
 * (`Class: message in /path/file.php:42`, then `Stack trace:` with one frame per line). When the text holds several
 * exceptions (`Next …`), it reads the first one, which is the cause. The place is the first frame in the
 * application's own code, outside `vendor/`, with its path relative to the project root so no server path is shown.
 * Text it cannot parse gives its first line as the message, and no class nor place. It never reads the payload's
 * serialized job; the attempts and limits come from `FailedJobPayloadReader`.
 */
final readonly class FailedJobErrorReader
{
    /**
     * The project folders whose code is the application's own.
     */
    private const array APPLICATION_FOLDERS = ['app', 'bootstrap', 'config', 'database', 'resources', 'routes'];

    private const string HEADER_PATTERN = '/\A(?<class>[A-Za-z_\\\\][A-Za-z0-9_\\\\]*): (?<message>.*?) in (?<file>[^\n]+?):(?<line>\d+)\nStack trace:\n/s';

    private const string FRAME_PATTERN = '/^#\d+ (?<file>[^\n(]+?)\((?<line>\d+)\): /m';

    /**
     * The error of the given failed job, with what a retry can do given its attempts and limits.
     */
    public function read(FailedJob $failedJob, FailedJobDetailsData $failedJobDetailsData): FailedJobErrorData
    {
        $exception = str_replace("\r\n", "\n", $failedJob->exception);
        $retryOutlook = $this->retryOutlook($failedJobDetailsData);

        if (preg_match(self::HEADER_PATTERN, $exception, $header) !== 1) {
            return new FailedJobErrorData(null, $failedJob->exceptionMessage(), null, null, $retryOutlook);
        }

        $cause = strstr($exception, "\n\nNext ", true);
        $place = $this->firstApplicationPlace(
            [['file' => $header['file'], 'line' => $header['line']]],
            $cause === false ? $exception : $cause,
        );

        return new FailedJobErrorData(
            exceptionClass: $header['class'],
            message: trim($header['message']),
            file: $place['file'] ?? null,
            line: $place['line'] ?? null,
            retryOutlook: $retryOutlook,
        );
    }

    /**
     * The first place in the application's code: where the exception was thrown, then each frame of its trace.
     *
     * @param  list<array{file: string, line: string}>  $thrownAt
     * @return array{file: string, line: int}|null
     */
    private function firstApplicationPlace(array $thrownAt, string $exception): ?array
    {
        preg_match_all(self::FRAME_PATTERN, $exception, $frames, PREG_SET_ORDER);

        foreach ([...$thrownAt, ...$frames] as $frame) {
            $relativePath = $this->applicationPath(trim($frame['file']));

            if ($relativePath !== null) {
                return ['file' => $relativePath, 'line' => (int) $frame['line']];
            }
        }

        return null;
    }

    /**
     * The path relative to the project root when it is the application's own code, or null for `vendor/`, PHP's
     * internal frames and paths outside the project. A path from another server is cut where an application folder
     * starts; when it could be cut in several places (a server root called `/app`), the cut that names a file of this
     * project wins, and otherwise the last one.
     */
    private function applicationPath(string $absolutePath): ?string
    {
        $normalizedPath = str_replace('\\', '/', $absolutePath);
        $projectRoot = str_replace('\\', '/', base_path()).'/';

        $relativePath = str_starts_with($normalizedPath, $projectRoot)
            ? substr($normalizedPath, \strlen($projectRoot))
            : $this->pathFromAnotherServer($normalizedPath);

        if ($relativePath === null || str_contains('/'.$relativePath, '/vendor/')) {
            return null;
        }

        return \in_array(strstr($relativePath, '/', true), self::APPLICATION_FOLDERS, true) ? $relativePath : null;
    }

    private function pathFromAnotherServer(string $normalizedPath): ?string
    {
        $pattern = '#/(?=(?:'.implode('|', self::APPLICATION_FOLDERS).')/)#';

        if (preg_match_all($pattern, $normalizedPath, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return null;
        }

        $candidates = array_map(static fn (array $match): string => substr($normalizedPath, $match[1] + 1), $matches[0]);

        return array_find($candidates, static fn (string $candidate): bool => is_file(base_path($candidate))) ?? array_last($candidates);
    }

    /**
     * Why retrying may or may not help: its time to retry has passed, it used every attempt, or it failed before.
     * Null when the payload does not tell.
     *
     * @return FailedJobErrorData::OUTLOOK_*|null
     */
    private function retryOutlook(FailedJobDetailsData $failedJobDetailsData): ?string
    {
        if ($failedJobDetailsData->retryUntil instanceof CarbonImmutable && $failedJobDetailsData->retryUntil->isPast()) {
            return FailedJobErrorData::OUTLOOK_EXPIRED;
        }

        if ($failedJobDetailsData->attempts === null || $failedJobDetailsData->maxTries === null) {
            return null;
        }

        return $failedJobDetailsData->attempts >= $failedJobDetailsData->maxTries
            ? FailedJobErrorData::OUTLOOK_EXHAUSTED
            : FailedJobErrorData::OUTLOOK_FAILED_EARLY;
    }
}
