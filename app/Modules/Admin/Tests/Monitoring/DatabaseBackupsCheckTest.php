<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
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
