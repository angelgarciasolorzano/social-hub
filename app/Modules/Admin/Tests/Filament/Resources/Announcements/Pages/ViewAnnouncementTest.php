<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementPerformanceOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\AnnouncementPanelPages;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Enums\PreferredLocale;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('denies the detail to an administrator without admin.announcements.view', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin);
    grantAdminPermissionThroughTestRole($user, AdminPermission::AdminAnnouncementsViewAny);

    AnnouncementPanelPages::detail(AnnouncementTestData::factory()->createOne())->assertForbidden();
});

it('hides duplicate and unpublish from an administrator who can only view announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin);
    grantAdminPermissionThroughTestRole($user, AdminPermission::AdminAnnouncementsViewAny);
    grantAdminPermissionThroughTestRole($user, AdminPermission::AdminAnnouncementsView);

    $testable = AnnouncementPanelPages::detail(AnnouncementTestData::factory()->active()->createOne());

    $testable->__call('assertActionHidden', ['duplicate']);
    $testable->__call('assertActionHidden', ['unpublish']);
});

describe('with the announcements manager role', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('shows the content, button, display settings and author in the selected locale', function (
        string $locale,
        string $typeLabel,
        string $audienceLabel,
        array $sectionLabels,
        array $fieldLabels,
    ): void {
        Storage::fake('public');
        $user = createUser();
        $announcement = AnnouncementTestData::factory()
            ->ofType(AnnouncementType::Critical)
            ->forAudience(AnnouncementAudience::WithoutTwoFactor)
            ->withButton()
            ->createdBy($user)
            ->createOne(['body' => '<p>Activa la <strong>verificación en dos pasos</strong>.</p>']);
        $announcement->addMedia(UploadedFile::fake()->image('banner.jpg'))
            ->toMediaCollection(Announcement::IMAGE_MEDIA_COLLECTION);

        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $testable = AnnouncementPanelPages::detail($announcement)
                ->assertOk()
                ->assertSee($announcement->title)
                ->assertSeeHtml('<strong>verificación en dos pasos</strong>')
                ->assertSee($typeLabel)
                ->assertSee($audienceLabel)
                ->assertSee((string) $announcement->button_label)
                ->assertSee((string) $announcement->button_url)
                ->assertSee($user->name)
                ->assertDontSee($locale === 'en' ? 'No image' : 'Sin imagen');

            foreach ($sectionLabels as $sectionLabel) {
                $testable->assertSee($sectionLabel);
            }

            foreach ($fieldLabels as $fieldLabel) {
                $testable->assertSee($fieldLabel);
            }
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English' => [
            'en',
            'Critical',
            'Users without two-factor authentication',
            ['Content', 'Display', 'History'],
            [
                'Title', 'Message', 'Image', 'Type', 'Audience', 'Shown as', 'Category',
                'Starts at', 'Ends at', 'Button text', 'Button link', 'Created by', 'Created at', 'Updated at',
            ],
        ],
        'Spanish' => [
            'es',
            'Crítico',
            'Usuarios sin autenticación en dos pasos',
            ['Contenido', 'Presentación', 'Historial'],
            [
                'Título', 'Mensaje', 'Imagen', 'Tipo', 'Audiencia', 'Se muestra como',
                'Categoría', 'Fecha de inicio', 'Fecha de finalización',
                'Texto del botón', 'Enlace del botón', 'Creado por', 'Fecha de creación', 'Última actualización',
            ],
        ],
    ]);

    it('shows how the announcement is presented in the selected locale', function (
        string $locale,
        string $display,
        string $label,
        string $otherLabel,
        string $fieldLabel,
    ): void {
        $announcement = AnnouncementTestData::factory()->createOne(['display' => $display]);
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            AnnouncementPanelPages::detail($announcement)
                ->assertSee($fieldLabel)
                ->assertSee($label)
                ->assertDontSee($otherLabel);
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English toast' => ['en', 'toast', 'Notice stack', 'Dialog', 'Shown as'],
        'English dialog' => ['en', 'dialog', 'Dialog', 'Notice stack', 'Shown as'],
        'Spanish toast' => ['es', 'toast', 'Pila de avisos', 'Diálogo', 'Se muestra como'],
        'Spanish dialog' => ['es', 'dialog', 'Diálogo', 'Pila de avisos', 'Se muestra como'],
    ]);

    it('shows translated placeholders for a deleted author, no end date, no button and no image', function (
        string $locale,
        array $placeholders,
    ): void {
        $announcement = AnnouncementTestData::factory()->createOne(['created_by' => null, 'ends_at' => null]);
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $testable = AnnouncementPanelPages::detail($announcement);

            foreach ($placeholders as $placeholder) {
                $testable->assertSee($placeholder);
            }
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English' => ['en', ['Deleted user', 'No end date', 'No button', 'No image']],
        'Spanish' => ['es', ['Usuario eliminado', 'Sin fecha de finalización', 'Sin botón', 'Sin imagen']],
    ]);

    it('shows the performance widget and offers duplicate and unpublish for a running announcement', function (): void {
        $testable = AnnouncementPanelPages::detail(AnnouncementTestData::factory()->active()->createOne());

        $testable->__call('assertSeeLivewire', [AnnouncementPerformanceOverview::class]);
        $testable->__call('assertActionVisible', ['duplicate']);
        $testable->__call('assertActionVisible', ['unpublish']);
    });

    it('does not offer unpublish once the announcement is not running', function (): void {
        $testable = AnnouncementPanelPages::detail(AnnouncementTestData::factory()->expired()->createOne());

        $testable->__call('assertActionVisible', ['duplicate']);
        $testable->__call('assertActionHidden', ['unpublish']);
    });

    it('does not offer unpublish for a running announcement that is not approved', function (AnnouncementStatus $announcementStatus): void {
        $testable = AnnouncementPanelPages::detail(AnnouncementTestData::factory()->active()->withStatus($announcementStatus)->createOne());

        $testable->__call('assertActionHidden', ['unpublish']);
    })->with([
        'draft' => AnnouncementStatus::Draft,
        'in review' => AnnouncementStatus::InReview,
        'rejected' => AnnouncementStatus::Rejected,
    ]);

    it('duplicates the announcement from its detail and opens the copy to edit it', function (): void {
        $announcement = AnnouncementTestData::factory()->active()->createOne();

        $testable = AnnouncementPanelPages::detail($announcement);
        $testable->__call('callAction', ['duplicate']);

        $copy = Announcement::query()->whereKeyNot($announcement->id)->sole();

        $testable->assertRedirect(AnnouncementResource::getUrl('edit', ['record' => $copy]));
    });

    it('unpublishes the announcement from its detail and reloads it', function (): void {
        $announcement = AnnouncementTestData::factory()->active()->createOne();

        $testable = AnnouncementPanelPages::detail($announcement);
        $testable->__call('callAction', ['unpublish']);

        $testable->assertRedirect(AnnouncementResource::getUrl('view', ['record' => $announcement]));

        expect($announcement->refresh()->isRunning())->toBeFalse();
    });

    it('previews the announcement from the display section as users would see it', function (): void {
        $announcement = AnnouncementTestData::factory()->asDialog()->withButton()->createOne([
            'body' => '<p>Aviso <strong>urgente</strong></p><script>alert("dialog")</script>',
        ]);
        $testAction = TestAction::make('preview')->schemaComponent('display', 'infolist');
        $testable = AnnouncementPanelPages::detail($announcement);

        $testable->__call('assertActionVisible', [$testAction]);
        $testable->__call('mountAction', [$testAction]);
        $testable->__call('assertMountedActionModalSee', [['Shown as dialog', $announcement->title, (string) $announcement->button_label]]);
        $testable->__call('assertMountedActionModalSeeHtml', ['<strong>urgente</strong>']);
        $testable->__call('assertMountedActionModalDontSeeHtml', ['<script>alert("dialog")']);
    });

    it('never renders dangerous HTML from the message', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne([
            'body' => '<p>Seguro</p><script>alert("script")</script><img src="x" onerror="alert(1)"><a href="javascript:alert(2)">enlace</a>',
        ]);

        AnnouncementPanelPages::detail($announcement)
            ->assertSee('Seguro')
            ->assertDontSeeHtml('<script>alert("script")')
            ->assertDontSeeHtml('onerror=')
            ->assertDontSeeHtml('javascript:alert(2)');
    });

    it('warns about the announcements of the same presentation whose dates overlap, linking each one', function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;
        $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

        $announcement = AnnouncementTestData::factory()->asDialog()->createOne(['starts_at' => '2026-06-14 09:00:00', 'ends_at' => null]);
        $overlappingAnnouncement = AnnouncementTestData::factory()->asDialog()->createOne([
            'title' => ['es' => 'Encuesta de diciembre'],
            'starts_at' => '2026-06-14 09:00:00',
            'ends_at' => '2026-06-20 18:00:00',
        ]);

        AnnouncementPanelPages::detail($announcement)
            ->assertSee('This announcement might not be shown')
            ->assertSee('Only one announcement is shown as dialog at a time')
            ->assertSeeHtml(AnnouncementResource::getUrl('view', ['record' => $overlappingAnnouncement]))
            ->assertSee('Encuesta de diciembre')
            ->assertSee('(from Jun 14, 2026 9:00 AM to Jun 20, 2026 6:00 PM)');
    });

    it('does not warn without overlaps, in the notice stack or once the announcement ended', function (string $case): void {
        /** @var TestCase $testCase */
        $testCase = $this;
        $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

        AnnouncementTestData::factory()->createOne(['starts_at' => '2026-06-01 09:00:00', 'ends_at' => null]);
        AnnouncementTestData::factory()->asCard()->createOne(['starts_at' => '2026-06-01 09:00:00', 'ends_at' => null]);

        $announcement = match ($case) {
            'no overlap' => AnnouncementTestData::factory()->asDialog()->createOne(['starts_at' => '2026-06-14 09:00:00', 'ends_at' => null]),
            'notice stack' => AnnouncementTestData::factory()->createOne(['starts_at' => '2026-06-14 09:00:00', 'ends_at' => null]),
            'ended' => AnnouncementTestData::factory()->asCard()->createOne(['starts_at' => '2026-06-02 09:00:00', 'ends_at' => '2026-06-10 09:00:00']),
            default => throw new LogicException('Unknown case.'),
        };

        AnnouncementPanelPages::detail($announcement)->assertDontSee('This announcement might not be shown');
    })->with(['no overlap', 'notice stack', 'ended']);

    it('escapes the title of an overlapping announcement', function (): void {
        $announcement = AnnouncementTestData::factory()->asDialog()->createOne(['ends_at' => null]);
        AnnouncementTestData::factory()->asDialog()->createOne(['title' => ['es' => '<em>Encuesta</em>'], 'ends_at' => null]);

        AnnouncementPanelPages::detail($announcement)
            ->assertSeeHtml('&lt;em&gt;Encuesta&lt;/em&gt;')
            ->assertDontSeeHtml('<em>Encuesta</em>');
    });
});

describe('in several languages', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('shows the texts of every language in its own tab', function (): void {
        $announcement = AnnouncementTestData::factory()
            ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Scheduled maintenance', 'body' => '<p>The site is down <strong>tonight</strong>.</p>'])
            ->createOne(['title' => ['es' => 'Mantenimiento programado'], 'body' => ['es' => '<p>El sitio cae esta noche.</p>']]);

        AnnouncementPanelPages::detail($announcement)
            ->assertOk()
            ->assertSeeText('Mantenimiento programado')
            ->assertSeeText('Scheduled maintenance')
            ->assertSeeHtml('<strong>tonight</strong>')
            ->assertDontSeeText(TranslatedText::of('admin/announcements.placeholders.no_translation'));
    });

    it('says users see the original text where a language has no translation', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne(['title' => ['es' => 'Solo en español']]);

        AnnouncementPanelPages::detail($announcement)
            ->assertOk()
            ->assertSeeText('Solo en español')
            ->assertSeeText(TranslatedText::of('admin/announcements.placeholders.no_translation'));
    });
});
