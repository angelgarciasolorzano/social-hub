<?php declare(strict_types=1); ?>

{{--
    The Health page as a status board: how the whole run went, then the checks that need attention with their message,
    then the others in compact rows by area. Everything comes ready from HealthCheckResults::getViewData(). Each check
    of the latest run opens its detail page; the ones of a saved run (`?run=`) have no link, since the detail page
    shows the check now.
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
        <x-filament::section>
            <div class="flex flex-col gap-5">
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                    <h2 class="flex min-w-0 items-center gap-3 text-xl font-semibold text-gray-950 dark:text-white">
                        <x-filament::icon
                            :icon="$overallStatus->icon()"
                            :class="'size-7 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$overallStatus->tone()]['text']"
                            aria-hidden="true"
                        />
                        <span class="sr-only">{{ __('admin/health.board.heading') }}:</span>
                        {{ $headline }}
                    </h2>

                    <time
                        datetime="{{ $lastRanAt->toIso8601String() }}"
                        title="{{ $lastRanAt->isoFormat('LLLL') }}"
                        class="text-sm text-gray-500 dark:text-gray-400"
                    >
                        {{ $isSavedRun ? __('admin/health.board.saved_run', ['date' => $lastRanAt->isoFormat('LLL')]) : __('admin/health.board.last_run', ['time' => $lastRanAt->diffForHumans()]) }}
                    </time>
                </div>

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

                <x-admin::monitoring.status-summary :statuses="$statuses" />
            </div>
        </x-filament::section>

        @if ($checksWithProblems !== [])
            <section aria-labelledby="health-needs-attention" class="flex flex-col gap-3">
                <h2 id="health-needs-attention" class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ __('admin/health.board.needs_attention') }}
                </h2>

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
            </section>
        @endif

        @if ($areas !== [])
            <section aria-labelledby="health-areas" class="flex flex-col gap-3">
                <h2
                    id="health-areas"
                    @class(['text-base font-semibold text-gray-950 dark:text-white', 'sr-only' => $checksWithProblems === []])
                >
                    {{ __('admin/health.board.healthy') }}
                </h2>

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
            </section>
        @endif
    @endif
</x-filament-panels::page>
