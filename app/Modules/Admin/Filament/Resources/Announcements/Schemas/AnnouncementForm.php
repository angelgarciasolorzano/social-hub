<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Schemas;

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use App\User\Enums\PreferredLocale;
use App\User\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class AnnouncementForm
{
    /**
     * The largest banner image accepted, in kilobytes.
     */
    public const int IMAGE_MAX_SIZE_KILOBYTES = 2048;

    /**
     * The longest button link accepted, matching its column.
     */
    public const int BUTTON_URL_MAX_LENGTH = 2048;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Callout::make(TranslatedText::of('admin/announcements.form.reapproval_notice_heading'))
                    ->description(TranslatedText::of('admin/announcements.form.reapproval_notice_description'))
                    ->warning()
                    ->visible(fn (Get $get, ?Announcement $record): bool => self::shouldWarnAboutResubmission($get, $record))
                    ->columnSpanFull(),
                Section::make(TranslatedText::of('admin/announcements.sections.content'))
                    ->description(TranslatedText::of('admin/announcements.form.translations_helper'))
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->collapsible()
                    ->schema([
                        Select::make('source_locale')
                            ->label(TranslatedText::of('admin/announcements.fields.source_locale'))
                            ->options(self::localeOptions())
                            ->default(fn (): string => self::administratorLocale()->value)
                            ->required()
                            ->live(),
                        Tabs::make(TranslatedText::of('admin/announcements.sections.translations'))
                            ->tabs(fn (Get $get): array => self::translationTabs(self::sourceLocaleFrom($get('source_locale')))),
                        SpatieMediaLibraryFileUpload::make('image')
                            ->label(TranslatedText::of('admin/announcements.fields.image'))
                            ->collection(Announcement::IMAGE_MEDIA_COLLECTION)
                            ->image()
                            ->maxSize(self::IMAGE_MAX_SIZE_KILOBYTES)
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if (! $get->boolean('display_was_chosen')) {
                                    $set('display', self::suggestedDisplay($get('type'), $state)->value);
                                }
                            }),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.display'))
                    ->description(TranslatedText::of('admin/announcements.form.display_description'))
                    ->icon(Heroicon::OutlinedRectangleGroup)
                    ->collapsible()
                    ->columns([
                        'default' => 1,
                        'md' => 3,
                    ])
                    ->schema([
                        Radio::make('display')
                            ->label(TranslatedText::of('admin/announcements.fields.display'))
                            ->options(self::displayOptions())
                            ->descriptions(self::displayDescriptions())
                            ->columns([
                                'default' => 1,
                                'md' => 2,
                            ])
                            ->columnSpanFull()
                            ->default(AnnouncementDisplay::Toast->value)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $set('display_was_chosen', true);

                                if (self::isBanner($state)) {
                                    $set('audience', AnnouncementAudience::All->value);
                                }
                            })
                            ->helperText(fn (Get $get): ?string => self::hasImage($get('image')) && ! self::isCard($get('display'))
                                ? TranslatedText::of('admin/announcements.form.card_image_hint')
                                : null),
                        Callout::make(TranslatedText::of('admin/announcements.form.overlapping_slot_heading'))
                            ->description(fn (Get $get, ?Announcement $record): ?HtmlString => self::overlappingSlotWarning($get, $record))
                            ->warning()
                            ->visible(fn (Get $get, ?Announcement $record): bool => self::overlappingSlotWarning($get, $record) instanceof HtmlString)
                            ->columnSpanFull(),
                        Select::make('type')
                            ->label(TranslatedText::of('admin/announcements.fields.type'))
                            ->options(self::typeOptions())
                            ->default(AnnouncementType::Info->value)
                            ->required()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: TranslatedText::of('admin/announcements.form.type_hint'))
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                                if (! $get->boolean('display_was_chosen')) {
                                    $set('display', self::suggestedDisplay($state, $get('image'))->value);
                                }
                            }),
                        Select::make('category')
                            ->label(TranslatedText::of('admin/announcements.fields.category'))
                            ->options(self::categoryOptions())
                            ->default(AnnouncementCategory::Feature->value)
                            ->required()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: TranslatedText::of('admin/announcements.form.category_hint'))
                            ->live(),
                        Select::make('audience')
                            ->label(TranslatedText::of('admin/announcements.fields.audience'))
                            ->options(self::audienceOptions())
                            ->default(AnnouncementAudience::All->value)
                            ->required()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: TranslatedText::of('admin/announcements.form.audience_hint'))
                            ->live()
                            ->disabled(fn (Get $get): bool => self::isBanner($get('display')))
                            ->helperText(fn (Get $get): ?string => self::isBanner($get('display'))
                                ? TranslatedText::of('admin/announcements.form.banner_audience_helper')
                                : null),
                        Hidden::make('display_was_chosen')
                            ->default(false)
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Hidden $hidden, ?Announcement $record): void {
                                $hidden->state($record instanceof Announcement);
                            }),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.schedule'))
                    ->description(TranslatedText::of('admin/announcements.form.schedule_description'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->collapsible()
                    ->columns([
                        'default' => 1,
                        'md' => 2,
                    ])
                    ->schema([
                        DateTimePicker::make('starts_at')
                            ->label(TranslatedText::of('admin/announcements.fields.starts_at'))
                            ->default(now())
                            ->required()
                            ->live(onBlur: true),
                        DateTimePicker::make('ends_at')
                            ->label(TranslatedText::of('admin/announcements.fields.ends_at'))
                            ->helperText(TranslatedText::of('admin/announcements.form.ends_at_helper'))
                            ->after('starts_at')
                            ->live(onBlur: true),
                    ]),
                Section::make(TranslatedText::of('admin/announcements.sections.button'))
                    ->description(TranslatedText::of('admin/announcements.form.button_description'))
                    ->icon(Heroicon::OutlinedCursorArrowRays)
                    ->collapsible()
                    ->columns(2)
                    ->schema([
                        Toggle::make('has_button')
                            ->label(TranslatedText::of('admin/announcements.form.has_button'))
                            ->live()
                            ->columnSpanFull()
                            ->afterStateHydrated(function (Toggle $toggle, ?Announcement $record): void {
                                $toggle->state($record?->button_url !== null);
                            }),
                        TextInput::make('button_url')
                            ->label(TranslatedText::of('admin/announcements.fields.button_link'))
                            ->helperText(TranslatedText::of('admin/announcements.form.button_link_helper'))
                            ->required()
                            ->maxLength(self::BUTTON_URL_MAX_LENGTH)
                            ->live(onBlur: true)
                            ->rule(fn (): Closure => self::buttonUrlRule())
                            ->visible(fn (Get $get): bool => $get->boolean('has_button')),
                    ]),
            ]);
    }

    /**
     * One tab per language of the application, the language the announcement is written in first. Its title, message
     * and button text are required; another language is optional, but once it has a title or a message it needs both.
     * Only the title shows the translation message: the rich editor validates its required state with its own rule.
     *
     * @return list<Tab>
     */
    private static function translationTabs(PreferredLocale $sourceLocale): array
    {
        $tabs = [];

        foreach (self::localesWithSourceFirst($sourceLocale) as $preferredLocale) {
            $locale = $preferredLocale->value;
            $isSourceLocale = $preferredLocale === $sourceLocale;
            $translationMessages = $isSourceLocale
                ? []
                : ['required' => TranslatedText::of('admin/announcements.form.translation_requires_title_and_body')];

            $tabs[] = Tab::make(TranslatedText::of('admin/announcements.options.locale.'.$locale))
                ->schema([
                    TextInput::make('title.'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.title'))
                        ->required(fn (Get $get): bool => $isSourceLocale || self::hasText($get('body.'.$locale)))
                        ->validationMessages($translationMessages)
                        ->maxLength(Announcement::TITLE_MAX_LENGTH)
                        ->live(onBlur: true),
                    RichEditor::make('body.'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.message'))
                        ->required(fn (Get $get): bool => $isSourceLocale || self::hasText($get('title.'.$locale)))
                        ->fileAttachments(false)
                        ->live(onBlur: true)
                        ->toolbarButtons([
                            ['bold', 'italic', 'underline', 'strike', 'link'],
                            ['h2', 'h3'],
                            ['bulletList', 'orderedList', 'blockquote'],
                            ['undo', 'redo'],
                        ]),
                    TextInput::make('button_label.'.$locale)
                        ->label(TranslatedText::of('admin/announcements.fields.button_text'))
                        ->required($isSourceLocale)
                        ->maxLength(Announcement::BUTTON_LABEL_MAX_LENGTH)
                        ->live(onBlur: true)
                        ->visible(fn (Get $get): bool => $get->boolean('has_button')),
                ]);
        }

        return $tabs;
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

    /**
     * The language selected as the original one, or the administrator's language while none is selected.
     */
    private static function sourceLocaleFrom(mixed $state): PreferredLocale
    {
        if ($state instanceof PreferredLocale) {
            return $state;
        }

        return PreferredLocale::tryFrom(\is_string($state) ? $state : '') ?? self::administratorLocale();
    }

    /**
     * The language of the signed-in administrator, the default language of a new announcement.
     */
    private static function administratorLocale(): PreferredLocale
    {
        $administrator = Filament::auth()->user();

        return $administrator instanceof User ? $administrator->preferred_locale : PreferredLocale::SPANISH;
    }

    /**
     * Whether a title or message state holds visible text, ignoring the empty paragraph an emptied rich editor leaves.
     */
    private static function hasText(mixed $state): bool
    {
        return self::richTextHtml($state) !== null;
    }

    /**
     * A message as HTML, whether the state holds the rich editor's document or HTML, rendered the same way for both so
     * they can be compared; null when it has no visible text.
     */
    private static function richTextHtml(mixed $state): ?string
    {
        if (\is_string($state)) {
            $content = $state;
        } elseif (\is_array($state)) {
            $content = [];

            foreach ($state as $key => $value) {
                if (\is_string($key)) {
                    $content[$key] = $value;
                }
            }
        } else {
            return null;
        }

        $html = trim(RichContentRenderer::make($content)->toHtml());

        return trim(strip_tags($html)) === '' ? null : $html;
    }

    /**
     * The filled translations of a text in the form state, trimmed and keyed by locale like AnnouncementData
     * normalizes them, in a fixed order for comparing. A message is compared as rendered HTML, and one without
     * visible text counts as empty.
     *
     * @return array<string, string>
     */
    private static function translationsState(mixed $state, bool $isRichText = false): array
    {
        $translations = [];

        foreach (PreferredLocale::cases() as $preferredLocale) {
            $text = \is_array($state) ? ($state[$preferredLocale->value] ?? null) : null;

            if ($isRichText) {
                $html = self::richTextHtml($text);

                if ($html !== null) {
                    $translations[$preferredLocale->value] = $html;
                }
            } elseif (\is_string($text) && trim($text) !== '') {
                $translations[$preferredLocale->value] = trim($text);
            }
        }

        return $translations;
    }

    /**
     * The stored translations of an announcement text, in the same fixed order as `translationsState()`.
     *
     * @return array<string, string>
     */
    private static function storedTranslations(Announcement $announcement, string $attribute, bool $isRichText = false): array
    {
        return self::translationsState($announcement->getTranslations($attribute), $isRichText);
    }

    /**
     * Whether changing the current form state would return an approved announcement to review.
     */
    private static function shouldWarnAboutResubmission(Get $get, ?Announcement $announcement): bool
    {
        if (! $announcement instanceof Announcement || $announcement->status !== AnnouncementStatus::Approved) {
            return false;
        }

        $hasButton = $get->boolean('has_button');

        return ! self::enumStateMatches($get('source_locale'), $announcement->source_locale)
            || self::translationsState($get('title')) !== self::storedTranslations($announcement, 'title')
            || self::translationsState($get('body'), isRichText: true) !== self::storedTranslations($announcement, 'body', isRichText: true)
            || ! self::enumStateMatches($get('type'), $announcement->type)
            || ! self::enumStateMatches($get('category'), $announcement->category)
            || ! self::enumStateMatches($get('audience'), $announcement->audience)
            || ! self::enumStateMatches($get('display'), $announcement->display)
            || ($hasButton ? self::translationsState($get('button_label')) : []) !== self::storedTranslations($announcement, 'button_label')
            || ($hasButton ? self::nullableStringState($get('button_url')) : null) !== $announcement->button_url
            || self::imageStateChanged($get('image'), $announcement);
    }

    /**
     * Whether a form enum value matches its current model case.
     */
    private static function enumStateMatches(mixed $state, BackedEnum $currentValue): bool
    {
        if ($state instanceof BackedEnum) {
            $state = $state->value;
        }

        return $state === $currentValue->value;
    }

    /**
     * Normalize an optional text field like AnnouncementData does before saving it.
     */
    private static function nullableStringState(mixed $state): ?string
    {
        if (! \is_string($state)) {
            return null;
        }

        $state = trim($state);

        return $state === '' ? null : $state;
    }

    /**
     * Whether the image upload state differs from the announcement's current media.
     */
    private static function imageStateChanged(mixed $state, Announcement $announcement): bool
    {
        if ($state !== null && ! \is_array($state)) {
            return true;
        }

        $currentImageUuids = [];

        foreach (array_keys($state ?? []) as $imageUuid) {
            if (! \is_string($imageUuid)) {
                return true;
            }

            $currentImageUuids[] = $imageUuid;
        }

        $storedImageUuids = $announcement->getMedia(Announcement::IMAGE_MEDIA_COLLECTION)
            ->pluck('uuid')
            ->all();

        sort($currentImageUuids);
        sort($storedImageUuids);

        return $currentImageUuids !== $storedImageUuids;
    }

    /**
     * Whether the link is an https address or a path of this site without spaces or control characters;
     * anything else, such as `javascript:`, `//host` or `/\t/host`, could send users somewhere unsafe.
     */
    public static function isAllowedButtonUrl(string $url): bool
    {
        // Browsers drop tabs and line breaks while parsing a URL, so `/\t/evil.com` would become `//evil.com`.
        if (preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_contains($url, '\\');
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https';
    }

    /**
     * Validation rule for the button link.
     */
    private static function buttonUrlRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! \is_string($value) || ! self::isAllowedButtonUrl($value)) {
                $fail(TranslatedText::of('admin/announcements.form.button_link_invalid'));
            }
        };
    }

    /**
     * The presentation suggested until the administrator picks one: a dialog for critical announcements, the feed
     * card when there is an image, and a toast for the rest.
     */
    private static function suggestedDisplay(mixed $type, mixed $image): AnnouncementDisplay
    {
        $announcementType = $type instanceof AnnouncementType ? $type : AnnouncementType::tryFrom(\is_string($type) ? $type : '');

        return match (true) {
            $announcementType === AnnouncementType::Critical => AnnouncementDisplay::Dialog,
            self::hasImage($image) => AnnouncementDisplay::Feed,
            default => AnnouncementDisplay::Toast,
        };
    }

    /**
     * Whether the image upload holds a file, already stored or just uploaded. The field takes a single file, so its
     * state is the file itself, or an array keyed by upload id while it is being hydrated.
     */
    private static function hasImage(mixed $state): bool
    {
        return filled($state);
    }

    /**
     * Whether the form's display state is the given presentation, whether it holds the case or its value.
     */
    private static function isDisplay(mixed $state, AnnouncementDisplay $announcementDisplay): bool
    {
        return $state === $announcementDisplay || $state === $announcementDisplay->value;
    }

    /**
     * Whether the form is set to one of the cards, in the feed or in the corner, which show the image best.
     */
    private static function isCard(mixed $state): bool
    {
        return self::isDisplay($state, AnnouncementDisplay::Card) || self::isDisplay($state, AnnouncementDisplay::Feed);
    }

    /**
     * Whether the form is set to the guest banner, which always targets everyone.
     */
    private static function isBanner(mixed $state): bool
    {
        return self::isDisplay($state, AnnouncementDisplay::Banner);
    }

    /**
     * The dates an announcement is shown, for the overlap warnings of the form, the detail and the approval.
     */
    public static function overlapDates(Announcement $announcement): string
    {
        $startsAt = $announcement->starts_at->isoFormat('lll');

        return $announcement->ends_at instanceof CarbonImmutable
            ? TranslatedText::of('admin/announcements.overlap.dates', ['start' => $startsAt, 'end' => $announcement->ends_at->isoFormat('lll')])
            : TranslatedText::of('admin/announcements.overlap.dates_open', ['start' => $startsAt]);
    }

    /**
     * A warning naming the earliest announcement that competes with this one for a presentation that shows a single
     * announcement at a time, and how many more do, so administrators avoid hiding one behind another; it never
     * blocks saving. The title is escaped and shown in bold.
     */
    private static function overlappingSlotWarning(Get $get, ?Announcement $record): ?HtmlString
    {
        $displayState = $get('display');

        $announcementDisplay = $displayState instanceof AnnouncementDisplay
            ? $displayState
            : (\is_string($displayState) ? AnnouncementDisplay::tryFrom($displayState) : null);

        $startsAt = self::dateFrom($get('starts_at'));

        if (! $announcementDisplay instanceof AnnouncementDisplay || ! $startsAt instanceof CarbonImmutable) {
            return null;
        }

        $overlappingAnnouncements = Announcement::query()
            ->overlappingInSlot($announcementDisplay, $startsAt, self::dateFrom($get('ends_at')), $record?->id)
            ->oldest('starts_at')
            ->orderBy('id')
            ->get();

        $earliestAnnouncement = $overlappingAnnouncements->first();

        if (! $earliestAnnouncement instanceof Announcement) {
            return null;
        }

        return new HtmlString(trans_choice('admin/announcements.form.overlapping_slot', $overlappingAnnouncements->count() - 1, [
            'title' => '<strong>'.e($earliestAnnouncement->title).'</strong>',
            'dates' => e(self::overlapDates($earliestAnnouncement)),
            'display' => e(Str::lower($announcementDisplay->label())),
        ]));
    }

    private static function dateFrom(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        return \is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function localeOptions(): array
    {
        $localeOptions = [];

        foreach (PreferredLocale::cases() as $preferredLocale) {
            $localeOptions[$preferredLocale->value] = TranslatedText::of('admin/announcements.options.locale.'.$preferredLocale->value);
        }

        return $localeOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function displayOptions(): array
    {
        $displayOptions = [];

        foreach (AnnouncementDisplay::cases() as $announcementDisplay) {
            $displayOptions[$announcementDisplay->value] = $announcementDisplay->label();
        }

        return $displayOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function displayDescriptions(): array
    {
        $displayDescriptions = [];

        foreach (AnnouncementDisplay::cases() as $announcementDisplay) {
            $displayDescriptions[$announcementDisplay->value] = $announcementDisplay->description();
        }

        return $displayDescriptions;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $typeOptions = [];

        foreach (AnnouncementType::cases() as $announcementType) {
            $typeOptions[$announcementType->value] = $announcementType->label();
        }

        return $typeOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        $categoryOptions = [];

        foreach (AnnouncementCategory::cases() as $announcementCategory) {
            $categoryOptions[$announcementCategory->value] = $announcementCategory->label();
        }

        return $categoryOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function audienceOptions(): array
    {
        $audienceOptions = [];

        foreach (AnnouncementAudience::cases() as $announcementAudience) {
            $audienceOptions[$announcementAudience->value] = $announcementAudience->label();
        }

        return $audienceOptions;
    }
}
