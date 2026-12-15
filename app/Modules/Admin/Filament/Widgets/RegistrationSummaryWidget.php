<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\ReadsAggregateCounts;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Override;
use UnexpectedValueException;

/**
 * The accounts and pending verifications of the users section. The dashboard shows the accounts card among its key
 * indicators, so the panel does not discover this widget: the users pages register it.
 */
class RegistrationSummaryWidget extends StatsOverviewWidget
{
    use ReadsAggregateCounts;

    #[Override]
    protected static bool $isDiscovered = false;

    public bool $showPendingVerification = false;

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    protected function getHeading(): string
    {
        return TranslatedText::of('admin/dashboard.registration_summary.heading');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && (
                $authenticatedUser->can(AdminPermission::AdminDashboardView->value)
                || $authenticatedUser->can(AdminPermission::AdminUsersViewAny->value)
            );
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $accountCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN email_verified_at IS NOT NULL THEN 1 ELSE 0 END) as verified'), ['total', 'verified']);

        $stats = [
            Stat::make(
                TranslatedText::of('admin/dashboard.registration_summary.accounts.label'),
                trans_choice('admin/dashboard.registration_summary.accounts.value', $accountCounts['total'], [
                    'percent' => $this->verifiedPercentage($accountCounts['verified'], $accountCounts['total']),
                ]),
            )
                ->description(TranslatedText::of('admin/dashboard.registration_summary.accounts.description'))
                ->color('primary')
                ->chart($this->getDailyRegistrations()),
        ];

        if ($this->showPendingVerification) {
            $stats[] = Stat::make(TranslatedText::of('admin/dashboard.registration_summary.pending.label'), $accountCounts['total'] - $accountCounts['verified'])
                ->description(TranslatedText::of('admin/dashboard.registration_summary.pending.description'))
                ->color('warning');
        }

        return $stats;
    }

    /**
     * The share of verified accounts in the current language, or an empty text without accounts.
     */
    private function verifiedPercentage(int $verifiedAccounts, int $totalAccounts): string
    {
        if ($totalAccounts === 0) {
            return '';
        }

        $percentage = Number::percentage($verifiedAccounts / $totalAccounts * 100, locale: App::getLocale());

        return \is_string($percentage) ? $percentage : '';
    }

    /**
     * The registrations of each of the last seven days, oldest first.
     *
     * @return list<float>
     */
    private function getDailyRegistrations(): array
    {
        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->subDays(6)->startOfDay();
        $registrationCountsByDate = User::query()
            ->toBase()
            ->selectRaw('DATE(created_at) as registration_date, COUNT(*) as registration_count')
            ->whereBetween('created_at', [$start, $end], 'and')
            ->groupBy('registration_date')
            ->get();

        $registrationCounts = [];

        for ($dayOffset = 0; $dayOffset < 7; $dayOffset++) {
            $registrationCounts[$start->addDays($dayOffset)->toDateString()] = 0;
        }

        foreach ($registrationCountsByDate as $registrationCountByDate) {
            $registrationDateValue = $registrationCountByDate->registration_date;
            $registrationCountValue = $registrationCountByDate->registration_count;

            throw_if(! \is_string($registrationDateValue)
                || (! \is_int($registrationCountValue) && (! \is_string($registrationCountValue) || ! ctype_digit($registrationCountValue))), UnexpectedValueException::class, 'The registration aggregate returned an invalid value.');

            $registrationCounts[$registrationDateValue] = (int) $registrationCountValue;
        }

        return array_map(static fn (int $count): float => (float) $count, array_values($registrationCounts));
    }
}
