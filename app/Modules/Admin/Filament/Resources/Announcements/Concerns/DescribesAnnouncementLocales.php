<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\User\Enums\PreferredLocale;
use App\Support\Translation\TranslatedText;

/**
 * The languages an announcement is written in, as the form, the table and the infolist show them.
 */
trait DescribesAnnouncementLocales
{
    /**
     * The code of every language of the application, in the order of the enum.
     *
     * @return list<string>
     */
    private static function localeValues(): array
    {
        return array_map(fn (PreferredLocale $preferredLocale): string => $preferredLocale->value, PreferredLocale::cases());
    }

    /**
     * The translated name of a language.
     */
    private static function localeLabel(string $locale): string
    {
        return TranslatedText::of('admin/announcements.options.locale.'.$locale);
    }

    /**
     * @return array<string, string>
     */
    private static function localeOptions(): array
    {
        $localeOptions = [];

        foreach (self::localeValues() as $locale) {
            $localeOptions[$locale] = self::localeLabel($locale);
        }

        return $localeOptions;
    }

    /**
     * The languages of the application, the given one first and the rest in the order of the enum.
     *
     * @return list<PreferredLocale>
     */
    private static function localesWithSourceFirst(PreferredLocale $sourceLocale): array
    {
        return [
            $sourceLocale,
            ...array_values(array_filter(
                PreferredLocale::cases(),
                fn (PreferredLocale $preferredLocale): bool => $preferredLocale !== $sourceLocale,
            )),
        ];
    }
}
