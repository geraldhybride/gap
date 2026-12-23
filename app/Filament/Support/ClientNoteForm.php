<?php

namespace App\Filament\Support;

use App\Enums\TaskState;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\Project;
use App\Models\Task;
use App\Support\NoteEditor\NoteEditorPlugin;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

/**
 * Formulaire d'une note d'intervention, sur sa propre page (0.9.0, pages Nouvelle note et note de la rubrique Notes),
 * à la manière d'une page Notion : le titre en grand, une bande « Propriétés » repliable (client, date, tâches liées),
 * l'éditeur sur toute la largeur, puis les documents. Éditeur : barre complète, images dans le texte (disque privé),
 * gestes de Notion ajoutés par NoteEditorPlugin (menu « / », cases à cocher, poignée de déplacement).
 */
final class ClientNoteForm
{
    /** Images collées ou déposées dans le texte : types et taille (Ko). */
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const IMAGE_MAX_KB = 10 * 1024;

    /** @return array<int, mixed> */
    public static function components(): array
    {
        $clientId = fn (Get $get): ?int => filled($get('client_id')) ? (int) $get('client_id') : null;

        return [
            TextInput::make('title')->hiddenLabel()->required()->maxLength(255)
                ->placeholder('Sans titre')
                ->validationAttribute('titre')
                ->extraFieldWrapperAttributes(['class' => 'gn-page-title']),
            Section::make('Propriétés')->id('note-proprietes')->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->collapsible()->persistCollapsed()->compact()
                ->extraAttributes(['class' => 'gn-props'])
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('client_id')->label('Client')->required()
                        ->options(fn () => Client::query()->ordered()->pluck('name', 'id'))
                        ->default(fn () => request()->integer('client') ?: Project::query()->whereKey(request()->integer('projet'))->value('client_id'))
                        ->searchable()->preload()
                        ->live()
                        // Les tâches liées et le projet appartiennent au client : changer de client les efface.
                        ->afterStateUpdated(function (Set $set) {
                            $set('task_ids', []);
                            $set('project_id', null);
                        }),
                    // 0.9.1 : le client d'abord, puis ses tâches actives (les tâches déjà liées restent proposées).
                    Select::make('task_ids')->label('Tâches liées')->multiple()
                        ->placeholder(fn (Get $get) => $clientId($get) ? 'Aucune' : 'Choisissez d\'abord un client')
                        ->disabled(fn (Get $get) => ! $clientId($get))
                        ->options(fn (Get $get) => ($id = $clientId($get))
                            ? Task::query()->where('client_id', $id)
                                ->where(fn ($query) => $query->whereIn('state', TaskState::open())
                                    ->orWhereIn('id', array_filter((array) $get('task_ids'))))
                                ->orderByDesc('created_at')->limit(200)->pluck('name', 'id')
                            : [])
                        ->searchable(),
                    DatePicker::make('occurred_on')->label("Date de l'intervention")->native(false)->displayFormat('d/m/Y')
                        ->default(now())->required(),
                    // 0.13.0 : projet du client ; « ?projet= » (page du projet) le choisit d'avance.
                    Select::make('project_id')->label('Projet')
                        ->options(fn (Get $get) => Project::choices($clientId($get), $get('project_id')))
                        ->default(fn () => Project::query()->whereKey(request()->integer('projet'))->value('id'))
                        ->placeholder('Aucun')->searchable()
                        ->visible(fn (Get $get) => Project::choices($clientId($get), $get('project_id')) !== [])
                        ->dehydratedWhenHidden(),
                ]),
            RichEditor::make('body')->hiddenLabel()
                ->placeholder('Écrivez ici, ou tapez « / » pour insérer un titre, une liste, des cases à cocher, un tableau…')
                ->plugins([NoteEditorPlugin::make()])
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'highlight', 'textColor', 'link'],
                    ['h1', 'h2', 'h3'],
                    ['bulletList', 'orderedList', 'taskList', 'blockquote', 'codeBlock', 'details'],
                    ['table', 'grid', 'horizontalRule', 'attachFiles'],
                    ['undo', 'redo'],
                ])
                ->fileAttachments(true)
                ->fileAttachmentsDisk(ClientNote::DISK)
                ->fileAttachmentsDirectory(fn (Get $get) => 'notes/'.($clientId($get) ?? 'sans-client').'/images')
                ->fileAttachmentsVisibility('private')
                ->fileAttachmentsAcceptedFileTypes(self::IMAGE_TYPES)
                ->fileAttachmentsMaxSize(min(self::IMAGE_MAX_KB, ClientNote::uploadLimitKb()))
                // Contenu ou document : l'un des deux (un éditeur vidé est ramené à null par Filament).
                ->required(fn (Get $get, ?ClientNote $record) => blank($get('new_attachments')) && blank($record?->attachments))
                ->validationMessages(['required' => 'Écrivez un contenu ou joignez un document.'])
                ->extraFieldWrapperAttributes(['class' => 'gn-page-editor'])
                ->columnSpanFull(),
            // 0.9.1 : documents en liste (aperçu des images, Ouvrir, Retirer), puis zone d'ajout. Les fichiers ajoutés
            // rejoignent la note à l'enregistrement (mergeNewDocuments()).
            Section::make('Documents')->icon(Heroicon::OutlinedPaperClip)->compact()
                ->extraAttributes(['class' => 'gn-docs'])
                ->schema([
                    View::make('filament.notes.documents')
                        ->viewData(fn (?ClientNote $record) => ['files' => $record?->files() ?? []]),
                    FileUpload::make('new_attachments')->label('Ajouter des documents')
                        ->multiple()->appendFiles()
                        ->imagePreviewHeight('90')
                        ->disk(ClientNote::DISK)->directory(fn (Get $get) => 'notes/'.($clientId($get) ?? 'sans-client'))->visibility('private')
                        ->storeFileNamesIn('new_attachment_names')
                        ->acceptedFileTypes(ClientNote::ACCEPTED)
                        ->maxSize(ClientNote::uploadLimitKb())
                        ->helperText('PDF, Word, Excel, PowerPoint, OpenDocument, images, CSV, ZIP ou e-mail ; '
                            .ClientNote::formatSize(ClientNote::uploadLimitKb() * 1024).' au plus par fichier.'),
                ]),
        ];
    }

    /**
     * Ajoute les fichiers déposés dans « new_attachments » aux documents de la note.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mergeNewDocuments(array $data, ?ClientNote $note = null): array
    {
        $new = array_values(array_filter((array) ($data['new_attachments'] ?? [])));
        $names = (array) ($data['new_attachment_names'] ?? []);
        unset($data['new_attachments'], $data['new_attachment_names']);

        if ($new !== []) {
            $data['attachments'] = [...array_values($note?->attachments ?? []), ...$new];
            $data['attachment_names'] = [...($note?->attachment_names ?? []), ...$names];
        }

        return $data;
    }
}
