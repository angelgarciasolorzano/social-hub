<?php

declare(strict_types=1);

namespace App\Modules\Admin\Exceptions;

use App\Support\Translation\TranslatedText;
use RuntimeException;

/**
 * Something `MonitoringReportManager` refused to do with a report; nothing was written. Its message is in the current
 * language and ready to show to the administrator.
 */
final class MonitoringReportRejectedException extends RuntimeException
{
    public static function unknownTarget(): self
    {
        return new self(TranslatedText::of('admin/monitoring.reports.rejections.unknown_target'));
    }

    public static function invalidPeriod(): self
    {
        return new self(TranslatedText::of('admin/monitoring.reports.rejections.invalid_period'));
    }

    public static function tooManyPending(int $pendingCount): self
    {
        return new self(trans_choice('admin/monitoring.reports.rejections.too_many_pending', $pendingCount));
    }

    public static function missingFile(): self
    {
        return new self(TranslatedText::of('admin/monitoring.reports.download.missing'));
    }
}
