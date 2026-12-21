<?php declare(strict_types=1); ?>

{{--
    The name of a task in the agenda, with a link to its detail page.

    @param  array  $task  A task with the `Task` shape documented on ScheduledTasksAgenda.
--}}

<a
    href="{{ $task['url'] }}"
    class="block min-w-0 text-sm font-medium wrap-break-word text-gray-950 hover:underline dark:text-white"
>
    {{ $task['label'] }}
</a>
