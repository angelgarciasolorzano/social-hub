<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Announcement\Data\AnnouncementData;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const ANNOUNCEMENT_TITLE_SENTINEL = 'centinela-titulo-de-anuncio';
const ANNOUNCEMENT_BODY_SENTINEL = 'centinela-cuerpo-de-anuncio';
const ANNOUNCEMENT_REVIEW_COMMENT_SENTINEL = 'centinela-comentario-de-revision';

/**
 * The button of a stored panel notification, as Filament saves it.
 *
 * @param  array<array-key, mixed>  $notificationData
 * @return array{label: mixed, url: mixed, shouldMarkAsRead: mixed}
 */
function announcementNotificationButton(array $notificationData): array
{
    $actions = $notificationData['actions'] ?? null;

    throw_unless(is_array($actions) && count($actions) === 1, LogicException::class, 'The notification must have exactly one button.');

    $action = $actions[0] ?? null;

    throw_unless(is_array($action), LogicException::class, 'The notification button must be stored as an array.');

    return [
        'label' => $action['label'] ?? null,
        'url' => $action['url'] ?? null,
        'shouldMarkAsRead' => $action['shouldMarkAsRead'] ?? null,
    ];
}

/**
 * Resolve the service from the container, as the admin panel does.
 */
function announcementService(): AnnouncementService
{
    return resolve(AnnouncementService::class);
}

/**
 * Announcement data as the admin form would submit it.
 */
function announcementDataForService(
    string $title = ANNOUNCEMENT_TITLE_SENTINEL,
    AnnouncementDisplay $announcementDisplay = AnnouncementDisplay::Toast,
): AnnouncementData {
    return new AnnouncementData(
        sourceLocale: PreferredLocale::SPANISH,
        title: ['es' => $title],
        body: ['es' => '<p>'.ANNOUNCEMENT_BODY_SENTINEL.'</p>'],
        type: AnnouncementType::Warning,
        audience: AnnouncementAudience::Authenticated,
        startsAt: now()->subHour()->toImmutable(),
        endsAt: now()->addDay()->toImmutable(),
        buttonLabel: [],
        buttonUrl: null,
        display: $announcementDisplay,
    );
}

/**
 * Give a test user the announcement reviewer role and a known locale.
 */
function assignAnnouncementReviewerForService(User $user, PreferredLocale $preferredLocale = PreferredLocale::ENGLISH): void
{
    $user->assignRole(AdminRole::AdminAnnouncementsReviewer->value);
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
}

/**
 * Commit the test setup so after-commit callbacks run during the service action.
 */
function commitAnnouncementServiceTestSetupTransaction(): void
{
    DB::commit();
}

/**
 * Submit a draft announcement and return its submission history entry.
 *
 * @return array{announcement: Announcement, submissionReview: AnnouncementReview}
 */
function submitAnnouncementForService(User $author, ?User $submitter = null): array
{
    $announcement = AnnouncementTestData::factory()
        ->withStatus(AnnouncementStatus::Draft)
        ->createdBy($author)
        ->createOne();
    $submittedAnnouncement = announcementService()->submitForReview($announcement, $submitter ?? $author);
    $announcementReview = $submittedAnnouncement->reviews()->firstOrFail();

    return [
        'announcement' => $submittedAnnouncement,
        'submissionReview' => $announcementReview,
    ];
}

/**
 * Return the latest submission history entry for a service test.
 */
function latestSubmissionReviewForService(Announcement $announcement): AnnouncementReview
{
    /** @var AnnouncementReview $submissionReview */
    $submissionReview = $announcement->reviews()
        ->reorder()
        ->whereIn('action', [AnnouncementReviewAction::Submitted->value, AnnouncementReviewAction::Resubmitted->value])
        ->latest()
        ->orderByDesc('id')
        ->firstOrFail();

    return $submissionReview;
}

/**
 * Approve a test announcement with a valid submission and reviewer history.
 */
function approvedAnnouncementForService(User $author, User $reviewer, AnnouncementData $announcementData): Announcement
{
    $announcement = announcementService()->create($announcementData, $author);
    $submittedAnnouncement = announcementService()->submitForReview($announcement, $author);
    $announcementReview = latestSubmissionReviewForService($submittedAnnouncement);

    return announcementService()->approve($submittedAnnouncement, $reviewer, $announcementReview->id);
}

/**
 * Change one content field while preserving the current schedule and other values.
 */
function announcementDataWithContentChangeForService(
    AnnouncementData $announcementData,
    string $contentAttribute,
): AnnouncementData {
    $updatedAnnouncementData = clone $announcementData;

    switch ($contentAttribute) {
        case 'title':
            $updatedAnnouncementData->title = ['es' => 'Título actualizado'];

            break;
        case 'body':
            $updatedAnnouncementData->body = ['es' => '<p>Contenido actualizado.</p>'];

            break;
        case 'type':
            $updatedAnnouncementData->type = AnnouncementType::Critical;

            break;
        case 'audience':
            $updatedAnnouncementData->audience = AnnouncementAudience::All;

            break;
        case 'display':
            $updatedAnnouncementData->display = AnnouncementDisplay::Dialog;

            break;
        case 'category':
            $updatedAnnouncementData->category = AnnouncementCategory::Security;

            break;
        case 'button':
            $updatedAnnouncementData->buttonLabel = ['es' => 'Más información'];
            $updatedAnnouncementData->buttonUrl = 'https://example.com/announcement';

            break;
        default:
            throw new LogicException("Unknown announcement content field {$contentAttribute}.");
    }

    return $updatedAnnouncementData;
}

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
});

it('creates an announcement authored by the administrator and audits it', function (): void {
    $user = createUser();

    $announcement = announcementService()->create(announcementDataForService(), $user);
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementCreated);

    expect($announcement->created_by)->toBe($user->id)
        ->and($announcement->type)->toBe(AnnouncementType::Warning)
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->subject?->is($announcement))->toBeTrue()
        ->and($activities[0]->causer?->is($user))->toBeTrue();
});

it('records only the names of the changed attributes when updating', function (): void {
    $user = createUser();
    $announcement = announcementService()->create(announcementDataForService(), $user);

    announcementService()->update($announcement, announcementDataForService('Otro título'), $user);
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated);

    expect($announcement->refresh()->title)->toBe('Otro título')
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->properties?->get('changed_attributes'))->toBe(['title']);
});

it('submits a draft for review and records the submitting administrator', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()
        ->withStatus(AnnouncementStatus::Draft)
        ->createdBy($user)
        ->createOne();

    $submittedAnnouncement = announcementService()->submitForReview($announcement, $user);
    $announcementReview = $submittedAnnouncement->reviews()->firstOrFail();
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted);

    expect($submittedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and($announcementReview->action)->toBe(AnnouncementReviewAction::Submitted)
        ->and($announcementReview->reviewed_by)->toBe($user->id)
        ->and($announcementReview->comment)->toBeNull()
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->subject?->is($submittedAnnouncement))->toBeTrue()
        ->and($activities[0]->causer?->is($user))->toBeTrue();
});

it('resubmits a rejected announcement with a new submitter history entry', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()
        ->withStatus(AnnouncementStatus::Rejected)
        ->createdBy($user)
        ->createOne();

    $resubmittedAnnouncement = announcementService()->submitForReview($announcement, $user);
    $announcementReview = $resubmittedAnnouncement->reviews()->firstOrFail();

    expect($resubmittedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and($announcementReview->action)->toBe(AnnouncementReviewAction::Resubmitted)
        ->and($announcementReview->reviewed_by)->toBe($user->id)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(1);
});

it('notifies eligible reviewers about submissions without exposing announcement content or the previous rejection comment', function (AnnouncementStatus $announcementStatus, AnnouncementReviewAction $announcementReviewAction): void {
    $user = createUser();
    $actor = createUser();
    $eligibleReviewer = createUser();
    $nonReviewer = createUser();
    $previousReviewer = createUser();

    assignAnnouncementReviewerForService($user);
    assignAnnouncementReviewerForService($actor);
    assignAnnouncementReviewerForService($eligibleReviewer, PreferredLocale::SPANISH);

    $announcement = AnnouncementTestData::factory()
        ->withStatus($announcementStatus)
        ->createdBy($user)
        ->createOne([
            'title' => ANNOUNCEMENT_TITLE_SENTINEL,
            'body' => ANNOUNCEMENT_BODY_SENTINEL,
        ]);

    if ($announcementStatus === AnnouncementStatus::Rejected) {
        $announcement->reviews()->create([
            'action' => AnnouncementReviewAction::Rejected,
            'comment' => ANNOUNCEMENT_REVIEW_COMMENT_SENTINEL,
            'reviewed_by' => $previousReviewer->id,
        ]);
    }

    commitAnnouncementServiceTestSetupTransaction();

    $submittedAnnouncement = announcementService()->submitForReview($announcement, $actor);
    $announcementReview = latestSubmissionReviewForService($submittedAnnouncement);
    $databaseNotification = $eligibleReviewer->notifications()->sole();
    $notificationData = $databaseNotification->data;
    $serializedNotificationData = json_encode($notificationData, JSON_THROW_ON_ERROR);

    expect($announcementReview->action)->toBe($announcementReviewAction)
        ->and($eligibleReviewer->notifications()->count())->toBe(1)
        ->and($user->notifications()->count())->toBe(0)
        ->and($actor->notifications()->count())->toBe(0)
        ->and($nonReviewer->notifications()->count())->toBe(0)
        ->and($notificationData['title'])->toBe('Anuncio pendiente de revisión')
        ->and($notificationData['body'])->toBe('Se envió un anuncio del sistema para revisión.')
        ->and(announcementNotificationButton($notificationData))->toBe([
            'label' => 'Revisar anuncio',
            'url' => route('filament.admin.resources.announcements.view', ['record' => $announcement->id]),
            'shouldMarkAsRead' => true,
        ])
        ->and($serializedNotificationData)->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and($serializedNotificationData)->not->toContain(ANNOUNCEMENT_BODY_SENTINEL)
        ->and($serializedNotificationData)->not->toContain(ANNOUNCEMENT_REVIEW_COMMENT_SENTINEL);
})->with([
    'draft submission' => [AnnouncementStatus::Draft, AnnouncementReviewAction::Submitted],
    'rejected resubmission' => [AnnouncementStatus::Rejected, AnnouncementReviewAction::Resubmitted],
]);

it('refuses to submit an announcement outside a submittable state without writing history or audit', function (AnnouncementStatus $announcementStatus): void {
    $announcement = AnnouncementTestData::factory()->withStatus($announcementStatus)->createOne();

    expect(fn (): Announcement => announcementService()->submitForReview($announcement, createUser()))
        ->toThrow(LogicException::class)
        ->and($announcement->refresh()->status)
        ->toBe($announcementStatus)
        ->and($announcement->reviews()
            ->count())
        ->toBe(0)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))
        ->toBeEmpty();
})->with([
    'already in review' => AnnouncementStatus::InReview,
    'already approved' => AnnouncementStatus::Approved,
]);

it('approves the latest submission with an optional comment', function (?string $comment): void {
    $user = createUser();
    $reviewer = createUser();
    $user->forceFill(['preferred_locale' => PreferredLocale::SPANISH])->save();
    $submission = submitAnnouncementForService($user);

    commitAnnouncementServiceTestSetupTransaction();

    $approvedAnnouncement = announcementService()->approve(
        $submission['announcement'],
        $reviewer,
        $submission['submissionReview']->id,
        $comment,
    );
    $announcementReview = $approvedAnnouncement->reviews()
        ->where('action', AnnouncementReviewAction::Approved->value)
        ->firstOrFail();
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementApproved);
    $databaseNotification = $user->notifications()->sole();
    $notificationData = $databaseNotification->data;

    expect($approvedAnnouncement->status)->toBe(AnnouncementStatus::Approved)
        ->and($announcementReview->action)->toBe(AnnouncementReviewAction::Approved)
        ->and($announcementReview->comment)->toBe($comment)
        ->and($announcementReview->reviewed_by)->toBe($reviewer->id)
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->subject?->is($approvedAnnouncement))->toBeTrue()
        ->and($activities[0]->causer?->is($reviewer))->toBeTrue()
        ->and($notificationData['title'])->toBe('Anuncio aprobado')
        ->and($notificationData['body'])->toBe($comment === null
            ? 'Se aprobó tu anuncio.'
            : 'Se aprobó tu anuncio. Comentario de revisión: '.$comment)
        ->and(announcementNotificationButton($notificationData))->toBe([
            'label' => 'Ver anuncio',
            'url' => route('filament.admin.resources.announcements.view', ['record' => $approvedAnnouncement->id]),
            'shouldMarkAsRead' => true,
        ])
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_BODY_SENTINEL);
})->with([
    'without a comment' => null,
    'with a comment' => 'Aprobado con cambios menores.',
]);

it('skips the author notification when the announcement author has been deleted', function (): void {
    $user = createUser();
    $reviewer = createUser();
    $submission = submitAnnouncementForService($user);

    $user->delete();

    $approvedAnnouncement = announcementService()->approve(
        $submission['announcement'],
        $reviewer,
        $submission['submissionReview']->id,
    );

    commitAnnouncementServiceTestSetupTransaction();

    expect($approvedAnnouncement->refresh()->status)->toBe(AnnouncementStatus::Approved)
        ->and(User::query()->whereKey($user->id)->exists())->toBeFalse();

    $this->assertDatabaseMissing('notifications', [
        'notifiable_id' => $user->id,
        'notifiable_type' => $user->getMorphClass(),
    ]);
});

it('refuses approval or rejection unless the announcement has a current submission in review', function (AnnouncementStatus $announcementStatus, string $decision): void {
    $announcement = AnnouncementTestData::factory()->withStatus($announcementStatus)->createOne();
    $user = createUser();

    $reviewAttempt = match ($decision) {
        'approve' => fn (): Announcement => announcementService()->approve($announcement, $user, 1),
        'reject' => fn (): Announcement => announcementService()->reject($announcement, $user, 1, 'El contenido requiere cambios.'),
        default => throw new InvalidArgumentException("Unknown review decision {$decision}."),
    };

    expect($reviewAttempt)->toThrow(LogicException::class)
        ->and($announcement->refresh()->status)
        ->toBe($announcementStatus)
        ->and($announcement->reviews()
            ->count())
        ->toBe(0)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementApproved))
        ->toBeEmpty()
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementRejected))
        ->toBeEmpty();
})->with([
    'cannot approve a draft' => [AnnouncementStatus::Draft, 'approve'],
    'cannot reject a draft' => [AnnouncementStatus::Draft, 'reject'],
    'cannot approve a rejected announcement' => [AnnouncementStatus::Rejected, 'approve'],
    'cannot reject an approved announcement' => [AnnouncementStatus::Approved, 'reject'],
    'cannot decide an in-review state without a submission record' => [AnnouncementStatus::InReview, 'approve'],
]);

it('rejects with a 1000-character comment and keeps its content in review history only', function (): void {
    $user = createUser();
    $reviewer = createUser();
    $comment = str_repeat('ñ', 1000);
    $announcement = AnnouncementTestData::factory()
        ->withStatus(AnnouncementStatus::Draft)
        ->createdBy($user)
        ->createOne([
            'title' => ANNOUNCEMENT_TITLE_SENTINEL,
            'body' => ANNOUNCEMENT_BODY_SENTINEL,
        ]);
    $submittedAnnouncement = announcementService()->submitForReview($announcement, $user);
    $announcementReview = $submittedAnnouncement->reviews()->firstOrFail();

    $user->forceFill(['preferred_locale' => PreferredLocale::SPANISH])->save();
    commitAnnouncementServiceTestSetupTransaction();

    $rejectedAnnouncement = announcementService()->reject(
        $submittedAnnouncement,
        $reviewer,
        $announcementReview->id,
        $comment,
    );
    $rejectionReview = $rejectedAnnouncement->reviews()
        ->where('action', AnnouncementReviewAction::Rejected->value)
        ->firstOrFail();
    $activities = ActivityLog::query()->get()->toJson();
    $databaseNotification = $user->notifications()->sole();
    $notificationData = $databaseNotification->data;

    expect($rejectedAnnouncement->status)->toBe(AnnouncementStatus::Rejected)
        ->and($rejectionReview->comment)->toBe($comment)
        ->and($rejectionReview->reviewed_by)->toBe($reviewer->id)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementRejected))->toHaveCount(1)
        ->and($activities)->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and($activities)->not->toContain(ANNOUNCEMENT_BODY_SENTINEL)
        ->and($activities)->not->toContain($comment)
        ->and($notificationData['title'])->toBe('Anuncio rechazado')
        ->and($notificationData['body'])->toBe('Se rechazó tu anuncio. Comentario de revisión: '.$comment)
        ->and(announcementNotificationButton($notificationData))->toBe([
            'label' => 'Ver anuncio',
            'url' => route('filament.admin.resources.announcements.view', ['record' => $rejectedAnnouncement->id]),
            'shouldMarkAsRead' => true,
        ])
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_BODY_SENTINEL);
});

it('refuses a rejection comment that is empty or longer than 1000 characters without writing', function (string $comment): void {
    $user = createUser();
    $reviewer = createUser();
    $submission = submitAnnouncementForService($user);

    expect(fn (): Announcement => announcementService()->reject(
        $submission['announcement'],
        $reviewer,
        $submission['submissionReview']->id,
        $comment,
    ))->toThrow(InvalidArgumentException::class)
        ->and($submission['announcement']->refresh()->status)
        ->toBe(AnnouncementStatus::InReview)
        ->and($submission['announcement']->reviews()
            ->count())
        ->toBe(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementRejected))
        ->toBeEmpty();
})->with([
    'empty' => '',
    'whitespace only' => '   ',
    'over 1000 characters' => str_repeat('a', 1001),
]);

it('prevents the announcement author from approving their own submission', function (): void {
    $user = createUser();
    $submitter = createUser();
    $submission = submitAnnouncementForService($user, $submitter);

    expect(fn (): Announcement => announcementService()->approve(
        $submission['announcement'],
        $user,
        $submission['submissionReview']->id,
    ))->toThrow(LogicException::class)
        ->and($submission['announcement']->refresh()->status)
        ->toBe(AnnouncementStatus::InReview)
        ->and($submission['announcement']->reviews()
            ->count())
        ->toBe(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementApproved))
        ->toBeEmpty();
});

it('prevents the latest submitter from rejecting their own submission', function (): void {
    $user = createUser();
    $submitter = createUser();
    $submission = submitAnnouncementForService($user, $submitter);

    expect(fn (): Announcement => announcementService()->reject(
        $submission['announcement'],
        $submitter,
        $submission['submissionReview']->id,
        'El contenido requiere cambios.',
    ))->toThrow(LogicException::class)
        ->and($submission['announcement']->refresh()->status)
        ->toBe(AnnouncementStatus::InReview)
        ->and($submission['announcement']->reviews()
            ->count())
        ->toBe(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementRejected))
        ->toBeEmpty();
});

it('rejects a stale review decision after the announcement has been resubmitted', function (): void {
    $user = createUser();
    $editor = createUser();
    $reviewer = createUser();
    $submission = submitAnnouncementForService($user);

    $rejectedAnnouncement = announcementService()->reject(
        $submission['announcement'],
        $reviewer,
        $submission['submissionReview']->id,
        'El contenido requiere cambios.',
    );
    $resubmittedAnnouncement = announcementService()->submitForReview($rejectedAnnouncement, $editor);
    $announcementReview = latestSubmissionReviewForService($resubmittedAnnouncement);

    expect($announcementReview->id)->not->toBe($submission['submissionReview']->id)
        ->and(fn (): Announcement => announcementService()->approve(
            $resubmittedAnnouncement,
            $reviewer,
            $submission['submissionReview']->id,
        ))
        ->toThrow(LogicException::class)
        ->and($resubmittedAnnouncement->refresh()->status)
        ->toBe(AnnouncementStatus::InReview)
        ->and($resubmittedAnnouncement->reviews()
            ->count())
        ->toBe(3)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementApproved))
        ->toBeEmpty();
});

it('rolls back a submission when its activity log cannot be written', function (): void {
    $user = createUser();
    $eligibleReviewer = createUser();
    assignAnnouncementReviewerForService($eligibleReviewer);
    $announcement = AnnouncementTestData::factory()
        ->withStatus(AnnouncementStatus::Draft)
        ->createdBy($user)
        ->createOne();

    ActivityLog::creating(function (ActivityLog $activityLog): never {
        throw new RuntimeException('Activity log unavailable.');
    });

    expect(fn (): Announcement => announcementService()->submitForReview($announcement, $user))
        ->toThrow(RuntimeException::class, 'Activity log unavailable.')
        ->and($announcement->refresh()->status)
        ->toBe(AnnouncementStatus::Draft)
        ->and($announcement->reviews()
            ->count())
        ->toBe(0)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))
        ->toBeEmpty();

    commitAnnouncementServiceTestSetupTransaction();

    expect($eligibleReviewer->notifications()->count())->toBe(0);
});

it('records the display as the only changed attribute when only the presentation changes', function (): void {
    $this->freezeSecond();
    $user = createUser();
    $announcement = announcementService()->create(announcementDataForService(), $user);

    announcementService()->update($announcement, announcementDataForService(announcementDisplay: AnnouncementDisplay::Dialog), $user);
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated);

    expect($announcement->refresh()->display)->toBe(AnnouncementDisplay::Dialog)
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->properties?->get('changed_attributes'))->toBe(['display']);
});

it('resubmits an approved announcement when its content changes', function (string $contentAttribute): void {
    $user = createUser();
    $reviewer = createUser();
    $editor = createUser();
    $announcementData = announcementDataForService();
    $announcement = approvedAnnouncementForService($user, $reviewer, $announcementData);

    $updatedAnnouncement = announcementService()->update(
        $announcement,
        announcementDataWithContentChangeForService($announcementData, $contentAttribute),
        $editor,
    );
    $announcementReview = latestSubmissionReviewForService($updatedAnnouncement);

    expect($updatedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and($announcementReview->action)->toBe(AnnouncementReviewAction::Resubmitted)
        ->and($announcementReview->reviewed_by)->toBe($editor->id)
        ->and($updatedAnnouncement->reviews()->count())->toBe(3)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated))->toHaveCount(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(2);
})->with([
    'title' => 'title',
    'body' => 'body',
    'button' => 'button',
    'type' => 'type',
    'audience' => 'audience',
    'presentation' => 'display',
    'category' => 'category',
]);

it('notifies eligible reviewers when reviewed announcements are resubmitted', function (AnnouncementStatus $announcementStatus, string $resubmissionType): void {
    $user = createUser();
    $editor = createUser();
    $eligibleReviewer = createUser();

    assignAnnouncementReviewerForService($user);
    assignAnnouncementReviewerForService($editor);
    assignAnnouncementReviewerForService($eligibleReviewer);

    $announcement = AnnouncementTestData::factory()
        ->withStatus($announcementStatus)
        ->createdBy($user)
        ->createOne([
            'title' => ANNOUNCEMENT_TITLE_SENTINEL,
            'body' => ANNOUNCEMENT_BODY_SENTINEL,
        ]);

    $previousSubmissionReview = null;

    if ($announcementStatus === AnnouncementStatus::InReview) {
        $previousSubmissionReview = $announcement->reviews()->create([
            'action' => AnnouncementReviewAction::Submitted,
            'reviewed_by' => $user->id,
        ]);
    }

    commitAnnouncementServiceTestSetupTransaction();

    $resubmittedAnnouncement = match ($resubmissionType) {
        'content' => announcementService()->update(
            $announcement,
            announcementDataForService('Título actualizado'),
            $editor,
        ),
        'image' => announcementService()->resubmitForImageChange($announcement, $editor),
        default => throw new LogicException("Unknown announcement resubmission type {$resubmissionType}."),
    };

    if ($previousSubmissionReview instanceof AnnouncementReview) {
        expect(fn (): Announcement => announcementService()->approve(
            $resubmittedAnnouncement,
            $eligibleReviewer,
            $previousSubmissionReview->id,
        ))->toThrow(LogicException::class, 'The announcement submission changed before it was reviewed.');
    }

    $databaseNotification = $eligibleReviewer->notifications()->sole();
    $notificationData = $databaseNotification->data;
    $serializedNotificationData = json_encode($notificationData, JSON_THROW_ON_ERROR);

    expect($resubmittedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and(latestSubmissionReviewForService($resubmittedAnnouncement)->action)->toBe(AnnouncementReviewAction::Resubmitted)
        ->and($eligibleReviewer->notifications()->count())->toBe(1)
        ->and($user->notifications()->count())->toBe(0)
        ->and($editor->notifications()->count())->toBe(0)
        ->and($notificationData['title'])->toBe('Announcement needs review')
        ->and($notificationData['body'])->toBe('A system announcement was submitted for review.')
        ->and($serializedNotificationData)->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and($serializedNotificationData)->not->toContain(ANNOUNCEMENT_BODY_SENTINEL);
})->with([
    'approved content change' => [AnnouncementStatus::Approved, 'content'],
    'approved image change' => [AnnouncementStatus::Approved, 'image'],
    'in-review content change' => [AnnouncementStatus::InReview, 'content'],
    'in-review image change' => [AnnouncementStatus::InReview, 'image'],
]);

it('keeps an approved announcement approved when only its dates change', function (): void {
    $this->freezeSecond();
    $user = createUser();
    $reviewer = createUser();
    $editor = createUser();
    $announcementData = announcementDataForService();
    $announcement = approvedAnnouncementForService($user, $reviewer, $announcementData);
    $updatedAnnouncementData = clone $announcementData;
    $updatedAnnouncementData->startsAt = now()->addHours(2)->toImmutable();
    $updatedAnnouncementData->endsAt = now()->addDays(2)->toImmutable();

    $updatedAnnouncement = announcementService()->update($announcement, $updatedAnnouncementData, $editor);

    expect($updatedAnnouncement->status)->toBe(AnnouncementStatus::Approved)
        ->and($updatedAnnouncement->reviews()->count())->toBe(2)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated))->toHaveCount(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(1);
});

it('uses the current locked state when an editor submits data from a stale in-review model', function (): void {
    $user = createUser();
    $reviewer = createUser();
    $editor = createUser();
    $announcementData = announcementDataForService();
    $announcement = announcementService()->create($announcementData, $user);
    $submittedAnnouncement = announcementService()->submitForReview($announcement, $user);
    $staleAnnouncement = Announcement::query()
        ->whereKey($announcement->getKey())
        ->firstOrFail();
    $announcementReview = latestSubmissionReviewForService($submittedAnnouncement);

    announcementService()->approve($submittedAnnouncement, $reviewer, $announcementReview->id);

    $updatedAnnouncement = announcementService()->update(
        $staleAnnouncement,
        announcementDataWithContentChangeForService($announcementData, 'title'),
        $editor,
    );
    $resubmissionReview = latestSubmissionReviewForService($updatedAnnouncement);

    expect($updatedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and($resubmissionReview->action)->toBe(AnnouncementReviewAction::Resubmitted)
        ->and($resubmissionReview->reviewed_by)->toBe($editor->id)
        ->and($updatedAnnouncement->reviews()->count())->toBe(3)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementApproved))->toHaveCount(1)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(2);
});

it('rolls back an approved content change when the resubmission audit cannot be written', function (): void {
    $user = createUser();
    $reviewer = createUser();
    $editor = createUser();
    $announcementData = announcementDataForService();
    $announcement = approvedAnnouncementForService($user, $reviewer, $announcementData);

    ActivityLog::creating(function (ActivityLog $activityLog): void {
        throw_if($activityLog->event === ActivityLogAdminEvent::AnnouncementSubmitted->value, RuntimeException::class, 'Activity log unavailable.');
    });

    expect(fn (): Announcement => announcementService()->update(
        $announcement,
        announcementDataWithContentChangeForService($announcementData, 'title'),
        $editor,
    ))->toThrow(RuntimeException::class, 'Activity log unavailable.');

    $unchangedAnnouncement = $announcement->fresh();

    expect($unchangedAnnouncement?->status)->toBe(AnnouncementStatus::Approved)
        ->and($unchangedAnnouncement?->title)->toBe($announcementData->title['es'])
        ->and($unchangedAnnouncement?->reviews()->count())->toBe(2)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated))->toBeEmpty()
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(1);
});

it('keeps the presentation when duplicating a dialog', function (): void {
    $announcement = AnnouncementTestData::factory()->asDialog()->createOne();

    $copy = announcementService()->duplicate($announcement, createUser());

    expect($copy->refresh()->display)->toBe(AnnouncementDisplay::Dialog);
});

it('duplicates an announcement loaded with its click count as a copy without clicks', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->clickedBy([createUser()])->createOne();
    $listedAnnouncement = Announcement::query()->withCount('clickedBy')->findOrFail($announcement->id);

    $copy = announcementService()->duplicate($listedAnnouncement, createUser());

    expect($copy->refresh()->clickedBy)->toBeEmpty()
        ->and($announcement->clickedBy()->count())->toBe(1);
});

it('records nothing when an update changes nothing', function (): void {
    $this->freezeSecond();
    $user = createUser();
    $reviewer = createUser();
    $editor = createUser();
    $announcementData = announcementDataForService();
    $announcement = approvedAnnouncementForService($user, $reviewer, $announcementData);

    $updatedAnnouncement = announcementService()->update($announcement, $announcementData, $editor);

    expect($updatedAnnouncement->status)->toBe(AnnouncementStatus::Approved)
        ->and($updatedAnnouncement->reviews()->count())->toBe(2)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated))->toBeEmpty()
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(1);
});

it('unpublishes a running announcement by ending it now', function (): void {
    $this->freezeSecond();
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->active()->createOne();

    announcementService()->unpublish($announcement, $user);

    expect($announcement->ends_at?->equalTo(now()))->toBeTrue()
        ->and(Announcement::query()->visibleTo(null)->exists())->toBeFalse()
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUnpublished))->toHaveCount(1);
});

it('notifies the author in their language when another administrator unpublishes their announcement', function (): void {
    $user = createUser();
    $user->forceFill(['preferred_locale' => PreferredLocale::SPANISH])->save();
    $announcement = AnnouncementTestData::factory()->active()->createdBy($user)->createOne([
        'title' => ANNOUNCEMENT_TITLE_SENTINEL,
        'body' => ANNOUNCEMENT_BODY_SENTINEL,
    ]);

    commitAnnouncementServiceTestSetupTransaction();

    announcementService()->unpublish($announcement, createUser());

    $notificationData = $user->notifications()->sole()->data;

    expect($notificationData['title'])->toBe('Anuncio desactivado')
        ->and($notificationData['body'])->toBe('Otro administrador desactivó tu anuncio y los usuarios ya no lo ven.')
        ->and(announcementNotificationButton($notificationData))->toBe([
            'label' => 'Ver anuncio',
            'url' => route('filament.admin.resources.announcements.view', ['record' => $announcement->id]),
            'shouldMarkAsRead' => true,
        ])
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and(json_encode($notificationData, JSON_THROW_ON_ERROR))->not->toContain(ANNOUNCEMENT_BODY_SENTINEL);
});

it('does not notify anyone when the author unpublishes their own announcement or it has no author', function (bool $hasAuthor): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->active()->createdBy($user)->createOne();

    if (! $hasAuthor) {
        $announcement->forceFill(['created_by' => null])->save();
    }

    commitAnnouncementServiceTestSetupTransaction();

    announcementService()->unpublish($announcement, $user);

    expect(DB::table('notifications')->count())->toBe(0);
})->with([
    'unpublished by its author' => true,
    'without an author' => false,
]);

it('refuses to unpublish an announcement that is not running, without writing anything', function (AnnouncementFactory $announcementFactory): void {
    $announcement = $announcementFactory->createOne();
    $endsAt = $announcement->ends_at?->toDateTimeString();

    expect(fn (): Announcement => announcementService()->unpublish($announcement, createUser()))
        ->toThrow(LogicException::class)
        ->and($announcement->refresh()->ends_at?->toDateTimeString())->toBe($endsAt)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUnpublished))->toBeEmpty()
        ->and(DB::table('notifications')->count())->toBe(0);
})->with([
    'expired' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->expired(),
    'scheduled' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->scheduled(),
]);

it('refuses to unpublish announcements that are not approved', function (AnnouncementStatus $announcementStatus): void {
    $announcement = AnnouncementTestData::factory()
        ->active()
        ->withStatus($announcementStatus)
        ->createOne();
    $endsAt = $announcement->ends_at?->toDateTimeString();

    expect(fn (): Announcement => announcementService()->unpublish($announcement, createUser()))
        ->toThrow(LogicException::class, 'Only approved announcements may be unpublished.')
        ->and($announcement->refresh()->status)->toBe($announcementStatus)
        ->and($announcement->ends_at?->toDateTimeString())->toBe($endsAt)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUnpublished))->toBeEmpty();
})->with([
    'draft' => AnnouncementStatus::Draft,
    'in review' => AnnouncementStatus::InReview,
    'rejected' => AnnouncementStatus::Rejected,
]);

it('duplicates an announcement with its image as an unreviewed copy scheduled for tomorrow', function (): void {
    Storage::fake('public');
    $this->freezeSecond();
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();
    $announcement->addMedia(UploadedFile::fake()->image('banner.jpg'))
        ->toMediaCollection(Announcement::IMAGE_MEDIA_COLLECTION);

    $copy = announcementService()->duplicate($announcement, $user);
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementDuplicated);

    expect($copy->id)->not->toBe($announcement->id)
        ->and($copy->status)->toBe(AnnouncementStatus::Draft)
        ->and($copy->title)->toBe($announcement->title)
        ->and($copy->category)->toBe($announcement->category)
        ->and($copy->button_url)->toBe($announcement->button_url)
        ->and($copy->starts_at->equalTo(now()->addDay()))->toBeTrue()
        ->and($copy->ends_at)->toBeNull()
        ->and($copy->created_by)->toBe($user->id)
        ->and($copy->reviews()->count())->toBe(0)
        ->and($copy->getFirstMedia(Announcement::IMAGE_MEDIA_COLLECTION)?->file_name)->toBe('banner.jpg')
        ->and($announcement->refresh()->getMedia(Announcement::IMAGE_MEDIA_COLLECTION))->toHaveCount(1)
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->subject?->is($copy))->toBeTrue()
        ->and($activities[0]->properties?->get('source_announcement_id'))->toBe($announcement->id);
});

it('deletes an announcement with its dismissals and keeps its id in the audit', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->createOne();
    $announcement->dismissedBy()->attach(createUser(), ['created_at' => now()]);

    announcementService()->delete($announcement, $user);
    $activities = AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementDeleted);

    expect(Announcement::query()->whereKey($announcement->id)->exists())->toBeFalse()
        ->and($announcement->dismissedBy()->count())->toBe(0)
        ->and($activities)->toHaveCount(1)
        ->and($activities[0]->subject_id)->toBe($announcement->id)
        ->and($activities[0]->subject_type)->toBe(Announcement::MORPH_NAME);
});

it('never stores the title or body of an announcement in the activity log', function (): void {
    Storage::fake('public');
    $user = createUser();
    $announcement = announcementService()->create(announcementDataForService(), $user);
    announcementService()->update($announcement, announcementDataForService(ANNOUNCEMENT_TITLE_SENTINEL.'-editado'), $user);
    $copy = announcementService()->duplicate($announcement, $user);
    $announcement->forceFill(['status' => AnnouncementStatus::Approved])->save();
    announcementService()->unpublish($announcement, $user);
    announcementService()->delete($copy, $user);

    $storedActivities = ActivityLog::query()->get()->toJson();

    expect(ActivityLog::query()->where('log_name', 'admin')->count())->toBe(5)
        ->and($storedActivities)->not->toContain(ANNOUNCEMENT_TITLE_SENTINEL)
        ->and($storedActivities)->not->toContain(ANNOUNCEMENT_BODY_SENTINEL);
});

it('resubmits an approved announcement when only its English translation is added or edited', function (bool $hasEnglishTranslation): void {
    $announcementData = announcementDataForService();
    $announcement = approvedAnnouncementForService(createUser(), createUser(), $announcementData);

    if ($hasEnglishTranslation) {
        $announcement->forceFill([
            'title' => [...$announcementData->title, 'en' => 'Scheduled maintenance'],
            'body' => [...$announcementData->body, 'en' => '<p>Tonight.</p>'],
        ])->saveQuietly();
    }

    $translatedAnnouncementData = clone $announcementData;
    $translatedAnnouncementData->title = [...$announcementData->title, 'en' => 'Maintenance tonight'];
    $translatedAnnouncementData->body = [...$announcementData->body, 'en' => '<p>Tonight.</p>'];

    $updatedAnnouncement = announcementService()->update($announcement, $translatedAnnouncementData, createUser());

    expect($updatedAnnouncement->status)->toBe(AnnouncementStatus::InReview)
        ->and($updatedAnnouncement->refresh()->getTranslation('title', 'en'))->toBe('Maintenance tonight')
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(2);
})->with([
    'new translation' => false,
    'edited translation' => true,
]);

it('records nothing when the same translations are saved again', function (): void {
    $announcementData = announcementDataForService();
    $announcementData->title = [...$announcementData->title, 'en' => 'Scheduled maintenance'];
    $announcementData->body = [...$announcementData->body, 'en' => '<p>Tonight.</p>'];

    $announcement = approvedAnnouncementForService(createUser(), createUser(), $announcementData);

    $unchangedAnnouncement = announcementService()->update($announcement, clone $announcementData, createUser());

    expect($unchangedAnnouncement->status)->toBe(AnnouncementStatus::Approved)
        ->and($unchangedAnnouncement->reviews()->count())->toBe(2)
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementUpdated))->toBeEmpty()
        ->and(AnnouncementTestData::adminActivities(ActivityLogAdminEvent::AnnouncementSubmitted))->toHaveCount(1);
});

it('duplicates every translation and the language the announcement was written in', function (): void {
    $announcement = AnnouncementTestData::factory()
        ->sourceLocale(PreferredLocale::ENGLISH)
        ->withButton()
        ->withTranslation(PreferredLocale::SPANISH, ['title' => 'Mantenimiento', 'body' => '<p>Esta noche.</p>', 'button_label' => 'Ver más'])
        ->createOne();

    $copy = announcementService()->duplicate($announcement, createUser())->refresh();

    expect($copy->source_locale)->toBe(PreferredLocale::ENGLISH)
        ->and($copy->getTranslations('title'))->toBe($announcement->getTranslations('title'))
        ->and($copy->getTranslations('body'))->toBe($announcement->getTranslations('body'))
        ->and($copy->getTranslations('button_label'))->toBe($announcement->getTranslations('button_label'));
});
