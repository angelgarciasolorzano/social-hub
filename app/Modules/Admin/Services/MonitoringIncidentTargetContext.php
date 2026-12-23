<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the detail of an incident shows about its target besides the incident itself: its last incidents before this
 * one, how many it had in the last days, and whether its notices are silenced now. A target is its type, its key and
 * its subject, so the anomaly of one table is not mixed with another's. It only reads.
 *
 * @phpstan-type TargetSilence array{until: CarbonImmutable, reason: string|null, silencedBy: string}
 * @phpstan-type TargetContext array{previous: list<MonitoringIncident>, previousInWindow: int, silence: TargetSilence|null}
 */
final readonly class MonitoringIncidentTargetContext
{
    /**
     * How many earlier incidents the detail lists.
     */
    public const int PREVIOUS_LIMIT = 5;

    /**
     * The days whose earlier incidents are counted.
     */
    public const int PREVIOUS_WINDOW_DAYS = 30;

    /**
     * @return TargetContext
     */
    public function for(MonitoringIncident $monitoringIncident): array
    {
        $previous = $this->earlierIncidents($monitoringIncident)
            ->latest('opened_at')
            ->orderByDesc('id')
            ->limit(self::PREVIOUS_LIMIT)
            ->get()
            ->all();

        return [
            'previous' => array_values($previous),
            'previousInWindow' => $this->earlierIncidents($monitoringIncident)
                ->where('opened_at', '>=', CarbonImmutable::now()->subDays(self::PREVIOUS_WINDOW_DAYS))
                ->count(),
            'silence' => $this->silence($monitoringIncident),
        ];
    }

    /**
     * The incidents of the same target that started before this one, or in the same second and were stored before it.
     *
     * @return Builder<MonitoringIncident>
     */
    private function earlierIncidents(MonitoringIncident $monitoringIncident): Builder
    {
        return MonitoringIncident::query()
            ->where('target_type', $monitoringIncident->target_type)
            ->where('target_key', $monitoringIncident->target_key)
            ->where(static function (Builder $builder) use ($monitoringIncident): void {
                if ($monitoringIncident->subject === null) {
                    $builder->whereNull('subject');
                } else {
                    $builder->where('subject', $monitoringIncident->subject);
                }
            })
            ->whereKeyNot($monitoringIncident->getKey())
            ->where(static function (Builder $builder) use ($monitoringIncident): void {
                $builder
                    ->where('opened_at', '<', $monitoringIncident->opened_at)
                    ->orWhere(static function (Builder $builder) use ($monitoringIncident): void {
                        $builder->where('opened_at', $monitoringIncident->opened_at)->where('id', '<', $monitoringIncident->getKey());
                    });
            });
    }

    /**
     * Until when the target's notices are silenced, why and by whom, or null when they are not silenced now.
     *
     * @return TargetSilence|null
     */
    private function silence(MonitoringIncident $monitoringIncident): ?array
    {
        $monitoringTarget = MonitoringTarget::query()
            ->with('silencedBy')
            ->where('target_type', $monitoringIncident->target_type)
            ->where('target_key', $monitoringIncident->target_key)
            ->first();

        if (! $monitoringTarget instanceof MonitoringTarget || ! $monitoringTarget->isSilenced() || $monitoringTarget->silenced_until === null) {
            return null;
        }

        return [
            'until' => $monitoringTarget->silenced_until,
            'reason' => $monitoringTarget->silence_reason,
            'silencedBy' => $monitoringTarget->silencedBy->name ?? TranslatedText::of('admin/common.deleted_user'),
        ];
    }
}
