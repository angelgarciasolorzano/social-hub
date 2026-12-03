<?php

declare(strict_types=1);

use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use Carbon\CarbonImmutable;

/**
 * The announcement factory, typed for static analysis.
 */
function slotOverlapAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

/**
 * The ids of the announcements of the given presentation that compete with the given schedule.
 *
 * @return list<int>
 */
function overlappingSlotIds(AnnouncementDisplay $announcementDisplay, string $startsAt, ?string $endsAt, ?int $exceptId = null): array
{
    return array_values(Announcement::query()
        ->overlappingInSlot($announcementDisplay, CarbonImmutable::parse($startsAt), $endsAt === null ? null : CarbonImmutable::parse($endsAt), $exceptId)
        ->orderBy('id')
        ->get()
        ->map(fn (Announcement $announcement): int => $announcement->id)
        ->all());
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-28 12:00:00'));
});

it('finds an announcement of the same single-slot presentation whose schedule crosses the given one', function (AnnouncementDisplay $announcementDisplay): void {
    $announcement = slotOverlapAnnouncementFactory()->createOne([
        'display' => $announcementDisplay,
        'starts_at' => '2026-10-28 10:00:00',
        'ends_at' => '2026-10-30 10:00:00',
    ]);

    expect(overlappingSlotIds($announcementDisplay, '2026-10-29 10:00:00', '2026-11-02 10:00:00'))->toBe([$announcement->id]);
})->with([
    'corner card' => AnnouncementDisplay::Card,
    'feed card' => AnnouncementDisplay::Feed,
    'dialog' => AnnouncementDisplay::Dialog,
    'guest banner' => AnnouncementDisplay::Banner,
]);

it('ignores another presentation, even one that also shows a single announcement', function (): void {
    slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);
    slotOverlapAnnouncementFactory()->asDialog()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);

    expect(overlappingSlotIds(AnnouncementDisplay::Feed, '2026-10-29 10:00:00', null))->toBeEmpty();
});

it('never finds overlaps in the notice stack, which shows several announcements at once', function (): void {
    slotOverlapAnnouncementFactory()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);

    expect(overlappingSlotIds(AnnouncementDisplay::Toast, '2026-10-29 10:00:00', null))->toBeEmpty();
});

it('counts announcements in review and leaves out drafts and rejected ones', function (): void {
    $announcement = slotOverlapAnnouncementFactory()->asDialog()->withStatus(AnnouncementStatus::InReview)
        ->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);
    slotOverlapAnnouncementFactory()->asDialog()->withStatus(AnnouncementStatus::Draft)
        ->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);
    slotOverlapAnnouncementFactory()->asDialog()->withStatus(AnnouncementStatus::Rejected)
        ->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);

    expect(overlappingSlotIds(AnnouncementDisplay::Dialog, '2026-10-29 10:00:00', null))->toBe([$announcement->id]);
});

it('ignores an announcement that ends before the given schedule starts or starts after it ends', function (): void {
    slotOverlapAnnouncementFactory()->asBanner()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => '2026-10-29 10:00:00']);
    slotOverlapAnnouncementFactory()->asBanner()->createOne(['starts_at' => '2026-11-05 10:00:00', 'ends_at' => '2026-11-06 10:00:00']);

    expect(overlappingSlotIds(AnnouncementDisplay::Banner, '2026-10-30 10:00:00', '2026-11-02 10:00:00'))->toBeEmpty();
});

it('treats a missing end on either side as running forever', function (): void {
    $withoutEnd = slotOverlapAnnouncementFactory()->asFeedCard()->createOne(['starts_at' => '2026-10-20 10:00:00', 'ends_at' => null]);
    $announcement = slotOverlapAnnouncementFactory()->asFeedCard()->createOne(['starts_at' => '2026-12-01 10:00:00', 'ends_at' => '2026-12-02 10:00:00']);

    expect(overlappingSlotIds(AnnouncementDisplay::Feed, '2026-11-01 10:00:00', null))->toBe([$withoutEnd->id, $announcement->id]);
});

it('never counts ended announcements or the announcement being edited', function (): void {
    slotOverlapAnnouncementFactory()->asDialog()->createOne(['starts_at' => '2026-10-01 10:00:00', 'ends_at' => '2026-10-28 11:00:00']);
    $announcement = slotOverlapAnnouncementFactory()->asDialog()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => null]);

    expect(overlappingSlotIds(AnnouncementDisplay::Dialog, '2026-10-01 00:00:00', null, exceptId: $announcement->id))->toBeEmpty()
        ->and(overlappingSlotIds(AnnouncementDisplay::Dialog, '2026-10-01 00:00:00', null))->toBe([$announcement->id]);
});

it('lists the announcements competing with a saved one, the earliest first and without itself', function (): void {
    $announcement = slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-10-28 10:00:00', 'ends_at' => '2026-11-10 10:00:00']);
    $later = slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-11-05 10:00:00', 'ends_at' => null]);
    $earlier = slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-10-27 10:00:00', 'ends_at' => '2026-10-30 10:00:00']);

    expect($announcement->overlappingAnnouncements()->modelKeys())->toBe([$earlier->id, $later->id]);
});

it('lists no competing announcements once the announcement ended', function (): void {
    $announcement = slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-10-20 10:00:00', 'ends_at' => '2026-10-27 10:00:00']);
    slotOverlapAnnouncementFactory()->asCard()->createOne(['starts_at' => '2026-10-01 10:00:00', 'ends_at' => null]);

    expect($announcement->overlappingAnnouncements())->toBeEmpty();
});
