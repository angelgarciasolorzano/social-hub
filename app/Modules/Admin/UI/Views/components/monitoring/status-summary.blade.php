<?php declare(strict_types=1); ?>

{{--
    How many elements (tasks, checks, queues…) are in each status, in the given order: send the problems first. A
    problem with elements stands out with its color, and a status without elements stays discreet. When no status has
    elements, a message replaces the row of zeros.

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
    <ul {{ $attributes->class('grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-3') }}>
        @foreach ($statuses as $status)
            @php
                $hasElements = $status['count'] > 0;
                $tone = $hasElements ? $status['tone'] : 'gray';
            @endphp

            <li
                data-status="{{ $status['key'] }}"
                @class([
                    'flex flex-col gap-1 rounded-xl p-3 ring-1',
                    'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => $tone === 'danger',
                    'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $tone === 'warning',
                    'bg-gray-50 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10' => in_array($tone, ['success', 'gray'], true),
                ])
            >
                <span class="flex items-center gap-2">
                    <x-filament::icon
                        :icon="$status['icon']"
                        :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$tone]['text']"
                        aria-hidden="true"
                    />

                    <span @class([
                        'text-2xl tabular-nums',
                        'font-semibold text-gray-950 dark:text-white' => $hasElements,
                        'text-gray-500 dark:text-gray-400' => ! $hasElements,
                    ])>
                        {{ Number::format($status['count'], locale: app()->getLocale()) }}
                    </span>
                </span>

                <span @class([
                    'text-sm wrap-break-word',
                    'font-medium text-gray-950 dark:text-white' => $hasElements,
                    'text-gray-500 dark:text-gray-400' => ! $hasElements,
                ])>
                    {{ $status['label'] }}
                </span>
            </li>
        @endforeach
    </ul>
@endif
