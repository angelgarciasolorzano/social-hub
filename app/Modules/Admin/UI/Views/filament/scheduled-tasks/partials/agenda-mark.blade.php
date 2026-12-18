<?php declare(strict_types=1); ?>

{{--
    The shape of one result in the agenda: its icon, or an empty dashed circle for a run still to come. It is hidden
    from screen readers, because the text of the result always goes with it.

    @param  array  $result  A result with the `Result` shape documented on ScheduledTasksAgenda.
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@if ($result['icon'] === null)
    <span class="flex size-5 shrink-0 items-center justify-center" aria-hidden="true">
        <span class="size-3.5 rounded-full border border-dashed border-gray-400 dark:border-gray-500"></span>
    </span>
@else
    <x-filament::icon
        :icon="$result['icon']"
        :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$result['tone']]['text']"
        aria-hidden="true"
    />
@endif
