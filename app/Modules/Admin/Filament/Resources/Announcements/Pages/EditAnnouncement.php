<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Pages;

use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\ResolvesAnnouncementAdministrator;
use App\Modules\Announcement\Data\AnnouncementData;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\Announcement\Services\AnnouncementService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Override;

class EditAnnouncement extends EditRecord
{
    use ResolvesAnnouncementAdministrator;

    #[Override]
    protected static string $resource = AnnouncementResource::class;

    #[Override]
    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    private ?string $imageMediaUuidBeforeSave = null;

    private ?int $submissionReviewIdBeforeSave = null;

    /**
     * Fill every language tab with its translation; Filament alone would fill each text as a single string in the
     * panel's language.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $announcement = $this->editedAnnouncement($this->getRecord());

        foreach (Announcement::TRANSLATABLE_ATTRIBUTES as $attribute) {
            $data[$attribute] = $announcement->getTranslations($attribute);
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        $announcement = $this->editedAnnouncement($this->getRecord());

        $lockedAnnouncement = Announcement::query()
            ->lockForUpdate()
            ->whereKey($announcement->getKey())
            ->firstOrFail();

        $this->imageMediaUuidBeforeSave = $lockedAnnouncement->getFirstMedia(Announcement::IMAGE_MEDIA_COLLECTION)?->uuid;
        $this->submissionReviewIdBeforeSave = $this->latestSubmissionReviewId($lockedAnnouncement);
    }

    protected function afterSave(): void
    {
        $announcement = $this->editedAnnouncement($this->getRecord());

        $announcement->refresh();

        $imageMediaUuidAfterSave = $announcement->getFirstMedia(Announcement::IMAGE_MEDIA_COLLECTION)?->uuid;

        if ($imageMediaUuidAfterSave === $this->imageMediaUuidBeforeSave) {
            return;
        }

        if ($this->latestSubmissionReviewId($announcement) !== $this->submissionReviewIdBeforeSave) {
            return;
        }

        resolve(AnnouncementService::class)->resubmitForImageChange($announcement, self::administrator());
    }

    /**
     * @return array<DeleteAction>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(function (Announcement $record): bool {
                    resolve(AnnouncementService::class)->delete($record, self::administrator());

                    return true;
                }),
        ];
    }

    /**
     * Save the changes through the service, so only real changes are audited;
     * the image field saves the image afterwards.
     *
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Announcement
    {
        return resolve(AnnouncementService::class)->update($this->editedAnnouncement($record), AnnouncementData::fromFormState($data), self::administrator());
    }

    /**
     * The record of the page as an announcement; any other model means the page is misconfigured.
     */
    private function editedAnnouncement(Model $record): Announcement
    {
        throw_unless($record instanceof Announcement, LogicException::class, 'Only announcements can be edited here.');

        return $record;
    }

    private function latestSubmissionReviewId(Announcement $announcement): ?int
    {
        $latestSubmissionReview = $announcement->reviews()
            ->reorder()
            ->whereIn('action', AnnouncementReviewAction::submissionValues())
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first(['id']);

        return $latestSubmissionReview instanceof AnnouncementReview
            ? $latestSubmissionReview->id
            : null;
    }
}
