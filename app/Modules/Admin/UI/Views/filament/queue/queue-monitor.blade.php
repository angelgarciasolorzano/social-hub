<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview')

{{--
    The queue page. Filament renders its header widgets (the header with the job flow, the queues and the chart)
    above this view; the failed jobs table carries the anchor the header's failed step links to.
--}}

<x-filament-panels::page>
    <div id="{{ QueueOverview::FAILED_JOBS_ANCHOR }}" class="scroll-mt-24">
        {{ $this->table }}
    </div>
</x-filament-panels::page>
