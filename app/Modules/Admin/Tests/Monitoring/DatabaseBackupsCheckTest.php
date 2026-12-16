<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use League\Flysystem\UnableToListContents;
use Mockery\MockInterface;
use Spatie\Health\Checks\Check;
use Spatie\Health\Facades\Health;

beforeEach(function (): void {
    Storage::fake('backups');
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

function registeredDatabaseBackupsCheck(): DatabaseBackupsCheck
{
    $backupsCheck = Health::registeredChecks()->first(static fn (Check $check): bool => $check instanceof DatabaseBackupsCheck);

    throw_unless($backupsCheck instanceof DatabaseBackupsCheck, LogicException::class, 'The backups check is not registered.');

    return $backupsCheck;
}

/**
 * Replace the backup disk with one whose server rejects the listing, as S3 does when the bucket does not exist.
 */
function makeBackupDiskUnreadable(): void
{
    /** @var FlysystemAdapter&MockInterface $mock */
    $mock = Mockery::mock(FlysystemAdapter::class);
    $mock->allows('listContents')->andThrow(
        UnableToListContents::atLocation('Social Hub', false, new RuntimeException('NoSuchBucket on http://storage.internal/private-bucket')),
    );

    Storage::set('backups', new FilesystemAdapter(new Filesystem($mock), $mock));
}

it('stores when the newest backup was made and its age in hours', function (): void {
    storeBackupArchive('older.zip', 'older backup', now()->subHours(30));
    storeBackupArchive('newest.zip', 'newest backup', now()->subMinutes(5 * 60 + 15));

    $meta = registeredDatabaseBackupsCheck()->run()->meta;

    expect($meta[DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY] ?? null)->toBe(5.3)
        ->and($meta[DatabaseBackupsCheck::NEWEST_BACKUP_AT_META_KEY] ?? null)->toBe(now()->subMinutes(5 * 60 + 15)->toIso8601String())
        ->and($meta['backup_count'] ?? null)->toBe(2);
});

it('stores no age when the backup disk holds no backup', function (): void {
    $result = registeredDatabaseBackupsCheck()->run();

    expect($result->getNotificationMessage())->toBe('No backups found')
        ->and($result->meta)->not->toHaveKeys([DatabaseBackupsCheck::NEWEST_BACKUP_AT_META_KEY, DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY]);
});

it('keeps the age it measured while the result is remembered', function (): void {
    storeBackupArchive('newest.zip', 'newest backup', now()->subHours(2));
    $firstMeta = registeredDatabaseBackupsCheck()->run()->meta;

    $this->travel(30)->minutes();

    expect(registeredDatabaseBackupsCheck()->run()->meta)->toBe($firstMeta)
        ->and($firstMeta[DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY] ?? null)->toBe(2.0);
});

it('fails with a clear message and reports the exception when the backup disk cannot be read', function (): void {
    Exceptions::fake();
    makeBackupDiskUnreadable();

    $result = registeredDatabaseBackupsCheck()->run();

    expect($result->status->value)->toBe('failed')
        ->and($result->getNotificationMessage())->toBe(DatabaseBackupsCheck::UNREADABLE_DISK_MESSAGE)
        ->and($result->getNotificationMessage())->not->toContain('storage.internal', 'private-bucket');

    Exceptions::assertReported(UnableToListContents::class);
});

it('tries the backup disk again on the next run after it could not be read', function (): void {
    Exceptions::fake();
    makeBackupDiskUnreadable();
    registeredDatabaseBackupsCheck()->run();

    Storage::fake('backups');
    storeBackupArchive('newest.zip', str_repeat('backup', 1024), now()->subHour());

    expect(registeredDatabaseBackupsCheck()->run()->meta['backup_count'] ?? null)->toBe(1);
});

it('translates the message of an unreadable backup disk', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    expect(HealthCheckResults::translatedText('messages', DatabaseBackupsCheck::UNREADABLE_DISK_MESSAGE))
        ->toBe(translatedTextIn($preferredLocale, 'admin/monitoring.health.messages.the_backup_disk_could_not_be_read'));
})->with(PreferredLocale::cases());
