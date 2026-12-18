<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks')

<x-filament-panels::page>
    <div id="{{ ScheduledTasks::TABLE_ANCHOR }}" class="scroll-mt-20">{{ $this->table }}</div>
</x-filament-panels::page>
