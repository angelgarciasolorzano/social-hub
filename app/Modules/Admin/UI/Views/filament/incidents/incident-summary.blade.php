<?php declare(strict_types=1); ?>

{{--
    The summary of the incidents inbox, above its tabs: three neutral cards, each with an icon, a small label, its
    figure and a line under it. The first one says how many are critical in red, or that nothing waits in green; a
    response time without data says so in gray, with why. The cards stack on small screens.

    @param  list<array{key: string, icon: Heroicon, label: string, value: string, isMissing: bool, detail: string, tone: 'danger'|'success'|'gray'}>  $cards
--}}

<dl class="grid gap-4 sm:grid-cols-3">
    @foreach ($cards as $card)
        <div
            data-summary="{{ $card['key'] }}"
            class="flex flex-col gap-1 rounded-xl bg-white p-4 shadow-xs ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
        >
            <dt class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon
                    :icon="$card['icon']"
                    class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
                    aria-hidden="true"
                />
                {{ $card['label'] }}
            </dt>

            <dd @class([
                'text-2xl font-semibold tabular-nums',
                'text-gray-950 dark:text-white' => ! $card['isMissing'],
                'text-gray-400 dark:text-gray-500' => $card['isMissing'],
            ])>
                {{ $card['value'] }}
            </dd>

            <dd @class([
                'flex items-center gap-1 text-sm',
                'text-danger-600 dark:text-danger-400 font-medium' => $card['tone'] === 'danger',
                'text-success-600 dark:text-success-400 font-medium' => $card['tone'] === 'success',
                'text-gray-500 dark:text-gray-400' => $card['tone'] === 'gray',
            ])>
                @if ($card['tone'] === 'success')
                    <x-filament::icon icon="heroicon-m-check-circle" class="size-4 shrink-0" aria-hidden="true" />
                @endif

                {{ $card['detail'] }}
            </dd>
        </div>
    @endforeach
</dl>
