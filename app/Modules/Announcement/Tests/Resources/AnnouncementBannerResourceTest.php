<?php

declare(strict_types=1);

use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Resources\AnnouncementBannerResource;
use App\User\Enums\PreferredLocale;
use App\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The announcement factory, typed for static analysis.
 */
function bannerAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

/**
 * Serialize the announcement as the application banner receives it, for the given user or a guest.
 *
 * @return array<mixed>
 */
function announcementBannerPayload(Announcement $announcement, ?User $user = null): array
{
    $request = Request::create('/');
    $request->setUserResolver(static fn (): ?User => $user);

    return new AnnouncementBannerResource($announcement)->resolve($request);
}

it('serializes exactly the fields the banner shows', function (): void {
    $announcement = bannerAnnouncementFactory()
        ->ofType(AnnouncementType::Warning)
        ->ofCategory(AnnouncementCategory::Maintenance)
        ->withButton()
        ->asDialog()
        ->createOne(['body' => '<p>Mantenimiento a las <strong>22:00</strong>.</p>']);

    expect(announcementBannerPayload($announcement))->toBe([
        'id' => $announcement->id,
        'locale' => 'es',
        'title' => $announcement->title,
        'bodyHtml' => '<p>Mantenimiento a las <strong>22:00</strong>.</p>',
        'type' => 'warning',
        'category' => 'maintenance',
        'display' => 'dialog',
        'buttonLabel' => $announcement->button_label,
        'buttonUrl' => $announcement->button_url,
        'imageUrl' => null,
    ]);
});

it('sends a new feature as the category by default', function (): void {
    expect(announcementBannerPayload(bannerAnnouncementFactory()->createOne())['category'])->toBe('feature');
});

it('sends a toast by default', function (): void {
    expect(announcementBannerPayload(bannerAnnouncementFactory()->createOne())['display'])->toBe('toast');
});

it('never exposes the author, audience or dates', function (): void {
    $payload = announcementBannerPayload(bannerAnnouncementFactory()->createOne());

    expect($payload)->not->toHaveKeys(['createdBy', 'created_by', 'creator', 'audience', 'startsAt', 'endsAt', 'starts_at', 'ends_at', 'isDismissible', 'is_dismissible']);
});

it('includes the image url when the announcement has an image', function (): void {
    Storage::fake('public');
    $announcement = bannerAnnouncementFactory()->createOne();
    $announcement->addMedia(UploadedFile::fake()->image('banner.jpg'))
        ->toMediaCollection(Announcement::IMAGE_MEDIA_COLLECTION);

    expect(announcementBannerPayload($announcement->refresh())['imageUrl'])
        ->toBe($announcement->getFirstMediaUrl(Announcement::IMAGE_MEDIA_COLLECTION));
});

it('strips scripts, event handlers and javascript links from the body', function (): void {
    $announcement = bannerAnnouncementFactory()->createOne([
        'body' => '<p>Seguro</p><script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">enlace</a>',
    ]);

    $bodyHtml = announcementBannerPayload($announcement)['bodyHtml'];

    expect($bodyHtml)->toBeString()->toContain('Seguro')
        ->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('javascript:');
});

it('sends the texts in the application language with that language', function (): void {
    app()->setLocale(PreferredLocale::ENGLISH->value);
    $announcement = bannerAnnouncementFactory()
        ->withButton()
        ->withTranslation(PreferredLocale::ENGLISH, [
            'title' => 'Scheduled maintenance',
            'body' => '<p>Tonight</p><script>alert(1)</script>',
            'button_label' => 'Learn more',
        ])
        ->createOne(['title' => 'Mantenimiento programado']);

    $payload = announcementBannerPayload($announcement);

    expect($payload)->toMatchArray(['locale' => 'en', 'title' => 'Scheduled maintenance', 'buttonLabel' => 'Learn more'])
        ->and($payload['bodyHtml'])->toBeString()->toContain('Tonight')->not->toContain('<script');
});

it('sends the original texts with their language when the application language has no translation', function (): void {
    app()->setLocale(PreferredLocale::ENGLISH->value);
    $announcement = bannerAnnouncementFactory()->withButton()->createOne([
        'title' => 'Mantenimiento programado',
        'body' => '<p>Esta noche</p>',
    ]);

    expect(announcementBannerPayload($announcement))->toMatchArray([
        'locale' => 'es',
        'title' => 'Mantenimiento programado',
        'bodyHtml' => '<p>Esta noche</p>',
        'buttonLabel' => 'Más información',
    ]);
});
