<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Concerns;

use App\Modules\Admin\Exceptions\MonitoringReportRejectedException;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Runs something over the monitoring reports as the signed-in administrator and says why when it is refused.
 */
trait HandlesReportActions
{
    /**
     * Returns what the closure returns, or null when the administrator may not do it or the report rejects it.
     *
     * @template TResult
     *
     * @param  Closure(User): TResult  $handle
     * @return TResult|null
     */
    private static function handleReport(Closure $handle): mixed
    {
        $authenticatedUser = Filament::auth()->user();

        try {
            throw_unless($authenticatedUser instanceof User, AuthorizationException::class);

            return $handle($authenticatedUser);
        } catch (AuthorizationException) {
            self::notifyFailure(TranslatedText::of('admin/monitoring.reports.rejections.not_allowed'));
        } catch (MonitoringReportRejectedException $monitoringReportRejectedException) {
            self::notifyFailure($monitoringReportRejectedException->getMessage());
        }

        return null;
    }

    private static function notifyFailure(string $title): void
    {
        Notification::make()->title($title)->danger()->send();
    }
}
