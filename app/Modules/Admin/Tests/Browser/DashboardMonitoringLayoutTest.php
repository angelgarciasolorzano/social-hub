<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

const DASHBOARD_MONITORING_DESKTOP = [1400, 900];
const DASHBOARD_MONITORING_MOBILE = [375, 812];
const DASHBOARD_MONITORING_LONG_TASK = 'monitoring:a-scheduled-task-with-a-very-long-name-that-must-be-cut';

/**
 * The elements of the two monitoring blocks that stick out of their block on either side.
 */
const DASHBOARD_MONITORING_OVERFLOWING = '[...document.querySelectorAll("[data-needs-attention-incidents] *, [data-system-health-overall] *, [data-system-health-uptime] *, [data-system-health-hourly] *")].filter((element) => { const block = element.closest(".fi-section").getBoundingClientRect(); const box = element.getBoundingClientRect(); return box.width > 0 && (box.left < block.left - 0.5 || box.right > block.right + 0.5); }).map((element) => element.tagName + " " + element.className)';

/**
 * The height of each incident line of the needs attention block.
 */
const DASHBOARD_MONITORING_INCIDENT_HEIGHTS = '[...document.querySelectorAll("[data-needs-attention-incident]")].map((incident) => Math.round(incident.getBoundingClientRect().height))';

/**
 * Whether the long name of the task is cut inside its line instead of pushing the time out.
 */
const DASHBOARD_MONITORING_LONG_NAME_IS_CUT = '(() => { const link = [...document.querySelectorAll("[data-needs-attention-incident] a")].find((element) => element.textContent.trim().startsWith("monitoring:")); return link !== undefined && link.scrollWidth > link.clientWidth && link.getBoundingClientRect().right <= link.closest("li").lastElementChild.getBoundingClientRect().left; })()';

/**
 * The tones of the hourly bars, and whether each one has a color of its own, so the theme's build has its classes.
 */
const DASHBOARD_MONITORING_BAR_TONES = '[...document.querySelectorAll("[data-system-health-bar]")].map((bar) => bar.dataset.systemHealthBar + (getComputedStyle(bar).backgroundColor === "rgba(0, 0, 0, 0)" ? " unpainted" : ""))';

/**
 * Whether the two boxes of the system health block sit side by side.
 */
const DASHBOARD_MONITORING_BOXES_SIDE_BY_SIDE = 'document.querySelector("[data-system-health-uptime]").getBoundingClientRect().top === document.querySelector("[data-system-health-hourly]").getBoundingClientRect().top';

/**
 * Five open incidents, one of them about a task with a long name, and 24 hours of health check runs with a failing
 * hour two hours ago, so the needs attention block shows three lines and 'and 2 more' and the system health block has
 * green, red and gray bars.
 */
function storeDashboardMonitoringState(): void
{
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(['opened_at' => now()->subHours(2)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne(['opened_at' => now()->subMinutes(45)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, DASHBOARD_MONITORING_LONG_TASK)->createOne(['severity' => MonitoringSeverity::Warning, 'opened_at' => now()->subMinutes(20)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'backup:run')->createOne(['severity' => MonitoringSeverity::Warning, 'opened_at' => now()->subHours(5)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'backup:clean')->createOne(['severity' => MonitoringSeverity::Warning, 'opened_at' => now()->subHours(6)]);

    foreach (range(22, 1) as $hoursAgo) {
        foreach (['Database', 'Redis'] as $check) {
            $status = $hoursAgo === 2 && $check === 'Redis' ? 'failed' : 'ok';
            storeHealthHistoryRun($check, $status, [], now()->subHours($hoursAgo)->toDateTimeString());
        }
    }
}

it('keeps the incidents short and the system health whole on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    storeDashboardMonitoringState();

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/dashboard.'.$key);

    foreach ([DASHBOARD_MONITORING_DESKTOP, DASHBOARD_MONITORING_MOBILE] as [$width, $height]) {
        $label = "{$width}px";
        $visit = visit('/admin');
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertSee(trans_choice('admin/dashboard.needs_attention.incidents.more', 2, ['count' => 2], $preferredLocale->value))
            ->assertSee($text('system_health.uptime'))
            ->assertSee($text('system_health.hourly'))
            ->assertSee($text('system_health.overall.ok'))
            ->assertNoJavaScriptErrors();

        /** @var list<string> $barTones */
        $barTones = $page->script(DASHBOARD_MONITORING_BAR_TONES);

        expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
            ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, $label)
            ->and($page->script(DASHBOARD_MONITORING_OVERFLOWING))->toBe([], $label)
            ->and($page->script(DASHBOARD_MONITORING_INCIDENT_HEIGHTS))->toHaveCount(3)->each->toBeLessThanOrEqual(28)
            ->and($page->script(DASHBOARD_MONITORING_LONG_NAME_IS_CUT))->toBe([$width, $height] === DASHBOARD_MONITORING_MOBILE, $label)
            ->and($barTones)->toHaveCount(24)
            ->and(array_values(array_unique($barTones)))->toEqualCanonicalizing(['success', 'danger', 'gray'], $label)
            ->and($page->script(DASHBOARD_MONITORING_BOXES_SIDE_BY_SIDE))->toBe([$width, $height] === DASHBOARD_MONITORING_DESKTOP, $label);
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
