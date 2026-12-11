<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Backups;

use App\Modules\Admin\Notifications\Backups\Concerns\WritesBackupProblemMail;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Messages\MailMessage;
use Override;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification as PackageUnhealthyBackupWasFoundNotification;

/**
 * The mail `backup:monitor` sends when the database backups are not healthy, in plain words. The package's own
 * mail puts the destination's connection error, stack trace included, in the reachability problem; this one says
 * the storage could not be reached and keeps every other problem of the package (no backups, too old, too big),
 * which are already written for people.
 *
 * The class keeps the package's short name because the package picks a notification by it (`<Event>Notification`).
 */
class UnhealthyBackupWasFoundNotification extends PackageUnhealthyBackupWasFoundNotification
{
    use WritesBackupProblemMail;

    /**
     * The name laravel-backup's health check `IsReachable` reports, as `HealthCheck::name()` writes it.
     */
    public const string REACHABILITY_CHECK = 'Isreachable';

    #[Override]
    public function toMail(): MailMessage
    {
        $problems = array_values($this->event->failureMessages
            ->map(static fn (array $failure): string => $failure['check'] === self::REACHABILITY_CHECK
                ? TranslatedText::of('admin/backups.notifications.unreachable')
                : $failure['message'])
            ->all());

        return $this->backupProblemMail(
            TranslatedText::of('backup::notifications.unhealthy_backup_found_subject', ['application_name' => $this->applicationName()]),
            TranslatedText::of('backup::notifications.unhealthy_backup_found_body', ['application_name' => $this->applicationName(), 'disk_name' => $this->event->diskName]),
            $problems,
        );
    }
}
