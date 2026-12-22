<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Str;
use Tests\TestCase;

const HEALTH_DESKTOP = [1400, 900];
const HEALTH_MOBILE = [375, 812];
const HEALTH_DISK_MESSAGE = 'The disk is almost full (95% used).';

/**
 * How many pixels the widest row of hourly marks of the Health page scrolls sideways, or null without one.
 */
const HEALTH_HOURS_OVERFLOW = '(() => { const rows = [...document.querySelectorAll("[data-hours-check] ol")]; return rows.length === 0 ? null : Math.max(...rows.map((row) => row.scrollWidth - row.clientWidth)); })()';

/**
 * Store a day of hourly runs of the disk, the table sizes and Redis, the latest one a single batch in which the
 * disk fails. Horizon never ran.
 */
function storeHealthLayoutHistory(): void
{
    foreach (range(24, 1) as $hoursAgo) {
        $createdAt = now()->subHours($hoursAgo)->toDateTimeString();
        $isLatest = $hoursAgo === 1;

        $healthCheckResultHistoryItems = [
            storeHealthHistoryRun('UsedDiskSpace', $isLatest ? 'failed' : 'ok', ['disk_space_used_percentage' => $isLatest ? 95 : 60 + $hoursAgo % 5], $createdAt, $isLatest ? HEALTH_DISK_MESSAGE : ''),
            storeHealthHistoryRun('DatabaseTableSize', 'ok', [
                'activity_log' => ['name' => 'activity_log', 'actualSize' => 300 - $hoursAgo, 'maxSize' => 500],
                'health_check_result_history_items' => ['name' => 'health_check_result_history_items', 'actualSize' => 70, 'maxSize' => 100],
            ], $createdAt),
            storeHealthHistoryRun('Redis', 'ok', [], $createdAt),
        ];

        $batch = (string) Str::uuid();

        foreach ($healthCheckResultHistoryItems as $healthCheckResultHistoryItem) {
            $healthCheckResultHistoryItem->forceFill(['batch' => $batch])->save();
        }
    }
}

/**
 * Store 12 status periods of the queue in the last 12 hours, alternating healthy and failing, each failure with its
 * own message so none join.
 */
function storeHealthLayoutStatusChanges(): void
{
    foreach (range(12, 1) as $hoursAgo) {
        $isFailure = $hoursAgo % 2 === 1;

        storeHealthHistoryRun('Queue', $isFailure ? 'failed' : 'ok', [], now()->subHours($hoursAgo)->toDateTimeString(), $isFailure ? 'Queue failure '.chr(64 + $hoursAgo) : '');
    }
}

it('fits the Health pages on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    storeHealthLayoutHistory();

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/health.'.$key);
    $diskMessage = str_replace(':percentage', '95', $text('message_patterns.disk_almost_full'));
    $pages = [
        '/admin/health-check-results' => $text('board.needs_attention'),
        '/admin/health/UsedDiskSpace' => $text('detail.problem.failed'),
        '/admin/health/DatabaseTableSize' => $text('detail.gauges.heading'),
        '/admin/health/Redis' => $text('detail.availability.heading'),
        '/admin/health/Horizon' => $text('detail.empty'),
    ];

    foreach ([HEALTH_DESKTOP, HEALTH_MOBILE] as [$width, $height]) {
        foreach ($pages as $path => $shownText) {
            $visit = visit($path);
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($shownText)
                ->assertNoJavaScriptErrors();

            expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
                ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "{$path} at {$width}px");

            if ($path === '/admin/health-check-results') {
                expect($page->script(HEALTH_HOURS_OVERFLOW))->toBeLessThanOrEqual(0, "hourly marks at {$width}px");
            }

            if ([$width, $height] !== HEALTH_DESKTOP) {
                continue;
            }

            $textsInView = match ($path) {
                '/admin/health-check-results' => [
                    $text('board.summary.view_problem'),
                    $text('board.summary.uptime'),
                    $text('board.summary.closest_measurement'),
                    $text('board.summary.open_incidents'),
                ],
                '/admin/health/UsedDiskSpace' => [$text('statuses.failed'), $text('detail.problem.failed'), $diskMessage, $text('detail.actions.run_checks')],
                default => [],
            };

            expect($page->script(LayoutScripts::textsOutOfView($textsInView)))->toBe([], $path);
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);

it('keeps the status changes of a check in place on a desktop and a phone while showing more and filtering', function (PreferredLocale $preferredLocale): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    storeHealthLayoutStatusChanges();

    $showMore = trans_choice('admin/health.detail.timeline.show_more', 7, ['count' => 7], $preferredLocale->value);
    $onlyProblems = translatedTextIn($preferredLocale, 'admin/health.detail.timeline.filters.problems');

    foreach ([HEALTH_DESKTOP, HEALTH_MOBILE] as [$width, $height]) {
        $page = visit('/admin/health/Queue')->resize($width, $height)
            ->assertSee($showMore)
            ->click($showMore)
            ->assertDontSee($showMore)
            ->assertNoJavaScriptErrors();

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "show more at {$width}px");

        $page->click($onlyProblems)->assertNoJavaScriptErrors();

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "only problems at {$width}px");
    }
})->with(PreferredLocale::cases());
