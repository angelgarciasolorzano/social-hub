<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The content columns that hold one text per language.
     *
     * @var list<string>
     */
    private const array TRANSLATABLE_COLUMNS = ['title', 'body', 'button_label'];

    /**
     * The language the existing announcements were written in.
     */
    private const string EXISTING_SOURCE_LOCALE = 'es';

    /**
     * Run the migrations. Every text becomes a JSON object keyed by the language it was written in, so a null button
     * label stays null.
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->string('source_locale', 5)->default(self::EXISTING_SOURCE_LOCALE)->after('id');
            $blueprint->json('title_translations')->nullable()->after('source_locale');
            $blueprint->json('body_translations')->nullable()->after('title_translations');
            $blueprint->json('button_label_translations')->nullable()->after('body_translations');
        });

        $this->copyColumns('_translations', static fn (string $text, string $sourceLocale): string => json_encode(
            [$sourceLocale => $text],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        ));
        $this->replaceColumns('_translations');

        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->json('title')->nullable(false)->change();
            $blueprint->json('body')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations. Each column keeps only the text in the language the announcement was written in.
     */
    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->string('title_text', 120)->nullable()->after('source_locale');
            $blueprint->text('body_text')->nullable()->after('title_text');
            $blueprint->string('button_label_text', 40)->nullable()->after('body_text');
        });

        $this->copyColumns('_text', $this->sourceText(...));
        $this->replaceColumns('_text');

        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->string('title', 120)->nullable(false)->change();
            $blueprint->text('body')->nullable(false)->change();
            $blueprint->dropColumn('source_locale');
        });
    }

    /**
     * Copy every content column into its column with the given suffix, converting each value that is not null.
     *
     * @param  Closure(string, string): ?string  $convert  Receives the stored value and the source language.
     */
    private function copyColumns(string $suffix, Closure $convert): void
    {
        DB::table('announcements')->orderBy('id')->chunkById(100, function (Collection $announcements) use ($suffix, $convert): void {
            foreach ($announcements as $announcement) {
                /** @var array<string, mixed> $row */
                $row = (array) $announcement;
                $sourceLocale = is_string($row['source_locale']) ? $row['source_locale'] : self::EXISTING_SOURCE_LOCALE;
                $copies = [];

                foreach (self::TRANSLATABLE_COLUMNS as $column) {
                    $copies[$column.$suffix] = is_string($row[$column]) ? $convert($row[$column], $sourceLocale) : null;
                }

                DB::table('announcements')->where('id', $row['id'])->update($copies);
            }
        });
    }

    /**
     * Drop the content columns and give their names to the copies that end with the given suffix.
     */
    private function replaceColumns(string $suffix): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->dropColumn(self::TRANSLATABLE_COLUMNS);
        });

        Schema::table('announcements', function (Blueprint $blueprint) use ($suffix): void {
            foreach (self::TRANSLATABLE_COLUMNS as $column) {
                $blueprint->renameColumn($column.$suffix, $column);
            }
        });
    }

    /**
     * The text of a translated value in the language it was written in, or in its first language when that one is
     * missing.
     */
    private function sourceText(string $translations, string $sourceLocale): ?string
    {
        $textsByLocale = json_decode($translations, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($textsByLocale)) {
            return null;
        }

        $sourceText = $textsByLocale[$sourceLocale] ?? reset($textsByLocale);

        return is_string($sourceText) ? $sourceText : null;
    }
};
