<?php

namespace App\Filament\Resources\ClientNotes\Pages;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Support\ClientNoteForm;
use App\Models\ClientNote;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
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

    /** Fichiers ajoutés : rejoignent les documents de la note (0.9.1). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ClientNoteForm::mergeNewDocuments($data, $this->getRecord());
    }

    protected function afterSave(): void
    {
        // La zone d'ajout se vide : les fichiers figurent désormais dans la liste des documents.
        if (filled($this->data['new_attachments'] ?? null)) {
            $this->data['new_attachments'] = [];
            $this->data['new_attachment_names'] = [];
        }
        $this->savedHash = $this->hashData();
    }

    /** Retirer un document de la liste (0.9.1) : le fichier est effacé par le modèle. */
    public function removeDocument(int $index): void
    {
        /** @var ClientNote $note */
        $note = $this->getRecord();
        $paths = array_values($note->attachments ?? []);
        $path = $paths[$index] ?? null;
        if ($path === null) {
            return;
        }

        $names = $note->attachment_names ?? [];
        unset($paths[$index], $names[$path]);
        $note->update(['attachments' => array_values($paths), 'attachment_names' => $names]);
        $this->savedAt = now()->format('G \h i');
        Notification::make()->title('Document retiré')->success()->send();
    }

    private function hashData(): string
    {
        // Les fichiers en cours d'envoi sont des objets (non sérialisables) : leur nom temporaire suffit.
        $data = $this->data ?? [];
        array_walk_recursive($data, function (&$value) {
            if (is_object($value)) {
                $value = $value::class.':'.(method_exists($value, 'getFilename') ? $value->getFilename() : spl_object_id($value));
            }
        });

        return md5(serialize($data));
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
            // 0.10.5 : favori, sans enregistrer la note ni changer « modifiée le ».
            Action::make('favorite')->hiddenLabel()->color('gray')
                ->icon(fn () => $this->getRecord()->isFavorite() ? Heroicon::Star : Heroicon::OutlinedStar)
                ->iconSize('lg')
                ->extraAttributes(fn () => ['class' => $this->getRecord()->isFavorite() ? 'gn-favorite is-on' : 'gn-favorite'])
                ->tooltip(fn () => $this->getRecord()->isFavorite() ? 'Retirer des favoris' : 'Mettre en favori')
                ->action(function () {
                    $on = $this->getRecord()->toggleFavorite();
                    Notification::make()->title($on ? 'Ajoutée aux favoris' : 'Retirée des favoris')->success()->send();
                }),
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
