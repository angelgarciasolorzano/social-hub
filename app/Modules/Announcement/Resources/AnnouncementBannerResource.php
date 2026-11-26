<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Resources;

use App\Modules\Announcement\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An announcement as the application banner shows it: only what the user sees, with the body
 * already sanitized. The author, audience and dates stay on the server. Every announcement can be closed:
 * the frontend keeps a user's close on the server and a guest's in the browser.
 *
 * @mixin Announcement
 */
class AnnouncementBannerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     title: string,
     *     bodyHtml: string,
     *     type: string,
     *     category: string,
     *     display: string,
     *     buttonLabel: string|null,
     *     buttonUrl: string|null,
     *     imageUrl: string|null
     * }
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $imageUrl = $this->getFirstMediaUrl(Announcement::IMAGE_MEDIA_COLLECTION);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'bodyHtml' => $this->safeBodyHtml(),
            'type' => $this->type->value,
            'category' => $this->category->value,
            'display' => $this->display->value,
            'buttonLabel' => $this->button_label,
            'buttonUrl' => $this->button_url,
            'imageUrl' => $imageUrl === '' ? null : $imageUrl,
        ];
    }
}
