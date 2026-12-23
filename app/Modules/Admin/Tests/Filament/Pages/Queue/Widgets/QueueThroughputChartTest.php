<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueThroughputChart;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Carbon\CarbonImmutable;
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

/**
 * The options the chart's script completes.
 *
 * @return array<string, mixed>
 */
function queueThroughputChartOptions(): array
{
    $component = Livewire::test(QueueThroughputChart::class)->instance();

    /** @var array<string, mixed> $chartOptions */
    $chartOptions = new ReflectionMethod(QueueThroughputChart::class, 'chartOptions')->invoke($component);

    return $chartOptions;
}

/**
 * Fake Horizon's snapshots of the default queue at the given moments, each with the given throughput.
 *
 * @param  array<int, int>  $throughputByTime
 */
function fakeQueueThroughputSnapshots(array $throughputByTime): void
{
    $snapshots = [];

    foreach ($throughputByTime as $time => $throughput) {
        $snapshots[] = (object) ['throughput' => $throughput, 'time' => $time];
    }

    HorizonRepositories::fakeMetrics(function (MockInterface $mock) use ($snapshots): void {
        $mock->allows('measuredQueues')->andReturn(['default']);
        $mock->allows('snapshotsForQueue')->with('default')->andReturn($snapshots);
    });
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['app.timezone' => 'UTC']);
});

it('draws one point per snapshot with its time and jobs per minute', function (): void {
    fakeQueueThroughputSnapshots([1765702800 => 50, 1765703100 => 100, 1765703400 => 25]);

    expect(queueThroughputChartData())->toBe([
        'datasets' => [[
            'label' => 'Jobs per minute',
            'data' => [10.0, 20.0, 5.0],
            'borderColor' => '#0ea5e9',
            'backgroundColor' => '#0ea5e9',
            'spanGaps' => false,
            'yAxisID' => 'y',
        ]],
        'labels' => ['09:00', '09:05', '09:10'],
    ])
        ->and(queueThroughputChartOptions())->toMatchArray(['axisUnit' => ':count/min', 'dayStartIndices' => []]);
});

it('breaks the line where there is no data and fills the gap with a column', function (): void {
    fakeQueueThroughputSnapshots([1765702800 => 50, 1765703100 => 100, 1765704300 => 200]);

    /** @var array{datasets: list<array<string, mixed>>, labels: list<string|list<string>>} $chartData */
    $chartData = queueThroughputChartData();

    expect($chartData['datasets'][0]['data'])->toBe([10.0, 20.0, null, 10.0])
        ->and($chartData['datasets'][0]['spanGaps'])->toBeFalse()
        ->and($chartData['datasets'][1])->toMatchArray([
            'type' => 'bar',
            'label' => 'No data',
            'data' => [null, null, 1, null],
            'yAxisID' => 'gaps',
            'isGap' => true,
        ])
        ->and($chartData['labels'])->toBe(['09:00', '09:05', '09:10', '09:25']);
});

it('adds the short date under the time of the first point of a new day', function (): void {
    $beforeMidnight = CarbonImmutable::parse('2026-12-21 23:55', 'UTC')->getTimestamp();
    fakeQueueThroughputSnapshots([$beforeMidnight => 5, $beforeMidnight + 300 => 5, $beforeMidnight + 600 => 5]);

    /** @var array{datasets: list<array<string, mixed>>, labels: list<string|list<string>>} $chartData */
    $chartData = queueThroughputChartData();

    expect($chartData['labels'])->toBe(['23:55', ['00:00', 'Tue Dec 22'], '00:05'])
        ->and(queueThroughputChartOptions()['dayStartIndices'])->toBe([1])
        ->and($chartData['datasets'])->toHaveCount(1);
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
