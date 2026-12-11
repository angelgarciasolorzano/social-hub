<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Notifications\Backups\BackupHasFailedNotification;
use App\Modules\Admin\Notifications\Backups\CleanupHasFailedNotification;
use App\Modules\Admin\Notifications\Backups\UnhealthyBackupWasFoundNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Spatie\Backup\Notifications\Notifiable;

beforeEach(function (): void {
    config()->set('backup.backup.name', 'social-hub-test');
    Storage::fake('backups');
});

/**
 * Every line of the mail, its subject, greeting and button included, as one text.
 */
function backupMailText(MailMessage $mailMessage): string
{
    return implode("\n", array_map(
        static fn (mixed $line): string => \is_scalar($line) ? (string) $line : '',
        [
            $mailMessage->subject,
            $mailMessage->greeting,
            ...$mailMessage->introLines,
            $mailMessage->actionText,
            $mailMessage->actionUrl,
            ...$mailMessage->outroLines,
        ],
    ));
}

function unreachableBackupEvent(): UnhealthyBackupWasFound
{
    return new UnhealthyBackupWasFound('backups', 'social-hub-test', collect([
        [
            'check' => UnhealthyBackupWasFoundNotification::REACHABILITY_CHECK,
            'message' => 'The backup destination cannot be reached. GuzzleHttp\Exception\ClientException: NoSuchBucket in /vendor/guzzle/src/RequestException.php:115 Stack trace: #0 ...',
        ],
        ['check' => 'Maximumageindays', 'message' => 'There are no backups of this application at all.'],
    ]));
}

it('sends the module notifications in place of the package ones', function (string $event, string $expectedNotification): void {
    Notification::fake();
    Exceptions::fake();
    Log::shouldReceive('warning');

    event(match ($event) {
        UnhealthyBackupWasFound::class => unreachableBackupEvent(),
        default => new $event(new RuntimeException('Disk full'), 'backups', 'social-hub-test'),
    });

    Notification::assertSentTo(resolve(Notifiable::class), $expectedNotification);
})->with([
    'unhealthy backups' => [UnhealthyBackupWasFound::class, UnhealthyBackupWasFoundNotification::class],
    'failed backup' => [BackupHasFailed::class, BackupHasFailedNotification::class],
    'failed cleanup' => [CleanupHasFailed::class, CleanupHasFailedNotification::class],
]);

it('says the backup storage could not be reached without the connection error and keeps the other problems', function (): void {
    $mailText = backupMailText(new UnhealthyBackupWasFoundNotification(unreachableBackupEvent())->toMail());

    expect($mailText)
        ->toContain('Backup problem')
        ->toContain('The backup storage could not be reached. Check the backups disk and its credentials.')
        ->toContain('There are no backups of this application at all.')
        ->toContain('Open backups')
        ->toContain(BackupManagement::getUrl(panel: 'admin'))
        ->not->toContain('GuzzleHttp')
        ->not->toContain('Stack trace')
        ->not->toContain('[Isreachable]')
        ->not->toContain('Whoops');
});

it('leaves the exception message and trace out of the failed backup and cleanup mails', function (string $notification, string $event): void {
    /** @var BackupHasFailedNotification|CleanupHasFailedNotification $backupNotification */
    $backupNotification = new $notification(new $event(new RuntimeException('Secret connection string failed'), 'backups', 'social-hub-test'));

    expect(backupMailText($backupNotification->toMail()))
        ->toContain('The technical details are in the application log.')
        ->not->toContain('Secret connection string failed')
        ->not->toContain('#0 ');
})->with([
    'failed backup' => [BackupHasFailedNotification::class, BackupHasFailed::class],
    'failed cleanup' => [CleanupHasFailedNotification::class, CleanupHasFailed::class],
]);

it('writes the mail in the application language', function (): void {
    app()->setLocale('es');

    expect(backupMailText(new UnhealthyBackupWasFoundNotification(unreachableBackupEvent())->toMail()))
        ->toContain('Problema con los respaldos')
        ->toContain('No se pudo acceder al almacenamiento de los respaldos.')
        ->toContain('Abrir respaldos');
});

it('renders the whole mail, salutation and footer included, in the application language', function (): void {
    app()->setLocale('es');

    $renderedMail = (string) new UnhealthyBackupWasFoundNotification(unreachableBackupEvent())->toMail()->render();

    expect($renderedMail)
        ->toContain('Problema con los respaldos</h1>')
        ->not->toContain('<pre>')
        ->toContain('Saludos,')
        ->toContain('Si el botón «Abrir respaldos» no funciona')
        ->toContain('Todos los derechos reservados.')
        ->not->toContain('Regards,')
        ->not->toContain("If you're having trouble")
        ->not->toContain('All rights reserved.');
});

it('logs the problems of unhealthy backups and reports a failed cleanup', function (): void {
    Notification::fake();
    Exceptions::fake();
    $cleanupException = new RuntimeException('Disk full');
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(static fn (string $message, array $context): bool => $message === 'The database backups are not healthy.'
            && $context['disk'] === 'backups'
            && \is_array($context['problems'])
            && \count($context['problems']) === 2);

    event(unreachableBackupEvent());
    event(new CleanupHasFailed($cleanupException, 'backups', 'social-hub-test'));
    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => $runtimeException === $cleanupException);
});
