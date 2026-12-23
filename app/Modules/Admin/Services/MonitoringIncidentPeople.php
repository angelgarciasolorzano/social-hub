<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;

/**
 * How the incident pages show a person who took part in an incident: the name, the profile picture (the project's
 * default one when the person has none) and the link to the profile, only for whoever may view users. A person whose
 * account was deleted keeps no picture and no link. Load the users with their `media` to read the pictures without a
 * query per person.
 *
 * @phpstan-type IncidentPerson array{name: string, pictureUrl: string|null, url: string|null, isDeleted: bool}
 */
final readonly class MonitoringIncidentPeople
{
    /**
     * The given person as the incident pages show them, or a deleted account when the user no longer exists.
     *
     * @return IncidentPerson
     */
    public static function of(?User $user): array
    {
        if (! $user instanceof User) {
            return [
                'name' => TranslatedText::of('admin/incidents.people.deleted_user'),
                'pictureUrl' => null,
                'url' => null,
                'isDeleted' => true,
            ];
        }

        return [
            'name' => $user->name,
            'pictureUrl' => url($user->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value())),
            'url' => UserResource::canView($user) ? UserResource::getUrl('view', ['record' => $user]) : null,
            'isDeleted' => false,
        ];
    }
}
