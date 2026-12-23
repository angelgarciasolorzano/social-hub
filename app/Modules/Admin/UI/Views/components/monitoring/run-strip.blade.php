<?php declare(strict_types=1); ?>

{{--
    One mark per run (or per day, or per any other period), from the oldest to the newest, with the first and the last
    date under them and a legend that counts each result in use. Every result has an icon of its own shape, and every
    mark says its date and its result, so nothing depends on the color. Pointing at a mark shows the same with its details, such as how long the run took. The marks share the width, and wrap on a narrow
    screen instead of making the page scroll. A highlighted mark, such as one that fell while an incident lasted, has a
    red border inside it; whoever highlights marks says what the border means. `spacious` makes the marks taller and
    farther apart, for a strip with few marks on a wide card.

    @param  bool  $spacious
    @param  ComponentSlot|null  $legend  One more legend entry after the counts, such as what a red border means.
    @param  list<array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}, details?: list<string>, url?: string|null, highlighted?: bool}>  $runs
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@props(['runs', 'spacious' => false, 'legend' => null])

@php
    $markClasses = [
        'success' => 'bg-success-50 dark:bg-success-400/10',
        'danger' => 'bg-danger-50 dark:bg-danger-400/10',
        'warning' => 'bg-warning-50 dark:bg-warning-400/10',
        'gray' => 'bg-gray-100 dark:bg-white/5',
    ];
@endphp

@if ($runs === [])
    <p {{ $attributes->class('text-sm text-gray-500 dark:text-gray-400') }}>
        {{ __('admin/monitoring.components.run_strip.empty') }}
    </p>
@else
    <div {{ $attributes->class('flex flex-col gap-3') }}>
        <div class="flex flex-col gap-2">
            <ol
                @class([
                    'grid',
                    'grid-cols-[repeat(auto-fit,minmax(1.75rem,1fr))] gap-1' => ! $spacious,
                    'grid-cols-[repeat(auto-fit,minmax(2.5rem,1fr))] gap-2' => $spacious,
                ])
            >
                @foreach ($runs as $run)
                    @php
                        $text = __('admin/monitoring.components.run_strip.item', ['date' => $run['date'], 'result' => $run['result']['label']]);
                        $tone = $run['result']['tone'];
                        $iconClasses = 'size-5 '.KeyIndicatorsWidget::TONE_CLASSES[$tone]['text'];
                        $boxClasses = 'flex items-center justify-center rounded-md '.($spacious ? 'h-12 ' : 'h-9 ').$markClasses[$tone]
                            .(($run['highlighted'] ?? false) ? ' ring-2 ring-inset ring-danger-500 dark:ring-danger-400' : '');
                    @endphp

                    <li
                        x-data
                        x-tooltip="{ content: () => $el.querySelector(':scope > template[data-tooltip]')?.innerHTML ?? '', allowHTML: true, theme: $store.theme }"
                    >
                        <template data-tooltip>
                            <span class="block max-w-64 text-start">
                                <span class="block font-semibold">{{ $run['result']['label'] }}</span>
                                <span class="block">{{ $run['date'] }}</span>
                                @foreach ($run['details'] ?? [] as $detail)
                                    <span class="mt-1 block text-xs wrap-anywhere">{{ $detail }}</span>
                                @endforeach
                            </span>
                        </template>

                        @if (($run['url'] ?? null) !== null)
                            <a
                                href="{{ $run['url'] }}"
                                aria-label="{{ $text }}"
                                class="{{ $boxClasses }} focus-visible:ring-primary-600 dark:focus-visible:ring-primary-500 outline-none hover:ring-1 hover:ring-gray-400 focus-visible:ring-2"
                            >
                                <x-filament::icon
                                    :icon="$run['result']['icon']"
                                    :class="$iconClasses"
                                    aria-hidden="true"
                                />
                            </a>
                        @else
                            <span class="{{ $boxClasses }} hover:ring-1 hover:ring-gray-400">
                                <x-filament::icon
                                    :icon="$run['result']['icon']"
                                    :class="$iconClasses"
                                    aria-hidden="true"
                                />
                                <span class="sr-only">{{ implode(' ', [$text, ...($run['details'] ?? [])]) }}</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>

            {{-- Every mark already says its date to a screen reader. --}}
            <div class="flex justify-between gap-4 text-xs text-gray-500 dark:text-gray-400" aria-hidden="true">
                <span>{{ $runs[0]['date'] }}</span>

                @if (count($runs) > 1)
                    <span class="text-end">{{ $runs[array_key_last($runs)]['date'] }}</span>
                @endif
            </div>
        </div>

        <ul
            class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300"
            aria-label="{{ __('admin/monitoring.components.run_strip.legend') }}"
        >
            @foreach (collect($runs)->pluck('result')->groupBy('label') as $label => $results)
                <li class="flex items-center gap-1.5">
                    <x-filament::icon
                        :icon="$results[0]['icon']"
                        :class="'size-4 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$results[0]['tone']]['text']"
                        aria-hidden="true"
                    />
                    {{ $label }}: {{ count($results) }}
                </li>
            @endforeach

            @if ($legend !== null && $legend->hasActualContent())
                <li class="flex items-center gap-1.5">{{ $legend }}</li>
            @endif
        </ul>
    </div>
@endif
