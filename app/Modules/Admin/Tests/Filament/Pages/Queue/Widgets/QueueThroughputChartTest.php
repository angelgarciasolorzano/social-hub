<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueThroughputChart;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * The data the chart draws.
 *
 * @return array<string, mixed>
 */
function queueThroughputChartData(): array
{
    $component = Livewire::test(QueueThroughputChart::class)->instance();

    throw_unless($component instanceof ChartWidget, LogicException::class, 'The chart must be mounted.');

    $chartData = new ReflectionMethod(ChartWidget::class, 'getCachedData')->invoke($component);

    throw_unless(is_array($chartData), LogicException::class, 'The chart must return its data.');

    /** @var array<string, mixed> $chartData */
    return $chartData;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['app.timezone' => 'UTC']);
});

it('draws one point per snapshot with its time and jobs per minute', function (): void {
    HorizonRepositories::fakeMetrics(function (MockInterface $mock): void {
        $mock->allows('measuredQueues')->andReturn(['default']);
        $mock->allows('snapshotsForQueue')->with('default')->andReturn([
            (object) ['throughput' => 50, 'time' => 1765702800],
            (object) ['throughput' => 100, 'time' => 1765703100],
            (object) ['throughput' => 25, 'time' => 1765703400],
        ]);
    });

    expect(queueThroughputChartData())->toBe([
        'datasets' => [[
            'label' => 'Jobs per minute',
            'data' => [10.0, 20.0, 5.0],
            'borderColor' => '#0ea5e9',
            'backgroundColor' => '#0ea5e9',
        ]],
        'labels' => ['09:00', '09:05', '09:10'],
    ]);
});

it('shows the empty state without snapshots', function (): void {
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('measuredQueues')->andReturn([]));

    expect(queueThroughputChartData())
        ->toBeEmpty();

    Livewire::test(QueueThroughputChart::class)->assertSeeText(['Jobs per minute', 'There are no snapshots yet.']);
});

it('shows the empty state when Redis does not answer', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('measuredQueues')->andThrow(new RedisException('Connection refused')));

    expect(queueThroughputChartData())
        ->toBeEmpty();
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(QueueThroughputChart::canView())->toBeFalse();
});
