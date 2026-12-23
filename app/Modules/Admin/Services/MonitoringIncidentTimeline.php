<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;

/**
 * The timeline of an incident as the entries of `<x-admin::monitoring.timeline>`: first when its problem started, which
 * is the incident's `opened_at` and carries the first message, then each stored event in the order it was recorded. The
 * opening says how long after the start it came, unless both fell in the same minute. A health check's message is
 * shown in the panel's language through `HealthCheckTexts`. A sent notice says which one, without a message, and a
 * note shows its text as written (the view escapes it). An incident announced before each notice was kept as an event
 * still shows its resolution notice, from `resolution_notified_at`.
 *
 * Each entry also says its kind (a change of status, a notice or a note), the day it fell on in the panel's timezone
 * and how long after the entry before it came. An entry an administrator did (taking it, resolving it, a note) has
 * that person with their picture, and its title split around their name so the view can link it to their profile.
 * `phases()` gives the four steps of the incident and `summary()` its response times and the team's activity: one row
 * per step someone took, with the time, even when the same person took both. The events, their authors and the
 * pictures are read once per incident and request.
 *
 * @phpstan-import-type IncidentPerson from MonitoringIncidentPeople
 *
 * @phpstan-type TimelineTone 'success'|'danger'|'warning'|'info'|'gray'
 * @phpstan-type TimelineKind 'change'|'notice'|'note'
 * @phpstan-type TimelineEntry array{key: string, kind: TimelineKind, icon: Heroicon, tone: TimelineTone, title: string, person: IncidentPerson|null, titleParts: array{before: string, after: string}|null, date: string, time: string, day: string, dayLabel: string, ago: string, sincePrevious: string|null, badge: array{label: string, icon: string}|null, detail: array{label: string, text: string}|null}
 * @phpstan-type TimelineDraft array{entry: TimelineEntry, moment: CarbonImmutable}
 * @phpstan-type TimelinePhase array{key: 'started'|'opened'|'acknowledged'|'resolved'|'recovered', label: string, icon: Heroicon, tone: TimelineTone, date: string|null, sincePrevious: string|null, isPending: bool}
 * @phpstan-type TimelineSummaryRow array{label: string, value: string, isMissing: bool}
 * @phpstan-type TimelinePersonRow array{role: 'reviewing'|'reviewed'|'resolved', label: string, person: IncidentPerson}
 * @phpstan-type TimelineSummary array{response: list<TimelineSummaryRow>, people: list<TimelinePersonRow>, activity: list<TimelineSummaryRow>, notes: int, notices: int}
 */
final readonly class MonitoringIncidentTimeline
{
    /**
     * The shortest wait between the start of the problem and the opening of its incident that the timeline shows.
     */
    private const int SHOWN_OPENING_WAIT_SECONDS = 60;

    /**
     * The shortest time between two entries that the timeline shows.
     */
    private const int SHOWN_GAP_SECONDS = 60;

    public function __construct(private HealthCheckTexts $healthCheckTexts) {}

    /**
     * @return list<TimelineEntry>
     */
    public function entries(MonitoringIncident $monitoringIncident): array
    {
        $events = $this->events($monitoringIncident);
        $openingEvent = $events->first(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::Opened);
        $drafts = [
            $this->draft(
                key: 'started',
                kind: 'change',
                heroicon: Heroicon::OutlinedExclamationTriangle,
                tone: 'danger',
                title: TranslatedText::of('admin/incidents.timeline.events.started'),
                moment: $monitoringIncident->opened_at,
                message: $this->messageOf($monitoringIncident->target_type, $openingEvent?->message),
            ),
        ];

        foreach ($events as $event) {
            $isOpening = $event->type === MonitoringIncidentEventType::Opened;
            $isNote = $event->type === MonitoringIncidentEventType::NoteAdded;
            $recordedAt = $event->created_at ?? $monitoringIncident->opened_at;

            $draft = $this->draft(
                key: 'event-'.$event->id,
                kind: $this->kind($event->type),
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
            $drafts[] = $this->withPerson($draft, $event);
        }

        return $this->withGaps($this->withStoredResolutionNotice($monitoringIncident, $events, $drafts));
    }

    /**
     * The four steps of the incident: when its problem started, when it opened, when someone took it and when it was
     * resolved, or when it recovered on its own. Each one has its date and how long after the step before it came; a
     * step that did not happen yet is pending. An incident resolved without anybody taking it leaves that step pending.
     *
     * @return list<TimelinePhase>
     */
    public function phases(MonitoringIncident $monitoringIncident): array
    {
        $isResolved = $monitoringIncident->status === MonitoringIncidentStatus::Resolved;
        $wasRecovered = $isResolved && ! $monitoringIncident->wasResolvedByHand();
        $moments = [
            'started' => $monitoringIncident->opened_at,
            'opened' => $this->openedAt($monitoringIncident),
            'acknowledged' => $monitoringIncident->acknowledged_at,
            $wasRecovered ? 'recovered' : 'resolved' => $isResolved
                ? ($wasRecovered ? $monitoringIncident->recovered_at ?? $monitoringIncident->resolved_at : $monitoringIncident->resolved_at)
                : null,
        ];
        $looks = [
            'started' => [Heroicon::OutlinedExclamationTriangle, 'danger'],
            'opened' => [Heroicon::OutlinedBellAlert, 'danger'],
            'acknowledged' => [Heroicon::OutlinedEye, 'warning'],
            'resolved' => [Heroicon::OutlinedCheckCircle, 'success'],
            'recovered' => [Heroicon::OutlinedArrowUturnLeft, 'success'],
        ];

        $phases = [];
        $previousMoment = null;

        foreach ($moments as $key => $moment) {
            [$heroicon, $tone] = $looks[$key];
            $phases[] = [
                'key' => $key,
                'label' => TranslatedText::of('admin/incidents.timeline.phases.'.$key),
                'icon' => $heroicon,
                'tone' => $moment === null ? 'gray' : $tone,
                'date' => $moment?->translatedFormat(TranslatedText::of('admin/incidents.date_format')),
                'sincePrevious' => $moment === null || $previousMoment === null ? null : $this->after($previousMoment, $moment),
                'isPending' => $moment === null,
            ];

            $previousMoment = $moment ?? $previousMoment;
        }

        return $phases;
    }

    /**
     * How long each step took and who took part: the time until the incident opened, until someone took it and until
     * it was resolved, or what is still missing; who reviews or reviewed it and who resolved it, with the time; and how
     * many notes and notices it has.
     *
     * @return TimelineSummary
     */
    public function summary(MonitoringIncident $monitoringIncident): array
    {
        $events = $this->events($monitoringIncident);
        $isResolved = $monitoringIncident->status === MonitoringIncidentStatus::Resolved;
        $isAcknowledged = $monitoringIncident->acknowledged_at !== null;
        $endedAt = $isResolved ? $monitoringIncident->resolved_at ?? $monitoringIncident->recovered_at : null;
        $notes = $events->filter(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::NoteAdded)->count();
        $notices = \count(array_filter($this->entries($monitoringIncident), static fn (array $entry): bool => $entry['kind'] === 'notice'));
        $text = static fn (string $key): string => TranslatedText::of('admin/incidents.timeline.summary.'.$key);
        $row = static fn (string $labelKey, ?string $value, string $missingKey): array => [
            'label' => $text($labelKey),
            'value' => $value ?? $text($missingKey),
            'isMissing' => $value === null,
        ];

        return [
            'response' => [
                $row('response.until_opened', $this->duration($monitoringIncident->opened_at, $this->openedAt($monitoringIncident)), 'response.still_open'),
                $row(
                    'response.until_acknowledged',
                    $isAcknowledged ? $this->duration($monitoringIncident->opened_at, $monitoringIncident->acknowledged_at) : null,
                    $isResolved ? 'response.nobody_took_it' : 'response.still_open',
                ),
                $row(
                    'response.until_resolved',
                    $endedAt === null ? null : $this->duration($monitoringIncident->opened_at, $endedAt),
                    $isAcknowledged ? 'response.still_reviewing' : 'response.still_open',
                ),
            ],
            'people' => $this->people($monitoringIncident),
            'activity' => [
                ['label' => $text('activity.notes'), 'value' => (string) $notes, 'isMissing' => $notes === 0],
                ['label' => $text('activity.notices'), 'value' => (string) $notices, 'isMissing' => $notices === 0],
            ],
            'notes' => $notes,
            'notices' => $notices,
        ];
    }

    /**
     * The incident's events with their authors, and who reviewed and resolved it, with their pictures, read once and
     * kept on the incident for the rest of the request.
     *
     * @return Collection<int, MonitoringIncidentEvent>
     */
    private function events(MonitoringIncident $monitoringIncident): Collection
    {
        $monitoringIncident->loadMissing(['events.user.media', 'acknowledgedBy.media', 'resolvedBy.media']);

        return $monitoringIncident->events;
    }

    /**
     * When the incident opened: its opening event, or the start of the problem when it has none.
     */
    private function openedAt(MonitoringIncident $monitoringIncident): CarbonImmutable
    {
        $openingEvent = $this->events($monitoringIncident)->first(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::Opened);

        return $openingEvent->created_at ?? $monitoringIncident->opened_at;
    }

    /**
     * Who reviews or reviewed the incident and who resolved it by hand, each with the time, in that order. A step
     * nobody took has no row; a deleted account is still a row. The header of the detail shows the same people.
     *
     * @return list<TimelinePersonRow>
     */
    public function people(MonitoringIncident $monitoringIncident): array
    {
        $this->events($monitoringIncident);
        $isReviewing = $monitoringIncident->status === MonitoringIncidentStatus::Acknowledged;
        $steps = [
            [$isReviewing ? 'reviewing' : 'reviewed', $monitoringIncident->acknowledged_at, $monitoringIncident->acknowledgedBy],
            ['resolved', $monitoringIncident->wasResolvedByHand() ? $monitoringIncident->resolved_at : null, $monitoringIncident->resolvedBy],
        ];
        $people = [];

        foreach ($steps as [$role, $moment, $user]) {
            if (! $moment instanceof CarbonImmutable) {
                continue;
            }

            $people[] = [
                'role' => $role,
                'label' => TranslatedText::of('admin/incidents.people.role_at', [
                    'role' => TranslatedText::of('admin/incidents.people.roles.'.$role),
                    'time' => $moment->setTimezone(Config::string('app.timezone'))->format('H:i'),
                ]),
                'person' => MonitoringIncidentPeople::of($user),
            ];
        }

        return $people;
    }

    /**
     * The entry of an event an administrator did with that person and its title split around their name. An event of
     * a deleted account keeps its title whole, without a person.
     *
     * @param  TimelineDraft  $draft
     * @return TimelineDraft
     */
    private function withPerson(array $draft, MonitoringIncidentEvent $monitoringIncidentEvent): array
    {
        $user = $monitoringIncidentEvent->user;

        if (! $monitoringIncidentEvent->type->isDoneByAdministrator() || ! $user instanceof User) {
            return $draft;
        }

        $marker = "\u{1F}";
        $withMarker = TranslatedText::of('admin/incidents.timeline.events.'.$monitoringIncidentEvent->type->value, ['name' => $marker]);

        if (substr_count($withMarker, $marker) !== 1) {
            return $draft;
        }

        [$before, $after] = explode($marker, $withMarker);
        $draft['entry']['person'] = MonitoringIncidentPeople::of($user);
        $draft['entry']['titleParts'] = ['before' => $before, 'after' => $after];

        return $draft;
    }

    /**
     * Each entry with the day it fell on in the panel's timezone and how long after the entry before it came, when it
     * was at least a minute and the entry does not already say it.
     *
     * @param  list<TimelineDraft>  $drafts
     * @return list<TimelineEntry>
     */
    private function withGaps(array $drafts): array
    {
        $entries = [];
        $previousMoment = null;

        foreach ($drafts as $draft) {
            $entry = $draft['entry'];
            $moment = $draft['moment'];

            if ($previousMoment instanceof CarbonImmutable && $entry['badge'] === null && $previousMoment->diffInSeconds($moment, true) >= self::SHOWN_GAP_SECONDS) {
                $entry['sincePrevious'] = $this->after($previousMoment, $moment);
            }

            $entries[] = $entry;
            $previousMoment = $moment;
        }

        return $entries;
    }

    /**
     * «N later», with the two largest units of the time between both moments.
     */
    private function after(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return TranslatedText::of('admin/incidents.timeline.after', ['after' => $this->duration($from, $to)]);
    }

    /**
     * The time between both moments with its two largest units, in the panel's language.
     */
    private function duration(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return CarbonInterval::seconds((int) $from->diffInSeconds($to, true))->cascade()->locale(app()->getLocale())->forHumans(['parts' => 2]);
    }

    /**
     * Add the resolution notice of an incident announced before each notice was kept as an event, from its
     * `resolution_notified_at`, at its place in time. An incident that has the event already gets nothing.
     *
     * @param  Collection<int, MonitoringIncidentEvent>  $events
     * @param  list<TimelineDraft>  $drafts
     * @return list<TimelineDraft>
     */
    private function withStoredResolutionNotice(MonitoringIncident $monitoringIncident, Collection $events, array $drafts): array
    {
        $notifiedAt = $monitoringIncident->resolution_notified_at;
        $hasResolutionNoticeEvent = $events->contains(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): bool => $monitoringIncidentEvent->type === MonitoringIncidentEventType::Notified
            && $monitoringIncidentEvent->message === MonitoringIncidentNotice::Resolved->value);

        if ($notifiedAt === null || $hasResolutionNoticeEvent) {
            return $drafts;
        }

        $position = \count($drafts);

        foreach ($drafts as $index => $draft) {
            if ($draft['moment']->greaterThan($notifiedAt)) {
                $position = $index;

                break;
            }
        }

        array_splice($drafts, $position, 0, [$this->draft(
            key: 'resolution-notice',
            kind: 'notice',
            heroicon: $this->icon(MonitoringIncidentEventType::Notified),
            tone: $this->tone(MonitoringIncidentEventType::Notified),
            title: TranslatedText::of('admin/incidents.timeline.events.notified.resolved'),
            moment: $notifiedAt,
            message: null,
        )]);

        return $drafts;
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
            'after' => $this->duration($startedAt, $openedAt),
        ]);
    }

    /**
     * An entry with its moment, before `withGaps()` says how long after the one before it came.
     *
     * @param  TimelineKind  $kind
     * @param  TimelineTone  $tone
     * @return TimelineDraft
     */
    private function draft(string $key, string $kind, Heroicon $heroicon, string $tone, string $title, CarbonImmutable $moment, ?string $message, ?string $wait = null, string $messageLabelKey = 'admin/incidents.timeline.message'): array
    {
        $localMoment = $moment->setTimezone(Config::string('app.timezone'))->locale(app()->getLocale());
        assert($localMoment instanceof CarbonImmutable);

        return [
            'entry' => [
                'key' => $key,
                'kind' => $kind,
                'icon' => $heroicon,
                'tone' => $tone,
                'title' => $title,
                'person' => null,
                'titleParts' => null,
                'date' => $localMoment->translatedFormat(TranslatedText::of('admin/incidents.date_format')),
                'time' => $localMoment->format('H:i'),
                'day' => $localMoment->toDateString(),
                'dayLabel' => $localMoment->isoFormat('LL'),
                'ago' => $moment->diffForHumans(),
                'sincePrevious' => null,
                'badge' => $wait === null ? null : ['label' => $wait, 'icon' => 'heroicon-m-clock'],
                'detail' => $message === null ? null : ['label' => TranslatedText::of($messageLabelKey), 'text' => $message],
            ],
            'moment' => $moment,
        ];
    }

    /**
     * @return TimelineKind
     */
    private function kind(MonitoringIncidentEventType $monitoringIncidentEventType): string
    {
        return match ($monitoringIncidentEventType) {
            MonitoringIncidentEventType::Notified => 'notice',
            MonitoringIncidentEventType::NoteAdded => 'note',
            default => 'change',
        };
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
