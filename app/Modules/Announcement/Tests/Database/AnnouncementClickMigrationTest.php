<?php

declare(strict_types=1);

use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const ANNOUNCEMENT_CLICK_MIGRATION = '2026_12_07_164716_create_announcement_clicks_table.php';

/**
 * Run or roll back only the migration that creates the announcement clicks table.
 */
function runAnnouncementClickMigration(string $command): void
{
    Artisan::call($command, [
        '--path' => __DIR__.'/../../Database/Migrations/'.ANNOUNCEMENT_CLICK_MIGRATION,
        '--realpath' => true,
    ]);
}

/**
 * Insert a click of the given user on the given announcement's button.
 */
function insertAnnouncementClick(Announcement $announcement, User $user): bool
{
    return DB::table('announcement_clicks')->insert([
        'announcement_id' => $announcement->id,
        'user_id' => $user->id,
        'created_at' => now(),
    ]);
}

it('drops only the clicks table on rollback and recreates it with its unique index', function (): void {
    try {
        runAnnouncementClickMigration('migrate:rollback');

        expect(Schema::hasTable('announcement_clicks'))->toBeFalse()
            ->and(Schema::hasTable('announcements'))->toBeTrue()
            ->and(Schema::hasTable('announcement_dismissals'))->toBeTrue();

        runAnnouncementClickMigration('migrate');

        expect(Schema::hasIndex('announcement_clicks', ['announcement_id', 'user_id'], 'unique'))->toBeTrue();
    } finally {
        Artisan::call('migrate:fresh');
    }
});

it('rejects a second click of the same user on the same announcement', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();
    insertAnnouncementClick($announcement, $user);

    expect(fn (): bool => insertAnnouncementClick($announcement, $user))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('deletes the clicks together with the announcement', function (): void {
    $deletedAnnouncement = AnnouncementTestData::factory()->withButton()->createOne();
    $keptAnnouncement = AnnouncementTestData::factory()->withButton()->createOne();
    insertAnnouncementClick($deletedAnnouncement, createUser());
    insertAnnouncementClick($keptAnnouncement, createUser());

    $deletedAnnouncement->delete();

    expect(DB::table('announcement_clicks')->pluck('announcement_id')->all())->toBe([$keptAnnouncement->id]);
});

it('deletes the clicks together with the user', function (): void {
    $deletedUser = createUser();
    $keptUser = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();
    insertAnnouncementClick($announcement, $deletedUser);
    insertAnnouncementClick($announcement, $keptUser);

    $deletedUser->delete();

    expect(DB::table('announcement_clicks')->pluck('user_id')->all())->toBe([$keptUser->id]);
});
