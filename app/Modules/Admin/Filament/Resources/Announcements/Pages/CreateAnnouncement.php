<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Pages;

use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\ResolvesAnnouncementAdministrator;
use App\Modules\Announcement\Data\AnnouncementData;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use Filament\Resources\Pages\CreateRecord;
use Override;

class CreateAnnouncement extends CreateRecord
{
    use ResolvesAnnouncementAdministrator;

    #[Override]
    protected static string $resource = AnnouncementResource::class;

    /**
     * Create the announcement through the service, so it records its author and its audit;
     * the image field saves the image afterwards.
     *
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordCreation(array $data): Announcement
    {
        return resolve(AnnouncementService::class)->create(AnnouncementData::fromFormState($data), self::administrator());
    }
}
