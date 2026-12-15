<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Data;

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\User\Enums\PreferredLocale;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

/**
 * The content and schedule of an announcement as the admin form submits it. Validation lives in
 * the form; this object only normalizes the state and maps it to the model columns. The title, body and button label
 * hold one text per language, keyed by locale: the language the announcement was written in first, then the
 * other languages in the order of `PreferredLocale::cases()`, so the same content always produces the same JSON.
 */
final class AnnouncementData extends Data
{
    /**
     * @param  array<string, string>  $title
     * @param  array<string, string>  $body
     * @param  array<string, string>  $buttonLabel  Empty when the announcement has no button.
     */
    public function __construct(
        public PreferredLocale $sourceLocale,
        public array $title,
        public array $body,
        public AnnouncementType $type,
        public AnnouncementAudience $audience,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public array $buttonLabel,
        public ?string $buttonUrl,
        public AnnouncementDisplay $display = AnnouncementDisplay::Toast,
        public AnnouncementCategory $category = AnnouncementCategory::Feature,
    ) {}

    /**
     * Build the data from the admin form state. The button is dropped when `has_button` is off,
     * even if its fields still hold text from before it was switched off; a missing display is a toast and a missing
     * category a new feature. A banner always targets everyone, since only guests see it.
     *
     * Each text arrives keyed by locale (`title.<locale>`). The language the announcement was written in needs a title
     * and a body; another language is dropped when both are empty, and so is a language the application does not
     * have. A text that arrives as a single string belongs to the language the announcement was written in, and a
     * missing language means Spanish, the language of the announcements written before translations existed.
     *
     * @param  array<string, mixed>  $state
     *
     * @throws InvalidArgumentException when a required field is missing or invalid
     */
    public static function fromFormState(array $state): self
    {
        $fluent = new Fluent($state);

        $hasButton = $fluent->boolean('has_button');

        $sourceLocale = blank($fluent->get('source_locale'))
            ? PreferredLocale::SPANISH
            : self::enumFrom($fluent, 'source_locale', PreferredLocale::class);

        [$titles, $bodies] = self::contentTranslations(
            self::localizedTexts($fluent, 'title', $sourceLocale),
            self::localizedTexts($fluent, 'body', $sourceLocale, isRichText: true),
            $sourceLocale,
        );

        $display = blank($fluent->get('display'))
            ? AnnouncementDisplay::Toast
            : self::enumFrom($fluent, 'display', AnnouncementDisplay::class);

        return new self(
            sourceLocale: $sourceLocale,
            title: $titles,
            body: $bodies,
            type: self::enumFrom($fluent, 'type', AnnouncementType::class),
            audience: $display === AnnouncementDisplay::Banner
                ? AnnouncementAudience::All
                : self::enumFrom($fluent, 'audience', AnnouncementAudience::class),
            startsAt: $fluent->date('starts_at')?->toImmutable()
                ?? throw new InvalidArgumentException('The announcement needs a start date.'),
            endsAt: $fluent->date('ends_at')?->toImmutable(),
            buttonLabel: $hasButton ? self::localizedTexts($fluent, 'button_label', $sourceLocale) : [],
            buttonUrl: $hasButton ? self::nullableString($fluent, 'button_url') : null,
            display: $display,
            category: blank($fluent->get('category'))
                ? AnnouncementCategory::Feature
                : self::enumFrom($fluent, 'category', AnnouncementCategory::class),
        );
    }

    /**
     * The model columns this data fills.
     *
     * @return array{source_locale: PreferredLocale, title: array<string, string>, body: array<string, string>, type: AnnouncementType, category: AnnouncementCategory, audience: AnnouncementAudience, display: AnnouncementDisplay, starts_at: CarbonImmutable, ends_at: CarbonImmutable|null, button_label: array<string, string>|null, button_url: string|null}
     */
    public function toModelAttributes(): array
    {
        return [
            'source_locale' => $this->sourceLocale,
            'title' => $this->title,
            'body' => $this->body,
            'type' => $this->type,
            'category' => $this->category,
            'audience' => $this->audience,
            'display' => $this->display,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'button_label' => $this->buttonLabel === [] ? null : $this->buttonLabel,
            'button_url' => $this->buttonUrl,
        ];
    }

    /**
     * Read an enum field that may arrive as its value or, when the form was filled from a model, as the case itself.
     *
     * @template TEnum of BackedEnum
     *
     * @param  Fluent<string, mixed>  $fluent
     * @param  class-string<TEnum>  $enumClass
     * @return TEnum
     *
     * @throws InvalidArgumentException when the field is missing or not a case of the enum
     */
    private static function enumFrom(Fluent $fluent, string $key, string $enumClass): BackedEnum
    {
        $value = $fluent->get($key);

        if ($value instanceof $enumClass) {
            return $value;
        }

        return $fluent->enum($key, $enumClass)
            ?? throw new InvalidArgumentException(\sprintf('The announcement field "%s" is not valid.', $key));
    }

    /**
     * Pair the titles and bodies of every language, dropping the languages where both are empty.
     *
     * @param  array<string, string>  $titles
     * @param  array<string, string>  $bodies
     * @return array{array<string, string>, array<string, string>}
     *
     * @throws InvalidArgumentException when the language the announcement was written in lacks its title or body,
     *                                  or another language has only one of them
     */
    private static function contentTranslations(array $titles, array $bodies, PreferredLocale $preferredLocale): array
    {
        throw_unless(
            isset($titles[$preferredLocale->value], $bodies[$preferredLocale->value]),
            InvalidArgumentException::class,
            'The announcement needs a title and a body in the language it was written in.',
        );

        foreach (array_keys($titles + $bodies) as $locale) {
            throw_unless(
                isset($titles[$locale], $bodies[$locale]),
                InvalidArgumentException::class,
                \sprintf('The announcement translation "%s" needs both a title and a body.', $locale),
            );
        }

        return [$titles, $bodies];
    }

    /**
     * Read the filled, trimmed texts of a field keyed by locale, in a stable order: the language the announcement was
     * written in first, then the others as `PreferredLocale::cases()` lists them. Locales the application does not
     * have are dropped, and a single string is the text in the language the announcement was written in. A rich text
     * without visible text, such as the `<p></p>` an emptied editor leaves, counts as empty.
     *
     * @param  Fluent<string, mixed>  $fluent
     * @return array<string, string>
     */
    private static function localizedTexts(Fluent $fluent, string $key, PreferredLocale $sourceLocale, bool $isRichText = false): array
    {
        $value = $fluent->get($key);
        $textsByLocale = \is_string($value) ? [$sourceLocale->value => $value] : (\is_array($value) ? $value : []);
        $orderedLocales = [
            $sourceLocale,
            ...array_filter(
                PreferredLocale::cases(),
                fn (PreferredLocale $preferredLocale): bool => $preferredLocale !== $sourceLocale,
            ),
        ];
        $texts = [];

        foreach ($orderedLocales as $orderedLocale) {
            $text = $textsByLocale[$orderedLocale->value] ?? null;

            if (\is_string($text) && trim($isRichText ? strip_tags($text) : $text) !== '') {
                $texts[$orderedLocale->value] = trim($text);
            }
        }

        return $texts;
    }

    /**
     * Read a trimmed string field, treating blank values as missing.
     *
     * @param  Fluent<string, mixed>  $fluent
     */
    private static function nullableString(Fluent $fluent, string $key): ?string
    {
        $value = trim($fluent->string($key)->toString());

        return $value === '' ? null : $value;
    }
}
