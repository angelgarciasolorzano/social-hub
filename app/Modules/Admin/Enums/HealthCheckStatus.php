<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;

/**
 * How a health check ended, with the values `health:check` stores. `Crashed` is a check that could not finish, so its
 * subject may be fine, and `NoData` is ours: a check without a run, or with a status this enum does not know.
 */
enum HealthCheckStatus: string
{
    case Ok = 'ok';

    case Warning = 'warning';

    case Failed = 'failed';

    case Crashed = 'crashed';

    case Skipped = 'skipped';

    case NoData = 'no_data';

    /**
     * The status of a stored value. An unknown or missing one is `NoData`, so the page never breaks.
     */
    public static function fromStored(?string $storedStatus): self
    {
        return self::tryFrom($storedStatus ?? '') ?? self::NoData;
    }

    public function label(): string
    {
        return TranslatedText::of('admin/health.statuses.'.$this->value);
    }

    /**
     * The icon of the status, each with a shape of its own so the marks do not depend on the color.
     */
    public function icon(): Heroicon
    {
        return match ($this) {
            self::Ok => Heroicon::CheckCircle,
            self::Warning => Heroicon::ExclamationTriangle,
            self::Failed => Heroicon::XCircle,
            self::Crashed => Heroicon::BoltSlash,
            self::Skipped => Heroicon::MinusCircle,
            self::NoData => Heroicon::QuestionMarkCircle,
        };
    }

    /**
     * @return 'success'|'danger'|'warning'|'gray'
     */
    public function tone(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Warning => 'warning',
            self::Failed, self::Crashed => 'danger',
            self::Skipped, self::NoData => 'gray',
        };
    }

    /**
     * The order of the statuses from the least to the most serious one, to sort the checks and to pick the worst.
     */
    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Skipped => 1,
            self::NoData => 2,
            self::Warning => 3,
            self::Failed => 4,
            self::Crashed => 5,
        };
    }

    public function needsAttention(): bool
    {
        return match ($this) {
            self::Warning, self::Failed, self::Crashed => true,
            self::Ok, self::Skipped, self::NoData => false,
        };
    }
}
