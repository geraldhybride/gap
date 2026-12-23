<?php

namespace App\Filament\Pages\Concerns;

use App\Models\ClientNote;
use App\Models\ProjectDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Page d'un projet : liens et documents ajoutés directement, sans note (0.14.0 ; vue filament.pages.project-documents). */
trait ManagesProjectDocuments
{
    public function addLinkAction(): Action
    {
        return Action::make('addLink')->label('Ajouter un lien')->icon(Heroicon::OutlinedLink)->color('gray')->size('sm')
            ->modalWidth('lg')->modalSubmitActionLabel('Ajouter')
            ->schema([self::urlField(), self::nameField()->placeholder('Vide : l\'adresse du site')])
            ->action(function (array $data) {
                $url = ProjectDocument::normalizeUrl($data['url']);
                $this->record->documents()->create(['url' => $url, 'name' => filled($data['name'] ?? null) ? $data['name'] : parse_url($url, PHP_URL_HOST)]);
                Notification::make()->title('Lien ajouté')->success()->send();
            });
    }

    public function addFilesAction(): Action
    {
        return Action::make('addFiles')->label('Ajouter des documents')->icon(Heroicon::OutlinedPaperClip)->color('gray')->size('sm')
            ->modalWidth('lg')->modalSubmitActionLabel('Ajouter')
            ->schema([
                FileUpload::make('files')->hiddenLabel()->required()->validationAttribute('documents')
                    ->multiple()->appendFiles()->imagePreviewHeight('90')
                    ->disk(ClientNote::DISK)->directory(fn () => 'projets/'.$this->record->id)->visibility('private')
                    ->storeFileNamesIn('names')
                    ->acceptedFileTypes(ClientNote::ACCEPTED)->maxSize(ClientNote::uploadLimitKb())
                    ->helperText('PDF, images, Word, Excel, PowerPoint, OpenDocument, texte, CSV, ZIP ou e-mail ; '
                        .ClientNote::formatSize(ClientNote::uploadLimitKb() * 1024).' au plus par fichier.'),
            ])
            ->action(function (array $data) {
                foreach ($data['files'] as $path) {
                    $this->record->documents()->create(['path' => $path, 'name' => mb_substr($data['names'][$path] ?? basename($path), 0, 255)]);
                }
                Notification::make()->title(count($data['files']) > 1 ? count($data['files']).' documents ajoutés' : 'Document ajouté')->success()->send();
            });
    }

    /** Renommer un lien ou un document, corriger l'adresse d'un lien : mountAction('editDocument', { document: id }). */
    public function editDocumentAction(): Action
    {
        return Action::make('editDocument')
            ->modalHeading(fn (array $arguments) => $this->document($arguments)->isLink() ? 'Modifier le lien' : 'Renommer le document')
            ->modalWidth('lg')->modalSubmitActionLabel('Enregistrer')
            ->fillForm(fn (array $arguments) => $this->document($arguments)->only(['name', 'url']))
            ->schema(fn (array $arguments) => [
                ...($this->document($arguments)->isLink() ? [self::urlField()] : []),
                self::nameField()->required(),
            ])
            ->action(function (array $data, array $arguments) {
                $document = $this->document($arguments);
                $document->update(['name' => $data['name']] + ($document->isLink() ? ['url' => ProjectDocument::normalizeUrl($data['url'])] : []));
            });
    }

    public function deleteDocumentAction(): Action
    {
        return Action::make('deleteDocument')
            ->requiresConfirmation()->color('danger')
            ->modalHeading(fn (array $arguments) => 'Supprimer « '.$this->document($arguments)->name.' » ?')
            ->modalDescription(fn (array $arguments) => $this->document($arguments)->isLink()
                ? 'Le lien sera retiré du projet.' : 'Le fichier sera effacé définitivement.')
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (array $arguments) {
                $this->document($arguments)->delete();
                Notification::make()->title('Supprimé')->success()->send();
            });
    }

    /** Lien ou document de CE projet seulement. */
    private function document(array $arguments): ProjectDocument
    {
        return $this->record->documents()->findOrFail($arguments['document'] ?? 0);
    }

    private static function urlField(): TextInput
    {
        return TextInput::make('url')->label('Adresse')->required()->maxLength(2000)->placeholder('https://…')->autofocus()
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                if (ProjectDocument::normalizeUrl($value) === null) {
                    $fail('Adresse web illisible : elle doit ressembler à https://www.exemple.fr/page.');
                }
            });
    }

    private static function nameField(): TextInput
    {
        return TextInput::make('name')->label('Nom')->maxLength(255);
    }
}
