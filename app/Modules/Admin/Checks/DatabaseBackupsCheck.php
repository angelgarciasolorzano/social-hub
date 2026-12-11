<?php

declare(strict_types=1);

namespace App\Modules\Admin\Checks;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Override;
use Spatie\Health\Checks\Checks\BackupsCheck;
use Spatie\Health\Checks\Result;

/**
 * The package's backups check on the application's database backups: it fails when the backup disk holds no
 * backup or the newest one is older than the given hours. The disk and the deadline are resolved when the check
 * runs, not when it is registered on every request, so no request builds the backup disk's client and the
 * deadline always counts from now. It keeps the `Backups` name, so the panel translates it like the package's.
 */
class DatabaseBackupsCheck extends BackupsCheck
{
    private string $backupDiskName = 'backups';

    private int $maximumAgeInHours = 24;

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

    #[Override]
    public function getName(): string
    {
        return 'Backups';
    }

    #[Override]
    public function run(): Result
    {
        $this->disk = Storage::disk($this->backupDiskName);
        $this->youngestBackShouldHaveBeenMadeBefore(CarbonImmutable::now()->subHours($this->maximumAgeInHours));

        return parent::run();
    }
}
