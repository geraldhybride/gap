<?php

namespace App\Filament\Resources\ClientNotes\Pages;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Support\ClientNoteForm;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;

/**
 * Nouvelle note (0.9.0), sur une page entière comme la note elle-même. « ?client= » choisit le client (bouton
 * « Nouvelle note » de la fiche client). Une fois créée, la note s'ouvre sur sa page, où tout s'enregistre seul.
 */
class CreateClientNote extends CreateRecord
{
    protected static string $resource = ClientNoteResource::class;

    protected static bool $canCreateAnother = false;

    protected Width|string|null $maxContentWidth = Width::FiveExtraLarge;

    public function getTitle(): string
    {
        return 'Nouvelle note';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getBreadcrumbs(): array
    {
        return [ClientNoteResource::getUrl() => 'Notes', 'Nouvelle note'];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Créer la note');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ClientNoteForm::mergeNewDocuments($data);
    }

    protected function getRedirectUrl(): string
    {
        return ClientNoteResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Note créée : la suite s\'enregistre toute seule';
    }
}
