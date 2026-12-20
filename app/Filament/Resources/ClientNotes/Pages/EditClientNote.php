<?php

namespace App\Filament\Resources\ClientNotes\Pages;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\ClientNote;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Une note sur sa propre page (0.9.0), à la manière de Notion : titre, bande « Propriétés » repliable, éditeur sur toute
 * la largeur, documents. Enregistrement automatique : la vue filament.notes.autosave appelle autosave() 1,5 s après la
 * dernière modification ; le bouton « Enregistrer » reste en secours.
 */
class EditClientNote extends EditRecord
{
    protected static string $resource = ClientNoteResource::class;

    protected Width|string|null $maxContentWidth = Width::FiveExtraLarge;

    /** Heure du dernier enregistrement automatique (« 16 h 05 »), ou vide. */
    public string $savedAt = '';

    /** Le dernier enregistrement automatique a échoué (champ manquant). */
    public bool $saveFailed = false;

    /** Empreinte des données enregistrées : rien n'est réécrit tant qu'elles ne changent pas. */
    public string $savedHash = '';

    /** Tâches liées : lues sur la note (table client_note_task), sinon l'enregistrement les effacerait. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['task_ids'] = $this->getRecord()->tasks()->pluck('tasks.id')->all();

        return $data;
    }

    protected function afterFill(): void
    {
        $this->savedHash = $this->hashData();
    }

    public function autosave(): void
    {
        if ($this->hashData() === $this->savedHash) {
            return;
        }

        try {
            $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
        } catch (ValidationException $exception) {
            $this->saveFailed = true;

            throw $exception;
        }

        $this->saveFailed = false;
        $this->savedHash = $this->hashData();
        $this->savedAt = now()->format('G \h i');
    }

    protected function afterSave(): void
    {
        $this->savedHash = $this->hashData();
    }

    private function hashData(): string
    {
        return md5(serialize(array_map(fn ($value) => is_object($value) ? get_class($value).spl_object_id($value) : $value, $this->data ?? [])));
    }

    public function getTitle(): string
    {
        return $this->getRecord()->title ?: 'Note';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): HtmlString
    {
        /** @var ClientNote $note */
        $note = $this->getRecord();
        $state = match (true) {
            $this->saveFailed => '<span class="gn-save is-error">Non enregistré : voir le champ signalé</span>',
            $this->savedAt !== '' => '<span class="gn-save">Enregistré à '.e($this->savedAt).'</span>',
            default => '<span class="gn-save">Enregistrement automatique</span>',
        };

        return new HtmlString('<span class="gn-page-meta"><a href="'.e(ClientResource::getUrl('view', ['record' => $note->client_id])).'#notes">'
            .e($note->client?->name).'</a> · modifiée le '.$note->updated_at?->format('d/m/Y à G \h i').' · '.$state.'</span>');
    }

    public function getBreadcrumbs(): array
    {
        return [ClientNoteResource::getUrl() => 'Notes', 'Note'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('read')->label('Lire')->icon(Heroicon::OutlinedEye)->color('gray')
                ->modalHeading(fn () => $this->getRecord()->title)->modalWidth('3xl')
                ->modalContent(fn () => view('filament.notes.read', ['note' => $this->getRecord()->fresh(['client', 'tasks'])]))
                ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
            DeleteAction::make()->label('Supprimer')
                ->modalDescription('La note et ses documents seront effacés définitivement.'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Enregistrer');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Retour aux notes');
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Note enregistrée';
    }

    public function getFooter(): ?View
    {
        return view('filament.notes.autosave');
    }
}
