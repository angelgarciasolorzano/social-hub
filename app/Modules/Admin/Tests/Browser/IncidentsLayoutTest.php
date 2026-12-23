<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

const INCIDENTS_DESKTOP = [1400, 900];
const INCIDENTS_MOBILE = [375, 812];
const INCIDENTS_LONG_MESSAGE = 'SQLSTATE[HY000] [2002] Connection refused (Connection: redis, Host: 127.0.0.1, Port: 6379, Database: social-hub)';

/**
 * Whether the notice of a problem still there after someone resolved it is painted, so the theme's build has its class.
 */
const INCIDENTS_STILL_FAILING_IS_PAINTED = '(() => { const notice = document.querySelector("[data-incident-still-failing]"); return notice !== null && getComputedStyle(notice).backgroundColor !== "rgba(0, 0, 0, 0)"; })()';

/**
 * How many entries the incident's timeline draws.
 */
const INCIDENTS_TIMELINE_ENTRIES = 'document.querySelectorAll("[data-incident-timeline] > li").length';

/**
 * An incident of the given health check with its opening event, a quarter of an hour after its problem started.
 */
function incidentWithOpening(string $checkName, string $message = INCIDENTS_LONG_MESSAGE): MonitoringIncident
{
    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::HealthCheck, $checkName)
        ->createOne(['opened_at' => now()->subHour(), 'message' => $message]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['message' => $message, 'created_at' => now()->subMinutes(45)]);

    return $monitoringIncident;
}

it('fits the incidents inbox and the detail of each status on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $reviewer = createUserNamed('Ana López');
    $openIncident = incidentWithOpening('Redis');
    $reviewedIncident = incidentWithOpening('Queue');
    $reviewedIncident->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()->subMinutes(20), 'acknowledged_by_user_id' => $reviewer->id])->save();
    $resolvedIncident = incidentWithOpening('Horizon');
    $resolvedIncident->forceFill(['status' => 'resolved', 'resolved_at' => now()->subMinutes(5), 'resolved_by_user_id' => $reviewer->id])->save();

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/incidents.'.$key);
    $tabs = [
        'waiting' => [$text('inbox.tabs.waiting'), 'Redis'],
        'reviewing' => [$text('inbox.tabs.reviewing'), 'Ana López'],
        'resolved' => [$text('inbox.tabs.resolved'), $text('inbox.outcomes.still_failing')],
    ];
    $details = [
        'open' => [$openIncident, $text('statuses.open'), false],
        'under review' => [$reviewedIncident, $text('statuses.acknowledged'), false],
        'resolved' => [$resolvedIncident, $text('statuses.resolved'), true],
    ];

    foreach ([INCIDENTS_DESKTOP, INCIDENTS_MOBILE] as [$width, $height]) {
        foreach ($tabs as $tab => [$tabLabel, $shownText]) {
            $visit = visit(MonitoringIncidentResource::getUrl(parameters: ['tab' => $tab], isAbsolute: false));
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($tabLabel)
                ->assertSee($shownText)
                ->assertNoJavaScriptErrors();

            expect($page->script('document.documentElement.classList.contains("dark")'))->toBe($isDark)
                ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "{$tab} tab at {$width}px");

            if ([$width, $height] === INCIDENTS_DESKTOP) {
                expect($page->script(LayoutScripts::TABLE_OVERFLOW))->toBeLessThanOrEqual(0, "{$tab} tab");
            }
        }

        foreach ($details as $state => [$monitoringIncident, $statusLabel, $isStillFailing]) {
            $visit = visit(MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident->id], isAbsolute: false));
            $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
                ->assertSee($statusLabel)
                ->assertSee($text('timeline.heading'))
                ->assertSee($text('timeline.events.started'))
                ->assertNoJavaScriptErrors();

            expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "{$state} detail at {$width}px")
                ->and($page->script(INCIDENTS_TIMELINE_ENTRIES))->toBeGreaterThanOrEqual(2, "{$state} timeline")
                ->and($page->script(INCIDENTS_STILL_FAILING_IS_PAINTED))->toBe($isStillFailing, "{$state} still failing notice");

            if ([$width, $height] === INCIDENTS_DESKTOP) {
                expect($page->script(LayoutScripts::textsOutOfView([
                    $statusLabel,
                    $text('detail.header.facts.started'),
                    $text('timeline.events.started'),
                ])))->toBe([], "{$state} detail");
            }
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
