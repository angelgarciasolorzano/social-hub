<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

const SYSTEM_INFO_DESKTOP = [1400, 900];
const SYSTEM_INFO_MOBILE = [375, 812];
const SYSTEM_INFO_LONG_DRIVER = 'a-custom-mail-transport-with-a-very-long-name-that-must-wrap';

/**
 * The boxes of the services and of the technical sheet whose content is wider than the box.
 */
const SYSTEM_INFO_OVERFLOWING_BOXES = '[...document.querySelectorAll("[data-system-service], [data-system-group]")].filter((box) => box.scrollWidth > box.clientWidth).map((box) => box.dataset.systemService ?? box.dataset.systemGroup)';

/**
 * Whether the services come above the technical sheet.
 */
const SYSTEM_INFO_SERVICES_FIRST = 'document.querySelector("[data-system-services]").getBoundingClientRect().bottom <= document.querySelector("[data-system-sheet]").getBoundingClientRect().top';

/**
 * Whether the two service cards sit side by side, on the same line.
 */
const SYSTEM_INFO_SERVICES_SIDE_BY_SIDE = '(() => { const [first, second] = document.querySelectorAll("[data-system-service]"); return first.getBoundingClientRect().top === second.getBoundingClientRect().top; })()';

/**
 * Whether the card of the failing service has a background, so the theme's build has its class.
 */
const SYSTEM_INFO_FAILING_CARD_IS_PAINTED = 'getComputedStyle(document.querySelector("[data-system-service=horizon]")).backgroundColor !== "rgba(0, 0, 0, 0)"';

/**
 * The environment stays `testing`: Filament only accepts the page's Livewire requests there, so the production hint
 * and the local mark are covered by `SystemInfoTest`.
 */
it('fits the services and the technical sheet on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    config(['mail.default' => 'notices', 'mail.mailers.notices.transport' => SYSTEM_INFO_LONG_DRIVER]);

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/system-info.'.$key);
    /** @var array<string, array{string, bool}> $scenarios Horizon's status, failing */
    $scenarios = [
        'all working' => ['ok', false],
        'a service down' => ['failed', true],
    ];

    foreach ($scenarios as $scenario => [$horizonStatus, $isFailing]) {
        $checkedAt = now()->subMinutes($isFailing ? 1 : 5)->toDateTimeString();
        storeHealthHistoryRun('Reverb', 'ok', [], $checkedAt);
        storeHealthHistoryRun('Horizon', $horizonStatus, [], $checkedAt, $isFailing ? 'Horizon is not running.' : '');

        foreach ([SYSTEM_INFO_DESKTOP, SYSTEM_INFO_MOBILE] as [$width, $height]) {
            $visit = visit('/admin/system-info');
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($text('services.descriptions.reverb'))
                ->assertSee($text('sheet.heading'))
                ->assertSee(SYSTEM_INFO_LONG_DRIVER)
                ->assertNoJavaScriptErrors();

            $label = "{$scenario} at {$width}px";

            expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
                ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, $label)
                ->and($page->script(SYSTEM_INFO_OVERFLOWING_BOXES))->toBe([], $label)
                ->and($page->script(SYSTEM_INFO_SERVICES_FIRST))->toBeTrue($label)
                ->and($page->script(SYSTEM_INFO_SERVICES_SIDE_BY_SIDE))->toBe([$width, $height] === SYSTEM_INFO_DESKTOP, $label);

            if ($isFailing) {
                expect($page->script(SYSTEM_INFO_FAILING_CARD_IS_PAINTED))->toBeTrue($label);
                $page->assertSee(translatedTextIn($preferredLocale, 'admin/health.messages.horizon_is_not_running'));
            }

            if ([$width, $height] === SYSTEM_INFO_DESKTOP) {
                expect($page->script(LayoutScripts::textsOutOfView([
                    $text('services.descriptions.reverb'),
                    $text('services.descriptions.horizon'),
                ])))->toBe([], $label);
            }
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
