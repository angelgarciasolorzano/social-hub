<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

const REPORTS_DESKTOP = [1400, 900];
const REPORTS_MOBILE = [375, 812];

/**
 * The reports whose document is wider than its row.
 */
const REPORTS_OVERFLOWING_DOCUMENTS = '[...document.querySelectorAll("[data-report-document]")].filter((document) => document.scrollWidth > document.clientWidth).length';

/**
 * Whether the actions of the first report sit below its text, as on a phone, instead of beside it.
 */
const REPORTS_ACTIONS_BELOW_TEXT = '(() => { const document_ = document.querySelector("[data-report-document]"); const action = document_.closest(".fi-ta-record").querySelector(".fi-ta-actions"); return action.getBoundingClientRect().top >= document_.getBoundingClientRect().bottom; })()';

/**
 * Whether the notice of the failed report has a color, so the theme's build has its class.
 */
const REPORTS_FAILED_NOTICE_IS_PAINTED = '[...document.querySelectorAll("[data-report-notice]")].some((notice) => getComputedStyle(notice).color !== getComputedStyle(notice.previousElementSibling).color)';

/**
 * How much wider than the window of the form its content is.
 */
const REPORTS_FORM_OVERFLOW = '(() => { const window_ = document.querySelector(".fi-modal-window"); return window_ === null ? null : window_.scrollWidth - window_.clientWidth; })()';

/**
 * Whether the form shows the field of the check or task.
 */
const REPORTS_FORM_ASKS_FOR_TARGET = 'document.querySelector(".fi-modal-window [id$=\'target_key\']") !== null';

/**
 * Chooses the health check report in the form, as a click on its option does.
 */
const REPORTS_CHOOSE_HEALTH_CHECK = 'document.querySelector(".fi-modal-window input[type=radio][value=health_check]").click()';

it('shows the reports as documents and the form with what each type includes', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    MonitoringFactories::report()->failed()->createOne(['type' => MonitoringReportType::ScheduledTask, 'target_key' => 'horizon:snapshot', 'created_at' => now()->subDays(5)]);
    MonitoringFactories::report()->ready()->createOne(['type' => MonitoringReportType::HealthCheck, 'target_key' => 'Redis', 'period_days' => 7, 'created_at' => now()->subHours(2)]);
    MonitoringFactories::report()->createOne(['requested_by_user_id' => $user->id]);

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/reports.'.$key);
    $typeDescriptions = array_map(
        static fn (MonitoringReportType $monitoringReportType): string => $text('type_descriptions.'.$monitoringReportType->value),
        MonitoringReportType::cases(),
    );

    foreach ([REPORTS_DESKTOP, REPORTS_MOBILE] as [$width, $height]) {
        $label = "{$width}px";
        $visit = visit('/admin/monitoring-reports');
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertSee(trans_choice('admin/reports.list.count', 3, ['count' => 3], $preferredLocale->value))
            ->assertSee($text('list.refreshing'))
            ->assertSee($text('list.pending_notice'))
            ->assertSee($text('list.failed_notice'))
            ->assertNoJavaScriptErrors();

        expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
            ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, $label)
            ->and($page->script(LayoutScripts::TABLE_OVERFLOW))->toBeLessThanOrEqual(0, $label)
            ->and($page->script(REPORTS_OVERFLOWING_DOCUMENTS))->toBe(0, $label)
            ->and($page->script(REPORTS_FAILED_NOTICE_IS_PAINTED))->toBeTrue($label)
            ->and($page->script(REPORTS_ACTIONS_BELOW_TEXT))->toBe([$width, $height] === REPORTS_MOBILE, $label);

        $page->click($text('request.new_action'))
            ->assertNoJavaScriptErrors();

        foreach ($typeDescriptions as $typeDescription) {
            $page->assertSee($typeDescription);
        }

        expect($page->script(LayoutScripts::textsOutOfView($typeDescriptions)))->toBe([], "form at {$label}")
            ->and($page->script(REPORTS_FORM_OVERFLOW))
            ->toBeLessThanOrEqual(0, "form at {$label}")
            ->and($page->script(REPORTS_FORM_ASKS_FOR_TARGET))
            ->toBeFalse("form at {$label}");

        $page->script(REPORTS_CHOOSE_HEALTH_CHECK);
        $page->wait(1)->assertNoJavaScriptErrors();

        expect($page->script(REPORTS_FORM_ASKS_FOR_TARGET))->toBeTrue("form for a check at {$label}")
            ->and($page->script(REPORTS_FORM_OVERFLOW))->toBeLessThanOrEqual(0, "form for a check at {$label}");
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
