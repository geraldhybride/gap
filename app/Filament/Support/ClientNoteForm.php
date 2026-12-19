<?php

namespace App\Filament\Support;

use App\Models\Client;
use App\Models\ClientNote;
use App\Models\Task;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Formulaire d'une note d'intervention (0.7.8), commun à la création et à la modification. Depuis la fiche client
 * ($client donné) le client est fixé ; depuis la rubrique Notes (0.7.9, $client null) il se choisit en tête.
 */
final class ClientNoteForm
{
    /** @return array<int, mixed> */
    public static function components(?Client $client = null): array
    {
        $clientId = fn (Get $get): ?int => $client?->id ?? (filled($get('client_id')) ? (int) $get('client_id') : null);

        return [
            ...($client ? [] : [
                Select::make('client_id')->label('Client')->required()
                    ->options(fn () => Client::query()->ordered()->pluck('name', 'id'))
                    ->searchable()->preload()
                    ->live()
                    // Les tâches liées appartiennent au client : changer de client les efface.
                    ->afterStateUpdated(fn (Set $set) => $set('task_ids', [])),
            ]),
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
                ->disk(ClientNote::DISK)->directory(fn (Get $get) => 'notes/'.($clientId($get) ?? 'sans-client'))->visibility('private')
                ->storeFileNamesIn('attachment_names')
                ->acceptedFileTypes(ClientNote::ACCEPTED)
                ->maxSize(ClientNote::uploadLimitKb())
                ->downloadable()->openable()
                ->helperText('PDF, Word, Excel, PowerPoint, OpenDocument, images, CSV, ZIP ou e-mail ; '
                    .ClientNote::formatSize(ClientNote::uploadLimitKb() * 1024).' au plus par fichier.')
                ->columnSpanFull(),
            Select::make('task_ids')->label('Tâches liées')->placeholder('Aucune')->multiple()
                ->options(fn (Get $get) => ($id = $clientId($get))
                    ? Task::query()->where('client_id', $id)->orderByRaw('closed_at IS NOT NULL')->orderByDesc('created_at')
                        ->limit(200)->pluck('name', 'id')
                    : [])
                // Modification depuis la rubrique Notes : liens lus sur la note.
                ->afterStateHydrated(function (Select $component, $state, $record) {
                    if ($state === null && $record instanceof ClientNote) {
                        $component->state($record->tasks()->pluck('tasks.id')->all());
                    }
                })
                ->searchable()
                ->helperText('Facultatif. Une note peut concerner plusieurs tâches.'),
        ];
    }

    /** @return array<string, mixed> */
    public static function data(ClientNote $note): array
    {
        return [
            ...$note->only(['occurred_on', 'title', 'body', 'attachments', 'attachment_names']),
            'task_ids' => $note->tasks()->pluck('tasks.id')->all(),
        ];
    }
}
