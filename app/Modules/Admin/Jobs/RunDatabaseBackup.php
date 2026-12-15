<?php

declare(strict_types=1);

namespace App\Modules\Admin\Jobs;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\User\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Command\Command;

#[Timeout(80)]
#[Tries(1)]
final class RunDatabaseBackup implements ShouldQueue
{
    use Queueable;

    private const string BACKUP_DISK = 'backups';

    public readonly string $filename;

    public function __construct(public readonly ?int $actorId = null)
    {
        $this->filename = 'database-backup-'.Str::ulid().'.zip';
        $this->chain([new RunBackupCleanup]);
    }

    public function handle(ActivityLogger $activityLogger, DashboardBackupSummaryCache $dashboardBackupSummaryCache): void
    {
        $this->assertArchivePasswordIsConfigured();

        $causer = $this->actorId === null
            ? null
            : User::query()->findOrFail($this->actorId);

        try {
            $exitCode = Artisan::call('backup:run', [
                '--only-db' => true,
                '--only-to-disk' => self::BACKUP_DISK,
                '--filename' => $this->filename,
            ]);
        } finally {
            $dashboardBackupSummaryCache->forget();
        }

        throw_if($exitCode !== Command::SUCCESS, RuntimeException::class, 'The database backup command failed.');

        $activityLogger->record(
            ActivityLogAdminEvent::BackupCreated,
            causer: $causer,
            properties: [
                'filename' => $this->filename,
                'origin' => $this->actorId === null ? 'system' : 'manual',
            ],
        );
    }

    private function assertArchivePasswordIsConfigured(): void
    {
        $archivePassword = config('backup.backup.password');

        throw_unless(
            \is_string($archivePassword) && trim($archivePassword) !== '',
            RuntimeException::class,
            'A non-empty database backup passphrase is required.',
        );
    }
}
