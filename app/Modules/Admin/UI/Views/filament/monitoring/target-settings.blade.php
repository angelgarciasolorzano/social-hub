<?php declare(strict_types=1); ?>

{{--
    The severity of one health check or scheduled task, in one line of its detail page, and only when they exist, the
    active incidents and the silence of its notices, highlighted. `$settings` comes ready from
    ManagesMonitoringTarget::monitoringTargetSettings().
--}}

<div class="flex flex-col gap-3">
    <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
        <span>{{ __('admin/incidents.target.severity') }}:</span>

        <x-filament::badge :color="$settings['severityColor']">{{ $settings['severity'] }}</x-filament::badge>

        @if ($settings['usesDefaultSeverity'])
            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin/incidents.target.default_severity') }}</span>
        @endif
    </p>

    @if ($settings['activeIncidents'] !== [])
        <div class="bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30 flex items-start gap-3 rounded-xl p-4 text-sm ring-1">
            <x-filament::icon
                icon="heroicon-o-exclamation-triangle"
                class="text-danger-600 dark:text-danger-400 size-5 shrink-0"
                aria-hidden="true"
            />

            <div class="min-w-0">
                <p class="font-semibold text-gray-950 dark:text-white">
                    {{ trans_choice('admin/incidents.target.active_incidents', count($settings['activeIncidents'])) }}
                </p>

                <ul class="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                    @foreach ($settings['activeIncidents'] as $incident)
                        <li>
                            <x-filament::link
                                :href="$incident['url']"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ __('admin/incidents.target.open_incident', ['incident' => $incident['label']]) }}
                            </x-filament::link>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($settings['silencedUntil'] !== null)
        <div class="bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30 flex items-start gap-3 rounded-xl p-4 text-sm ring-1">
            <x-filament::icon
                icon="heroicon-o-bell-slash"
                class="text-warning-600 dark:text-warning-400 size-5 shrink-0"
                aria-hidden="true"
            />

            <div class="min-w-0 text-gray-600 dark:text-gray-300">
                <p class="font-semibold text-gray-950 dark:text-white">
                    {{ __('admin/incidents.target.silenced_until', ['date' => $settings['silencedUntil']]) }}
                </p>

                @if ($settings['silenceReason'] !== null)
                    <p class="wrap-anywhere">
                        {{ __('admin/incidents.target.reason') }}: {{ $settings['silenceReason'] }}
                    </p>
                @endif

                <p>{{ $settings['silencedBy'] }}</p>
            </div>
        </div>
    @endif
</div>
