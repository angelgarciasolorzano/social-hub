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
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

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
                    ->schema([
                        TextInput::make('title')
                            ->label(TranslatedText::of('admin/announcements.fields.title'))
                            ->required()
                            ->maxLength(Announcement::TITLE_MAX_LENGTH)
                            ->live(onBlur: true),
                        RichEditor::make('body')
                            ->label(TranslatedText::of('admin/announcements.fields.message'))
                            ->required()
                            ->fileAttachments(false)
                            ->live(onBlur: true)
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'strike', 'link'],
                                ['h2', 'h3'],
                                ['bulletList', 'orderedList', 'blockquote'],
                                ['undo', 'redo'],
                            ]),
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
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label(TranslatedText::of('admin/announcements.fields.type'))
                            ->options(self::typeOptions())
                            ->default(AnnouncementType::Info->value)
                            ->required()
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
                            ->live(),
                        Select::make('audience')
                            ->label(TranslatedText::of('admin/announcements.fields.audience'))
                            ->options(self::audienceOptions())
                            ->default(AnnouncementAudience::All->value)
                            ->required()
                            ->live()
                            ->disabled(fn (Get $get): bool => self::isBanner($get('display')))
                            ->helperText(fn (Get $get): ?string => self::isBanner($get('display'))
                                ? TranslatedText::of('admin/announcements.form.banner_audience_helper')
                                : null),
                        Radio::make('display')
                            ->label(TranslatedText::of('admin/announcements.fields.display'))
                            ->options(self::displayOptions())
                            ->descriptions(self::displayDescriptions())
                            ->default(AnnouncementDisplay::Toast->value)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $set('display_was_chosen', true);

                                if (self::isBanner($state)) {
                                    $set('audience', AnnouncementAudience::All->value);
                                }
                            })
                            ->helperText(fn (Get $get): ?string => self::hasImage($get('image')) && ! self::isDisplay($get('display'), AnnouncementDisplay::Card)
                                ? TranslatedText::of('admin/announcements.form.card_image_hint')
                                : null)
                            ->hint(fn (Get $get, ?Announcement $record): ?string => self::overlappingDialogsHint($get, $record))
                            ->hintIcon(fn (Get $get, ?Announcement $record): ?Heroicon => self::overlappingDialogsHint($get, $record) === null ? null : Heroicon::ExclamationTriangle)
                            ->hintColor('warning'),
                        Hidden::make('display_was_chosen')
                            ->default(false)
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Hidden $hidden, ?Announcement $record): void {
                                $hidden->state($record instanceof Announcement);
                            }),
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
                    ->columns(2)
                    ->schema([
                        Toggle::make('has_button')
                            ->label(TranslatedText::of('admin/announcements.form.has_button'))
                            ->live()
                            ->columnSpanFull()
                            ->afterStateHydrated(function (Toggle $toggle, ?Announcement $record): void {
                                $toggle->state($record?->button_url !== null);
                            }),
                        TextInput::make('button_label')
                            ->label(TranslatedText::of('admin/announcements.fields.button_text'))
                            ->required()
                            ->maxLength(Announcement::BUTTON_LABEL_MAX_LENGTH)
                            ->live(onBlur: true)
                            ->visible(fn (Get $get): bool => $get->boolean('has_button')),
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
     * Whether changing the current form state would return an approved announcement to review.
     */
    private static function shouldWarnAboutResubmission(Get $get, ?Announcement $announcement): bool
    {
        if (! $announcement instanceof Announcement || $announcement->status !== AnnouncementStatus::Approved) {
            return false;
        }

        $hasButton = $get->boolean('has_button');

        return trim(self::stringState($get('title'))) !== $announcement->title
            || self::stringState($get('body')) !== $announcement->body
            || ! self::enumStateMatches($get('type'), $announcement->type)
            || ! self::enumStateMatches($get('category'), $announcement->category)
            || ! self::enumStateMatches($get('audience'), $announcement->audience)
            || ! self::enumStateMatches($get('display'), $announcement->display)
            || ($hasButton ? self::nullableStringState($get('button_label')) : null) !== $announcement->button_label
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
     * Read a string value from form state without converting invalid values.
     */
    private static function stringState(mixed $state): string
    {
        return \is_string($state) ? $state : '';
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
     * The presentation suggested until the administrator picks one: a dialog for critical announcements, a news
     * card when there is an image, and a toast for the rest.
     */
    private static function suggestedDisplay(mixed $type, mixed $image): AnnouncementDisplay
    {
        $announcementType = $type instanceof AnnouncementType ? $type : AnnouncementType::tryFrom(\is_string($type) ? $type : '');

        return match (true) {
            $announcementType === AnnouncementType::Critical => AnnouncementDisplay::Dialog,
            self::hasImage($image) => AnnouncementDisplay::Card,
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
     * Whether the form is set to the guest banner, which always targets everyone.
     */
    private static function isBanner(mixed $state): bool
    {
        return self::isDisplay($state, AnnouncementDisplay::Banner);
    }

    /**
     * A warning about the other dialogs whose schedule crosses this one, so administrators avoid stacking
     * interruptions; it never blocks saving.
     */
    private static function overlappingDialogsHint(Get $get, ?Announcement $record): ?string
    {
        $isDialog = self::isDisplay($get('display'), AnnouncementDisplay::Dialog);
        $startsAt = self::dateFrom($get('starts_at'));

        if (! $isDialog || ! $startsAt instanceof CarbonImmutable) {
            return null;
        }

        $overlappingDialogs = Announcement::query()
            ->dialogsOverlapping($startsAt, self::dateFrom($get('ends_at')), $record?->id)
            ->count();

        return $overlappingDialogs === 0
            ? null
            : trans_choice('admin/announcements.form.overlapping_dialogs', $overlappingDialogs);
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
