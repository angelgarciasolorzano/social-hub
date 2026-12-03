<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Run or roll back only the migration that makes the announcement content translatable.
 */
function runAnnouncementTranslatableMigration(string $command): void
{
    Artisan::call($command, [
        '--path' => __DIR__.'/../../Database/Migrations/2026_11_30_162223_make_announcement_content_translatable.php',
        '--realpath' => true,
    ]);
}

it('keeps the content of the existing announcements in Spanish and leaves a missing button label empty', function (): void {
    try {
        runAnnouncementTranslatableMigration('migrate:rollback');
        $announcementId = DB::table('announcements')->insertGetId([
            'title' => 'Hola',
            'body' => '<p>Mantenimiento esta noche.</p>',
            'button_label' => null,
            'type' => 'info',
            'audience' => 'all',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        runAnnouncementTranslatableMigration('migrate');

        expect(DB::table('announcements')->where('id', $announcementId)->value('source_locale'))->toBe('es')
            ->and(DB::table('announcements')->where('id', $announcementId)->value('title'))->json()->toBe(['es' => 'Hola'])
            ->and(DB::table('announcements')->where('id', $announcementId)->value('body'))->json()->toBe(['es' => '<p>Mantenimiento esta noche.</p>'])
            ->and(DB::table('announcements')->where('id', $announcementId)->value('button_label'))->toBeNull();
    } finally {
        Artisan::call('migrate:fresh');
    }
});

it('restores the original texts and drops the source language on rollback', function (): void {
    try {
        $announcementId = DB::table('announcements')->insertGetId([
            'source_locale' => 'es',
            'title' => json_encode(['en' => 'Hello', 'es' => 'Hola'], JSON_THROW_ON_ERROR),
            'body' => json_encode(['es' => '<p>Cuerpo</p>'], JSON_THROW_ON_ERROR),
            'button_label' => json_encode(['es' => 'Ver más'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'type' => 'info',
            'audience' => 'all',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        runAnnouncementTranslatableMigration('migrate:rollback');

        $announcement = DB::table('announcements')->where('id', $announcementId)->first(['title', 'body', 'button_label']);

        expect(Schema::hasColumn('announcements', 'source_locale'))->toBeFalse()
            ->and($announcement?->title)->toBe('Hola')
            ->and($announcement?->body)->toBe('<p>Cuerpo</p>')
            ->and($announcement?->button_label)->toBe('Ver más');
    } finally {
        Artisan::call('migrate:fresh');
    }
});
