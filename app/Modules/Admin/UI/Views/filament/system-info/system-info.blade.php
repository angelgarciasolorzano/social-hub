<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Data\SystemInformationData')

{{--
    The system page. The groups come ready from SystemInfo::groups(): each row has its label, value and tone. A
    neutral value is plain text and the rest are badges; a service also tells when it was last checked.
--}}

<x-filament-panels::page>
    <div class="gap-6 lg:columns-2">
        @foreach ($this->groups() as $group)
            <div class="mb-6 break-inside-avoid">
                <x-filament::section compact>
                    <x-slot name="heading">{{ $group->label }}</x-slot>

                    <dl class="flex flex-col divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($group->rows as $row)
                            <div class="flex items-center justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                                <dt class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ $row['label'] }}

                                    @if ($row['checkedAt'] !== null)
                                        <span class="block text-xs">
                                            {{ __('admin/monitoring.system_info.checked_at', ['date' => $row['checkedAt']->diffForHumans()]) }}
                                        </span>
                                    @endif
                                </dt>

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
                </x-filament::section>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
