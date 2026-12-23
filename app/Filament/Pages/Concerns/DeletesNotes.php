<?php

namespace App\Filament\Pages\Concerns;

use App\Models\ClientNote;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fiche client et page d'un projet : corbeille d'une note (vue filament.pages.client-note), parmi notesQuery(). */
trait DeletesNotes
{
    /** Notes que la page peut supprimer. */
    abstract protected function notesQuery(): HasMany;

    /** Supprimer une note et ses documents : mountAction('deleteNote', { note: id }). */
    public function deleteNoteAction(): Action
    {
        $note = fn (array $arguments): ClientNote => $this->notesQuery()->findOrFail($arguments['note'] ?? 0);

        return Action::make('deleteNote')
            ->requiresConfirmation()->color('danger')
            ->modalHeading(fn (array $arguments) => 'Supprimer la note « '.$note($arguments)->title.' » ?')
            ->modalDescription('La note et ses documents seront effacés définitivement.')
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (array $arguments) use ($note) {
                $note($arguments)->delete();
                Notification::make()->title('Note supprimée')->success()->send();
            });
    }
}
