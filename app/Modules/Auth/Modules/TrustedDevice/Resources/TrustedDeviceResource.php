<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\TrustedDevice\Resources;

use App\Modules\Auth\Models\TrustedDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/** @mixin TrustedDevice */
class TrustedDeviceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'userAgent' => $this->user_agent,
            'browser' => $this->browser,
            'browserVersion' => $this->browser_version,
            'osName' => $this->os_name,
            'osVersion' => $this->os_version,
            'isMobile' => $this->is_mobile,
            'ip' => $this->ip,
            'lastUsedAt' => $this->last_used_at?->toIso8601String(),
            'expiresAt' => $this->expires_at->toIso8601String(),
            'createdAt' => $this->created_at->toIso8601String(),
            'deletedAt' => $this->deleted_at?->toIso8601String(),
            'isActive' => $this->isActive(),
        ];
    }
}
