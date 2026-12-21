<?php declare(strict_types=1); ?>

{{--
    The Health page as a status board in sections, like the Scheduled tasks page: a summary with how the run went, the
    oldest problem and three figures; the worst result of each hour of the last 24 for the checks that had problems;
    then the checks that need attention with their message, and the others in compact rows by area. Everything comes
    ready from HealthCheckResults::getViewData(). Each check of the latest run opens its detail page; the ones of a
    saved run (`?run=`) have no link and no history, since the detail page shows the check now.
--}}

@use('App\Modules\Admin\Enums\HealthCheckArea')
@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

<x-filament-panels::page>
    @if ($hasUnavailableRun || $lastRanAt === null)
        <x-filament::section>
            <p class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-clock" class="size-5 shrink-0" aria-hidden="true" />
                {{ __($hasUnavailableRun ? 'admin/health.board.run_unavailable' : 'admin/health.board.empty') }}
            </p>
        </x-filament::section>
    @else
        <x-filament::section icon="heroicon-o-heart" icon-color="primary">
            <x-slot name="heading">{{ __('admin/health.board.summary.heading') }}</x-slot>

            <x-slot name="description">{{ $summaryDescription }}</x-slot>

            <div class="flex flex-col gap-5">
                @if ($isStale)
                    <p
                        data-stale
                        class="bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30 flex items-start gap-2 rounded-xl px-4 py-3 text-sm text-gray-950 ring-1 dark:text-white"
                    >
                        <x-filament::icon
                            icon="heroicon-o-exclamation-triangle"
                            class="text-warning-600 dark:text-warning-400 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {{ __('admin/health.board.stale') }}
                    </p>
                @endif

                <div
                    data-alert
                    @class([
                        'flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-xl px-4 py-3 ring-1',
                        'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => $alert['tone'] === 'danger',
                        'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $alert['tone'] === 'warning',
                        'bg-success-50 ring-success-600/20 dark:bg-success-400/10 dark:ring-success-400/30' => $alert['tone'] === 'success',
                        'bg-gray-50 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10' => $alert['tone'] === 'gray',
                    ])
                >
                    <div class="flex min-w-0 items-start gap-3">
                        <x-filament::icon
                            :icon="$alert['icon']"
                            :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$alert['tone']]['text']"
                            aria-hidden="true"
                        />

                        <div class="min-w-0 text-sm">
                            <h2 class="font-semibold text-gray-950 dark:text-white">
                                <span class="sr-only">{{ __('admin/health.board.heading') }}:</span>
                                {{ $alert['title'] }}
                            </h2>

                            @if ($alert['detail'] !== null)
                                <p class="wrap-break-word text-gray-600 dark:text-gray-300">{{ $alert['detail'] }}</p>
                            @endif
                        </div>
                    </div>

                    @if ($alert['link'] !== null)
                        <x-filament::link
                            :href="$alert['link']['url']"
                            :color="$alert['tone']"
                            icon="heroicon-m-arrow-right"
                            icon-position="after"
                            size="sm"
                        >
                            {{ $alert['link']['label'] }}
                        </x-filament::link>
                    @endif
                </div>

                <x-admin::monitoring.status-summary :statuses="$statuses" />

                @if ($facts !== [])
                    <dl class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        @foreach ($facts as $fact)
                            <div
                                data-fact="{{ $fact['key'] }}"
                                class="flex min-w-0 flex-col gap-1 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10"
                            >
                                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $fact['label'] }}</dt>

                                <dd class="flex items-end justify-between gap-3">
                                    <span @class([
                                        'min-w-0 text-2xl font-semibold wrap-break-word tabular-nums',
                                        'text-danger-600 dark:text-danger-400' => $fact['tone'] === 'danger',
                                        'text-gray-950 dark:text-white' => $fact['tone'] === 'gray',
                                    ])>
                                        {{ $fact['value'] }}
                                    </span>

                                    @if ($fact['trendPoints'] !== null)
                                        <svg
                                            viewBox="{{ $this->getTrendViewBox() }}"
                                            preserveAspectRatio="none"
                                            class="h-8 w-20 shrink-0 text-gray-400 dark:text-gray-500"
                                            role="img"
                                            aria-label="{{ __('admin/health.board.hours.heading') }}"
                                        >
                                            <polyline
                                                points="{{ $fact['trendPoints'] }}"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                vector-effect="non-scaling-stroke"
                                            />
                                        </svg>
                                    @endif
                                </dd>

                                @if ($fact['link'] !== null)
                                    <dd class="text-sm">
                                        <a
                                            href="{{ $fact['link']['url'] }}"
                                            wire:navigate
                                            class="font-medium wrap-break-word text-gray-950 underline-offset-2 hover:underline focus-visible:underline dark:text-white"
                                        >
                                            {{ $fact['link']['label'] }}
                                        </a>
                                    </dd>
                                @endif

                                @if ($fact['note'] !== null)
                                    <dd class="text-sm wrap-break-word text-gray-500 dark:text-gray-400">
                                        {{ $fact['note'] }}
                                    </dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>
        </x-filament::section>

        @if ($hours !== null && ($hours['rows'] !== [] || $hours['healthyCount'] > 0))
            <x-filament::section icon="heroicon-o-calendar-days" icon-color="primary" data-hours>
                <x-slot name="heading">{{ __('admin/health.board.hours.heading') }}</x-slot>

                <x-slot name="description">{{ __('admin/health.board.hours.description') }}</x-slot>

                @php
                    $markClasses = [
                        'success' => 'bg-success-500 dark:bg-success-400',
                        'warning' => 'bg-warning-500 dark:bg-warning-400',
                        'danger' => 'bg-danger-500 dark:bg-danger-400',
                        'gray' => 'bg-gray-200 dark:bg-white/10',
                    ];
                @endphp

                <div class="flex flex-col gap-3">
                    @if ($hours['rows'] === [])
                        <p class="flex items-center gap-2 text-sm font-medium text-gray-950 dark:text-white">
                            <x-filament::icon
                                icon="heroicon-o-check-circle"
                                class="text-success-600 dark:text-success-400 size-5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ __('admin/health.board.hours.all_healthy') }}
                        </p>
                    @else
                        <div class="hidden gap-3 text-xs text-gray-500 sm:flex dark:text-gray-400" aria-hidden="true">
                            <span class="w-44 shrink-0"></span>
                            <span class="flex flex-1 justify-between">
                                <span>{{ __('admin/health.board.hours.start') }}</span>
                                <span>{{ __('admin/health.board.hours.end') }}</span>
                            </span>
                        </div>

                        <ul class="flex flex-col gap-3 sm:gap-2">
                            @foreach ($hours['rows'] as $row)
                                @php
                                    $detailUrl = $detailUrls[$row['checkName']] ?? null;
                                @endphp

                                <li
                                    wire:key="health-hours-{{ $row['checkName'] }}"
                                    data-hours-check="{{ $row['checkName'] }}"
                                    class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3"
                                >
                                    <span class="min-w-0 text-sm font-medium wrap-break-word text-gray-950 sm:w-44 sm:shrink-0 dark:text-white">
                                        @if ($detailUrl !== null)
                                            <a
                                                href="{{ $detailUrl }}"
                                                wire:navigate
                                                class="hover:underline focus-visible:underline"
                                            >{{ $row['label'] }}</a>
                                        @else
                                            {{ $row['label'] }}
                                        @endif
                                    </span>

                                    <ol class="flex h-4 min-w-0 flex-1 gap-0.5">
                                        @foreach ($row['marks'] as $mark)
                                            @php
                                                $markText = implode(' · ', [$mark['date'], $mark['result']['label'], ...$mark['details']]);
                                            @endphp

                                            <li
                                                title="{{ $markText }}"
                                                @class(['min-w-0 flex-1 rounded-sm', $markClasses[$mark['result']['tone']]])
                                            >
                                                <span class="sr-only">{{ $markText }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </li>
                            @endforeach
                        </ul>

                        @if ($hours['healthyCount'] > 0)
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ trans_choice('admin/health.board.hours.healthy', $hours['healthyCount']) }}
                            </p>
                        @endif
                    @endif
                </div>
            </x-filament::section>
        @endif

        @if ($checksWithProblems !== [])
            <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="primary">
                <x-slot name="heading">{{ __('admin/health.board.needs_attention') }}</x-slot>

                <x-slot name="description">{{ __('admin/health.board.attention.description') }}</x-slot>

                <ul @class(['grid grid-cols-1 gap-4', 'lg:grid-cols-2' => count($checksWithProblems) > 1])>
                    @foreach ($checksWithProblems as $check)
                        @php
                            $detailUrl = $detailUrls[$check->name] ?? null;
                            $isWarning = $check->status->tone() === 'warning';
                            $detail = $check->message !== '' ? $check->message : $check->summary;
                        @endphp

                        <li
                            wire:key="health-check-{{ $check->name }}"
                            data-check="{{ $check->name }}"
                            @class([
                                'relative flex min-w-0 flex-col gap-3 rounded-xl p-5 ring-1',
                                'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $isWarning,
                                'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => ! $isWarning,
                            ])
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="min-w-0 text-base font-semibold wrap-break-word text-gray-950 dark:text-white">
                                    @if ($detailUrl !== null)
                                        <a
                                            href="{{ $detailUrl }}"
                                            wire:navigate
                                            class="focus-visible:after:ring-primary-500 after:absolute after:inset-0 after:rounded-xl after:content-[''] hover:underline focus-visible:outline-none focus-visible:after:ring-2"
                                        >{{ $check->label }}</a>
                                    @else
                                        {{ $check->label }}
                                    @endif
                                </h3>

                                <x-filament::badge :color="$check->status->tone()" :icon="$check->status->icon()">
                                    {{ $check->status->label() }}
                                </x-filament::badge>
                            </div>

                            @if ($detail !== '' && $detail !== $check->status->label())
                                <p @class([
                                    'text-sm wrap-anywhere text-gray-700 dark:text-gray-200',
                                    'line-clamp-4' => $detailUrl !== null,
                                ])>
                                    {{ $detail }}
                                </p>
                            @endif

                            @if ($check->name === 'ScheduledTasks' && $scheduledTasksUrl !== null)
                                <div class="relative z-10 self-start">
                                    <x-filament::link
                                        :href="$scheduledTasksUrl"
                                        :color="$check->status->tone()"
                                        icon="heroicon-m-arrow-right"
                                        icon-position="after"
                                        size="sm"
                                    >
                                        {{ __('admin/health.board.open_scheduled_tasks') }}
                                    </x-filament::link>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        @if ($areas !== [])
            <x-filament::section icon="heroicon-o-squares-2x2" icon-color="primary">
                <x-slot name="heading">{{ __('admin/health.board.healthy') }}</x-slot>

                {{-- The longest area takes the second column; the last row grows, so the others stay together in the first. --}}
                <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2 lg:grid-rows-[auto_auto_1fr]">
                    @foreach ($areas as $area)
                        <div
                            data-area="{{ $area['area']->value }}"
                            @class([
                                'overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10',
                                'lg:col-start-2 lg:row-span-3 lg:row-start-1' => $area['area'] === HealthCheckArea::Processes,
                                'lg:col-start-1' => $area['area'] !== HealthCheckArea::Processes,
                            ])
                        >
                            <div class="flex items-center gap-2 border-b border-gray-200 px-5 py-3 dark:border-white/10">
                                <x-filament::icon
                                    :icon="$area['area']->icon()"
                                    class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                                    aria-hidden="true"
                                />
                                <h3 class="min-w-0 flex-1 text-sm font-semibold text-gray-950 dark:text-white">
                                    {{ $area['area']->label() }}
                                </h3>
                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ trans_choice('admin/health.board.area_count', count($area['checks'])) }}
                                </span>
                            </div>

                            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($area['checks'] as $check)
                                    @php($detailUrl = $detailUrls[$check->name] ?? null)

                                    <li
                                        wire:key="health-check-{{ $check->name }}"
                                        data-check="{{ $check->name }}"
                                        @class([
                                            'relative flex items-center gap-3 px-5 py-2.5 text-sm',
                                            'hover:bg-gray-50 dark:hover:bg-white/5' => $detailUrl !== null,
                                        ])
                                    >
                                        <x-filament::icon
                                            :icon="$check->status->icon()"
                                            :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$check->status->tone()]['text']"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only">{{ $check->status->label() }}:</span>

                                        <span class="min-w-0 flex-1 font-medium wrap-break-word text-gray-950 dark:text-white">
                                            @if ($detailUrl !== null)
                                                <a
                                                    href="{{ $detailUrl }}"
                                                    wire:navigate
                                                    class="focus-visible:after:ring-primary-500 after:absolute after:inset-0 after:content-[''] focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-inset"
                                                >{{ $check->label }}</a>
                                            @else
                                                {{ $check->label }}
                                            @endif
                                        </span>

                                        <span class="max-w-1/2 text-end wrap-break-word text-gray-500 tabular-nums dark:text-gray-400">
                                            {{ $check->summary !== '' ? $check->summary : $check->status->label() }}
                                        </span>

                                        @if ($detailUrl !== null)
                                            <x-filament::icon
                                                icon="heroicon-m-chevron-right"
                                                class="size-4 shrink-0 text-gray-400 dark:text-gray-500"
                                                aria-hidden="true"
                                            />
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
