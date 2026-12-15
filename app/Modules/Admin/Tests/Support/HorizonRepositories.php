<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use Closure;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Mockery;
use Mockery\MockInterface;

/**
 * Fakes of the Horizon repositories `QueueMetrics` reads, bound in the container so the queue tests do not need
 * Redis. Each takes the expectations to set on its mock, like the test case's `mock()`, which helper functions
 * cannot reach.
 */
final class HorizonRepositories
{
    /**
     * @param  Closure(MockInterface): mixed  $expectations
     */
    public static function fakeMasterSupervisors(Closure $expectations): void
    {
        self::bind(MasterSupervisorRepository::class, $expectations);
    }

    /**
     * @param  Closure(MockInterface): mixed  $expectations
     */
    public static function fakeWorkload(Closure $expectations): void
    {
        self::bind(WorkloadRepository::class, $expectations);
    }

    /**
     * @param  Closure(MockInterface): mixed  $expectations
     */
    public static function fakeMetrics(Closure $expectations): void
    {
        self::bind(MetricsRepository::class, $expectations);
    }

    /**
     * @param  class-string  $repository
     * @param  Closure(MockInterface): mixed  $expectations
     */
    private static function bind(string $repository, Closure $expectations): void
    {
        $mock = Mockery::mock($repository);
        $expectations($mock);

        app()->instance($repository, $mock);
    }
}
