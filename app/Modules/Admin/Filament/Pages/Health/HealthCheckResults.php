<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health;

use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Support\Translation\TranslatedText;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Override;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults as PluginHealthCheckResults;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * The Health page of the laravel-health plugin, in the panel's language. `health:check` stores the checks'
 * labels, summaries and messages in English, so they are replaced when shown: the label by the check's name
 * with `admin/monitoring.health.checks.*`, and the fixed summaries and messages with `summaries.*` and
 * `messages.*`, keyed by the stored text. A text with numbers or names in it, or with no translation, stays. Its
 * own view, a copy of the plugin's, links each card of the latest run to the check's detail page.
 */
class HealthCheckResults extends PluginHealthCheckResults
{
    #[Override]
    protected string $view = 'admin::filament.health.health-check-results';

    /**
     * How many checks failed in the latest run, or nothing when none did.
     */
    #[Override]
    public static function getNavigationBadge(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failingHealthChecks();

        return $count === null ? null : (string) $count;
    }

    #[Override]
    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    #[Override]
    public static function getNavigationBadgeTooltip(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failingHealthChecks();

        return $count === null ? null : trans_choice('admin/monitoring.navigation_badges.health', $count);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    protected function getViewData(): array
    {
        $viewData = parent::getViewData();
        $checkResults = $viewData['checkResults'] ?? null;

        if ($checkResults instanceof StoredCheckResults) {
            $checkResults->storedCheckResults->each(static function (StoredCheckResult $storedCheckResult): void {
                $storedCheckResult->label = self::checkLabel($storedCheckResult);
                $storedCheckResult->shortSummary = self::translatedText('summaries', $storedCheckResult->shortSummary);
                $storedCheckResult->notificationMessage = self::translatedText('messages', $storedCheckResult->notificationMessage ?? '');
            });
        }

        return $viewData;
    }

    /**
     * The translated name of a stored check, or its stored label when the check has no translation.
     */
    public static function checkLabel(StoredCheckResult $storedCheckResult): string
    {
        return self::labelFor($storedCheckResult->name, $storedCheckResult->label);
    }

    /**
     * The translated name of the check with the given name, or the given stored label when it has no translation.
     */
    public static function labelFor(string $checkName, string $storedLabel): string
    {
        $translationKey = 'admin/monitoring.health.checks.'.Str::snake($checkName);

        return Lang::has($translationKey)
            ? TranslatedText::of($translationKey)
            : $storedLabel;
    }

    /**
     * The panel's translation of a fixed summary or message the package stores in English, keyed by the text as
     * `Str::slug($text, '_')` (`Not running` is `not_running`), or the stored text when it has none.
     *
     * @param  'summaries'|'messages'  $group
     */
    public static function translatedText(string $group, string $storedText): string
    {
        if ($storedText === '') {
            return $storedText;
        }

        $translationKey = "admin/monitoring.health.{$group}.".Str::slug($storedText, '_');

        return Lang::has($translationKey)
            ? TranslatedText::of($translationKey)
            : $storedText;
    }
}
