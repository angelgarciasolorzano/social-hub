<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The timeline of an incident as the entries of `<x-admin::monitoring.timeline>`: first when its problem started, which
 * is the incident's `opened_at` and carries the first message, then each stored event in the order it was recorded. The
 * opening says how long after the start it came, unless both fell in the same minute. A health check's message is
 * shown in the panel's language through `HealthCheckTexts`. A sent notice says which one, without a message, and a
 * note shows its text as written (the view escapes it). An incident announced before each notice was kept as an event
 * still shows its resolution notice, from `resolution_notified_at`.
 *
 * @phpstan-type TimelineTone 'success'|'danger'|'warning'|'info'|'gray'
 * @phpstan-type TimelineEntry array{key: string, icon: Heroicon, tone: TimelineTone, title: string, date: string, ago: string, badge: array{label: string, icon: string}|null, detail: array{label: string, text: string}|null}
 */
final readonly class MonitoringIncidentTimeline
{
    /**
     * The shortest wait between the start of the problem and the opening of its incident that the timeline shows.
     */
    private const int SHOWN_OPENING_WAIT_SECONDS = 60;

    public function __construct(private HealthCheckTexts $healthCheckTexts) {}

    /**
     * @return list<TimelineEntry>
     */
    public function entries(MonitoringIncident $monitoringIncident): array
    {
        $events = $monitoringIncident->events()->with('user')->get();
        $openingEvent = $events->first(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::Opened);
        $entries = [
            $this->entry(
                key: 'started',
                heroicon: Heroicon::OutlinedExclamationTriangle,
                tone: 'danger',
                title: TranslatedText::of('admin/incidents.timeline.events.started'),
                moment: $monitoringIncident->opened_at,
                message: $this->messageOf($monitoringIncident->target_type, $openingEvent?->message),
            ),
        ];

        $moments = [$monitoringIncident->opened_at];

        foreach ($events as $event) {
            $isOpening = $event->type === MonitoringIncidentEventType::Opened;
            $isNote = $event->type === MonitoringIncidentEventType::NoteAdded;
            $recordedAt = $event->created_at ?? $monitoringIncident->opened_at;

            $entries[] = $this->entry(
                key: 'event-'.$event->id,
                heroicon: $this->icon($event->type),
                tone: $this->tone($event->type),
                title: $event->description(),
                moment: $recordedAt,
                message: match (true) {
                    $isNote => $event->message,
                    $isOpening, $event->type === MonitoringIncidentEventType::Notified => null,
                    default => $this->messageOf($monitoringIncident->target_type, $event->message),
                },
                wait: $isOpening ? $this->openingWait($monitoringIncident->opened_at, $recordedAt) : null,
                messageLabelKey: $isNote ? 'admin/incidents.note.field' : 'admin/incidents.timeline.message',
            );
            $moments[] = $recordedAt;
        }

        return $this->withStoredResolutionNotice($monitoringIncident, $events, $entries, $moments);
    }

    /**
     * Add the resolution notice of an incident announced before each notice was kept as an event, from its
     * `resolution_notified_at`, at its place in time. An incident that has the event already gets nothing.
     *
     * @param  Collection<int, MonitoringIncidentEvent>  $events
     * @param  list<TimelineEntry>  $entries
     * @param  list<CarbonImmutable>  $moments  The moment of each entry, in the same order.
     * @return list<TimelineEntry>
     */
    private function withStoredResolutionNotice(MonitoringIncident $monitoringIncident, Collection $events, array $entries, array $moments): array
    {
        $notifiedAt = $monitoringIncident->resolution_notified_at;
        $hasResolutionNoticeEvent = $events->contains(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::Notified
            && $monitoringIncidentEvent->message === MonitoringIncidentNotice::Resolved->value);

        if ($notifiedAt === null || $hasResolutionNoticeEvent) {
            return $entries;
        }

        $position = \count($entries);

        foreach ($moments as $index => $moment) {
            if ($moment->greaterThan($notifiedAt)) {
                $position = $index;

                break;
            }
        }

        array_splice($entries, $position, 0, [$this->entry(
            key: 'resolution-notice',
            heroicon: $this->icon(MonitoringIncidentEventType::Notified),
            tone: $this->tone(MonitoringIncidentEventType::Notified),
            title: TranslatedText::of('admin/incidents.timeline.events.notified.resolved'),
            moment: $notifiedAt,
            message: null,
        )]);

        return $entries;
    }

    /**
     * How long after the start of the problem its incident opened, or null when both fell in the same minute.
     */
    private function openingWait(CarbonImmutable $startedAt, CarbonImmutable $openedAt): ?string
    {
        $waitSeconds = (int) $startedAt->diffInSeconds($openedAt, true);

        if ($waitSeconds < self::SHOWN_OPENING_WAIT_SECONDS) {
            return null;
        }

        return TranslatedText::of('admin/incidents.timeline.events.opened_after', [
            'after' => CarbonInterval::seconds($waitSeconds)->cascade()->locale(app()->getLocale())->forHumans(['parts' => 2]),
        ]);
    }

    /**
     * @param  TimelineTone  $tone
     * @return TimelineEntry
     */
    private function entry(string $key, Heroicon $heroicon, string $tone, string $title, CarbonImmutable $moment, ?string $message, ?string $wait = null, string $messageLabelKey = 'admin/incidents.timeline.message'): array
    {
        return [
            'key' => $key,
            'icon' => $heroicon,
            'tone' => $tone,
            'title' => $title,
            'date' => $moment->translatedFormat(TranslatedText::of('admin/incidents.date_format')),
            'ago' => $moment->diffForHumans(),
            'badge' => $wait === null ? null : ['label' => $wait, 'icon' => 'heroicon-m-clock'],
            'detail' => $message === null ? null : ['label' => TranslatedText::of($messageLabelKey), 'text' => $message],
        ];
    }

    /**
     * The stored message in the panel's language when it is a health check's; a scheduled task's is its own output.
     */
    private function messageOf(MonitoringTargetType $monitoringTargetType, ?string $message): ?string
    {
        return $message !== null && $monitoringTargetType === MonitoringTargetType::HealthCheck
            ? $this->healthCheckTexts->message($message)
            : $message;
    }

    private function icon(MonitoringIncidentEventType $monitoringIncidentEventType): Heroicon
    {
        return match ($monitoringIncidentEventType) {
            MonitoringIncidentEventType::Opened => Heroicon::OutlinedBellAlert,
            MonitoringIncidentEventType::Escalated => Heroicon::OutlinedArrowTrendingUp,
            MonitoringIncidentEventType::Acknowledged => Heroicon::OutlinedEye,
            MonitoringIncidentEventType::Resolved => Heroicon::OutlinedCheckCircle,
            MonitoringIncidentEventType::Recovered => Heroicon::OutlinedArrowUturnLeft,
            MonitoringIncidentEventType::TargetRemoved => Heroicon::OutlinedTrash,
            MonitoringIncidentEventType::Notified => Heroicon::OutlinedEnvelope,
            MonitoringIncidentEventType::NoteAdded => Heroicon::OutlinedPencilSquare,
        };
    }

    /**
     * @return TimelineTone
     */
    private function tone(MonitoringIncidentEventType $monitoringIncidentEventType): string
    {
        return match ($monitoringIncidentEventType) {
            MonitoringIncidentEventType::Opened, MonitoringIncidentEventType::Escalated => 'danger',
            MonitoringIncidentEventType::Acknowledged => 'warning',
            MonitoringIncidentEventType::Resolved, MonitoringIncidentEventType::Recovered => 'success',
            MonitoringIncidentEventType::TargetRemoved, MonitoringIncidentEventType::Notified => 'gray',
            MonitoringIncidentEventType::NoteAdded => 'info',
        };
    }
}
