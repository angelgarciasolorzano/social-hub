<?php declare(strict_types=1); ?>

{{--
    The context of an incident's target, as `MonitoringIncidentTargetContext` gives it: its runs around the incident,
    with the ones that fell while it lasted bordered in red, or a notice when the target is no longer registered; then,
    side by side, its earlier incidents with a link to each one, and whether its notices are on, silenced or off.
--}}

@php
    use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
    use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
    use App\Modules\Admin\Services\MonitoringIncidentTargetContext;
    use App\Modules\Admin\Services\MonitoringNoticeSender;

    $monitoringIncident = $getRecord();
    $context = resolve(MonitoringIncidentTargetContext::class)->for($monitoringIncident);
    $dateFormat = __('admin/incidents.date_format');
    $runs = $context['runs'] === null ? null : array_map(
        static fn (array $run): array => [...$run, 'highlighted' => $run['duringIncident']],
        $context['runs'],
    );
    $silence = $context['silence'];
    $noticesAreOn = resolve(MonitoringNoticeSender::class)->isEnabled();
@endphp

<div class="flex flex-col gap-6" data-incident-context>
    @if ($runs === null)
        <p
            class="flex items-start gap-2 rounded-lg bg-gray-50 p-3 text-sm text-gray-600 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10"
            data-target-removed
        >
            <x-filament::icon
                icon="heroicon-o-information-circle"
                class="size-5 shrink-0 text-gray-400"
                aria-hidden="true"
            />
            {{ __('admin/incidents.detail.context.target_removed.'.$monitoringIncident->target_type->value, ['target' => $monitoringIncident->targetLabel()]) }}
        </p>
    @else
        <div data-incident-runs>
            <x-admin::monitoring.run-strip :runs="$runs" spacious>
                @if (in_array(true, array_column($runs, 'duringIncident'), true))
                    <x-slot:legend>
                        <span
                            class="ring-danger-500 dark:ring-danger-400 size-4 shrink-0 rounded-sm ring-2 ring-inset"
                            aria-hidden="true"
                        ></span>
                        {{ __('admin/incidents.detail.context.during') }}
                    </x-slot:legend>
                @endif
            </x-admin::monitoring.run-strip>
        </div>
    @endif

    <div class="grid gap-x-10 gap-y-6 border-t border-gray-200 pt-6 md:grid-cols-2 dark:border-white/10">
        <section class="flex flex-col gap-3" data-previous-incidents>
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                    {{ __('admin/incidents.detail.context.previous.heading') }}
                </h3>

                @if ($context['previousInWindow'] > 0)
                    <x-filament::badge color="warning" size="sm">
                        {{ trans_choice('admin/incidents.detail.context.previous.in_window', $context['previousInWindow'], ['count' => $context['previousInWindow'], 'days' => MonitoringIncidentTargetContext::PREVIOUS_WINDOW_DAYS]) }}
                    </x-filament::badge>
                @endif
            </div>

            @if ($context['previous'] === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('admin/incidents.detail.context.previous.none') }}
                </p>
            @else
                <ul class="flex flex-col divide-y divide-gray-100 text-sm dark:divide-white/5">
                    @foreach ($context['previous'] as $previousIncident)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0">
                            <x-filament::badge
                                :color="MonitoringIncidentsTable::severityColor($previousIncident->severity)"
                                size="sm"
                            >
                                {{ $previousIncident->severity->label() }}
                            </x-filament::badge>

                            <x-filament::link
                                :href="MonitoringIncidentResource::getUrl('view', ['record' => $previousIncident])"
                                size="sm"
                            >
                                {{ $previousIncident->opened_at->translatedFormat($dateFormat) }}
                            </x-filament::link>

                            <span class="text-gray-500 dark:text-gray-400">
                                {{ __('admin/incidents.detail.context.previous.lasted', ['duration' => $previousIncident->durationLabel()]) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="flex flex-col gap-3" data-target-notices>
            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                {{ __('admin/incidents.detail.context.notices.heading') }}
            </h3>

            @if (! $noticesAreOn)
                <p class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-m-bell-slash" class="size-4 shrink-0" aria-hidden="true" />
                    {{ __('admin/incidents.detail.context.notices.off') }}
                </p>
            @elseif ($silence !== null)
                <div class="flex flex-col gap-1 text-sm">
                    <p class="text-warning-700 dark:text-warning-400 flex items-center gap-2 font-medium">
                        <x-filament::icon icon="heroicon-m-bell-slash" class="size-4 shrink-0" aria-hidden="true" />
                        {{ __('admin/incidents.detail.context.notices.silenced_until', ['date' => $silence['until']->translatedFormat($dateFormat)]) }}
                    </p>

                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('admin/incidents.target.silenced_by', ['name' => $silence['silencedBy']]) }}
                    </p>

                    @if ($silence['reason'] !== null && $silence['reason'] !== '')
                        <p class="text-gray-600 dark:text-gray-300">
                            <span class="font-medium">{{ __('admin/incidents.target.reason') }}:</span>
                            <span class="wrap-anywhere">{{ $silence['reason'] }}</span>
                        </p>
                    @endif
                </div>
            @else
                <p class="text-success-700 dark:text-success-400 flex items-center gap-2 text-sm">
                    <x-filament::icon icon="heroicon-m-bell" class="size-4 shrink-0" aria-hidden="true" />
                    {{ __('admin/incidents.detail.context.notices.active') }}
                </p>
            @endif
        </section>
    </div>
</div>
