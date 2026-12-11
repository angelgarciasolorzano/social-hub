<?php

declare(strict_types=1);

namespace App\Modules\Admin\Notifications\Backups\Concerns;

use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Support\Translation\TranslatedText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The mail of a backup problem for whoever receives the backup notices: what went wrong in plain words, where the
 * technical detail went and a link to the Backups page, followed by the backup destination's figures. Its own view
 * (`admin::email.backupProblem`) puts the salutation and the footer in the application's language as well. It never
 * carries an exception message or a stack trace; `LogBackupProblems` writes those to the application log.
 */
trait WritesBackupProblemMail
{
    /**
     * @param  list<string>  $problems  The problems in plain words, one line each.
     */
    private function backupProblemMail(string $subject, string $body, array $problems): MailMessage
    {
        $mailMessage = (new MailMessage)
            ->error()
            ->from($this->config()->notifications->mail->from->address, $this->config()->notifications->mail->from->name)
            ->subject($subject)
            ->markdown('admin::email.backupProblem')
            ->greeting(TranslatedText::of('admin/backups.notifications.greeting'))
            ->line($body);

        foreach ($problems as $problem) {
            $mailMessage->line('- '.$problem);
        }

        $mailMessage
            ->line(TranslatedText::of('admin/backups.notifications.details_logged'))
            ->action(TranslatedText::of('admin/backups.notifications.action'), BackupManagement::getUrl(panel: 'admin'));

        $this->backupDestinationProperties()->each(static function (string $value, string $name) use ($mailMessage): void {
            $mailMessage->line($name.': '.$value);
        });

        return $mailMessage;
    }
}
