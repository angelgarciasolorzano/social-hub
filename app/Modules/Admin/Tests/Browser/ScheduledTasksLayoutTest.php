<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\Artisan;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

const SCHEDULED_TASKS_DESKTOP = [1400, 900];
const SCHEDULED_TASKS_MOBILE = [375, 812];
const SCHEDULED_TASKS_FAILURE_MESSAGE = 'SQLSTATE[HY000] [2002] Connection refused (Connection: redis, Host: 127.0.0.1, Port: 6379)';

/** How many pixels the page scrolls sideways. */
const PAGE_OVERFLOW_SCRIPT = 'document.documentElement.scrollWidth - window.innerWidth';

/** How many pixels the table of tasks scrolls sideways, or null without a table. */
const TABLE_OVERFLOW_SCRIPT = '(() => { const table = document.querySelector("main .fi-ta-content-ctn"); return table === null ? null : table.scrollWidth - table.clientWidth; })()';

/**
 * The texts, out of the given ones, that are not whole on the screen without scrolling.
 *
 * @param  list<string>  $texts
 */
function textsOutOfViewScript(array $texts): string
{
    return '(() => '.json_encode($texts, JSON_THROW_ON_ERROR).'.filter((text) => ! [...document.querySelectorAll("main *")].some((element) => {'
        .' const box = element.getBoundingClientRect();'
        .' return element.textContent.trim() === text && box.height > 0 && box.top >= 0 && box.bottom <= window.innerHeight; })))()';
}

/**
 * Register the application's scheduled tasks, the Horizon metrics one failed a minute ago.
 */
function failedScheduledTask(): MonitoredScheduledTask
{
    Artisan::call('schedule-monitor:sync', ['--no-interaction' => true]);

    $monitoredScheduledTask = MonitoredScheduledTask::query()->where('name', 'horizon:snapshot')->firstOrFail();
    $monitoredScheduledTask->forceFill([
        'created_at' => now()->subMonth(),
        'last_started_at' => now()->subMinute(),
        'last_failed_at' => now()->subMinute(),
    ])->save();

    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FAILED,
        'meta' => ['failure_message' => SCHEDULED_TASKS_FAILURE_MESSAGE],
        'created_at' => now()->subMinute(),
    ])->save();

    return $monitoredScheduledTask;
}

it('fits the scheduled tasks pages on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $detailPath = '/admin/scheduled-tasks/'.failedScheduledTask()->id;
    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/scheduled-tasks.'.$key);

    foreach ([SCHEDULED_TASKS_DESKTOP, SCHEDULED_TASKS_MOBILE] as [$width, $height]) {
        foreach (['/admin/scheduled-tasks' => $text('statuses.failed'), $detailPath => $text('detail.problem.failed')] as $path => $shownText) {
            $visit = visit($path);
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($shownText)
                ->assertNoJavaScriptErrors();

            expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
                ->and($page->script(PAGE_OVERFLOW_SCRIPT))->toBeLessThanOrEqual(0, "{$path} at {$width}px");

            if ([$width, $height] !== SCHEDULED_TASKS_DESKTOP) {
                continue;
            }

            if ($path === $detailPath) {
                expect($page->script(textsOutOfViewScript([
                    $text('statuses.failed'),
                    $text('detail.problem.failed'),
                    SCHEDULED_TASKS_FAILURE_MESSAGE,
                    $text('run_now.action'),
                ])))->toBe([]);
            } else {
                expect($page->script(TABLE_OVERFLOW_SCRIPT))->toBe(0);
            }
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
