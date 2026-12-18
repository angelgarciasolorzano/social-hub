<?php declare(strict_types=1); ?>

{{--
    How many elements (tasks, checks, queues…) are in each status, in the given order: send the problems first. A bar
    shows the share of each status and the list under it says the same with an icon, a number and a name, so nothing
    depends on the color. The statuses without elements are named together at the end. When no status has elements, a
    message replaces the bar.

    @param  list<array{key: string, label: string, count: int, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}>  $statuses
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')
@use('Illuminate\Support\Number')

@props(['statuses'])

@if (array_sum(array_column($statuses, 'count')) === 0)
    <p {{ $attributes->class('text-sm text-gray-500 dark:text-gray-400') }}>
        {{ __('admin/monitoring.components.status_summary.empty') }}
    </p>
@else
    @php
        $usedStatuses = array_filter($statuses, static fn (array $status): bool => $status['count'] > 0);
        $emptyLabels = array_column(array_filter($statuses, static fn (array $status): bool => $status['count'] === 0), 'label');
    @endphp

    <div {{ $attributes->class('flex flex-col gap-3') }}>
        <div class="flex h-2.5 gap-0.5" aria-hidden="true">
            @foreach ($usedStatuses as $status)
                <span
                    class="{{ KeyIndicatorsWidget::TONE_CLASSES[$status['tone']]['dot'] }} min-w-2 rounded-sm first:rounded-s-full last:rounded-e-full"
                    style="flex: {{ $status['count'] }} 1 0%"
                ></span>
            @endforeach
        </div>

        <ul class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
            @foreach ($usedStatuses as $status)
                <li data-status="{{ $status['key'] }}" class="flex items-center gap-1.5">
                    <x-filament::icon
                        :icon="$status['icon']"
                        :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$status['tone']]['text']"
                        aria-hidden="true"
                    />
                    <span class="font-semibold text-gray-950 tabular-nums dark:text-white">
                        {{ Number::format($status['count'], locale: app()->getLocale()) }}
                    </span>
                    <span class="text-gray-700 dark:text-gray-200">{{ $status['label'] }}</span>
                </li>
            @endforeach

            @if ($emptyLabels !== [])
                <li class="text-gray-500 dark:text-gray-400">
                    {{ __('admin/monitoring.components.status_summary.without_elements', ['statuses' => implode(', ', $emptyLabels)]) }}
                </li>
            @endif
        </ul>
    </div>
@endif
