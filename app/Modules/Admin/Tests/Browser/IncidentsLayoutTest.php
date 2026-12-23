<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\LayoutScripts;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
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
 * The kinds of the timeline entries the active filter leaves visible.
 */
const INCIDENTS_VISIBLE_ENTRY_KINDS = 'Array.from(document.querySelectorAll("[data-incident-timeline-entry]")).filter((entry) => entry.offsetParent !== null).map((entry) => entry.dataset.incidentTimelineEntry)';

/**
 * Whether the grid of the header's facts sits to the right of the status, as on a desktop, or under it, as on a phone.
 */
const INCIDENTS_FACTS_BESIDE_STATUS = '(() => { const header = document.querySelector("[data-incident-header]"); const facts = header.querySelector("[data-incident-facts]"); const status = header.querySelector(".fi-badge"); return facts.getBoundingClientRect().left > status.getBoundingClientRect().right; })()';

/**
 * How many pictures of people on the page did not load, or are broken.
 */
const INCIDENTS_BROKEN_PICTURES = 'Array.from(document.querySelectorAll("[data-incident-person] img")).filter((picture) => ! picture.complete || picture.naturalWidth === 0).length';

/**
 * Whether the people of the header's strip sit one under the other, as on a phone, instead of side by side.
 */
const INCIDENTS_HEADER_PEOPLE_STACKED = '(() => { const people = Array.from(document.querySelectorAll("[data-incident-header-person]")).map((person) => person.getBoundingClientRect()); return people.length > 1 && people[1].top >= people[0].bottom; })()';

/**
 * Pick a filter of the timeline once Alpine started it, and wait until the filter says it is pressed and the entries
 * of the other kinds are hidden, which Alpine does a moment after the click.
 */
function incidentsFilterTimeline(AwaitableWebpage|Webpage $webpage, string $kind): void
{
    $filter = '[data-incident-timeline-filter="'.$kind.'"]';

    for ($attempt = 0; $attempt < 20 && $webpage->script('document.querySelector("[data-incident-timeline-card]")._x_dataStack === undefined') === true; $attempt++) {
        $webpage->wait(0.1);
    }

    $webpage->click($filter);

    $othersAreShown = 'Array.from(document.querySelectorAll("[data-incident-timeline-entry]:not([data-incident-timeline-entry=\\"'.$kind.'\\"])")).some((entry) => getComputedStyle(entry).display !== "none")';

    for ($attempt = 0; $attempt < 20 && ($webpage->attribute($filter, 'aria-pressed') !== 'true' || $webpage->script($othersAreShown) === true); $attempt++) {
        $webpage->wait(0.1);
    }
}

/**
 * How many pixels the given block is wider than the space it has, so a long text that does not break shows up.
 */
function incidentsBlockOverflow(string $selector): string
{
    return '(() => { const block = document.querySelector('.json_encode($selector).'); return block === null ? null : block.scrollWidth - block.clientWidth; })()';
}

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
                    $text('detail.context.heading.health_check'),
                ])))->toBe([], "{$state} detail");
            }
        }
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);

it('fits the summary, the repeats, the header, the context, the phases, the filters and a long note on a desktop and a phone', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    config()->set('health.notifications.enabled', true);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $monitoringIncident = incidentWithOpening('Redis');
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->resolved()->count(2)->create(['opened_at' => now()->subDays(2), 'active_key' => null]);
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne(['created_at' => now()->subMinutes(44)]);
    MonitoringFactories::event()->for($monitoringIncident)->note($user, str_repeat('restarted-redis-', 62).'done')->createOne(['created_at' => now()->subMinutes(10)]);
    $removedTargetIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'reports:rebuild-every-monthly-summary-for-each-region-and-team')
        ->createOne(['opened_at' => now()->subHour()]);

    $text = static fn (string $key): string => translatedTextIn($preferredLocale, 'admin/incidents.'.$key);

    foreach ([INCIDENTS_DESKTOP, INCIDENTS_MOBILE] as [$width, $height]) {
        $isDesktop = [$width, $height] === INCIDENTS_DESKTOP;

        $visit = visit(MonitoringIncidentResource::getUrl(parameters: ['tab' => 'waiting'], isAbsolute: false));
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertPresent('[data-summary]')
            ->assertPresent('[data-repeats]')
            ->assertNoJavaScriptErrors();

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "inbox at {$width}px");

        $visit = visit(MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident->id], isAbsolute: false));
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertSee($text('detail.header.facts.notices'))
            ->assertSee($text('timeline.phases.pending'))
            ->assertPresent('[data-incident-context] [data-incident-runs]')
            ->assertNoJavaScriptErrors();

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "detail at {$width}px")
            ->and($page->script(INCIDENTS_FACTS_BESIDE_STATUS))->toBe($isDesktop, "header columns at {$width}px")
            ->and($page->script('document.querySelectorAll("[data-incident-phase]").length'))->toBe(4)
            ->and($page->script(incidentsBlockOverflow('[data-incident-timeline-entry="note"]')))->toBeLessThanOrEqual(0, "long note at {$width}px")
            ->and($page->script(INCIDENTS_VISIBLE_ENTRY_KINDS))->toBe(['change', 'change', 'notice', 'note']);

        incidentsFilterTimeline($page, 'note');

        expect($page->script(INCIDENTS_VISIBLE_ENTRY_KINDS))->toBe(['note'], "notes filter at {$width}px");

        incidentsFilterTimeline($page, 'notice');

        expect($page->script(INCIDENTS_VISIBLE_ENTRY_KINDS))->toBe(['notice'], "notices filter at {$width}px");

        $visit = visit(MonitoringIncidentResource::getUrl('view', ['record' => $removedTargetIncident->id], isAbsolute: false));
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertPresent('[data-target-removed]')
            ->assertNoJavaScriptErrors();

        expect($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "removed target at {$width}px")
            ->and($page->script(incidentsBlockOverflow('[data-incident-context]')))->toBeLessThanOrEqual(0, "removed target context at {$width}px")
            ->and($page->script(incidentsBlockOverflow('[data-incident-header]')))->toBeLessThanOrEqual(0, "removed target header at {$width}px");
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);

it('fits the pictures and the long names of the people in the inbox, the header, the timeline and the team activity', function (PreferredLocale $preferredLocale, bool $isDark): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader);
    $user->saveAppAuthenticationSecret('filament-test-secret');
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    $reviewer = createUserNamed('María Fernanda de los Ángeles Villalobos-Castellanos Hernández');
    $monitoringIncident = incidentWithOpening('Queue');
    $monitoringIncident->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()->subMinutes(20), 'acknowledged_by_user_id' => $reviewer->id])->save();
    $resolvedIncident = incidentWithOpening('Redis');
    $resolvedIncident->forceFill([
        'status' => 'resolved',
        'active_key' => null,
        'acknowledged_at' => now()->subMinutes(30),
        'acknowledged_by_user_id' => $reviewer->id,
        'resolved_at' => now()->subMinutes(5),
        'resolved_by_user_id' => $reviewer->id,
    ])->save();
    MonitoringFactories::event()->for($resolvedIncident)->createOne(['type' => MonitoringIncidentEventType::Acknowledged, 'user_id' => $reviewer->id, 'message' => null, 'created_at' => now()->subMinutes(30)]);
    MonitoringFactories::event()->for($resolvedIncident)->note($reviewer, 'Restarted Redis.')->createOne(['created_at' => now()->subMinutes(10)]);

    foreach ([INCIDENTS_DESKTOP, INCIDENTS_MOBILE] as [$width, $height]) {
        $isDesktop = [$width, $height] === INCIDENTS_DESKTOP;

        $visit = visit(MonitoringIncidentResource::getUrl(parameters: ['tab' => 'reviewing'], isAbsolute: false));
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertSee('Villalobos-Castellanos')
            ->assertPresent('[data-incident-person] a')
            ->assertNoJavaScriptErrors();

        expect($page->script(INCIDENTS_BROKEN_PICTURES))->toBe(0, "inbox pictures at {$width}px")
            ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "inbox at {$width}px");

        if ($isDesktop) {
            expect($page->script(LayoutScripts::TABLE_OVERFLOW))->toBeLessThanOrEqual(0, 'inbox table');
        }

        $visit = visit(MonitoringIncidentResource::getUrl('view', ['record' => $resolvedIncident->id], isAbsolute: false));
        $page = ($isDark ? $visit->inDarkMode() : $visit->inLightMode())->resize($width, $height)
            ->assertPresent('[data-incident-header-person="reviewed"]')
            ->assertPresent('[data-incident-header-person="resolved"]')
            ->assertPresent('[data-incident-summary-person="resolved"]')
            ->assertPresent('[data-incident-timeline-entry="note"] [data-incident-person] a')
            ->assertNoJavaScriptErrors();

        expect($page->script(INCIDENTS_BROKEN_PICTURES))->toBe(0, "detail pictures at {$width}px")
            ->and($page->script('document.querySelectorAll("[data-incident-person]").length'))->toBeGreaterThanOrEqual(6)
            ->and($page->script(LayoutScripts::PAGE_OVERFLOW))->toBeLessThanOrEqual(0, "detail at {$width}px")
            ->and($page->script(incidentsBlockOverflow('[data-incident-header-people]')))->toBeLessThanOrEqual(0, "header people at {$width}px")
            ->and($page->script(incidentsBlockOverflow('[data-incident-summary="activity"]')))->toBeLessThanOrEqual(0, "team activity at {$width}px")
            ->and($page->script(incidentsBlockOverflow('[data-incident-timeline-entry="note"]')))->toBeLessThanOrEqual(0, "note at {$width}px")
            ->and($page->script(INCIDENTS_HEADER_PEOPLE_STACKED))->toBe(! $isDesktop, "header people stacked at {$width}px");
    }
})->with(PreferredLocale::cases())->with(['light' => false, 'dark' => true]);
