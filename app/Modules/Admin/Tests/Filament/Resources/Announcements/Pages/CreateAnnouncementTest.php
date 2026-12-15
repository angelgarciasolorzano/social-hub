<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The create page with a valid announcement filled in, with the given fields replaced.
 *
 * @param  array<string, mixed>  $overrides
 * @return Testable<CreateAnnouncement>
 */
function filledCreateAnnouncementPage(array $overrides = []): Testable
{
    $state = [
        'source_locale' => PreferredLocale::SPANISH->value,
        'title.es' => 'Mantenimiento programado',
        'body.es' => '<p>El sitio estará en mantenimiento esta noche.</p>',
        'type' => AnnouncementType::Warning->value,
        'audience' => AnnouncementAudience::Authenticated->value,
        'starts_at' => now()->subHour()->format('Y-m-d H:i:s'),
        'ends_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ...$overrides,
    ];

    $testable = Livewire::test(CreateAnnouncement::class);

    foreach ($state as $field => $value) {
        $testable->set('data.'.$field, $value);
    }

    return $testable;
}

/**
 * The form fields that make an announcement invalid in the given way.
 *
 * @return array<string, mixed>
 */
function invalidAnnouncementFormOverrides(string $invalidCase): array
{
    $withButton = ['has_button' => true, 'button_label.es' => 'Abrir'];

    return match ($invalidCase) {
        'empty title' => ['title.es' => ''],
        'title too long' => ['title.es' => str_repeat('a', Announcement::TITLE_MAX_LENGTH + 1)],
        'empty message' => ['body.es' => ''],
        'end before start' => ['ends_at' => now()->subDay()->format('Y-m-d H:i:s')],
        'button without text' => [...$withButton, 'button_label.es' => '', 'button_url' => 'https://example.com'],
        'javascript link' => [...$withButton, 'button_url' => 'javascript:alert(1)'],
        'http link' => [...$withButton, 'button_url' => 'http://example.com'],
        'protocol-relative link' => [...$withButton, 'button_url' => '//evil.example.com'],
        'tab inside a path' => [...$withButton, 'button_url' => "/\t/evil.example.com"],
        'line break inside a path' => [...$withButton, 'button_url' => "/\n/evil.example.com"],
        'space inside a path' => [...$withButton, 'button_url' => '/ /evil.example.com'],
        'tab inside an https link' => [...$withButton, 'button_url' => "https://example.com/\testado"],
        default => throw new InvalidArgumentException("Unknown invalid case {$invalidCase}."),
    };
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('denies the create page to an administrator who can only list announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin);
    grantAdminPermissionThroughTestRole($user, AdminPermission::AdminAnnouncementsViewAny);

    Livewire::test(CreateAnnouncement::class)->assertForbidden();
});

describe('with the announcements manager role', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('creates an announcement with its image, its author and its audit', function (): void {
        Storage::fake('public');

        filledCreateAnnouncementPage([
            'image' => [UploadedFile::fake()->image('banner.jpg')],
            'has_button' => true,
            'button_label.es' => 'Ver detalles',
            'button_url' => 'https://example.com/estado',
        ])
            ->call('create')
            ->assertHasNoErrors();

        $announcement = Announcement::query()->sole();

        expect($announcement->title)->toBe('Mantenimiento programado')
            ->and($announcement->type)->toBe(AnnouncementType::Warning)
            ->and($announcement->audience)->toBe(AnnouncementAudience::Authenticated)
            ->and($announcement->button_url)->toBe('https://example.com/estado')
            ->and($announcement->created_by)->toBe(auth('admin')->id())
            ->and($announcement->getMedia(Announcement::IMAGE_MEDIA_COLLECTION))->toHaveCount(1)
            ->and($announcement->getFirstMedia(Announcement::IMAGE_MEDIA_COLLECTION)?->mime_type)->toBe('image/jpeg')
            ->and(ActivityLog::query()->where('event', ActivityLogAdminEvent::AnnouncementCreated->value)->count())->toBe(1);
    });

    it('shows the button fields only while has button is on', function (): void {
        Livewire::test(CreateAnnouncement::class)
            ->assertDontSee('Button text')
            ->set('data.has_button', true)
            ->assertSee('Button text')
            ->assertSee('Button link');
    });

    it('shows the announcement resource and form labels in the selected locale', function (
        string $locale,
        string $modelLabel,
        string $pluralModelLabel,
        string $navigationLabel,
        array $formLabels,
        array $buttonLabels,
    ): void {
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            expect(AnnouncementResource::getModelLabel())->toBe($modelLabel)
                ->and(AnnouncementResource::getPluralModelLabel())->toBe($pluralModelLabel)
                ->and(AnnouncementResource::getNavigationLabel())->toBe($navigationLabel);

            $announcementForm = Livewire::test(CreateAnnouncement::class);

            foreach ($formLabels as $formLabel) {
                $announcementForm->assertSee($formLabel);
            }

            $announcementForm->set('data.has_button', true);

            foreach ($buttonLabels as $buttonLabel) {
                $announcementForm->assertSee($buttonLabel);
            }
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English' => [
            'en',
            'announcement',
            'announcements',
            'Announcements',
            [
                'Content', 'Title', 'Message', 'Image', 'Display', 'Schedule', 'Type', 'Audience', 'Shown as',
                'Starts at', 'Ends at', 'Leave empty to keep it until it is unpublished.',
                'Category', 'Button', 'Has button',
            ],
            [
                'Button text', 'Button link',
                'An https:// address or a path of this site, such as /setting/two-factor-authentication.',
            ],
        ],
        'Spanish' => [
            'es',
            'anuncio',
            'anuncios',
            'Anuncios',
            [
                'Contenido', 'Título', 'Mensaje', 'Imagen', 'Presentación', 'Programación', 'Tipo', 'Audiencia', 'Se muestra como',
                'Fecha de inicio', 'Fecha de finalización', 'Déjalo vacío para mantenerlo publicado hasta que se desactive.',
                'Categoría', 'Botón', 'Incluir botón',
            ],
            [
                'Texto del botón', 'Enlace del botón',
                'Una dirección https:// o una ruta de este sitio, como /setting/two-factor-authentication.',
            ],
        ],
    ]);

    it('shows the localized validation message for an invalid button link', function (string $locale, string $message): void {
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $announcementForm = filledCreateAnnouncementPage(invalidAnnouncementFormOverrides('javascript link'));
            $announcementForm->call('create');
            $announcementForm->assertHasErrors(['data.button_url']);
            $announcementForm->assertSee($message);
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English' => ['en', 'The link must start with https:// or be a path of this site starting with /.'],
        'Spanish' => ['es', 'El enlace debe comenzar con https:// o ser una ruta de este sitio que comience con /.'],
    ]);

    it('translates the overlap warning for each locale and count', function (
        string $locale,
        int $overlappingCount,
        string $hint,
    ): void {
        /** @var TestCase $testCase */
        $testCase = $this;
        $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            for ($announcementIndex = 0; $announcementIndex < $overlappingCount; $announcementIndex++) {
                /** @var AnnouncementFactory $announcementFactory */
                $announcementFactory = Announcement::factory();
                $announcementFactory->asFeedCard()->createOne([
                    'title' => ['es' => 'Novedad '.($announcementIndex + 1)],
                    'starts_at' => '2026-06-14 09:00:00',
                    'ends_at' => null,
                ]);
            }

            filledCreateAnnouncementPage(['display' => AnnouncementDisplay::Feed->value])
                ->assertSeeHtml($hint);
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'one announcement in Spanish' => ['es', 1, 'Coincide en fechas con <strong>Novedad 1</strong> (desde el 14 de jun. de 2026 9:00, sin fecha de finalización). Solo se muestra un anuncio como tarjeta en el feed a la vez.'],
        'several announcements in English' => ['en', 2, 'Its dates overlap <strong>Novedad 1</strong> (from Jun 14, 2026 9:00 AM, with no end date) and 1 more announcement. Only one announcement is shown as feed card at a time.'],
        'several announcements in Spanish' => ['es', 3, 'Coincide en fechas con <strong>Novedad 1</strong> (desde el 14 de jun. de 2026 9:00, sin fecha de finalización) y 2 anuncios más.'],
    ]);

    it('accepts a path of this site as the button link', function (): void {
        filledCreateAnnouncementPage([
            'has_button' => true,
            'button_label.es' => 'Activar 2FA',
            'button_url' => '/setting/two-factor-authentication',
        ])
            ->call('create')
            ->assertHasNoErrors();

        expect(Announcement::query()->sole()->button_url)->toBe('/setting/two-factor-authentication');
    });

    it('rejects an invalid announcement without creating anything', function (string $invalidCase, string $errorField): void {
        filledCreateAnnouncementPage(invalidAnnouncementFormOverrides($invalidCase))
            ->call('create')
            ->assertHasErrors(['data.'.$errorField]);

        expect(Announcement::query()->count())->toBe(0);
    })->with([
        'empty title' => ['empty title', 'title.es'],
        'title too long' => ['title too long', 'title.es'],
        'empty message' => ['empty message', 'body.es'],
        'end before start' => ['end before start', 'ends_at'],
        'button without text' => ['button without text', 'button_label.es'],
        'javascript link' => ['javascript link', 'button_url'],
        'http link' => ['http link', 'button_url'],
        'protocol-relative link' => ['protocol-relative link', 'button_url'],
        'tab inside a path' => ['tab inside a path', 'button_url'],
        'line break inside a path' => ['line break inside a path', 'button_url'],
        'space inside a path' => ['space inside a path', 'button_url'],
        'tab inside an https link' => ['tab inside an https link', 'button_url'],
    ]);

    it('ignores the button fields once has button is switched off', function (): void {
        filledCreateAnnouncementPage([
            'has_button' => true,
            'button_label.es' => 'Ver detalles',
            'button_url' => 'javascript:alert(1)',
        ])
            ->set('data.has_button', false)
            ->call('create')
            ->assertHasNoErrors();

        $announcement = Announcement::query()->sole();

        expect($announcement->button_label)->toBeNull()
            ->and($announcement->button_url)->toBeNull();
    });

    it('saves a toast when the presentation is not touched', function (): void {
        filledCreateAnnouncementPage()
            ->call('create')
            ->assertHasNoErrors();

        expect(Announcement::query()->sole()->display)->toBe(AnnouncementDisplay::Toast);
    });

    it('suggests a dialog for a critical announcement and a toast again for any other type', function (): void {
        $testable = Livewire::test(CreateAnnouncement::class)
            ->set('data.type', AnnouncementType::Critical->value)
            ->assertSet('data.display', AnnouncementDisplay::Dialog->value);

        $testable->set('data.type', AnnouncementType::Info->value)
            ->assertSet('data.display', AnnouncementDisplay::Toast->value);
    });

    it('suggests a feed card once an image is uploaded and keeps the dialog for a critical announcement', function (): void {
        Storage::fake('public');

        Livewire::test(CreateAnnouncement::class)
            ->set('data.image', [UploadedFile::fake()->image('banner.jpg')])
            ->assertSet('data.display', AnnouncementDisplay::Feed->value)
            ->set('data.type', AnnouncementType::Critical->value)
            ->assertSet('data.display', AnnouncementDisplay::Dialog->value)
            ->set('data.type', AnnouncementType::Info->value)
            ->assertSet('data.display', AnnouncementDisplay::Feed->value);
    });

    it('does not change a presentation the administrator picked when an image is uploaded', function (): void {
        Storage::fake('public');

        Livewire::test(CreateAnnouncement::class)
            ->set('data.display', AnnouncementDisplay::Toast->value)
            ->set('data.image', [UploadedFile::fake()->image('banner.jpg')])
            ->assertSet('data.display', AnnouncementDisplay::Toast->value)
            ->assertSee('look best as a feed or corner card');
    });

    it('saves the chosen category and a new feature when none is chosen', function (): void {
        filledCreateAnnouncementPage(['category' => AnnouncementCategory::Maintenance->value])
            ->call('create')
            ->assertHasNoErrors();

        filledCreateAnnouncementPage(['title.es' => 'Otro anuncio'])
            ->call('create')
            ->assertHasNoErrors();

        expect(Announcement::query()->whereJsonContainsLocale('title', 'es', 'Mantenimiento programado')->sole()->category)->toBe(AnnouncementCategory::Maintenance)
            ->and(Announcement::query()->whereJsonContainsLocale('title', 'es', 'Otro anuncio')->sole()->category)->toBe(AnnouncementCategory::Feature);
    });

    it('saves a banner for everyone even when another audience was chosen before', function (): void {
        filledCreateAnnouncementPage()
            ->assertSet('data.audience', AnnouncementAudience::Authenticated->value)
            ->set('data.display', AnnouncementDisplay::Banner->value)
            ->assertSet('data.audience', AnnouncementAudience::All->value)
            ->assertSee('Only guests see the banner')
            ->call('create')
            ->assertHasNoErrors();

        $announcement = Announcement::query()->sole();

        expect($announcement->display)->toBe(AnnouncementDisplay::Banner)
            ->and($announcement->audience)->toBe(AnnouncementAudience::All);
    });

    it('keeps the presentation the administrator picked when the type changes', function (): void {
        filledCreateAnnouncementPage()
            ->set('data.display', AnnouncementDisplay::Toast->value)
            ->set('data.type', AnnouncementType::Critical->value)
            ->assertSet('data.display', AnnouncementDisplay::Toast->value)
            ->call('create')
            ->assertHasNoErrors();

        expect(Announcement::query()->sole()->display)->toBe(AnnouncementDisplay::Toast);
    });

    it('warns about an announcement of the same single-slot presentation without blocking the save', function (AnnouncementDisplay $announcementDisplay): void {
        /** @var TestCase $testCase */
        $testCase = $this;
        $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

        /** @var AnnouncementFactory $factory */
        $factory = Announcement::factory();
        $factory->createOne([
            'title' => ['es' => 'Encuesta de diciembre'],
            'display' => $announcementDisplay,
            'audience' => AnnouncementAudience::All,
            'starts_at' => '2026-06-14 09:00:00',
            'ends_at' => '2026-06-20 18:00:00',
        ]);

        filledCreateAnnouncementPage([
            'display' => $announcementDisplay->value,
            'audience' => AnnouncementAudience::All->value,
        ])
            ->assertSee('This announcement might not be shown')
            ->assertSeeHtml('Its dates overlap <strong>Encuesta de diciembre</strong> (from Jun 14, 2026 9:00 AM to Jun 20, 2026 6:00 PM).')
            ->call('create')
            ->assertHasNoErrors();

        expect(Announcement::query()->where('display', $announcementDisplay)->count())->toBe(2);
    })->with([
        'corner card' => AnnouncementDisplay::Card,
        'feed card' => AnnouncementDisplay::Feed,
        'dialog' => AnnouncementDisplay::Dialog,
        'guest banner' => AnnouncementDisplay::Banner,
    ]);

    it('escapes the title of the overlapping announcement in the warning', function (): void {
        /** @var AnnouncementFactory $factory */
        $factory = Announcement::factory();
        $factory->asDialog()->active()->createOne(['title' => ['es' => '<em>Encuesta</em>'], 'ends_at' => null]);

        filledCreateAnnouncementPage(['display' => AnnouncementDisplay::Dialog->value])
            ->assertSeeHtml('<strong>&lt;em&gt;Encuesta&lt;/em&gt;</strong>')
            ->assertDontSeeHtml('<em>Encuesta</em>');
    });

    it('does not warn about the notice stack, other presentations, drafts or ended announcements', function (string $display): void {
        /** @var AnnouncementFactory $factory */
        $factory = Announcement::factory();
        $factory->asDialog()->expired()->createOne();
        $factory->asDialog()->withStatus(AnnouncementStatus::Draft)->createOne(['ends_at' => null]);
        $factory->asCard()->active()->createOne(['ends_at' => null]);
        $factory->active()->createOne(['ends_at' => null]);
        $factory->active()->createOne(['ends_at' => null]);

        filledCreateAnnouncementPage(['display' => $display])
            ->assertDontSee('This announcement might not be shown');
    })->with([
        'dialog' => AnnouncementDisplay::Dialog->value,
        'notice stack' => AnnouncementDisplay::Toast->value,
    ]);
});

describe('in several languages', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('shows a tab with a title, a message and a button text for every language of the application', function (): void {
        $testable = Livewire::test(CreateAnnouncement::class)->set('data.has_button', true);

        foreach (PreferredLocale::cases() as $preferredLocale) {
            $testable
                ->assertSeeText(TranslatedText::of('admin/announcements.options.locale.'.$preferredLocale->value))
                ->assertSeeHtml('data.title.'.$preferredLocale->value)
                ->assertSeeHtml('data.body.'.$preferredLocale->value)
                ->assertSeeHtml('data.button_label.'.$preferredLocale->value);
        }
    });

    it('writes a new announcement in the language of the administrator by default', function (PreferredLocale $preferredLocale): void {
        $administrator = auth('admin')->user();
        expect($administrator)->toBeInstanceOf(User::class);
        $administrator?->forceFill(['preferred_locale' => $preferredLocale])->save();

        expect(Livewire::test(CreateAnnouncement::class)->get('data.source_locale'))->toBe($preferredLocale->value);
    })->with(PreferredLocale::cases());

    it('saves the original texts together with a complete translation', function (): void {
        filledCreateAnnouncementPage([
            'title.en' => 'Scheduled maintenance',
            'body.en' => '<p>The site will be under maintenance tonight.</p>',
        ])
            ->call('create')
            ->assertHasNoErrors();

        $announcement = Announcement::query()->sole();

        expect($announcement->source_locale)->toBe(PreferredLocale::SPANISH)
            ->and($announcement->getTranslations('title'))->toEqual(['es' => 'Mantenimiento programado', 'en' => 'Scheduled maintenance'])
            ->and($announcement->getTranslation('body', 'en'))->toBe('<p>The site will be under maintenance tonight.</p>');
    });

    it('asks for the message of a translation that only has a title and saves nothing', function (): void {
        filledCreateAnnouncementPage(['title.en' => 'Scheduled maintenance'])
            ->call('create')
            ->assertHasErrors(['data.body.en']);

        expect(Announcement::query()->count())->toBe(0);
    });

    it('asks for the title of a translation that only has a message and saves nothing', function (): void {
        filledCreateAnnouncementPage(['body.en' => '<p>The site will be under maintenance tonight.</p>'])
            ->call('create')
            ->assertHasErrors(['data.title.en' => [TranslatedText::of('admin/announcements.form.translation_requires_title_and_body')]]);

        expect(Announcement::query()->count())->toBe(0);
    });
});
