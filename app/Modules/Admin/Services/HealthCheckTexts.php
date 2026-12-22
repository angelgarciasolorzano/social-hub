<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Support\Translation\TranslatedText;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The only place that translates what the health checks store in English: the name, the summary and the message of a
 * run. A fixed text is found by its slug in `admin/health.summaries` or `messages`; one with numbers or names in it, by
 * the pattern of the check that writes it. A text that matches nothing, such as one the package changed, stays as it
 * was stored, and so does the technical part of an error. Nothing stored changes.
 */
final readonly class HealthCheckTexts
{
    use FormatsLocalizedNumbers;

    private const string NUMBER = '\d+(?:\.\d+)?';

    /**
     * The summaries with a number, as the checks write them, keyed by the full translation key.
     *
     * @var array<string, string>
     */
    private const array SUMMARY_PATTERNS = [
        'admin/health.summary_patterns.memory_used' => '/^(?<value>'.self::NUMBER.') MB used$/',
        'admin/health.detail.measurements.units.gb' => '/^(?<value>'.self::NUMBER.') GB$/',
        'admin/health.detail.measurements.units.percent' => '/^(?<value>'.self::NUMBER.')%$/',
    ];

    /**
     * The messages with numbers or names, as the checks write them, keyed by the full translation key. Each named
     * group fills the placeholder with its name.
     *
     * @var array<string, string>
     */
    private const array MESSAGE_PATTERNS = [
        'admin/health.message_patterns.disk_almost_full' => '/^The disk is almost full \((?<percentage>'.self::NUMBER.')% used\)\.$/',
        'admin/health.message_patterns.redis_memory_failure' => '/^Redis memory usage is (?<usage>'.self::NUMBER.') MB\. The fail threshold is (?<limit>'.self::NUMBER.') MB\.$/',
        'admin/health.message_patterns.redis_memory_warning' => '/^Redis memory usage is (?<usage>'.self::NUMBER.') MB\. The warning threshold is (?<limit>'.self::NUMBER.') MB\.$/',
        'admin/health.message_patterns.database_too_big' => '/^Database size is (?<size>'.self::NUMBER.') GB, which is above the threshold of (?<limit>'.self::NUMBER.') GB$/',
        'admin/health.message_patterns.schedule_late' => '/^The last run of the schedule was more than (?<minutes>'.self::NUMBER.') minutes ago\.$/',
        'admin/health.message_patterns.cache_error' => '/^An exception occurred with the application cache: `(?<error>.*)`$/s',
        'admin/health.message_patterns.redis_error' => '/^An exception occurred when connecting to Redis: `(?<error>.*)`$/s',
        'admin/health.message_patterns.database_error' => '/^Could not connect to the database: `(?<error>.*)`$/s',
        'admin/health.message_patterns.debug_mode' => '/^The debug mode was expected to be `(?<expected>\w+)`, but actually was `(?<actual>\w+)`$/',
        'admin/health.message_patterns.environment' => '/^The environment was expected to be `(?<expected>[^`]+)`, but actually was `(?<actual>[^`]+)`$/',
        'admin/health.message_patterns.reverb_connection_missing' => '/^The broadcasting connection `(?<connection>[^`]+)` does not exist or does not use the `reverb` driver\.$/',
        'admin/health.message_patterns.reverb_setting_missing' => '/^The `(?<setting>[^`]+)` of broadcasting connection `(?<connection>[^`]+)` is not set\.$/',
        'admin/health.message_patterns.reverb_package_missing' => '/^The `(?<package>[^`]+)` package is required to check the Reverb server\.$/',
        'admin/health.message_patterns.reverb_credentials_rejected' => '/^The Reverb server rejected the credentials of broadcasting connection `(?<connection>[^`]+)`\.$/',
        'admin/health.message_patterns.reverb_status_code' => '/^The Reverb server returned an unexpected status code `(?<code>-?\d+)`\.$/',
    ];

    /**
     * The message patterns whose placeholders are all numbers, so their translation reveals nothing internal.
     *
     * @var list<string>
     */
    private const array NUMERIC_MESSAGE_PATTERNS = [
        'admin/health.message_patterns.disk_almost_full',
        'admin/health.message_patterns.redis_memory_failure',
        'admin/health.message_patterns.redis_memory_warning',
        'admin/health.message_patterns.database_too_big',
        'admin/health.message_patterns.schedule_late',
    ];

    /**
     * The placeholders written as numbers in the panel's language; the others are printed as they were stored.
     *
     * @var list<string>
     */
    private const array NUMERIC_PLACEHOLDERS = ['value', 'percentage', 'usage', 'limit', 'size', 'minutes'];

    /**
     * `ScheduledTasksCheck` names the late and the failed tasks: `Late: one, two. Failed: three.`
     */
    private const string SCHEDULED_TASKS_PATTERN = '/^(?:Late: (?<late>.+?)\.)?(?: ?Failed: (?<failed>.+)\.)?$/';

    private const string BIG_TABLES_PATTERN = '/^(?:This table is|These tables are) too big: /';

    private const string BIG_TABLE_PATTERN = '/`(?<name>[^`]+)` \((?<size>'.self::NUMBER.') MB\)/';

    /**
     * The translated name of the check, or the given stored label when it has no translation.
     */
    public function label(string $checkName, string $storedLabel): string
    {
        $translationKey = 'admin/health.checks.'.Str::snake($checkName);

        return Lang::has($translationKey) ? TranslatedText::of($translationKey) : $storedLabel;
    }

    /**
     * The summary of a run in the panel's language, or as it was stored when nothing recognizes it.
     */
    public function summary(string $storedSummary): string
    {
        return $this->fixedText('summaries', $storedSummary)
            ?? $this->textFromPatterns(self::SUMMARY_PATTERNS, $storedSummary)
            ?? $storedSummary;
    }

    /**
     * The message of a run in the panel's language, or as it was stored when nothing recognizes it.
     */
    public function message(string $storedMessage): string
    {
        return $this->fixedText('messages', $storedMessage)
            ?? $this->textFromPatterns(self::MESSAGE_PATTERNS, $storedMessage)
            ?? $this->scheduledTasksMessage($storedMessage)
            ?? $this->bigTablesMessage($storedMessage)
            ?? $storedMessage;
    }

    /**
     * The message of a run in the panel's language only when it is a fixed text, one with only numbers in it or the
     * count of late and failed tasks; null for any other, so the technical part of an error, the names of tables and
     * any unknown text are never shown where that matters, such as in a report.
     */
    public function knownMessage(string $storedMessage): ?string
    {
        return $this->fixedText('messages', $storedMessage)
            ?? $this->textFromPatterns(array_intersect_key(self::MESSAGE_PATTERNS, array_flip(self::NUMERIC_MESSAGE_PATTERNS)), $storedMessage)
            ?? $this->scheduledTasksMessage($storedMessage);
    }

    /**
     * The translation of a text without numbers or names, keyed by its slug (`Not running` is `not_running`), or null.
     *
     * @param  'summaries'|'messages'  $group
     */
    private function fixedText(string $group, string $storedText): ?string
    {
        $slug = Str::slug($storedText, '_');
        $translationKey = "admin/health.{$group}.{$slug}";

        return $slug !== '' && Lang::has($translationKey) ? TranslatedText::of($translationKey) : null;
    }

    /**
     * The translation whose pattern matches the text, with the numbers in the panel's language, or null.
     *
     * @param  array<string, string>  $patterns
     */
    private function textFromPatterns(array $patterns, string $storedText): ?string
    {
        foreach ($patterns as $translationKey => $pattern) {
            if (preg_match($pattern, $storedText, $matches) !== 1) {
                continue;
            }

            $replacements = [];

            foreach ($matches as $placeholder => $value) {
                if (\is_string($placeholder)) {
                    $replacements[$placeholder] = \in_array($placeholder, self::NUMERIC_PLACEHOLDERS, true)
                        ? self::formattedNumber((float) $value, 2)
                        : $value;
                }
            }

            return TranslatedText::of($translationKey, $replacements);
        }

        return null;
    }

    /**
     * How many scheduled tasks are late and how many failed, without their technical names, or null for another text.
     */
    private function scheduledTasksMessage(string $storedMessage): ?string
    {
        if ($storedMessage === '' || preg_match(self::SCHEDULED_TASKS_PATTERN, $storedMessage, $matches) !== 1) {
            return null;
        }

        $sentences = [];

        foreach (['late' => 'late_tasks', 'failed' => 'failed_tasks'] as $group => $translationKey) {
            $taskNames = $matches[$group] ?? '';

            if ($taskNames !== '') {
                $sentences[] = trans_choice("admin/health.message_patterns.{$translationKey}", \count(explode(', ', $taskNames)));
            }
        }

        return implode(' ', $sentences);
    }

    /**
     * The tables over their limit with their size in the panel's language, or null for another text.
     */
    private function bigTablesMessage(string $storedMessage): ?string
    {
        if (preg_match(self::BIG_TABLES_PATTERN, $storedMessage) !== 1) {
            return null;
        }

        $tableCount = preg_match_all(self::BIG_TABLE_PATTERN, $storedMessage, $tables, PREG_SET_ORDER);

        if ($tableCount === false || $tableCount === 0) {
            return null;
        }

        $tableTexts = array_map(
            static fn (array $table): string => $table['name'].' ('.TranslatedText::of('admin/health.detail.measurements.units.mb', [
                'value' => self::formattedNumber((float) $table['size'], 2),
            ]).')',
            $tables,
        );

        return trans_choice('admin/health.message_patterns.tables_too_big', $tableCount, ['tables' => implode(', ', $tableTexts)]);
    }
}
