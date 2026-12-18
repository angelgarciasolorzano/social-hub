<?php declare(strict_types=1); ?>

{{--
    The name of a task in the agenda, with its icon and a link to its detail page.

    @param  array  $task  A task with the `Task` shape documented on ScheduledTasksAgenda.
--}}

<a
    href="{{ $task['url'] }}"
    class="flex min-w-0 items-start gap-2 text-sm font-medium text-gray-950 hover:underline dark:text-white"
>
    <x-filament::icon
        :icon="$task['icon']"
        class="size-5 shrink-0 text-gray-400 dark:text-gray-500"
        aria-hidden="true"
    />
    <span class="min-w-0 wrap-break-word">{{ $task['label'] }}</span>
</a>
