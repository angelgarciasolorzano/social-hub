<?php declare(strict_types=1); ?>

{{--
    One mark per run (or per day, or per any other period), from the oldest to the newest, and a legend with the
    results in use. Every result has an icon of its own shape, and every mark says its date and its result, so nothing
    depends on the color. The marks wrap on a narrow screen instead of making the page scroll.

    @param  list<array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}, url?: string|null}>  $runs
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@props(['runs'])

@if ($runs === [])
    <p {{ $attributes->class('text-sm text-gray-500 dark:text-gray-400') }}>
        {{ __('admin/monitoring.components.run_strip.empty') }}
    </p>
@else
    <div {{ $attributes->class('flex flex-col gap-3') }}>
        <ol class="flex flex-wrap gap-1">
            @foreach ($runs as $run)
                @php
                    $text = __('admin/monitoring.components.run_strip.item', ['date' => $run['date'], 'result' => $run['result']['label']]);
                    $iconClasses = 'size-5 '.KeyIndicatorsWidget::TONE_CLASSES[$run['result']['tone']]['text'];
                @endphp

                <li class="flex" title="{{ $text }}">
                    @if (($run['url'] ?? null) !== null)
                        <a
                            href="{{ $run['url'] }}"
                            aria-label="{{ $text }}"
                            class="focus-visible:ring-primary-600 dark:focus-visible:ring-primary-500 rounded-md p-0.5 outline-none hover:bg-gray-100 focus-visible:ring-2 dark:hover:bg-white/10"
                        >
                            <x-filament::icon :icon="$run['result']['icon']" :class="$iconClasses" aria-hidden="true" />
                        </a>
                    @else
                        <span class="p-0.5">
                            <x-filament::icon :icon="$run['result']['icon']" :class="$iconClasses" aria-hidden="true" />
                            <span class="sr-only">{{ $text }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>

        <ul
            class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300"
            aria-label="{{ __('admin/monitoring.components.run_strip.legend') }}"
        >
            @foreach (collect($runs)->pluck('result')->unique('label') as $result)
                <li class="flex items-center gap-1.5">
                    <x-filament::icon
                        :icon="$result['icon']"
                        :class="'size-4 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$result['tone']]['text']"
                        aria-hidden="true"
                    />
                    {{ $result['label'] }}
                </li>
            @endforeach
        </ul>
    </div>
@endif
