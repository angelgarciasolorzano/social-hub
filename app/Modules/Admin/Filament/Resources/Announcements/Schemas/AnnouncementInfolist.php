<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Schemas;

use App\Modules\Admin\Filament\Resources\Announcements\Tables\AnnouncementsTable;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use App\User\Enums\PreferredLocale;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class AnnouncementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(TranslatedText::of('admin/announcements.sections.content'))
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->schema([
                        TextEntry::make('source_locale')
                            ->label(TranslatedText::of('admin/announcements.fields.source_locale'))
                            ->formatStateUsing(fn (PreferredLocale $state): string => TranslatedText::of('admin/announcements.options.locale.'.$state->value)),
                        Tabs::make(TranslatedText::of('admin/announcements.sections.translations'))
                            ->tabs(fn (?Announcement $record): array => self::translationTabs($record)),
                        SpatieMediaLibraryImageEntry::make('image')
                            ->label(TranslatedText::of('admin/announcements.fields.image'))
                            ->collection(Announcement::IMAGE_MEDIA_COLLECTION)
                            ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_image')),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.display'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->columns([
                        'default' => 1,
                        'sm' => 3,
                    ])
                    ->schema([
                        TextEntry::make('status')
                            ->label(TranslatedText::of('admin/common.fields.status'))
                            ->state(fn (Announcement $record): ?AnnouncementStatus => AnnouncementsTable::statusForRecord($record))
                            ->badge()
                            ->formatStateUsing(fn (?AnnouncementStatus $state): ?string => AnnouncementsTable::statusLabel($state))
                            ->color(fn (?AnnouncementStatus $state): string => AnnouncementsTable::statusColor($state)),
                        TextEntry::make('type')
                            ->label(TranslatedText::of('admin/announcements.fields.type'))
                            ->badge()
                            ->formatStateUsing(fn (AnnouncementType $state): string => $state->label())
                            ->color(fn (AnnouncementType $state): string => AnnouncementsTable::typeColor($state)),
                        TextEntry::make('audience')
                            ->label(TranslatedText::of('admin/announcements.fields.audience'))
                            ->formatStateUsing(fn (AnnouncementAudience $state): string => $state->label()),
                        TextEntry::make('display')
                            ->label(TranslatedText::of('admin/announcements.fields.display'))
                            ->badge()
                            ->color('gray')
                            ->formatStateUsing(fn (AnnouncementDisplay $state): string => $state->label())
                            ->icon(fn (AnnouncementDisplay $state): Heroicon => AnnouncementsTable::displayIcon($state)),
                        TextEntry::make('category')
                            ->label(TranslatedText::of('admin/announcements.fields.category'))
                            ->badge()
                            ->color('gray')
                            ->formatStateUsing(fn (AnnouncementCategory $state): string => $state->label()),
                        TextEntry::make('starts_at')
                            ->label(TranslatedText::of('admin/announcements.fields.starts_at'))
                            ->dateTime(),
                        TextEntry::make('ends_at')
                            ->label(TranslatedText::of('admin/announcements.fields.ends_at'))
                            ->dateTime()
                            ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_end_date')),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.button'))
                    ->icon(Heroicon::OutlinedCursorArrowRays)
                    ->columns([
                        'default' => 1,
                        'sm' => 2,
                    ])
                    ->schema([
                        TextEntry::make('button_url')
                            ->label(TranslatedText::of('admin/announcements.fields.button_link'))
                            ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_button')),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.history'))
                    ->icon(Heroicon::OutlinedUser)
                    ->columns([
                        'default' => 1,
                        'sm' => 3,
                    ])
                    ->schema([
                        TextEntry::make('creator.name')
                            ->label(TranslatedText::of('admin/announcements.fields.created_by'))
                            ->placeholder(TranslatedText::of('admin/announcements.placeholders.deleted_user')),
                        TextEntry::make('created_at')
                            ->label(TranslatedText::of('admin/announcements.fields.created_at'))
                            ->dateTime(),
                        TextEntry::make('updated_at')
                            ->label(TranslatedText::of('admin/announcements.fields.updated_at'))
                            ->dateTime(),
                    ]),
            ]);
    }

    /**
     * One tab per language of the application, the original language first, with the title, message and button text
     * of that language; a language without translation says users see the original text.
     *
     * @return list<Tab>
     */
    private static function translationTabs(?Announcement $announcement): array
    {
        $sourceLocale = $announcement instanceof Announcement ? $announcement->source_locale : PreferredLocale::SPANISH;

        $locales = [
            $sourceLocale,
            ...array_filter(PreferredLocale::cases(), fn (PreferredLocale $preferredLocale): bool => $preferredLocale !== $sourceLocale),
        ];

        $tabs = [];

        foreach ($locales as $preferredLocale) {
            $locale = $preferredLocale->value;

            $tabs[] = Tab::make(TranslatedText::of('admin/announcements.options.locale.'.$locale))
                ->schema([
                    TextEntry::make('title_'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.title'))
                        ->state(fn (Announcement $record): ?string => self::translationOf($record, 'title', $locale))
                        ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_translation')),
                    TextEntry::make('body_'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.message'))
                        ->state(fn (Announcement $record): ?HtmlString => $record->hasTranslation('body', $locale)
                            ? new HtmlString($record->safeBodyHtml($locale))
                            : null)
                        ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_translation'))
                        ->prose(),
                    TextEntry::make('button_label_'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.button_text'))
                        ->state(fn (Announcement $record): ?string => self::translationOf($record, 'button_label', $locale))
                        ->placeholder(TranslatedText::of('admin/announcements.placeholders.no_translation'))
                        ->visible(fn (Announcement $record): bool => $record->button_url !== null),
                ]);
        }

        return $tabs;
    }

    /**
     * The text of an announcement in the given language, without falling back to another one.
     */
    private static function translationOf(Announcement $announcement, string $attribute, string $locale): ?string
    {
        $translation = $announcement->getTranslationWithoutFallback($attribute, $locale);

        return \is_string($translation) && $translation !== '' ? $translation : null;
    }
}
