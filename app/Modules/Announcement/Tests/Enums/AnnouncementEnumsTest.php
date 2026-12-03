<?php

declare(strict_types=1);

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;

it('only supports the info, warning and critical types and rejects any other', function (): void {
    expect(array_column(AnnouncementType::cases(), 'value'))->toBe(['info', 'warning', 'critical'])
        ->and(fn (): AnnouncementType => AnnouncementType::from('danger'))->toThrow(ValueError::class);
});

it('only supports the all, authenticated and without two factor audiences and rejects any other', function (): void {
    expect(array_column(AnnouncementAudience::cases(), 'value'))->toBe(['all', 'authenticated', 'without_two_factor'])
        ->and(fn (): AnnouncementAudience => AnnouncementAudience::from('guests'))->toThrow(ValueError::class);
});

it('only supports the toast, corner card, feed card, dialog and banner displays and rejects any other', function (): void {
    expect(array_column(AnnouncementDisplay::cases(), 'value'))->toBe(['toast', 'card', 'feed', 'dialog', 'banner'])
        ->and(fn (): AnnouncementDisplay => AnnouncementDisplay::from('popup'))->toThrow(ValueError::class);
});

it('caps how many announcements of each display are shown at once', function (AnnouncementDisplay $announcementDisplay, int $maxVisible): void {
    expect($announcementDisplay->maxVisible())->toBe($maxVisible);
})->with([
    'toast' => [AnnouncementDisplay::Toast, 3],
    'card' => [AnnouncementDisplay::Card, 1],
    'feed' => [AnnouncementDisplay::Feed, 1],
    'dialog' => [AnnouncementDisplay::Dialog, 1],
    'banner' => [AnnouncementDisplay::Banner, 1],
]);

it('only shows the banner to guests', function (AnnouncementDisplay $announcementDisplay, bool $isForGuests): void {
    expect($announcementDisplay->isForGuests())->toBe($isForGuests);
})->with([
    'toast' => [AnnouncementDisplay::Toast, false],
    'card' => [AnnouncementDisplay::Card, false],
    'feed' => [AnnouncementDisplay::Feed, false],
    'dialog' => [AnnouncementDisplay::Dialog, false],
    'banner' => [AnnouncementDisplay::Banner, true],
]);

it('only supports the feature, maintenance, security and community categories and rejects any other', function (): void {
    expect(array_column(AnnouncementCategory::cases(), 'value'))->toBe(['feature', 'maintenance', 'security', 'community'])
        ->and(fn (): AnnouncementCategory => AnnouncementCategory::from('news'))->toThrow(ValueError::class);
});

it('only supports the draft, in review, approved and rejected statuses and rejects any other', function (): void {
    expect(array_column(AnnouncementStatus::cases(), 'value'))->toBe(['draft', 'in_review', 'approved', 'rejected'])
        ->and(fn (): AnnouncementStatus => AnnouncementStatus::from('published'))->toThrow(ValueError::class);
});

it('converts each persisted status to its matching case', function (string $value, AnnouncementStatus $announcementStatus): void {
    expect(AnnouncementStatus::from($value))->toBe($announcementStatus);
})->with([
    'draft' => ['draft', AnnouncementStatus::Draft],
    'in review' => ['in_review', AnnouncementStatus::InReview],
    'approved' => ['approved', AnnouncementStatus::Approved],
    'rejected' => ['rejected', AnnouncementStatus::Rejected],
]);

it('only supports the submitted, approved, rejected and resubmitted review actions and rejects any other', function (): void {
    expect(array_column(AnnouncementReviewAction::cases(), 'value'))->toBe(['submitted', 'approved', 'rejected', 'resubmitted'])
        ->and(fn (): AnnouncementReviewAction => AnnouncementReviewAction::from('returned'))->toThrow(ValueError::class);
});

it('converts each persisted review action to its matching case', function (string $value, AnnouncementReviewAction $announcementReviewAction): void {
    expect(AnnouncementReviewAction::from($value))->toBe($announcementReviewAction);
})->with([
    'submitted' => ['submitted', AnnouncementReviewAction::Submitted],
    'approved' => ['approved', AnnouncementReviewAction::Approved],
    'rejected' => ['rejected', AnnouncementReviewAction::Rejected],
    'resubmitted' => ['resubmitted', AnnouncementReviewAction::Resubmitted],
]);

it('lists only the submitted and resubmitted actions as submissions to review', function (): void {
    expect(AnnouncementReviewAction::submissionValues())->toBe(['submitted', 'resubmitted'])
        ->not->toContain(AnnouncementReviewAction::Approved->value)
        ->not->toContain(AnnouncementReviewAction::Rejected->value);
});

it('explains when to use each display', function (AnnouncementDisplay $announcementDisplay): void {
    expect($announcementDisplay->description())->not->toBeEmpty();
})->with(AnnouncementDisplay::cases());

it('ranks critical above warning and warning above info', function (): void {
    expect(AnnouncementType::Critical->severity())->toBeGreaterThan(AnnouncementType::Warning->severity())
        ->and(AnnouncementType::Warning->severity())->toBeGreaterThan(AnnouncementType::Info->severity());
});

it('gives every case a readable label', function (AnnouncementType|AnnouncementAudience|AnnouncementDisplay|AnnouncementCategory $case, string $label): void {
    expect($case->label())->toBe($label);
})->with([
    'info' => [AnnouncementType::Info, 'Information'],
    'warning' => [AnnouncementType::Warning, 'Warning'],
    'critical' => [AnnouncementType::Critical, 'Critical'],
    'all' => [AnnouncementAudience::All, 'Everyone'],
    'authenticated' => [AnnouncementAudience::Authenticated, 'Signed-in users'],
    'without two factor' => [AnnouncementAudience::WithoutTwoFactor, 'Users without two-factor authentication'],
    'toast' => [AnnouncementDisplay::Toast, 'Notice stack'],
    'card' => [AnnouncementDisplay::Card, 'Corner card'],
    'feed' => [AnnouncementDisplay::Feed, 'Feed card'],
    'dialog' => [AnnouncementDisplay::Dialog, 'Dialog'],
    'banner' => [AnnouncementDisplay::Banner, 'Guest banner'],
    'feature' => [AnnouncementCategory::Feature, 'New feature'],
    'maintenance' => [AnnouncementCategory::Maintenance, 'Maintenance'],
    'security' => [AnnouncementCategory::Security, 'Security'],
    'community' => [AnnouncementCategory::Community, 'Community'],
]);

it('returns announcement type labels in the selected locale', function (string $locale, AnnouncementType $announcementType, string $label): void {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        expect($announcementType->label())->toBe($label);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'info in English' => ['en', AnnouncementType::Info, 'Information'],
    'warning in English' => ['en', AnnouncementType::Warning, 'Warning'],
    'critical in English' => ['en', AnnouncementType::Critical, 'Critical'],
    'info in Spanish' => ['es', AnnouncementType::Info, 'Información'],
    'warning in Spanish' => ['es', AnnouncementType::Warning, 'Advertencia'],
    'critical in Spanish' => ['es', AnnouncementType::Critical, 'Crítico'],
]);

it('returns announcement audience labels in the selected locale', function (string $locale, AnnouncementAudience $announcementAudience, string $label): void {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        expect($announcementAudience->label())->toBe($label);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'everyone in English' => ['en', AnnouncementAudience::All, 'Everyone'],
    'signed-in users in English' => ['en', AnnouncementAudience::Authenticated, 'Signed-in users'],
    'users without two-factor in English' => ['en', AnnouncementAudience::WithoutTwoFactor, 'Users without two-factor authentication'],
    'everyone in Spanish' => ['es', AnnouncementAudience::All, 'Todos'],
    'signed-in users in Spanish' => ['es', AnnouncementAudience::Authenticated, 'Usuarios con sesión iniciada'],
    'users without two-factor in Spanish' => ['es', AnnouncementAudience::WithoutTwoFactor, 'Usuarios sin autenticación en dos pasos'],
]);

it('returns announcement display labels in the selected locale', function (string $locale, AnnouncementDisplay $announcementDisplay, string $label): void {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        expect($announcementDisplay->label())->toBe($label);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'toast in English' => ['en', AnnouncementDisplay::Toast, 'Notice stack'],
    'card in English' => ['en', AnnouncementDisplay::Card, 'Corner card'],
    'feed in English' => ['en', AnnouncementDisplay::Feed, 'Feed card'],
    'dialog in English' => ['en', AnnouncementDisplay::Dialog, 'Dialog'],
    'banner in English' => ['en', AnnouncementDisplay::Banner, 'Guest banner'],
    'toast in Spanish' => ['es', AnnouncementDisplay::Toast, 'Pila de avisos'],
    'card in Spanish' => ['es', AnnouncementDisplay::Card, 'Tarjeta en la esquina'],
    'feed in Spanish' => ['es', AnnouncementDisplay::Feed, 'Tarjeta en el feed'],
    'dialog in Spanish' => ['es', AnnouncementDisplay::Dialog, 'Diálogo'],
    'banner in Spanish' => ['es', AnnouncementDisplay::Banner, 'Barra para invitados'],
]);

it('returns announcement category labels in the selected locale', function (string $locale, AnnouncementCategory $announcementCategory, string $label): void {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        expect($announcementCategory->label())->toBe($label);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'feature in English' => ['en', AnnouncementCategory::Feature, 'New feature'],
    'maintenance in English' => ['en', AnnouncementCategory::Maintenance, 'Maintenance'],
    'security in English' => ['en', AnnouncementCategory::Security, 'Security'],
    'community in English' => ['en', AnnouncementCategory::Community, 'Community'],
    'feature in Spanish' => ['es', AnnouncementCategory::Feature, 'Novedad'],
    'maintenance in Spanish' => ['es', AnnouncementCategory::Maintenance, 'Mantenimiento'],
    'security in Spanish' => ['es', AnnouncementCategory::Security, 'Seguridad'],
    'community in Spanish' => ['es', AnnouncementCategory::Community, 'Comunidad'],
]);

it('returns announcement display descriptions in the selected locale', function (string $locale, AnnouncementDisplay $announcementDisplay, string $description): void {
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);

        expect($announcementDisplay->description())->toBe($description);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'toast description in English' => ['en', AnnouncementDisplay::Toast, 'Short text notices shown one at a time with a counter. Best for maintenance, slowdowns and quick changes; no image.'],
    'dialog description in English' => ['en', AnnouncementDisplay::Dialog, 'A window the user must close before going on. Keep it for critical notices that need an action.'],
    'toast description in Spanish' => ['es', AnnouncementDisplay::Toast, 'Avisos breves de solo texto que se muestran de uno en uno con un contador. Ideal para mantenimientos, lentitud y cambios puntuales; sin imagen.'],
    'dialog description in Spanish' => ['es', AnnouncementDisplay::Dialog, 'Ventana que el usuario debe cerrar para continuar. Resérvala para avisos críticos que piden una acción.'],
]);
