<?php

namespace App\Filament\Support;

use App\Models\Client;
use App\Models\ClientNote;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/** Formulaire d'une note d'intervention (0.7.8), commun à la création et à la modification. */
final class ClientNoteForm
{
    /** @return array<int, mixed> */
    public static function components(Client $client): array
    {
        return [
            DatePicker::make('occurred_on')->label("Date de l'intervention")->native(false)->displayFormat('d/m/Y')
                ->default(now())->required(),
            TextInput::make('title')->label('Titre')->required()->maxLength(255)
                ->placeholder('Ex. : mise à jour des extensions, appel avec le client…'),
            RichEditor::make('body')->label('Contenu')
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'link'],
                    ['h3', 'bulletList', 'orderedList', 'blockquote'],
                    ['undo', 'redo'],
                ])
                ->fileAttachments(false)
                // Contenu ou document : l'un des deux (un éditeur vidé est ramené à null par Filament).
                ->required(fn (Get $get) => blank($get('attachments')))
                ->validationMessages(['required' => 'Écrivez un contenu ou joignez un document.'])
                ->helperText('Facultatif si un document est joint.')
                ->columnSpanFull(),
            FileUpload::make('attachments')->label('Documents')
                ->multiple()->appendFiles()->reorderable()
                ->disk(ClientNote::DISK)->directory('notes/'.$client->id)->visibility('private')
                ->storeFileNamesIn('attachment_names')
                ->acceptedFileTypes(ClientNote::ACCEPTED)
                ->maxSize(ClientNote::uploadLimitKb())
                ->downloadable()->openable()
                ->helperText('PDF, Word, Excel, PowerPoint, OpenDocument, images, CSV, ZIP ou e-mail ; '
                    .ClientNote::formatSize(ClientNote::uploadLimitKb() * 1024).' au plus par fichier.')
                ->columnSpanFull(),
            Select::make('task_id')->label('Tâche liée')->placeholder('Aucune')
                ->options(fn () => $client->tasks()->orderByRaw('closed_at IS NOT NULL')->orderByDesc('created_at')
                    ->limit(200)->pluck('name', 'id'))
                ->searchable()
                ->helperText('Facultatif.'),
        ];
    }

    /** @return array<string, mixed> */
    public static function data(ClientNote $note): array
    {
        return $note->only(['occurred_on', 'title', 'body', 'attachments', 'attachment_names', 'task_id']);
    }
}
