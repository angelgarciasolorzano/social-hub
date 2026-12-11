<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Backups;

use App\Modules\Admin\Notifications\Backups\Concerns\WritesBackupProblemMail;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Messages\MailMessage;
use Override;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification as PackageCleanupHasFailedNotification;

/**
 * The mail sent when the cleanup of old backups fails, without the exception message and stack trace the
 * package's own mail carries; the failure is in the application log.
 *
 * The class keeps the package's short name because the package picks a notification by it (`<Event>Notification`).
 */
class CleanupHasFailedNotification extends PackageCleanupHasFailedNotification
{
    use WritesBackupProblemMail;

    #[Override]
    public function toMail(): MailMessage
    {
        return $this->backupProblemMail(
            TranslatedText::of('backup::notifications.cleanup_failed_subject', ['application_name' => $this->applicationName()]),
            TranslatedText::of('backup::notifications.cleanup_failed_body', ['application_name' => $this->applicationName()]),
            [],
        );
    }
}
