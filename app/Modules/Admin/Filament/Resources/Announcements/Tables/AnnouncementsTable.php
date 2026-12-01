<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Tables;

use App\Modules\Admin\Filament\Concerns\ConstrainsAnnouncementSubmissionReview;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\ApproveAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\PreviewAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\RejectAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\SubmitAnnouncementForReviewAction;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Support\Translation\TranslatedText;
use App\User\Enums\PreferredLocale;
use App\User\Enums\UserImageType;
use App\User\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;

class AnnouncementsTable
{
    use ConstrainsAnnouncementSubmissionReview;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['creator:id,name,email', 'creator.media'])
                ->with([
                    'reviews' => static function (Relation $reviewQuery): void {
                        self::constrainLatestSubmissionReview($reviewQuery);
                    },
                ]))
            ->lazyLoaded()
            ->loadingSkeleton()
            ->defaultSort('starts_at', 'desc')
            ->columns([
                ImageColumn::make('creator_picture')
                    ->label(TranslatedText::of('admin/announcements.table.creator_picture'))
                    ->state(fn (Announcement $record): ?string => $record->creator instanceof User
                        ? url($record->creator->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value()))
                        : null)
                    ->defaultImageUrl(asset(User::DEFAULT_PROFILE_PICTURE_PATH))
                    ->imageSize(40)
                    ->circular()
                    ->alt(fn (Announcement $record): string => TranslatedText::of('admin/announcements.table.creator_picture_alt', [
                        'name' => $record->creator->name ?? TranslatedText::of('admin/announcements.table.deleted_user'),
                    ])),
                TextColumn::make('creator.name')
                    ->label(TranslatedText::of('admin/announcements.fields.created_by'))
                    ->description(fn (Announcement $record): ?string => $record->creator?->email)
                    ->weight(FontWeight::Medium)
                    ->placeholder(TranslatedText::of('admin/announcements.table.deleted_user'))
                    ->url(fn (Announcement $record): ?string => $record->creator instanceof User && UserResource::canView($record->creator)
                        ? UserResource::getUrl('view', ['record' => $record->creator])
                        : null),
                TextColumn::make('title')
                    ->label(TranslatedText::of('admin/announcements.fields.title'))
                    ->description(fn (Announcement $record): string => $record->category->label())
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::searchTitle($query, $search))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::orderByTitle($query, $direction))
                    ->limit(60),
                TextColumn::make('languages')
                    ->label(TranslatedText::of('admin/announcements.table.languages'))
                    ->state(fn (): array => array_map(fn (PreferredLocale $preferredLocale): string => $preferredLocale->value, PreferredLocale::cases()))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => TranslatedText::of('admin/announcements.options.locale.'.$state))
                    ->color(fn (string $state, Announcement $record): string => \in_array($state, $record->getTranslatedLocales('title'), true) ? 'success' : 'gray')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/common.fields.status'))
                    ->state(fn (Announcement $record): ?AnnouncementStatus => self::statusForRecord($record))
                    ->badge()
                    ->formatStateUsing(fn (?AnnouncementStatus $state): ?string => self::statusLabel($state))
                    ->color(fn (?AnnouncementStatus $state): string => self::statusColor($state))
                    ->sortable(),
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/announcements.fields.type'))
                    ->badge()
                    ->formatStateUsing(fn (AnnouncementType $state): string => $state->label())
                    ->color(fn (AnnouncementType $state): string => self::typeColor($state)),
                TextColumn::make('display')
                    ->label(TranslatedText::of('admin/announcements.fields.display'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (AnnouncementDisplay $state): string => $state->label())
                    ->icon(fn (AnnouncementDisplay $state): Heroicon => self::displayIcon($state))
                    ->description(fn (Announcement $record): string => $record->audience->label()),
                TextColumn::make('starts_at')
                    ->label(TranslatedText::of('admin/announcements.table.starts'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label(TranslatedText::of('admin/announcements.table.ends'))
                    ->dateTime()
                    ->placeholder(TranslatedText::of('admin/announcements.table.no_end_date'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/announcements.filters.status'))
                    ->options(self::statusOptions()),
                SelectFilter::make('type')
                    ->label(TranslatedText::of('admin/announcements.filters.type'))
                    ->options(self::typeOptions()),
                SelectFilter::make('category')
                    ->label(TranslatedText::of('admin/announcements.fields.category'))
                    ->options(self::categoryOptions()),
                SelectFilter::make('audience')
                    ->label(TranslatedText::of('admin/announcements.filters.audience'))
                    ->options(self::audienceOptions()),
                SelectFilter::make('display')
                    ->label(TranslatedText::of('admin/announcements.filters.display'))
                    ->options(self::displayOptions()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    ActionGroup::make([
                        SubmitAnnouncementForReviewAction::make(),
                        ApproveAnnouncementAction::make(),
                        RejectAnnouncementAction::make(),
                    ])->dropdown(false),
                    ActionGroup::make([
                        PreviewAnnouncementAction::make(),
                        self::duplicateAction(),
                        self::unpublishAction(),
                    ])->dropdown(false),
                ]),
            ]);
    }

    /**
     * The badge color of each announcement type, matching how severe it is.
     */
    public static function typeColor(AnnouncementType $announcementType): string
    {
        return match ($announcementType) {
            AnnouncementType::Info => 'info',
            AnnouncementType::Warning => 'warning',
            AnnouncementType::Critical => 'danger',
        };
    }

    /**
     * Resolve an announcement's raw status without casting an unknown database value.
     */
    public static function statusForRecord(Announcement $announcement): ?AnnouncementStatus
    {
        $rawStatus = $announcement->getRawOriginal('status');

        return \is_string($rawStatus) ? AnnouncementStatus::tryFrom($rawStatus) : null;
    }

    /**
     * Translate a valid announcement status for the table badge.
     */
    public static function statusLabel(?AnnouncementStatus $announcementStatus): ?string
    {
        if (! $announcementStatus instanceof AnnouncementStatus) {
            return null;
        }

        return TranslatedText::of('admin/announcements.options.status.'.$announcementStatus->value);
    }

    /**
     * Select the badge tone from the status enum case.
     */
    public static function statusColor(?AnnouncementStatus $announcementStatus): string
    {
        return match ($announcementStatus) {
            null, AnnouncementStatus::Draft => 'gray',
            AnnouncementStatus::InReview => 'warning',
            AnnouncementStatus::Approved => 'success',
            AnnouncementStatus::Rejected => 'danger',
        };
    }

    /**
     * The icon of each presentation, shared by the table and the detail.
     */
    public static function displayIcon(AnnouncementDisplay $announcementDisplay): Heroicon
    {
        return match ($announcementDisplay) {
            AnnouncementDisplay::Toast => Heroicon::OutlinedChatBubbleBottomCenterText,
            AnnouncementDisplay::Card => Heroicon::OutlinedSparkles,
            AnnouncementDisplay::Feed => Heroicon::OutlinedNewspaper,
            AnnouncementDisplay::Dialog => Heroicon::OutlinedWindow,
            AnnouncementDisplay::Banner => Heroicon::OutlinedMegaphone,
        };
    }

    /**
     * Copy the announcement as a new one scheduled for tomorrow, then open the copy to review it.
     */
    private static function duplicateAction(): Action
    {
        return Action::make('duplicate')
            ->label(TranslatedText::of('admin/announcements.actions.duplicate'))
            ->icon(Heroicon::OutlinedSquare2Stack)
            ->authorize('replicate')
            ->requiresConfirmation()
            ->modalDescription(TranslatedText::of('admin/announcements.actions.duplicate_description'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.actions.duplicated'))
            ->action(function (Action $action, Announcement $record): void {
                $announcement = resolve(AnnouncementService::class)->duplicate($record, self::administrator());

                $action->success();
                $action->redirect(AnnouncementResource::getUrl('edit', ['record' => $announcement]));
            });
    }

    /**
     * End a running announcement now, so users stop seeing it.
     */
    private static function unpublishAction(): Action
    {
        return Action::make('unpublish')
            ->label(TranslatedText::of('admin/announcements.actions.unpublish'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->visible(fn (Announcement $record): bool => $record->isRunning())
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(TranslatedText::of('admin/announcements.actions.unpublish_description'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.actions.unpublished'))
            ->failureNotificationTitle(TranslatedText::of('admin/announcements.actions.no_longer_running'))
            ->action(function (Action $action, Announcement $record): void {
                try {
                    resolve(AnnouncementService::class)->unpublish($record, self::administrator());
                } catch (LogicException) {
                    $action->failure();

                    return;
                }

                $action->success();
            });
    }

    private static function administrator(): User
    {
        $authenticatedUser = Filament::auth()->user();

        throw_unless(
            $authenticatedUser instanceof User,
            LogicException::class,
            TranslatedText::of('admin/announcements.actions.administrator_only'),
        );

        return $authenticatedUser;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $typeOptions = [];

        foreach (AnnouncementType::cases() as $announcementType) {
            $typeOptions[$announcementType->value] = $announcementType->label();
        }

        return $typeOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $statusOptions = [];

        foreach (AnnouncementStatus::cases() as $announcementStatus) {
            $statusOptions[$announcementStatus->value] = TranslatedText::of('admin/announcements.options.status.'.$announcementStatus->value);
        }

        return $statusOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        $categoryOptions = [];

        foreach (AnnouncementCategory::cases() as $announcementCategory) {
            $categoryOptions[$announcementCategory->value] = $announcementCategory->label();
        }

        return $categoryOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function displayOptions(): array
    {
        $displayOptions = [];

        foreach (AnnouncementDisplay::cases() as $announcementDisplay) {
            $displayOptions[$announcementDisplay->value] = $announcementDisplay->label();
        }

        return $displayOptions;
    }

    /**
     * @return array<string, string>
     */
    private static function audienceOptions(): array
    {
        $audienceOptions = [];

        foreach (AnnouncementAudience::cases() as $announcementAudience) {
            $audienceOptions[$announcementAudience->value] = $announcementAudience->label();
        }

        return $audienceOptions;
    }

    /**
     * Limit the announcements to the ones whose title contains the search in any language, ignoring case.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private static function searchTitle(Builder $query, string $search): Builder
    {
        return $query->whereTranslationLike(
            'title',
            $search,
            array_map(fn (PreferredLocale $preferredLocale): string => $preferredLocale->value, PreferredLocale::cases()),
        );
    }

    /**
     * Order the announcements by their title in the panel's language, falling back to the other languages in the
     * order of the enum, so an announcement without that translation still sorts by the title it has. The JSON
     * paths are bound, so the SQL itself stays fixed.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private static function orderByTitle(Builder $query, string $direction): Builder
    {
        $locales = array_unique(array_filter(
            [app()->getLocale(), ...array_map(fn (PreferredLocale $preferredLocale): string => $preferredLocale->value, PreferredLocale::cases())],
            fn (string $locale): bool => PreferredLocale::tryFrom($locale) instanceof PreferredLocale,
        ));

        $titleExpressions = implode(', ', array_fill(0, \count($locales), 'json_unquote(json_extract(title, ?))'));
        $jsonPaths = array_values(array_map(fn (string $locale): string => '$."'.$locale.'"', $locales));

        return $query->orderByRaw(
            'coalesce('.$titleExpressions.') '.($direction === 'desc' ? 'desc' : 'asc'),
            $jsonPaths,
        );
    }
}
