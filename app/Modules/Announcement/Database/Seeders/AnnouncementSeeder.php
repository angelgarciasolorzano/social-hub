<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Database\Seeders;

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Models\Role;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementReviewFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Database\Seeders\UserSeeder;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use App\Support\Seeding\WeightedRandom;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

/**
 * Sample announcements with a history over the last days, written in Spanish. What runs now is fixed, so a fresh
 * database always shows the same set: one guest banner, two toasts (a fixed one and the approved workflow example),
 * one feed card, one corner card and the dialog for users without two-factor authentication, plus one scheduled and one ended
 * announcement. The fixed running ones are also translated into English; the approved workflow toast is not, so an
 * English-speaking user sees it in its original language. Every other
 * sample already ended or was unpublished, the workflow examples cover each review status, and the duplicates are
 * drafts, as AnnouncementService::duplicate() leaves them. The users who are not administrators dismissed some of the
 * approved announcements that already started and clicked the button of some of them. It writes through factories and
 * relations, never through the service, so it records no activity; ActivityLogSeeder derives the audit.
 */
class AnnouncementSeeder extends Seeder
{
    /**
     * The title of the fixed announcement for users without two-factor authentication.
     */
    public const string TWO_FACTOR_TITLE = 'Activa la verificación en dos pasos';

    public const string GUEST_BANNER_TITLE = 'Conecta con tus amigos en social-hub';

    public const string NEWS_CARD_TITLE = 'Llegan las publicaciones con varias imágenes';

    public const string CORNER_CARD_TITLE = 'Cuéntanos qué te gustaría ver';

    public const string DRAFT_WORKFLOW_TITLE = 'Borrador de anuncio sobre nuevas funciones';

    public const string PENDING_REVIEW_WORKFLOW_TITLE = 'Nuevo aviso pendiente de revisión';

    public const string APPROVED_WORKFLOW_TITLE = 'Anuncio aprobado sobre la comunidad';

    public const string REJECTED_WORKFLOW_TITLE = 'Aviso rechazado sobre mantenimiento';

    private const string ADMIN_GUARD = 'admin';

    private const int HISTORY_DAYS = 55;

    private const int DUPLICATE_COUNT = 3;

    private const int EDITED_SHARE_PERCENT = 30;

    /**
     * How often a sample was unpublished early instead of ending on its own.
     */
    private const int UNPUBLISHED_SHARE_PERCENT = 30;

    /**
     * How often a user of the audience dismissed an announcement on its own, without following its button.
     */
    private const int DISMISSED_SHARE_PERCENT = 35;

    /**
     * How often a user of the audience followed the button of an announcement that has one.
     */
    private const int CLICKED_SHARE_PERCENT = 20;

    /**
     * The presentations whose button also closes the announcement, so every click there comes with a dismissal.
     */
    private const array DISPLAYS_CLOSED_BY_BUTTON = [
        AnnouncementDisplay::Card,
        AnnouncementDisplay::Feed,
        AnnouncementDisplay::Dialog,
    ];

    private const array SAMPLE_ANNOUNCEMENTS = [
        ['title' => 'Revisa tus dispositivos de confianza', 'body' => '<p>Te recomendamos revisar los dispositivos que recuerdan tu sesión y revocar los que ya no uses.</p>', 'type' => 'info', 'category' => 'security', 'audience' => 'authenticated', 'button' => ['label' => 'Ver dispositivos', 'url' => '/setting/trusted-devices']],
        ['title' => 'Actualiza tu perfil', 'body' => '<p>Agrega una biografía y una foto para que tus amigos te reconozcan.</p>', 'type' => 'info', 'category' => 'community', 'audience' => 'authenticated', 'button' => ['label' => 'Editar perfil', 'url' => '/setting/profile']],
        ['title' => 'Nuevo modo oscuro', 'body' => '<p>Ya puedes elegir el <strong>modo oscuro</strong> desde las preferencias de apariencia.</p>', 'type' => 'info', 'category' => 'feature', 'audience' => 'all', 'button' => ['label' => 'Probarlo', 'url' => '/setting/appearance']],
        ['title' => 'Lentitud al cargar imágenes', 'body' => '<p>Algunas imágenes tardan más de lo normal en cargar. Estamos trabajando en ello.</p>', 'type' => 'warning', 'category' => 'maintenance', 'audience' => 'all'],
        ['title' => 'Intentos de phishing', 'body' => '<p>Nunca te pediremos tu contraseña por correo. Si recibes un mensaje así, <em>no respondas</em>.</p>', 'type' => 'critical', 'category' => 'security', 'audience' => 'all'],
        ['title' => 'Cambios en la política de privacidad', 'body' => '<p>Actualizamos la política de privacidad para explicar mejor qué datos guardamos y por cuánto tiempo.</p>', 'type' => 'info', 'category' => 'community', 'audience' => 'all', 'button' => ['label' => 'Leer la política', 'url' => 'https://example.com/privacidad']],
        ['title' => 'Comentarios temporalmente desactivados', 'body' => '<p>Durante la actualización no se podrán publicar comentarios nuevos.</p>', 'type' => 'warning', 'category' => 'maintenance', 'audience' => 'authenticated'],
        ['title' => 'Bienvenida a la nueva versión', 'body' => '<p>Renovamos el inicio para que encuentres antes las publicaciones de tus amigos.</p>', 'type' => 'info', 'category' => 'feature', 'audience' => 'all'],
        ['title' => 'Protege tu cuenta', 'body' => '<p>Las cuentas sin verificación en dos pasos son las más expuestas a accesos no autorizados.</p>', 'type' => 'warning', 'category' => 'security', 'audience' => 'without_two_factor', 'button' => ['label' => 'Configurar', 'url' => '/setting/two-factor-authentication']],
        ['title' => 'Mantenimiento de la base de datos', 'body' => '<p>El domingo de madrugada el sitio estará en modo de solo lectura durante una hora.</p>', 'type' => 'warning', 'category' => 'maintenance', 'audience' => 'all'],
        ['title' => 'Incidente de seguridad resuelto', 'body' => '<p>Detectamos y corregimos un fallo que afectaba a los enlaces de recuperación de contraseña.</p>', 'type' => 'critical', 'category' => 'security', 'audience' => 'authenticated'],
        ['title' => 'Encuesta de satisfacción', 'body' => '<p>Cuéntanos qué te gustaría mejorar. Solo te tomará dos minutos.</p>', 'type' => 'info', 'category' => 'community', 'audience' => 'authenticated', 'button' => ['label' => 'Responder', 'url' => 'https://example.com/encuesta']],
        ['title' => 'Límite de publicaciones por día', 'body' => '<p>Para frenar el spam, cada cuenta podrá publicar como máximo <strong>50 veces al día</strong>.</p>', 'type' => 'warning', 'category' => 'community', 'audience' => 'authenticated'],
        ['title' => 'Navegadores antiguos', 'body' => '<p>Dejaremos de dar soporte a navegadores de más de dos años. Actualiza el tuyo para seguir usando el sitio.</p>', 'type' => 'info', 'category' => 'maintenance', 'audience' => 'all'],
        ['title' => 'Corte de servicio programado', 'body' => '<p>Nuestro proveedor hará trabajos en la red. Puede haber cortes breves durante la madrugada.</p>', 'type' => 'critical', 'category' => 'maintenance', 'audience' => 'all'],
    ];

    /**
     * Seed the announcements once; a database that already has announcements is left alone.
     */
    public function run(): void
    {
        if (Announcement::query()->exists()) {
            return;
        }

        $administrators = $this->administrators();

        $this->seedFixedAnnouncements($administrators);

        $sampleAnnouncements = [];

        foreach (collect(self::SAMPLE_ANNOUNCEMENTS)->shuffle() as $sampleAnnouncement) {
            $sampleAnnouncements[] = $this->seedSampleAnnouncement($sampleAnnouncement, $administrators);
        }

        $this->seedDuplicates($sampleAnnouncements, $administrators);
        $this->seedReviewWorkflowExamples($administrators);
        $this->seedDismissalsAndClicks($administrators);
    }

    /**
     * The fixed announcements: the guest banner, a maintenance toast, a feed card, a corner card and the dialog for users without
     * two-factor authentication run now; the community rules are scheduled and the mail outage already ended.
     *
     * @param  Collection<int, User>  $administrators
     */
    private function seedFixedAnnouncements(Collection $administrators): void
    {
        $now = CarbonImmutable::now();

        $this->announcementFactory($administrators)
            ->asBanner()
            ->ofType(AnnouncementType::Info)
            ->ofCategory(AnnouncementCategory::Feature)
            ->createOne([
                'title' => $this->inSpanishAndEnglish(self::GUEST_BANNER_TITLE, 'Connect with your friends on social-hub'),
                'body' => $this->inSpanishAndEnglish(
                    '<p>Envía solicitudes de amistad y mira en tu inicio lo que publican tus amigos.</p>',
                    '<p>Send friend requests and see what your friends post on your home page.</p>',
                ),
                'button_label' => $this->inSpanishAndEnglish('Crear cuenta', 'Create account'),
                'button_url' => '/register',
                ...$this->dates($now->subDays(2), $now->subDay(), $now->addWeeks(2)),
            ]);

        $this->announcementFactory($administrators)
            ->ofType(AnnouncementType::Warning)
            ->ofCategory(AnnouncementCategory::Maintenance)
            ->forAudience(AnnouncementAudience::All)
            ->createOne([
                'title' => $this->inSpanishAndEnglish('Mantenimiento programado del sitio', 'Scheduled site maintenance'),
                'body' => $this->inSpanishAndEnglish(
                    '<p>El <strong>sábado a las 22:00</strong> haremos un mantenimiento de dos horas. Guarda tus cambios antes de esa hora.</p>',
                    '<p>On <strong>Saturday at 10 p.m.</strong> the site will be under maintenance for two hours. Save your changes before then.</p>',
                ),
                ...$this->dates($now->subDays(2), $now->subDay(), $now->addDays(4)),
            ]);

        $this->announcementFactory($administrators)
            ->asFeedCard()
            ->ofType(AnnouncementType::Info)
            ->ofCategory(AnnouncementCategory::Feature)
            ->forAudience(AnnouncementAudience::Authenticated)
            ->createOne([
                'title' => $this->inSpanishAndEnglish(self::NEWS_CARD_TITLE, 'Posts with several images are coming'),
                'body' => $this->inSpanishAndEnglish(
                    '<p>Muy pronto podrás adjuntar <em>varias imágenes</em> en una misma publicación.</p>',
                    '<p>Soon you will be able to attach <em>several images</em> to a single post.</p>',
                ),
                'button_label' => $this->inSpanishAndEnglish('Ir al inicio', 'Go to home'),
                'button_url' => '/home',
                ...$this->dates($now->subDay(), $now->subHours(6), $now->addDays(9)),
            ]);

        $this->announcementFactory($administrators)
            ->asCard()
            ->ofType(AnnouncementType::Info)
            ->ofCategory(AnnouncementCategory::Community)
            ->forAudience(AnnouncementAudience::Authenticated)
            ->createOne([
                'title' => $this->inSpanishAndEnglish(self::CORNER_CARD_TITLE, 'Tell us what you would like to see'),
                'body' => $this->inSpanishAndEnglish(
                    '<p>Responde una encuesta de dos minutos <strong>antes del viernes</strong> y ayúdanos a elegir la próxima función.</p>',
                    '<p>Answer a two-minute survey <strong>before Friday</strong> and help us choose the next feature.</p>',
                ),
                'button_label' => $this->inSpanishAndEnglish('Responder', 'Answer'),
                'button_url' => 'https://example.com/encuesta',
                ...$this->dates($now->subDay(), $now->subHours(3), $now->addDays(4)),
            ]);

        $this->announcementFactory($administrators)
            ->asDialog()
            ->ofType(AnnouncementType::Critical)
            ->ofCategory(AnnouncementCategory::Security)
            ->forAudience(AnnouncementAudience::WithoutTwoFactor)
            ->createOne([
                'title' => $this->inSpanishAndEnglish(self::TWO_FACTOR_TITLE, 'Turn on two-step verification'),
                'body' => $this->inSpanishAndEnglish(
                    '<p>Protege tu cuenta con un segundo factor: aunque alguien conozca tu contraseña, no podrá entrar sin tu teléfono.</p>',
                    '<p>Protect your account with a second factor: even if someone knows your password, they cannot sign in without your phone.</p>',
                ),
                'button_label' => $this->inSpanishAndEnglish('Activar ahora', 'Turn on now'),
                'button_url' => '/setting/two-factor-authentication',
                ...$this->dates($now->subDays(4), $now->subDays(3), null),
            ]);

        $this->announcementFactory($administrators)
            ->ofType(AnnouncementType::Info)
            ->ofCategory(AnnouncementCategory::Community)
            ->forAudience(AnnouncementAudience::Authenticated)
            ->createOne([
                'title' => 'Nuevas reglas de la comunidad',
                'body' => '<p>Actualizamos las reglas de la comunidad. Los cambios principales son:</p><ul><li>Más claridad sobre el contenido permitido.</li><li>Nuevos motivos de suspensión.</li></ul>',
                ...$this->dates($now->subDay(), $now->addDays(2), $now->addDays(9)),
            ]);

        $this->announcementFactory($administrators)
            ->ofType(AnnouncementType::Warning)
            ->ofCategory(AnnouncementCategory::Maintenance)
            ->forAudience(AnnouncementAudience::All)
            ->createOne([
                'title' => 'Interrupción del servicio de correo',
                'body' => '<p>Los correos de verificación tardaron más de lo normal. El problema ya está resuelto.</p>',
                ...$this->dates($now->subDays(11), $now->subDays(10), $now->subDays(8)),
            ]);
    }

    /**
     * One sample announcement that already ended, on its own or unpublished early: an unpublished one keeps
     * `ends_at` equal to `updated_at`, as AnnouncementService::unpublish() leaves it, and some others were edited.
     * New features are feed cards, community samples with a button corner cards, critical samples dialogs and the
     * rest toasts.
     *
     * @param  array{title: string, body: string, type: string, category: string, audience: string, button?: array{label: string, url: string}}  $sampleAnnouncement
     * @param  Collection<int, User>  $administrators
     */
    private function seedSampleAnnouncement(array $sampleAnnouncement, Collection $administrators): Announcement
    {
        $now = CarbonImmutable::now();
        [$createdAt, $startsAt, $endsAt] = $this->endedDates($now);
        $updatedAt = $createdAt;
        $announcementType = AnnouncementType::from($sampleAnnouncement['type']);
        $announcementCategory = AnnouncementCategory::from($sampleAnnouncement['category']);

        if (WeightedRandom::chance(self::UNPUBLISHED_SHARE_PERCENT)) {
            $endsAt = $startsAt->addHours(random_int(12, 5 * 24));
            $updatedAt = $endsAt;
        } elseif (WeightedRandom::chance(self::EDITED_SHARE_PERCENT)) {
            $updatedAt = $this->momentBetween($createdAt, $endsAt->subHour());
        }

        return $this->announcementFactory($administrators)
            ->ofType($announcementType)
            ->ofCategory($announcementCategory)
            ->forAudience(AnnouncementAudience::from($sampleAnnouncement['audience']))
            ->createOne([
                'display' => match (true) {
                    $announcementCategory === AnnouncementCategory::Feature => AnnouncementDisplay::Feed,
                    $announcementCategory === AnnouncementCategory::Community && isset($sampleAnnouncement['button']) => AnnouncementDisplay::Card,
                    $announcementType === AnnouncementType::Critical => AnnouncementDisplay::Dialog,
                    default => AnnouncementDisplay::Toast,
                },
                'title' => $sampleAnnouncement['title'],
                'body' => $sampleAnnouncement['body'],
                'button_label' => $sampleAnnouncement['button']['label'] ?? null,
                'button_url' => $sampleAnnouncement['button']['url'] ?? null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);
    }

    /**
     * Copy a few announcements as AnnouncementService::duplicate() does: the same content as a draft, starting the day
     * after the copy was made and without end date, so no copy is ever shown.
     *
     * @param  list<Announcement>  $sampleAnnouncements
     * @param  Collection<int, User>  $administrators
     */
    private function seedDuplicates(array $sampleAnnouncements, Collection $administrators): void
    {
        $now = CarbonImmutable::now();
        $sources = collect($sampleAnnouncements)
            ->filter(fn (Announcement $announcement): bool => $announcement->created_at?->isBefore($now->subDays(3)) ?? false)
            ->shuffle()
            ->take(self::DUPLICATE_COUNT);

        foreach ($sources as $source) {
            $copiedAt = $this->momentBetween($source->created_at ?? $now, $now->subDay());

            $this->announcementFactory($administrators)
                ->withStatus(AnnouncementStatus::Draft)
                ->createOne([
                    ...$source->only(['title', 'body', 'type', 'category', 'audience', 'display', 'button_label', 'button_url']),
                    'starts_at' => $copiedAt->addDay(),
                    'ends_at' => null,
                    'created_at' => $copiedAt,
                    'updated_at' => $copiedAt,
                ]);
        }
    }

    /**
     * Seed one example for each workflow status and record each completed transition.
     *
     * @param  Collection<int, User>  $administrators
     */
    private function seedReviewWorkflowExamples(Collection $administrators): void
    {
        $now = CarbonImmutable::now();
        $author = $administrators->first();
        $reviewer = $administrators->get(1);

        $this->seedWorkflowAnnouncement(
            $administrators,
            $author,
            AnnouncementStatus::Draft,
            self::DRAFT_WORKFLOW_TITLE,
            '<p>Este borrador todavía no se ha enviado para revisión.</p>',
            AnnouncementCategory::Feature,
            $now->subDays(2),
        );

        $pendingAnnouncement = $this->seedWorkflowAnnouncement(
            $administrators,
            $author,
            AnnouncementStatus::InReview,
            self::PENDING_REVIEW_WORKFLOW_TITLE,
            '<p>Este anuncio espera la decisión de una persona revisora.</p>',
            AnnouncementCategory::Community,
            $now->subDays(6),
            $now->subDays(5),
        );

        $this->recordReview(
            $pendingAnnouncement,
            AnnouncementReviewAction::Submitted,
            $author,
            null,
            $now->subDays(5),
        );

        $approvedAnnouncement = $this->seedWorkflowAnnouncement(
            $administrators,
            $author,
            AnnouncementStatus::Approved,
            self::APPROVED_WORKFLOW_TITLE,
            '<p>Este anuncio completó el flujo de aprobación.</p>',
            AnnouncementCategory::Community,
            $now->subDays(10),
            $now->subDays(8),
        );

        $this->recordReview($approvedAnnouncement, AnnouncementReviewAction::Submitted, $author, null, $now->subDays(9));

        $this->recordReview(
            $approvedAnnouncement,
            AnnouncementReviewAction::Approved,
            $reviewer,
            'El contenido está listo para publicarse.',
            $now->subDays(8),
        );

        $rejectedAnnouncement = $this->seedWorkflowAnnouncement(
            $administrators,
            $author,
            AnnouncementStatus::Rejected,
            self::REJECTED_WORKFLOW_TITLE,
            '<p>Este anuncio necesita cambios antes de publicarse.</p>',
            AnnouncementCategory::Maintenance,
            $now->subDays(8),
            $now->subDays(6),
        );

        $this->recordReview($rejectedAnnouncement, AnnouncementReviewAction::Submitted, $author, null, $now->subDays(7));
        $this->recordReview(
            $rejectedAnnouncement,
            AnnouncementReviewAction::Rejected,
            $reviewer,
            'Aclara la fecha y el impacto del mantenimiento.',
            $now->subDays(6),
        );
    }

    /**
     * Create a workflow example with the given author and approval state.
     *
     * @param  Collection<int, User>  $administrators
     */
    private function seedWorkflowAnnouncement(
        Collection $administrators,
        ?User $user,
        AnnouncementStatus $announcementStatus,
        string $title,
        string $body,
        AnnouncementCategory $announcementCategory,
        CarbonImmutable $createdAt,
        ?CarbonImmutable $updatedAt = null,
    ): Announcement {
        $announcementFactory = $this->announcementFactory($administrators);
        $announcementFactory = $user instanceof User
            ? $announcementFactory->createdBy($user)
            : $announcementFactory->state(['created_by' => null]);

        return $announcementFactory
            ->withStatus($announcementStatus)
            ->createOne([
                'title' => $title,
                'body' => $body,
                'type' => AnnouncementType::Info,
                'category' => $announcementCategory,
                'audience' => AnnouncementAudience::All,
                'display' => AnnouncementDisplay::Toast,
                'starts_at' => $createdAt->addDay(),
                'ends_at' => $createdAt->addMonth(),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt ?? $createdAt,
            ]);
    }

    /**
     * The dismissals and button clicks of the users who are not administrators, on the approved announcements that
     * already started and are not the guest banner. Nothing is seeded when there are no such users.
     *
     * @param  Collection<int, User>  $administrators
     */
    private function seedDismissalsAndClicks(Collection $administrators): void
    {
        $users = User::query()->whereKeyNot($administrators->modelKeys())->get();

        if ($users->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::now();

        Announcement::query()
            ->approved()
            ->where('starts_at', '<=', $now)
            ->where('display', '!=', AnnouncementDisplay::Banner->value)
            ->get()
            ->each(function (Announcement $announcement) use ($users, $now): void {
                $this->seedDismissalsAndClicksOf($announcement, $this->audienceOf($announcement, $users), $now);
            });
    }

    /**
     * Dismiss the announcement and follow its button for some users of its audience, between its start and now, or its
     * end when it already ended. A click on a presentation whose button closes it is also its dismissal, at the same
     * moment; in the toast stack the button does not close the announcement, so clicks and dismissals are independent.
     *
     * @param  Collection<int, User>  $audience
     */
    private function seedDismissalsAndClicksOf(Announcement $announcement, Collection $audience, CarbonImmutable $now): void
    {
        $latestMoment = $announcement->ends_at?->isBefore($now) === true ? $announcement->ends_at : $now;
        $hasButton = $announcement->hasButton();
        $buttonCloses = \in_array($announcement->display, self::DISPLAYS_CLOSED_BY_BUTTON, true);
        $dismissals = [];
        $clicks = [];

        foreach ($audience as $user) {
            if ($hasButton && WeightedRandom::chance(self::CLICKED_SHARE_PERCENT)) {
                $clickedAt = $this->momentBetween($announcement->starts_at, $latestMoment);
                $clicks[$user->id] = ['created_at' => $clickedAt];

                if ($buttonCloses) {
                    $dismissals[$user->id] = ['created_at' => $clickedAt];

                    continue;
                }
            }

            if (WeightedRandom::chance(self::DISMISSED_SHARE_PERCENT)) {
                $dismissals[$user->id] = ['created_at' => $this->momentBetween($announcement->starts_at, $latestMoment)];
            }
        }

        $announcement->dismissedBy()->attach($dismissals);
        $announcement->clickedBy()->attach($clicks);
    }

    /**
     * The users the announcement is meant for: everyone, or only those without two-factor authentication.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function audienceOf(Announcement $announcement, Collection $users): Collection
    {
        if ($announcement->audience !== AnnouncementAudience::WithoutTwoFactor) {
            return $users;
        }

        return $users->reject(fn (User $user): bool => $user->hasEnabledTwoFactorAuthentication());
    }

    /**
     * A text in Spanish, the language every seeded announcement is written in, with its English translation.
     *
     * @return array<string, string>
     */
    private function inSpanishAndEnglish(string $spanishText, string $englishText): array
    {
        return [
            PreferredLocale::SPANISH->value => $spanishText,
            PreferredLocale::ENGLISH->value => $englishText,
        ];
    }

    /**
     * Append a review history record without creating an activity log entry.
     */
    private function recordReview(
        Announcement $announcement,
        AnnouncementReviewAction $announcementReviewAction,
        ?User $user,
        ?string $comment,
        CarbonImmutable $createdAt,
    ): void {
        /** @var AnnouncementReviewFactory $announcementReviewFactory */
        $announcementReviewFactory = AnnouncementReview::factory();

        $announcementReviewFactory->for($announcement)->createOne([
            'action' => $announcementReviewAction,
            'comment' => $comment,
            'reviewed_by' => $user?->id,
            'created_at' => $createdAt,
        ]);
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable}
     */
    private function endedDates(CarbonImmutable $now): array
    {
        $createdAt = $now->subDays(random_int(20, self::HISTORY_DAYS));
        $startsAt = $createdAt->addHours(random_int(1, 3 * 24));

        return [$createdAt, $startsAt, $startsAt->addDays(random_int(2, 10))];
    }

    /**
     * The `starts_at`, `ends_at`, `created_at` and `updated_at` of an announcement that was never edited.
     *
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable|null, created_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    private function dates(CarbonImmutable $createdAt, CarbonImmutable $startsAt, ?CarbonImmutable $endsAt): array
    {
        return ['starts_at' => $startsAt, 'ends_at' => $endsAt, 'created_at' => $createdAt, 'updated_at' => $createdAt];
    }

    /**
     * A random moment between the two dates, or the first one when they are in the wrong order.
     */
    private function momentBetween(CarbonImmutable $earliest, CarbonImmutable $latest): CarbonImmutable
    {
        $minutes = (int) $earliest->diffInMinutes($latest, absolute: false);

        return $minutes <= 1 ? $earliest : $earliest->addMinutes(random_int(1, $minutes));
    }

    /**
     * The seeded administrators (none when the authorization catalog was not seeded).
     *
     * @return Collection<int, User>
     */
    private function administrators(): Collection
    {
        $adminRoleExists = Role::query()
            ->where('name', AdminRole::Admin->value)
            ->where('guard_name', self::ADMIN_GUARD)
            ->exists();

        if (! $adminRoleExists) {
            return new Collection;
        }

        return User::query()->role(AdminRole::Admin->value, self::ADMIN_GUARD)->get();
    }

    /**
     * The announcement factory credited to Angel when he is an administrator, otherwise to a random administrator,
     * otherwise to nobody.
     *
     * @param  Collection<int, User>  $administrators
     */
    private function announcementFactory(Collection $administrators): AnnouncementFactory
    {
        /** @var AnnouncementFactory $factory */
        $factory = Announcement::factory();

        $author = WeightedRandom::chance(50)
            ? $administrators->firstWhere('email', UserSeeder::TEST_USER_EMAIL)
            : null;
        $author ??= $administrators->isEmpty() ? null : $administrators->random();

        return $author instanceof User ? $factory->createdBy($author) : $factory->state(['created_by' => null]);
    }
}
