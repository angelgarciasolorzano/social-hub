<?php declare(strict_types=1); ?>

{{--
    The severity, the silence and the active incidents of one health check or scheduled task, in its detail page.
    `$settings` comes ready from ManagesMonitoringTarget::monitoringTargetSettings().
--}}

<x-filament::section icon="heroicon-o-bell" icon-color="gray" compact>
    <x-slot name="heading">{{ __('admin/monitoring.incidents.target.heading') }}</x-slot>

    <div class="flex flex-col gap-4">
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ __('admin/monitoring.incidents.target.severity') }}
                </dt>
                <dd class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-950 dark:text-white">
                    <x-filament::badge :color="$settings['severityColor']">{{ $settings['severity'] }}</x-filament::badge>
                    @if ($settings['usesDefaultSeverity'])
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.incidents.target.default_severity') }}
                        </span>
                    @endif
                </dd>
            </div>

            <div>
                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ __('admin/monitoring.incidents.target.status') }}
                </dt>
                <dd class="mt-1 text-sm text-gray-950 dark:text-white">
                    @if ($settings['silencedUntil'] === null)
                        {{ __('admin/monitoring.incidents.target.active') }}
                    @else
                        {{ __('admin/monitoring.incidents.target.silenced_until', ['date' => $settings['silencedUntil']]) }}
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $settings['silencedBy'] }}</span>
                    @endif
                </dd>
            </div>

            @if ($settings['silenceReason'] !== null)
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ __('admin/monitoring.incidents.target.reason') }}
                    </dt>
                    <dd class="mt-1 text-sm break-words text-gray-950 dark:text-white">
                        {{ $settings['silenceReason'] }}
                    </dd>
                </div>
            @endif
        </dl>

        @if ($settings['activeIncidents'] !== [])
            <div>
                <p class="text-sm text-gray-950 dark:text-white">
                    {{ trans_choice('admin/monitoring.incidents.target.active_incidents', count($settings['activeIncidents'])) }}
                </p>
                <ul class="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                    @foreach ($settings['activeIncidents'] as $incident)
                        <li>
                            <x-filament::link :href="$incident['url']" icon="heroicon-o-exclamation-triangle">
                                {{ __('admin/monitoring.incidents.target.open_incident', ['incident' => $incident['label']]) }}
                            </x-filament::link>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-filament::section>
