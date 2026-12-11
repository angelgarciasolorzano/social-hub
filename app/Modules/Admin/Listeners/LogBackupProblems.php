<?php

declare(strict_types=1);

namespace App\Modules\Admin\Listeners;

use Illuminate\Support\Facades\Log;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

/**
 * Writes the technical detail of a backup problem to the application log, because the backup mails leave it out.
 * A failed backup needs no entry: `backup:run` already reports its exception.
 */
final class LogBackupProblems
{
    public function handle(CleanupHasFailed|UnhealthyBackupWasFound $event): void
    {
        if ($event instanceof CleanupHasFailed) {
            report($event->exception);

            return;
        }

        Log::warning('The database backups are not healthy.', [
            'disk' => $event->diskName,
            'problems' => $event->failureMessages->all(),
        ]);
    }
}
