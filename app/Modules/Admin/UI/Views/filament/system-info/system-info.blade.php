<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Data\SystemInformationData')

{{--
    The system page. First the services: a summary line with its tone, then one card per service with its state,
    when it was checked, its problem and the link to its health check. Then the technical sheet, with its icon and description: every other group in
    its own bordered box under its name and what it holds, its rows as label and value; a neutral value is plain text and the rest are badges with
    their text. Production without the cached files gets a hint; a local environment is marked as such.
--}}

@php
    $services = $this->services();
    $sheet = $this->sheet();
    $isLocal = $this->isLocalEnvironment();
    $suggestsOptimizing = $this->suggestsOptimizing();
@endphp

<x-filament-panels::page>
    <x-filament::section data-system-services>
        <div class="flex items-start gap-3">
            <x-filament::icon
                :icon="$services['icon']"
                @class([
                    'size-6 shrink-0',
                    'text-success-600 dark:text-success-400' => $services['tone'] === 'success',
                    'text-warning-600 dark:text-warning-400' => $services['tone'] === 'warning',
                    'text-danger-600 dark:text-danger-400' => $services['tone'] === 'danger',
                    'text-gray-400 dark:text-gray-500' => $services['tone'] === 'gray',
                ])
                aria-hidden="true"
            />

            <div class="min-w-0">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $services['heading'] }}</h2>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $services['description'] }}</p>
            </div>
        </div>

        <div class="mt-4 grid gap-3 md:grid-cols-2">
            @foreach ($services['cards'] as $card)
                @php
                    $isProblem = in_array($card['status']['tone'], ['danger', 'warning'], true);
                @endphp

                <div
                    data-system-service="{{ $card['key'] }}"
                    @class([
                        'flex min-w-0 flex-col gap-2 rounded-xl p-4 ring-1',
                        'ring-gray-950/10 dark:ring-white/10' => ! $isProblem,
                        'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => $card['status']['tone'] === 'danger',
                        'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $card['status']['tone'] === 'warning',
                    ])
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                            <x-filament::icon
                                :icon="$card['icon']"
                                class="size-5 text-gray-400 dark:text-gray-500"
                                aria-hidden="true"
                            />
                            {{ $card['label'] }}
                        </span>

                        <x-filament::badge :color="$card['status']['tone']" :icon="$card['status']['icon']">
                            {{ $card['status']['label'] }}
                        </x-filament::badge>
                    </div>

                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $card['description'] }}</p>

                    @if ($card['problem'] !== null)
                        <p @class([
                            'text-sm wrap-anywhere',
                            'text-danger-700 dark:text-danger-300' => $card['status']['tone'] === 'danger',
                            'text-warning-700 dark:text-warning-300' => $card['status']['tone'] === 'warning',
                        ])>
                            {{ $card['problem'] }}
                        </p>
                    @endif

                    <div class="mt-auto flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ $card['checkedAt'] ?? __('admin/system-info.values.no_data') }}</span>

                        @if ($card['url'] !== null)
                            <x-filament::link
                                :href="$card['url']"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                                size="sm"
                            >
                                {{ __('admin/system-info.services.view_check') }}
                            </x-filament::link>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section data-system-sheet icon="heroicon-o-clipboard-document-list" icon-color="primary">
        <x-slot name="heading">{{ __('admin/system-info.sheet.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/system-info.sheet.description') }}</x-slot>

        @if ($isLocal)
            <x-slot name="afterHeader">
                <x-filament::badge color="gray" icon="heroicon-m-computer-desktop">
                    {{ __('admin/system-info.sheet.local_environment') }}
                </x-filament::badge>
            </x-slot>
        @endif

        <div class="grid items-start gap-3 lg:grid-cols-2">
            @foreach ($sheet as $group)
                <div
                    data-system-group="{{ $group['key'] }}"
                    class="min-w-0 overflow-hidden rounded-xl ring-1 ring-gray-950/10 dark:ring-white/10"
                >
                    <div class="flex items-start gap-2 border-b border-gray-950/10 bg-gray-50 px-4 py-2.5 dark:border-white/10 dark:bg-white/5">
                        <x-filament::icon
                            :icon="$group['icon']"
                            class="text-primary-500 size-5 shrink-0"
                            aria-hidden="true"
                        />

                        <div class="min-w-0">
                            <h3 class="text-sm font-medium text-gray-950 dark:text-white">{{ $group['label'] }}</h3>
                            <p data-system-group-description class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $group['description'] }}
                            </p>
                        </div>
                    </div>

                    <dl class="flex flex-col divide-y divide-gray-200 px-4 py-1 dark:divide-white/10">
                        @foreach ($group['rows'] as $row)
                            <div class="flex items-center justify-between gap-4 py-2">
                                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $row['label'] }}</dt>

                                <dd class="min-w-0 text-right text-sm font-medium break-words text-gray-950 dark:text-white">
                                    @if ($row['tone'] === SystemInformationData::TONE_NEUTRAL)
                                        {{ $row['value'] }}
                                    @else
                                        <x-filament::badge :color="$row['tone']">
                                            {{ $row['value'] }}
                                        </x-filament::badge>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($group['key'] === 'optimization' && $suggestsOptimizing)
                        @php
                            [$hintBefore, $hintAfter] = array_pad(explode('%command%', __('admin/system-info.sheet.optimize_hint', ['command' => '%command%']), 2), 2, '');
                            $optimizeHint = new \Illuminate\Support\HtmlString(e($hintBefore).'<code class="font-mono">'.e($this::OPTIMIZE_COMMAND).'</code>'.e($hintAfter));
                        @endphp

                        <p
                            data-system-optimize-hint
                            class="text-warning-700 dark:text-warning-400 flex gap-2 px-4 pb-3 text-xs"
                        >
                            <x-filament::icon
                                icon="heroicon-m-exclamation-triangle"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ $optimizeHint }}</span>
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
