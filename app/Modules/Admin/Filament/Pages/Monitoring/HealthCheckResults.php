<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Monitoring;

use App\Support\Translation\TranslatedText;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Override;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults as PluginHealthCheckResults;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * The Health page of the laravel-health plugin, with the name of each check in the panel's language.
 * `health:check` stores the checks' labels in the language it runs in, so they are replaced when
 * shown, by the check's name, with `admin/monitoring.health.checks.*`; an unknown check keeps its label.
 */
class HealthCheckResults extends PluginHealthCheckResults
{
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
            });
        }

        return $viewData;
    }

    /**
     * The translated name of a stored check, or its stored label when the check has no translation.
     */
    public static function checkLabel(StoredCheckResult $storedCheckResult): string
    {
        $translationKey = 'admin/monitoring.health.checks.'.Str::snake($storedCheckResult->name);

        return Lang::has($translationKey)
            ? TranslatedText::of($translationKey)
            : $storedCheckResult->label;
    }
}
