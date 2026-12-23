<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Pages\ViewFailedJob;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Mockery\MockInterface;
use Tests\TestCase;

const QUEUE_DESKTOP = [1400, 900];
const QUEUE_MOBILE = [375, 812];

/**
 * The queues of the list, in the order they are shown.
 */
const QUEUE_LIST_NAMES = '[...document.querySelectorAll("[data-queue-name]")].map((strip) => strip.dataset.queueName)';

/**
 * The tones of the dots and bars of the list whose color did not reach the page, so the theme's build is missing
 * their class.
 */
const QUEUE_UNPAINTED_MARKS = '[...document.querySelectorAll("[data-queue-dot], [data-queue-bar]")].filter((mark) => getComputedStyle(mark).backgroundColor === "rgba(0, 0, 0, 0)").map((mark) => mark.closest("[data-queue-tone]").dataset.queueTone)';

/**
 * Whether the first strip of the list stacks its wait under its name, as on a phone, instead of beside it.
 */
const QUEUE_STRIP_IS_STACKED = '(() => { const strip = document.querySelector("[data-queue-name]"); return strip.children[1].getBoundingClientRect().top >= strip.children[0].getBoundingClientRect().bottom; })()';

/**
 * Whether the failed jobs heading draws its warning icon in red, not in the panel's primary color.
 */
const QUEUE_FAILED_JOBS_ICON_IS_RED = '(() => { const icon = [...document.querySelectorAll(".admin-heading-with-icon svg")].find((svg) => svg.classList.contains("text-danger-500")); return icon !== undefined && getComputedStyle(icon).color !== getComputedStyle(document.querySelector(".admin-heading-with-icon svg.text-primary-500")).color; })()';

/**
 * How far the failed jobs table, the last table of the page, overflows its box.
 */
const QUEUE_FAILED_JOBS_OVERFLOW = '(() => { const tables = document.querySelectorAll("main .fi-ta-content-ctn"); const table = tables[tables.length - 1]; return table === undefined ? null : table.scrollWidth - table.clientWidth; })()';

/**
 * The colors of the icons of the job data groups, one per group, as the page paints them.
 */
const QUEUE_DATA_GROUP_ICON_COLORS = '[...document.querySelectorAll("[data-failed-job-group] h3 svg")].map((icon) => getComputedStyle(icon).color)';

/**
 * Fake Horizon with the given queues, running or stopped, and an hour of snapshots, with or without a cut in the
 * middle.
 *
 * @param  list<array{name: string, length: int, wait: int, processes: int}>  $workload
 */
function fakeQueueLayoutHorizon(array $workload, bool $isRunning = true, bool $hasGap = true): void
{
    $queueNames = array_values(array_unique(array_column($workload, 'name')));
    $snapshots = array_map(
        static fn (int $minutesAgo): object => (object) ['time' => now()->subMinutes($minutesAgo)->getTimestamp(), 'throughput' => 40 + $minutesAgo % 7],
        $hasGap ? [90, 85, 80, 75, 45, 40, 35, 30, 25, 20, 15, 10, 5] : range(60, 5, 5),
    );

    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andReturn($isRunning ? [(object) ['status' => 'running']] : []));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    HorizonRepositories::fakeMetrics(function (MockInterface $mock) use ($queueNames, $snapshots): void {
        $mock->allows('jobsProcessedPerMinute')->andReturn(12.0);
        $mock->allows('measuredQueues')->andReturn($queueNames);
        $mock->allows('snapshotsForQueue')->andReturn($snapshots);
    });

    $processes = $isRunning ? [(object) ['processes' => ['redis:'.implode(',', $queueNames) => 3]]] : [];
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andReturn($processes)->getMock());
    app()->instance(JobRepository::class, Mockery::mock(JobRepository::class)->allows('countCompleted')->andReturn(1250)->getMock());

    $queue = Mockery::mock(Queue::class);
    $queue->allows('reservedSize')->andReturn($isRunning ? 1 : 0);
    app()->instance(QueueFactory::class, Mockery::mock(QueueFactory::class)->allows('connection')->andReturn($queue)->getMock());
}

/**
 * Store a failure of the database backup that failed in the application's code half an hour ago.
 */
function storeQueueLayoutFailedJob(): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    return $failedJobFactory->createOne(['queue' => 'backups', 'failed_at' => now()->subMinutes(30)]);
}

it('fits the queue page and the failed job detail on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    $failedJob = storeQueueLayoutFailedJob();

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/queue.'.$key);
    /** @var array<string, array{list<array{name: string, length: int, wait: int, processes: int}>, bool, bool, list<string>}> $scenarios workload, running, gap, queues from the most urgent */
    $scenarios = [
        'one queue' => [[['name' => 'default', 'length' => 4, 'wait' => 12, 'processes' => 3]], true, false, ['default']],
        'several queues' => [[
            ['name' => 'default', 'length' => 4, 'wait' => 12, 'processes' => 2],
            ['name' => 'backups', 'length' => 18, 'wait' => 95, 'processes' => 1],
            ['name' => 'notifications', 'length' => 0, 'wait' => 0, 'processes' => 1],
        ], true, true, ['backups', 'default', 'notifications']],
        'Horizon stopped' => [[['name' => 'default', 'length' => 9, 'wait' => 240, 'processes' => 0]], false, true, ['default']],
    ];

    foreach ($scenarios as $scenario => [$workload, $isRunning, $hasGap, $queueOrder]) {
        fakeQueueLayoutHorizon($workload, $isRunning, $hasGap);
        $status = $text($isRunning ? 'header.statuses.running' : 'header.statuses.inactive');

        foreach ([QUEUE_DESKTOP, QUEUE_MOBILE] as [$width, $height]) {
            $visit = visit('/admin/queue');
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($status)
                ->assertSee($text('failed_jobs.heading'))
                ->assertNoJavaScriptErrors();

            expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
                ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "{$scenario} at {$width}px")
                ->and($page->script(QUEUE_LIST_NAMES))->toBe($queueOrder, $scenario)
                ->and($page->script(QUEUE_UNPAINTED_MARKS))->toBe([], $scenario)
                ->and($page->script(QUEUE_STRIP_IS_STACKED))->toBe([$width, $height] === QUEUE_MOBILE, "{$scenario} at {$width}px")
                ->and($page->script(QUEUE_FAILED_JOBS_ICON_IS_RED))->toBeTrue($scenario);

            if ([$width, $height] === QUEUE_DESKTOP) {
                expect($page->script(QUEUE_FAILED_JOBS_OVERFLOW))->toBeLessThanOrEqual(0, $scenario)
                    ->and($page->script(LayoutScripts::textsOutOfView([
                        $status,
                        $text('flow.pending.title'),
                        $text('flow.processing.title'),
                        $text('flow.completed.title'),
                        $text('flow.failed.title'),
                    ])))
                    ->toBe([], $scenario);
            }
        }
    }

    $detailPath = ViewFailedJob::getUrl(['job' => $failedJob->uuid], isAbsolute: false);

    foreach ([QUEUE_DESKTOP, QUEUE_MOBILE] as [$width, $height]) {
        $visit = visit($detailPath);
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertSee($text('detail.diagnosis.what'))
            ->assertSee('app/Modules/Admin/Jobs/RunDatabaseBackup.php:42')
            ->assertSee($text('detail.data_heading'))
            ->assertSee($text('detail.full_trace'))
            ->assertNoJavaScriptErrors();

        /** @var list<string> $groupIconColors */
        $groupIconColors = $page->script(QUEUE_DATA_GROUP_ICON_COLORS);

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "failed job detail at {$width}px")
            ->and($groupIconColors)->toHaveCount(3)
            ->and(array_unique($groupIconColors))->toHaveCount(3, 'each group of the job data has its own color');

        if ([$width, $height] === QUEUE_DESKTOP) {
            expect($page->script(LayoutScripts::textsOutOfView([
                $text('detail.diagnosis.what'),
                $text('detail.diagnosis.where'),
                $text('detail.diagnosis.next'),
                $text('retry.action'),
                $text('forget.action'),
            ])))->toBe([], 'failed job detail');
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
