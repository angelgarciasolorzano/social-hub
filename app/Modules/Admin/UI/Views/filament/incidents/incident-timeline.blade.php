<?php declare(strict_types=1); ?>

{{--
    The timeline of an incident, as `MonitoringIncidentTimeline` gives it. On top, its four phases. Then filters (All,
    Changes, Notices, Notes, each with its count) that show only some entries in the browser, without asking the server;
    a filter without entries says why. The entries go along a vertical line, grouped by day, with how long after the
    one before each came: a change of status in a bordered box with its message, a notice as a quiet line, a note in a
    blue box with its author and its text. Whoever took the incident or wrote a note shows with their picture, and their
    name links to their profile when whoever looks may view users. On the right (under them on small screens), its
    response times and the team's activity: one row per step someone took, with the person and the time, then the
    notes and notices. Every text, the stored messages and notes included, is printed escaped.
--}}

@php
    use App\Modules\Admin\Services\MonitoringIncidentTimeline;
    use App\Modules\Admin\Services\MonitoringNoticeSender;
    use App\Modules\Admin\Services\MonitoringTargetSettings;

    $monitoringIncident = $getRecord();
    $timeline = resolve(MonitoringIncidentTimeline::class);
    $entries = $timeline->entries($monitoringIncident);
    $phases = $timeline->phases($monitoringIncident);
    $summary = $timeline->summary($monitoringIncident);

    $counts = ['all' => count($entries), 'change' => 0, 'notice' => 0, 'note' => 0];
    $dayKinds = [];

    foreach ($entries as $entry) {
        $counts[$entry['kind']]++;
        $dayKinds[$entry['day']][$entry['kind']] = true;
    }

    $noNoticesReason = match (true) {
        ! resolve(MonitoringNoticeSender::class)->isEnabled() => 'off',
        resolve(MonitoringTargetSettings::class)->isSilenced($monitoringIncident->target_type, $monitoringIncident->target_key) => 'silenced',
        default => 'none',
    };

    $toneClasses = [
        'success' => ['icon' => 'bg-success-50 text-success-600 ring-success-600/20 dark:bg-success-400/10 dark:text-success-400 dark:ring-success-400/30', 'title' => 'text-success-700 dark:text-success-400'],
        'danger' => ['icon' => 'bg-danger-50 text-danger-600 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/30', 'title' => 'text-danger-700 dark:text-danger-400'],
        'warning' => ['icon' => 'bg-warning-50 text-warning-600 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/30', 'title' => 'text-warning-700 dark:text-warning-400'],
        'info' => ['icon' => 'bg-info-50 text-info-600 ring-info-600/20 dark:bg-info-400/10 dark:text-info-400 dark:ring-info-400/30', 'title' => 'text-info-700 dark:text-info-400'],
        'gray' => ['icon' => 'bg-gray-50 text-gray-500 ring-gray-600/20 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10', 'title' => 'text-gray-600 dark:text-gray-300'],
    ];
    $boxClasses = 'rounded-xl p-4 ring-1 ring-gray-950/5 dark:ring-white/10';
@endphp

<div class="flex flex-col gap-6" x-data="{ filter: 'all' }" data-incident-timeline-card>
    <ol
        class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        aria-label="{{ __('admin/incidents.timeline.phases.label') }}"
        data-incident-phases
    >
        @foreach ($phases as $phase)
            <li
                @class([
                    'flex items-start gap-3 rounded-xl p-3',
                    'bg-gray-50 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10' => ! $phase['isPending'],
                    'border border-dashed border-gray-300 dark:border-white/15' => $phase['isPending'],
                ])
                data-incident-phase="{{ $phase['key'] }}"
            >
                <div @class(['flex size-8 shrink-0 items-center justify-center rounded-full ring-1', $toneClasses[$phase['tone']]['icon']])>
                    <x-filament::icon :icon="$phase['icon']" class="size-4" aria-hidden="true" />
                </div>

                <div class="min-w-0 text-sm">
                    <p @class(['font-semibold', $phase['isPending'] ? 'text-gray-500 dark:text-gray-400' : 'text-gray-950 dark:text-white'])>
                        {{ $phase['label'] }}
                    </p>

                    @if ($phase['isPending'])
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('admin/incidents.timeline.phases.pending') }}
                        </p>
                    @else
                        <p class="text-xs text-gray-600 tabular-nums dark:text-gray-300">{{ $phase['date'] }}</p>

                        @if ($phase['sincePrevious'] !== null)
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $phase['sincePrevious'] }}</p>
                        @endif
                    @endif
                </div>
            </li>
        @endforeach
    </ol>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="flex min-w-0 flex-col gap-4">
            <div
                class="flex flex-wrap gap-2"
                role="group"
                aria-label="{{ __('admin/incidents.timeline.filters.label') }}"
                data-incident-timeline-filters
            >
                @foreach (['all', 'change', 'notice', 'note'] as $kind)
                    <button
                        type="button"
                        x-on:click="filter = @js($kind)"
                        x-bind:aria-pressed="(filter === @js($kind)).toString()"
                        aria-pressed="{{ $kind === 'all' ? 'true' : 'false' }}"
                        x-bind:class="filter === @js($kind)
                            ? 'bg-primary-50 text-primary-700 ring-primary-600/30 dark:bg-primary-400/10 dark:text-primary-400 dark:ring-primary-400/30'
                            : 'text-gray-600 ring-gray-950/10 hover:bg-gray-50 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/5'"
                        class="focus-visible:ring-primary-600 flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 outline-none focus-visible:ring-2"
                        data-incident-timeline-filter="{{ $kind }}"
                    >
                        {{ __('admin/incidents.timeline.filters.'.$kind) }}
                        <span class="rounded-md bg-gray-100 px-1.5 text-xs text-gray-600 tabular-nums dark:bg-white/10 dark:text-gray-300">{{ $counts[$kind] }}</span>
                    </button>
                @endforeach
            </div>

            <ol class="relative" data-incident-timeline>
                @foreach ($entries as $entry)
                    @php
                        $isNewDay = $loop->first || $entries[$loop->index - 1]['day'] !== $entry['day'];
                        $kindsOfDay = array_keys($dayKinds[$entry['day']]);
                    @endphp

                    @if ($isNewDay)
                        <li
                            class="flex items-center gap-3 pb-4 text-xs font-medium text-gray-500 dark:text-gray-400"
                            x-show="filter === 'all' || @js($kindsOfDay).includes(filter)"
                            data-incident-timeline-day
                        >
                            <span>{{ $entry['dayLabel'] }}</span>
                            <span class="h-px flex-1 bg-gray-200 dark:bg-white/10" aria-hidden="true"></span>
                        </li>
                    @endif

                    <li
                        wire:key="incident-timeline-{{ $entry['key'] }}"
                        class="relative flex gap-4 pb-5 last:pb-0"
                        x-show="filter === 'all' || filter === @js($entry['kind'])"
                        data-incident-timeline-entry="{{ $entry['kind'] }}"
                    >
                        <span
                            class="absolute inset-s-4 top-9 bottom-0 w-px -translate-x-1/2 bg-gray-200 rtl:translate-x-1/2 dark:bg-white/10"
                            aria-hidden="true"
                        ></span>

                        <div @class(['relative flex size-8 shrink-0 items-center justify-center rounded-full ring-1', $toneClasses[$entry['tone']]['icon']])>
                            <x-filament::icon :icon="$entry['icon']" class="size-4" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1">
                            @if ($entry['sincePrevious'] !== null)
                                <p class="mb-1 text-xs text-gray-400 dark:text-gray-500" x-show="filter === 'all'">
                                    {{ $entry['sincePrevious'] }}
                                </p>
                            @endif

                            <div @class([
                                'flex flex-col gap-2',
                                $boxClasses.' bg-white dark:bg-white/5' => $entry['kind'] === 'change',
                                'rounded-xl border-s-4 border-info-500 bg-info-50/50 p-4 ring-1 ring-info-600/20 dark:border-info-400 dark:bg-info-400/5 dark:ring-info-400/20' => $entry['kind'] === 'note',
                                'pt-1.5' => $entry['kind'] === 'notice',
                            ])>
                                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between sm:gap-3">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <p @class([
                                            'text-sm',
                                            'font-semibold '.$toneClasses[$entry['tone']]['title'] => $entry['kind'] !== 'notice',
                                            'text-gray-600 dark:text-gray-300' => $entry['kind'] === 'notice',
                                        ])>
                                            @if ($entry['person'] !== null && $entry['titleParts'] !== null)
                                                <x-admin::monitoring.person
                                                    :person="$entry['person']"
                                                    :before="$entry['titleParts']['before']"
                                                    :after="$entry['titleParts']['after']"
                                                />
                                            @else
                                                {{ $entry['title'] }}
                                            @endif
                                        </p>

                                        @if ($entry['badge'] !== null)
                                            <x-filament::badge color="gray" size="sm" :icon="$entry['badge']['icon']">
                                                {{ $entry['badge']['label'] }}
                                            </x-filament::badge>
                                        @endif
                                    </div>

                                    <span
                                        class="shrink-0 text-xs text-gray-500 tabular-nums dark:text-gray-400"
                                        title="{{ $entry['date'] }}"
                                    >
                                        {{ $entry['time'] }} · {{ $entry['ago'] }}
                                    </span>
                                </div>

                                @if ($entry['detail'] !== null)
                                    @if ($entry['kind'] === 'note')
                                        <p class="text-sm wrap-anywhere whitespace-pre-line text-gray-800 dark:text-gray-200">
                                            {{ $entry['detail']['text'] }}
                                        </p>
                                    @else
                                        <div class="rounded-lg bg-gray-50 p-3 text-xs ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                                            <p class="font-medium text-gray-600 dark:text-gray-300">
                                                {{ $entry['detail']['label'] }}
                                            </p>
                                            <p class="mt-1 font-mono wrap-anywhere whitespace-pre-line text-gray-800 dark:text-gray-200">
                                                {{ $entry['detail']['text'] }}
                                            </p>
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>

            @if ($counts['notice'] === 0)
                <p
                    class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400"
                    @if ($noNoticesReason === 'none')
                        x-show="filter === 'notice'"
                        x-cloak
                    @else
                        x-show="filter === 'all' || filter === 'notice'"
                    @endif
                    data-incident-no-notices="{{ $noNoticesReason }}"
                >
                    <x-filament::icon icon="heroicon-m-bell-slash" class="size-4 shrink-0" aria-hidden="true" />
                    {{ __('admin/incidents.timeline.no_notices.'.$noNoticesReason) }}
                </p>
            @endif

            @if ($counts['note'] === 0)
                <p
                    class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400"
                    x-show="filter === 'note'"
                    x-cloak
                    data-incident-no-notes
                >
                    <x-filament::icon icon="heroicon-m-pencil-square" class="size-4 shrink-0" aria-hidden="true" />
                    {{ __('admin/incidents.timeline.no_notes') }}
                </p>
            @endif
        </div>

        <div class="flex flex-col gap-4" data-incident-timeline-summary>
            @foreach ([
                'response' => [
                    'icon' => 'heroicon-o-clock',
                    'iconBox' => 'bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400',
                ],
                'activity' => [
                    'icon' => 'heroicon-o-user-group',
                    'iconBox' => 'bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400',
                ],
            ] as $group => $look)
                <section
                    class="flex flex-col gap-3 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10"
                    data-incident-summary="{{ $group }}"
                >
                    <div class="flex items-start gap-3">
                        <div class="{{ $look['iconBox'] }} flex size-8 shrink-0 items-center justify-center rounded-lg">
                            <x-filament::icon :icon="$look['icon']" class="size-4" aria-hidden="true" />
                        </div>

                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/incidents.timeline.summary.'.$group.'.heading') }}
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('admin/incidents.timeline.summary.'.$group.'.description') }}
                            </p>
                        </div>
                    </div>

                    <dl class="flex flex-col divide-y divide-gray-200 text-sm dark:divide-white/10">
                        @if ($group === 'activity')
                            @foreach ($summary['people'] as $personRow)
                                <div
                                    class="py-2 first:pt-0 last:pb-0"
                                    data-incident-summary-person="{{ $personRow['role'] }}"
                                >
                                    <dt class="sr-only">{{ $personRow['label'] }}</dt>
                                    <dd class="font-medium text-gray-950 dark:text-white">
                                        <x-admin::monitoring.person
                                            :person="$personRow['person']"
                                            :label="$personRow['label']"
                                            size="md"
                                        />
                                    </dd>
                                </div>
                            @endforeach
                        @endif

                        @foreach ($summary[$group] as $row)
                            <div class="flex items-baseline justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <dt class="text-gray-500 dark:text-gray-400">{{ $row['label'] }}</dt>
                                <dd @class([
                                    'text-end tabular-nums',
                                    'text-gray-500 dark:text-gray-400' => $row['isMissing'],
                                    'font-medium text-gray-950 dark:text-white' => ! $row['isMissing'],
                                ])>
                                    {{ $row['value'] }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    </div>
</div>
