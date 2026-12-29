<?php

declare(strict_types=1);

namespace App\Modules\User\Resources;

use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array. The email is only for the person themselves, never for whoever visits their profile.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($request->user()?->id === $this->id, $this->email),
            'profilePicture' => $this->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value()),
            'coverImage' => $this->getFirstMediaUrl(UserImageType::COVER_IMAGE->value()),
        ];
    }
}
