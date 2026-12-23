<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Services\MonitoringIncidentPeople;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    Storage::fake((string) config('media-library.disk_name'));
});

/**
 * The HTML of the person component for the given person.
 *
 * @param  array{name: string, pictureUrl: string|null, url: string|null, isDeleted: bool}  $person
 */
function incidentPersonHtml(array $person, ?string $description = null): string
{
    return Blade::render('<x-admin::monitoring.person :person="$person" :description="$description" />', [
        'person' => $person,
        'description' => $description,
    ]);
}

it('gives the name, the profile picture and the profile link to whoever may view users', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader);
    $user = createUserNamed('Ana López');
    $user->addMedia(UploadedFile::fake()->image('ana.jpg'))->toMediaCollection(UserImageType::PROFILE_PICTURE->value());

    $person = MonitoringIncidentPeople::of($user->fresh());

    expect($person)->toBe([
        'name' => 'Ana López',
        'pictureUrl' => url($user->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value())),
        'url' => UserResource::getUrl('view', ['record' => $user]),
        'isDeleted' => false,
    ])->and($person['pictureUrl'])->toEndWith('ana.jpg');
});

it('falls back to the default picture and leaves the link out for whoever may not view users', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $person = MonitoringIncidentPeople::of(createUserNamed('Ana López'));

    expect($person['pictureUrl'])->toBe(url(User::DEFAULT_PROFILE_PICTURE_PATH))
        ->and($person['url'])->toBeNull()
        ->and($person['isDeleted'])->toBeFalse();
});

it('shows a deleted account without a picture or a link', function (): void {
    expect(MonitoringIncidentPeople::of(null))->toBe([
        'name' => __('admin/incidents.people.deleted_user'),
        'pictureUrl' => null,
        'url' => null,
        'isDeleted' => true,
    ]);
});

it('draws the picture and the escaped name as a link only when there is one', function (): void {
    $linked = incidentPersonHtml(['name' => '<b>Ana</b>', 'pictureUrl' => 'https://example.test/ana.jpg', 'url' => 'https://example.test/users/1', 'isDeleted' => false], 'hace 1 minuto');
    $unlinked = incidentPersonHtml(['name' => 'Ana', 'pictureUrl' => 'https://example.test/ana.jpg', 'url' => null, 'isDeleted' => false]);
    $deleted = incidentPersonHtml(MonitoringIncidentPeople::of(null));

    expect($linked)->toContain('href="https://example.test/users/1"')
        ->toContain('src="https://example.test/ana.jpg"')
        ->toContain('&lt;b&gt;Ana&lt;/b&gt;')
        ->not->toContain('<b>Ana</b>')
        ->toContain('hace 1 minuto')
        ->and($unlinked)->not->toContain('<a ')
        ->and($deleted)->not->toContain('<img')
        ->not->toContain('<a ')
        ->toContain(__('admin/incidents.people.deleted_user'));
});
