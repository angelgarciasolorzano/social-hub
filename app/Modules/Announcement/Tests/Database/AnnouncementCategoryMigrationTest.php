<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Run or roll back only the migration that adds the category of an announcement.
 */
function runAnnouncementCategoryMigration(string $command): void
{
    Artisan::call($command, [
        '--path' => __DIR__.'/../../Database/Migrations/2026_11_26_194423_add_category_to_announcements_table.php',
        '--realpath' => true,
    ]);
}

/**
 * Insert an announcement row as it was stored before the category column existed.
 */
function insertAnnouncementWithoutCategory(): int
{
    return DB::table('announcements')->insertGetId([
        'title' => json_encode(['es' => 'Mantenimiento programado'], JSON_THROW_ON_ERROR),
        'body' => json_encode(['es' => '<p>El sitio estará en mantenimiento.</p>'], JSON_THROW_ON_ERROR),
        'type' => 'info',
        'audience' => 'all',
        'display' => 'toast',
        'starts_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('files the announcements that existed before the migration under new features', function (): void {
    try {
        runAnnouncementCategoryMigration('migrate:rollback');
        $announcementId = insertAnnouncementWithoutCategory();

        runAnnouncementCategoryMigration('migrate');

        expect(DB::table('announcements')->where('id', $announcementId)->value('category'))->toBe('feature');
    } finally {
        Artisan::call('migrate:fresh');
    }
});

it('drops only the category column on rollback and keeps the announcements', function (): void {
    try {
        $announcementId = insertAnnouncementWithoutCategory();

        runAnnouncementCategoryMigration('migrate:rollback');

        expect(Schema::hasColumn('announcements', 'category'))->toBeFalse()
            ->and(Schema::hasColumns('announcements', ['title', 'type', 'audience', 'display', 'is_dismissible']))->toBeTrue()
            ->and(DB::table('announcements')->where('id', $announcementId)->value('title'))->json()->toBe(['es' => 'Mantenimiento programado']);
    } finally {
        Artisan::call('migrate:fresh');
    }
});
