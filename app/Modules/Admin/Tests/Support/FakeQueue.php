<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;
use LogicException;

/**
 * The raw pushes of the faked queue: `queue:retry` pushes the stored payload as is, so the failed job tests count
 * these instead of the jobs pushed.
 */
final class FakeQueue
{
    /**
     * The queue of each payload pushed raw since `Queue::fake()`, in order.
     *
     * @return list<string|null>
     */
    public static function rawPushedQueues(): array
    {
        $queue = Queue::getFacadeRoot();

        throw_unless($queue instanceof QueueFake, LogicException::class, 'The queue must be faked first.');

        return array_column($queue->rawPushes(), 'queue');
    }
}
