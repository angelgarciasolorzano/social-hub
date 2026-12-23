<?php declare(strict_types=1); ?>

{{--
    The header of an incident's detail, in two columns. On the left, its status with what it means now, how long after
    it started someone took it and the link to its check or task (none when it no longer exists). On the right, after
    a vertical line, a grid of 3 × 2 facts with an icon each: severity, the affected check or task, the problem, when
    it started, how long it lasted and its notices. On small screens the grid goes under the status, in 2 columns.
    Under both, a strip with who reviews or reviewed it and who resolved it, each with their picture, a link to their
    profile when whoever looks may view users, and the time; it is left out when nobody took the incident. The notice
    of a problem that is still there after someone resolved it goes last. Every text is escaped.
--}}

@php
    use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas\MonitoringIncidentInfolist;

    $header = MonitoringIncidentInfolist::header($getRecord());
@endphp

<x-filament::section data-incident-header>
    <div class="flex flex-col gap-4">
        <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <div class="flex items-start gap-4">
                <div @class([
                    'flex size-12 shrink-0 items-center justify-center rounded-xl',
                    'bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400' => $header['status']['tone'] === 'danger',
                    'bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400' => $header['status']['tone'] === 'warning',
                    'bg-success-50 text-success-600 dark:bg-success-400/10 dark:text-success-400' => $header['status']['tone'] === 'success',
                ])>
                    <x-filament::icon :icon="$header['icon']" class="size-6" aria-hidden="true" />
                </div>

                <div class="flex min-w-0 flex-1 flex-col items-start gap-2">
                    <x-filament::badge :color="$header['status']['tone']" :icon="$header['status']['icon']" size="lg">
                        {{ $header['status']['label'] }}
                    </x-filament::badge>

                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $header['description'] }}</p>

                    @if ($header['takenAfter'] !== null)
                        <p class="text-sm text-gray-500 dark:text-gray-400" data-incident-taken-after>
                            {{ $header['takenAfter'] }}
                        </p>
                    @endif

                    @if ($header['target'] !== null)
                        <x-filament::link
                            :href="$header['target']['url']"
                            icon="heroicon-m-arrow-right"
                            icon-position="after"
                            class="mt-1"
                        >
                            {{ $header['target']['label'] }}
                        </x-filament::link>
                    @endif
                </div>
            </div>

            <dl
                class="grid grid-cols-2 gap-x-6 gap-y-4 border-t border-gray-200 pt-6 sm:grid-cols-3 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6 dark:border-white/10"
                data-incident-facts
            >
                @foreach ($header['grid'] as $fact)
                    <div class="flex min-w-0 items-start gap-3" data-incident-fact="{{ $fact['key'] }}">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                            <x-filament::icon :icon="$fact['icon']" class="size-4" aria-hidden="true" />
                        </div>

                        <div class="min-w-0">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $fact['label'] }}</dt>
                            <dd class="mt-0.5 text-sm font-medium wrap-break-word text-gray-950 tabular-nums dark:text-white">
                                @if ($fact['key'] === 'severity')
                                    <x-filament::badge :color="$fact['color']" class="w-fit">
                                        {{ $fact['value'] }}
                                    </x-filament::badge>
                                @elseif ($fact['url'] !== null)
                                    <x-filament::link :href="$fact['url']">{{ $fact['value'] }}</x-filament::link>
                                @elseif ($fact['color'] === 'warning')
                                    <span class="text-warning-600 dark:text-warning-400">{{ $fact['value'] }}</span>
                                @elseif ($fact['color'] === 'gray')
                                    <span class="text-gray-500 dark:text-gray-400">{{ $fact['value'] }}</span>
                                @else
                                    {{ $fact['value'] }}
                                @endif
                            </dd>
                        </div>
                    </div>
                @endforeach
            </dl>
        </div>

        @if ($header['people'] !== [])
            <ul
                class="flex flex-col gap-3 border-t border-gray-200 pt-4 sm:flex-row sm:gap-x-10 dark:border-white/10"
                aria-label="{{ __('admin/incidents.people.heading') }}"
                data-incident-header-people
            >
                @foreach ($header['people'] as $personRow)
                    <li
                        class="min-w-0 text-sm font-medium text-gray-950 sm:max-w-sm dark:text-white"
                        data-incident-header-person="{{ $personRow['role'] }}"
                    >
                        <x-admin::monitoring.person
                            :person="$personRow['person']"
                            :label="$personRow['label']"
                            size="md"
                        />
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($header['stillFailing'] !== null)
            <p
                class="bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-300 dark:ring-warning-400/30 flex items-start gap-2 rounded-lg p-3 text-sm ring-1"
                data-incident-still-failing
            >
                <x-filament::icon
                    icon="heroicon-o-exclamation-triangle"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>{{ $header['stillFailing'] }}</span>
            </p>
        @endif
    </div>
</x-filament::section>
