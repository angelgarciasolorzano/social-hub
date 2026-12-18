<?php

declare(strict_types=1);

namespace App\Modules\Admin\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Override;
use Spatie\Health\Checks\Checks\BackupsCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;

/**
 * The package's backups check on the application's database backups: it fails when the backup disk holds no
 * backup or the newest one is older than the given hours. The disk and the deadline are resolved when the check
 * runs, not when it is registered on every request, so no request builds the backup disk's client and the
 * deadline always counts from now. It keeps the `Backups` name, so the panel translates it like the package's.
 *
 * The health checks run every minute, but this one lists the backup disk (S3 in production) at most once per
 * `rememberResultForMinutes()`: in between it returns the stored result. It is not skipped instead, because a
 * skipped check is stored as `skipped` in every batch and the panel would hide the backups' real status. When the
 * disk cannot be read, the check fails with `UNREADABLE_DISK_MESSAGE`, reports the exception and does not keep that
 * result, so the next run tries again. The message names neither the server nor the bucket: they are in the report.
 *
 * Besides the package's `meta`, it stores when the newest backup was made (`NEWEST_BACKUP_AT_META_KEY`, ISO 8601)
 * and its age in hours when the check listed the disk (`NEWEST_BACKUP_AGE_META_KEY`), which the check's detail page
 * compares with the maximum age (SOC-98). Both are left out when the disk holds no backup.
 *
 * @phpstan-type StoredResult array{status: string, notification_message: string, short_summary: string, meta: array<string, mixed>}
 */
class DatabaseBackupsCheck extends BackupsCheck
{
    private string $backupDiskName = 'backups';

    private int $maximumAgeInHours = 24;

    private int $resultCacheMinutes = 60;

    /**
     * The cache key of the stored result.
     */
    public const string RESULT_CACHE_KEY = 'health:database-backups-check:result';

    /**
     * The `meta` key of when the newest backup was made, in ISO 8601.
     */
    public const string NEWEST_BACKUP_AT_META_KEY = 'newest_backup_at';

    /**
     * The `meta` key of the newest backup's age in hours, with one decimal.
     */
    public const string NEWEST_BACKUP_AGE_META_KEY = 'newest_backup_age_hours';

    /**
     * The stored message when the backup disk cannot be read; the panel translates it.
     */
    public const string UNREADABLE_DISK_MESSAGE = 'The backup disk could not be read';

    /**
     * The disk and the folder of the backups, read from the backup configuration when the check runs.
     */
    public function onBackupDisk(string $backupDiskName, string $backupFolder): static
    {
        $this->backupDiskName = $backupDiskName;
        $this->locatedAt = $backupFolder;

        return $this;
    }

    public function newestBackupWithinHours(int $maximumAgeInHours): static
    {
        $this->maximumAgeInHours = $maximumAgeInHours;

        return $this;
    }

    public function rememberResultForMinutes(int $resultCacheMinutes): static
    {
        $this->resultCacheMinutes = $resultCacheMinutes;

        return $this;
    }

    #[Override]
    public function getName(): string
    {
        return 'Backups';
    }

    #[Override]
    public function run(): Result
    {
        try {
            /** @var StoredResult $storedResult */
            $storedResult = Cache::remember(
                self::RESULT_CACHE_KEY,
                CarbonImmutable::now()->addMinutes($this->resultCacheMinutes),
                fn (): array => $this->storedResult($this->checkBackupDisk()),
            );
        } catch (FilesystemException $filesystemException) {
            report($filesystemException);

            return Result::make()->failed(self::UNREADABLE_DISK_MESSAGE);
        }

        return new Result(
            Status::from($storedResult['status']),
            $storedResult['notification_message'],
            $storedResult['short_summary'],
        )->meta($storedResult['meta']);
    }

    private function checkBackupDisk(): Result
    {
        $this->disk = Storage::disk($this->backupDiskName);
        $now = CarbonImmutable::now();
        $this->youngestBackShouldHaveBeenMadeBefore($now->subHours($this->maximumAgeInHours));

        $result = parent::run();
        $youngestBackup = $result->meta['youngest_backup'] ?? null;

        if (\is_string($youngestBackup)) {
            $newestBackupAt = CarbonImmutable::parse($youngestBackup);

            $result->appendMeta([
                self::NEWEST_BACKUP_AT_META_KEY => $newestBackupAt->toIso8601String(),
                self::NEWEST_BACKUP_AGE_META_KEY => round($newestBackupAt->diffInMinutes($now) / 60, 1),
            ]);
        }

        return $result;
    }

    /**
     * @return StoredResult
     */
    private function storedResult(Result $result): array
    {
        return [
            'status' => (string) $result->status->value,
            'notification_message' => $result->getNotificationMessage(),
            'short_summary' => $result->getShortSummary(),
            'meta' => $result->meta,
        ];
    }
}
