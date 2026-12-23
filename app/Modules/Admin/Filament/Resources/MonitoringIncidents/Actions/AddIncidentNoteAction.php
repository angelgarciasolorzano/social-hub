<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions;

use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Services\MonitoringIncidentManager;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Adds a note to the incident's timeline with the signed-in administrator as its author, in any status. The field
 * counts its characters up to `MonitoringIncidentEvent::NOTE_MAX_LENGTH` and says under it when the note is missing
 * or too long. The note cannot be edited or deleted afterwards.
 */
class AddIncidentNoteAction
{
    public const string NOTE_FIELD = 'note';

    public static function make(): Action
    {
        $maxLength = MonitoringIncidentEvent::NOTE_MAX_LENGTH;

        return Action::make('addIncidentNote')
            ->label(TranslatedText::of('admin/incidents.note.action'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->authorize('addNote')
            ->modalIcon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(TranslatedText::of('admin/incidents.note.heading'))
            ->modalDescription(TranslatedText::of('admin/incidents.note.description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/incidents.note.confirm'))
            ->schema([
                Textarea::make(self::NOTE_FIELD)
                    ->label(TranslatedText::of('admin/incidents.note.field'))
                    ->placeholder(TranslatedText::of('admin/incidents.note.placeholder'))
                    ->rows(5)
                    ->autosize()
                    ->required()
                    ->maxLength($maxLength)
                    ->live(debounce: 500)
                    ->hint(static fn (?string $state): string => mb_strlen(trim($state ?? '')).' / '.$maxLength)
                    ->validationMessages([
                        'required' => TranslatedText::of('admin/incidents.note.validation.required'),
                        'max' => TranslatedText::of('admin/incidents.note.validation.max', ['max' => $maxLength]),
                    ]),
            ])
            ->action(static function (MonitoringIncident $record, array $data): void {
                $authenticatedUser = Filament::auth()->user();
                $note = $data[self::NOTE_FIELD] ?? null;

                try {
                    throw_unless($authenticatedUser instanceof User && \is_string($note), AuthorizationException::class);
                    resolve(MonitoringIncidentManager::class)->addNote($authenticatedUser, $record, $note);
                } catch (AuthorizationException) {
                    Notification::make()->title(TranslatedText::of('admin/incidents.not_allowed'))->danger()->send();

                    return;
                }

                Notification::make()->title(TranslatedText::of('admin/incidents.note.done'))->success()->send();
                $record->refresh();
            });
    }
}
